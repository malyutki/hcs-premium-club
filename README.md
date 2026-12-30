# PNB Premium Club (dawniej HCDS) - premiumclub.pro-noo-biotics.com

Laravel 13 i Blade, ten sam układ modułów, budowanie i obraz FrankenPHP co ppbhc.com. Własny arkusz stylów, bez bazy danych.

- Widoki i trasy: `app/Modules/Website/Presentation/Pages`
- Style z wytycznych (bez zmian): `resources/css/tokens.css`, `base.css`, `components.css`; układ strony: `site.css`
- Treści opinii i pytań: `resources/content`
- Obrazy: `npm run images` (źródła w `resources/images/src`)
- Regulamin: `npm run regulamin` (źródło `resources/content/regulamin.md`)
- Kontrola z wytycznych, sekcja 20: `npm run check`
- Poprzednia strona HCS Premium Club: `archive/hcs-premium-club` oraz tag `archiwum/hcs-premium-club-2026-08`

Uruchomienie lokalne:

```bash
composer install && npm ci && cp .env.example .env && php artisan key:generate && npm run build
php artisan serve --port=8123
```
