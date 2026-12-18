import http from 'node:http';
import crypto from 'node:crypto';

const PORT = 8080;
const WEBHOOK_URL = process.env.WEBHOOK_URL || 'http://api/api/v1/webhooks/psp';
const WEBHOOK_SECRET = process.env.WEBHOOK_SECRET || 'change-me-webhook-secret';
const SCENARIO = process.env.SCENARIO || 'success'; // success|failure|delayed|replay

// PSP simulé : aucune donnée réelle, aucun argent réel.

const charges = new Map(); // reference -> {amount, currency, status}

function sign(body, ts) {
  return crypto.createHmac('sha256', WEBHOOK_SECRET).update(`${ts}.${body}`).digest('hex');
}

function sendWebhook(event, payload, { replay = false } = {}) {
  const body = JSON.stringify({
    event,
    event_id: `evt_${Date.now()}_${crypto.randomBytes(4).toString('hex')}`,
    sent_at: new Date().toISOString(),
    ...payload,
  });
  const ts = Math.floor(Date.now() / 1000).toString();
  const headers = {
    'Content-Type': 'application/json',
    'X-Signature': sign(body, ts),
    'X-Timestamp': ts,
  };

  const delay = SCENARIO === 'delayed' ? 15000 : 500;
  setTimeout(() => {
    const req = http.request(WEBHOOK_URL, { method: 'POST', headers }, (res) => {
      res.resume();
      console.log(`[psp] webhook ${event} -> ${res.statusCode}`);
    });
    req.on('error', (e) => console.error('[psp] webhook error', e.message));
    req.write(body);
    req.end();

    // Scénario "replay" : renvoie le même événement une seconde fois (idempotence attendue).
    if (SCENARIO === 'replay' || replay) {
      setTimeout(() => {
        const req2 = http.request(WEBHOOK_URL, { method: 'POST', headers }, (res) => {
          res.resume();
          console.log(`[psp] webhook replay ${event} -> ${res.statusCode}`);
        });
        req2.on('error', () => {});
        req2.write(body);
        req2.end();
      }, 800);
    }
  }, delay);
}

const server = http.createServer((req, res) => {
  if (req.method === 'GET' && req.url === '/health') {
    res.writeHead(200, { 'Content-Type': 'application/json' });
    res.end('{"ok":true}');
    return;
  }

  let raw = '';
  req.on('data', (c) => (raw += c));
  req.on('end', () => {
    let body = {};
    try { body = JSON.parse(raw || '{}'); } catch { /* ignore */ }

    if (req.method === 'POST' && req.url === '/charges') {
      const { reference, amount, currency, metadata } = body;
      if (!reference || !amount) {
        res.writeHead(400).end('{"error":"reference et amount requis"}');
        return;
      }
      charges.set(reference, { amount, currency, status: 'authorized', paid: 0, metadata });
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ reference, status: 'authorized' }));

      const scenario = SCENARIO === 'failure' ? 'capture.failed' : 'charge.authorized';
      sendWebhook(scenario, { charge_reference: reference, payment_id: metadata?.payment_id });
      if (scenario !== 'capture.failed') {
        setTimeout(() => sendWebhook('escrow.funded', {
          charge_reference: reference, payment_id: metadata?.payment_id,
        }), SCENARIO === 'delayed' ? 20000 : 2000);
      }
      return;
    }

    if (req.method === 'POST' && req.url === '/payouts') {
      const { charge_reference, payment_id, amount, kind } = body;
      const charge = charges.get(charge_reference);
      if (!charge) {
        res.writeHead(404).end('{"error":"charge inconnue"}');
        return;
      }
      const remaining = charge.amount - (charge.paid || 0);

      // Jalon (F16) : versement partiel, ne clôture pas le séquestre.
      if (kind === 'milestone') {
        if (!amount || amount <= 0 || amount > remaining) {
          res.writeHead(422).end(`{"error":"montant invalide (reste ${remaining})"}`);
          return;
        }
        charge.paid = (charge.paid || 0) + amount;
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ charge_reference, status: 'milestone_paid', amount, remaining: charge.amount - charge.paid }));
        setTimeout(() => sendWebhook('milestone.released', {
          charge_reference, payment_id, amount,
        }, { replay: SCENARIO === 'replay' }), SCENARIO === 'delayed' ? 15000 : 1000);
        return;
      }

      // Versement final : solde restant uniquement.
      if (remaining <= 0) {
        res.writeHead(409).end('{"error":"séquestre déjà intégralement versé"}');
        return;
      }
      charge.paid = charge.amount;
      charge.status = 'payout_sent';
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ charge_reference, status: 'payout_sent', amount: remaining }));

      setTimeout(() => sendWebhook('payout.sent', {
        charge_reference, payment_id, amount: remaining,
      }, { replay: SCENARIO === 'replay' }), SCENARIO === 'delayed' ? 15000 : 1000);
      return;
    }

    res.writeHead(404).end('{"error":"not found"}');
  });
});

server.listen(PORT, () => console.log(`[psp-simulator] écoute sur :${PORT} scénario=${SCENARIO}`));
