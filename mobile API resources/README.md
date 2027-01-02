# HRM Employee Mobile App API (v1)

API for the employee mobile app. An employee signs in with their e-mail and password. They can then:

- reset a forgotten password with an e-mailed code, or change it;
- see and update their profile;
- see their assigned assets;
- read and download their payslips;
- clock in and out with a photo and location;
- mark breaks;
- see their attendance as a list over any period, or as a month calendar;
- see a calendar list of holidays, their leave and events;
- see their leave balance, apply for leave, and follow their applications;
- ask for a permission (short time off within a day) and follow it;
- see their shifts with the attendance of each day, ask for another shift, and be told when it is decided;
- withdraw a leave application while it is pending;
- ask for an attendance correction (a forgotten or wrong punch) and follow it;
- see a home screen summary in one call;
- see their overtime (OT bank) and colleagues' birthdays and work anniversaries;
- download their Form 16;
- register the phone for push notifications;
- interview panel members: see their interviews, the candidate's résumé, and give their scorecard;
- managers, division heads and HR: see their team, who is in today and each member's attendance; see their team's leave, attendance corrections and shift requests and approve or reject them, with one inbox of everything waiting;
- resign, change or withdraw the resignation while HR has not decided, and message HR about it;
- HR: see the permission requests and the resignations, and approve or reject them;
- sales people: their day, leads and tender Go/No-Go decisions (while Sales is not marked Coming soon);
- see their tasks, log hours, units and steps on them, and (with the permission) change a task's status (section 24);
- send expense claims with the bill, follow them, and change or withdraw them while pending (section 25);
- see the assets they held before and returned (section 27);
- managers: approve or reject their team's expense claims (section 26);
- HR: see the probation period requests, approve or reject them, and message the employee (section 28).

Every call works on **the signed-in employee only**. There is no way to read or change another employee's data, except what a manager or HR looks after: My Team (section 16), team leave (section 15), the approvals inbox (section 13), shift requests (section 9, Approvals), permission requests (section 11), team expense claims (section 26) and, for HR, resignations (section 22) and probation requests (section 28).

Files in this folder:

| File | What it is |
|---|---|
| `README.md` | This document |
| `HRM-Mobile-API.postman_collection.json` | Postman collection: every endpoint, ready to run. Login saves the token for the other calls. |
| `HRM-Mobile-API.postman_environment.json` | Postman environment: `base_url`, `email`, `password`, plus `new_password` and `reset_code` for the password calls. `token`, `leave_type_id`, `leave_id`, `payslip_id`, `asset_id`, `shift_id`, `shift_request_id`, `approval_id`, `permission_id`, `permission_approval_id`, `notification_id`, `correction_id`, `team_leave_id`, `member_id`, `team_correction_id`, `device_id`, `interview_id`, `resignation_id`, `hr_resignation_id`, `notice_period_id`, `task_id`, `category_id`, `claim_id`, `team_claim_id` and `probation_request_id` are filled in by the requests; set `lead_id` and `tender_id` by hand for the Sales calls. |

### APIs by who uses them (Postman folders)

The Postman collection is grouped the same way: **A** sign in and my account, **B** employee (my own records), **C** My Team (managers, HR), **D** HR only. Each module is one subfolder. The URLs are the same as in the sections below.

| Group | Postman folder | Endpoints | Section |
|---|---|---|---|
| A. Sign in and my account | A1. Sign in (auth) | `/auth/*` | 2 |
| | A2. My profile | `/me` | 3 |
| | A3. My devices | `/devices` | 20 |
| B. Employee: my own | B1. Home screen and notifications | `/dashboard`, `/notifications`, `/celebrations` | 12, 10, 18 |
| | B2. Attendance | `/attendance/*`, `/overtime` | 6, 17 |
| | B3. Attendance corrections | `/attendance/corrections` | 14 |
| | B4. Shifts | `/shifts`, `/shifts/month`, `/shifts/requests` | 9 |
| | B5. Leaves | `/leaves` | 8 |
| | B6. Permissions (short time off) | `/permissions` | 11 |
| | B7. Calendar | `/calendar` | 7 |
| | B8. Payslips and Form 16 | `/payslips`, `/form-16` | 5, 19 |
| | B9. Assets | `/assets`, `/assets/returned` | 4, 27 |
| | B10. My tasks (My Work) | `/tasks` | 24 |
| | B11. My expense claims | `/claims` | 25 |
| | B12. My interviews | `/interviews` | 21 |
| | B13. Resignation | `/resignation` | 22 |
| | B14. Sales in the field (CRM) | `/crm/my-day`, `/crm/options`, `/crm/leads`, `/crm/tenders` | 23 |
| C. My Team (managers, HR) | C1. Approvals inbox | `/approvals` | 13 |
| | C2. Team members and attendance | `/team/members`, `/team/attendance/today` | 16 |
| | C3. Team leave | `/team/leaves` | 15 |
| | C4. Team attendance corrections | `/team/attendance-corrections` | 16 |
| | C5. Team shift requests | `/shifts/approvals` | 9 (Approvals) |
| | C6. Team expense claims | `/team/claims` | 26 |
| | C7. Tender Go/No-Go (CRM approvers) | `/crm/tenders/approvals`, `/crm/tenders/{id}/decide` | 23 |
| D. HR only | D1. Permission approvals | `/permissions/approvals` | 11 |
| | D2. Resignations | `/hr/resignations` | 22 |
| | D3. Probation requests | `/hr/probation-requests` | 28 |

A person who is not a manager or HR gets **403** from the group C and D calls. A manager sees only the people who report to them; HR and admin see everyone.

---

## 1. Basics

**Base URL**

```
https://<your-hrm-domain>/api/mobile/v1
```

On a local XAMPP/WAMP install it is `http://localhost/hrm_portal/api/mobile/v1`.

**Headers on every call**

| Header | Value |
|---|---|
| `Accept` | `application/json` |
| `Authorization` | `Bearer <token>`. Needed on every call except login. |

Use `multipart/form-data` for clock-in and clock-out, because they carry a photo. Other `POST`s accept form data or JSON.

**Every answer has the same shape**

```json
{ "success": true, "message": "OK", "data": { } }
```

**Errors have the same shape**, with `success: false`. A validation error also lists the problem fields:

```json
{ "success": false, "message": "The email must be a valid email address.", "errors": { "email": ["The email must be a valid email address."] } }
```

| HTTP status | Meaning | What the app should do |
|---|---|---|
| 200 / 201 | Done (201 = something was created) | |
| 401 | Not signed in, wrong password, or the token has expired (after 24 hours) or was revoked | Send the user to the login screen |
| 403 | This account cannot use the app (deactivated, login disabled, or not an employee) | Show `message` and log out |
| 404 | Not found, or not this employee's | Show `message` |
| 409 | Not possible right now, e.g. already clocked in, or no break running | Show `message`, then refresh `GET /attendance/today` |
| 422 | Something sent is wrong or missing | Show `message`, or `errors` per field |
| 429 | Too many attempts | Wait a minute |
| 500 | Server problem | Show `message` and retry later |

**Dates and times**
- Times are ISO 8601 in the company's time zone (IST), e.g. `2026-10-27T09:31:00+05:30`.
- Dates are `YYYY-MM-DD`.
- The calendar's `first_in` and `last_out` are `HH:MM`.
- The **server's clock** decides clock-in and clock-out times; the phone's time is never used.

**Money** is in rupees, as numbers with up to 2 decimals.

---

## 2. Sign in, out and passwords

### POST `/auth/login`

| Field | Required | Notes |
|---|---|---|
| `email` | yes | The employee's e-mail |
| `password` | yes | Their HRM password, the same as on the website |
| `device_name` | no | Shown to HR as the token name, e.g. `"Pixel 7 - Android 14"` |

```json
{
  "success": true,
  "message": "Logged in.",
  "data": {
    "token": "12|b8qaYqERoVG1z9KYeE4nc82EJGQ1VOTkDmBplO8d278d9ff1",
    "token_type": "Bearer",
    "expires_at": "2027-01-01T09:30:00+00:00",
    "expires_in": 86400,
    "employee": { "id": 4919, "name": "Test Employee", "email": "test.employee@company.com", "employee_id": "TEST001", "photo_url": "https://…/img/gravatar.png" }
  }
}
```

- Save `token` securely: Android Keystore or iOS Keychain. Send it as `Authorization: Bearer <token>`.
- The token lasts **24 hours** (`expires_at`, in UTC; `expires_in` in seconds). After that every call answers `401` *"Please log in again."* and the app shows the login screen. To keep the employee signed in, call `POST /auth/refresh` before `expires_at` (for example when the app opens and less than a few hours are left).
- Tokens from before this change (no end date) get one on their next call: 24 hours from then.
- It also stops working:
  - on logout or refresh (the old token);
  - if HR deactivates the employee or disables their login. The next call then answers `403`.
- **5 wrong passwords** for the same e-mail from the same network lock sign-in for a minute (`429`).
- Wrong e-mail or password answers `401`, *"The e-mail or password is not correct."*
- Deactivated employees, employees whose login is disabled, and the Super Admin account get `403`.

### POST `/auth/logout`
Ends this device's token. No body.

### POST `/auth/refresh`
Swaps a token that still works for a new one that lasts 24 hours from now. No body. The old token stops at once; save the new one. An expired token answers `401`: log in again.

```json
{ "success": true, "message": "Token refreshed.", "data": { "token": "13|Xk…", "token_type": "Bearer", "expires_at": "2027-01-01T09:30:00+00:00", "expires_in": 86400 } }
```

### Forgot password

A forgotten password is reset with a **6-digit code sent by e-mail**, typed into the app. The website's "Forgot password" link is unchanged.

1. **POST `/auth/forgot-password`**: `email`. The answer is always the same, whether or not the e-mail belongs to anyone:
   ```json
   { "success": true, "message": "If this e-mail belongs to an employee, a 6-digit code has been sent to it.", "data": { "expires_in_minutes": 15 } }
   ```
   At most 3 requests per 10 minutes per e-mail (`429` after that). Each new request replaces the previous code.
2. **POST `/auth/verify-reset-code`** (optional): `email`, `code`. Checks the code before you show the new-password screen. It answers `200` if the code is correct and `422` if it is not.
3. **POST `/auth/reset-password`**: `email`, `code`, `password`, `password_confirmation`. On success the employee is **signed out on every device**. Then log in again.

- The code lasts **15 minutes**, works **once**, and allows **5 wrong tries**. After that: `422` *"The code has expired. Ask for a new one."*
- Password: at least 8 characters, at most 50.

### POST `/auth/change-password` (signed in)

| Field | Required | Notes |
|---|---|---|
| `current_password` | yes | |
| `password` | yes | 8–50 characters, different from the current one |
| `password_confirmation` | yes | |

`200` *"Your password has been changed."* The employee's **other devices are signed out**. This device's token keeps working. A wrong current password answers `422` with `errors.current_password`.

---

## 3. Profile

