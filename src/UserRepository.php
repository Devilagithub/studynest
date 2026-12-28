<?php
declare(strict_types=1);

namespace StudyNest;

use PDO;

/** All user/account SQL lives here; pages never write queries. */
final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, password_hash, role FROM users WHERE email = ?'
        );
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, role FROM users WHERE id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** New registrations are always students; roles are never taken from input. */
    public function createStudent(string $name, string $email, string $passwordHash): array
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')"
        );
        $stmt->execute([$name, $email, $passwordHash]);
        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /** Courses owned by one instructor, for the My Courses page. */
    public function coursesForInstructor(int $instructorId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.title, c.category, c.level, COUNT(l.id) AS lesson_count
             FROM courses c
             LEFT JOIN lessons l ON l.course_id = c.id
             WHERE c.instructor_id = ?
             GROUP BY c.id
             ORDER BY c.title'
        );
        $stmt->execute([$instructorId]);
        return $stmt->fetchAll();
    }

    /** Enrolments with progress for one student, for the My Learning page. */
    public function enrollmentsForStudent(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.title, c.category, e.progress_percentage
             FROM enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.student_id = ?
             ORDER BY c.title'
        );
        $stmt->execute([$studentId]);
        return $stmt->fetchAll();
    }

    /** Every account (name/email/role only), for the Admin page. */
    public function allUsers(): array
    {
        return $this->pdo
            ->query('SELECT name, email, role, created_at FROM users ORDER BY role, name')
            ->fetchAll();
    }
}
