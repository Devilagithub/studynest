<?php
declare(strict_types=1);

namespace StudyNest;

use PDO;

/** All course and lesson SQL lives here; the API layer never writes queries. */
final class CourseRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    private function normalizeCourse(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['instructor_id'] = (int) $row['instructor_id'];
        $row['price'] = (float) $row['price'];
        if (isset($row['lesson_count'])) {
            $row['lesson_count'] = (int) $row['lesson_count'];
        }
        if (isset($row['enrolled_count'])) {
            $row['enrolled_count'] = (int) $row['enrolled_count'];
        }
        return $row;
    }

    private function courseSelect(): string
    {
        return 'SELECT c.id, c.title, c.slug, c.description, c.category, c.level,
                       c.price, c.status, c.cover_image, c.instructor_id, c.created_at,
                       u.name AS instructor_name,
                       COUNT(l.id) AS lesson_count,
                       (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrolled_count
                FROM courses c
                JOIN users u ON u.id = c.instructor_id
                LEFT JOIN lessons l ON l.course_id = c.id';
    }

    /** Published courses only: what guests and students may list. */
    public function publishedWithInstructor(): array
    {
        $stmt = $this->pdo->query(
            $this->courseSelect()
            . " WHERE c.status = 'published' GROUP BY c.id ORDER BY c.category, c.title"
        );
        return array_map($this->normalizeCourse(...), $stmt->fetchAll());
    }


    /**
     * Day 5 catalogue search: published only, case-insensitive search in
     * title + description, combined category/level filters, whitelisted
     * sorting and server-side pagination (9 per page by default).
     * @return array{data:array,total:int,page:int,per_page:int,total_pages:int,categories:string[]}
     */
    public function searchPublished(array $f): array
    {
        $where = ["c.status = 'published'"]; $params = [];
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . strtr(mb_strtolower($q), ['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']) . '%';
            $where[] = "(LOWER(c.title) LIKE ? ESCAPE '\\' OR LOWER(c.description) LIKE ? ESCAPE '\\')";
            $params[] = $like; $params[] = $like;
        }
        foreach (['category','level'] as $key) {
            $v = trim((string)($f[$key] ?? ''));
            if ($v !== '') { $where[] = "LOWER(c.$key) = LOWER(?)"; $params[] = $v; }
        }
        $sorts = [
            'newest' => 'c.created_at DESC, c.id DESC',
            'price_asc' => 'c.price ASC, c.title COLLATE NOCASE ASC',
            'price_desc' => 'c.price DESC, c.title COLLATE NOCASE ASC',
            'title_asc' => 'c.title COLLATE NOCASE ASC',
        ];
        $sort = $sorts[$f['sort'] ?? ''] ?? $sorts['newest'];
        $perPage = max(1, min(50, (int)($f['per_page'] ?? 9)));
        $whereSql = implode(' AND ', $where);
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM courses c WHERE $whereSql");
        $stmt->execute($params); $total = (int)$stmt->fetchColumn();
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($totalPages, (int)($f['page'] ?? 1)));
        $stmt = $this->pdo->prepare($this->courseSelect() . " WHERE $whereSql GROUP BY c.id ORDER BY $sort LIMIT ? OFFSET ?");
        $stmt->execute([...$params, $perPage, ($page-1)*$perPage]);
        $cats = $this->pdo->query("SELECT DISTINCT category FROM courses WHERE status='published' ORDER BY category COLLATE NOCASE")->fetchAll(PDO::FETCH_COLUMN);
        return ['data'=>array_map($this->normalizeCourse(...), $stmt->fetchAll()),
            'total'=>$total,'page'=>$page,'per_page'=>$perPage,'total_pages'=>$totalPages,'categories'=>$cats];
    }

    /** Backwards-compatible name for the home page list (published only). */
    public function allWithInstructor(): array
    {
        return $this->publishedWithInstructor();
    }

    /** Every course of one instructor, drafts included (My Courses). */
    public function forInstructor(int $instructorId): array
    {
        $stmt = $this->pdo->prepare(
            $this->courseSelect()
            . ' WHERE c.instructor_id = ? GROUP BY c.id ORDER BY c.title'
        );
        $stmt->execute([$instructorId]);
        return array_map($this->normalizeCourse(...), $stmt->fetchAll());
    }

    /** Every course regardless of owner or status (admin only). */
    public function allForAdmin(): array
    {
        $stmt = $this->pdo->query(
            $this->courseSelect() . ' GROUP BY c.id ORDER BY c.title'
        );
        return array_map($this->normalizeCourse(...), $stmt->fetchAll());
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare($this->courseSelect() . ' WHERE c.id = ? GROUP BY c.id');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->normalizeCourse($row);
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare($this->courseSelect() . ' WHERE c.slug = ? GROUP BY c.id');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->normalizeCourse($row);
    }

    public function slugExists(string $slug): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM courses WHERE slug = ?');
        $stmt->execute([$slug]);
        return $stmt->fetchColumn() !== false;
    }

    public function create(array $data, int $instructorId): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO courses
                (title, slug, description, category, level, price, instructor_id, status, cover_image)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['title'], $data['slug'], $data['description'], $data['category'],
            $data['level'], $data['price'], $instructorId, $data['status'],
            $data['cover_image'] ?? null,
        ]);
        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /** Slug stays stable on update so existing links keep working. */
    public function update(int $id, array $data): array
    {
        // Keep the existing cover when the caller did not send a new one.
        if (!array_key_exists('cover_image', $data)) {
            $data['cover_image'] = $this->findById($id)['cover_image'] ?? null;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE courses SET title = ?, description = ?, category = ?,
                    level = ?, price = ?, status = ?, cover_image = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $data['title'], $data['description'], $data['category'],
            $data['level'], $data['price'], $data['status'],
            $data['cover_image'] ?? null, $id,
        ]);
        return $this->findById($id);
    }

    public function setStatus(int $id, string $status): array
    {
        $stmt = $this->pdo->prepare('UPDATE courses SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
        return $this->findById($id);
    }

    /** Delete a course with its enrolments, progress and lessons (no orphans). */
    public function delete(int $id): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'DELETE FROM lesson_completions
                 WHERE lesson_id IN (SELECT id FROM lessons WHERE course_id = ?)'
            )->execute([$id]);
            $this->pdo->prepare('DELETE FROM enrollments WHERE course_id = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM lessons WHERE course_id = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM courses WHERE id = ?')->execute([$id]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Admin overview counts: total users, courses and enrolments. */
    public function adminStats(): array
    {
        return [
            'users' => (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'courses' => (int) $this->pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn(),
            'enrolments' => (int) $this->pdo->query('SELECT COUNT(*) FROM enrollments')->fetchColumn(),
        ];
    }

    public function isEnrolled(int $studentId, int $courseId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM enrollments WHERE student_id = ? AND course_id = ?'
        );
        $stmt->execute([$studentId, $courseId]);
        return $stmt->fetchColumn() !== false;
    }


    // ---- Enrolment & progress (Day 4) ----------------------------------

    /** Enrol; UNIQUE(student_id, course_id) in the DB blocks duplicates. */
    public function enrol(int $studentId, int $courseId): void
    {
        $this->pdo->prepare(
            'INSERT INTO enrollments (student_id, course_id, progress_percentage) VALUES (?, ?, 0)'
        )->execute([$studentId, $courseId]);
    }

    /**
     * Unenrol: the enrolment row and the student's lesson completions for
     * this course are deleted, so re-enrolling starts progress from 0%.
     */
    public function unenrol(int $studentId, int $courseId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'DELETE FROM lesson_completions WHERE student_id = ?
                 AND lesson_id IN (SELECT id FROM lessons WHERE course_id = ?)'
            )->execute([$studentId, $courseId]);
            $this->pdo->prepare(
                'DELETE FROM enrollments WHERE student_id = ? AND course_id = ?'
            )->execute([$studentId, $courseId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @return int[] lesson ids this student has completed in the course */
    public function completedLessonIds(int $studentId, int $courseId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT lc.lesson_id FROM lesson_completions lc
             JOIN lessons l ON l.id = lc.lesson_id
             WHERE lc.student_id = ? AND l.course_id = ?'
        );
        $stmt->execute([$studentId, $courseId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Progress = completed / total lessons; a course with 0 lessons is 0%. */
    public function progressFor(int $studentId, int $courseId): array
    {
        $total = count($this->lessonsForCourse($courseId));
        $completed = count($this->completedLessonIds($studentId, $courseId));
        $percent = $total === 0 ? 0 : (int) round($completed / $total * 100);
        return ['completed' => $completed, 'total' => $total, 'percent' => $percent];
    }

    /** Mark/unmark one lesson, then sync the stored percentage. */
    public function setLessonComplete(int $studentId, int $lessonId, bool $complete): array
    {
        $lesson = $this->findLesson($lessonId);
        if ($complete) {
            $this->pdo->prepare(
                'INSERT OR IGNORE INTO lesson_completions (student_id, lesson_id) VALUES (?, ?)'
            )->execute([$studentId, $lessonId]);
        } else {
            $this->pdo->prepare(
                'DELETE FROM lesson_completions WHERE student_id = ? AND lesson_id = ?'
            )->execute([$studentId, $lessonId]);
        }
        $progress = $this->progressFor($studentId, $lesson['course_id']);
        $this->pdo->prepare(
            'UPDATE enrollments SET progress_percentage = ?
             WHERE student_id = ? AND course_id = ?'
        )->execute([$progress['percent'], $studentId, $lesson['course_id']]);
        return $progress + ['course_id' => $lesson['course_id'], 'lesson_id' => $lessonId,
                            'completed_lesson' => $complete];
    }

    /** My Learning rows: title, instructor, slug and live progress. */
    public function myLearning(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.title, c.slug, c.category, u.name AS instructor_name,
                    COUNT(l.id) AS total_lessons,
                    (SELECT COUNT(*) FROM lesson_completions lc
                     JOIN lessons l2 ON l2.id = lc.lesson_id
                     WHERE lc.student_id = e.student_id AND l2.course_id = c.id)
                        AS completed_lessons
             FROM enrollments e
             JOIN courses c ON c.id = e.course_id
             JOIN users u ON u.id = c.instructor_id
             LEFT JOIN lessons l ON l.course_id = c.id
             WHERE e.student_id = ?
             GROUP BY c.id ORDER BY c.title'
        );
        $stmt->execute([$studentId]);
        return array_map(function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['total_lessons'] = (int) $row['total_lessons'];
            $row['completed_lessons'] = (int) $row['completed_lessons'];
            $row['progress_percentage'] = $row['total_lessons'] === 0
                ? 0 : (int) round($row['completed_lessons'] / $row['total_lessons'] * 100);
            return $row;
        }, $stmt->fetchAll());
    }

    // ---- Lessons -------------------------------------------------------

    private function normalizeLesson(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['course_id'] = (int) $row['course_id'];
        $row['sort_order'] = (int) $row['sort_order'];
        return $row;
    }

    public function lessonsForCourse(int $courseId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, course_id, title, content, video_url, sort_order
             FROM lessons WHERE course_id = ? ORDER BY sort_order'
        );
        $stmt->execute([$courseId]);
        return array_map($this->normalizeLesson(...), $stmt->fetchAll());
    }

    public function findLesson(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, course_id, title, content, video_url, sort_order
             FROM lessons WHERE id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->normalizeLesson($row);
    }

    /**
     * Add a lesson. Without an explicit order it goes last; with one, later
     * lessons shift down so (course_id, sort_order) stays unique.
     */
    public function createLesson(int $courseId, array $data): array
    {
        $this->pdo->beginTransaction();
        try {
            $order = $data['sort_order'] ?? $this->nextOrder($courseId);
            $this->shiftOrders($courseId, $order, null);
            $stmt = $this->pdo->prepare(
                'INSERT INTO lessons (course_id, title, content, video_url, sort_order)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$courseId, $data['title'], $data['content'], $data['video_url'], $order]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $this->findLesson($id);
    }

    public function updateLesson(int $id, array $data): array
    {
        $lesson = $this->findLesson($id);
        $this->pdo->beginTransaction();
        try {
            $order = $data['sort_order'] ?? $lesson['sort_order'];
            if ($order !== $lesson['sort_order']) {
                $this->shiftOrders($lesson['course_id'], $order, $id);
            }
            $stmt = $this->pdo->prepare(
                'UPDATE lessons SET title = ?, content = ?, video_url = ?, sort_order = ?
                 WHERE id = ?'
            );
            $stmt->execute([$data['title'], $data['content'], $data['video_url'], $order, $id]);
            $this->resequence($lesson['course_id']);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $this->findLesson($id);
    }

    public function deleteLesson(int $id): void
    {
        $lesson = $this->findLesson($id);
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('DELETE FROM lessons WHERE id = ?');
            $stmt->execute([$id]);
            $this->resequence($lesson['course_id']);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Set lesson order from a full ordered list of lesson ids. */
    public function reorderLessons(int $courseId, array $orderedIds): array
    {
        $this->pdo->beginTransaction();
        try {
            // Move everything out of the way first to avoid unique clashes.
            $this->pdo->prepare('UPDATE lessons SET sort_order = sort_order + 100000 WHERE course_id = ?')
                ->execute([$courseId]);
            $stmt = $this->pdo->prepare('UPDATE lessons SET sort_order = ? WHERE id = ? AND course_id = ?');
            foreach ($orderedIds as $i => $lessonId) {
                $stmt->execute([$i + 1, $lessonId, $courseId]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $this->lessonsForCourse($courseId);
    }

    private function nextOrder(int $courseId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM lessons WHERE course_id = ?'
        );
        $stmt->execute([$courseId]);
        return (int) $stmt->fetchColumn();
    }

    /** Push lessons at/after $fromOrder one place down (except $exceptId). */
    private function shiftOrders(int $courseId, int $fromOrder, ?int $exceptId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM lessons WHERE course_id = ? AND sort_order >= ?
             ORDER BY sort_order DESC'
        );
        $stmt->execute([$courseId, $fromOrder]);
        $update = $this->pdo->prepare('UPDATE lessons SET sort_order = sort_order + 1 WHERE id = ?');
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $lessonId) {
            if ((int) $lessonId !== $exceptId) {
                $update->execute([$lessonId]);
            }
        }
    }

    /** Renumber a course's lessons 1..n keeping their current order. */
    private function resequence(int $courseId): void
    {
        $ids = array_column($this->lessonsForCourse($courseId), 'id');
        if ($ids !== []) {
            $this->pdo->prepare('UPDATE lessons SET sort_order = sort_order + 100000 WHERE course_id = ?')
                ->execute([$courseId]);
            $stmt = $this->pdo->prepare('UPDATE lessons SET sort_order = ? WHERE id = ?');
            foreach ($ids as $i => $lessonId) {
                $stmt->execute([$i + 1, $lessonId]);
            }
        }
    }
}
