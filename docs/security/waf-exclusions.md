# Exclusions WAF — justification

Fichier : `infra/waf/modsecurity-overrides.conf`

| Règle / motif | Justification |
|---|---|
| `SecRequestBodyLimit 1048576` | Les descriptions de demandes et commentaires peuvent atteindre ~4 000 caractères ; la limite applicative Laravel reste à 2 Mo max. |
| `SecRuleRemoveById 200002` | Notification « request body no files » : bruit sans valeur une fois la limite explicite posée. |
| `REQUEST_URI ^/api/v1/webhooks/psp` → retire les tags OWASP_CRS | Le webhook transporte du JSON signé HMAC ; les règles XSS/SQLi génériques créent des faux positifs sur les charges utiles base64. La protection réelle = signature + horodatage + idempotence côté API. |

## Ce qui n'est PAS exclu

- Toutes les routes `/api/v1/*` métier restent sous CRS (paranoia 1).
- Le chat passe par `POST /api/v1/missions/{id}/messages` (HTTP inspecté) et non par le WebSocket — exigence du CDC respectée.
- Le WebSocket Reverb (`/app/*`) et LiveKit ne sont pas inspectables par un WAF HTTP : limite assumée et documentée, compensée par l'authentification des canaux et les jetons LiveKit courts.

## Passage DetectionOnly → On

- J2 : `MODSEC_RULE_ENGINE=DetectionOnly` pour observer les faux positifs.
- J9 : passage à `On` après rodage. Vérifié en conditions réelles :
  login, GET catalogue, POST demande en UTF-8 (accents FR) → OK.
- Piège constaté : un corps JSON contenant des octets non UTF-8 (ex. texte
  encodé Windows-1252) est rejeté en 400 par le parseur de corps ModSecurity
  (règle 200002). C'est le comportement voulu : les clients doivent envoyer
  du UTF-8, ce que fait nativement `fetch`/le navigateur.
