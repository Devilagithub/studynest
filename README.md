# StudyNest

A small online learning platform: instructors publish courses made of ordered
lessons, students enrol and track their progress. LogicFast Full Stack Development Internship project. Day 1: setup,
architecture, database schema, seed data, and a home page reading live course
data. Day 2: registration, login/logout, protected dashboard, and
role-based pages (student / instructor / admin). Day 3: Course Management
API with ownership rules, lesson management, instructor UI, and a public
course detail page. Day 4: enrolment, student dashboard (My Learning) and lesson progress
tracking. Day 5: catalogue search, filters, sorting and pagination. Day 6: course
cover-image uploads and the admin panel. Day 7: automated tests, consistent
error handling and security hardening (see [SECURITY.md](SECURITY.md)).
Day 8: simulated checkout for paid courses (mock sandbox, orders,
My Orders) and email notifications logged locally (see
[docs/PAYMENTS.md](docs/PAYMENTS.md)).

![StudyNest home page](docs/homepage.png)

## Tech stack

- PHP 8.3 (backend + JSON API)
- PDO with prepared statements
- SQLite database (zero setup, one file)
- HTML, CSS, vanilla JavaScript (no build step)

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the architecture and
schema design, [docs/AUTH.md](docs/AUTH.md) for authentication,
sessions, role checks, and brute-force lockout, and
[docs/API.md](docs/API.md) for every course/lesson endpoint, its role,
fields, and example request/response.

## Setup (2 commands)

Requires PHP 8.1+ with the `pdo_sqlite` extension.

```bash
# 1. Create the database tables and seed sample data
php database/migrate.php --seed

# 2. Start the local server
php -S localhost:8000 -t public
```

Then open http://localhost:8000 - the home page loads courses from
`GET /api/courses.php`, which reads them from the database. There are no
hard-coded course arrays in the frontend.

## Authentication (Day 2)

Register at `/register/` (new accounts are students), log in at `/login/`,
and land on the protected `/dashboard/`. Instructors get **My Courses**,
students get **My Learning**, admins get **Admin**; role pages are checked
on the server, so direct URLs do not bypass them. Five failed logins lock
that email + IP address for 15 minutes.

Seeded test accounts (fictional, demo password `password123` for all):
`ali.hassan@studynest.test` (student), `ayesha.rahman@studynest.test`
(instructor), `admin@studynest.test` (admin). Full details and limits in
[docs/AUTH.md](docs/AUTH.md).

![StudyNest login page](docs/login.png)

## Course Management API (Day 3)

