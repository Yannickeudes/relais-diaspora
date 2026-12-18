# Liste de contrôle sécurité — preuves

| Domaine | Exigence | Preuve |
|---|---|---|
| Accès | Mots de passe hachés | `Hash::make` / cast `hashed` ; tests AuthTest |
| Accès | Jetons révocables | Sanctum `currentAccessToken()->delete()` au logout |
| Accès | Droits par rôle et par objet | middleware `role:`, `canAccessMission()`, tests 403 |
| Entrées | Validation serveur | FormRequests inline + `validator()` sur payload JSON |
| Entrées | Injection / XSS / CSRF | Eloquent, CSP Nginx, API Bearer sans session cookie |
| Entrées | En-têtes de sécurité | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP dans `infra/nginx/default.conf` |
| Abus | Limitation de débit | `throttle:` sur login (5/min), OTP (5/min), chat (30/min), paiement (10/min), inscriptions (10/min) |
| WAF | SQLi/XSS de test refusés (403) | ModSecurity CRS niveau paranoia 1, mode `On` ; rodage `DetectionOnly` J2→J9, exclusions dans `waf-exclusions.md` |
| WAF | Parcours légitimes intacts | Exclusions ciblées : `docs/security/waf-exclusions.md` |
| Fichiers | Type/taille contrôlés, EXIF supprimés | `mimes:jpg,jpeg,png,webp`, 10 Mo max, re-encodage `imagejpeg` |
| Secrets | Pas de secret dans Git | `.env*` ignorés, `gitleaks` en CI |
| Menaces | Tableau STRIDE | `docs/security/stride.md` |
| Données | Loi togolaise 2019-0148 | Consentement inscription, pseudonymes, soft delete, rétention documentée dans README |

## Tests automatisés de non-divulgation

- `tests/Feature/AuthTest.php` : « ne révèle jamais email ni téléphone d'un autre utilisateur ».
- `tests/Feature/MessageModerationTest.php` : blocage + alerte sur coordonnées, 403 pour un tiers.
