# Dashboards

**Key:** `dash` · **Group:** insights · **Status:** Ready

Cards from every module the login may open — people, time & leave, money, sales, operations, service — with period and branch filters; each login arranges its own cards.

## Access
- Switched on by the Super Admin on **Admin → Modules**; needs nothing.
- Default roles when first switched on: Super Admin, CEO / Director, HR Manager, Accounts / Payment. The Super Admin can change this and add per-person exceptions.
- Every page starts with `module_require('dash')`; every API with `module_require('dash', true)`.

## Reference build (port source)
- `lib/apps.php`

## Porting rules
1. Take the logic, never the data: no names, employee codes, phone numbers, emails, addresses, amounts, GSTIN / PAN / ID numbers, bank details or company wording.
2. Every organisation value (company name, branches, states, shifts, holidays, rates, thresholds) comes from `org()`, `branches()` or the module's own settings — never a constant.
3. Rules that were decided for one organisation (named people, one-off seeds, fixed lists) become settings with neutral defaults.
4. Country-specific statutory rules go into a rule pack (`docs/RULE_PACKS.md`), not into module code.
5. Tests use synthetic data only (`TEST –` names); add them under `tests/cases/`.
6. `python3 tools/guard.py` must pass before the commit.
7. Record what was ported and what became a setting in `modules/dash/NOTES.md` (this README is regenerated).
