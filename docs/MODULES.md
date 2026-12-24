# Modules

Generated from `config/modules.php` by `php tools/gen_docs.php`.

**70 modules** — 70 ready · 0 porting · 0 planned

## For me

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|

## Administration

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Organisation settings** `org` | Company profile, logo, colours, time zone, currency, branches, departments, designations. | — | Super Admin | Ready |
| **Modules** `modules` | Switch modules on / off and choose which roles and people may use each one. | — | Super Admin | Ready |
| **Users & access** `users` | Logins, roles, branch scope, password resets, deactivation. The owner can never be removed. | — | Super Admin, HR Manager | Ready |
| **Audit log** `audit` | Every sign-in and change, sensitive actions on a tamper-evident hash chain. | — | Super Admin | Ready |
| **Project guide** `guide` | Setup checklist, module catalog and how each module works. | — | Super Admin, HR Manager | Ready |
| **Email & 2-step** `email` | Outgoing mail (Google Workspace or SMTP), outbox with retries, 2-step sign-in codes. | — | Super Admin, IT Admin | Ready |

## People

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Employee master** `employees` | One record per person: code, name, department, designation, branch, joining, status, leavers. | — | Super Admin, HR Manager, HR Operations | Ready |
| **Org chart** `orgchart` | Reporting lines for everyone; vacant seats and exits visible to HR only; drag to re-arrange. | employees | Super Admin, HR Manager, CEO / Director, Manager, Employee | Ready |
| **My profile** `profile` | Each person fills their own details; HR verifies before anything changes. | employees | Employee, Manager, HR Manager, HR Operations, Super Admin | Ready |
| **KYC & bank** `kyc` | Tax ID, national ID (last 4 only), social-security / PF number, bank — sealed at rest, masked, verified by HR. | profile | Employee, HR Manager, HR Operations, Super Admin | Ready |
| **Letter desk** `letters` | Offer, appointment, confirmation, increment, relieving letters; approval, signed PDF, verify code, e-acceptance. | employees | Super Admin, HR Manager, HR Operations, CEO / Director | Ready |
| **Group insurance** `insurance` | Health / accident / life policies with their copy and renewal reminder; who is covered, card numbers, nominees; insurer's list matched to codes; policy copy requests. | employees | Super Admin, HR Manager | Ready |
| **Certifications & expiry** `certs` | Licences, permits and certificates people hold, with scans and end dates; reminders before each one ends and once it has. | employees | Super Admin, HR Manager, HR Operations | Ready |
| **Family & nominations** `family` | Family members and nominees with shares and guardians, a declaration to print and sign, each person's own confirmation, who is still missing, and every earlier version. | employees | Super Admin, HR Manager, HR Operations | Ready |
| **HR worklist & Employee 360** `worklist` | One list of what is missing or due across people's records, most urgent first, and one read-only overview of a person from every module you may open. | employees | Super Admin, HR Manager, HR Operations | Ready |
| **Request desk** `requests` | People ask, the right team answers: categories with their own team, targets in office hours, reminders when late, confidential and salary requests kept apart, saved answers, reports. | employees | Super Admin, HR Manager, HR Operations | Ready |

## Attract & hire

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Recruitment pipeline** `recruitment` | Requisitions, vacancies, candidate pipeline, interviews (tracks, rounds, scored evaluations, calendar, tasks), offers, ATS match score. | employees | Super Admin, HR Manager, HR Recruitment, CEO / Director, Manager | Ready |
| **Careers page** `careers` | Public job board + application form, CV reading on the server, consent, spam checks, employer ratings. | recruitment | Super Admin, HR Manager, HR Recruitment | Ready |
| **Candidate portal** `candidates` | Private link per applicant: stage, interviews, letters, documents — no password. | recruitment, letters | Super Admin, HR Manager, HR Recruitment | Ready |
| **Recruitment intelligence** `recintel` | Institutes, consultants and contractors with list import, companies, recruitment projects, vacancies with job codes, outside hiring trends. | recruitment | Super Admin, HR Manager, HR Recruitment | Ready |

## Onboard & grow

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Onboarding** `onboarding` | Checklist per joiner from offer to first week; convert candidate to employee. | employees | Super Admin, HR Manager, HR Operations | Ready |
| **Probation** `probation` | Check-ins, manager review before the end date, HR confirms / extends. | employees | Super Admin, HR Manager, HR Operations, Manager | Ready |
| **Induction academy** `induction` | Levels with reading, video and a quiz, in order, for everyone or a department; progress per person, shown on onboarding. | employees | Employee, Manager, HR Manager, Super Admin | Ready |
| **Aptitude test** `aptitude` | Papers drawn from HR's question bank by job family and level, timed and scored on the server; the result goes to HR only. | induction | HR Manager, Super Admin, CEO / Director | Ready |
| **Training register** `training` | Trainings verified by HR, certificates, requests (manager → HR), feedback, peer sessions, yearly report + CSV. | employees | Employee, Manager, HR Manager, Super Admin | Ready |