### GET `/me`

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "id": 4919,
    "name": "Test Employee",
    "employee_id": "TEST001",
    "photo_url": "https://…/avatar/abc.png",
    "email": "test.employee@company.com",
    "mobile": "+91 9876543210",
    "gender": "male",
    "designation": "CAD Engineer",
    "division": "Scan to CAD Department",
    "sub_division": "CAD",
    "reporting_manager": { "id": 4577, "name": "A S V N Murthy" },
    "branch": { "id": 14, "name": "Visakhapatnam", "week_offs": "Sunday" },
    "employment_type": "full_time",
    "date_of_joining": "2025-01-01",
    "probation_end_date": null,
    "date_of_birth": "1995-06-14",
    "marital_status": "married",
    "marriage_date": "2020-02-14",
    "address": "Murali Nagar, Visakhapatnam",
    "emergency_contacts": [
      { "name": "R. Kumar", "relation": "Father", "mobile": "9876500000", "email": null }
    ],
    "shift_today": { "name": "General Shift", "type": "strict", "start": "09:30", "end": "18:30", "working_day": true },
    "modules": [
      { "key": "attendance", "name": "Attendance" },
      { "key": "leave_management", "name": "Leave Management" },
      { "key": "payroll", "name": "Payroll" },
      { "key": "asset_management", "name": "Asset Management" },
      { "key": "holidays", "name": "Holidays" },
      { "key": "events", "name": "Events" }
    ]
  }
}
```

- `division` / `sub_division`: the employee's department. A department under a parent is a sub division, so `division` is the parent and `sub_division` is theirs. For a top-level department, `sub_division` is `null`.
- `probation_end_date` is `null` when the employee is not on probation.
- Any field can be `null` when HR has not filled it in.
- `mobile` is for display. `mobile_number` and `country_phonecode` hold the stored values, for the edit form.
- `modules`: the modules this person has, for showing or hiding screens in the app. Check `key`, which never changes; `name` is the label to show. The list holds:
  - the modules behind their pages on the website (Settings > Access), and
  - what every employee gets in the app where the module is switched on: `attendance`, `payroll` (own payslips), `holidays` and `events`.

  | `key` | Module |
  |---|---|
  | `attendance` | Attendance |
  | `leave_management` | Leave Management |
  | `payroll` | Payroll |
  | `asset_management` | Asset Management |
  | `holidays` | Holidays |
  | `events` | Events |
  | `biometric` | Biometric |
  | `employee_management` | Employee Management |
  | `notice_board` | Notice Board |
  | `appreciation` | Appreciation |

  Any other module comes with its own lower-case name as the key, for example `projects`, `tasks` or `contracts`. HR and admin accounts get more modules than a plain employee.
- `access`: what to show for this person's role:

  ```json
  "access": {
    "my_team": true, "is_hr": false, "can_apply_leave": true, "approves_permissions": false, "approves_resignations": false,
    "approvals_waiting": { "leaves": 1, "attendance_corrections": 0, "shift_requests": 0, "permissions": 0, "resignations": 0, "total": 1 }
  }
  ```

  - `my_team`: show the team screens (My Team, Team leave, the approvals inbox). True for managers, division heads, anyone in a leave approval step, and HR.
  - `is_hr`: HR (sees everyone in Team leave).
  - `approves_permissions`: show Permission approvals (section 11).
  - `approves_resignations`: show Resignations for HR (section 22).
  - `approvals_waiting`: badge counts, as in `GET /approvals`.

### POST `/me` (multipart/form-data): update my profile

Changes **only the fields sent**. The answer is the full profile, the same as `GET /me`, with the message *"Profile updated."*

| Field | Notes |
|---|---|
| `mobile` | Digits only, 6–15 |
| `country_phonecode` | e.g. `91` |
| `gender` | `male`, `female` or `others` |
| `date_of_birth` | `YYYY-MM-DD`, not in the future |
| `marital_status` | `single`, `married`, `widower`, `widow`, `separate`, `divorced` or `engaged` |
| `marriage_date` | `YYYY-MM-DD`. Required when `married`, and cleared for any other status. Send it with `marital_status = married`, unless the stored status is already married; otherwise 422. |
| `address` | Up to 500 characters |
| `photo` | Profile photo: jpg / png / webp, max 2 MB |
| `remove_photo` | `1` removes the photo |

Name, e-mail (the sign-in), department, designation, manager and employment dates are managed by HR. They cannot be changed from the app.

---

## 4. Assets

### GET `/assets`
Assets the employee holds **now**.

```json
{
  "success": true,
  "message": "OK",
  "data": [
    {
      "id": 94, "name": "Laptop", "asset_code": "LT-0042", "type": "Laptop",
      "brand": "Dell", "model": "Latitude 5440", "serial_number": "5CG3201ABC",
      "image_url": "https://…/asset-images/abc.jpg",
      "assigned_on": "2026-10-01", "expected_return_on": null
    }
  ]
}
```

An empty list means they hold nothing.

### GET `/assets/{id}`
One asset in detail. This opens if the asset is assigned to the employee now, or was in the past. Anything else answers `404`.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "id": 94, "name": "Laptop", "asset_code": "LT-0042", "type": "Laptop",
    "brand": "Dell", "model": "Latitude 5440", "serial_number": "5CG3201ABC",
    "condition": "good", "status": "assigned",
    "warranty_until": "2028-03-31", "next_service_on": null,
    "image_url": "https://…/asset-images/abc.jpg", "notes": null,
    "held_by_me": true,
    "current_assignment": {
      "assigned_on": "2026-10-01", "expected_return_on": null,
      "condition_at_issue": "good", "issue_notes": "With charger and bag",
      "returned_on": null, "condition_at_return": null, "return_notes": null
    },
    "my_assignments": [ { "assigned_on": "2026-10-01", "returned_on": null, "…": "same fields as current_assignment" } ]
  }
}
```

`my_assignments` lists only **this employee's** assignments of the asset, newest first.

---

## 5. Payslips

Only **issued** payslips appear, meaning approved or paid by payroll. These are the same payslips as *My Payslips* on the website. Drafts and revoked payslips never show.

### GET `/payslips`
| Query | Required | Notes |
|---|---|---|
| `year` | no | e.g. `2026`: payslips whose period ends in that year. Leave it out for all. |

```json
{
  "success": true,
  "message": "OK",
  "data": [
    { "id": 65, "payslip_number": "AROW/2026-27/000001", "month": "October - 2026",
      "period_start": "2026-09-21", "period_end": "2026-10-20", "net_pay": 28865, "status": "approved" }
  ]
}
```

Newest first. The pay period runs from the 21st to the 20th. `net_pay` is the take-home amount, the same figure printed on the payslip.

### GET `/payslips/{id}`
The full payslip as data, for drawing it in the app.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "id": 65,
    "payslip_number": "AROW/2026-27/000001",
    "month": "October - 2026",
    "period_start": "2026-09-21",
    "period_end": "2026-10-20",
    "status": "approved",
    "issued_at": "2026-10-24T15:01:59+05:30",
    "paid_at": null,
    "attendance": { "working_days": 30, "days_present": 29, "lop_days": 1, "per_day": 900.53 },
    "earnings": [
      { "label": "Basic", "amount": 12000 },
      { "label": "House Rent Allowance", "amount": 4800 },
      { "label": "Conveyance Allowance", "amount": 800 },
      { "label": "Leave Travel Allowance", "amount": 1200 },
      { "label": "Children's Education Allowance", "amount": 1200 },
      { "label": "Special Allowance", "amount": 10000 },
      { "label": "Incentive", "amount": 1500 },
      { "label": "OT encashed (20h)", "amount": 2500 }
    ],
    "total_earnings": 34750,
    "deductions": [
      { "label": "Employee PF", "amount": 1392 },
      { "label": "Professional Tax", "amount": 200 },
      { "label": "Loss of Pay", "amount": 901 },
      { "label": "Salary Advance", "amount": 2000 }
    ],
    "total_deductions": 4493,
    "employer_contributions": [ { "label": "Employer PF", "amount": 1392 }, { "label": "Employer ESI", "amount": 0 } ],
    "total_employer_contributions": 1392,
    "leave_encashment": null,
    "overtime": { "encashed_hours": 20, "encashed_amount": 2500, "lop_days_covered": 2, "balance_hours": 66.92 },
    "net_pay": 28865,
    "net_pay_with_encashment": 28865,
    "download_url": "https://…/api/mobile/v1/payslips/65/download"
  }
}
```

- `earnings` and `deductions` contain only the lines this payslip has. A line such as LTA, ESI or TDS is left out when it is zero.
- **Net pay** is `total_earnings − total_deductions − total_employer_contributions`. The employer's PF and ESI are part of the CTC, so the payslip deducts them too.
- `leave_encashment` is `{ "days": 3, "amount": 2700 }` when leave was paid out on this payslip, otherwise `null`. `net_pay_with_encashment` includes it.
- `overtime` is `null` when the employee has no overtime bank.

### GET `/payslips/{id}/download`
The payslip as a **PDF**: the same document the website and e-mail give.
- Response is `application/pdf`, with the file name in `Content-Disposition`.
- Send the `Authorization` header. The link does not work in a browser without the token.
- A payslip that isn't theirs, or isn't issued, answers `404` in JSON.

---

## 6. Attendance

### How the app should drive the clock screen
1. On opening the screen, call **`GET /attendance/today`**. It tells you whether the employee is clocked in, whether a break is running, and whether a photo or location is needed.
2. Show **Clock in** or **Clock out**, plus **Start break** or **End break**, from `clocked_in` and `on_break`.
3. For the clock card, use **`clock_status`**: it says in plain words where the person stands and where the punch came from (biometric device, app, website, HR), with a ready-made `message`. See [clock_status](#clock_status-where-the-employee-stands-right-now).
4. After every action, call `GET /attendance/today` again, or use the action's own answer. Clock-in and clock-out also return `clock_status`.

The app follows the **same Attendance Settings as the website's clock-in**:
- **Employees may clock in themselves.** When HR turns this off, clock-in answers `403`. Clock-out still works.
- **IP check** and **office radius.** When HR turns either on, a punch from outside answers `403`. The radius is measured from the office picked (`location_id`), otherwise the employee's office, otherwise the default office. Both checks are skipped when `work_from_type` is `home`, as on the website.
- **Photo / location required.** See `requirements` below.

The shift's clock-in window is **not** applied. The app may clock in at any hour, the same as the website when "show the clock-in button" is on.

### GET `/attendance/today`

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "date": "2026-10-27",
    "shift": { "name": "General Shift", "type": "strict", "start": "09:30", "end": "18:30", "working_day": true },
    "clocked_in": true,
    "open_session": { "id": 17987, "clock_in": "2026-10-27T09:12:06+05:30", "clock_out": null, "source": "mobile_app", "work_from": "office", "minutes": null },
    "on_break": true,
    "running_break": { "id": 5, "type": "lunch", "label": "Lunch break", "note": "canteen", "started_at": "2026-10-27T13:02:09+05:30", "ended_at": null, "minutes": null },
    "sessions": [ { "id": 17987, "clock_in": "2026-10-27T09:12:06+05:30", "clock_out": null, "source": "mobile_app", "work_from": "office", "minutes": null } ],
    "breaks": [ { "id": 5, "type": "lunch", "label": "Lunch break", "note": "canteen", "started_at": "2026-10-27T13:02:09+05:30", "ended_at": null, "minutes": null } ],
    "worked_minutes": 230,
    "requirements": { "photo": "optional", "location": "optional" },
    "can_clock_in": true,
    "office_radius_m": null,
    "branch": { "id": 14, "name": "Visakhapatnam", "week_offs": "Sunday", "office_id": null },
    "offices": [ { "id": 1, "name": "Visakhapatnam, Andhra Pradesh 530007", "is_default": true, "latitude": 17.7462, "longitude": 83.2631 } ],
    "clock_status": {
      "state": "clocked_in",
      "message": "Clocked in on the mobile app at 09:12 AM",
      "show_clock_in_button": false,
      "show_clock_out_button": true,
      "clock_in": { "time": "09:12 AM", "at": "2026-10-27T09:12:06+05:30", "source": "mobile_app", "source_label": "Mobile app", "device": null },
      "clock_out": null,
      "biometric_synced_at": "2026-10-27T13:15:00+05:30"
    }
  }
}
```

- `clock_status`: see [below](#clock_status-where-the-employee-stands-right-now).
- `can_clock_in: false`: HR has turned off self clock-in. Hide the **Clock in** button.
- `office_radius_m`: the allowed distance from the office in metres, or `null` when the distance is not checked.
- `branch`: the employee's branch today, or `null` when they have no branch. `week_offs` is the branch's week offs in words (for example "Saturday, Sunday" or "Saturday (2nd, 4th), Sunday"), `null` when the shift's own working days apply. `office_id` is the branch office the distance is measured from (`null` = the employee's own office).
- `offices`: the company's offices, for an optional "where are you" picker. Send the chosen `id` as `location_id`.

- **`requirements`** comes from *Admin → Settings → Attendance Settings*, or from the employee's branch when HR set its own rules in *Settings → Branch Attendance* (the same goes for `office_radius_m`), for photo and location separately:
  - `off`: don't ask;
  - `optional`: ask, but allow skipping;
  - `mandatory`: clock-in and clock-out are refused without it.
- `shift.working_day: false` means today is a week-off for this employee. They can still clock in, and the time counts as overtime.
- `sessions` holds all of today's sessions, from the app, the website, the biometric device or HR. `worked_minutes` adds them up, counting an open session up to now.

### POST `/attendance/clock-in` (multipart/form-data)

| Field | Required | Notes |
|---|---|---|
| `location_id` | no | The office picked, from `offices` in `GET /attendance/today`. It is recorded, and the radius is measured from it. |
| `photo` | when `requirements.photo` = `mandatory` | Camera image file, **jpg / png / webp, max 2 MB**. Compress on the phone; around 1280 px is plenty. |
| `photo_base64` | (alternative to `photo`) | The same image as base64, with or without the `data:image/jpeg;base64,` prefix |
| `latitude`, `longitude` | when `requirements.location` = `mandatory` | Decimal degrees, e.g. `17.7231`, `83.3012` |
| `accuracy` | no | GPS accuracy in metres |
| `address` | no | Reverse-geocoded place, e.g. `"Murali Nagar, Visakhapatnam"`. Shown to HR. |
| `work_from_type` | no | `office` (default), `home` or `other` |
| `working_from` | when `work_from_type` = `other` | Free text, e.g. `"Client site – Gajuwaka"` |

**201**
```json
{ "success": true, "message": "Clocked in at 09:12 AM.",
  "data": { "id": 17987, "clock_in": "2026-10-27T09:12:06+05:30", "clock_out": null, "source": "mobile_app", "work_from": "office", "minutes": null,
            "clock_status": { "state": "clocked_in", "message": "Clocked in on the mobile app at 09:12 AM", "...": "as in GET /attendance/today" } } }
```

Refusals:
- `409`, *"You are already clocked in since …"*: already clocked in.
- `409`: the shift's limit on clock-ins per day has been reached.
- `422`: a required photo or location is missing (*"A photograph is required to clock in. Allow the camera and try again."*), or the image is unusable or too large.
- `403`: refused by Attendance Settings. Self clock-in is off (*"Clocking in yourself is turned off. Please contact HR."*), the device is not on an allowed IP (*"This is not an authorized device for clock-in or clock-out"*), or the employee is outside the office radius (*"Your current location is not with in the clock-in range"*).

Late marks, half days and lost pay are worked out later from the punches by the attendance rules, the same way as for the biometric device.

### POST `/attendance/clock-out` (multipart/form-data)
Same fields as clock-in. It closes the open session.
- `409`, *"You are not clocked in."*: there is no open session.
- `403`: outside the allowed IPs or the office radius, as for clock-in. The self clock-in switch does not block clock-out.
- A break still running is **ended automatically** at clock-out.

