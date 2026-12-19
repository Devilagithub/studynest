# StudyNest - Architecture

## Product

StudyNest is a small online learning platform where instructors publish courses
made of ordered lessons, and students enrol in courses and track their progress.
Each course belongs to one instructor and one category, has a level and a price,
and contains lessons a student works through in order. An enrolment connects one
student to one course and stores when they joined and how far they have got.
Day 1 delivers the project foundation: repository structure, this architecture,
the database schema with seed data, and a home page that reads real courses
from the database. Accounts, enrolment actions, and lesson playback build on
this foundation in later days without redesigning the schema.

## Tech stack and why

| Piece | Choice | Why |
| --- | --- | --- |
| Language / backend | PHP 8.3 | A language I already know well, so the design stays clear instead of fighting a new framework on Day 1. |
| Database access | PDO with prepared statements | Safe parameterised queries, and the same code can move from SQLite to MySQL/PostgreSQL later by changing the connection string. |
| Database | SQLite | Zero setup: one file, no server to install, perfect for a seeded demo a reviewer can run in two commands. Foreign keys, unique constraints, and indexes are all enforced by the database itself. |
| Frontend | HTML, CSS, vanilla JavaScript | No build step and no `node_modules`; the page fetches JSON from the API and renders cards, which keeps the frontend/backend boundary honest. |
| Tooling | `tools/lint.php` + `.editorconfig` | The PHP equivalent of ESLint + Prettier for this stack: `php tools/lint.php` syntax-checks every PHP file, and `.editorconfig` keeps formatting consistent across editors. |

## How the pieces communicate

```
Browser (public/index.php + assets/js/app.js)
        |
        |  fetch() GET /api/courses.php
        v
API layer (public/api/courses.php)  -- returns JSON
        |
        |  calls CourseRepository
        v
Repository layer (src/CourseRepository.php)
        |
        |  PDO prepared statements
        v
Database (src/Database.php -> storage/studynest.sqlite)
        ^
        |  created + seeded by
database/migrate.php  (runs database/schema.sql, then database/seed.php)
```

The browser never talks to the database directly and never contains course
data. The API layer only handles HTTP and JSON; all SQL lives in repositories
under `src/`; `src/Database.php` is the single place that opens the PDO
connection (and switches `PRAGMA foreign_keys = ON`, which SQLite needs per
connection).

## Folder organisation

```
studynest/
  public/            Web root - the only folder exposed by the server
    index.php        Home page shell (no course data hard-coded)
    api/             JSON endpoints, one file per resource
    assets/css|js/   Styles and browser JavaScript
  src/               Backend code: Database connection, repositories
  database/          schema.sql (migrations), seed.php, migrate.php runner
  docs/              ARCHITECTURE.md and the home page screenshot
  tools/             lint.php quality check
  storage/           Generated SQLite database (git-ignored, recreated by seed)
```

As the app grows, new resources follow the same pattern: a table in
`database/schema.sql`, a repository in `src/` (for example
`EnrollmentRepository.php`), a JSON endpoint in `public/api/`, and a page or
component in `public/` that consumes it. Auth (Day 2) will add a session layer
in `src/` and protected endpoints without changing the existing tables,
because `User` already carries `password_hash` and `role`.

## Database schema design

- **users** - `id`, `name`, `email` (UNIQUE), `password_hash`, `role`
  (`student` / `instructor` / `admin`, enforced by a CHECK constraint),
  `created_at`. One table for every account type keeps login simple; the role
  decides what the account may do.
- **courses** - `id`, `title`, `slug` (UNIQUE, URL-friendly identifier),
  `description`, `category`, `level` (Beginner/Intermediate/Advanced CHECK),
  `price` (CHECK >= 0), `instructor_id` -> `users.id`, `created_at`.
- **lessons** - `id`, `course_id` -> `courses.id`, `title`, `content`,
  `video_url` (placeholder for now), `sort_order`, with
  UNIQUE(`course_id`, `sort_order`) so a course can never have two lessons in
  the same position.
- **enrollments** - `id`, `student_id` -> `users.id`, `course_id` ->
  `courses.id`, `enrolled_at`, `progress_percentage` (CHECK 0-100), with
  UNIQUE(`student_id`, `course_id`) so a student can enrol in a course only
  once - the database rejects duplicates even if the UI has a bug.

Relationships: one instructor has many courses; one course has many lessons;
students and courses are many-to-many through `enrollments`, which also carries
the progress data, so progress never needs a separate table later.

Delete rules: deleting a course cascades to its lessons and enrolments (they
mean nothing without the course). Deleting a user who teaches courses is
restricted (`ON DELETE RESTRICT` on `courses.instructor_id`) so courses are
never silently orphaned; deleting a student cascades their enrolments.

### Indexes and why

| Index | Reason |
| --- | --- |
| UNIQUE `users.email` | Login lookup by email, and prevents duplicate accounts. |
| UNIQUE `courses.slug` | Course pages are opened by slug; lookup must be fast and unique. |
| `courses.category` | Home page filtering/grouping by category. |
| `courses.instructor_id` | "Courses by this instructor" and the home page join. |
| UNIQUE `lessons(course_id, sort_order)` | Fetch a course's lessons already in order; also enforces position uniqueness. |
| UNIQUE `enrollments(student_id, course_id)` | One enrolment per student per course; also serves "my courses" lookups. |
| `enrollments.course_id` | "Students in this course" counts and rosters. |
