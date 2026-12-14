# Purchase & procurement — porting notes

## Part 1 (ported)
- **Vendors**: code `V00001…`, name check (company words ignored), tax ID by the country rule pack (one vendor per tax ID),
  "not registered for tax", region from the tax ID, credit days, small-business number, bank details **sealed** (`seal()`)
  and shown masked; full view only to buyers / approvers, each look audited. Send for approval → an approver who neither
  registered nor sent it approves or blocks (reason). A new tax ID or bank account on an approved vendor goes back to waiting.
- **Requisitions** (`PR/<branch>/<FY>/0001`): several lines, own branches only, stock item or typed name, last order rate and
  stock looked up. At or above the manager value — or with a line nobody can price — it waits for the requester's reporting
  manager (org chart `manager_code` → their login; none → any approver). Nobody decides their own; reject needs a note.
- **Comparisons**: quotes per vendor (rate, freight, delivery days, credit days); QCD score (price = cheapest landed ÷ landed,
  quality = 100 − 10 × rejection %, delivery = half on-time history, half fastest days ÷ days, payment = credit days ÷ longest;
  new vendors count a neutral value). Not the best, or a single quote → a reason. Saving vs highest / first quote.
- **Orders** (purchase / job work): from ticked requisition lines (a finished comparison brings vendor and rate) or empty;
  Draft → approver → CEO at or above the limit (needs every line on a comparison or a single-source reason) → Approved →
  Issued. Nobody approves their own; the CEO is never the approver of the first step; send back / reject need a note. The
  number is given only at issue; header (Quotations → Header & terms) and vendor are frozen then. Tax: unregistered vendor
  none, else the rule pack's split (branch region vs vendor region). Print / PDF with amount in words.

## Part 2 (ported)
- **Goods received** (`RCV/<branch>/<FY>/0001`) against issued order lines, never more than is still to come (row lock on the
  line), date not in the future nor before the order; cancelled with a reason only before its check (the quantity opens again).
- **Quality check** by a quality role and **never the person who received the goods**: accepted + rejected = received, a reason
  from the settings list for rejections, test certificate received / not / not needed. Purchase return no. (buyer / quality),
  debit note no. (accounts only).
- **Into stock**: a stock-store login takes checked, accepted goods into stock once (Goods in · Purchase receipt at the order
  rate, `stk_link` 'grn'); a line with no stock item gets one picked then. Reversing the stock entry frees it again.
- **Vendor scorecards** (12 months of checked receipts): on-time % (where the line had a date), rejection % by value, days to
  deliver; score = half on-time, half quality (100 − 10 × rejection %), grade A ≥ 85 / B ≥ 70 / C. It feeds the comparison score.
  Monthly reviews with a grade (below A needs a note).
- **KRA figures** for a month (login's branches): orders issued and value, orders at the limit with a comparison or
  single-source reason, requisition → order within the target working days (Sundays off), on-time deliveries, rejected by
  value, saving against the highest quote, late lines still to come, requisition lines waiting past the target.

## Became settings (neutral defaults)
- Receive / quality / debit-note roles, requisition → order target days (3), rejection reasons.
- Buyer / approver / read roles; CEO limit (25,000 placeholder, flagged to the Super Admin); manager limit (10,000);
  prefixes; QCD weights 50 / 20 / 20 / 10 and the new-vendor value 70; default order terms.

## Left out / next
- Pipeline board, writing KRA figures into the performance module, item master / drawings, month-end stock checklist.
- Zoho Sheet link, data pack import, emailing orders to vendors with a private link, vendor documents and GST portal reading.

## Vendor invoices, 3-way match and payments (ported 2026-12-14)
From the reference build's `lib/purchase_bills.php`. Rules in `lib/purchase_inv.php`, tables in `db/migrations/0062_purchase_invoices.sql`.
- An invoice is booked against **issued order lines** of one vendor and one branch (number unique per vendor).
- **Match** per line: invoice rate vs order rate (allowance `match_tol`), invoiced quantity plus earlier invoices of that line vs the quantity the quality check accepted. States: matched / rate differs / over the accepted quantity / both / waiting for receipt or check. A flag, never a block.
- **Due date** = invoice date + the vendor's credit days. The reference build's fixed 45-day MSME rule became the setting **`sb_days`** (0 = no cap, the default): a vendor with "small business" set is paid within that many days whatever its terms.
- **Payments** (`pay_roles`, default Super Admin + Accounts): never above the outstanding, a reference unless cash / adjustment, modes from the `pay_modes` setting. Full payment closes the invoice; voiding (reason) reopens it. Cancel only before any payment.
- **Approval matrix**: type `pur_invoice`. With a matching rule, payment waits until its approvers clear the invoice; with none, nothing changes.
- Waiting list card and "overdue" count on the tab; audit `pur_inv_*` (chained `pur_`). Nothing is deleted.
- Not ported: the reference build's tax-registration split (comes from the country rule pack through `qt_parts()` as for orders). Feeding invoices into Finance is a later step.
