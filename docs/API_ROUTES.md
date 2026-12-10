# API Routes

## Gate scanner

| Method | Route | Auth | Description |
|--------|-------|------|-------------|
| POST | `/gate/scan` | `X-Gate-Key` | Record a student's gate IN/OUT scan using their daily QR token |

Gate attendance uses Manila time. Each period records three scans: IN, a
duplicate scan that leaves the student IN, and OUT. Set
`GATE_SCAN_TIME_RULES_ENABLED=true` to enforce the 7:00 AM–12:00 PM and
12:00 PM–6:00 PM scan windows and automatically close open IN scans after one
hour or at the end of the period. Time rules are disabled by default for manual
testing. The scheduled `attendance:auto-close-gate-entries` command runs every
minute when time rules are enabled.

Base URL: `http://localhost:8000/api`

All authenticated routes require `Authorization: Bearer {token}` header.

## Auth

| Method | Route | Auth | Description |
|--------|-------|------|-------------|
| POST | `/login` | Public | Login → `{ user, token, dashboard_route }` |
| POST | `/logout` | Sanctum | Revoke current token |
| GET | `/user` | Sanctum | Current user profile |

## Admin (`role:admin`)

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/admin/dashboard` | Stats + chart data |
| GET | `/admin/students` | List students |
| POST | `/admin/students/import` | Import student roster CSV or selectable-text PDF |
| GET | `/admin/students/export-pdf` | Export student roster as PDF |
| POST | `/admin/students` | Create student |
| GET | `/admin/students/{student}` | Show student |
| PUT | `/admin/students/{student}` | Update student |
| DELETE | `/admin/students/{student}` | Delete student |

Student creation requires `student_number` to be exactly 12 digits. Roster CSV
imports also accept that 12-digit value with a trailing zero-only decimal
(for example, `.00` added by a spreadsheet) and store it without the decimal.
Roster imports require a student name but allow a missing LRN, student email,
strand, contact number, and parent details; missing LRNs and strands leave the
student unassigned until updated, and accounts without an email cannot sign in.
`N/A`, `N\A`, `none`, and `null` placeholder values are treated as blank.
Invalid student or parent email values are left blank and reported as import
warnings rather than causing the student row to fail.
Imports recognize ABM, HUMSS, STEM, GAS, and TVL strand names and reuse or
create the corresponding Grade 11 program block. For other unmatched strands,
the import returns HTTP 409 with the `strands`; resubmit with
`new_section_mappings` as a JSON object mapping each strand to a `name` and
`grade_level` (11 or 12). Imports require a supplied initial password for
student accounts.
| GET/POST/PUT/DELETE | `/admin/teachers` | Teacher CRUD |
| GET/POST/PUT/DELETE | `/admin/sections` | Program block CRUD |
| GET/POST/PUT/DELETE | `/admin/subjects` | Subject CRUD |
| GET/POST/PUT/DELETE | `/admin/teaching-assignments` | Class assignment CRUD |
| POST | `/admin/teaching-assignments/bulk` | Bulk create assignments |
| PUT | `/admin/teachers/{teacher}/teaching-assignments` | Sync teacher assignments |
| GET | `/admin/enrollment-options` | Form options for enrollments |
| POST | `/admin/enrollments/bulk` | Bulk enroll students |
| POST | `/admin/enrollments/import` | CSV import enrollments |
| GET | `/admin/students/{student}/enrollments` | List student enrollments |
| POST | `/admin/students/{student}/enrollments` | Add enrollment |
| DELETE | `/admin/students/{student}/enrollments/{enrollment}` | Remove enrollment |
| GET | `/admin/reports/attendance` | Filtered attendance report |
| GET | `/admin/reports/attendance/pdf` | PDF export |
| GET | `/admin/reports/weekly-summary` | Weekly summary data |

## Teacher (`role:teacher`)

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/teacher/dashboard` | Stats + chart |
| GET | `/teacher/profile` | Teacher profile |
| GET | `/teacher/reports/attendance` | Attendance report for the teacher's classes |
| GET | `/teacher/reports/attendance/pdf` | Attendance PDF export |
| GET | `/teacher/reports/notifications` | QR-scan email/SMS history and parent contacts for the teacher's students |
| GET | `/teacher/reports/weekly-summary` | Weekly attendance summary |
| GET | `/teacher/session-options` | Classes for session form |
| GET | `/teacher/sessions` | List sessions |
| POST | `/teacher/sessions` | Create session |
| GET | `/teacher/sessions/{classSession}` | Session detail + roster + QR SVG |
| GET | `/teacher/sessions/{classSession}/qr` | Session QR SVG only |
| POST | `/teacher/sessions/{classSession}/close` | Close session |
| DELETE | `/teacher/sessions/{classSession}` | Delete session |

## Student (`role:student`)

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/student/dashboard` | Personal attendance |
| GET | `/student/profile` | Student profile |
| POST | `/student/profile/photo` | Upload own profile photo as JSON base64 (`photo`, `content_type`; JPG/JPEG or PNG; resized below 350 KB) |
| POST | `/student/scan` | Body: `{ token }` — scan session QR |
| GET | `/student/gate-scans` | Gate IN/OUT scans by date; accepts optional `date=YYYY-MM-DD` |

Profile responses include the saved photo as a data URL, so the browser does
not need a separate `/storage` request. The original image remains on Laravel's
public disk, and its path is saved on the student record so it survives app
restarts.

## Parent (`role:parent`)

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/parent/dashboard` | Children summary + recent attendance |

## Error responses

| Code | When |
|------|------|
| 401 | Missing/invalid token |
| 403 | Wrong role |
| 404 | Resource not found |
| 422 | Validation error or business rule (e.g. invalid QR) |

## Scan endpoint detail

```
POST /api/student/scan
{ "token": "session-qr-uuid" }

Success 200: { "message": "Attendance recorded successfully.", "data": { ... } }
Failure 422: { "message": "Invalid or expired QR code." }
Failure 422: { "message": "You are not enrolled in this class." }
```