## Time & attendance

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Attendance** `attendance` | Phone punch with live selfie + precise GPS, office geofence, register, corrections, month close. | employees, holidays, orgchart | Employee, Manager, HR Manager, Super Admin, CEO / Director | Ready |
| **Biometric machines** `biometric` | Machine-direct push (ADMS) from machines of any make, key-based punch API; punches join the attendance register. | attendance | Super Admin, HR Manager | Ready |
| **Shifts & weekly offs** `shifts` | Shift, flexible hours and weekly offs per person from a date, over the branch's; drives attendance late / early. | attendance | Super Admin, HR Manager, HR Operations | Ready |
| **Holiday calendar** `holidays` | Holidays by branch; drives attendance, payroll and the announcement board. | employees | Super Admin, HR Manager, Employee | Ready |
| **Leave** `leave` | Apply (day / half / time), manager → HR approval, balances, withdraw, handover, categories. | employees | Employee, Manager, HR Manager, HR Operations, Super Admin | Ready |
| **Staff movement** `movement` | Gate log of staff going out during working hours, late-return alerts. | attendance | Super Admin, HR Manager, CEO / Director, Reception / Security, Production Head | Ready |

## Pay & expenses

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Payroll** `payroll` | CTC structures, month run from attendance, statutory deductions by country/state rule packs, HR → CEO approval, bank file. | attendance, leave | Super Admin, CEO / Director | Ready |
| **Payslips** `payslips` | Released payslips, PIN-locked, print / save as PDF; the Super Admin chooses who sees their own. | payroll | Super Admin | Ready |
| **Full & final** `fnf` | Settlement for leavers, leave adjustment, documents, approval steps. | payroll | Super Admin, HR Manager, CEO / Director | Ready |
| **Statutory compliance** `statutory` | Portals, registrations, due dates, challans, month close, insurance cover — driven by a country rule pack. | payroll | Super Admin, HR Manager, Accounts / Payment | Ready |
| **Expense claims** `claims` | Multi-line claims with bills, HR audit → CEO approval → Accounts pay; drafts; duplicate checks. | — | Employee, HR Manager, CEO / Director, Accounts / Payment, Super Admin | Ready |
| **Branch day book** `daybook` | Daily cash sheet per branch: bills, dispatch, money received, petty cash, close the day. | — | Employee, HR Manager, CEO / Director, Super Admin | Ready |
| **Vendor bills (HO)** `vendorbills` | Rent, utilities and other branch bills paid from head office; repeating bills. | — | HR Manager, CEO / Director, Accounts / Payment, Super Admin | Ready |
| **Approval matrix** `approvals` | Route vendor bills and expense claims through approver steps by branch and amount; delegations, reminders, escalation, weekly summary, report. | — | Super Admin, CEO / Director | Ready |
| **Finance (books)** `finance` | Tax registrations, sealed bank accounts, approval rule; ledgers, vouchers with maker-checker, reversal, lock, day book, trial balance. | — | Super Admin, CEO / Director, Accounts / Payment | Ready |

## Performance & conduct

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Performance (KRA)** `pms` | Role sheets with weighted KRAs and KPIs, holders, self-evaluation, manager review, HR close, console + CSV. | employees | Employee, Manager, HR Manager, HR Performance & Training, Super Admin | Ready |
| **Feedback & conduct** `conduct` | Feedback notes, monthly check-ins, conduct cases with HR review and approval, replies, appeals, lapse, code of conduct. | employees | Employee, Manager, HR Manager, CEO / Director, Super Admin | Ready |

## Assets & IT

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Asset register** `assets` | Laptops, phones, SIMs, office assets; allot / return; no deletion; yearly audit; IT accounts. | employees | Super Admin, HR Manager, IT Admin | Ready |
| **Uniform, PPE & quarters** `uniform` | Uniform, safety gear, bags and diaries by item + size + branch: stock from the ledger, issue / return slips on whose instruction, confirmation, next set due, leavers still holding; staff quarters rooms and beds. | employees | Super Admin, HR Manager, HR Operations, Store, CEO / Director | Ready |
| **Stationery requests** `stationery` | Employees ask for stationery; an approver (or the Approval matrix, type "Stationery request") decides; the store issues what was given per line. Register + CSV. | employees | Super Admin, HR Manager, HR Operations, Store, CEO / Director | Ready |
| **Office registers** `officereg` | Counted property each branch holds, and the office library: books, copies, lending and history. | employees | Super Admin, HR Manager | Ready |