**200**
```json
{ "success": true, "message": "Clocked out at 06:41 PM.",
  "data": { "id": 17987, "clock_in": "2026-10-27T09:12:06+05:30", "clock_out": "2026-10-27T18:41:22+05:30", "source": "mobile_app", "work_from": "office", "minutes": 569,
            "clock_status": { "state": "clocked_out", "message": "Clocked out on the mobile app at 06:41 PM. Waiting for the biometric exit.", "...": "as in GET /attendance/today" } } }
```

A session left open for more than 20 hours, for example after forgetting to clock out, is no longer treated as "clocked in". The employee can clock in again the next day, and HR can correct the forgotten session.

### `clock_status`: where the employee stands right now

Returned by `GET /attendance/today`, `POST /attendance/clock-in` and `POST /attendance/clock-out`. It describes the open session, or else the latest session today. The full list stays in `sessions`. All older fields keep their meaning; `clock_status` is only added beside them.

| Field | Values |
|---|---|
| `state` | `clocked_in`, `clocked_out`, `not_clocked_in` |
| `message` | Ready to show, e.g. *"Clocked in on the biometric device at 09:30 AM"* |
| `show_clock_in_button`, `show_clock_out_button` | Which button to show. (`can_clock_in` still says whether HR allows self clock-in at all.) |
| `clock_in`, `clock_out` | `null`, or `{ time, at, source, source_label, device }`. `clock_out` also has `device_check`. |
| `source` | `biometric` (the device), `mobile_app`, `web` (the website), `hr` (entered by HR), `auto` (automatic clock-out; clock-out only) |
| `device` | The biometric device's name for a biometric punch, e.g. `"Muralinagar -ii"`; otherwise `null` |
| `device_check` | Only for a clock-out made on the app or the website: `pending` (the device saw them today; waiting for its exit), `hr_notified` (no device exit, HR has been told), or `null` (nothing to check) |
| `biometric_synced_at` | When device punches were last brought in. They come in every 15 minutes. |

**How the biometric device and the app work together**
- A punch on the biometric device shows as clocked in within about 15 minutes, with `source: "biometric"`; the app then offers only **Clock out**.
- Clocked in on the app, out on the device: the device's exit closes the session (`clock_out.source: "biometric"`).
- Clocked out on the app on a day the device saw them: the device comes first. If the device has an exit, its time replaces the app's clock-out on the next sync. If it has none 30 minutes later, the app's clock-out is kept and HR is notified (`device_check: "hr_notified"`).
- Never on the device that day (e.g. working from home): nothing to check, `device_check: null`.

Biometric session, still at work:
```json
"clock_status": {
  "state": "clocked_in",
  "message": "Clocked in on the biometric device at 09:30 AM",
  "show_clock_in_button": false,
  "show_clock_out_button": true,
  "clock_in": { "time": "09:30 AM", "at": "2026-11-12T09:30:00+05:30", "source": "biometric", "source_label": "Biometric device", "device": "Muralinagar -ii" },
  "clock_out": null,
  "biometric_synced_at": "2026-11-12T09:45:00+05:30"
}
```

Clocked out on the app, no device exit after 30 minutes:
```json
"clock_status": {
  "state": "clocked_out",
  "message": "Clocked out on the mobile app at 06:05 PM. The biometric device has no exit; HR has been notified.",
  "show_clock_in_button": true,
  "show_clock_out_button": false,
  "clock_in":  { "time": "09:00 AM", "at": "2026-11-13T09:00:00+05:30", "source": "mobile_app", "source_label": "Mobile app", "device": null },
  "clock_out": { "time": "06:05 PM", "at": "2026-11-13T18:05:00+05:30", "source": "mobile_app", "source_label": "Mobile app", "device": null, "device_check": "hr_notified" },
  "biometric_synced_at": "2026-11-13T18:45:00+05:30"
}
```

The device exit at 06:20 PM came through later:
```json
"clock_out": { "time": "06:20 PM", "at": "2026-11-13T18:20:00+05:30", "source": "biometric", "source_label": "Biometric device", "device": "Muralinagar -ii", "device_check": null },
"message": "Clocked out on the biometric device at 06:20 PM"
```

Not clocked in yet: `"state": "not_clocked_in"`, `"message": "Not clocked in today"`, `clock_in` and `clock_out` both `null`.

### POST `/attendance/breaks/start`

| Field | Required | Notes |
|---|---|---|
| `type` | yes | `lunch`, `tea` or `other` |
| `note` | no | Up to 255 characters, e.g. the reason for an "other" break |
| `latitude`, `longitude` | no | Where the break started |

**201**: `data` is the break, e.g. `{ "id": 5, "type": "lunch", "label": "Lunch break", "started_at": "…", "ended_at": null, "minutes": null }`.

Refusals: `409` when not clocked in, or when a break is already running. `422` for an unknown `type`.

### POST `/attendance/breaks/end`

| Field | Required | Notes |
|---|---|---|
| `latitude`, `longitude` | no | Where the break ended |

**200**: `data` is the finished break, with `ended_at` and `minutes`. `409` when no break is running.

> Breaks are **recorded only**. They are shown to HR and in the app, but they do **not** reduce worked hours. A shift's hours already include breaks.

### GET `/attendance`: attendance over a period

| Query | Required | Notes |
|---|---|---|
| `from` | no | `YYYY-MM-DD`. Defaults to the 1st of `to`'s month. |
| `to` | no | `YYYY-MM-DD`. Defaults to today. |
| `status` | no | Only days with this `status`, e.g. `absent` or `paid_leave` (see the table below) |

Any period of up to **92 days**. A longer one answers `422`. Days are listed **newest first**. Each day has exactly the same fields as a day in `/attendance/calendar` below. `summary` covers the whole period, even when `status` filters the days, and adds `worked_minutes`.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "from": "2026-10-01",
    "to": "2026-10-30",
    "summary": { "days_counted": 30, "days_paid": 24, "lop_days": 6, "worked_days": 19.5, "week_offs": 4, "holidays": 2,
                 "paid_leave_days": 1, "unpaid_leave_days": 1, "absent_days": 4.5, "late_marks": 3, "late_half_days": 0, "worked_minutes": 10380 },
    "legend": [ { "status": "present", "label": "Present" }, "…" ],
    "days": [ { "date": "2026-10-30", "weekday": "Friday", "status": "in_progress", "…": "same fields as a calendar day" }, "…" ]
  }
}
```

### GET `/attendance/calendar`

| Query | Required | Notes |
|---|---|---|
| `month` | no | `1`–`12`; defaults to this month |
| `year` | no | e.g. `2026`; defaults to this year |

One entry per day of the month. Days are counted **exactly as payroll counts them**, so the app, the HR screens and the payslip agree.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "month": 10,
    "year": 2026,
    "summary": {
      "days_counted": 27, "days_paid": 18, "lop_days": 9,
      "worked_days": 11.5, "week_offs": 4, "holidays": 2,
      "paid_leave_days": 1, "unpaid_leave_days": 1, "absent_days": 7.5,
      "late_marks": 3, "late_half_days": 0
    },
    "legend": [ { "status": "present", "label": "Present" }, { "status": "half_day", "label": "Half day" }, "…" ],
    "days": [
      {
        "date": "2026-10-20", "weekday": "Tuesday",
        "status": "holiday", "status_label": "Holiday (paid)", "paid_day": 1,
        "shift": "General Shift", "shift_hours": "09:30–18:30",
        "first_in": null, "last_out": null, "worked_minutes": 0,
        "late": false, "late_note": null, "overtime_minutes": 0,
        "holiday": "Dusshera", "note": null,
        "leaves": [],
        "breaks": { "count": 0, "minutes": 0 }
      },
      {
        "date": "2026-10-14", "weekday": "Wednesday",
        "status": "paid_leave", "status_label": "Paid leave", "paid_day": 1,
        "first_in": null, "last_out": null, "worked_minutes": 0,
        "leaves": [ { "type": "Casual Leave", "duration": "single", "half": null, "status": "approved", "paid": true } ],
        "…": "other fields as above"
      },
      {
        "date": "2026-10-13", "weekday": "Tuesday",
        "status": "present", "status_label": "Present", "paid_day": 1,
        "first_in": "09:41", "last_out": "18:52", "worked_minutes": 551,
        "late": true, "late_note": "late", "overtime_minutes": 0,
        "breaks": { "count": 2, "minutes": 48 },
        "…": "other fields as above"
      }
    ]
  }
}
```

**Day `status` values**: colour them as you like, and use `status_label` as the text.

| status | Meaning |
|---|---|
| `present` | Worked a full day |
| `half_day` | Worked half a day |
| `half_day_leave` | Worked half, on leave for the other half |
| `half_leave` | Half-day leave, the other half not worked |
| `week_off` | Weekly off (paid) |
| `holiday` | Holiday (paid). `holiday` holds its name. |
| `paid_leave` | On paid leave. `leaves` holds the type. |
| `lop_leave` | On unpaid leave (loss of pay) |
| `absent` | Not present and no leave (loss of pay) |
| `not_employed` | Before the joining date or after leaving |
| `in_progress` | Today, clocked in, day not complete yet |
| `upcoming` | A day that hasn't happened yet |

- `paid_day` is how much of the day is paid: `1`, `0.5` or `0`.
- `late: true` when the first punch was late. `late_note` says `"late"` or `"after the half-day mark"`.
- `leaves` also lists **pending** leave requests, with `status: "pending"`, so the app can show them on the calendar. Only approved leave changes the day's `status`.
- `summary.lop_days` is the days of the month so far that are not paid.

### GET `/attendance/day/{date}`
One day in full, for the day-detail screen. `date` is `YYYY-MM-DD`.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "day": { "date": "2026-10-27", "status": "present", "status_label": "Present", "first_in": "09:12", "last_out": "18:41", "…": "same fields as a calendar day" },
    "sessions": [
      {
        "id": 17987,
        "clock_in": "2026-10-27T09:12:06+05:30",
        "clock_out": "2026-10-27T18:41:22+05:30",
        "source": "mobile_app",
        "work_from": "office",
        "minutes": 569,
        "clock_in_photo_url": "https://…/storage/attendance-photos/4919/2026-10/20261027-091206-Jx8G9u.jpg",
        "clock_in_location": { "latitude": 17.7231, "longitude": 83.3012, "address": "Murali Nagar, Visakhapatnam" },
        "clock_out_photo_url": "https://…/storage/attendance-photos/4919/2026-10/20261027-184122-qpdwcE.jpg",
        "clock_out_location": { "latitude": 17.724, "longitude": 83.302, "address": "Murali Nagar, Visakhapatnam" }
      }
    ],
    "breaks": [ { "id": 5, "type": "lunch", "label": "Lunch break", "note": "canteen", "started_at": "…", "ended_at": "…", "minutes": 42 } ]
  }
}
```

- `source` says where the session came from:
  - `mobile_app`: this app;
  - `web`: the website;
  - `hr_or_device`: marked by HR, or brought in from the biometric device.
- Sessions from the biometric device have no photo or location (`null`).
- `day.permissions` (also on every calendar day): the permissions of that day, approved or pending: `[{ "id": 71, "from_time": "09:30", "to_time": "12:30", "minutes": 180, "status": "approved" }]`, or `[]`. An approved one costs no pay and no leave.
- A date in the wrong format answers `404`.

---

## 7. Calendar

### GET `/calendar`
The employee's calendar as a **list in date order**. It includes:
- holidays that apply to the employee;
- the employee's own leave, approved and pending, with one entry per application;
- events the employee is invited to.

Attendance day by day is under `/attendance` (section 6).

| Query | Required | Notes |
|---|---|---|
| `month`, `year` | no | Defaults to this month |
| `from`, `to` | no | `YYYY-MM-DD`, instead of `month` and `year`. At most 366 days. |
| `types` | no | Comma-separated: any of `holiday`, `leave`, `event`. Defaults to all three. |

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "from": "2026-10-01",
    "to": "2026-10-31",
    "items": [
      { "type": "holiday", "id": 10, "title": "Gandhi Jayanthi", "date": "2026-10-02", "end_date": "2026-10-02", "start_time": null, "end_time": null, "status": null, "color": null, "details": null },
      { "type": "leave", "id": 42, "title": "Sick", "date": "2026-10-09", "end_date": "2026-10-09", "start_time": null, "end_time": null, "status": "approved", "color": "#DB1313", "details": { "days": 1, "reason": "Fever" } },
      { "type": "event", "id": 3, "title": "Town hall", "date": "2026-10-15", "end_date": "2026-10-15", "start_time": "16:00", "end_time": "17:00", "status": "pending", "color": "#1d82f5", "details": { "where": "Board room", "link": null, "description": null } }
    ]
  }
}
```

- **Leave** items:
  - `status` is `approved` or `pending`.
  - `date` to `end_date` is the span of the application, and `details.days` is how many days it uses.
  - A half day has `(first half)` or `(second half)` in its `title`.
  - `id` opens the application with `GET /leaves/{id}`.
- **Event** items have `start_time` and `end_time` (`HH:MM`, local time), and `details` holds the place and link.

---

## 8. Leave

### GET `/leaves/types`: leave types and balance
The types the employee **may apply for**, after the type's conditions (gender, probation, role and so on) are applied, with their balance.

