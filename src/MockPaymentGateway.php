<?php
declare(strict_types=1);

namespace StudyNest;

/**
 * Clearly-labelled MOCK payment gateway (Day 8, sandbox only).
 *
 * There is no provider account and no real payment: this class simulates
 * what a provider like Stripe test mode would do server-side. The browser
 * only chooses which outcome to simulate; the "provider" then returns a
 * signed confirmation event, and CheckoutService verifies that signature
 * (plus amount and currency) before any order is marked paid - success is
 * never trusted from a URL or a form field alone. The same signed event
 * shape is accepted by POST /api/payment-webhook.php, which is how a real
 * provider webhook would be verified. No card number is asked for, sent,
 * or stored anywhere. See docs/PAYMENTS.md.
 */
final class MockPaymentGateway
{
    private string $secret;

    public function __construct(?string $secret = null)
    {
        $env = getenv('PAYMENT_PROVIDER_SECRET');
        $this->secret = $secret
            ?? ($env !== false && $env !== '' ? $env : 'mock-sandbox-secret-placeholder');
    }

    /**
     * Simulate the provider confirming a payment attempt.
     * $outcome is 'success' or 'failure' (the checkout page's buttons).
     * Returns the signed provider event.
     */
    public function confirm(array $order, string $outcome): array
    {
        $event = [
            'order_id' => (int) $order['id'],
            'status' => $outcome === 'success' ? 'paid' : 'failed',
            'amount' => number_format((float) $order['amount'], 2, '.', ''),
            'currency' => $order['currency'],
            'provider_ref' => 'mock_' . bin2hex(random_bytes(10)),
        ];
        $event['signature'] = $this->sign($event);
        return $event;
    }

    /** Verify a provider event signature (webhook-style check). */
    public function verify(array $event): bool
    {
        $signature = $event['signature'] ?? null;
        if (!is_string($signature) || $signature === '') {
            return false;
        }
        return hash_equals($this->sign($event), $signature);
    }

    private function sign(array $event): string
    {
        $payload = implode('|', [
            (string) ($event['order_id'] ?? ''),
            (string) ($event['status'] ?? ''),
            number_format((float) ($event['amount'] ?? 0), 2, '.', ''),
            (string) ($event['currency'] ?? ''),
            (string) ($event['provider_ref'] ?? ''),
        ]);
        return hash_hmac('sha256', $payload, $this->secret);
    }
}
