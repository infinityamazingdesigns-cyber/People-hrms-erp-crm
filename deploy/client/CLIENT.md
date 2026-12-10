# {{NAME}} — go-live plan

Everything an organisation fills in lives in the product's settings, never in code. Work down the phases; the
**Project guide → Go-live checklist** inside the site ticks itself as each step is done.

## Phase 0 · Server (½ day)
- [ ] Domain with HTTPS. PHP 8.1+ (pdo_mysql, gd, zip, curl, mbstring, openssl, fileinfo); MySQL 5.7+ / MariaDB 10.4+.
- [ ] Empty database + user with full rights on it.
- [ ] Deploy (README: shared hosting, Docker or VPS) and open `/install.php`:
      database · organisation name · country · currency · time zone · year start month · branches (Name | State | City) ·
      modules at launch · owner (permanent Super Admin) name, email, password.
- [ ] Copy `config.php` to a safe place now — it holds the sealing key; without it sealed ID / bank data cannot be read.
- [ ] Email: SMTP or Google service account in `config.php` (docs/DEPLOY.md → Email). Test on Email & 2-step.
- [ ] Scheduled jobs: `deploy/crontab.txt` (Docker: the `cron` service does it).
- [ ] Nightly backup: `deploy/backup.sh` (database + config.php + uploads, 30 days).

## Phase 1 · Organisation (1 day)
- [ ] Organisation settings: legal name, address, logo, colours, HR support email, date format, week start.
- [ ] Branches: other spellings, shift times, weekly offs, location + radius for phone punches.
- [ ] Departments and designations (with grades).
- [ ] Modules: switch off what is not used; set which roles open each module; per-person exceptions.
- [ ] Privacy notice and terms (Administration → Legal pages); sign-in pictures and layout.

## Phase 2 · People and access (1–2 days)
- [ ] Employees: import the list (CSV / Excel) or add people; reporting managers; joining dates.
- [ ] Users & access: HR Manager, a second Super Admin or CEO, Accounts, managers; link each login to its employee code;
      branch scope where a login works for some branches only.
- [ ] Data classes: who sees pay and bank details (Super Admin widens person by person).
- [ ] Access preview: open the site as each role to check what it sees.

## Phase 3 · Time and leave (1 day)
- [ ] Holidays for the year, per branch. Shift rules for people who differ from their branch.
- [ ] Leave types: paid / unpaid, yearly days, carry forward, who approves; opening balances.
- [ ] Attendance: phone punch on / off per branch, selfie, geofence; biometric machines (ADMS push to `/iclock`, or API key).
- [ ] Payroll close: who closes the month for corrections.

## Phase 4 · Pay and money (1–2 days)
- [ ] Payroll rules for the country pack (social security, provident fund, professional tax by branch state), CTC per
      person, who checks / confirms / releases, payslip release, bank file format.
- [ ] Statutory registrations and due dates. Full & final settlement rules.
- [ ] Expense claims and vendor bills: categories, approvers, pay modes. Branch day book.
- [ ] Finance: tax registrations, bank accounts (sealed), team, voucher approval limit, chart of accounts, ledger
      mapping, opening balances; then bring in payroll / claims / bills / orders as drafts.

## Phase 5 · Hiring, onboarding, growth (as needed)
- [ ] Careers page and job board, application form, candidate portal, recruitment pipeline and letters (templates,
      signatories, approval).
- [ ] Onboarding checklist, probation (months, review steps), induction, aptitude tests, training register.
- [ ] Performance (KRA sheets), feedback & conduct (code of conduct, letter templates), help desk topics.

## Phase 6 · Sales and operations (as needed)
- [ ] CRM: customers import, products, order steps, couriers with tracking pages, quotation format and terms.
- [ ] Enquiries and marketing (lead form key, campaigns), complaints & CAPA.
- [ ] Purchase (approvers, limits, vendor checks), stock (items, branches as stores), production, contracts.
- [ ] Front desk: visitors, staff movement.

## Phase 7 · Go live
- [ ] Every line of the go-live checklist is ticked.
- [ ] A staging copy (`'stage' => true`) for trying changes — it sends no email or message.
- [ ] Short training per role; announce the sign-in link; keep the old process one more month in parallel for payroll.