```json
{
  "success": true,
  "message": "OK",
  "data": [
    {
      "id": 2, "name": "Sick", "code": "SL", "color": "#DB1313", "paid": true, "unlimited": false,
      "allowed": 8, "used": 1, "remaining": 7, "pending": 0, "monthly_limit": null,
      "document": { "required": "over_days", "when_more_than_days": 2, "label": "medical certificate", "may_follow_within_days": 3 },
      "rules": [ "Medical certificate when longer than 2 day(s) (can follow within 3 day(s))" ]
    }
  ]
}
```

- `remaining` is `null` for unlimited types, e.g. LOP. `pending` is the days waiting for approval.
- `document.required`:
  - `none`;
  - `always`;
  - `over_days`: needed when the leave is longer than `when_more_than_days`.

  When `may_follow_within_days` is set, the document can be uploaded later on the website, before the leave is approved.
- `rules` lists the type's rules in words, ready to show on the apply form.

### POST `/leaves` (multipart/form-data): apply for leave

| Field | Required | Notes |
|---|---|---|
| `leave_type_id` | yes | From `/leaves/types` |
| `duration` | yes | `single`, `multiple`, `first_half` or `second_half` |
| `leave_date` | for `single` and half days | `YYYY-MM-DD` |
| `from_date`, `to_date` | for `multiple` | `YYYY-MM-DD`. Holidays in between are left out. |
| `reason` | yes | Up to 1000 characters |
| `files[]` | when the type needs a document | jpg, png, webp, pdf, doc or docx; 5 MB each; up to 5 |
| `mark_leave_anyway` | no | `1` to apply for a day that already has a clock-in. See below. |

The leave always goes in as **Pending**. It then moves through the approval steps set in Leave Settings (reporting manager → department head → HR), with the same e-mails and notifications as the website. Answers `201` with the application, the same as `GET /leaves/{id}`.

The same checks as the website apply:

| Answer | When |
|---|---|
| `422` *"Leave type not allowed for this employee."* | The type's conditions exclude the employee |
| `422` | Earned Leave before the required years of service |
| `422` | The type's rules: notice days, how far back, most days at a time, or a required document that is missing |
| `422` *"Leave limit exceeded for the selected leave type."* / *"Monthly Leave limit exceeded…"* | Over the balance or the monthly limit, for types that may not go over |
| `422` *"Please select another date. There is holiday on selected date."* | Every chosen day is a holiday |
| `409` *"You already have leave on 06 Nov 2026 (pending)…"* | A chosen day already has pending or approved leave. A half day only clashes with the same half. |
| `409` *"Your attendance is already marked on …"* | A full day already has a clock-in. Ask the employee, then send again with `mark_leave_anyway=1`. |

> One difference from the website: when a day already has leave, the website silently rejects the old leave and keeps the new one. The app **refuses** instead, so nothing already approved is undone from a phone.

### GET `/leaves`: my applications

| Query | Required | Notes |
|---|---|---|
| `status` | no | `pending`, `approved`, `rejected` or `withdrawn` |
| `year` | no | Leave dates in this year |
| `page`, `per_page` | no | Default `1` and `20`; `per_page` max 100 |

One entry per application, however many days it covers, newest first:

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "applications": [
      {
        "id": 223, "unique_id": "HGNQnFKFw3vHTGrm",
        "leave_type": { "id": 1, "name": "Casual", "color": "#16813D" },
        "duration": "multiple", "half_day_type": null,
        "from_date": "2026-11-13", "to_date": "2026-11-15", "days": 3, "paid": true,
        "reason": "Trip",
        "status": "pending", "status_label": "Pending with reporting manager", "waiting_with": "Reporting manager",
        "reject_reason": null, "approve_note": null, "decided_at": null,
        "applied_at": "2026-10-30T10:06:36+05:30", "files_count": 1
      }
    ],
    "counts": { "pending": 1, "approved": 4, "rejected": 0 },
    "page": 1, "per_page": 20, "total": 5, "last_page": 1
  }
}
```

- `status` is the application's status: `pending`, `approved`, `rejected` or `withdrawn` (the employee took it back). If HR decided its days separately, a pending day makes the whole application `pending`.
- `status_label` is ready to show:
  - `Pending with reporting manager`, `Pending with department head` or `Pending with HR`;
  - `Approved`;
  - `Rejected`.
- `reject_reason` holds HR's reason when the application was rejected.
- `counts` covers every page.

### GET `/leaves/{id}`: one application
Takes any leave id of the application. The answer has the same fields as the list, plus:
- `dates`: every day with its own status;
- `history`: the approval trail, `[{ "step": "HR", "action": "submitted|approved|rejected|…", "by": "…", "note": "…", "at": "…" }]`;
- `files`: `[{ "name", "url", "size" }]`.

An application that isn't this employee's answers `404`.

### POST `/leaves/{id}/withdraw`: take back a pending application
Body: `{ "note": "…" }`, optional. Takes any leave id of the application. Its pending days are closed (status `withdrawn`), the approval steps stop, and a `withdrawn` line goes in the history. Days already decided stay as they are.

```json
{ "success": true, "message": "Leave withdrawn (1 day).", "data": { "id": 1052, "withdrawn_days": 1, "dates": ["2027-01-20"] } }
```

`409`: nothing pending (already approved, rejected or withdrawn). `404`: not this employee's.

---

## 9. Shifts

### GET `/shifts`: shift types
The shifts an employee can ask for. `can_request: false` means HR has switched shift requests off: hide the button.

`can_approve: true` means this person decides other people's requests (manager, division head, CEO, HR, admin): show the Approvals screen, with `waiting_for_me` as its badge.

```json
{
  "can_request": true,
  "can_approve": false,
  "waiting_for_me": 0,
  "usual_shift_id": 2,
  "request_kinds": [
    {
      "kind": "days",
      "label": "Selected days"
    },
    {
      "kind": "period",
      "label": "A period"
    },
    {
      "kind": "permanent",
      "label": "Permanent, from a date"
    }
  ],
  "max_days": 92,
  "earliest_date": "2026-12-20",
  "shifts": [
    {
      "id": 2,
      "name": "General Shift",
      "code": "GS",
      "color": "#99C7F1",
      "type": "strict",
      "start": "09:30",
      "end": "18:30",
      "total_hours": null,
      "hours_text": "09:30 am – 06:30 pm",
      "ends_next_day": false,
      "working_days": [
        "Monday",
        "Tuesday",
        "Wednesday",
        "Thursday",
        "Friday",
        "Saturday"
      ],
      "is_usual": true
    }
  ]
}
```

`start` and `end` are `null` for a flexible shift, which has `total_hours` instead. `ends_next_day` is `true` for a night shift.

### GET `/shifts/month`: shift and attendance, day by day

| Query | Required | Notes |
|---|---|---|
| `month` | no | `1`–`12`; defaults to this month |
| `year` | no | e.g. `2026`; defaults to this year |

`summary` and `legend` are the same as in `GET /attendance/calendar`. `days` has every day of the month:

```json
{
  "date": "2026-12-16",
  "weekday": "Wednesday",
  "when": "past",
  "shift": {
    "id": 2,
    "name": "General Shift",
    "code": "GS",
    "color": "#99C7F1",
    "type": "strict",
    "start": "09:30",
    "end": "18:30",
    "total_hours": null,
    "hours_text": "09:30 am – 06:30 pm",
    "ends_next_day": false,
    "working_days": [
      "Monday",
      "Tuesday",
      "Wednesday",
      "Thursday",
      "Friday",
      "Saturday"
    ],
    "working_day": true
  },
  "holiday": null,
  "leaves": [],
  "requested_shift": null,
  "attendance": {
    "status": "present",
    "status_label": "Present",
    "paid_day": 1,
    "first_in": "09:30",
    "last_out": "18:35",
    "worked_minutes": 485,
    "late": false,
    "late_note": null,
    "overtime_minutes": 0,
    "note": null,
    "breaks": {
      "count": 0,
      "minutes": 0
    }
  }
}
```

- `when`: `past`, `today` or `coming`. `attendance` is `null` for coming days.
- `shift` is `null` before the joining date and after leaving. `working_day: false` is the weekly off of that shift.
- `attendance.status` has the values of section 6.
- `requested_shift`: the name of a shift asked for on this day that is still waiting.
- `shift_changes`: changes of the shift that touch this month, with the old and the new shift.

### POST `/shifts/requests`: ask for another shift

| Field | Required | Notes |
|---|---|---|
| `kind` | yes | `days` (selected days), `period` or `permanent` |
| `shift_id` | yes | From `GET /shifts` |
| `dates` | for `days` | `["2026-12-28", "2026-12-30"]`; in form data also `2026-12-28,2026-12-30` |
| `from_date` | for `period`, `permanent` | `YYYY-MM-DD`, today or later |
| `to_date` | for `period` | `YYYY-MM-DD`, at most 92 days |
| `reason` | no | Up to 500 characters |

Answers `201` with the request. `422` with a ready-to-show `message` when the employee is already on that shift, a request for these days is waiting, payroll is generated for a day, or shift requests are switched off.

### GET `/shifts/requests`: my requests
Query: `status` (`pending`, `approved`, `rejected`, `withdrawn`), `page`, `per_page`. Newest first.

### GET `/shifts/requests/{id}`: one request

```json
{
  "id": 80,
  "kind": "days",
  "kind_label": "Selected days",
  "when": "22 Dec, 23 Dec",
  "from_date": "2026-12-22",
  "to_date": "2026-12-23",
  "dates": [
    "2026-12-22",
    "2026-12-23"
  ],
  "shift": {
    "id": 45,
    "name": "Morning Shift",
    "color": "#1452F5",
    "hours_text": "06:30 am – 02:30 pm"
  },
  "current_shift": "General Shift",
  "reason": "Doctor visit in the morning",
  "status": "approved",
  "status_label": "Approved",
  "waiting_with": null,
  "reject_reason": null,
  "days_not_changed": [],
  "can_withdraw": false,
  "requested_at": "2026-12-20T12:00:00+05:30",
  "history": [
    {
      "action": "submitted",
      "step": "Manager",
      "by": "Employee Name",
      "note": null,
      "at": "2026-12-20T12:00:00+05:30"
    },
    {
      "action": "override",
      "step": "Manager",
      "by": "HR Manager",
      "note": "Approved by HR",
      "at": "2026-12-20T12:00:00+05:30"
    }
  ]
}
```

- `status_label` is ready to show, e.g. `Pending with Manager`.
- `days_not_changed`: days left out when it was approved (payroll generated, or rostered as a day off), with the reason.

### POST `/shifts/requests/{id}/withdraw`
Only while `can_withdraw` is `true`; otherwise `409`.

### Approvals: for managers and HR
Who sees and decides what follows the person's role, as on the website: a manager or division head their team, HR and admin everybody. Anybody else gets `403`. The steps (manager, then HR) are set in *Attendance Settings*.

### GET `/shifts/approvals`: the requests

| Query | Notes |
|---|---|
| `status` | `waiting` (default: mine to decide now), `pending`, `approved`, `rejected`, `withdrawn`, `all` |
| `decided_by_me` | `1`: only those this person decided |
| `search` | Name or employee code |
| `page`, `per_page` | |

`counts` has the number in each state, for the tabs.

```json
{
  "status": "waiting",
  "counts": {
    "waiting": 3,
    "pending": 3,
    "approved": 0,
    "rejected": 0,
    "withdrawn": 0
  },
  "requests": [
    {
      "id": 92,
      "employee": {
        "id": 101,
        "name": "Employee Name",
        "code": "EMP001",
        "division": "Division",
        "designation": "Engineer",
        "photo_url": null
      },
      "kind": "days",
      "kind_label": "Selected days",
      "when": "23 Dec 2026",
      "from_date": "2026-12-23",
      "to_date": "2026-12-23",
      "dates": [
        "2026-12-23"
      ],
      "shift": {
        "id": 45,
        "name": "Morning Shift",
        "color": "#1452F5",
        "hours_text": "06:30 am – 02:30 pm"
      },
      "current_shift": "General Shift",
      "reason": "Family work",
      "status": "pending",
      "status_label": "Pending with Manager",
      "waiting_with": "Manager",
      "reject_reason": null,
      "days_not_changed": [],
      "requested_at": "2026-12-20T12:00:00+05:30",
      "can_act": true,
      "note_needed_to_approve": false,
      "decided_by": null,
      "decided_at": null,
      "decision_note": null
    }
  ],
  "pagination": {
    "page": 1,
    "per_page": 20,
    "total": 3,
    "last_page": 1
  }
}
```

- `can_act: true`: show Approve and Reject.
- `note_needed_to_approve: true`: HR is deciding ahead of the manager, so a note is required.
- `decided_by`, `decided_at`, `decision_note` are filled in once it is approved or rejected.

### GET `/shifts/approvals/{id}`: one request
The same fields, plus `history`.

### POST `/shifts/approvals/{id}/approve`
`{ "note": "..." }`, optional unless `note_needed_to_approve` is `true`. `message` says whether the shift is changed or the request moved on to the next step.

### POST `/shifts/approvals/{id}/reject`
`{ "note": "..." }`: the reason is required, and the employee sees it.

Both answer the updated request. `422`: the note is missing. `403`: not yours to decide. `404`: not your team. `409`: already decided or withdrawn; reload the list.

---

## 10. Notifications

### GET `/notifications`
Query: `unread=1`, `page`, `per_page`. The same notices as the bell on the website, newest first.

```json
{
  "unread_count": 1,
  "notifications": [
    {
      "id": "2c053d81-e99f-4fc7-b262-c635a9599f11",
      "type": "shift_request",
      "title": "Your shift change is approved",
      "text": "22 Dec, 23 Dec: Morning Shift.",
      "shift_request_id": 80,
      "shift_request_of": "me",
      "read": false,
      "created_at": "2026-12-20T12:00:00+05:30"
    }
  ],
  "pagination": {
    "page": 1,
    "per_page": 20,
    "total": 1,
    "last_page": 1
  }
}
```

| type | When |
|---|---|
| `shift_request` | A shift request was approved, moved to the next step or rejected. `shift_request_id` opens it. For a manager or HR also: a request waits for their decision. |
| `shift_alert` | The shift has started and no login is recorded |
| `leave_added` | HR added approved leave from the attendance sheet |
| `permission` | A permission was approved or rejected, or HR added one. `permission_id` opens it. For HR also: a new request waits. |
| `alert` | HR or an admin sent an alert from Admin -> Email Log ("Send as: Alert"). `title` and `text` are their own words (the sender is on the last line of `text`). |

`shift_request_of`: `me` opens `/shifts/requests/{id}`, `team` opens `/shifts/approvals/{id}`.

There is no push message to the phone yet: ask for this list when the app opens or comes back to the front, and show `unread_count` as the badge.

### POST `/notifications/read`
`{ "ids": ["…"] }`, or no body to mark all as read. Answers the new `unread_count`.

---

## 11. Permissions (short time off)

A permission is a few hours off within one working day. By default 3 hours in a calendar month, all permissions together, split over 3 at most: one of 3 hours, or three of 1 hour. HR can change both on the website. Pending and approved ones count, rejected and withdrawn ones do not. No salary and no leave is deducted. HR approves.

### GET `/permissions`: how many are left, and my requests
Query: `date=YYYY-MM-DD` (the month `usage` is about, this month by default), `status` (`pending`, `approved`, `rejected`, `withdrawn`), `page`, `per_page`.

```json
{
  "limits": {
    "max_minutes_per_month": 180,
    "max_per_month": 3
  },
  "earliest_date": "2026-12-20",
  "usage": {
    "month": "2026-12",
    "limit": 3,
    "used": 1,
    "left": 0,
    "used_minutes": 180,
    "left_minutes": 0,
    "pending": 1,
    "taken": 0,
    "taken_minutes": 0,
    "overall_taken": 0,
    "overall_minutes": 0
  },
  "can_approve": false,
  "waiting_for_me": 0,
  "permissions": [
    {
      "id": 103,
      "date": "2026-12-22",
      "from_time": "09:30",
      "to_time": "12:30",
      "minutes": 180,
      "time_text": "09:30 am – 12:30 pm (3h)",
      "reason": "Bank",
      "status": "pending",
      "status_label": "Pending with HR",
      "decided_by": null,
      "decided_at": null,
      "decision_note": null,
      "can_withdraw": true,
      "requested_at": "2026-12-20T12:00:00+05:30"
    }
  ],
  "pagination": {
    "page": 1,
    "per_page": 20,
    "total": 1,
    "last_page": 1
  }
}
```

- `usage.used` and `used_minutes` count pending and approved ones of the month. `left` (how many) and `left_minutes` (how long together) are what can still be asked for; both are 0 once either is used up.
- `taken`, `overall_taken` and their minutes count approved ones only.
- `can_approve`: show the Approvals screen (HR only). `waiting_for_me`: the number for its badge.

### POST `/permissions`: ask for a permission

| Field | Notes |
|---|---|
| `date` | `YYYY-MM-DD`, today or later |
| `from_time`, `to_time` | `HH:MM`, 24 hours |
| `reason` | required, 500 characters at most |

`201` with the request. HR gets a notice. `422` with the reason in `message` when it is not allowed: longer than what is left of the month's hours, the month's number is used up, a past date, or it clashes with something else on that day.

```json
{
  "success": true,
  "message": "Request sent to HR.",
  "data": {
    "id": 103,
    "date": "2026-12-22",
    "from_time": "09:30",
    "to_time": "12:30",
    "minutes": 180,
    "time_text": "09:30 am – 12:30 pm (3h)",
    "reason": "Bank",
    "status": "pending",
    "status_label": "Pending with HR",
    "decided_by": null,
    "decided_at": null,
    "decision_note": null,
    "can_withdraw": true,
    "requested_at": "2026-12-20T12:00:00+05:30"
  }
}
```

### GET `/permissions/{id}`: one request
The same fields as above.

### POST `/permissions/{id}/withdraw`
Only while `can_withdraw` is `true`; otherwise `409`.

### Approvals: for HR
Anybody else gets `403` on the list and `404` on a single request.

### GET `/permissions/approvals`: the requests
Query: `status` (`pending` by default, `approved`, `rejected`, `withdrawn`, `all`), `search` (name or code), `page`, `per_page`. Answers `status`, `counts` (per status), `requests` and `pagination`.

### GET `/permissions/approvals/{id}`: one request
With how many the employee had in that month and overall (`usage`), and up to 20 earlier ones (`earlier`).

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "employee": {
      "id": 4728,
      "name": "Asha Rao",
      "code": "EMP0012"
    },
    "id": 103,
    "date": "2026-12-22",
    "from_time": "09:30",
    "to_time": "12:30",
    "minutes": 180,
    "time_text": "09:30 am – 12:30 pm (3h)",
    "reason": "Bank",
    "status": "pending",
    "status_label": "Pending with HR",
    "decided_by": null,
    "decided_at": null,
    "decision_note": null,
    "can_withdraw": false,
    "requested_at": "2026-12-20T12:00:00+05:30",
    "can_act": true,
    "usage": {
      "month": "2026-12",
      "limit": 3,
      "used": 1,
      "left": 0,
      "used_minutes": 180,
      "left_minutes": 0,
      "pending": 1,
      "taken": 0,
      "taken_minutes": 0,
      "overall_taken": 0,
      "overall_minutes": 0
    },
    "earlier": []
  }
}
```

