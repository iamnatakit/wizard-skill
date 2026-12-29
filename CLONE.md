# Cashflow Skills — Laravel clone

Local Laravel implementation of https://cashflow-skills.pages.dev/.

## Run

```powershell
composer install
npm ci
npm run build
php artisan migrate
php artisan serve
```

Open http://127.0.0.1:8000. For XAMPP virtual hosts, point the document root to this project's `public` directory.

The existing XAMPP folder URL http://localhost:88/cashflow-skills/public/ is also supported. Assets, navigation and JavaScript requests use the current request's base path, so both URLs work without changing `APP_URL`.

The landing page, artwork, 30 categories and 1,010 public skill metadata records are stored locally. The original Next.js runtime and analytics are not executed. Google Fonts and the public YouTube embed require internet access. Messenger buttons retain the original page's destination.

## Project structure

- `resources/views/sections`: landing page sections with the reference artwork and copy.
- `resources/views/partials/directory.blade.php`: searchable directory.
- `resources/views/skill.blade.php`: skill detail view.
- `resources/data/catalog.json`: public catalog metadata; downloadable content is stored separately in private local storage.
- `app/Services/SkillCatalog.php`: filtering and sorting.
- `public/css/reference.css`: original visual styles, with local changes in `resources/css/app.css`.

## Membership

This installation has its own Administrator, user accounts, personal Tokens and CRM. Open `/admin/setup` from localhost to create the first administrator, then use `/admin`. Members register at `/register` and use `/account`. See [ADMIN_GUIDE.md](ADMIN_GUIDE.md) for the approval and token workflow. The old shared `CASHFLOW_MEMBER_TOKEN` setting is no longer used.

The public download links from the reference website have been mirrored locally: 1,010 Markdown Skills, 30 category ZIP archives and 5 E-book ZIP archives (each contains a PDF). They are stored under `storage/app/private`, served only after personal Token unlock. A complete ZIP combines all Skills and the five E-book archives. The member tutorial video remains separate. Run `python scripts/sync-downloads.py` from the project root to refresh files from publicly linked source URLs. SHA-256 hashes and source URLs are recorded in the private `download-manifest.json`. Missing files return an explicit unavailable response.

## Verification

```powershell
php artisan test
npm run build
```
