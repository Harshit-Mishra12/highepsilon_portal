<?php

namespace HighEpsilon\Platform\Payments;

/** What the platform needs from a payment provider. The approved ICICI product will implement this; nothing else in the platform talks to a provider. */
interface Gateway
{
    public function name(): string;

    /** @return array{provider_ref:string,checkout_url:string} */
    public function createOrder(int $orderId, int $amountMinor, string $currency): array;

    public function verifySignature(string $payload, string $signature): bool;

    /** @return array{status:string,ref:string} status: processed | failed */
    public function refund(string $orderRef, int $amountMinor): array;

    /** @return array{status:string,ref:string} status: paid | failed | unknown */
    public function payout(string $account, string $ifsc, int $amountMinor, string $idempotencyKey): array;
}