### POST `/permissions/approvals/{id}/approve` and `/reject`
Body: `{ "note": "…" }`, needed to reject. `422`: the note is missing. `403`: your own request, somebody else decides it. `409`: already decided or withdrawn, or no longer allowed; reload the list.

---

## 12. Home screen

### GET `/dashboard`
Everything the app's home screen shows, in one call.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "date": "2026-12-31",
    "employee": { "id": 4919, "name": "Test Employee", "photo_url": "https://…/img/gravatar.png" },
    "today": {
      "shift": { "name": "General Shift", "type": "strict", "start": "09:30", "end": "18:30", "working_day": true },
      "clocked_in": false, "on_break": false, "worked_minutes": 0,
      "clock_status": { "state": "not_clocked_in", "message": "Not clocked in today", "show_clock_in_button": true, "show_clock_out_button": false, "clock_in": null, "clock_out": null, "biometric_synced_at": "2026-12-31T12:42:31+05:30" },
      "requirements": { "photo": "off", "location": "mandatory" },
      "can_clock_in": true
    },
    "this_month": {
      "counted_until": "2026-12-30", "days_counted": 10, "days_paid": 9.5, "lop_days": 0.5, "late_marks": 1,
      "period_start": "2026-12-21", "period_end": "2027-01-20",
      "note": "Today is not counted until it is over."
    },
    "leave_balance": [ { "name": "Sick", "code": "SL", "remaining": 8, "allowed": 8, "color": "#DB1313" } ],
    "leave_requests": [
      { "id": 1052, "type": "Sick", "date": "2027-01-20", "half_day": false, "status": "withdrawn", "waiting_with": null },
      { "id": 1050, "type": "Sick", "date": "2027-01-12", "half_day": false, "status": "pending", "waiting_with": "Manager" }
    ],
    "last_payslip": { "id": 65, "month": "November 2026", "net_pay": 26920 },
    "overtime_balance_hours": 12.5,
    "upcoming_holidays": [ { "name": "Sankranti", "date": "2027-01-14" } ],
    "celebrations": [
      { "name": "Ravi Kumar", "what": "Birthday", "type": "birthday", "date": "2027-01-01", "in_days": 1, "is_me": false },
      { "name": "Latha P", "what": "5 years at work", "type": "work_anniversary", "date": "2027-01-01", "in_days": 1, "is_me": false }
    ],
    "assets_held": 0,
    "approvals_waiting": { "leaves": 0, "attendance_corrections": 0, "shift_requests": 0, "permissions": 0, "resignations": 0, "total": 0 }
  }
}
```

- `today` is the same as `GET /attendance/today` (section 6).
- `this_month` runs from the start of the pay period to **yesterday**. Today is left out until it is over, so a half-done day never shows as loss of pay.
- `last_payslip`, `overtime_balance_hours`: `null` when there is none, or when the module is off.
- `celebrations`: birthdays and work anniversaries coming up. `is_me` marks the employee's own (the name then says `You`).
- `approvals_waiting`: for managers and HR; see section 13.

---

## 13. Approvals inbox (managers, HR)

### GET `/approvals`
One list of everything waiting for this person to decide, oldest date first, with counts. A plain employee gets zeros and an empty list.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "counts": { "leaves": 1, "attendance_corrections": 0, "shift_requests": 0, "permissions": 0, "resignations": 0, "total": 1 },
    "items": [
      {
        "kind": "leave", "id": 1050,
        "employee": { "id": 4919, "name": "Test Employee", "photo_url": "https://…/img/gravatar.png" },
        "title": "Sick · 2 days", "date": "2027-01-12", "to_date": "2027-01-13", "step": "Manager",
        "open": "GET /team/leaves/1050"
      }
    ]
  }
}
```

| `kind` | Open with | Decide with |
|---|---|---|
| `leave` | `GET /team/leaves/{id}` | section 15 |
| `attendance_correction` | `GET /team/attendance-corrections/{id}` | section 16 |
| `shift_request` | `GET /shifts/approvals/{id}` | section 9 |
| `permission` (HR) | `GET /permissions/approvals/{id}` | section 11 |
| `resignation` (HR) | `GET /hr/resignations/{id}` | section 22 |

The same `counts` come in `GET /me` (`access.approvals_waiting`) and `GET /dashboard`, for a badge.

---

## 14. Attendance corrections (regularisation)

A forgotten or wrong punch: the employee asks for the right times for a day. It goes through the same steps as on the website (reporting manager, then HR). When it is approved, the day's attendance is set to these times.

### POST `/attendance/corrections`

| Field | Required | Notes |
|---|---|---|
| `date` | yes | `YYYY-MM-DD`, today or up to 62 days back |
| `clock_in` | yes | `HH:MM`, 24 hours, local time |
| `clock_out` | no | `HH:MM`. Earlier than `clock_in` means the next day (night shift) |
| `work_from_type` | no | `office` (default), `home` or `other` |
| `other_location` | with `other` | Where they worked, up to 150 characters |
| `reason` | yes | Up to 1000 characters |

Answers `201` with the request (as `GET /attendance/corrections/{id}`):

```json
{
  "success": true,
  "message": "Correction request sent.",
  "data": {
    "id": 9, "date": "2026-12-28", "clock_in": "09:30", "clock_out": "18:30", "clock_out_next_day": false,
    "work_from": "office", "other_location": null, "reason": "Forgot to clock out",
    "status": "pending", "status_label": "Pending with reporting manager", "waiting_with": "Reporting manager",
    "reject_reason": null, "applied_at": "2026-12-31T05:11:03+05:30",
    "history": [ { "step": "Reporting manager", "action": "submitted", "by": "Test Employee", "note": null, "at": "2026-12-31T05:11:03+05:30" } ]
  }
}
```

`422`: a field is wrong, the day is in the future or too far back, or the times are still to come. `409`: a pending request for that day exists already; withdraw it first.

### GET `/attendance/corrections`: my requests
Query: `status` (`pending`, `approved`, `rejected`, `withdrawn`), `page`, `per_page` (default 20, max 100). Answers `requests` (newest day first, without `history`), `counts` per status, `page`, `per_page`, `total`, `last_page`.

### GET `/attendance/corrections/{id}`: one request
With `history`, the approval trail. Somebody else's request answers `404`.

### POST `/attendance/corrections/{id}/withdraw`
Only while pending. Answers the request with `status` `withdrawn`. `409`: already decided or withdrawn.

`status` is one of `pending`, `approved`, `rejected`, `withdrawn`.

---

## 15. Team leave (managers, HR)

For reporting managers, division heads, anyone in a leave approval step, and HR. Anybody else gets `403` (`Team leave is for managers and HR.`). `GET /me` → `access.my_team` says whether to show the screen.

Who is in the list: a manager sees the people who report to them (and their teams); HR, and people who can see or approve all leave, see everyone. Nobody sees their own leave here.

### GET `/team/leaves`

