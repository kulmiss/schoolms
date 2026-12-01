# SchoolMS

School management system (SaaS) for KG, primary and secondary schools and tuition/skills centres.
Laravel 13 · React + TypeScript · Tailwind + shadcn/ui · MySQL 8 / MariaDB 10.11+.

## Run locally (Laragon)

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm ci
npm run build   # or: npm run dev
```

## Checks

```sh
php artisan test
vendor/bin/pint --test
vendor/bin/phpstan analyse
npm run typecheck && npm run lint && npm run format && npm test
```

Docs: `docs/plan/` (plan), `DECISIONS.md`, `QUESTIONS.md`.
