# WorkNest HR — web front end (Ant Design Pro v6)

Built from the [Ant Design Pro](https://github.com/ant-design/ant-design-pro) template (stripped to the shell): React 19,
Umi Max 4, Ant Design 6, ProComponents 3. The PHP site stays the server; this app talks to it through `api/v1/`.

- `npm ci && npm run build` → static files in `../app/` (not committed; the Deploy workflow builds them).
- Open `<site>/app/`. Relative paths + hash routes, so it works at the root or in a subfolder with no rewrite rules.
- Local: run the PHP site on :8080 (`php -S localhost:8080`), then `npm run dev` (proxies `/api/`).
- Menu = the login's own `module_menu()` (from `api/v1/me.php`). A module without a Pro screen opens its classic page.
- New screen for a module: a route in `config/routes.ts` + one line in `WA_PRO_PAGES` (`lib/web_api.php`) + its JSON
  API under `api/v1/` behind `module_require('<key>', true)`.

## Rebuilt screens
| Module | Route | API | Still classic |
|---|---|---|---|
| Employee master | `/people/employees` (ProTable, status tabs, tiles, filters) | `api/v1/employees.php` | import, CSV |
| Employee record | `/people/employees/:id`, `/people/employees/new` (view / edit, change code, switch off, team, history) | `api/v1/employee.php` | — |
| Cockpit | `/home` | `api/v1/cockpit.php` | — |
