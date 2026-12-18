# Menaces et parades — analyse STRIDE

Périmètre : chat, appel audio, paiement (exigences du CDC).

## Chat (messages de mission)

| Menace STRIDE | Scénario | Parade |
|---|---|---|
| Spoofing | Usurpation d'un participant | Auth Sanctum + autorisation canal `mission.{id}` (participants + staff) |
| Tampering | Injection de contenu | Validation serveur, filtrage `ContactDetector` avant diffusion, échappement React côté front |
| Repudiation | Nier un message | Messages persistés horodatés avec `user_id` ; journal d'alertes |
| Information disclosure | Échange de coordonnées | Détection multi-règles, masquage, alertes, restriction après récidive |
| DoS | Flood de messages | `throttle:30,1` sur POST messages, taille max 2000 chars |
| Elevation | Lire le chat d'autrui | `canAccessMission()` sur chaque endpoint + canal privé Reverb |

## Appel audio (LiveKit)

| Menace | Parade |
|---|---|
| Écoute par un tiers | Jeton JWT 10 min, `roomJoin` limité à la room `mission-{id}`, signature HS256 |
| Fuite d'identité | `identity` = `u{id}-{public_alias}` ; jamais nom/email/téléphone |
| Fuite d'IP | Relais TURN LiveKit ; WAF non applicable (documenté) |
| Enregistrement | Aucun enregistrement configuré côté client ni serveur |

## Paiement

| Menace | Parade |
|---|---|
| Double débit | Idempotence : `idempotency_key` unique + `external_id` unique sur `payment_events` |
| Transition illégale | `PaymentStateMachine::assertTransition` — toute transition non prévue lève une exception |
| Webhook forgé | HMAC-SHA256 sur `timestamp.body` + fenêtre ±5 min + `hash_equals` |
| Modification du journal | `payment_events` append-only (pas de `updated_at`, pas d'endpoint d'édition) |
| Litige sans arbitre | `Dispute` + décision `responsable`/`admin` tracée (`resolved_by`, `resolution_note`) |
| Prix manipulé | Montant = `offer.price` côté serveur, jamais depuis le client |

## Transversal

- **Injection SQL** : Eloquent + requêtes préparées ; validation stricte des entrées.
- **XSS** : React échappe par défaut ; CSP stricte côté Nginx.
- **CSRF** : API sans cookie de session pour les appels Bearer ; Sanctum stateful limité.
- **Secrets** : `.env` hors Git, `gitleaks` en CI, `PSP_WEBHOOK_SECRET`/`LIVEKIT_API_SECRET` en variables d'environnement.
- **Fichiers** : upload images limité (jpg/png/webp, 10 Mo), re-encodage GD (EXIF supprimés), disque privé, service après contrôle d'accès.
- **Données personnelles** : loi togolaise 2019-0148 — consentement à l'inscription, finalité explicite (missions), pseudonymat par défaut, suppression possible (soft delete + purge).
