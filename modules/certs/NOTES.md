# Certifications & expiry — porting notes

## Ported
- Licences, permits and certificates per person: which one, number, issued by, issued on, ends on (blank = does not end),
  note, scan (PDF / picture by its bytes, 5 MB, in the database, opened sandboxed and audited). A renewal changes the same
  line; earlier scans are kept. A wrong line is switched off with a reason and can come back.
- All certificates in the login's branch scope, people on the roll only, soonest end first; status, kind and text filters; CSV.
- Reminders once per step to the keepers of that branch and to the person, and once when it has ended (background job
  `certs`). A renewed date starts its own reminders. Leavers are skipped.
- Nobody keeps their own. **My certificates** (`mine.php`, "For me") shows the login's own only.

## Became settings
- Roles that keep them (Super Admin, HR Manager, HR Operations), reminder days (60, 30, 7), the certificates to pick from
  (a neutral list; the reference build's trade-specific kinds are not copied).

## Left out
- Import from a spreadsheet and scans from a ZIP file; the travel-document watch.
