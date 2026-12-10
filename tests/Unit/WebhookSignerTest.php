<?php

namespace Tests\Unit;

use App\Services\WebhookSigner;
use PHPUnit\Framework\TestCase;

class WebhookSignerTest extends TestCase
{
    /** Contract's synthetic-only worked example (calculation, not a credential). */
    public function test_matches_the_contract_synthetic_vector(): void
    {
        $signer = new WebhookSigner;
        $body = '{"event_id":"evt-123","status":"READY"}';
        $secret = 'illustrative-only-not-a-secret';

        // historical timestamp is for calculation only; receiver would reject replay.
        $this->assertSame(
            '1822abb509c904d6b3dc34f1e52cbbeaf297f619ad2179b19942990d0aef8ac6',
            $signer->sign($body, $secret, 1700000000)
        );

        $this->assertSame('1700000000.'.$body, $signer->message($body, 1700000000));
    }

    public function test_signature_is_lowercase_hex_sha256_hmac(): void
    {
        $signer = new WebhookSigner;
        $sig = $signer->sign('raw-body', 'secret', 123);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $sig);
        $this->assertSame(hash_hmac('sha256', '123.raw-body', 'secret'), $sig);
    }

    public function test_verify_accepts_matching_and_rejects_tampered(): void
    {
        $signer = new WebhookSigner;
        $body = '{"event_id":"evt-123","status":"READY"}';
        $sig = $signer->sign($body, 'secret', 1700000000);

        $this->assertTrue($signer->verify($body, 'secret', 1700000000, $sig));
        $this->assertFalse($signer->verify($body.' ', 'secret', 1700000000, $sig));
        $this->assertFalse($signer->verify($body, 'secret', 1700000001, $sig));
        $this->assertFalse($signer->verify($body, 'other', 1700000000, $sig));
        $this->assertFalse($signer->verify($body, 'secret', 1700000000, 'not-hex'));
    }

    public function test_exact_bytes_matter(): void
    {
        $signer = new WebhookSigner;
        // Same JSON, different whitespace/key order -> different signature.
        $a = $signer->sign('{"event_id":"x","status":"READY"}', 's', 1);
        $b = $signer->sign('{"status":"READY","event_id":"x"}', 's', 1);
        $c = $signer->sign('{ "event_id": "x", "status": "READY" }', 's', 1);

        $this->assertNotSame($a, $b);
        $this->assertNotSame($a, $c);
    }
}
