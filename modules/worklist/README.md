# HR worklist & Employee 360

**Key:** `worklist` · **Group:** people · **Status:** Ready

One list of what is missing or due across people's records, most urgent first, and one read-only overview of a person from every module you may open.

## Access
- Switched on by the Super Admin on **Admin → Modules**; needs Employee master (`employees`).
- Default roles when first switched on: Super Admin, HR Manager, HR Operations. The Super Admin can change this and add per-person exceptions.
- Every page starts with `module_require('worklist')`; every API with `module_require('worklist', true)`.

## Reference build (port source)
- `emp_worklist.php`
- `lib/emp_worklist.php`
- `emp360.php`
- `lib/emp360.php`

## Porting rules
1. Take the logic, never the data: no names, employee codes, phone numbers, emails, addresses, amounts, GSTIN / PAN / ID numbers, bank details or company wording.
2. Every organisation value (company name, branches, states, shifts, holidays, rates, thresholds) comes from `org()`, `branches()` or the module's own settings — never a constant.
3. Rules that were decided for one organisation (named people, one-off seeds, fixed lists) become settings with neutral defaults.
4. Country-specific statutory rules go into a rule pack (`docs/RULE_PACKS.md`), not into module code.
5. Tests use synthetic data only (`TEST –` names); add them under `tests/cases/`.
6. `python3 tools/guard.py` must pass before the commit.
7. Record what was ported and what became a setting in `modules/worklist/NOTES.md` (this README is regenerated).
