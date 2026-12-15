# Uniform, PPE & quarters — porting notes

Ported 2026-12-15 from the reference build's "Uniform, PPE & quarters" register (`app/app.html` `vUnif()`,
`lib/uniform_access.php`, `api/ui_rights.php`). Logic only, no data. Rules in `lib/uniform.php`, tables in
`db/migrations/0066_uniform_stationery.sql`.

## Ported
- One stock line per item + size + branch (category uniform / safety gear / bag / diary / other, unit, reorder level,
  "next set after n months"). Items are switched off with a reason, only at zero stock.
- **Stock is the sum of the ledger** (`unf_move.delta`), never stored: opening (only for an item with no stock yet),
  received, count adjustment (+ / −, never below zero), issue, return, reversal. Holdings are the sum of `hold`.
- Issue and take back on one numbered slip (`UNI/<year>/0001`, year start from settings) with several lines; an issue
  above stock or a return above what the person holds is refused; issue to a branch / exhibition / other place lowers
  stock but is nobody's holding. Printable slip with signature lines.
- **On whose instruction** is required on every movement and bed (name, how they asked, reference).
- **Confirmation:** entries by a confirm-role holder are confirmed at once; the rest wait on "To confirm" and are never
  confirmed by the person who entered them (Super Admin excepted). Home "Waiting for you" shows the count.
- Nothing is deleted: a wrong line is **reversed** by an opposite line (the original is only marked); reversal never
  takes stock or a holding below zero and is never reversed itself.
- Employee-wise view: what each person holds, last issue, next set due / soon; **people who left still holding**
  items or a bed.
- Quarters: rooms per branch (block, beds, total staying incl. family, facilities), allot a bed (employee, production
  worker, or family / not on the list), one bed a person, never more people than beds, vacate with a date — earlier stays
  kept. Rooms switched off only when empty.
- People = the employee list plus active production workers (when Production is on): code, name, department, branch only.
- **My kit & room** (self page): own items, next set due, own slips, own bed.

## Became settings / changed
- The reference build's per-login Add stock / Allot / Confirm ticks → role lists on Settings (`stock_roles`,
  `allot_roles`, `confirm_roles`).
- Its Excel imports (stock workbook, room register) are not ported; use opening stock and Add a room.
- Production workers come from WorkNest's own Production module.
