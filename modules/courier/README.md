# Courier register

**Key:** `courier` · **Group:** frontdesk · **Status:** Ready

Parcels received for people and sent by them: photos, hand-over once (or a colleague collecting), returns, dispatch, duplicate AWB check, register + CSV, photo retention.

## Access
- Switched on by the Super Admin on **Admin → Modules**; needs nothing.
- Default roles when first switched on: Super Admin, HR Manager, Reception / Security, CEO / Director. The Super Admin can change this and add per-person exceptions.
- Every page starts with `module_require('courier')`; every API with `module_require('courier', true)`.

## Reference build (port source)
- `courier.php`
- `my_couriers.php`
- `lib/courier.php`

## Porting rules
1. Take the logic, never the data: no names, employee codes, phone numbers, emails, addresses, amounts, GSTIN / PAN / ID numbers, bank details or company wording.
2. Every organisation value (company name, branches, states, shifts, holidays, rates, thresholds) comes from `org()`, `branches()` or the module's own settings — never a constant.
3. Rules that were decided for one organisation (named people, one-off seeds, fixed lists) become settings with neutral defaults.
4. Country-specific statutory rules go into a rule pack (`docs/RULE_PACKS.md`), not into module code.
5. Tests use synthetic data only (`TEST –` names); add them under `tests/cases/`.
6. `python3 tools/guard.py` must pass before the commit.
7. Record what was ported and what became a setting in `modules/courier/NOTES.md` (this README is regenerated).
