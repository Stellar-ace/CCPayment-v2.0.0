<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\Services;

use Paymenter\Extensions\Gateways\CCPayment\Exceptions\SignatureException;

/**
 * CCPayment V2 signature service.
 *
 * Official algorithm (HMAC-SHA256):
 *   signText = {Appid} + {Timestamp} + {Payload JSON string}
 *   Sign     = hex(HMAC-SHA256(signText, AppSecret))
 *
 * Sign is sent in the request/webhook header "Sign".
 * Payload must be the exact JSON body string that is transmitted.
 */
class SignatureService
{
    private string $appSecret;

    public function __construct(string $appSecret)
    {
        $this->appSecret = $appSecret;
    }

    /**
     * Generate HMAC-SHA256 signature for an API request or webhook body.
     *
     * @param string $appId     APP ID
     * @param string $timestamp 10-digit Unix timestamp (seconds)
     * @param string $payload   Exact JSON body string (empty string if no body)
     * @return string Hex-encoded signature
     */
    public function generateSignature(string $appId, string $timestamp, string $payload = ''): string
    {
        $signText = $appId . $timestamp . $payload;

        return hash_hmac('sha256', $signText, $this->appSecret);
    }

    /**
     * Verify a signature (API or webhook) using timing-safe comparison.
     *
     * @param string $appId
     * @param string $timestamp
     * @param string $payload         Exact raw body string
     * @param string $receivedSignature Value of the Sign header
     * @return bool
     * @throws SignatureException
     */
    public function verifySignature(
        string $appId,
        string $timestamp,
        string $payload,
        string $receivedSignature
    ): bool {
        if ($receivedSignature === '') {
            throw new SignatureException('Missing signature');
        }

        $expected = $this->generateSignature($appId, $timestamp, $payload);

        if (!hash_equals($expected, $receivedSignature)) {
            throw new SignatureException(
                'Invalid signature',
                0,
                null,
                $receivedSignature,
                $expected
            );
        }

        return true;
    }

    /**
     * Verify timestamp to limit replay window.
     * Official docs: valid within 2 minutes for API requests.
     * We allow a slightly larger window (5 min) for webhooks.
     *
     * @param int $timestamp
     * @param int $maxAge Seconds (default 300)
     * @return bool
     * @throws SignatureException
     */
    public function verifyTimestamp(int $timestamp, int $maxAge = 300): bool
    {
        $currentTime = time();
        $age = $currentTime - $timestamp;

        if ($age < -60) { // allow small clock skew into the future
            throw new SignatureException('Timestamp is in the future');
        }

        if ($age > $maxAge) {
            throw new SignatureException('Timestamp is too old (possible replay attack)');
        }

        return true;
    }
}
