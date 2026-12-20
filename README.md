# StudyNest

A small online learning platform: instructors publish courses made of ordered
lessons, students enrol and track their progress. LogicFast Full Stack Development Internship project. Day 1: setup,
architecture, database schema, seed data, and a home page reading live course
data. Day 2: registration, login/logout, protected dashboard, and
role-based pages (student / instructor / admin).

![StudyNest home page](docs/homepage.png)

## Tech stack

- PHP 8.3 (backend + JSON API)
- PDO with prepared statements
- SQLite database (zero setup, one file)
- HTML, CSS, vanilla JavaScript (no build step)

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the architecture and
schema design, and [docs/AUTH.md](docs/AUTH.md) for authentication,
sessions, role checks, and brute-force lockout.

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

Useful variations:

```bash
php database/migrate.php            # migrations only, no seed
php database/migrate.php --fresh --seed   # rebuild the database from scratch
php tools/lint.php                  # syntax-check every PHP file
```

Copy `.env.example` to `.env` if you want to change `DATABASE_PATH`,
`AUTH_SECRET`, or `APP_URL`. The example file contains placeholders only;
never commit real secrets. The generated database
(`storage/studynest.sqlite`) is git-ignored and recreated by the seed command,
so it is not included in the submission ZIP.

## Seed data

All names and content are fictional:

- 1 admin, 2 instructors, 6 students
- 6 courses across 4 categories (Web Development, Data Science, Design, Marketing)
- 25 lessons (3-5 per course, ordered)
- 12 enrolments with varied progress percentages

Every seeded account uses the demo password `password123` (stored only as a
`password_hash` value). Example: `ayesha.rahman@studynest.test` (instructor),
`ali.hassan@studynest.test` (student).

## Database schema

- `users` - name, unique email, password hash, role (student/instructor/admin)
- `courses` - title, unique slug, description, category, level, price, instructor
- `lessons` - course, title, content, video URL placeholder, order
  (unique per course)
- `enrollments` - student, course, enrolled date, progress 0-100
  (unique per student + course, so duplicate enrolments are impossible)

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
docs/       ARCHITECTURE.md, AUTH.md and homepage.png screenshot
tools/      lint.php quality check (PHP equivalent of a linter run)
storage/    Generated SQLite database (git-ignored)
```

## Code quality

`php tools/lint.php` runs `php -l` on every PHP file in the project (the
lint step for this stack), and `.editorconfig` keeps indentation and line
endings consistent across editors, the way Prettier would for JavaScript.
