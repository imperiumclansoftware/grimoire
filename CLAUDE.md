# Grimoire

Gestion de cartes Magic : Symfony 8 (PHP 8.4) + Angular 22 + PostgreSQL 16. Appliquer la skill `symfony-angular-security`.

- Backend, `backend/` : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`, `php bin/phpunit` (PostgreSQL requis)
- Frontend, `frontend/` : `npx ng lint`, `npx ng test --watch=false`, `npx ng build`
- Décisions : `docs/adr/`

## À savoir

- `Scan/Fingerprint.php` et `features/scan/fingerprint.ts` font le même calcul : les modifier ensemble, puis vider `card_fingerprint` (ADR 0004).
- `card_fingerprint` et les index trigrammes sont en SQL pur : `migrations:diff` ne les voit pas.
- Prix inconnu = `null`, jamais 0 ni une estimation (ADR 0003).
- La CSP est écrite deux fois : `docker/Caddyfile` (production) et `frontend/tools/preview-server.mjs` (aperçu).
- Composants du kit avec une entrée `title` : écrire `[title]="'…'"`, sinon le navigateur ajoute une infobulle native.
- Interface et commentaires en français.
