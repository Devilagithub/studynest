# StudyNest Security (Day 7: Testing, Error Handling & Security Hardening)

## What was hardened

- **Password hashing** — passwords are stored only as `password_hash()`
  (bcrypt) values and checked with `password_verify()`. Plain passwords are
  never stored, logged or returned by the API.
- **Session cookie** — `HttpOnly` (JavaScript cannot read it),
  `SameSite=Lax`, `Secure` automatically on HTTPS, session id regenerated
  on login, and protected pages send no-cache headers.
- **Login rate limiting** — 5 failed attempts for the same email + IP
  address lock that pair for 15 minutes (stored in `login_attempts`).
  Wrong email and wrong password return the same generic message.
- **CORS restricted to the own site** — `Access-Control-Allow-Origin` is
  sent only when the request `Origin` exactly matches this site's own
  scheme + host. Foreign origins receive no CORS permission, and
  cross-origin preflight (`OPTIONS`) requests are refused with 403.
- **Security headers** on every page and API response:
  `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: same-origin`,
  `Permissions-Policy: camera=(), microphone=(), geolocation=()`,
  a `Content-Security-Policy` limited to `'self'`, and
  `Strict-Transport-Security` on HTTPS. PHP error display is turned off so
  warnings and stack traces never reach visitors.
- **Validation everywhere input arrives** — registration (name, email
  format/length, password 8-72 characters, duplicate email), login,
  course/lesson fields (length limits, level/status whitelists, price
  0-10000, video URL format/length, lesson order limits), enrolment and
  progress ids, catalogue search/filter/sort/page parameters, and file
  uploads (JPG/PNG/WebP by file contents, 2 MB maximum). Non-text values
  (arrays/objects sent where text is expected) are rejected, not crashed on.
- **Oversized requests rejected** — API request bodies over 64 KB return
  `413 payload_too_large`; individual form values over 10,000 characters
  are rejected.
- **No secrets in the repository** — `.env` and the SQLite database are
  git-ignored and excluded from the submission ZIP. `.env.example`
  contains placeholder values only. Seeded accounts are fictional
  `@studynest.test` demo accounts documented in the README.
- **SQL injection** — all queries use PDO prepared statements; sorting is
  whitelisted; output is escaped with `htmlspecialchars` in views and
  `escapeHtml` in JavaScript.

## One consistent API error shape

Every API error — validation, authentication, permission, not found,
conflict, oversized body, wrong method and unexpected server errors —
returns the same JSON shape with a correct HTTP status code, and never
contains a stack trace, SQL, file paths or other internal details:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Please fix the highlighted fields.",
    "fields": { "price": "Price cannot be negative." }
  }
}
```

`fields` is always present (an empty object when the error is not tied to
specific fields). Status codes: 400 validation/invalid JSON, 401 not
logged in, 403 not allowed, 404 not found, 405 method not allowed,
409 duplicate enrolment, 413 request too large, 500 unexpected error
(generic message only). Success responses keep the `{"data": ...}` shape.

## Frontend error handling

- If courses fail to load, the home page shows a friendly message
  ("Sorry, courses could not be loaded...") with a **Retry** button —
  never a blank screen. An unexpected script error shows a friendly
  message with a **Reload page** option.
- Empty states: "No courses found" (with Reset filters) on the catalogue
  and "No courses yet" (with a Browse courses link) on My Learning.

## Automated tests

Run them with one command (PHP 8.1+ with `pdo_sqlite`, no framework):

```bash
php tests/run.php
```

The suite runs against a **throwaway SQLite database** in the system temp
folder plus a temporary local server, so seeded data is never touched.
It covers: registration validation, duplicate email, password hashing,
login correct/wrong, login rate limiting, instructor creating a course,
student and guest blocked from creating a course, duplicate enrolment
blocked, progress calculation (including 0 lessons = 0%), oversized and
wrong-type input, the consistent error shape with no internal leaks,
invalid JSON, oversized body (413), wrong method (405), security headers,
own-site-only CORS, HttpOnly/SameSite cookie, catalogue query validation,
empty enrolment list, and the frontend retry/empty states.

**Test results: 21 tests, 21 passed, 0 failed.**
