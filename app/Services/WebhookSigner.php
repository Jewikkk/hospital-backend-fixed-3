<?php

namespace App\Services;

/**
 * HMAC-SHA256 webhook signing, matching the shared PatientCare contract.
 *
 * signature = lowercase_hex( HMAC-SHA256( secret, timestamp + "." + raw_body ) )
 *
 * The signed bytes are EXACTLY the bytes sent on the wire; never re-serialize
 * JSON between signing and sending. Kept pure so it can be unit-tested against
 * the contract's synthetic vector.
 */
class WebhookSigner
{
    public function sign(string $rawBody, string $secret, int $timestamp): string
    {
        return hash_hmac('sha256', $this->message($rawBody, $timestamp), $secret);
    }

    /** The exact signed message: decimal Unix timestamp, a period, raw body. */
    public function message(string $rawBody, int $timestamp): string
    {
        return $timestamp.'.'.$rawBody;
    }

    /** Constant-time check of a hex signature. */
    public function verify(string $rawBody, string $secret, int $timestamp, string $signature): bool
    {
        if (! preg_match('/^[a-f0-9]{64}$/i', $signature)) {
            return false;
        }

        return hash_equals($this->sign($rawBody, $secret, $timestamp), strtolower($signature));
    }
}