Instructors manage their own courses and lessons; admins manage all;
students can only read published material. Ownership is enforced on the
server for every write (another instructor's course id returns 403),
all input is validated on the server (title 5-100 characters, price
never negative, level/status from fixed lists), and every endpoint
returns the same shapes: `{"data": ...}` on success and
`{"error": {"code", "message", "fields"}}` on failure, with status
codes 200/201/400/401/403/404. Draft courses and their lessons are
invisible to guests and students (404), and non-enrolled viewers see
lesson titles only. Full reference: [docs/API.md](docs/API.md).

Instructor UI: **My Courses** (`/my-courses/`) lists your courses with
Draft/Published badges, publish/unpublish and delete (with
confirmation); the create/edit form shows inline server errors; the
lesson manager adds, edits, reorders (move up/down) and deletes
lessons. Public course pages live at `/course/?slug=...` with a proper
404 page for unknown slugs.

![StudyNest My Courses](docs/my-courses.png)

![StudyNest course detail page](docs/course-detail.png)

Two instructor test accounts for the ownership rules (demo password
`password123`): `ayesha.rahman@studynest.test` and
`daniel.carter@studynest.test`. Log in as Daniel and try to edit
Ayesha's course (id 1) - the API and the UI both refuse with 403.

## Search, Filters, Sorting & Pagination (Day 5)

The home page is a course catalogue backed by **20 seeded published
courses** across 5 categories, all three levels, varied prices including
free courses. Everything runs on the server (`GET /api/courses.php`):

- **Search** matches title and description, case-insensitively, with a
  Clear button and 300 ms debounce while typing (loading state shown).
- **Filters** for category (loaded from the database) and level combine
  with search; active filters and the result count are always shown.
- **Sorting**: newest first, price low→high, price high→low, title A→Z.
- **Pagination**: 9 courses per page with Previous/Next and page numbers.
  Changing any search/filter/sort resets to page 1.
- **URL sync**: `?q=&category=&level=&sort=&page=` — refresh and
  Back/Forward restore the same view. No matches shows an empty state
  with a Reset filters button. Filters stack cleanly on mobile.

Full parameter reference: [docs/API.md](docs/API.md).

## Enrolment & Progress (Day 4)

Rules, all checked on the server:

- A student can enrol only in a **published** course. Draft courses are
  invisible to students/guests, so enrolment in a draft is rejected (404).
- **Duplicate enrolment is blocked** twice: the API answers 409
  `already_enrolled`, and the database has `UNIQUE(student_id, course_id)`
  on `enrollments`, so a duplicate row is impossible even under race.
- An **instructor cannot enrol in their own course** (403); only students
  enrol at all. Guests get 401.
- **My Learning** (`/my-learning/`, the student dashboard) lists every
  enrolled course with title, instructor, progress % and a **Continue**
  button; with no enrolments it shows an empty state with a browse link.
- An enrolled student can **mark a lesson complete and unmark it** on the
  course page. Progress = completed lessons / total lessons, rounded;
  a course with **0 lessons is 0%** (never a divide-by-zero). Only an
  enrolled student may change progress (403 otherwise, 401 for guests).
- The course page shows the right state for each viewer: guest
  (log in to enrol), student not enrolled (Enrol now), enrolled
  (progress bar, lesson toggles, unenrol), and the owner (enrolled
  student count + manage links). **My Courses** also shows the enrolled
  count per course for the instructor.
- **Unenrol** deletes the enrolment **and** that student's lesson
  completions for the course, so re-enrolling starts again from 0%.
- Seed data includes student enrolments with matching completed lessons,
  so progress percentages are real completed/total values (for example
  Ali Hassan: HTML & CSS Foundations 5/5 = 100%, JavaScript 2/4 = 50%).

Endpoints: `GET/POST/DELETE /api/enrollments.php` and
`POST /api/lesson-progress.php` (same `{"data": ...}` / `{"error": ...}`
shapes as Day 3). Test accounts (demo password `password123`):
`ali.hassan@studynest.test` (student, enrolled with progress),
`ayesha.rahman@studynest.test` (instructor; enrolment in her own
course is refused), `daniel.carter@studynest.test` (instructor).

![StudyNest My Learning](docs/my-learning.png)

![StudyNest enrolled course page](docs/course-enrolled.png)

## Cover Image Uploads & Admin Panel (Day 6)

**Cover image upload** on the course create/edit form (`/my-courses/edit.php`):

- Accepted types: **JPG, PNG and WebP only** — checked from the file
  contents (MIME type), so a renamed `.txt`/`.exe` is rejected with a
  clear error under the field.
- **Maximum size 2 MB** — larger files are rejected with a message.
- Stored in `public/uploads/covers/` with a random file name; the path
  (`/uploads/covers/...`) is saved in `courses.cover_image`.
- The form shows a **live preview** when you select or replace an image,
  and replacing a cover deletes the old file.
- The cover shows on **course cards** (home catalogue) and on the
  **course detail page**. Courses without a cover show a clean
  placeholder (`public/assets/img/course-placeholder.svg`), never a
  broken-image icon.

**Admin panel** at `/admin/` (Admin link in the navbar, visible to admins only):

- Overview stats: total users, total courses, total enrolments.
- Users list: name, email, role, joined date.
- Courses list: title, instructor, status, enrolment count, and a
  **Delete** action with a confirmation prompt. Deleting a course also
  removes its enrolments, lesson progress, lessons and cover file —
  no orphan rows.
- Every admin route is protected on the server: students and
  instructors get **403**, guests are sent to login, and no admin data
  is shown to non-admins.

Seeded admin account: `admin@studynest.test` / `password123`
(fictional demo account, same password as the other seeded accounts).

Admin routes: `GET /admin/` (panel), `POST /admin/` with
`action=delete_course&course_id=...` (delete, admin only).


Useful variations:

```bash
php database/migrate.php            # migrations only, no seed
php database/migrate.php --fresh --seed   # rebuild the database from scratch
php tools/lint.php                  # syntax-check every PHP file
php tests/run.php                   # run the 30 automated tests (throwaway DB)
```

Copy `.env.example` to `.env` if you want to change `DATABASE_PATH`,
`AUTH_SECRET`, or `APP_URL`. The example file contains placeholders only;
never commit real secrets. The generated database
(`storage/studynest.sqlite`) is git-ignored and recreated by the seed command,
so it is not included in the submission ZIP.

## Testing, Error Handling & Security (Day 7)

- **Automated tests, all passing** (21 on Day 7, now 30 with Day 8) (`php tests/run.php`, throwaway test
  database, seeded data untouched): registration validation, login
  correct/wrong, instructor creating a course, student blocked from
  creating a course, duplicate enrolment blocked, progress calculation,
  plus error-shape, header, CORS, cookie and oversized-input checks.
- **One error shape** for every API error
  (`{"error": {"code", "message", "fields"}}`) with correct status codes
  (400/401/403/404/405/409/413/500) and no stack traces, SQL or file
  paths leaked. Validation runs everywhere input arrives; oversized
  bodies are rejected with 413.
- **Security**: bcrypt password hashing, HttpOnly SameSite session
  cookie, CORS restricted to the own site only, security headers
  (CSP, nosniff, frame options, referrer/permissions policy, HSTS on
  HTTPS), login rate limiting (5 failures = 15 minute lock), and no
  secrets in the repo (`.env`/database git-ignored, placeholders only in
  `.env.example`).
- **Frontend**: friendly error message with a Retry button when courses
  fail to load, empty states for no courses / no enrolments, and a
  reload fallback instead of a blank screen on script errors.
- Full details: [SECURITY.md](SECURITY.md).

## Simulated Checkout & Email Notifications (Day 8, Sandbox Only)

**Mock checkout** (no provider account, no real payment, no card form):
enrolling in a **paid** course creates a pending `orders` row first
(student, course, amount snapshot, currency, status
pending/paid/failed), then opens the clearly-labelled sandbox checkout
at `/checkout/?order_id=...` with **Simulate successful payment** /
**Simulate failed payment** buttons. (With a real provider test mode,
e.g. Stripe, the test card would be `4242 4242 4242 4242` on the
provider's own page.) **Free courses skip checkout** and enrol
immediately; the enrolment API returns `402 payment_required` for paid
courses so checkout cannot be bypassed.

Success is verified on the server from a **signed mock-provider
confirmation** (also accepted at `POST /api/payment-webhook.php`,
signature-checked, replay-safe) — never from the URL alone. The order
is marked paid and the enrolment created **exactly once** (refresh /
double-click safe). Failure marks the order failed, enrols nobody, and
offers **Retry payment** (a fresh order; the failed attempt stays in
history). Cancel leaves the order pending, resumable from **My Orders**
(`/my-orders/` — students see their own orders, instructors orders for
their courses, admins all; enforced on the server).

**Emails** are rendered to a local log (`storage/mail.log`, no real
sending, fictional addresses only): a **welcome email** on registration
and an **enrolment confirmation** when an enrolment is first created,
each with a clear subject, the student's name, the course title
(confirmation), and a dashboard link. Provider/mail settings are
environment variables with placeholders in `.env.example`. Full flow,
test matrix and production notes: [docs/PAYMENTS.md](docs/PAYMENTS.md).

## Seed data

All names and content are fictional:

- 1 admin, 2 instructors, 6 students
- 6 courses across 4 categories (Web Development, Data Science, Design, Marketing)
- 25 lessons (3-5 per course, ordered)
- 12 enrolments with completed lessons matching their progress

Every seeded account uses the demo password `password123` (stored only as a
`password_hash` value). Example: `ayesha.rahman@studynest.test` (instructor),
`ali.hassan@studynest.test` (student).

## Database schema

- `users` - name, unique email, password hash, role (student/instructor/admin)
- `courses` - title, unique slug, description, category, level, price, instructor,
  status (draft/published), cover image path (nullable)
- `lessons` - course, title, content, video URL placeholder, order
  (unique per course)
- `enrollments` - student, course, enrolled date, progress 0-100
  (unique per student + course, so duplicate enrolments are impossible)
- `orders` - student, course, amount, currency, status
  (pending/paid/failed), mock provider reference (unique; no card data)
- `lesson_completions` - student, lesson, completed date
  (unique per student + lesson; progress is computed from these rows)

Foreign keys are enforced (`PRAGMA foreign_keys = ON`): deleting a course
cascades to its lessons and enrolments; an instructor with courses cannot be
deleted. Indexes cover email and slug lookups, category filtering,
instructor/course joins, and ordered lesson fetching - details in
[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Project structure

```
public/     Web root: home, login/, register/, dashboard/, role pages, api/
src/        Database, repositories, Auth and View (all SQL lives here)
database/   schema.sql migrations, seed.php, migrate.php runner
docs/       ARCHITECTURE.md, AUTH.md, API.md, PAYMENTS.md and screenshots
tools/      lint.php quality check (PHP equivalent of a linter run)
tests/      run.php automated test suite (Day 7 + Day 8)
SECURITY.md Day 7 hardening, error shape and test results
storage/    Generated SQLite database (git-ignored)
```

## Code quality

`php tools/lint.php` runs `php -l` on every PHP file in the project (the
lint step for this stack), and `.editorconfig` keeps indentation and line
endings consistent across editors, the way Prettier would for JavaScript.
