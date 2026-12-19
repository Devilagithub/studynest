<?php
declare(strict_types=1);

namespace StudyNest;

use PDO;

/** All course SQL lives here; the API layer never writes queries. */
final class CourseRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Courses with instructor name and lesson count, for the home page. */
    public function allWithInstructor(): array
    {
        $stmt = $this->pdo->query(
            'SELECT c.id, c.title, c.slug, c.description, c.category, c.level, c.price,
                    u.name AS instructor_name,
                    COUNT(l.id) AS lesson_count
             FROM courses c
             JOIN users u ON u.id = c.instructor_id
             LEFT JOIN lessons l ON l.course_id = c.id
             GROUP BY c.id
             ORDER BY c.category, c.title'
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['price'] = (float) $row['price'];
            $row['lesson_count'] = (int) $row['lesson_count'];
        }
        return $rows;
    }
}
