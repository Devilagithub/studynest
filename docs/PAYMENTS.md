# Payments & Email Notifications (Day 8, Sandbox Only)

StudyNest has a realistic checkout flow for paid courses and transactional
emails, built the safe way: **mock checkout + local mail logger**. There is
no payment-provider account, no real payment, no real card detail, and no
spending anywhere in this project.

## What was used (and why)

- **Mock checkout** (the brief's allowed fallback when there is no sandbox
  account): a clearly-labelled sandbox page at `/checkout/?order_id=...`.
  It has **no card form at all** — nothing to type, nothing stored. With a
  real provider in test mode (for example Stripe test mode) the student
  would pay on the provider's own hosted page with the test card
  `4242 4242 4242 4242`; here the student simply clicks
  **Simulate successful payment** or **Simulate failed payment**.
- **Local mail logger**: welcome and enrolment-confirmation emails are
  rendered in full and appended to `storage/mail.log`. No real email is
  sent, and only fictional/test addresses are used (seeded accounts end in
  `@studynest.test`).

## Order flow

1. Clicking **Enrol now** on a **paid** course first creates an `orders`
   row — student, course, amount (snapshot of the course price), currency
   `USD`, status `pending`, provider `mock` — before any payment step.
   Double-clicking Enrol reuses the same pending order.
2. **Free courses skip checkout** and enrol immediately, as before.
   The enrolment API refuses paid courses with `402 payment_required`, so
   checkout cannot be bypassed.
3. On the checkout page the student simulates success or failure.
   The browser only picks the outcome: the server-side
   `MockPaymentGateway` then produces a **signed confirmation event**
   (HMAC-SHA256 over order id, status, amount, currency, provider
   reference), and `CheckoutService` verifies the signature plus the
   amount/currency against the stored order before changing anything.
   Success is never trusted from a URL or form field alone.
4. **Success**: the order becomes `paid` (with `provider_ref` and
   `paid_at`) and the enrolment is created **exactly once** in the same
   transaction. Refreshing, double-clicking, or replaying the webhook
   cannot create a duplicate enrolment or a duplicate email — the order
   status guard, `UNIQUE(student_id, course_id)` on enrolments, and the
   unique `provider_ref` all enforce this.
5. **Failure**: the order becomes `failed`, nobody is enrolled, the
   student sees a clear message and a **Retry payment** button. Retry
   creates a fresh order; the failed attempt stays in the history.
   **Cancel** leaves the order `pending`, resumable from My Orders.
6. **My Orders** (`/my-orders/`): order history with course, amount,
   status badge, and date. Students see their own orders, instructors see
   orders for their own courses, admins see all — enforced on the server
   (`OrderRepository::forUser()`). The checkout page itself only opens
   for the student who owns the order (403 otherwise).

### Webhook

`POST /api/payment-webhook.php` accepts the signed provider event
(`order_id`, `status`, `amount`, `currency`, `provider_ref`,
`signature`) — the server-to-server confirmation a real provider would
send. A bad signature is rejected with `400 invalid_signature`; a
replayed event for a paid order returns `already_paid` and changes
nothing.

## Emails

Two transactional emails, both rendered to `storage/mail.log`
(`MAIL_LOG_PATH` to change it):

- **Welcome** — sent once on registration.
  Subject: `Welcome to StudyNest`
- **Enrolment confirmation** — sent once when an enrolment is first
  created (free enrolment, or paid checkout success).
  Subject: `Enrolment confirmed: <course title>`

Each email has a clear subject, greets the student by name, names the
course (confirmation), and links back to the dashboard
(`APP_URL/dashboard/`) and the course page.

To see them: register a new account and enrol in a course, then open
`storage/mail.log` — both emails are there in full, headers included.

## Configuration

Placeholders live in `.env.example`; set real values only in your own
environment, never in the repo:

| Variable | Purpose |
|---|---|
| `PAYMENT_PROVIDER` | `mock` (the only provider implemented) |
| `PAYMENT_PROVIDER_SECRET` | Signs/verifies mock provider events (webhook secret equivalent) |
| `MAIL_DRIVER` | `log` (render to file, send nothing) |
| `MAIL_LOG_PATH` | Where rendered emails are appended |
| `MAIL_FROM` | From address shown in rendered emails |
| `APP_URL` | Base URL used for links inside emails |

The app runs with zero setup: every variable has a safe sandbox default.

## Try the full matrix

Seeded student: `ali.hassan@studynest.test` / `password123`
(fictional). After `php database/migrate.php --seed` and
`php -S localhost:8000 -t public`:

1. **Free enrolment** — open *Responsive Web Design* (free), Enrol now:
   enrolled immediately, confirmation email in `storage/mail.log`.
2. **Paid success** — open a paid course you are not enrolled in, Enrol
   now: a pending order is created and the sandbox checkout opens.
   Click **Simulate successful payment**: order paid, enrolled, email
   logged. Refresh the checkout page: still one enrolment, one email.
3. **Paid failure + retry** — another paid course, Enrol now, click
   **Simulate failed payment**: order failed, not enrolled. Click
   **Retry payment**, then **Simulate successful payment**: new order
   paid, enrolled; both attempts show in **My Orders**.
4. **Welcome email** — log out, register a new fictional account, then
   check `storage/mail.log` for the welcome email.
5. **Order history roles** — log in as the instructor
   (`ayesha.rahman@studynest.test`) and the admin
   (`admin@studynest.test`): My Orders shows their courses' orders / all
   orders. A student never sees another student's orders.

Automated coverage of this matrix is in `php tests/run.php`
(free enrolment, paid success/failure/retry, duplicate-submit protection,
webhook signature, both emails, role-protected order history).

## What would change for production (not done here)

- Replace `MockPaymentGateway` with a real provider (e.g. Stripe
  Checkout in live mode): create the checkout session server-side, let
  the provider host the card form (card data never touches this app),
  and fulfil the enrolment **only** from the verified webhook
  (`checkout.session.completed`), exactly like
  `/api/payment-webhook.php` already verifies its signed event.
- Live provider keys and the webhook signing secret go in server
  environment variables only; test keys for staging, live keys for
  production, never committed.
- Send email through a real provider (SMTP/API) instead of the log file,
  with a verified sending domain (SPF/DKIM) and real recipient addresses.
- Add refunds, receipts/invoices, and reconciliation against provider
  reports; keep the idempotency guards (unique provider reference,
  one enrolment per student+course) as they are.
