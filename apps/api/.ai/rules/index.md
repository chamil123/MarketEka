# Project rules

| Rule file | Applies to |
|---|---|
| `modules.md` | `app/Modules/**`, `app/Shared/**`, `config/modules.php`, `config/shared.php`, `database/migrations/**`, `tests/Architecture/**` |
| `api.md` | `routes/api.php`, `app/Modules/*/routes/**`, `app/Modules/*/Http/**`, `app/Http/**`, `app/Shared/Http/**`, `app/Shared/OpenApi/**`, `openapi.json`, `lang/**` |
| `backoffice.md` | `app/Modules/BackOffice/**`, `app/Modules/Identity/**` (staff), `app/Shared/Audit/**`, `app/Shared/Table/**`, `resources/js/**`, `resources/views/backoffice.blade.php`, `config/staff.php` |
| `i18n.md` | `lang/**`, `app/Modules/*/lang/**`, `app/Shared/I18n/**`, `app/Shared/Money/**`, `app/Shared/Time/**`, any model or resource with text, money or time |
| `search.md` | `app/Modules/Search/**`, `config/search.php`, `compose.yaml`, any Listings change that adds a way to change or hide a live ad |
