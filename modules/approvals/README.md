# Approval matrix

**Key:** `approvals` · **Group:** pay · **Status:** Ready

Route vendor bills and expense claims through approver steps by branch and amount; delegations, reminders, escalation, weekly summary, report.

## Access
- Switched on by the Super Admin on **Admin → Modules**; needs nothing.
- Default roles when first switched on: Super Admin, CEO / Director. The Super Admin can change this and add per-person exceptions.
- Every page starts with `module_require('approvals')`; every API with `module_require('approvals', true)`.

## Reference build (port source)
- `approval_matrix.php`
- `branch_approvals.php`
- `branch_rights.php`
- `lib/approvals.php`
- `lib/branch_approvals.php`
- `lib/branch_approvals_report.php`
- `lib/branch_rights.php`

## Porting rules
1. Take the logic, never the data: no names, employee codes, phone numbers, emails, addresses, amounts, GSTIN / PAN / ID numbers, bank details or company wording.
2. Every organisation value (company name, branches, states, shifts, holidays, rates, thresholds) comes from `org()`, `branches()` or the module's own settings — never a constant.
3. Rules that were decided for one organisation (named people, one-off seeds, fixed lists) become settings with neutral defaults.
4. Country-specific statutory rules go into a rule pack (`docs/RULE_PACKS.md`), not into module code.
5. Tests use synthetic data only (`TEST –` names); add them under `tests/cases/`.
6. `python3 tools/guard.py` must pass before the commit.
7. Record what was ported and what became a setting in `modules/approvals/NOTES.md` (this README is regenerated).
