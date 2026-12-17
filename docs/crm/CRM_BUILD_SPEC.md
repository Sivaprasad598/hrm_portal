# Arowana CRM: Build Specification (ours)

| | |
|---|---|
| Document | CRM-BUILD-001 |
| Version | 0.1 draft, 09 Dec 2026 |
| Source | ARO-CRM-SRS-001 v1.1 (`development_resourses/crm/crm_development_doc.pdf`) |
| Status | **For review.** Becomes the locked requirement once every decision in section 9 is answered and section 11 is signed. |
| Scope of this version | Leads, Tenders, Opportunities, Quotes, Purchase Orders (the five records the portal does not have), plus the shared foundation they need, and closing the Work module first. |

The SRS describes the whole CRM. This document says **what we build, in what order, on which branch, and how
each piece is accepted**. Where it differs from the SRS, the difference is stated and needs approval (section 9).
Once locked, any change to it is a new version with a revision line, not an edit in passing.

---

## 1. What we build, in order

| Phase | Branch | Delivers | Depends on |
|---|---|---|---|
| 0 | `hrm_v2_project_tracker` (current) | **Close the Work module**: test sheet run, bugs fixed, signed off, pushed | — |
| 1 | `hrm_v2_crm_foundation` | Shared CRM base: settings, service lines, numbering, financial year, currencies, CRM roles and permissions, activities, files, audit trail, approvals, account fields needed by CRM (Client Code, GST, owner) | Phase 0 pushed |
| 2 | `hrm_v2_crm_leads` | **Leads** (form, service questionnaires, statuses, fit score, duplicates, assignment and handoff, nurture, convert) | 1 |
| 3 | `hrm_v2_crm_tenders` | **Tenders** (register, Go/No-Go approval, deadlines, documents, award → opportunity) | 2 |
| 4 | `hrm_v2_crm_opportunities` | **Opportunities** (pipeline Kanban, stages and gates, technical review) and **Quotes** (versions, GST, margin, approval, PDF) | 2 |
| 5 | `hrm_v2_crm_purchase_orders` | **Purchase Orders** (milestones, Finance verification, award → Closed Won → Work project + handoff checklist) | 4 |

Later (not in this version, listed so nothing is lost): Client 360 and lifecycle, vendor empanelment,
change orders and submissions, invoice upgrades (multi-project lines, PO check), payments, BD targets,
dashboards, ERP / e-invoice / email / WhatsApp integrations, Tekla register migration.

Each phase is finished (tested, signed off, pushed) before the next branch is cut, so a branch never has
to carry another branch's unfinished work.

---

## 2. Ground rules (apply to every phase)

1. **Codebase lock.** The code is locked at `1552063`. CRM code lives in **new folders**
   (`app-modules/<Name>/`), new migrations and new views. An existing file is touched only when there is no
   other way (for example one line to register a module), and that is listed in the session change log.
2. **Every DB change is an idempotent migration**, including menus, permissions, roles and settings rows.
3. **Pages follow `docs/PAGE_RULES.md`**: AJAX content swap, top-right buttons + Filters, auto-applying
   filters, side panels for add / edit, JSON saves, phone width. Recruitment is the reference.
4. **UI naming:** Division / Sub Division, never Department.
5. **No real mail, no schedulers locally.** Reminders are built as scheduled commands but only tested
   by calling them directly; mail stays on `log`.
6. **Tests do not leave data behind**: rolled-back transactions or kernel requests; browser checks
   never press real save buttons.
7. **Change log** per session in `change-log/YYYY-MM-DD.md` (DB changes, existing files modified, new files).
8. **Nothing is committed or pushed without the word "push".**

---

## 3. Branch and release plan

```
hrm_v2_project_tracker ── Phase 0: Work closed, pushed ──┐
                                                          └─ hrm_v2_crm_foundation ─ merge ─┐
                                                                                            └─ hrm_v2_crm_leads ─ merge ─┐
                                                                         ┌──────────────────────────────────────────────┘
                                                                         ├─ hrm_v2_crm_tenders ─ merge
                                                                         └─ hrm_v2_crm_opportunities ─ merge ─ hrm_v2_crm_purchase_orders ─ merge
```

- Each module branch is cut from the base **after** the previous phase is merged and pushed.
- A module = one folder `app-modules/<Name>/` (own ServiceProvider, routes, controllers, services, views)
  + its migrations in `database/migrations/` named `2026_12_xx_2xxxxx_crm_<module>_*.php`.
- Merge = fast-forward or a single merge commit into the base branch after the phase's test sheet is
  fully passed; the base branch is what goes to the server.
- Server roll-out per phase: upload files, `php artisan migrate --force`, `php artisan view:clear`,
  `php artisan route:clear`. Every phase's migrations are additive (no drops, no renames), so a phase
  can be rolled back by hiding its menus.
- The old Worksuite `hrm_v1_module_leads` branch (leads / deals / proposals) is **not merged**; see D1.

---

## 4. Phase 0: close the Work module

Work = Projects, Tasks, Task Board, Timesheet, Weekly Timesheets, Contracts, Project Dashboard,
Resource Planner, Employee KPIs, My Work, project tabs (Tracker, Profitability), Settings → Project Tracker.

1. Test sheet: `testing/Work_Module_Test_Cases_Dec_2026.xlsx`, same columns as the team's
   ERP QA tracker (Test Case ID, Module, Sub Module, Scenario, Steps, Data, Expected, Actual, Result,
   Tester, Bug ID …). Test cases `WRK-001` onward.
2. QA runs the sheet on the local copy (or a staging copy), fills Actual / Result / Bug columns.
3. Bugs are fixed on `hrm_v2_project_tracker` (Work is inside the agreed scope), retested, marked in the sheet.
4. Exit: every case PASS or accepted as "later" by you; open Critical / Major bugs = 0.
5. Push on your "push", then the Work module is frozen like the rest of the lock: new CRM work does not
   change Work code except through the defined hand-off in phase 5.

