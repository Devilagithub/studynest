<?php
declare(strict_types=1);

namespace StudyNest;

use PDO;

/**
 * Checkout + enrolment rules (Day 8), all enforced on the server:
 *  - free courses enrol immediately (and send the confirmation email);
 *  - paid courses create a pending Order first, then the mock checkout;
 *  - payment success is verified from the signed provider event, marks
 *    the order paid and enrols exactly once (refresh / double-click /
 *    replayed webhook cannot duplicate the enrolment or the email);
 *  - failure marks the order failed, enrols nobody, and the student can
 *    retry, which creates a fresh order.
 */
final class CheckoutService
{
    public function __construct(
        private PDO $pdo,
        private CourseRepository $courses,
        private OrderRepository $orders,
        private Mailer $mailer,
        private MockPaymentGateway $gateway,
    ) {
    }

    /**
     * Start checkout for a paid course: returns the pending order
     * (reusing an already-open one, so double-clicking Enrol does not
     * create duplicate orders).
     */
    public function startCheckout(array $student, array $course): array
    {
        return $this->orders->pendingFor((int) $student['id'], (int) $course['id'])
            ?? $this->orders->create($student, $course);
    }

    /** Free course: enrol now and send the confirmation email once. */
    public function enrolFree(array $student, array $course): void
    {
        if ($this->enrolOnce((int) $student['id'], (int) $course['id'])) {
            $this->mailer->enrolmentConfirmation($student, $course);
        }
    }

    /**
     * Confirm a mock payment attempt for the student's own order.
     * Returns ['order' => ..., 'result' => 'paid'|'failed'|'already_paid'].
     */
    public function confirmPayment(array $student, int $orderId, string $outcome): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null || $order['student_id'] !== (int) $student['id']) {
            throw new ApiException(404, 'not_found', 'Order not found.');
        }
        if ($order['status'] === 'paid') {
            return ['order' => $order, 'result' => 'already_paid'];
        }
        if ($order['status'] === 'failed') {
            return ['order' => $order, 'result' => 'failed'];
        }
        $event = $this->gateway->confirm($order, $outcome);
        return $this->applyProviderEvent($event);
    }

    /**
     * Apply a signed provider event (also used by the webhook endpoint).
     * The signature, amount and currency are verified against the stored
     * order before anything changes.
     */
    public function applyProviderEvent(array $event): array
    {
        if (!$this->gateway->verify($event)) {
            throw new ApiException(400, 'invalid_signature',
                'Payment confirmation could not be verified.');
        }
        $orderId = filter_var($event['order_id'] ?? null, FILTER_VALIDATE_INT);
        $order = $orderId ? $this->orders->findById($orderId) : null;
        if ($order === null) {
            throw new ApiException(404, 'not_found', 'Order not found.');
        }
        $amountMatches = number_format((float) ($event['amount'] ?? -1), 2, '.', '')
            === number_format($order['amount'], 2, '.', '');
        if (!$amountMatches || ($event['currency'] ?? '') !== $order['currency']) {
            throw new ApiException(400, 'amount_mismatch',
                'Payment amount does not match the order.');
        }
        if ($order['status'] === 'paid') {
            return ['order' => $order, 'result' => 'already_paid'];
        }
        if ($order['status'] === 'failed') {
            return ['order' => $order, 'result' => 'failed'];
        }

        $status = ($event['status'] ?? '') === 'paid' ? 'paid' : 'failed';
        $newlyEnrolled = false;
        $this->pdo->beginTransaction();
        try {
            $changed = $this->orders->settle($order['id'], $status, (string) $event['provider_ref']);
            if ($changed && $status === 'paid') {
                $newlyEnrolled = $this->enrolOnce($order['student_id'], $order['course_id']);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        if ($newlyEnrolled) {
            $this->mailer->enrolmentConfirmation(
                ['name' => $order['student_name'], 'email' => $order['student_email']],
                ['title' => $order['course_title'], 'slug' => $order['course_slug']]
            );
        }
        return ['order' => $this->orders->findById($order['id']), 'result' => $status];
    }

    /**
     * Insert the enrolment if it does not exist yet.
     * Returns true only for the call that created it, which is what makes
     * the confirmation email send exactly once.
     */
    private function enrolOnce(int $studentId, int $courseId): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT OR IGNORE INTO enrollments (student_id, course_id) VALUES (?, ?)'
        );
        $stmt->execute([$studentId, $courseId]);
        return $stmt->rowCount() === 1;
    }
}
