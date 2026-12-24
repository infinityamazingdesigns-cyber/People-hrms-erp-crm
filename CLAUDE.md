# House rules — WorkNest HR

A product for **any** organisation. Nothing in this repository may belong to one organisation.

## Never in the repository
- No organisation's data: names of people, employee codes, phone numbers, emails, addresses, salaries or any amount
  tied to a person, tax / national / bank / GST numbers, customer or vendor records, policies written for one company.
- No secrets: `config.php`, `.env`, keys, tokens, passwords, exports, backups.
- `python3 tools/guard.py` must print `clean` before every commit; CI refuses otherwise. Keep a local `.guard-deny`
  (one word per line, never committed) with names and places from any reference build you port from.

## The owner
- `users.is_owner = 1` is the installer. Always holds SUPERADMIN (`user_roles()` adds it), always active, never
  deleted. `owner_guard()` decides every action on the owner's login; every new screen that changes a login calls it.
  Only the owner changes the owner's own password. Tests O01–O04.
- **Access preview** (`admin/view_as.php`, `lib/view_as.php`): only a Super Admin opens the site as one role, through a
  synthetic `preview.<code>` login (switched off, no employee code, no usable password; sign-in refuses it) — never a
  real person's login. The swap is in `current_user()` after the real checks; every request while previewing is
  read-only (`va_guard()`); sign-out ends the preview. Start / stop are audited. Tests VA01–VA10.

## Modules
- `config/modules.php` is the one catalog. A new module = one entry there + `php tools/gen_modules.php`.
- Every module page starts with `module_require('<key>')`, every API with `module_require('<key>', true)`.
  Access = module ON (Admin → Modules) **and** an allowed role or a per-person allow, **and** no per-person deny.
- Menus list only `module_menu($u)`. Never link to a module page from somewhere that skips the gate.
- Own-records pages (My letters …) use `module_require_self('<key>')`: every signed-in login while the module is on,
  no per-person deny; the page shows only the login's own records. They are declared as `self` in the catalog and
  listed under "For me".
- Public pages (no sign-in) call `module_public('<key>')` first, are throttled, send `noindex`, and show only what
  the page's rule allows: `modules/letters/respond.php` (answer link), `modules/letters/verify.php` (verification),
  `modules/careers/apply.php` (job board + application form; public details of open positions only, never pay),
  `modules/crm/track.php` (order tracking by private link; stage, items, consignments — never prices or internal remarks),
  `modules/candidates/portal.php` (applicant's private link: own stage, interviews, letters to their email, own details
  and CV — never pay, panel feedback or other candidates), `modules/biometric/iclock.php` (machine push, only for a
  registered serial; attendance lines only; the one page exempt from the HTTPS redirect) and `modules/biometric/punch.php`
  (punches by API key, kept only as a hash) and `modules/marketing/lead.php` (website-form leads by key, kept only as a
  hash; number / mail / name / campaign only, never message text) and `modules/celebrate/greet.php` (a celebration card by
  private link, only its hash kept; the card and the wishes HR lets show — first names only) and `modules/inbox/wa_hook.php` (WhatsApp Business
  webhook: GET answers only a login's own verify token, POST only when signed with a connected login's app secret;
  throttled; filed under the login whose number Meta names).
- Every page under `modules/` calls one of the gates first (test GT01).
- **Ctrl + K palette** (`assets/cmdk.js`, every signed-in page): searches only the menu links drawn for that login, the
  account links and — behind Team chat's gate, never while previewing — `modules/talk/index.php?people=1`
  (`talk_people()`); a person opens a chat through Team chat's own POST. Nothing typed is sent. Tests CK01–CK06.
- **Module map** (`admin/module_map.php`, `lib/module_map.php`): Super Admin only, read-only — modules by group with
  needs / needed by, roles × modules and data classes, built by `mm_build()` from the catalog, saved module states and
  `config/rbac.php` each time (nothing to keep in step by hand). No person's data, no counts. Tests MM01–MM08.
