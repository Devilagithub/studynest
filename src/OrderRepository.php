<?php
declare(strict_types=1);

namespace StudyNest;

use PDO;

/**
 * Orders (Day 8): one row per checkout attempt, created BEFORE any
 * payment step with the amount/currency snapshot from the course price.
 * Status flow: pending -> paid | failed. A retry after failure creates a
 * new order, so the history shows every attempt. No card data is ever
 * stored here (or anywhere) - only the mock provider reference.
 */
final class OrderRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(array $student, array $course): array
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO orders (student_id, course_id, amount, currency, status, provider)
             VALUES (?, ?, ?, 'USD', 'pending', 'mock')"
        );
        $stmt->execute([(int) $student['id'], (int) $course['id'], (float) $course['price']]);
        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /** The student's still-open order for a course, if one exists. */
    public function pendingFor(int $studentId, int $courseId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id FROM orders
             WHERE student_id = ? AND course_id = ? AND status = 'pending'
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$studentId, $courseId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : $this->findById((int) $id);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.*, c.title AS course_title, c.slug AS course_slug,
                    c.instructor_id, u.name AS student_name, u.email AS student_email
             FROM orders o
             JOIN courses c ON c.id = o.course_id
             JOIN users u ON u.id = o.student_id
             WHERE o.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->normalize($row);
    }

    /**
     * Move a pending order to paid/failed. The status guard makes this
     * idempotent: replaying the same provider event changes nothing.
     * Returns true only when this call made the change.
     */
    public function settle(int $id, string $status, string $providerRef): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE orders
             SET status = ?, provider_ref = ?,
                 paid_at = CASE WHEN ? = 'paid' THEN datetime('now') ELSE paid_at END
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$status, $providerRef, $status, $id]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Order history for the signed-in user, enforced here on the server:
     * students see their own orders, instructors orders for their own
     * courses, admins all orders.
     */
    public function forUser(array $user): array
    {
        $where = match ($user['role']) {
            'admin' => '1 = 1',
            'instructor' => 'c.instructor_id = ?',
            default => 'o.student_id = ?',
        };
        $stmt = $this->pdo->prepare(
            "SELECT o.*, c.title AS course_title, c.slug AS course_slug,
                    c.instructor_id, u.name AS student_name, u.email AS student_email
             FROM orders o
             JOIN courses c ON c.id = o.course_id
             JOIN users u ON u.id = o.student_id
             WHERE {$where}
             ORDER BY o.id DESC"
        );
        $stmt->execute($user['role'] === 'admin' ? [] : [(int) $user['id']]);
        return array_map(fn (array $row): array => $this->normalize($row), $stmt->fetchAll());
    }

    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['student_id'] = (int) $row['student_id'];
        $row['course_id'] = (int) $row['course_id'];
        $row['instructor_id'] = (int) $row['instructor_id'];
        $row['amount'] = (float) $row['amount'];
        return $row;
    }
}
