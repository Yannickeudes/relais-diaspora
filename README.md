# Relais Diaspora — Contribution A (Backend & Infrastructure)

API Laravel + infrastructure conteneurisée du projet « Relais Diaspora » : demandes de services à distance, suivi de missions, chat filtré, appels audio et paiement à double confirmation — sans jamais échanger de coordonnées.

> **Contribution frontend (PWA React)** : développée séparément dans le dossier `relais-diaspora-binome/`, publiée depuis le compte de la binôme. Les deux contributions fusionnent via PR (voir `GUIDE-PUBLICATION.md` côté frontend).

## Démarrage en une commande

```bash
cp .env.example .env          # adapter DB_PASSWORD et PSP_WEBHOOK_SECRET
cp backend/.env.example backend/.env
docker compose up -d --build
```

L'API est accessible via le WAF sur `http://localhost/api/v1` (ports 80/443). Le frontend n'est pas inclus dans cette contribution : en attendant l'intégration, `GET /` renvoie un healthcheck (`infra/nginx/default.conf`).

## Comptes de démonstration

Mot de passe commun : `Demo2026!`

| Rôle | E-mail |
|---|---|
| Client | client@demo.relais |
| Intervenant (validé) | livreur@demo.relais |
| Responsable | responsable@demo.relais |
| Administrateur | admin@demo.relais |

## Architecture

```
Internet → WAF (ModSecurity CRS) → Nginx → API Laravel /api/v1 + Reverb
                 ↘ LiveKit (appels audio, hors WAF)
Réseau app : api, reverb, worker, simulator
Réseau data (internal: true) : PostgreSQL, Redis — aucun port publié
[frontend : service ajouté à l'intégration des contributions]
```

- **Backend** : `backend/` — Laravel 13, PHP 8.4, Sanctum, Reverb, PostgreSQL, Redis.
- **Simulateur PSP** : `simulator/` — prestataire de paiement simulé (scénarios `success|failure|delayed|replay`).
- **Contrat d'API** : `contracts/openapi.yaml` + collection Bruno `contracts/bruno/`.
- **Infra** : `infra/` — Nginx, overrides ModSecurity ; `docker-compose.yml` à la racine.
- **Docs** : `docs/adr/`, `docs/security/`, `docs/rapport-relais-diaspora.pptx`.

## Modules fonctionnels (backend)

| ID | Module | État |
|---|---|---|
| F1 | Comptes (inscription, OTP, rôles, validation intervenants) | ✔ |
| F2–F5 | Demandes : course, service, maison, construction (payload validé par type) | ✔ |
| F6 | Offres (prix, délai, choix client) | ✔ |
| F7 | Suivi : machine à états mission + étapes/preuves | ✔ |
| F8 | Code de remise à usage unique | ✔ |
| F9 | Chat temps réel filtré (Reverb) | ✔ |
| F10 | Détection de contacts (règles + dictionnaire, corpus de test) | ✔ |
| F11 | Appel audio LiveKit (jeton court, pseudonyme) — endpoint token | ✔ |
| F12 | Paiement séquestré, double confirmation, litige | ✔ |
| F13 | Back-office (validation, alertes, litiges) | ✔ |
| F15 | Notifications Web Push | à faire |
| F16 | Avis + jalons de paiement (construction : étapes `jalon` + libération partielle) | ✔ |
| F17 | Bonus | à faire |

Le frontend (F14 PWA, écrans des modules F1–F13) est couvert par la contribution B.

## Tests

```bash
cd backend && php artisan test   # Pest : corpus détection, paiement, accès
```

Le corpus de détection (`tests/Feature/ContactDetectionTest.php`) couvre 60 messages : rappel et précision mesurés automatiquement (100 % / 100 % sur le corpus de référence, ~80 messages avec cas adverses).

## CI

`.github/workflows/ci.yml` : Pint, Larastan, Pest (services PostgreSQL/Redis), gitleaks, build image API, Trivy. Le job frontend est assuré par le pipeline de la contribution B et sera réintégré à la fusion.

## Sécurité

- Mots de passe hachés, jetons Sanctum révocables, droits par rôle et par objet (policies).
- Détection de coordonnées **côté serveur** avant diffusion (chat, descriptions, offres, avis).
- Paiement : machine à états stricte, journal `payment_events` append-only, webhook HMAC + horodatage anti-rejeu, idempotence par clé.
- Réseaux Docker cloisonnés ; PostgreSQL/Redis sans port publié ; utilisateurs non root.
- WAF ModSecurity CRS en mode `On` (paranoia 1) ; exclusions ciblées et justifiées dans `docs/security/waf-exclusions.md`.
- Pseudonymes publics uniquement ; aucun e-mail/téléphone exposé par l'API.

## Limites connues

- Le micro et l'installation PWA exigent HTTPS ou localhost ; en production, terminer TLS sur le WAF.
- Le WAF n'inspecte ni le WebSocket ni WebRTC (documenté au CDC) : le chat passe par l'API REST.
- Le simulateur PSP n'est pas un acteur de paiement agréé — aucun argent réel.
- LiveKit tourne en mode `--dev` : remplacer par une config TLS + TURN réel en production.