- **Home page** (`index.php`, `lib/home.php`): each login's own day — today's punches, up to 10 urgent tasks
  (`hm_task_pick()`; the tick posts to Tasks with `back=home`, so Tasks' own done / approval rule runs) and **Waiting
  for you** (`hm_waiting()`: each count from that module's own waiting function, only when `module_allowed()`, HR desks
  also behind their HR rule). Own data only, never an amount. A new module with an approval queue adds one `$try()`
  line there. Tests HM01–HM07.
- **Inbox** (`modules/inbox/`, `lib/inbox.php`): each login's own mail / Cliq / WhatsApp — connections keyed by login +
  service, messages per login, nobody (Super Admin included) sees another login's. Secrets sealed, last 4 shown; mail
  read live and shown sandboxed; replies refused on a staging copy; WhatsApp replies only within 24 h. Every outside
  call through `ib_http()` (injectable). Tests IB01–IB18.
  **WhatsApp chat screen** (`lib/inbox_wa.php`, `assets/inbox-wa.*`): chat list + live conversation without page reloads,
  ticks and read receipts (never from staging), media fetched from Meta on open and never kept (safe types inline, the rest
  download, sandboxed), approved-template picker once the 24 h window closes, the login's own quick replies ("/"), and
  "Who is this?" only from records the login may already open. The browser never gets Meta ids. Tests IBW01–IBW10.
- **Interviews** (Recruitment, `lib/rc_interviews.php`, My interviews = `modules/recruitment/panel.php`): hiring tracks (setting
  `tracks`: ordered rounds + the points scored 1–5, neutral defaults) — an interview carries its track and round; scored
  evaluation per interviewer (own only and only on the panel; the pipeline's HR roles may enter one for an interviewer they
  pick, who then joins the panel), opening `eval_open_min` before the start in `org('timezone')`, never when cancelled.
  Moving / cancelling / a panel change tells the panel (notice + email). When Tasks is on, each panel member gets "Interview"
  and "Evaluate" as their own tasks, moved with the interview, taken off when they leave the panel, closed by their
  evaluation. My interviews: own interviews only (HR: one interviewer or everyone), month calendar, Google Calendar link,
  .ics — never contacts, CV or pay. "CV shared with another agency": setting `agencies` or typed, switched off with a reason.
  Tests IV01–IV14.
- **Sign-in pictures** (`admin/login_pictures.php`, `lib/login_slides.php`, public `login_slide.php`): up to 5 pictures
  behind organisation-settings rights, each re-drawn on the server (camera details dropped) and kept in the database;
  only pictures on the list are served; removing switches one off. Layout `org('login_layout')`: plain (default) / card
  right / centre / glass panel. Fields, CSRF, the code step and Lite are the same in every layout. Tests LS01–LS09.
- **Privacy notice & terms** (public `privacy.php`, `terms.php`; editor `admin/legal.php` behind organisation settings;
  `lib/legal.php`): the organisation's own text, plain text only (`lg_html()` escapes everything), placeholders filled from
  `org()`; every save a new version in `legal_version` (none updated or deleted). Until saved, a neutral starting text
  marked as such — it names no organisation, country or law. Linked from every page footer. Tests LG01–LG07.
- **Office registers** (`modules/officereg/`, `lib/office_reg.php`): counted property per branch and the office library
  (copies, lending to people on the roll, history, past-due list). Branch scope as the employee list; nothing deleted
  (taken off with a reason); imports check first and never overwrite. Tests OR01–OR09.
- **Finance (books)** (`modules/finance/`, `lib/finance.php`): tax registrations by the rule pack, sealed bank accounts,
  Finance team, approval rule; ledgers, vouchers with insert-only lines, numbers at posting, maker-checker (nobody
  decides their own), reversal never edit, books start + lock, restricted ledgers. Money in minor units. Tests FIN01–FIN13.
  Part 2 (`lib/fin_more.php`): ledger mapping, records from payroll (totals only, payroll-feed roles) / claims / vendor bills
  / CRM orders / purchase orders come in as DRAFTS once each (`fin_feed`), source pages show their book state
  (`fin_note.php`), openings, P&L, balance sheet, management view, bank reconciliation. Tests FM01–FM17.
- **Approval matrix** (`modules/approvals/`, `lib/approvals.php`): rules by kind / branch / amount band name ordered steps of
  approving roles; a module calls `appr_begin()` after its own transaction and checks `appr_cleared()` before its first step —
  dormant with no matching rule. Approver = role holder covering the branch, or a delegation (role + branch, time-boxed, limit).
  Never the maker, never two steps by one person. Rules and delegations switched off with a reason; step log append-only; audit
  `appr_` chained. A new module joins with one `APPR_TYPES` line and the begin / cleared pair. Tests AP01–AP13.
- **Purchase invoices** (`modules/purchase/` → Invoices & payments, `lib/purchase_inv.php`): vendor invoices booked against
  issued order lines; 3-way match (order rate, accepted quantity incl. earlier invoices) is a flag, never a block; due date
  from the vendor's credit days, a small-business vendor capped at setting `sb_days` (0 = none); payments by `pay_roles`,
  never above the outstanding; cancel / void with a reason, nothing deleted. Approval matrix type `pur_invoice` holds payment
  while a rule applies. Tests PI01–PI09.
- **Price book** (`modules/pricebook/`, `lib/pricebook.php`): a price line per CRM product (cost + margin or printed rate,
  revisions kept), margin ladder company → category → branch → customer → branch + customer with floors (`pb_pick()` pure),
  commodity recipes building the cost (a rate change reprices nothing; repricing review applies), import by code. Quotations
  get advice only for price-book logins; setting `enforce` = approve holds Mark sent below a floor until Approval matrix type
  `quote_floor` clears the exact lines (`pb_send_gate()`, never names figures). Minor units, basis points; nothing deleted;
  audit `pb_` chained. Tests PBK01–PBK10.
- **Courier register** (`modules/courier/`, `lib/courier.php`): parcels in (photo, damage photo when not OK, handed over
  once with a photo — or collected by a colleague — or returned / refused) and out (booked with a photo, dispatched once);
  one entry per direction + branch + courier + AWB unless a reason keeps both; photos re-drawn and stamped, kept in the
  database, bytes removed after `keep_months` (rows stay). My couriers = own parcels only; "Courier received" spoken by the
  browser (`assets/courier-say.js`, count + id only). Never the delivery person's photo / ID / phone, never charges. Audit
  `cour_` chained. Tests CO01–CO09.
- **Uniform, PPE & quarters** (`modules/uniform/`, `lib/uniform.php`): items by item + size + branch; stock is the sum of the
  ledger (`unf_move.delta`), never stored; issue / return on numbered slips, never above stock or above what the person
  holds; every movement and bed names on whose instruction; entries confirmed by a confirm-role holder (never their own);
  wrong lines reversed, never deleted; next set due, leavers still holding; quarters rooms and beds (one bed a person,
  never over the beds). My kit & room = own only. Audit `unf_` chained. Tests UN01–UN09.
- **Stationery requests** (`modules/stationery/`, `lib/stationery.php`): own request → approver role, or the Approval matrix
  (type `stationery`, decision reflected back while pending) → store issues per line. Nobody decides / issues their own.
  Audit `stn_` chained. Tests STN01–STN05.
- **Celebration cards** (`modules/celebrate/`, `lib/celebrate.php`, `assets/celebrate.js`): birthdays / work anniversaries coming
  up (birthdays never show a year or age); card designed and drawn in the browser, downloaded there — no picture kept; one live
  card per person + occasion + year; private links (hash only, end, withdraw, view count); colleagues' wishes (one each, never
  on their own card, flagged words wait for HR). Nothing deleted. Tests CEL01–CEL09.
