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

## Super Admin

Give an existing account SchoolMS staff access (on the server):

```sh
php artisan platform:grant someone@example.com owner   # owner | support | billing
php artisan platform:grant someone@example.com --revoke
```

They must turn on 2-step sign-in, then open `/admin`.

## After every deploy

```sh
php artisan migrate --force
php artisan modules:install   # new modules give their default rights to existing schools
```

## Nightly jobs

The host must run `php artisan schedule:run` every minute (cron). It purges the recycle bin
(after 30 days) and checks every activity log chain.

## Credits

- UI components: [shadcn/ui](https://github.com/shadcn-ui/ui) (MIT).
- App layout (sidebar, header, tables, settings, Ctrl+K search, theme):
  [shadcn-admin](https://github.com/satnaing/shadcn-admin) by Sat Naing (MIT).
  Licences: `licenses/shadcn-admin-MIT.txt`, `licenses/shadcn-ui-MIT.txt`. Copied files live in
  `resources/js/components`, `context`, `hooks` and `features/settings`.
