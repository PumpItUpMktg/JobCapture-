<?php

namespace App\JobCapture\Joby;

/**
 * Verifies a Joby delivery: HMAC-SHA256 of the raw body under the subscription's signing secret, compared
 * in constant time to the signature header. Joby's spec does not pin the header format, so the hex digest is
 * accepted bare, as `sha256=<hex>`, or inside a comma list (`t=…,v1=<hex>`); base64 digests are accepted too.
 * Fails closed: no header, no secret, or no match → false.
 */
final class JobyWebhookVerifier
{
    public function verify(string $rawBody, ?string $header, ?string $secret): bool
    {
        if ($header === null || trim($header) === '' || $secret === null || $secret === '') {
            return false;
        }
        $hex = hash_hmac('sha256', $rawBody, $secret);
        $b64 = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));

        foreach (preg_split('/[\s,]+/', trim($header)) ?: [] as $part) {
            $candidate = str_contains($part, '=') && ! str_ends_with($part, '=') && ! str_ends_with($part, '==')
                ? (string) substr($part, strpos($part, '=') + 1)
                : $part;
            $candidate = trim($candidate, '"');
            if ($candidate === '') {
                continue;
            }
            if (hash_equals($hex, strtolower($candidate)) || hash_equals($b64, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