---

## 5. Phase 1: CRM foundation

Built once, used by every CRM module.

| Piece | What it is |
|---|---|
| CRM settings page | Settings → CRM: service lines, sources, currencies, numbering series, fit-score threshold, SLA days, approval thresholds, GST rates, payment terms. Admin-editable lists, no code change to add an option. |
| Service lines | GIS, Tekla, Revit (+ "Multiple"). Each line maps to one or more existing **project types** (Divisions) so that a won PO creates the right Work project type (see D3). |
| Numbering service | One service gives the next number per series and financial year (April–March): `LD-26-0001`, `TN-26-0001`, `OPP-26-0001`, `QT-26-0001-v1`, `PO-26-0001`. Locked row per series so two users never get the same number. Reset each FY unless switched off. |
| Currencies | INR, USD, EUR, NZD, AUD, GBP; amount stored with currency code, 2 decimals. Exchange rate entered manually per record where needed (no feed in this version). |
| Accounts (minimum) | The CRM's "Account" **is the existing Client**. New columns via migration on client side: Client Code (unique, upper case 2–12), organisation type, account owner, default currency, default payment terms, GST registration type (GSTIN and state code already exist). Contacts = existing `client_contacts` + contact role and "reports to". |
| Activities | One table for calls, meetings, emails, WhatsApp, site visits, notes; linked to account / contact / lead / tender / opportunity / quote / PO (polymorphic). Each can set the record's next action + date. |
| Files | One table for documents on any CRM record, by category, 15 MB each, PDF / DOC / XLS / JPG / PNG / DWG / IFC / ZIP. |
| Audit trail | Old value → new value, user, time, for stage, status, value, owner, dates, tax and amount fields on every CRM record. |
| Approvals | One small approval engine (request → approve / reject with comment, approver and date stored) used by Tender Go/No-Go, Quote approval and later CORs. Approvers come from settings (BD Master, Management). |
| Roles and permissions | New Worksuite-style permission module `crm` with entries per record (leads, tenders, opportunities, quotes, purchase_orders, crm_settings) and levels none / own / team / all; defaults per role set by migration (see section 8). |
| Menus | New sidebar heading **Sales** (Leads, Tenders, Pipeline, Quotes, Purchase Orders), added per role by migration; items hidden until their phase is merged. |
| Reminders | One scheduled command `crm:reminders` (follow-ups due, stale, SLA, deadlines, expiries). Not enabled locally. |

**Accept:** settings save; numbers come out in sequence and reset at FY change (tested with a fixed date);
a Client Code duplicate is refused; permissions hide menus and block URLs per role.

### 5.1 Phase 1 as built (branch `hrm_v2_crm_foundation`, 09 Dec 2026)

Built on the go-ahead "go with phase 1", using the recommendations for D1, D2, D3, D11, D13 (see section 9;
all are settings or additive data, so they can still be changed).

- Module `app-modules/Crm` (provider, routes, services, controllers, views); migration
  `2026_12_09_200001_crm_foundation.php`. No existing file changed.
- Screens: **Sales → Accounts** (list with filters and chips; side panel with Details, Activities, Files, History)
  and **Sales → CRM Settings** (General, Lists, Service lines, Numbering, Approvals).
- Permissions: `view_crm_accounts` (all / none; the sidebar reads it as on / off), `edit_crm_accounts`
  (all / own accounts / none), `manage_crm_settings` (all / none). Roles `bd_sdr`, `bd_sales`, `bd_master`
  added with the employee's access plus the CRM.
- Shared services for later phases: numbering, audit trail, activities, files, approvals (multi-level, by role,
  the approver decides themselves; a rejection needs a comment).
- Not yet: the `crm:reminders` command (nothing to remind until Leads exist; comes with phase 2); the
  Access screen (Settings → Access) shows the Sales pages under "Other modules" with one switch each, because
  its action list is a core file (`AccessCatalog`) - adding the CRM actions there is a one-line change in a
  locked file, to be done only on your say.
- Tests: 49 rule / access checks and 30 save checks (rolled back), browser check at desktop and phone width.
  QA sheet: `testing/CRM_Phase1_Foundation_Test_Cases.xlsx` (CF-001 … CF-040).

---

## 6. Module specifications

Field lists follow the SRS sections named in brackets. Only the differences and the build decisions are
written here; the SRS tables are the field reference.

### 6.1 Leads (SRS 3.1–3.8, 3.10–3.13)

**Records:** `crm_leads`, `crm_lead_answers` (questionnaire), activities, files.

- **Form** (side panel, sections): Ownership, Contact, Company, Address, Interest, Decision, Qualification,
  Follow-up, Notes. All SRS 3.2 fields. Company name is matched against existing clients as you type.
- **Questionnaire tab** appears when Service line is chosen: GIS 32, Tekla 34, Revit 29 questions (SRS 3.3).
  Questions are defined in one config file per line (field, type, options, gate flag), so options can be
  changed without touching screens. Answers are stored as one row per question.
  For "Multiple", every chosen line's tab is shown.
- **Statuses and allowed moves** exactly as SRS 3.4, enforced on the server. Required-to-enter fields
  are checked on each move; the error names what is missing.
- **Fit score** (SRS 3.5) recalculated on every save; threshold from settings (default 60).
  A manager (BD Master) can move to Qualified below the threshold with a reason (logged).
- **Duplicates** (SRS 3.6): exact email → refused with a link to the existing record; phone last 10
  digits / domain / normalised company name → warning, "Create anyway" needs a reason and flags the lead.
- **Assignment** (SRS 3.7): rules in order: existing account owner → service line default owner →
  BD Master queue. (Region round-robin: later, see D6.)
- **Handoff:** marking Qualified creates an "Accept or reject" task for the sales owner, due in SLA days
  (default 2 working days). Accept → owner changes, "Book discovery" task. Reject → reason required,
  status Returned to research, SDR notified. Breach → BD Master notified.
