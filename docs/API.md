# StudyNest API (Day 3 ownership rules, Day 4 enrolment, Day 5 search/filters/sorting/pagination)

Base URL (local): `http://localhost:8000`
Authentication: the same HttpOnly session cookie as the website
(see [AUTH.md](AUTH.md)). Log in at `/login/` first; the API reads the
session from the cookie. There is no separate API token.

## Response shapes (every endpoint)

Success:

```json
{ "data": { } }
```

Error (never a stack trace or raw database message):

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Please fix the highlighted fields.",
    "fields": { "price": "Price cannot be negative." }
  }
}
```

`fields` is always present (empty object `{}` when not field-specific),
one message per field for validation errors. This shape is used for every
API error; internal details (stack traces, SQL, file paths) are never sent.

## Status codes

| Code | Meaning |
|------|---------|
| 200 | OK (read, update, publish/unpublish, delete, reorder) |
| 201 | Created (new course or lesson) |
| 400 | Validation failed, invalid JSON, or invalid action |
| 405 | Method not allowed on this endpoint |
| 409 | Duplicate enrolment (`already_enrolled`) |
| 413 | Request body too large (`payload_too_large`, over 64 KB) |
| 401 | Not logged in (`unauthenticated`) |
| 403 | Logged in but not allowed (`forbidden`) |
| 404 | Course/lesson not found, or a draft the viewer may not see |
| 500 | Unexpected server error (generic message only) |

## Ownership and visibility rules

- **Instructor**: can create courses; can edit, delete, publish/unpublish
  and manage lessons of **only their own** courses. Changing an ID in the
  URL to another instructor's course returns **403** — this is checked on
  the server for every write, hiding buttons is not the protection.
- **Admin**: can manage **all** courses and lessons.
- **Student**: any write attempt returns **403**. Students and guests only
  ever see **published** courses. A draft course (or its lessons) returns
  **404** to them, so its existence is not revealed.
- **Lesson content**: non-enrolled viewers see lesson **titles only**.
  Enrolled students, the course owner and admins see full content.

## Course fields and validation (server-side)

| Field | Rules |
|-------|-------|
| `title` | required, 5–100 characters |
| `description` | required, 10–2000 characters |
| `category` | required, 2–60 characters |
| `level` | required, one of `Beginner`, `Intermediate`, `Advanced` |
| `price` | required number, 0–10000 (never negative) |
| `status` | optional, `draft` (default) or `published` |

The `slug` is generated from the title on create (unique, e.g.
`react-basics-course`) and stays stable when the title later changes.

## Endpoints

### GET /api/courses.php — search published courses (Day 5)

Role: anyone (guest, student, instructor, admin). Published courses only;
search, filters, sorting and pagination all run **on the server**.

| Parameter | Values | Default | Meaning |
|-----------|--------|---------|---------|
| `q` | any text | empty | Case-insensitive search in **title and description** (`%`/`_` are literal, not wildcards) |
| `category` | e.g. `Design` | empty (all) | Exact category, case-insensitive; combine with `q`/`level` |
| `level` | `Beginner`, `Intermediate`, `Advanced` | empty (all) | Exact level; unknown values match nothing |
| `sort` | `newest`, `price_asc`, `price_desc`, `title_asc` | `newest` | Whitelisted; anything else falls back to `newest` |
| `page` | whole number | `1` | 9 courses per page; out-of-range pages clamp to the first/last page |

```http
GET /api/courses.php?q=javascript&category=Web%20Development&level=Beginner&sort=price_asc&page=1
```

```json
{
  "data": [
    {
      "id": 2,
      "title": "JavaScript for Beginners",
      "slug": "javascript-for-beginners",
      "description": "Learn variables, functions, arrays...",
      "category": "Web Development",
      "level": "Beginner",
      "price": 39.99,
      "status": "published",
      "instructor_id": 1,
      "instructor_name": "Ayesha Rahman",
      "lesson_count": 4,
      "enrolled_count": 2,
      "created_at": "2026-10-29 10:00:00"
    }
  ],
  "meta": {
    "total": 20,
    "page": 1,
    "per_page": 9,
    "total_pages": 3,
    "categories": ["Business", "Data Science", "Design", "Marketing", "Web Development"]
  }
}
```

`meta.total` is the full match count (for "N courses found"),
`meta.categories` feeds the category dropdown, and an empty match returns
`"data": []` with `"total": 0` — never an error. The home page keeps
`q/category/level/sort/page` in the URL query string, so refresh and
Back/Forward restore the same view; changing any filter resets to page 1.

### GET /api/courses.php?scope=mine — my courses, drafts included

Role: instructor (own courses) or admin (all courses).
Student → 403, guest → 401. Same item shape as above.

### POST /api/courses.php — create a course

Role: instructor or admin. Student → 403, guest → 401.

```http
POST /api/courses.php
Content-Type: application/json

{
  "title": "React Basics Course",
  "description": "Learn React step by step with projects.",
  "category": "Web Development",
  "level": "Intermediate",
  "price": 49.5
}
```

Response `201`: the created course object (status `draft` unless
`"status": "published"` was sent).

Validation error `400`:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Please fix the highlighted fields.",
    "fields": {
      "title": "Title must be between 5 and 100 characters.",
      "price": "Price cannot be negative."
    }
  }
}
```

### GET /api/course.php?slug={slug} — one course by slug

Role: anyone for published courses; drafts only for the owner/admin
(others get 404). Includes `lessons` ordered by `sort_order`; lesson
`content`/`video_url` are included only for enrolled students, the
owner and admins — everyone else gets `id`, `title`, `sort_order`.

