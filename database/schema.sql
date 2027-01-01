-- StudyNest schema (migration v1)
-- SQLite dialect; standard SQL so it ports to MySQL/PostgreSQL with small changes.

CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    name          TEXT NOT NULL,
    email         TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role          TEXT NOT NULL CHECK (role IN ('student', 'instructor', 'admin')),
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS courses (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    title         TEXT NOT NULL,
    slug          TEXT NOT NULL UNIQUE,
    description   TEXT NOT NULL,
    category      TEXT NOT NULL,
    level         TEXT NOT NULL CHECK (level IN ('Beginner', 'Intermediate', 'Advanced')),
    price         REAL NOT NULL DEFAULT 0 CHECK (price >= 0),
    cover_image   TEXT,
    instructor_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    status        TEXT NOT NULL DEFAULT 'draft'
                  CHECK (status IN ('draft', 'published')),
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS lessons (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    course_id  INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
    title      TEXT NOT NULL,
    content    TEXT NOT NULL DEFAULT '',
    video_url  TEXT,
    sort_order INTEGER NOT NULL CHECK (sort_order > 0),
    UNIQUE (course_id, sort_order)
);

CREATE TABLE IF NOT EXISTS enrollments (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id          INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    course_id           INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
    enrolled_at         TEXT NOT NULL DEFAULT (datetime('now')),
    progress_percentage INTEGER NOT NULL DEFAULT 0
                        CHECK (progress_percentage BETWEEN 0 AND 100),
    UNIQUE (student_id, course_id)
);

CREATE TABLE IF NOT EXISTS lesson_completions (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id   INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    lesson_id    INTEGER NOT NULL REFERENCES lessons(id) ON DELETE CASCADE,
    completed_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (student_id, lesson_id)
);

-- Orders (Day 8): one row per checkout attempt, created before payment.
-- No card data is ever stored - only the mock provider reference.
CREATE TABLE IF NOT EXISTS orders (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id   INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    course_id    INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
    amount       REAL NOT NULL CHECK (amount >= 0),
    currency     TEXT NOT NULL DEFAULT 'USD',
    status       TEXT NOT NULL DEFAULT 'pending'
                 CHECK (status IN ('pending', 'paid', 'failed')),
    provider     TEXT NOT NULL DEFAULT 'mock',
    provider_ref TEXT UNIQUE,
    created_at   TEXT NOT NULL DEFAULT (datetime('now')),
    paid_at      TEXT
);

-- Brute-force protection: failed logins per email + IP address.
-- 5 failures lock that pair for 15 minutes (see docs/AUTH.md).
CREATE TABLE IF NOT EXISTS login_attempts (
    email          TEXT NOT NULL,
    ip_address     TEXT NOT NULL,
    failed_count   INTEGER NOT NULL DEFAULT 0,
    locked_until   TEXT,
    last_failed_at TEXT,
    PRIMARY KEY (email, ip_address)
);

-- Indexes (unique constraints above already create their own indexes).
CREATE INDEX IF NOT EXISTS idx_courses_category      ON courses(category);
CREATE INDEX IF NOT EXISTS idx_courses_instructor_id ON courses(instructor_id);
CREATE INDEX IF NOT EXISTS idx_courses_status        ON courses(status);
CREATE INDEX IF NOT EXISTS idx_enrollments_course_id ON enrollments(course_id);
CREATE INDEX IF NOT EXISTS idx_completions_student ON lesson_completions(student_id);
CREATE INDEX IF NOT EXISTS idx_completions_lesson ON lesson_completions(lesson_id);
CREATE INDEX IF NOT EXISTS idx_orders_student_id  ON orders(student_id);
CREATE INDEX IF NOT EXISTS idx_orders_course_id   ON orders(course_id);
