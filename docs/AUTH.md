# StudyNest authentication (Day 2)

Registration, login/logout, protected pages and role-based access, built on
the Day 1 `users` table (name, unique email, password hash, role).

## Test accounts (fictional, seeded)

Run `php database/migrate.php --fresh --seed`, then log in with any of these.
All seeded accounts share the demo password `password123`:

| Role       | Email                          | Sees after login        |
|------------|--------------------------------|-------------------------|
| Student    | ali.hassan@studynest.test      | Dashboard, My Learning  |
| Instructor | ayesha.rahman@studynest.test   | Dashboard, My Courses   |
| Admin      | admin@studynest.test           | Dashboard, Admin        |

All names and emails are fictional (`.test` domain). Change or remove these
accounts before any real deployment.

## How it works

- **Registration** (`/register/`): server-side validation - name required,
  valid email format, password at least 8 characters (max 72, because bcrypt
  ignores bytes after 72), and a clear error if the email is already
  registered. Errors appear inline under each labelled field. New accounts
  are always created with the `student` role; the role is never taken from
  form input, so nobody can register themselves as instructor or admin.
- **Passwords** are stored only as bcrypt hashes via
  `password_hash(..., PASSWORD_DEFAULT)` and checked with `password_verify`.
  Plain-text passwords are never stored or logged.
- **Login** (`/login/`): wrong email and wrong password both return the same
  generic message, "Invalid email or password.", so the form does not reveal
  which emails are registered. Both password fields have a Show/Hide toggle.
- **Sessions**: PHP sessions with an HttpOnly, SameSite=Lax cookie
  (`Secure` is added automatically on HTTPS). The session id is regenerated
  on login and registration to prevent session fixation. Only the user id is
  stored in the session; name and role are read fresh from the database on
  every request, so role changes apply immediately. The session survives
  page refreshes until logout.
- **Logout** (POST `/logout.php`): clears the session data, expires the
  cookie and destroys the session. Protected pages send
  `Cache-Control: no-store` headers, so after logout the browser Back button
  cannot show protected content from cache - it redirects to the login page.
- **Protected pages**: `/dashboard/` redirects logged-out visitors to
  `/login/`. Role pages check the role on the server for every request:
  `/my-courses/` is instructor-only, `/my-learning/` is student-only and
  `/admin/` is admin-only. A student opening `/my-courses/` or `/admin/` by
  direct URL gets a 403 "Access denied" page; hiding the nav link is only a
  convenience, not the protection. The header shows the logged-in user's
  name and role on every page.

## Brute-force protection and its limits

Failed logins are counted in the `login_attempts` table, keyed by
**email + IP address**. After 5 failed attempts that pair is locked for
15 minutes; during the lock even the correct password is refused with a
clear "Too many failed login attempts. Please try again in X minutes."
message. A successful login clears the counter.

Known limits of this design:

- Keying by email + IP means an attacker who rotates IP addresses can keep
  guessing, and many users behind one shared IP (office/school NAT) share a
  counter for the same email. Keying by email alone would instead let anyone
  lock a victim out of their own account from anywhere.
- There is no CAPTCHA, no progressive delay, and no alerting; a distributed
  credential-stuffing attack is slowed, not stopped.
- Lockout state lives in the same SQLite database, which suits this
  single-server project; a multi-server deployment would need shared storage
  (for example Redis) for counters and sessions.

## Next security improvement

Add CSRF tokens to every form (register, login, logout): generate a random
token per session, embed it as a hidden field, and verify it on each POST.
SameSite=Lax already blocks most cross-site POST cookies, but explicit
tokens are the standard, defence-in-depth fix and are the first thing I
would add next.
