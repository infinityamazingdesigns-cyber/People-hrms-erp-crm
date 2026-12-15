# Courier register — porting notes

Ported 2026-12-15 from the reference build's courier register (`lib/courier.php`, `courier.php`, `my_couriers.php`).
Logic only, no data. Rules in `lib/courier.php`, tables in `db/migrations/0064_courier.sql`.

## Ported
- Inward: received at reception (parcel photo required, damage photo when not OK, label optional) for a person on the roll
  or a department / General; the person's login is told. Handed over **once** with a handover photo — to the person, or a
  colleague collecting for them (both kept; the addressee is told). Returned / refused with a reason.
- Outward: booked with a parcel photo, dispatched once (AWB then, receipt photo optional).
- One entry per direction + branch + courier + AWB unless a reason keeps both; the same form sent twice gives the first entry.
- Photos re-drawn on the server (≤ 1600 px, camera details dropped, stamped with entry number and time), kept in the database;
  removed after `keep_months` from closing — the entry stays. Corrections (configure right) keep the earlier value.
- Desk (waiting with hours / past the limit, booked), register with filters and CSV, settings.
- **My couriers** (self page): own parcels only (addressed to, sent by or collected by the login) and their photos.
  **"Courier received" said aloud** with the browser's own voice (`assets/courier-say.js`, count + newest id only, once per
  new parcel, switched per device). Home "Waiting for you" shows couriers at reception.

## Became settings / changed
- Courier company list → setting `companies` (neutral default); "For" list without a name → setting `addr_to`.
- Pending limit and photo retention → settings (reference build: per-branch limit; here one limit).
- Same roles and branch scope as Visitors by default, but its own settings (the module can run without Visitors).
- Photos are uploaded with the phone camera (`capture`) instead of a canvas data URL.

## Never
- A photo, ID or phone of the delivery person; courier charges.
