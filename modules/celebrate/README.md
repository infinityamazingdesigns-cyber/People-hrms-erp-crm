# Celebration cards

**Key:** `celebrate` · **Group:** comms · **Status:** Ready

Birthday, work anniversary and other cards: coming-up list, designs, openings, effects, message, download as a picture (made in the browser), private share links, colleagues' wishes.

## Access
- Switched on by the Super Admin on **Admin → Modules**; needs Employee master (`employees`).
- Default roles when first switched on: Super Admin, HR Manager, HR Operations, CEO / Director. The Super Admin can change this and add per-person exceptions.
- Every page starts with `module_require('celebrate')`; every API with `module_require('celebrate', true)`.

## Reference build (port source)
- `bday_card.php`
- `lib/celebration.php`
- `assets/cs_core.js`
- `greet.php`
- `celebrate.php`

## Porting rules
1. Take the logic, never the data: no names, employee codes, phone numbers, emails, addresses, amounts, GSTIN / PAN / ID numbers, bank details or company wording.
2. Every organisation value (company name, branches, states, shifts, holidays, rates, thresholds) comes from `org()`, `branches()` or the module's own settings — never a constant.
3. Rules that were decided for one organisation (named people, one-off seeds, fixed lists) become settings with neutral defaults.
4. Country-specific statutory rules go into a rule pack (`docs/RULE_PACKS.md`), not into module code.
5. Tests use synthetic data only (`TEST –` names); add them under `tests/cases/`.
6. `python3 tools/guard.py` must pass before the commit.
7. Record what was ported and what became a setting in `modules/celebrate/NOTES.md` (this README is regenerated).
