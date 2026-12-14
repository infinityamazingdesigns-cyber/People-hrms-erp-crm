# Price book — porting notes

Ported 2026-12-14 from the reference build's master price list (`crm/lib/price_list.php`), margin cushion
(`crm/lib/margin_rule.php`) and commodity costing (`crm/lib/commodity.php`). Logic only, no data.

## Ported
- One price line per CRM product: cost + margin % → list rate, else a printed rate; valid-from; every price change kept as a
  revision (append-only); switched off with a reason, never deleted.
- Margin ladder: company → category → branch → customer → branch + customer, the most specific wins; "set" or "add / take off";
  a floor per rule (the highest that applies counts, and the margin never drops below it). A new rule for the same target
  replaces the live one (kept, switched off).
- Commodities with rate history; a recipe per product (quantity per unit + wastage, conversion, bought-out) builds the cost.
  A rate change reprices nothing — the repricing review lists the drift and a person applies it (skips anything that changed).
- Preview of the price for a product, branch and customer. Import by product code (check writes nothing; file not kept).
- Quotations: advice per line (suggested rate, floor, below the floor) only for logins that see the price book. Setting
  `enforce`: off / flag (default) / approve — with "approve" a quotation below a floor cannot be marked sent until an Approval
  matrix rule of type `quote_floor` clears it; the approval binds to the exact priced lines; the salesperson is told only that
  it needs approval.

## Became settings / changed
- The reference build's fixed category and unit lists → the CRM product's own category and unit.
- Who sees: the module's roles (Admin → Modules). Who changes: setting `edit_roles` (Super Admin always).
- Floor enforcement went through the reference build's discount approval; here it goes through the Approval matrix.

## Not ported
- The metals.dev rate feed (an outside paid service, one country's market) — rates are typed by a person.
