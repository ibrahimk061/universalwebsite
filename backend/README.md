# Backend (Laravel API + Filament admin)

See the root `README.md` for setup. Key paths:

- `routes/api.php`: public API, served under `/api/v1`
- `app/Support/Api/ApiExceptionRenderer.php`: the API error format (`docs/API_CONTRACT.md` §1.3)
- `app/Providers/Filament/AdminPanelProvider.php`: admin panel at `/admin`
- `config/store.php`: store name, currency and display timezone from the environment