- **Nurture:** reason + re-check date required; re-check creates a task; third cycle without progress
  asks "Disqualify or keep".
- **Convert** (Qualified only): one screen that creates or links the Client (account) and Contact(s) and
  creates the Opportunity at Discover (phase 4). **Until phase 4 is merged, Convert creates only the
  account and contact** and the lead keeps a "pending opportunity" flag; phase 4 picks these up.
- **Screens:** Lead list (filters: owner, status, service line, source, rating, budget status, follow-up due;
  saved views; bulk assign; export), lead detail (timeline, next-action banner, Convert / Nurture /
  Disqualify), import (XLSX template → preview with duplicates → import).
- **Not in this version:** campaigns as records (Campaign stays a text field), bulk email, email opt-out
  enforcement beyond a flag, Gmail / Outlook sync.

**Acceptance:** SRS AC-3.01 to AC-3.06, plus: questionnaire answers survive conversion; an SDR sees only
own leads; status moves not in the table are refused.

**As built (09 Dec 2026, branch `hrm_v2_crm_leads`):** module `app-modules/CrmLeads`, migration
`2026_12_09_300001_crm_leads.php`. Everything above is in, with these choices:
- "Own" leads = the owner, the SDR who added it, or the sales person it is handed to. The Leads menu is shown by
  role (the sidebar's permission rule cannot express "own"); the page checks the permission.
- Duplicate warning on an edit only when company, website, phone or email changed.
- Convert creates the client like Clients -> Add but with login disabled and no welcome email; the lead's activities
  move to the account's timeline. No opportunity yet (phase 4): the lead is marked "opportunity pending".
- Reminders are on screen (overdue / stale flags, "Waiting for me to accept", BD Master queue, SLA flag);
  the scheduled `crm:reminders` with emails is left for when mail is switched on (no local mail).
- QA sheet `testing/CRM_Phase2_Leads_Test_Cases.xlsx` (LD-001 … LD-037).

### 6.2 Tenders (SRS 3.9)

**Records:** `crm_tenders`, `crm_tender_progress` (status history), files, approvals.

- Created from a lead with Procurement type = Tender, or directly from the Tender register.
- Fields: identity, dates, money (estimated value, tender fee, EMD, EMD exemption), ownership,
  progress, document checklist (SRS 3.9 groups).
- Statuses: Identified → Go/No-Go Review → Documents in Preparation → Submitted → Under Evaluation →
  Clarification Requested → Qualified / Technically Disqualified → Financial Bid → Awarded / Not Awarded;
  Cancelled and On Hold from any open status.
- **Go/No-Go:** "Save & Request Management Approval"; Documents in Preparation is blocked until approved.
- Submitted needs actual submission date; Not Awarded needs loss reason + competitor.
- Awarded → creates or links the opportunity at Closed Won and starts PO / handoff (phase 5). Before
  phase 4–5 exist, Awarded only records the outcome.
- Register: filters type / status / month, deadline colour bands (overdue, ≤3 days, 4–5, >5),
  approval status.

**Acceptance:** SRS AC-3.07; deadline bands correct around today; alert at ≤3 days not yet Submitted.

**As built (10 Dec 2026, branch `hrm_v2_crm_tenders`, cut from `hrm_v2_crm_integration_phase2_final`):** module `app-modules/CrmTenders`,
migration `2026_12_10_500001_crm_tenders.php`. No branch had tender code to reuse; built on the Leads module's patterns
and the foundation services (numbering, approvals, audit, activities, files, meetings).
- **Register** (Sales → Tenders): KPIs (active, submitted, awaiting Go/No-Go, government / private, award rate), deadline
  bands (overdue, ≤3 days, 4-5, >5) as chips and row colours, status chips, filters (type, deadline month, bid owner,
  service line, search), Go/No-Go status per row, Excel export.
- **Form**: identity, dates (publication, pre-bid with link, deadline, submission), money (estimate, fee, EMD or
  exemption with its reason), bid owner, pending action, document checklist (CRM list `tender_document`); duplicate
  check (same reference no., or same title and authority / account) with "it is a different tender".
  **Save & Request Management Approval** registers and sends it to Go/No-Go Review in one step.
- **Moves**: as SRS 3.9, Cancelled and On Hold from any open status (On Hold resumes where it was). Go/No-Go Review asks
  the approvers (CRM setting `approval.tender_go.roles`, the CEO - D13); Documents in Preparation waits for the approval
  (AC-3.07); the approver decides on the tender or from My Day, never an admin on their behalf; a No-Go needs a reason;
  leaving Go/No-Go withdraws the open request. Submitted needs the actual date (not future); Not Awarded needs the loss
  reason and competitor; Cancelled a reason; Disqualified a note; Awarded keeps the LOA reference and value and is marked
  "opportunity pending" for phase 4.
- **Panel**: overview, documents (checklist + uploads), activities, meetings, progress (every status change), history.
- **From a lead** with procurement type Tender: "Register the tender" on the lead, the form filled from it; the lead
  shows its tender(s) and the tender's outcome lands on the lead's history.
- **Alerts** (`crm:tender-alerts`, hourly): deadline within 3 days (setting `tender.alert_days`) or passed and not
  submitted → bid owner and Sales Managers, in the bell and by email (setting `tender.alert_email`, D18), once a day;
  a Go/No-Go waiting more than a day → reminder to the approvers.
- **Elsewhere**: My Day shows approvals waiting for me and my tender deadlines; the daily digest counts them; Company 360
  lists the account's tenders (with Register).
- **Import**: template, preview (rule checks, duplicates in the sheet and on file), run; the sheet is kept in private
  storage until imported.
- Permissions `view_crm_tenders` / `edit_crm_tenders` (all / owned = bid owner or registrant), `add_crm_tenders`;
  approvers may always open a tender waiting for them. Lists: tender documents, loss reasons, cancel reasons.
- Tests: 53 rolled-back checks (rules, Go/No-Go, roles, register, import, alerts, lead link, My Day, 360).

**Add-ons (10 Dec 2026, same branch, migration `2026_12_10_500002_crm_tender_addons.php`):**
- **Rules**: Submitted with an incomplete checklist needs a "missing documents" note (setting `tender.require_checklist`);
  a result sets the EMD refund due date (30 days on); leaving Go/No-Go cancels the open approval.
- **Bid / No-Bid scorecard** (tab): 7 weighted criteria (25/20/15/15/10/10/5) → score and a recommendation
  (≥70 Bid, ≥50 Review, else No-Bid), shown to the Go/No-Go approver.
- **Company document library** (Sales → Tenders → Library): GST, PAN, ISO, experience certificates, balance sheets...
  with validity; private storage; expired documents cannot be attached; attaching ticks the checklist; expiry alert
  (`tender.doc_expiry_days`, 30).
- **EMD / security tracker**: EMD, PBG, tender fee per tender (mode, reference, bank, dates, refund state); a register of
  all securities with refund due / overdue; alert to bid owner and CFO when refund is due.
- **Corrigenda / amendments**: each one recorded; a new deadline moves the tender and notifies the bid team.
- **Pre-bid queries**: questions raised and answers received.
- **Bid team tasks**: assignee, due date, checklist item; done ticks the item; assignees may open the tender and see
  their tasks in My Day; due alert.
- **Result / bidders**: competitor bids, ranks, L1 and our gap to L1 %.
- **Dates**: technical and financial opening, bid validity (alert `tender.validity_alert_days`, 15); pre-bid date
  creates one planned meeting (purpose "Pre-bid").
- **Views**: Kanban board (drag to move; moves that need details open the form), calendar (deadlines, pre-bids,
  openings), portals list (4 seeded; "new tender from portal").
- **Sales Dashboard → Tenders tab**: totals, award rate, won value, average gap to L1, by authority, service line,
  value band, loss reasons, month.
- **Mobile API** `api/mobile/v1/crm/tenders`: list, approvals waiting, decide.
- Tests: 42 more rolled-back checks (tenders suite now 54).

### 6.3 Opportunities and technical review (SRS 5.1–5.3)

**Records:** `crm_opportunities`, `crm_opportunity_answers` (copied from the lead, editable),
`crm_technical_reviews`, activities, files.

- All SRS 5.1 fields. Requirement answers copied on conversion.
- Stages: Discover 20%, Solve 40%, Propose 60%, Negotiate 80%, Closed Won 100%, Closed Lost 0%
  (probabilities from settings; owner may override within ±20 points).
- Gates as SRS 5.2: hard blocks only for the essential evidence; softer gaps give a warning + task.
- Entering **Solve** creates a technical review task for the line's reviewer; reviewer records
  Feasible / Feasible with conditions / Not feasible, estimated man-hours, risks, assumptions.
  Propose is blocked without a feasible review and a decision maker (AC-5.10).
- Expected revenue = value × probability. Close-date changes are logged.
- Closed Lost needs loss reason (+ competitor and re-engagement date where relevant).
- Expansion / change-order opportunities link to a parent opportunity.
- **Pipeline (Kanban)** by stage with value and weighted value per column; filters owner, service line,
  close month; drag to move (gates still apply). Opportunity detail: requirement tab, documents,
  technical review, quotes, activities, stage-gate checklist.

### 6.4 Quotes (SRS 5.4)

**Records:** `crm_quotes`, `crm_quote_lines`.

- Quote No `QT-YY-####-v#`; a revision is a new version (earlier ones read-only), revision reason required
  from v2 (AC-5.11).
- Lines: service, description, HSN / SAC, unit, qty, rate, amount. Discount %, GST % (0 for export under
  LUT), tax amount, final amount. Estimated cost (internal + outsource) required; margin % before tax.
- **GST split** reuses the rule already in Finance → Invoices (same state → CGST + SGST, else IGST),
  so quote and invoice always agree.
- Statuses: Draft, Pending approval, Approved, Rejected, Sent, Revised, Accepted, Declined, Expired.
- **Approval matrix** from settings: discount above X %, margin below Y %, or value above Z → BD Master;
  above higher limits → Management (values: D9). Approved quotes are locked.
- PDF from a template on the company letterhead (same letterhead / stamp source as invoices);
  or upload the client-facing PDF.
- Validity reminder 5 days before expiry.

**Acceptance:** AC-5.11, AC-5.12; tax figures equal the invoice calculation for the same lines;
the SRS worked example (₹1,50,000 − ₹10,000, 18 %) gives ₹1,65,200.

### 6.3 / 6.4 as built (branch `hrm_v2_crm_opportunities`, 11 Dec 2026)

Module `app-modules/CrmOpportunities`, migration `2026_12_11_600001_crm_opportunities.php` (tables
`crm_opportunities`, `crm_opportunity_answers`, `crm_opportunity_progress`, `crm_technical_reviews`, `crm_quotes`,
`crm_quote_lines`; lists opportunity types / loss reasons / delivery terms; settings `stage.*`,
`opportunity.stale_days` 14, `quote.validity_days` 30, `quote.reminder_days` 5, `quote.sac` 998313; menus
Sales → Pipeline and Sales → Quotes). Safe to run more than once.

- **Opportunity** `OPP-YY-####`: the SRS 5.1 fields; probability = stage default (settings), owner may move it ±20;
  a foreign currency needs its rate to INR (pipeline figures are in INR); expansion / change order needs a parent.
  Every change of stage, owner, value, probability and the close / start dates is in History; each stage move in Progress.
- **Gates** (block = essential evidence; the rest are warnings listed on the move, kept on the progress row and sent
  to the owner and follow-up owner):

  | Move to | Blocks without | Warns about |
  |---|---|---|
  | Solve | description, value, close date, technical reviewer, questionnaire answers marked "needed" | location, competitor, requirement document, primary contact, decision maker |
  | Propose | feasible technical review **and** decision maker (AC-5.10) | assumptions, risks, input data on the review |
  | Negotiate | latest quote approved / sent / accepted, follow-up date | quote not marked sent, no validity |
  | Closed Won | PO / award reference or a PO document, start date, hand-off owner, final value | — |
  | Closed Lost | loss reason (+ competitor when lost to one); re-engage date optional → becomes the next step | — |
  | Back a stage | the reason | — |

  Closed Won marks "PO pending" (phase 5 adds the PO) and turns a Prospect / Dormant account Active / Reactivated.
  A Sales Manager may reopen a lost opportunity.
- **Technical review** (tab): created on entering Solve for the chosen reviewer (bell notice); the reviewer, or a
  Sales Manager, records scope, input data, accuracy / LOD, software, line notes (Tekla / Revit / GIS hints),
  man-hours, capacity, outsourcing, risks, assumptions, conditions and the outcome. The reviewer may open the opportunity.
- **Quote** `QT-YY-####-v#` from the opportunity: lines (service, description, SAC, unit, qty, rate), discount as % or
  amount, GST 0/5/12/18/28 or export under LUT (0 %, LUT reference), place of supply from the account's billing
  state → CGST + SGST or IGST exactly as the invoice computes it; estimated internal + outsourcing cost (required);
  margin = (value − cost) / value before tax. Live totals in the builder.
- **Approval (AC-5.12)**: on submit, discount > 10 %, margin < 25 % or value > ₹10 L → Sales Manager; above ₹50 L the
  CEO as level 2 (CRM Settings → Approvals). Within every limit it is approved on submit. Approvers decide themselves
  (not an admin for them), from the quote or My Day; rejecting needs a reason and sends it back as editable.
  Only the latest approved quote can be marked Sent; a quote is not approved without a feasible technical review.
- **Versions (AC-5.11)**: Revise (reason required) copies the latest approved / sent / rejected / declined / expired
  version to a new draft; the earlier one becomes Revised and read-only.
- **Cost and margin**: the preparer always enters the estimated cost. The margin shows to roles with `view_crm_margins`
  (Admin, CEO, VP, CFO, Sales Manager; changeable in Roles & Permissions) and, when CRM Settings → Approvals →
  "The quote preparer sees the margin" is Yes, to whoever may edit the opportunity (default No: the preparer sees only
  "Margin below the floor"). With no level-2 value set, the second approver signs every quote that needs approval.
- **PDF / preview** on the letterhead footer (company, address, contacts), watermark until approved; files tab for the
  signed / client copy.
- **Lead / tender links**: converting a lead makes its opportunity (Discover; account, contacts, line, value, competitor,
  answers and documents copied). An awarded tender moves its opportunity to Closed Won (or makes one); not awarded /
  cancelled / disqualified closes it as Lost. Leads and tenders from before this phase show "Make the opportunity".
- **Screens**: Pipeline board (value and weighted value per column, stale / overdue flags, drag opens the gate form),
  list (KPIs: open, value, weighted, overdue, won this year, win rate), Quotes register (latest versions, waiting for
  my approval, validity ending soon), opportunity panel tabs: overview, requirements, documents, technical review, quotes,
  activities, meetings, stage gates, progress, history. Excel export.
- **Alerts** `crm:opportunity-alerts` (daily 08:30, bell, once a day per person): stale deal (no activity 14 days) or next
  step overdue → owner and follow-up owner; quote validity ending in 5 days; approved / sent quotes past validity →
  Expired; technical review pending > 2 days; quote approval waiting > 1 day.
- Permissions `view_crm_opportunities` / `edit_crm_opportunities` (all / owned = owner, follow-up owner or creator),
  `add_crm_opportunities`, `view_crm_margins`.
- Tests: 78 rolled-back checks (rules, gates, AC-5.10/11/12, worked example, GST = invoice, two-level approval, margins
  hidden, lead / tender hooks, alerts, 40 pages per role, PDF); earlier CRM suites still pass (leads and tenders checks
  updated: the opportunity is now made instead of "pending").

### 6.5 Purchase Orders and award (SRS 5.5, 5.7)

**Records:** `crm_purchase_orders`, `crm_po_milestones`, `crm_po_projects` (one PO may fund several
projects), `crm_handoff_checklists`.

- All SRS 5.5 fields; Client PO number unique per account; PO document or award-evidence file required.
- Milestones: name, % of PO, amount (auto), trigger, due date; must total 100 % (AC-5.13).
- **Finance verification:** Pending → Verified / Rejected, by CFO / Finance only.
  Invoices can be raised only against Verified POs (enforced in Finance → Invoices; see 6.5 as built).
- **Saving a PO:** opportunity → Closed Won; account lifecycle → Active (customer since set);
  a **Work project is created** (existing `projects` table) with the next number of its series
  (`ARO-TK26-487`, `ARO-GS26-…`, `ARO-RV26-…`; D11), project type from the service line, client,
  budget = PO value, start date; requirement answers linked; handoff checklist created
  (SRS 5.7, AC-5.01 … 5.09). The project cannot move to In progress until the checklist is complete
  and accepted by the PE.
- This is the **only** place CRM writes into Work. It is done through a new service in the CRM module,
  not by changing Work code. The project's extra CRM fields (PO, quote, priority, PE, delay reason …)
  live in a new side table `crm_project_details` (1:1 with projects).

**Acceptance:** AC-5.13, AC-5.15; PO validity reminder 30 days before expiry; a rejected verification
needs a reason; one PO linked to two projects shows on both.


### 6.5 as built (branch `hrm_v2_crm_purchase_orders`, 11 Dec 2026)

Module `app-modules/CrmPurchaseOrders`, migration `2026_12_12_100001_crm_purchase_orders.php` (tables
`crm_purchase_orders`, `crm_po_milestones`, `crm_po_projects`, `crm_project_details`, `crm_handoff_checklists`;
lists milestone triggers and project priorities; setting `po.expiry_days` 30; permissions view / add / edit
Purchase Orders; menu Sales → Purchase Orders). Safe to run more than once.

- **PO** `PO-YY-####`: the SRS 5.5 fields. The client PO number is unique per account. A foreign currency needs
  its rate to INR. The PO document is required; with "no formal PO" it is the award evidence instead, and the
  client's reference stands as the number. Payment terms default from the accepted quote. The BD member credited
  defaults to the opportunity owner.
- **Milestones**: each has a name, % of the PO, the amount (worked out), a trigger and a due date. They must total
  100 % (AC-5.13). "Invoiced" is worked out, not typed. It comes from the invoices issued on the PO's projects
  (Finance → Invoices), filling the milestones in order. A project funded by several POs fills the oldest first.
  The PO status follows from this: Received → Partially → Fully invoiced. Closed and Cancelled are set by hand. A
  PO with invoices cannot be cancelled.
- **A PO can be recorded** from an opportunity at Propose, Negotiate or Closed Won.
  - The register lists the won deals still waiting for their PO.
  - The opportunity panel offers "Record PO".
- **Saving a new PO**:
  - The opportunity becomes Closed Won (if it was not already) and stops waiting for a PO.
  - The account becomes Active.
  - Finance (`po.verify.roles`) and the PE are told.
  - Then either:
    - A **Work project is made**, numbered by its service line (`ARO-TK26-487`, AC-5.15). It is Not started,
      with the PE as project admin and member, the client, budget = PO value, the project type and currency from
      the PO, and the review's man-hours.
    - Or the PO **funds an existing project** of the account.
- **The project is written directly, not through the Project model**, so Work's "new project" mail does not go
  to the client. Its CRM fields (PO, quote, opportunity, line, priority, PE, client PM, awarded amount, handoff
  state) are in `crm_project_details`. No Work code was changed.
- **Finance verification**: Pending → Verified / Rejected. A rejection needs a reason.
  - Only the roles in `po.verify.roles` (default CFO) and admin can verify.
  - Changing a verified PO's value or currency sends it back to Pending.
  - **AC-5.14**: Finance → Invoices refuses to *issue* an invoice on a CRM project unless one of its POs is
    Verified. Projects with no CRM link are not affected. (This is a small check in the Finance invoice save.)
- **Handoff checklist** (SRS 5.7, AC-5.01 … 5.09): made with the project.
  - AC-5.06 follows the PO verification and cannot be ticked by hand.
  - The sales side (who may edit the PO) ticks the other items, then sends the checklist to the PE.
  - While it is with the PE the items are locked. The PE accepts it, or returns it with a note.
  - **Until it is accepted, the project cannot leave Not started** (except to be cancelled). A `Project::updating`
    listener in the CRM module enforces this, so Work's screens show the message.
- **One PO, several projects**: a PO can be linked to more projects of the account, and a project can have
  several POs. Each shows on both. A not-started project from outside the CRM gets its CRM record and handoff
  when first linked.
- **Access**:
  - View / edit: all, or "owned" (the BD member, whoever recorded it, the opportunity owner / follow-up owner).
  - Add: all / none.
  - The Finance verifier roles see every PO.
  - The PE sees the handoff of their projects and the POs funding them.
- **Alerts** (`crm:po-alerts`, daily 08:40, in the bell, once a day each):
  - A PO expiring within 30 days (at the start of the window and 7 days before).
  - Verification waiting more than a day.
  - A handoff with the PE more than 2 days.

**Tests** (rolled back): 70 checks, covering AC-5.13, AC-5.14, AC-5.15, verification and its roles setting, the
handoff gate, multi-project links, invoiced status, alerts, pages and access. The earlier phases' suites all pass.

**Not in this phase**: SRS 5.6's other project fields (software version, environment, office, outsourcing,
delay reason, CORs, actual cost) and project statuses 5.8 beyond the handoff gate. Those belong to the Work
module's project upgrade.

