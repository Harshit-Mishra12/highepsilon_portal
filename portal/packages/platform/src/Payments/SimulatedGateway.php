<?php

namespace HighEpsilon\Platform\Payments;

use Illuminate\Support\Str;

/**
 * SIMULATION ONLY. No money moves. It stands in for the provider so the complete flow can be demonstrated and tested.
 * Test hooks for payouts: an account number ending 0000 fails, ending 9999 returns an unknown outcome.
 */
final class SimulatedGateway implements Gateway
{
    public function name(): string
    {
        return 'simulated';
    }

    public static function secret(): string
    {
        return hash('sha256', config('app.key').'|simulated-gateway');
    }

    public static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, self::secret());
    }

    public function createOrder(int $orderId, int $amountMinor, string $currency): array
    {
        $ref = 'SIM-ORD-'.strtoupper(Str::random(14));

        return ['provider_ref' => $ref, 'checkout_url' => '/payments/'.$ref];
    }

    public function verifySignature(string $payload, string $signature): bool
    {
        return hash_equals(self::sign($payload), $signature);
    }

    public function refund(string $orderRef, int $amountMinor): array
    {
        return ['status' => 'processed', 'ref' => 'SIM-RFD-'.strtoupper(Str::random(12))];
    }

    public function payout(string $account, string $ifsc, int $amountMinor, string $idempotencyKey): array
    {
        $ref = 'SIM-PAY-'.strtoupper(substr(hash('sha256', $idempotencyKey), 0, 12));

        return match (true) {
            str_ends_with($account, '0000') => ['status' => 'failed', 'ref' => $ref],
            str_ends_with($account, '9999') => ['status' => 'unknown', 'ref' => $ref],
            default => ['status' => 'paid', 'ref' => $ref],
        };
    }
}