- **Documents before the offer** (Candidate portal, `lib/cand_docs.php`): HR asks a candidate for documents (new link,
  emailed when email is on); the candidate uploads per item, may say "does not apply" where allowed, types bank details
  (sealed, masked hint), sends to HR once every required item is there; HR verifies or asks again. Verified files copy
  once into the joiner's KYC documents; bank details become a KYC change the KYC desk still verifies. Labels from the
  country's KYC pack; never a national ID number. Tests CD01–CD09.
- **Shell, lists and dashboards** (`lib/ui.php`, `assets/shell.*`, `assets/tables.js`, `lib/dash.php`): one shell on every
  page — side menu (find, folding groups, icon rail), top bar (where you are, search, light / dark, account menu), phone
  dock; a module's own "for me" entry is never listed twice. Every list with 6+ rows gets find, column filters, sort,
  columns, 5 / 15 / 20 / 50 / All, CSV (page only; opt out with class `no-tools`). **Dashboards** (`modules/dash/`): cards
  by area, each behind its source module, money cards only for `money_roles` and the source's own rule; each login
  arranges its own (`user_pref`); HR figures stay on the MIS screen. A new module with useful figures adds one card in
  `dash_cards()`. Tests UX201–UX208.
- **Web front end** (`web/` → built to `app/`, `api/v1/me.php`, `lib/web_api.php`): Ant Design Pro v6 shell beside the classic
  pages. Signed-in only; the menu is exactly `module_menu($u)`; the login is shown as name / username / roles / owner /
  preview role — never email, employee code, branches or pay. Modules without a Pro screen open their classic page; a
  rebuilt screen = a route in `web/config/routes.ts` + one `WA_PRO_PAGES` line + a JSON API behind the module's own gate.
  `app/` is never committed: Deploy builds it. Classic account menu shows "New look (preview)" once it is built. Tests WEB01–WEB09.
  **API pattern** (`lib/api.php`): `api_start()` → the module's own gate → `api_input()` (POST: JSON + X-CSRF) → `api_out()` /
  `api_fail()`. A rebuilt screen reuses the classic page's rule function (e.g. `emp_list()` serves both Employee master lists)
  and sends only the classic screen's columns. Rebuilt so far: Employee master list (`api/v1/employees.php`) and record
  (`api/v1/employee.php`: view by data class — personal only with that right —, add, edit, change code, switch off / on, team,
  history; writes only through `emp_check` / `emp_save` / `emp_recode` / `emp_switch`); import and CSV still open the classic
  page. Tests WEB10–WEB17, WEB23–WEB27.
  **Colour themes** (`ORG_THEMES` in `lib/org.php`, `wa_theme()`, `api/v1/prefs.php`): preset themes (brand = the organisation's
  own colours) in light / dark / system; the organisation default is setting `web_theme`; each login keeps its own pick in
  `user_pref` `web_look` (POST + CSRF, own login only; an access preview's pick is never saved). Tests WEB18–WEB22.
  **Cockpit Home** (`/home`, `api/v1/cockpit.php`, `lib/cockpit.php`): health index + scores, the brief and the late /
  coming-up alerts only behind the HR dashboard's gate (`mis_payload`); number cards only behind Dashboards' gate
  (`dash_allowed` + `dash_build`, money cards for money roles, the login's saved order); "waiting" alerts from `hm_waiting()`
  for every login. Scores are rules with their "how" line, never AI. A new score = one line in `ck_scores()`. Tests CKP01–CKP07.
  **Home styles** (Appearance → Home screen; organisation default setting `web_home`, own pick in `web_look`): Cockpit (the above
  plus the login's own day strip), My day (`ck_myday()` from `hm_payload()`: own punches, urgent tasks, own requests with their
  step, notices, announcements, quick actions, own waiting alerts — own data only), Simple (modules). "Auto" = `ck_auto_home()`:
  cockpit for Super Admin, CEO and anyone with the HR dashboard; My day otherwise. Tests CKP08–CKP09, WEB28.
- **Background jobs** (`lib/jobs.php`, `admin/jobs.php`, `tools/jobs.php`): every reminder / alert / outbox job is one line in
  `jobs_catalog()` (label, module, interval, lib, runner) and runs after a page has been sent (PHP-FPM / LiteSpeed hand the
  page over first; others run a few quick jobs), at most once a minute site-wide, each job claimed atomically; optional cron
  `tools/jobs.php`; setting `jobs_mode` page / cron. A new scheduled job = one catalog line, never a new cron script.
  Tests JOB01–JOB07.
- **Bring in data** (`admin/data_import.php`, `lib/data_import.php`): a new organisation's records from its spreadsheets —
  employees + reporting lines and holidays through their modules' own imports; leave opening balances (`lv_adjust`), salary
  and pay settings (`pay_profile_save`), shifts (`shift_save`), bank & ID details (a KYC change with `user_id` 0 and
  `sent_by` = the importer — the KYC desk verifies, never the importer; verified values never replaced). Template → Check
  (writes nothing; plan sealed in the session, own login, 1 h) → Save ticked rows; same file again = "Same"; matched by code,
  a name must be the same person; own record and other branches left out; file never kept; `data_import` log counts only.
  Each kind behind its module and its HR rule. Tests DI01–DI08.
- **Go-live checklist** (Project guide `admin/guide.php`, `lib/golive.php`): every line closes by itself from the database or
  config.php (`gl_facts()` → pure `gl_steps()`), never ticked by hand; a switched-off module drops its lines; "cannot tell
  here" lines are not counted; each open line says why and links to where it is done. The Super Admin's home shows "n of m"
  until done. `deploy/backup.sh` records `backup_last` so the backup line can close. A new must-do step = one fact + one line.
  Tests GL03–GL04, GL09–GL11.
- **Backup & restore** (`admin/backup.php`, `lib/backup.php`): Super Admin downloads the whole database (files live in it) as one
  file encrypted with a passphrase (libsodium Argon2id + XChaCha20-Poly1305 secretstream, 64 KB chunks: a wrong passphrase,
  a changed byte or a cut file is refused); the passphrase is never kept; the sealing key goes in only when ticked; the plain
  head holds no names or data. Restore = owner only, password again: checked and loaded into `rst_` copies (live untouched,
  counts must match, an owner login must be in it, a newer version's backup refused, rows by column name — no SQL from the
  file), then one RENAME swaps all tables (replaced data kept as `old_` for Undo), everyone signed out. `schema_migrations`,
  `backup_log`, `restore_state` are never replaced. No foreign keys may be added (the swap relies on it). Tests BK01–BK09.
- **Recruitment filters and sort** (`lib/rc_find.php`, Recruitment → All candidates, each position's board): several filters at
  once (position, branch, stage, source, location, experience, notice, received dates; pay ranges and pay sorts only for
  `data_allowed('pay')`), blanks never match a range and sort last; pure functions, read only. Test RCF01–RCF06.
- **Hiring insights** (`lib/rc_insights.php`, Recruitment → Insights; people who run the pipeline or approve requisitions):
  funnel, time in stage, where and why applications ended, offers, sources, open positions by age, CSV. Counts and days
  only — never a name, contact, rating or pay. The path is read from `rc_log`, so a new stage action must be logged there.
  Reasons are settings (`reject_reasons`, `decline_reasons`). Tests RCN01–RCN06, RCN09.
- **Reference checks** (`lib/rc_refs.php`, candidate page): recorded by the team, nothing is sent; setting `refs_min` (0 = off)
  puts `rcr_gate()` before an offer; an approver may go ahead with a reason (`rc_offer_override`). Blanked by an erasure
  request. Tests RCN07–RCN08.
- **Certifications & expiry** (`modules/certs/`, `lib/certs.php`): linked by `emp_id`, branch scope, never one's own; reminders
  once per step per end date (`emp_cert_alert`), job `certs`; scans in the database; kinds, days and roles are settings.
  Tests CRT01–CRT08.
- **Family & nominations** (`modules/family/`, `lib/family.php`): linked by `emp_id`; every save is a new version, never changed in
  place; branch scope, never one's own, personal data class needed; the person confirms or asks for a correction. Printed wording:
  settings, else the rule pack's `nomination`, else neutral. Send notices with `module_notify()` (loads what it
  needs, respects the Notifications switch); a module's keepers come from `module_logins()`. Tests FAM01–FAM10.
- **HR worklist & Employee 360** (`modules/worklist/`, `lib/worklist.php`): read-only and stores nothing; each check and card goes
  through `wl_from()` (source module on, open to the login) plus that module's own rule; never amounts, ID numbers, notes or
  ratings; branch scope, never one's own record, leavers out. A new module with something HR must chase adds one line in
  `WL_CHECKS` or one `$add()` card. Tests WL01–WL09.
- **Request desk** (`modules/requests/`, `lib/requests.php`): teams (`rq_team` / `rq_member`, leads) handle the requests of their
  categories; anyone in a team opens the desk (`rq_ctx()`), the HR desk roles see every team's in their branches. `rq_can_work()`
  is the one rule: never one's own request, salary categories only with the pay data class or Payroll itself, confidential = handler + leads + HR
  desk, referred = HR desk only. The handler never closes: the person confirms, or `rq_tick()` closes after no reply. Targets run
  in office hours without weekly offs and holidays and stop while the person or an approval is awaited (`rq_set()` is the only
  place that writes a status). Notices never carry the text; a confidential one not even the subject. Nothing deleted; audit
  `rq_` chained. Tests RQD01–RQD12.
- **Worker bank account request letter** (`lib/prd_letter.php`, Production → worker → Bank account request letter): print view
  only, nothing stored, audited `prd_bank_letter`; banks and own wording are Production settings — never a bank typed in code.
  Test PW42.
- **Courier receiver warnings**: the picker marks people with no linked login and shows department / branch; after a parcel is
  recorded the desk is told plainly whether the person was notified (`cour_notified_msg()`). Test CO12.
- `needs` keeps dependencies honest: switching on pulls them in; switching off is refused while a dependant is on.

## Organisation values come from settings
- Company name, logo, colours, country, time zone, currency, year start → `org()`.
- **One clock:** `org('timezone')` is PHP's clock and the database session's (`wn_tz_apply()` on every connection, again on a
  change), so `date()`, `strtotime()`, `NOW()` and `CURDATE()` are local time. Never add an offset by hand. Test TZ01–TZ04.
- Branches (with other spellings) → `branches()`, `branch_label()`. Never type a branch, state or city in code.
- Country rules (social security, provident fund, tax slabs, professional tax, leave law) → rule packs
  (`docs/RULE_PACKS.md`), chosen by `org('country')` and the branch's `state`.
- A rule decided for one company in the reference build becomes a setting with a neutral default.

## Data protection
- Deny by default. Employee-only logins (`self_only()`) see only their own records.
- Data classes (`config/rbac.php` → `data`): pay and bank only for the listed roles, widened person by person by the
  Super Admin. ID numbers and bank details are sealed at rest (`seal()`), shown masked (`mask()`).
- Nothing important is hard-deleted: switch off with a reason; logs are append-only.
- Audit lines carry ids, field names and counts — never values of ID numbers, bank details or amounts.
- Sensitive audit families are hash-chained (`AUDIT_CHAINED_PREFIXES`); add a prefix when a new family lands.

## Email and sign-in
- Every email goes through `mail_queue()` / `mail_queue_send()` (outbox, retried) or `mail_send_now()` (sign-in codes,
  logged without the body) — never PHP `mail()` or a second client. Mail secrets live in `config.php` only.
- A staging copy (`'stage' => true`) sends nothing.
- 2-step sign-in: the session is signed in only by `login_finish()`, after the code when `tfa_decide()` asks for one.
  Only an HMAC of a code is kept; the trust cookie is signed over the login and its password hash.

## Code
- PHP 8, `declare(strict_types=1)`, PDO prepared statements only, every table `DEFAULT CHARSET=utf8mb4`.
- Schema changes are new files in `db/migrations/` (never edit an applied one). No DDL inside a transaction.
- Forms carry `csrf_field()`; handlers call `check_csrf()`. Output through `h()`.
- Pure rule functions + thin pages, so rules are testable without a database. Tests go in `tests/cases/<ID>.php`.
- Synthetic data only in tests (`TEST –` names, example.com addresses).
- `install.php` never deletes itself (hosting malware scanners remove self-deleting PHP).

## Porting from the reference build
See `docs/PORTING.md`. Logic only, never data; one module per pull request; spec in `modules/<key>/NOTES.md`
updated with what was ported and what became a setting.