---

## 7. Data model (new tables)

| Phase | Tables |
|---|---|
| 1 | `crm_settings`, `crm_options` (admin lists), `crm_number_series`, `crm_activities`, `crm_files`, `crm_audits`, `crm_approvals`; new columns on client details / client contacts |
| 2 | `crm_leads`, `crm_lead_answers` |
| 3 | `crm_tenders`, `crm_tender_progress` |
| 4 | `crm_opportunities`, `crm_opportunity_answers`, `crm_technical_reviews`, `crm_quotes`, `crm_quote_lines` |
| 5 | `crm_purchase_orders`, `crm_po_milestones`, `crm_po_projects`, `crm_handoff_checklists`, `crm_project_details` |

All tables: `company_id`, soft deletes, `created_by` / `updated_by`, timestamps. Money: `decimal(15,2)`
+ `currency char(3)`. Hard delete only by Super Admin, with an audit row.

---

## 8. Roles and access (proposal, D12)

| Role | Leads | Tenders | Opportunities / Quotes | Purchase Orders | CRM settings |
|---|---|---|---|---|---|
| Lead Gen / SDR (new) | add, edit own | view | view | — | — |
| BD / Sales (new) | edit own + team | edit own | add, edit own; prepare quotes | view own | — |
| Technical reviewer (Division heads) | view | view | edit technical review | — | — |
| BD Master (new) | all | all | all + approve quotes | all | targets, assignment |
| CFO / Finance | — | view | view value / margin / tax | verify, edit | GST, payment terms |
| CEO / Management | view all | approve Go/No-Go | approve above limits | view all | — |
| Admin | all | all | all | all | all |