| Query | Notes |
|---|---|
| `status` | `pending` (default), `approved`, `rejected`, `withdrawn` or `all` |
| `waiting_for_me` | `1`: only the applications waiting for my decision (any date) |
| `user_id` | One employee |
| `from`, `to` | Leave dates; default 60 days back to 120 days ahead |
| `search` | Name or employee ID |
| `page`, `per_page` | Default `1` and `20`; max 100 |

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "status": "pending", "from": "2026-11-01", "to": "2027-04-30",
    "counts": { "pending": 1, "approved": 0, "rejected": 0, "withdrawn": 0 },
    "waiting_for_me": 1,
    "applications": [
      {
        "id": 1050, "unique_id": "PaAVjumWP8cKSBTA",
        "employee": { "id": 4919, "name": "Test Employee", "employee_id": "TEST001", "photo_url": "https://…/img/gravatar.png" },
        "leave_type": { "id": 2, "name": "Sick", "color": "#DB1313" },
        "duration": "multiple", "half_day_type": null, "from_date": "2027-01-12", "to_date": "2027-01-13", "days": 2, "paid": true,
        "reason": "Fever",
        "status": "pending", "status_label": "Pending with manager", "waiting_with": "Manager",
        "can_decide": true, "note_needed_to_approve": false,
        "reject_reason": null, "approve_note": null, "applied_at": "2026-12-31T05:11:03+05:30", "files_count": 0
      }
    ],
    "page": 1, "per_page": 20, "total": 1, "last_page": 1
  }
}
```

- `can_decide`: show the Approve / Reject buttons.
- `note_needed_to_approve`: HR deciding before an earlier step (for example the manager): a `note` is needed to approve.
- `waiting_for_me` (the number) is for a badge.

### GET `/team/leaves/{id}`: one application
The same fields, plus `dates` (each day with its status), `balance` (`allowed`, `remaining`, `unlimited` for that leave type), `history` (the approval trail) and `files` (`name`, `url`, `size`). An application outside this person's team answers `404`.

### POST `/team/leaves/{id}/approve`
Body: `{ "note": "…" }`, optional (needed when `note_needed_to_approve` is true).

- Last step: the leave is approved, the employee is told, and the balance changes, as on the website. Message `Leave approved.`, `outcome` `approved`.
- Earlier step: it moves on. Message `Approved. It now goes to the HR.`, `outcome` `advanced`, `waiting_with` the next step.

The answer is the application as in `GET /team/leaves/{id}`, plus `outcome`.

### POST `/team/leaves/{id}/reject`
Body: `{ "reason": "…" }`, **required**. The whole application is rejected, `outcome` `rejected`.

Errors for both: `403` own leave, or it is waiting for somebody else (the message says who); `409` nothing pending any more (reload); `422` the reason or note is missing, or a document the leave type needs has not come in yet.

---

## 16. My Team (managers, HR)

For reporting managers, division heads, managers and CEOs in the leave chain, and HR. Anybody else gets `403` (`My Team is for managers and HR.`); `GET /me` → `access.my_team` says whether to show it.

Who is in the team: the people who report to this person, the division they head, and those whose leave comes to them. HR, and people who see all attendance, see everybody. Never themselves; only active employees. A member outside the team answers `404`.

### GET `/team/members`: my team
Query: `state` (one of the states below, or `late`), `search` (name or employee ID), `page`, `per_page` (default 50, max 200). Sorted by name.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "date": "2026-12-31",
    "counts": { "clocked_in": 0, "clocked_out": 0, "on_leave": 0, "half_day_leave": 0, "not_in": 1, "week_off": 0, "holiday": 0, "late": 0 },
    "states": [ { "state": "clocked_in", "label": "In" }, { "state": "clocked_out", "label": "Clocked out" }, "…" ],
    "members": [
      {
        "id": 4919, "name": "Test Employee", "employee_id": "TEST001", "photo_url": "https://…/img/gravatar.png",
        "designation": "CAD Engineer", "division": "IT Department", "mobile": "9876543210", "email": "employee@company.com",
        "reports_to_me": true,
        "today": {
          "state": "clocked_out", "label": "Clocked out", "first_in": "10:41", "last_out": "18:36", "worked_minutes": 461,
          "late": true, "shift": "General Shift", "shift_hours": "09:30–18:30", "leave": null
        }
      }
    ],
    "page": 1, "per_page": 50, "total": 1, "last_page": 1
  }
}
```

| `today.state` | Meaning |
|---|---|
| `clocked_in` | In now (an open punch today) |
| `clocked_out` | Came in today and clocked out |
| `on_leave` | Approved leave today (`leave.type`) |
| `half_day_leave` | Approved half-day leave (`leave.half`: `first_half` / `second_half`) |
| `not_in` | No punch yet on a working day |
| `week_off` / `holiday` | Not a working day |

`late` is the late mark of today's first punch. Times are local `HH:MM`.

### GET `/team/attendance/today`: who is in today
The same answer as `/team/members`, ordered by state (in, clocked out, on leave, …, then name). Use `state` to show one group.

### GET `/team/members/{id}`: one member

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "employee": { "id": 4919, "name": "Test Employee", "employee_id": "TEST001", "…": "as in the list" },
    "today": { "state": "not_in", "label": "Not in yet", "…": "as in the list" },
    "this_month": {
      "counted_until": "2026-12-30", "days_counted": 10, "days_paid": 9.5, "lop_days": 0.5,
      "paid_leave_days": 0, "absent_days": 0.5, "late_marks": 1,
      "period_start": "2026-12-21", "period_end": "2027-01-20", "note": "Today is not counted until it is over."
    },
    "leave_balance": [ { "id": 2, "name": "Sick", "code": "SL", "color": "#DB1313", "unlimited": false, "allowed": 8, "used": 0, "remaining": 8 } ],
    "upcoming_leave": [ { "id": 1050, "date": "2027-01-12", "type": "Sick", "half_day": null, "status": "pending" } ],
    "waiting": { "leaves": 1, "attendance_corrections": 0 },
    "links": {
      "attendance": "GET /team/members/4919/attendance",
      "leaves": "GET /team/leaves?status=all&user_id=4919",
      "attendance_corrections": "GET /team/attendance-corrections?status=all&user_id=4919"
    }
  }
}
```

`this_month` runs from the start of the pay period to yesterday (`counted_until` is `null` on the first day of the period). `upcoming_leave`: approved and pending days in the next 60 days.

### A member's attendance
The employee's own attendance screens (section 6), read for the member. Each answer starts with `employee` (`id`, `name`); the rest is exactly as in section 6.

| Call | Same as |
|---|---|
| GET `/team/members/{id}/attendance/calendar?month=&year=` | `GET /attendance/calendar` |
| GET `/team/members/{id}/attendance?from=&to=&status=` | `GET /attendance` |
| GET `/team/members/{id}/attendance/day/{YYYY-MM-DD}` | `GET /attendance/day/{date}` (punches with photo and place, breaks) |

### Attendance corrections of my team

#### GET `/team/attendance-corrections`
Query: `status` (`pending` by default, `approved`, `rejected`, `withdrawn`, `all`), `waiting_for_me` (`1`: only those waiting for my decision), `user_id`, `search`, `page`, `per_page`. Covers the last 120 days (all dates with `waiting_for_me`). Answers `status`, `counts`, `waiting_for_me` (a number, for a badge), `requests`, `page`, `per_page`, `total`, `last_page`. Each request is as in section 14, plus `employee` (`id`, `name`, `employee_id`, `photo_url`), `can_decide` and `deciding_ahead` (HR deciding before the reporting manager).

#### GET `/team/attendance-corrections/{id}`
With `history`, and `day_now`: how the day stands now, before the correction (`status`, `shift`, `shift_hours`, `first_in`, `last_out`, `worked_minutes`).

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "employee": { "id": 4919, "name": "Test Employee", "employee_id": "TEST001", "photo_url": "https://…/img/gravatar.png" },
    "id": 13, "date": "2026-12-29", "clock_in": "09:15", "clock_out": "18:45", "clock_out_next_day": false,
    "work_from": "office", "other_location": null, "reason": "Biometric missed me",
    "status": "pending", "status_label": "Pending with reporting manager", "waiting_with": "Reporting manager",
    "reject_reason": null, "applied_at": "2026-12-31T05:20:41+05:30",
    "can_decide": true, "deciding_ahead": false,
    "history": [ { "step": "Reporting manager", "action": "submitted", "by": "Test Employee", "note": null, "at": "2026-12-31T05:20:41+05:30" } ],
    "day_now": { "status": "absent", "shift": "General Shift", "shift_hours": "09:30–18:30", "first_in": null, "last_out": null, "worked_minutes": 0 }
  }
}
```

#### POST `/team/attendance-corrections/{id}/approve`
Body: `{ "note": "…" }`, optional.
- Reporting manager, with HR after them: it moves on. Message `Approved. It now goes to HR.`, `outcome` `advanced`.
- Last step (HR, or HR deciding ahead): the day's attendance gets the asked times, as on the website, and the employee is told. Message `Correction approved. The attendance is updated.`, `outcome` `approved`.

#### POST `/team/attendance-corrections/{id}/reject`
Body: `{ "reason": "…" }`, **required**. `outcome` `rejected`; the employee is told.

Errors for both: `403` it is waiting for somebody else (the message says who), `409` already decided or withdrawn (reload), `422` the reason is missing.

---

## 17. My overtime (OT bank)

### GET `/overtime`
Query: `month`, `year`: a salary month (January = 21 Dec – 20 Jan); default the current one. The same figures as Payroll → OT Hours, for the signed-in employee.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "enabled": true,
    "balance_hours": 102.92, "balance_days": 12.87, "day_hours": 8,
    "period": { "label": "January - 2027", "start": "2026-12-21", "end": "2027-01-20" },
    "period_totals": { "ot_hours": 1.5, "bank_hours": 1.5, "days_with_ot": 2 },
    "days": [
      { "date": "2026-12-29", "day_type": "weekday", "first_in": "08:59", "last_out": "18:32", "worked_minutes": 513, "ot_minutes": 33, "rate": 1, "bank_hours": 0.55, "note": null }
    ],
    "movements": [
      { "period": "October - 2026", "type": "encashed", "label": "OT encashed", "hours": -20, "days": null, "amount": 2500, "payslip_number": null, "counted": false, "note": "20h x 125.00", "at": "2026-10-24T15:01:59+05:30" },
      { "period": "October - 2026", "type": "compensated", "label": "Used to cover loss of pay", "hours": -16, "days": 2, "amount": null, "payslip_number": null, "counted": false, "note": "2 LOP day(s) covered at 8h a day", "at": "2026-10-24T15:01:59+05:30" }
    ]
  }
}
```

- Bank hours are overtime × its rate (a week-off hour at 1.5× is 1.5 bank hours). `balance_days` = `balance_hours` / `day_hours`.
- `day_type`: `weekday`, `weekend` or `holiday`.
- `movements`: the last 24 uses and corrections, newest first. `type`: `compensated` (covered loss of pay), `encashed` (paid out), `adjusted` (corrected by HR). `counted`: already taken off the balance (once the payslip is issued; HR corrections at once).
- When the company does not track overtime: `{ "enabled": false }` with the message `Overtime is not tracked for your company.`

---

## 18. Celebrations

### GET `/celebrations`
Query: `days` (1–31, default 7). Colleagues' birthdays and work anniversaries from today on.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "from": "2026-12-31", "to": "2027-01-13",
    "today": [],
    "upcoming": [
      { "id": 5101, "name": "Ravi Kumar", "photo_url": "https://…/avatar.png", "division": "Scan to CAD", "is_me": false,
        "type": "birthday", "what": "Birthday", "years": null, "date": "2027-01-01", "in_days": 1 },
      { "id": 5102, "name": "Latha P", "photo_url": "https://…/avatar.png", "division": "BIM", "is_me": false,
        "type": "work_anniversary", "what": "5 years at work", "years": 5, "date": "2027-01-01", "in_days": 1 }
    ]
  }
}
```

No birth year or age is given. `is_me` marks the employee's own.

---

## 19. Form 16

### GET `/form-16`: the years I can download
The financial years (April – March) in which this employee has an issued payslip.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "current_year": "2026-27",
    "years": [
      { "financial_year": "2026-27", "label": "April 2026 – March 2027", "payslips": 8, "in_progress": true, "download": "GET /form-16/download?financial_year=2026-27" }
    ]
  }
}
```

`in_progress`: the year is still running, so the certificate shows the figures so far.

### GET `/form-16/download?financial_year=2026-27`
The PDF, the same as My Payslips → Form 16 on the website (`form-16-<name>-<year>.pdf`). `financial_year` defaults to the current one. `404`: no payslip has been issued for that year yet. Always the signed-in employee's own.

---

## 20. Push notifications: device tokens

The app saves the phone's push token (Firebase) after sign-in, and removes it on sign-out. Nothing is pushed yet; the tokens are kept ready for push notifications.

### POST `/devices`

| Field | Required | Notes |
|---|---|---|
| `token` | yes | The push token |
| `platform` | yes | `android`, `ios` or `web` |
| `device_name` | no | For example `Pixel 8` |
| `app_version` | no | For example `1.4.0` |

`201` `Device saved.` for a new token, `200` `Device updated.` for a known one. Call it after every sign-in, and when the token changes. A token belongs to one person: the same phone signing in as somebody else moves it to them.

```json
{ "success": true, "message": "Device saved.", "data": { "id": 1, "platform": "android", "device_name": "Pixel 8", "app_version": "1.4.0", "this_device": true, "last_seen_at": "2026-12-31T05:27:11+05:30", "added_at": "2026-12-31T05:27:11+05:30" } }
```

### GET `/devices`
My saved devices, last seen first. `this_device`: saved with the sign-in making this call.

### DELETE `/devices/{id}`
Before signing out. `404`: not one of mine.

---

## 21. My interviews (interview panel)

For employees on a recruitment interview panel. Scheduling, marks and results stay on the website.

### GET `/interviews`

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "to_do": [
      {
        "id": 9, "round": "Technical", "test_round": false, "candidate_name": "Test Candidate", "position": "Gis Engineer",
        "mode": "video", "mode_label": "Video call",
        "starts_at": "2026-12-31T02:27:12+05:30", "ends_at": "2026-12-31T03:12:12+05:30", "duration_minutes": 45,
        "location": null, "meeting_link": "https://meet.example.com/abc",
        "status": "scheduled", "status_label": "Scheduled", "result": null, "result_label": null, "my_scorecard_given": false
      }
    ],
    "upcoming": [ "…" ],
    "done": [ "…" ]
  }
}
```

