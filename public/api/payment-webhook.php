<?php
declare(strict_types=1);

/**
 * Mock payment webhook (Day 8, sandbox only).
 *   POST /api/payment-webhook.php
 *   {order_id, status: "paid"|"failed", amount, currency, provider_ref, signature}
 * This is the server-to-server confirmation a real provider would send.
 * The HMAC signature is verified before anything changes, and replaying
 * the same event is safe (idempotent): a paid order stays paid and the
 * enrolment/email are created exactly once. See docs/PAYMENTS.md.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use StudyNest\Api;
use StudyNest\ApiException;

Api::handle(function () use ($checkout) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new ApiException(405, 'method_not_allowed', 'Method not allowed on this endpoint.');
    }
    $event = Api::body();
    foreach (['order_id', 'status', 'amount', 'currency', 'provider_ref', 'signature'] as $field) {
        if (!isset($event[$field]) || is_array($event[$field])) {
            throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.',
                [$field => 'This field is required.']);
        }
    }
    if (!in_array($event['status'], ['paid', 'failed'], true)) {
        throw new ApiException(400, 'validation_failed', 'Please fix the highlighted fields.',
            ['status' => 'Status must be paid or failed.']);
    }
    $result = $checkout->applyProviderEvent($event);
    Api::send([
        'order_id' => $result['order']['id'],
        'status' => $result['order']['status'],
        'result' => $result['result'],
    ]);
});