Cost, margin and tax fields are hidden from roles without Finance / Management / BD Master access.

---

## 8a. Engage: the workspace and the SRS gaps (branch `hrm_v2_crm_engage`, 10 Dec 2026)

Built on the go-ahead "implement both" after the 10 Dec review: the SRS pieces still missing around Leads and the
foundation, and what makes the CRM a daily workspace. Module `app-modules/CrmEngage`, migration
`2026_12_10_400001_crm_engage.php`. Sales menu: **My Day**, **Dashboard**, **Vendor Empanelment** (by role).

**SRS gaps closed**

| SRS | What | Where |
|---|---|---|
| 6.3 | Sales dashboards: overview (funnel, leads per month, best sources, my quarter), lead source quality (by source / procurement type / service line / campaign / website ad source), team | Sales → Dashboard. Permission `view_crm_dashboards`: all = team, owned = own figures |
| 5.14 | Quarterly targets per sales person (FY April-March), revision reason, achieved % and balance; currency rates for foreign values | Dashboard → Targets. `manage_crm_targets`. Achieved = converted lead value until POs (phase 5) |
| 4.7 | Company 360: header, health, group and sibling accounts, contacts with "reports to", leads, projects and invoices by currency, vendor registration, meetings, timeline, files | Accounts → 360 |
| 4.6 | Lifecycle rules: Prospect → Active (first project), Active → Dormant (no new / running project for 6 months, owner told), Dormant → Reactivated (new project), Active → At risk (invoice unpaid 60+ days past due) and back | `crm:engage-automations`, daily from 06:00; history shows "Automatic:" |
| 4.1 | Parent groups of accounts | Accounts → Account groups; set from the 360 |
| 4.4 / 4.8 / 4.9 | Vendor empanelment register: status steps with their required fields, progress entry per update, documents, compliance, certificate expiry and renewal (reminder 30 days before), rejection to the Sales Manager | Sales → Vendor Empanelment |
| 3.12 | Lead automations: decision date passed → owner asked; preferred meeting date → a meeting placed at 11:00; stale follow-up → the owner's manager (reporting to, else Sales Managers), weekly | `crm:engage-automations`, hourly |
| 3.11 | Saved views on the lead list (own, or shared by a Sales Manager) | Leads → Views |