- `to_do`: interviews that have taken place and still wait for my scorecard (or, for a test round, the marks).
- `upcoming`: scheduled, still ahead.
- `done`: the rest, newest first (up to 50).

### GET `/interviews/{id}`
The same fields, plus:
- `notes`, and `interviewers` (`id`, `name`, `scorecard_given`);
- `candidate`: `name`, `current_designation`, `current_company`, `total_experience`, `qualification`, `skills`, and `resume` (`name`, `download`), or `null`;
- `questions`: the scorecard questions, in order;
- `can_give_scorecard`, `my_scorecard`;
- `scorecards`: the others' scorecards, only once I have given mine (`null` before);
- `recommendations`: `hire`, `maybe`, `no_hire` with labels.

Somebody not on the panel (and without Recruitment access) gets `404`.

### POST `/interviews/{id}/feedback`: give my scorecard

```json
{ "ratings": [5, 4, 3, 4], "overall": 4, "recommendation": "hire", "comments": "Strong GIS basics, good attitude" }
```

- `ratings`: 1–5 per question, in the order of `questions`; optional.
- `overall`: 1–5, required.
- `recommendation`: `hire`, `maybe` or `no_hire`, required.
- `comments`: at least 5 characters, required.

`201` `Thank you - your scorecard is saved.` The first scorecard marks the interview completed. Once the last one is in, the round's score and next step follow, as on the website.

Errors:
- `403`: not on the panel.
- `409`: already given.
- `422`: the interview has not taken place yet, it is a test round, or a field is missing.

### GET `/interviews/{id}/resume/download`
The candidate's résumé file, for the panel.

---

## 22. Resignation

The same steps as the website's *Resignation* page. The employee sends a resignation. HR is told by e-mail, as on the website. While HR has not decided, the employee can change it or withdraw it, and both sides can send messages. Only one live resignation at a time (pending, or approved and in notice).

`status` is one of `pending`, `rejected`, `notice_period` (approved, the last working day has not passed) or `completed` (approved, the last working day has passed).