```http
GET /api/course.php?slug=html-css-foundations
```

```json
{
  "data": {
    "id": 1,
    "title": "HTML & CSS Foundations",
    "slug": "html-css-foundations",
    "status": "published",
    "instructor_name": "Ayesha Rahman",
    "lessons": [
      { "id": 1, "title": "How the web works", "sort_order": 1 }
    ]
  }
}
```

### PUT /api/course.php?id={id} — update a course

Role: course owner or admin. Another instructor → 403, student → 403,
guest → 401, unknown id → 404. Send any subset of the course fields;
omitted fields keep their current values. Same validation as create.

```http
PUT /api/course.php?id=7
Content-Type: application/json

{ "price": 39.99 }
```

Response `200`: the updated course object.

### DELETE /api/course.php?id={id} — delete a course

Role: course owner or admin (others → 403). Lessons and enrolments of
the course are deleted with it (foreign-key cascade).

Response `200`: `{ "data": { "deleted": true, "id": 7 } }`

### POST /api/course.php?id={id}&action=publish — publish

### POST /api/course.php?id={id}&action=unpublish — back to draft

Role: course owner or admin (others → 403). Any other `action` → 400.
Response `200`: the course object with its new `status`.

## Lesson fields and validation (server-side)

| Field | Rules |
|-------|-------|
| `title` | required, 3–150 characters |
| `content` | optional, up to 5000 characters |
| `video_url` | optional, must be a valid URL when given |
| `sort_order` | optional positive whole number; blank/absent = last position. Giving an existing position shifts later lessons down. |

### GET /api/lessons.php?course_id={id} — lessons of a course

Role: anyone for a published course (titles only unless enrolled,
owner or admin). Draft course → 404 for students/guests/other
instructors. Lessons are returned in `sort_order` order.

```json
{
  "data": [
    { "id": 1, "course_id": 1, "title": "How the web works", "sort_order": 1 }
  ]
}
```

### POST /api/lessons.php?course_id={id} — add a lesson

Role: course owner or admin (others → 403, student → 403, guest → 401).

```http
POST /api/lessons.php?course_id=7
Content-Type: application/json

{ "title": "Intro to React", "content": "Components and props." }
```

Response `201`: the created lesson, including its `sort_order`.

### PUT /api/lessons.php?course_id={id} — reorder lessons

Role: course owner or admin. The body must list **every** lesson id of
the course exactly once, in the new order; anything else → 400.

```http
PUT /api/lessons.php?course_id=7
Content-Type: application/json

{ "order": [12, 10, 11] }
```

Response `200`: the lessons in their new order, renumbered from 1.

### PUT /api/lesson.php?id={id} — edit a lesson

Role: owner of the lesson's course, or admin (others → 403).
Send any subset of the lesson fields; changing `sort_order` moves the
lesson and renumbers the rest.

Response `200`: the updated lesson object.

### DELETE /api/lesson.php?id={id} — delete a lesson

Role: owner of the lesson's course, or admin (others → 403).
Remaining lessons are renumbered from 1.

Response `200`: `{ "data": { "deleted": true, "id": 12 } }`

## Instructor UI (same rules, server-rendered)

- `/my-courses/` — My Courses list with Draft/Published badges,
  publish/unpublish and delete (with confirmation). Admins see all.
- `/my-courses/edit.php` — create form; `/my-courses/edit.php?id={id}`
  edit form, inline errors from the same server validation.
- `/my-courses/lessons.php?course_id={id}` — lesson manager: add, edit,
  move up/down, delete (with confirmation).
- `/course/?slug={slug}` — public course detail page; unknown slug or
  someone else's draft shows a 404 page.

## Test accounts (fictional, demo password `password123` for all)

| Role | Email | Owns (seeded) |
|------|-------|---------------|
| Instructor A | `ayesha.rahman@studynest.test` | HTML & CSS Foundations, JavaScript for Beginners, UI Design Essentials |
| Instructor B | `daniel.carter@studynest.test` | PHP & MySQL Web Apps, Data Analysis with Python, Digital Marketing Basics |
| Admin | `admin@studynest.test` | manages all courses |
| Student | `ali.hassan@studynest.test` | enrolled in HTML & CSS Foundations etc. |

Ownership check to try: log in as Daniel and send
`PUT /api/course.php?id=1` (Ayesha's course) — the API returns 403.

## Enrolment & progress (Day 4)

- `GET /api/enrollments.php` — my enrolled courses with instructor and
  progress (student; guests 401).
- `POST /api/enrollments.php` `{"course_id": 2}` — enrol in a **free**
  course. Published courses only (draft/unknown 404), students only,
  own course 403, duplicate 409 `already_enrolled` (also blocked by the
  DB unique key). Paid courses return 402 `payment_required` — enrol
  from the course page to open the sandbox checkout (Day 8). Success 201.
- `POST /api/payment-webhook.php` — mock provider confirmation
  `{order_id, status, amount, currency, provider_ref, signature}`.
  Signature verified server-side (bad signature 400
  `invalid_signature`); replaying a paid event is a safe no-op
  (`already_paid`). See [PAYMENTS.md](PAYMENTS.md).
- `DELETE /api/enrollments.php?course_id=2` — unenrol; progress rows for
  the course are deleted, re-enrolling starts at 0%.
- `POST /api/lesson-progress.php` `{"lesson_id": 3, "completed": true}` —
  mark complete (`false` unmarks). Enrolled students only (403 otherwise).
  Returns completed/total/percent; 0-lesson courses are 0%.