**Workspace**

- **My Day**: today's work for one person - hand-offs to accept (and the Sales Manager queue), overdue and today's
  follow-ups, nurture re-checks, meetings today and meetings without a result, account follow-ups, vendor
  registrations due; each with Contact / Done (log) / Tomorrow / pick a date.
- **One-click contact** on leads and accounts: call (tel:), WhatsApp (wa.me with a template filled in), email
  (mailto: with a template); then **"How did it go?"** logs the activity and sets the lead's next step in one save.
- **Message templates** (CRM Settings): WhatsApp / email texts with `{first_name}`, `{company}`, `{service_line}` ...
- **Qualify checklist** on the lead: the fields Qualify needs and how the fit score can reach the threshold.
- **Lead ageing**: green / amber / red by days since the last touch (CRM settings `ageing.*`), on the list, board and panel.
- **Merge duplicate leads** (Sales Manager): activities, meetings, files and answers move; the duplicate is closed.
- **Account health** 0-100 (recent contact, engagement, pipeline, meetings, projects, payments) on the list and the 360.
- **Daily digest** in the bell from 09:00 (`crm:daily-digest`); the old follow-up summary steps aside while it is on.
- **Website form**: keeps the ad / campaign tags (utm_*) and the referring page; optional automatic thank-you
  email (off by default; sent through the portal's mail settings).
- **Mobile API** for field sales: `/api/mobile/v1/crm/` my-day, leads, quick-add, log (a site visit keeps its
  GPS position as a map link), snooze - the app's sign-in and answer shape, the person's lead permissions.

Tests: 79 rolled-back checks through the routes per role (sales person, Sales Manager, admin, employee), the
commands and the API; earlier CRM suites unchanged; every new page at desktop and phone width without console errors.

---

## 9. Decisions to lock

**10 Dec 2026 - all decided:** the owner asked to go with the real-time best approach for every open question
(D1-D20 below, and the SRS 6.9 questions not covered by them, in 9.1) and to change them later where the team
decides otherwise. Each recommendation below is therefore the decision in force; most are settings, so a later
change is a setting or a small change, not a rebuild.

| # | Topic | Recommendation |
|---|---|---|
| D1 | Reuse the old Worksuite leads / deals / proposals / estimates tables, or new `crm_*` tables? (They exist and are empty.) | **New `crm_*` tables**; old ones untouched and their menus stay hidden. The old structure has no gates, questionnaires or versions. |
| D2 | Account = existing Client, extended? | **Yes**; no second client list. Client Code + GST fields added. |
| D3 | Service lines GIS / Tekla / Revit vs our Divisions | **Decided 09 Dec (left to IT):** GIS → GIS, Field survey; Tekla → Steel detailing, Precast; Revit → Scan to BIM, Scan to CAD. Editable in CRM Settings → Service lines. |
| D4 | One pipeline for all lines (SRS Q1) | **One pipeline**, filter by line. |
| D5 | Lead acceptance SLA (Q2) | 2 working days. |
| D6 | Assignment rules | Account owner → line default owner → BD Master queue. Region round-robin later. |
| D7 | Fields required before an opportunity exists (Q3) | SRS "Qualified" gate: trigger, value, budget status, decision maker, timeline, score ≥ 60. |
| D8 | Opportunity value (Q4) | Total contract value in the deal currency; INR shown alongside. |
| D9 | Quote approval limits (Q5) | **Decided 09 Dec (left to IT, usual practice):** Sales Manager approves a quote with discount above 10 %, margin below 25 % or value above ₹10 lakh; the CEO also signs above ₹50 lakh. Editable in CRM Settings → Approvals. |
| D10 | Probabilities (Q6) | Stage default, owner override ±20 points. |
| D11 | Project numbering (Q11) | `ARO-TK26-###` continues from 487; `ARO-GS26-###`, `ARO-RV26-###` new. Existing Work projects keep their codes. |
| D12 | Roles | **Decided 09 Dec:** two roles, **Sales Person** and **Sales Manager**; access per role is set by the admin in Settings → Roles & Permissions → Sales (module permissions). No separate SDR role (the lead keeps who added it). |
| D13 | Who verifies POs and approves Go/No-Go | PO: CFO. Go/No-Go: CEO. |
| D14 | Zoho (Q10) | Portal replaces Zoho CRM for these records; no sync. One-time import of open leads via the import screen if wanted. |
| D15 | Exchange rates | Entered manually per PO / payment; no live feed in this version. |
| D16 | Email / WhatsApp sync | Not in this version; activities logged by hand. |
| D17 | Fit score weights | SRS 3.5 as is, editable in settings. |
| D18 | Tender alerts | In-app + email to bid owner and BD Master at ≤3 days. |
| D19 | Lead import | Yes, XLSX template with duplicate preview (phase 2). |
| D20 | Quote PDF layout | Company letterhead, same as invoices; you supply a sample quote if a specific layout is needed. |

### 9.1 The other SRS 6.9 questions (decided 10 Dec 2026, best approach; change later as needed)

| SRS | Topic | Decision in force |
|---|---|---|
| Q7 | Which system owns PO, project, invoice, cost, revenue, margin | **The portal is the one system, no external ERP sync.** CRM owns lead → tender → opportunity → quote → PO; Work owns projects, tasks and time logs; Finance (GST invoices) owns invoices and payments. Margin = PO value − (time-log hours × cost rate, Q16) − direct expenses. |
| Q8 | Lifecycle triggers | **As built (8a):** Prospect → Active at the first project (the first won PO once phase 5 is in); Active → Dormant after 6 months with no new or running project; Active → At risk when an invoice is unpaid more than 60 days past due, or set by hand; Dormant → Reactivated at a new project. Both numbers are settings (`lifecycle.dormant_months`, `lifecycle.at_risk_overdue_days`). |
| Q9 | KPIs and success per team | **As on the Sales Dashboard:** Lead generation - leads added, qualified rate, source quality (qualified % and converted value per source); Sales - converted (later: won PO) value against the quarterly target, activities and meetings per person, follow-ups overdue; Management - funnel by stage and month trend. Delivery and finance KPIs (on-time delivery, margin, receivables ageing) come with phases 5-6. |
| Q12 | The 58 migrated Tekla projects' missing quote / PO / amount / payment data | **BD and Finance fill one import sheet** at phase 5 (project code, quote no., PO no., amount, currency, payments); anything not known is left empty and the project is flagged "data incomplete" until filled. |
| Q13 | SAC codes, GST rates, LUT, billing entities | **Settings per service line** (SAC code and GST rate) and per billing entity (GSTIN, state); exports under LUT invoiced zero-rated with the LUT reference. Finance supplies the actual codes, rates and LUT number; the invoice module already applies CGST/SGST vs IGST by state. |
| Q14 | E-invoicing (IRN / QR) | **Only if the turnover makes it mandatory:** start with the IRN and QR entered by hand from the GST portal onto the invoice; GSP integration later if volume needs it. |
| Q15 | TDS deducted by clients | **A separate TDS field on each payment** (amount and section), so receipts reconcile with Form 26AS; remarks are not used for it. |
| Q16 | Cost rate for actual project cost | **Each employee's own hourly cost from payroll** (monthly CTC ÷ working hours of the month), applied to their time logs; a cost rate per role only as the fallback for anyone without a salary on record. |

---

## 10. Test approach per phase

- Every phase gets its own sheet in the team's QA tracker format
  (`testing/<Module>_Test_Cases.xlsx`, IDs `LD-`, `TN-`, `OPP-`, `QT-`, `PO-`), written **before** the build
  from sections 6.x and the SRS acceptance criteria, so the build is checked against the locked text.
- Developer checks: rolled-back service tests for rules (gates, numbering, tax, duplicates, scores),
  kernel requests for every route per role (200 / 403), headless page checks for layout and phone width.
- QA run → bugs → fix → retest on the module branch → merge only when the sheet is clean.

---

## 11. Sign-off

| Role | Name | Decision | Date |
|---|---|---|---|
| Owner / Management | | | |
| Business Development Head | | | |
| Finance | | | |
| IT / Development | | | |

### Revision history

| Version | Date | Change |
|---|---|---|
| 0.1 | 09 Dec 2026 | First draft from ARO-CRM-SRS-001 v1.1 |
| 0.2 | 09 Dec 2026 | Phase 1 built (5.1); D1, D2, D3, D11, D13 applied as recommended, pending sign-off |
| 0.3 | 09 Dec 2026 | Phase 2 built (6.1); D3, D9, D12 decided (left to IT / two sales roles) |
| 0.4 | 10 Dec 2026 | Engage built (8a): SRS gaps 3.11-3.12, 4.1, 4.4, 4.6-4.7, 5.14, 6.3, and the daily workspace |
| 0.5 | 10 Dec 2026 | All decisions closed (owner: "go with real time and the best approach, change later"): D1-D20 as recommended, SRS Q7-Q16 in 9.1 |
| 0.6 | 10 Dec 2026 | Phase 3 Tenders built (6.2 as built) |
| 0.7 | 10 Dec 2026 | Phase 3 add-ons: scorecard, library, EMD tracker, corrigenda, queries, bid tasks, bidders / L1, board, calendar, portals, dashboard tab, mobile API |
| 0.8 | 11 Dec 2026 | Phase 4 Opportunities, technical review and Quotes built (6.3 / 6.4 as built) |
| 0.9 | 11 Dec 2026 | Phase 5 Purchase Orders, verification, project + delivery handoff built (6.5 as built) |
| 1.0 | 17 Dec 2026 | Gaps against SRS v1.1 built: foreign / export invoices, project delivery (5.6-5.10), register import (6.6), dashboards (6.3), exports, GST rates and SAC per line, invoice audit (6.4), e-mail reminders (off at first), editable stage probabilities |
