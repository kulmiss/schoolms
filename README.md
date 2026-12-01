# SchoolMS

School management system (SaaS) for KG, primary and secondary schools and tuition/skills centres.
Laravel 13 · React 19 + TypeScript · Tailwind 4 + shadcn/ui · TanStack Router/Query · MySQL 8 / MariaDB 10.11+.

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

## Credits

- UI components: [shadcn/ui](https://github.com/shadcn-ui/ui) (MIT).
- App layout (sidebar, header, tables, settings, Ctrl+K search, theme):
  [shadcn-admin](https://github.com/satnaing/shadcn-admin) by Sat Naing (MIT).
  Licences: `licenses/shadcn-admin-MIT.txt`, `licenses/shadcn-ui-MIT.txt`. Copied files live in
  `resources/js/components`, `context`, `hooks` and `features/settings`.
