# Stationery requests — porting notes

Ported 2026-12-15 from the reference build's stationery requisition (`my_stationery.php`, `lib/stationery.php`).
Logic only, no data. Rules in `lib/stationery.php`, tables in `db/migrations/0066_uniform_stationery.sql`.

## Ported
- A login linked to an employee raises its own request (up to 20 lines: item from the list or typed, quantity, unit,
  remarks; needed by; purpose), numbered `STN/<year>/0001`. The same form sent twice gives the first request.
- **Approval matrix:** after the request is saved it calls `appr_begin($db, 'stationery', …)`; with no rule nothing
  changes and an approver role decides on the desk. With a rule the desk cannot decide until the matrix clears it, and
  the matrix decision is brought back onto the request (`stn_reconcile()`, only while still pending).
- Nobody decides or issues their own request; "not approved" needs a reason.
- The store issues what was really given per line (blank = as asked, never more than asked).
- Withdraw while waiting and not held in the matrix. Nothing is deleted.
- Notices to the person when approved / not approved / issued. Home "Waiting for you": to approve, to issue.
- Register with filters and CSV (one row per line).

## Became settings / changed
- The catalogue (`catalogue`), approver and issuer roles, and the most of one item on a line are settings.
- The reference build kept requests in the HR registers' shared store; here they are their own tables.