## Communication

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Celebration cards** `celebrate` | Birthday, work anniversary and other cards: coming-up list, designs, openings, effects, message, download as a picture (made in the browser), private share links, colleagues' wishes. | employees | Super Admin, HR Manager, HR Operations, CEO / Director | Ready |
| **Announcement board** `board` | Announcements, pictures, birthdays, who is on leave, holidays, daily challenge. | — | Employee, Manager, HR Manager, Super Admin, CEO / Director | Ready |
| **Team chat** `talk` | One-to-one and group chat, files, read receipts, admin policies; nobody reads chats they are not in. | — | Employee, Manager, HR Manager, Super Admin, CEO / Director | Ready |
| **Video meetings** `meet` | Browser-to-browser video, screen share, waiting room, transcript, minutes. | talk | Employee, Manager, HR Manager, Super Admin, CEO / Director | Ready |
| **Tasks** `tasks` | Personal and assigned tasks, approval loop, reminders, repeat, voice entry, calendar. | — | Employee, Manager, HR Manager, Super Admin, CEO / Director | Ready |
| **Help desk** `helpdesk` | Answers on policies and screens in several languages, team contacts, office locations. | — | Employee, Manager, HR Manager, Super Admin | Ready |
| **Inbox** `inbox` | Your own company mail (Zoho Mail, Gmail), Zoho Cliq and WhatsApp Business, read and answered here; each login connects its own. | — | Super Admin | Ready |
| **Browser notifications** `notify` | Web push per device; text fetched with the person's own sign-in. | — | Employee, Manager, HR Manager, Super Admin | Ready |

## Front desk & security

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Visitors** `visitors` | Desk, expected visitors, groups, host answer (desk or host), pass, register + reports, retention + removal. | — | Super Admin, HR Manager, Reception / Security, CEO / Director | Ready |
| **Courier register** `courier` | Parcels received for people and sent by them: photos, hand-over once (or a colleague collecting), returns, dispatch, duplicate AWB check, register + CSV, photo retention. | — | Super Admin, HR Manager, Reception / Security, CEO / Director | Ready |

## Sales & CRM

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **CRM & orders** `crm` | Customers, products, duplicate check, imports; orders, readiness blockers, dispatch, consignments, customer tracking link, same-day score. | — | Super Admin, CEO / Director, Sales, Store | Ready |
| **Enquiry register** `enquiries` | Enquiries with stages, quotations, follow-ups due, owners, notes, repeat check, reports, import; won → CRM order. | crm | Super Admin, CEO / Director, Sales, Marketing, Manager | Ready |
| **Quotations** `quotes` | Numbered quotations per branch, tax split by country rules, other charges, revisions, print / PDF, won → order, enquiry kept in step. | crm, enquiries | Super Admin, CEO / Director, Sales | Ready |
| **Price book** `pricebook` | Cost-plus price per product with revisions, margin ladder (company → category → branch → customer) with floors, commodity-built costs and a repricing review, advice and a floor rule on quotations, import. | crm | Super Admin, CEO / Director | Ready |
| **Marketing & ROAS** `marketing` | Campaigns with codes and tracked links, ad spend typed or imported, leads (form hook, file, staff) into enquiries, consent per number, orders → campaigns, ROAS, content plan. | crm | Super Admin, CEO / Director, Marketing | Ready |
| **Complaints & CAPA** `quality` | Complaints and internal problems with a fixed flow, owners and target dates, evidence, repeat suggestions, CAPA with 5 whys, actions and an effectiveness check, reminders, dashboard. | crm | Super Admin, Quality, CEO / Director | Ready |

## Operations & supply

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **Stock & inventory** `stock` | Items, insert-only ledger, goods in / out, transfers, counts, reversals, bills of materials, production, CRM dispatches off stock, statement, reorder. | — | Super Admin, Store, CEO / Director | Ready |
| **Purchase & procurement** `purchase` | Requisitions, vendor master, comparisons, PO approval, goods received + QC, vendor invoices with 3-way match and payments, vendor scorecards. | quotes, stock | Super Admin, Buyer, CEO / Director, Store, Quality, Accounts / Payment, Manager, Production Head, Employee | Ready |
| **Production workers** `production` | Own register of hourly / piece-rate workers, hours grid, piece work by type, rate history, advances ledger, separate pay run with confirm / reopen. | — | Super Admin, Production Head | Ready |
| **Third parties & contracts** `contracts` | Vendors, contractors and consultants with sealed tax / registration numbers, contacts, compliance documents with expiry, agreements with versioned PDFs and approval bound to the file, amendments, reminders. | — | Super Admin, HR Manager, CEO / Director | Ready |

## Insights

| Module | What it does | Needs | Default roles | Status |
|---|---|---|---|---|
| **HR dashboard (MIS)** `mis` | Headcount, joiners / exits, notice, attrition and retention, trend, by branch / department, attendance and leave totals, probation, pending work by desk, statutory dues — counts only. | employees | Super Admin, HR Manager, CEO / Director | Ready |
| **Dashboards** `dash` | Cards from every module the login may open — people, time & leave, money, sales, operations, service — with period and branch filters; each login arranges its own cards. | — | Super Admin, CEO / Director, HR Manager, Accounts / Payment | Ready |
| **My day** `myday` | Each person's own day: today's punches, every request of theirs on one tracker, letters, tasks, notices, quick actions — own data only. | — | Employee, Manager, HR Manager, Super Admin | Ready |
| **Lite mode** `lite` | Small server-built pages for slow internet (chosen at sign-in): home, punch, own attendance, leave, attendance corrections, letters — same rules as the full screens. | — | Employee, Manager | Ready |