### GET `/resignation`: my resignations

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "employment_status": "notice_period",
    "can_submit": false,
    "open_id": 46,
    "resignations": [
      {
        "id": 46, "status": "notice_period", "resignation_date": "2026-12-31",
        "reason": "Moving to Hyderabad", "notice_served": "yes", "remarks": null,
        "notice_period": "Short Term Notice period (31 Days)", "notice_start_date": "2026-12-31", "last_working_date": "2027-01-31",
        "hr_remarks": null, "reviewed_by": "Test HR", "reviewed_at": "2026-12-31T02:55:30+00:00",
        "submitted_at": "2026-12-31T02:55:29+00:00", "can_edit": false,
        "messages": [
          { "from": "employee", "name": "You", "message": "Can my last day be the 31st?", "at": "2026-12-31T02:55:29+00:00" },
          { "from": "admin", "name": "Test HR", "message": "Yes, we can discuss.", "at": "2026-12-31T02:55:29+00:00" }
        ]
      }
    ]
  }
}
```

- `can_submit`: show the *Resign* button only when `true`.
- `notice_period`, `notice_start_date`: set when HR approves. The notice runs from the approval day for the period HR chose.
- `hr_remarks`: HR's reason when rejected.

### POST `/resignation`: send my resignation

| Field | Required | Notes |
|---|---|---|
| `resignation_date` | yes | `YYYY-MM-DD` |
| `reason` | yes | up to 255 characters |
| `notice_served` | no | `yes` or `no`: will the employee serve the notice period |
| `remarks` | no | up to 1000 characters |

`201` *"Your resignation has been submitted successfully. HR will review it shortly."* with the resignation. `409` when one is already pending or approved.

### GET `/resignation/{id}`: one resignation
Same fields as in the list, with its messages.

### PUT `/resignation/{id}`: change it
Same fields as POST (send them all). Only while `pending`; otherwise `409`.

### DELETE `/resignation/{id}`: withdraw it
Only while `pending`; otherwise `409`. It is removed, as on the website.

### POST `/resignation/{id}/reply`: message HR
`message` (required, up to 2000). `201`, with the resignation and all its messages. HR is told by e-mail.

### For HR: the resignations of the company

For people who may approve resignations on the website (*edit employees* = All). `GET /me` says so in `access.approves_resignations`. Everybody else gets `403` *"Resignations are for HR."* Pending ones also appear in the approvals inbox (section 13).

#### GET `/hr/resignations?status=pending&search=&page=&per_page=`
`status`: `pending` (default), `notice_period`, `rejected`, `completed` or `all`. `search`: name or employee ID. 20 a page (`per_page` up to 100). Each row has `employee` (`id`, `name`, `employee_id`, `designation`, `division`, `photo_url`, `joining_date`) and the fields above (no messages); `counts` gives the number for each status.

#### GET `/hr/resignations/{id}`
One resignation with its messages, plus `can_decide` and, while pending, the `notice_periods` to choose from.

#### GET `/hr/resignations/notice-periods`
The company's notice periods: `[{ "id": 3, "months": 1, "label": "Short Term Notice period (30 Days)" }, …]`.

#### POST `/hr/resignations/{id}/approve`
`notice_period_id` (required, from the list). Exactly the website's approval: the notice starts today, the last working day is set, the exit with its checklist is started, the employee moves to notice period, and the employee and HR get the e-mails. `409` if already decided, or if the employee already has an approved resignation or an exit in progress.

#### POST `/hr/resignations/{id}/reject`
`reason` (required, up to 1000). The employee stays confirmed and is told by e-mail. `409` if already decided.

#### POST `/hr/resignations/{id}/reply`
`message` (required, up to 2000). The employee is told by e-mail.

---

## 23. Sales in the field (CRM)

For sales people with lead access (Settings → Access). While Sales is marked **Coming soon**, every call here answers `403` with `Sales is coming soon.`; without lead access, `403` `Leads are not switched on for you.` (tenders: `Tenders are not switched on for you.`).

| Method | Path | What it does |
|---|---|---|
| GET | `/crm/my-day` | Today: `counts`, `waiting`, `overdue`, `today` (follow-ups), `meetings`, `upcoming` |
| GET | `/crm/options` | Lists for the forms: `service_lines`, `sources`, `activity_types`, `outcomes`, `ratings`, plus `can_add` |
| GET | `/crm/leads?status=all&search=&page=` | My leads (owner, SDR or handed to me), open ones unless `status=all`, 30 a page |
| GET | `/crm/leads/{id}` | One lead with its last 20 `activities` and `can_edit` |
| POST | `/crm/leads` | Quick add: `company_name`, `contact_name`, `mobile` / `phone` / `email`, `title?`, `service_line?`, `source?`, `city?`, `description?`, `latitude?`, `longitude?`, `next_action?`, `next_action_date?` (default the next working day). `201`; a likely duplicate is added with a warning in the message, a blocked one answers `422` |
| POST | `/crm/leads/{id}/activities` | Log a call / visit: `type` (default `call`), `summary`, `outcome?`, `next_action`, `next_action_date` (needed for an open lead), `latitude?`, `longitude?` (a map link is added to the summary) |
| POST | `/crm/leads/{id}/snooze` | Move the follow-up: `date` (`YYYY-MM-DD`, default the next working day, not in the past) |
| GET | `/crm/tenders` | My open tenders (bid owner or creator), by deadline |
| GET | `/crm/tenders/approvals` | Go/No-Go decisions waiting for me |
| POST | `/crm/tenders/{id}/decide` | `decision`: `approve` or `reject` (required); `comment` (required for `reject`, a No-Go). `422` for any other `decision` |

---

## 24. My tasks (My Work)

The website's *My Work* and *Tasks* for the signed-in person: the tasks they are on (epics left out), one task, one progress update and a status change. A task opens only for the people on it, or a manager of its project; anything else answers `404`.

### GET `/tasks`: my tasks
`status`: `open` (default), `completed`, `all`; `project_id`; `search` (title or task code); 50 a page.
Each task has `group`, as on My Work: `blocked` (held up: an open roadblock or On Hold), `late`, `today`, `week`, `later`, `none` (no due date) or `completed`.

```json
{
  "success": true, "message": "OK",
  "data": {
    "status": "open",
    "summary": { "open": 1, "late": 0, "held_up": 0, "hours_today": 0, "hours_this_week": 0 },
    "projects": [],
    "tasks": [
      {
        "id": 22, "code": "PRJ-12", "heading": "Column schedule - Block A", "project": null,
        "status": { "slug": "to_do", "name": "To Do", "color": "#f5c308" }, "step": null, "priority": "high",
        "due_date": "2027-01-04", "completed_on": null, "group": "week", "group_label": "This week",
        "planned_units": null, "done_units": null, "unit": null,
        "hours_logged": 0, "my_hours": 0, "held_up": false, "sent_back": null
      }
    ],
    "pagination": { "page": 1, "per_page": 50, "total": 1, "last_page": 1 }
  }
}
```

### GET `/tasks/{id}`: one task
The list fields plus `description` (plain text), `start_date`, `estimate_minutes`, `assignees`, `stages` (the steps of the project, for `stage_id`), `statuses` (for the status change), `roadblocks` (open ones: need, from, needed_by, urgency), `history` (the last 15 progress entries: at, by, from_step, to_step, units_before, units_after, sent_back, note), `my_hours_today`, `can_change_status`.

### POST `/tasks/{id}/progress`: log progress
The website's My Work form in one call: `date` (`YYYY-MM-DD`, default today, up to 7 days back, not in the future), `hours` (0–16) and `minutes` (0–59) become a timesheet entry (not more than 16 hours on a day; the reporting manager is told when timesheets need approval), `memo`, `done_units`, `stage_id`, `reason` (needed when the step goes back). At least one of hours, units or step. Answers the task as in GET `/tasks/{id}`, with a message such as `2 h 30 min logged.`; `422` with the reason otherwise.

### POST `/tasks/{id}/status`: change the status
`status`: a `slug` from the task's `statuses` (`to_do`, `doing`, `completed` …). The same permission as the website's Tasks (*change status*); most employees cannot (`403`) and log progress instead. `On Hold` needs a roadblock raised on the website (`422`). The same status again answers `409`.

---

## 25. My expense claims

The website's *My Expense Claims*: money the employee spent for work, to be paid back. A claim waits for the reporting manager (`pending`), is `approved` or `rejected`, and Finance then marks it reimbursed on the website (outside payroll). The checks are the website's own: amount with GST, the date not in the future, a category, a valid GSTIN when given, and a **bill for claims above ₹500**.

### GET `/claims/options`
`categories` (for `category_id`), `projects` (for `project_id`), `bill` (`required_above` 500, `file_types`, `max_mb` 10) and `approver` (the reporting manager's name).

### GET `/claims`: my claims
`status`: `all` (default), `pending`, `approved`, `rejected`; 25 a page.

```json
{
  "success": true, "message": "OK",
  "data": {
    "status": "all",
    "totals": { "waiting_approval": 1100, "to_receive": 0, "received_this_year": 0 },
    "counts": { "pending": 2, "approved": 0, "rejected": 0 },
    "claims": [
      {
        "id": 12, "item_name": "Cab to site", "date": "2026-12-31", "amount": 800, "gst_amount": 38.1,
        "category": { "id": 6, "name": "Travel" }, "project": null,
        "status": "pending", "status_label": "Waiting approval", "reimbursed": false, "has_bill": true,
        "submitted_at": "2027-01-02T08:49:00+05:30"
      }
    ],
    "pagination": { "page": 1, "per_page": 25, "total": 2, "last_page": 1 }
  }
}
```
`status_label`: `Waiting approval`, `To reimburse` (approved, not yet paid back), `Reimbursed` or `Rejected`.

### POST `/claims` (multipart/form-data): new claim
`item_name`, `purchase_date` (`YYYY-MM-DD`), `price` (with GST), `category_id`; optional `gst_amount`, `purchase_from`, `vendor_gstin`, `bill_no`, `project_id`, `description`, `bill` (file). `201` with the claim as in GET `/claims/{id}`; `422` with the reason (e.g. *Attach the bill (claims above ₹500 need one).*).

### GET `/claims/{id}`: one claim
The list fields plus `taxable`, `purchase_from`, `vendor_gstin`, `bill_no`, `description`, `bill_name`, `bill_url`, `approver`, `decided_by`, `decided_at`, `decision_note`, `reimbursed_on`, `reimbursed_by` (mode), `reimbursement_ref`, `can_edit`, `can_withdraw`.

### POST `/claims/{id}` (multipart/form-data): change a claim
Only while `pending` (`409` after): send all the fields again. A new `bill` replaces the old one; leave it out to keep it.

### DELETE `/claims/{id}`: withdraw
Only while `pending` (`409` after). The claim and its bill are deleted.

### GET `/claims/{id}/bill/download`
The bill file.

---

## 26. Team expense claims (managers)

The claims of the people who report to me, to approve or reject, as on the website. People who may approve any claim on the website (Admin, CFO, CEO …) see everyone's (`scope`: `everyone`). Nobody decides their own claim. `403` when nobody reports to me.

### GET `/team/claims`
`status`: `pending` (default), `approved`, `rejected`, `all`; `search` (name or item); 25 a page. `counts` per status and `pending_amount`. Each claim has `employee` (id, name, employee_id, designation) and the claim fields of GET `/claims`.

### GET `/team/claims/{id}`
One claim with its detail (as GET `/claims/{id}`), `bill_url` and `can_decide`.

### GET `/team/claims/{id}/bill/download`
The bill file.

### POST `/team/claims/{id}/approve`
`note` optional. Answers the claim (`status` `approved`, `decided_by`); `409` when already decided.

### POST `/team/claims/{id}/reject`
`reason` required (`422` without).

---

## 27. Returned assets

### GET `/assets/returned`
The assets the employee held before and has returned, latest first. `GET /assets` still lists only what they hold now; one asset opens with `GET /assets/{id}`.

```json
{
  "success": true, "message": "OK",
  "data": [
    {
      "id": 5, "name": "HP Monitor 24", "asset_code": "AST-0009", "type": "Monitor", "brand": "HP", "model": "P24",
      "serial_number": "CN12345", "image_url": null, "assigned_on": "2026-06-01", "returned_on": "2026-11-30",
      "condition_at_issue": "good", "condition_at_return": "damaged", "return_notes": "Stand broken", "recovery_amount": 1500
    }
  ]
}
```

---

## 28. Probation requests (HR)

The website's *Probation Period Requests*: people whose probation has ended. Only for people who may decide on the website (`edit_employees` = all; others get `403`). Approve, reject and message run the website's own steps, so records, history and notices are the same.

### GET `/hr/probation-requests`
`status`: `pending` (default), `approved`, `rejected`, `all`; `search` (name or employee ID); 20 a page. `counts` per status and `probation_months` (from *Probation Period Settings*).

```json
{
  "success": true, "message": "OK",
  "data": {
    "status": "pending", "probation_months": 1,
    "counts": { "pending": 3, "approved": 25, "rejected": 1 },
    "requests": [
      {
        "id": 4609,
        "employee": { "id": 4627, "name": "Test Employee", "employee_id": "TEST001", "designation": "Sr Eng Modeler", "division": "TEKLA", "photo_url": "https://your-hrm-domain/img/gravatar.png" },
        "joining_date": "2026-07-01", "completion_date": "2026-08-01", "status": "pending", "employment_status": "probation",
        "remarks": null, "reviewed_by": null, "reviewed_at": null
      }
    ],
    "pagination": { "page": 1, "per_page": 20, "total": 3, "last_page": 1 }
  }
}
```

### GET `/hr/probation-requests/{id}`
One request plus `email`, `messages` (from, sender_type, message, at) and `can_decide`.

### POST `/hr/probation-requests/{id}/approve`
`remark` optional. The employee is **confirmed** and told. `409` when already decided.

### POST `/hr/probation-requests/{id}/reject`
`remark` required. As on the website, the employee is **off-boarded and their login turned off**.

### POST `/hr/probation-requests/{id}/message`
`message` required: goes to the employee's notifications and e-mail. Any time, also after the decision.

---

## 29. Quick reference

| Method | Path | Body |
|---|---|---|
| POST | `/auth/login` | email, password, device_name? |
| POST | `/auth/logout` | |
| POST | `/auth/refresh` | |
| POST | `/auth/forgot-password` | email |
| POST | `/auth/verify-reset-code` | email, code |
| POST | `/auth/reset-password` | email, code, password, password_confirmation |
| POST | `/auth/change-password` | current_password, password, password_confirmation |
| GET | `/me` | |
| POST | `/me` | multipart: mobile?, country_phonecode?, gender?, date_of_birth?, marital_status?, marriage_date?, address?, photo?, remove_photo? |
| GET | `/assets` | |
| GET | `/assets/{id}` | |
| GET | `/payslips?year=` | |
| GET | `/payslips/{id}` | |
| GET | `/payslips/{id}/download` | → PDF |
| GET | `/attendance?from=&to=&status=` | |
| GET | `/attendance/today` | |
| POST | `/attendance/clock-in` | multipart: photo / photo_base64, latitude, longitude, location_id?, accuracy?, address?, work_from_type?, working_from? |
| POST | `/attendance/clock-out` | same as clock-in |
| POST | `/attendance/breaks/start` | type, note?, latitude?, longitude? |
| POST | `/attendance/breaks/end` | latitude?, longitude? |
| GET | `/attendance/calendar?month=&year=` | |
| GET | `/attendance/day/{YYYY-MM-DD}` | |
| POST | `/attendance/corrections` | date, clock_in, clock_out?, work_from_type?, other_location?, reason |
| GET | `/attendance/corrections?status=&page=&per_page=` | |
| GET | `/attendance/corrections/{id}` | |
| POST | `/attendance/corrections/{id}/withdraw` | |
| GET | `/calendar?month=&year=` or `?from=&to=`, `&types=` | |
| GET | `/leaves/types` | |
| POST | `/leaves` | multipart: leave_type_id, duration, leave_date / from_date + to_date, reason, files[]?, mark_leave_anyway? |
| GET | `/leaves?status=&year=&page=&per_page=` | |
| GET | `/leaves/{id}` | |
| POST | `/leaves/{id}/withdraw` | note? |
| GET | `/shifts` | |
| GET | `/shifts/month?month=&year=` | |
| POST | `/shifts/requests` | kind, shift_id, dates / from_date / to_date, reason? |
| GET | `/shifts/requests?status=&page=&per_page=` | |
| GET | `/shifts/requests/{id}` | |
| POST | `/shifts/requests/{id}/withdraw` | |
| GET | `/shifts/approvals?status=&decided_by_me=&search=&page=&per_page=` | managers, HR |
| GET | `/shifts/approvals/{id}` | managers, HR |
| POST | `/shifts/approvals/{id}/approve` | note? |
| POST | `/shifts/approvals/{id}/reject` | note |
| GET | `/permissions?date=&status=&page=&per_page=` | |
| POST | `/permissions` | date, from_time, to_time, reason |
| GET | `/permissions/{id}` | |
| POST | `/permissions/{id}/withdraw` | |
| GET | `/permissions/approvals?status=&search=&page=&per_page=` | HR |
| GET | `/permissions/approvals/{id}` | HR |
| POST | `/permissions/approvals/{id}/approve` | note? |
| POST | `/permissions/approvals/{id}/reject` | note |
| GET | `/notifications?unread=&page=&per_page=` | |
| POST | `/notifications/read` | ids? |
| GET | `/dashboard` | |
| GET | `/overtime?month=&year=` | |
| GET | `/celebrations?days=` | |
| GET | `/form-16` | |
| GET | `/form-16/download?financial_year=` | → PDF |
| GET | `/devices` | |
| POST | `/devices` | token, platform, device_name?, app_version? |
| DELETE | `/devices/{id}` | |
| GET | `/interviews` | panel members |
| GET | `/interviews/{id}` | panel members |
| POST | `/interviews/{id}/feedback` | ratings[]?, overall, recommendation, comments |
| GET | `/interviews/{id}/resume/download` | → file |
| GET | `/team/members?state=&search=&page=&per_page=` | managers, HR |
| GET | `/team/attendance/today?state=&search=` | managers, HR |
| GET | `/team/members/{id}` | managers, HR |
| GET | `/team/members/{id}/attendance/calendar?month=&year=` | managers, HR |
| GET | `/team/members/{id}/attendance?from=&to=&status=` | managers, HR |
| GET | `/team/members/{id}/attendance/day/{YYYY-MM-DD}` | managers, HR |
| GET | `/team/attendance-corrections?status=&waiting_for_me=&user_id=&search=&page=&per_page=` | managers, HR |
| GET | `/team/attendance-corrections/{id}` | managers, HR |
| POST | `/team/attendance-corrections/{id}/approve` | note? |
| POST | `/team/attendance-corrections/{id}/reject` | reason |
| GET | `/approvals` | managers, HR |
| GET | `/team/leaves?status=&waiting_for_me=&user_id=&from=&to=&search=&page=&per_page=` | managers, HR |
| GET | `/team/leaves/{id}` | managers, HR |
| POST | `/team/leaves/{id}/approve` | note? |
| POST | `/team/leaves/{id}/reject` | reason |
| GET | `/resignation` | |
| POST | `/resignation` | resignation_date, reason, notice_served?, remarks? |
| GET | `/resignation/{id}` | |
| PUT | `/resignation/{id}` | resignation_date, reason, notice_served?, remarks? |
| DELETE | `/resignation/{id}` | |
| POST | `/resignation/{id}/reply` | message |
| GET | `/hr/resignations?status=&search=&page=&per_page=` | HR |
| GET | `/hr/resignations/notice-periods` | HR |
| GET | `/hr/resignations/{id}` | HR |
| POST | `/hr/resignations/{id}/approve` | notice_period_id |
| POST | `/hr/resignations/{id}/reject` | reason |
| POST | `/hr/resignations/{id}/reply` | message |
| GET | `/crm/my-day` | sales |
| GET | `/crm/options` | sales |
| GET | `/crm/leads?status=&search=&page=` | sales |
| GET | `/crm/leads/{id}` | sales |
| POST | `/crm/leads` | company_name, contact_name, mobile / phone / email, … |
| POST | `/crm/leads/{id}/activities` | type, summary, outcome?, next_action, next_action_date, latitude?, longitude? |
| POST | `/crm/leads/{id}/snooze` | date? |
| GET | `/crm/tenders` | sales |
| GET | `/crm/tenders/approvals` | sales |
| POST | `/crm/tenders/{id}/decide` | decision (approve / reject), comment |
| GET | `/assets/returned` | |
| GET | `/tasks?status=&project_id=&search=&page=` | |
| GET | `/tasks/{id}` | |
| POST | `/tasks/{id}/progress` | date?, hours?, minutes?, memo?, done_units?, stage_id?, reason? |
| POST | `/tasks/{id}/status` | status |
| GET | `/claims?status=&page=` | |
| GET | `/claims/options` | |
| POST | `/claims` | multipart: item_name, purchase_date, price, category_id, gst_amount?, purchase_from?, vendor_gstin?, bill_no?, project_id?, description?, bill? |
| GET | `/claims/{id}` | |
| POST | `/claims/{id}` | same as a new claim (while pending) |
| DELETE | `/claims/{id}` | (while pending) |
| GET | `/claims/{id}/bill/download` | → file |
| GET | `/team/claims?status=&search=&page=` | managers |
| GET | `/team/claims/{id}` | managers |
| GET | `/team/claims/{id}/bill/download` | → file |
| POST | `/team/claims/{id}/approve` | note? |
| POST | `/team/claims/{id}/reject` | reason |
| GET | `/hr/probation-requests?status=&search=&page=` | HR |
| GET | `/hr/probation-requests/{id}` | HR |
| POST | `/hr/probation-requests/{id}/approve` | remark? |
| POST | `/hr/probation-requests/{id}/reject` | remark |
| POST | `/hr/probation-requests/{id}/message` | message |

---

## 30. Notes for the server team
- **Phase 4 (2027-01-02):** tasks, expense claims, team claim approvals, returned assets and probation requests need **no migration and no new setting**; they read the tables the website already uses. Claim bills are kept privately under `storage/app/finance/expenses/{id}/`, as on the website.
- **Forgot-password codes** are kept in the application cache (`CACHE_DRIVER`, `file` by default) for 15 minutes. The code e-mail goes out through the same mail settings as every other HRM e-mail.
- **Database:** the API needs one new migration, `2026_10_27_100001_attendance_break_logs`. It runs with the other migrations. Shifts need `2026_12_31_100009_shift_tracking_and_requests`, permissions `2026_12_31_100016_time_permissions`.
- **Mobile app additions (2026-12-31):** one new migration, `2026_12_31_100026_mobile_device_tokens` (push tokens; it runs with the others), and one new config file, `config/mobile.php` (login length; upload it with the code). Push sending (Firebase) is not built yet; only rows whose `personal_access_token_id` still exists in `personal_access_tokens` belong to a signed-in phone.
- **Cron:** shift alerts and approvals that move on by themselves need the server cron; see `docs/SERVER_CRON.md`.
- **Login tokens:** stored in `personal_access_tokens` (Laravel Sanctum). An app login lasts **24 hours**; set `MOBILE_TOKEN_HOURS` in `.env` for another length (in hours, then `php artisan config:clear`). Other tokens are not touched. HR can revoke a phone's access by disabling the employee's login.
- **Clock-in photos:** saved under `storage/app/public/attendance-photos/{employee}/{YYYY-MM}/`. The server needs the `public/storage` link (`php artisan storage:link`) for the photo URLs to open.
- **Address:** the base URL has **no `/public`** in it. The server's `.env` must have `APP_URL` without `/public`, e.g. `https://arowanauk.com/hrm`. Old `/public/...` addresses are redirected.
- **Clock-in rules:** app clock-ins use the same photo/location settings as the website clock-in (*Attendance Settings*). They count in attendance and payroll like any other punch.
