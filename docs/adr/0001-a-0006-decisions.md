# ADR-001 — Monolithe modulaire, API d'abord

- **Statut** : accepté (J1)
- **Contexte** : 8 jours, binôme, besoin d'itérer vite tout en respectant les couches.
- **Décision** : un monolithe Laravel modulaire (`app/Domain/*`) exposant `/api/v1`, consommé par la PWA React et plus tard par une app mobile. Temps réel via Laravel Reverb.
- **Conséquences** : un seul déploiement, transactions simples pour le paiement ; les modules (Identity, Requests, Messaging, Moderation, Payment) restent séparés par namespace et tests.

# ADR-002 — Moteur de demandes unique à 4 types

- **Statut** : accepté (J1)
- **Contexte** : le CDC impose 4 types (course, service, maison, construction) en 8 jours.
- **Décision** : table `demands` commune (type, budget, ville, délai) + colonne `payload` JSON validée par règles spécifiques à chaque type (`Demand::payloadRules`).
- **Conséquences** : un seul flux offres/mission/paiement ; les spécificités restent dans `payload`. Compromis assumé : pas de tables filles par type (suffisant pour le périmètre).

# ADR-003 — Détection de contacts côté serveur, avant diffusion

- **Statut** : accepté (J1)
- **Contexte** : exigence rappel ≥ 90 %, précision ≥ 85 % ; le WAF n'inspecte pas le contenu métier.
- **Décision** : `ContactDetector` (normalisation → règles + dictionnaire → score → allow/warn/block) appliqué par `ContactGuard` sur chat, descriptions, offres, commentaires. Seuils en configuration. Alertes + restriction après récidive.
- **Conséquences** : toute la logique est testable unitairement sur un corpus de 60 messages ; le masquage est fait avant persistance.

# ADR-004 — Paiement : machine à états + journal append-only + PSP simulé

- **Statut** : accepté (J1)
- **Contexte** : "tant que l'autre n'a pas confirmé, ça attend" ; aucun argent réel autorisé.
- **Décision** : `PaymentStateMachine` (transitions strictes), `PaymentService` (transactions + `payment_events` append-only), `PspClient` (simulateur HTTP), webhooks HMAC-SHA256 + horodatage ±5 min, idempotence par `idempotency_key` et `external_id` unique.
- **Conséquences** : double clic et webhook rejoué = un seul effet ; litige tranché par un responsable, décision tracée.

# ADR-005 — Appels audio LiveKit, hors WAF

- **Statut** : accepté (J1)
- **Contexte** : WebRTC nécessite UDP et TURN ; le WAF HTTP ne peut pas l'inspecter.
- **Décision** : LiveKit exposé directement sur le réseau edge (ports 7880-7882, 3478, 5349) ; jetons JWT courts (10 min) délivrés par l'API uniquement aux participants, identité = pseudonyme.
- **Conséquences** : les IP sont masquées par le relais TURN ; la limitation du WAF est documentée (le chat passe par l'API, pas par le WS).

# ADR-006 — Cloisonnement réseau en 3 zones

- **Statut** : accepté (J2)
- **Contexte** : liste de contrôle sécurité — données isolées.
- **Décision** : réseaux Docker `edge` (waf, nginx, livekit), `app` (api, reverb, worker, simulator, frontend, migrate), `data` (`internal: true`, postgres, redis — aucun port publié).
- **Conséquences** : postgres/redis injoignables depuis l'extérieur ; seuls le WAF et LiveKit publient des ports.
