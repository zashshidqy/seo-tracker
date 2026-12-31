<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Hash;

/**
 * Pure-PHP RFC 6238 TOTP (HMAC-SHA1, 6 digits, 30-second window) + single-use recovery codes.
 * Zero external packages required; uses constant-time comparison and cryptographically secure RNG.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD_SECONDS = 30;

    private const DIGITS = 6;

    public function generateSecret(int $length = 32): string
    {
        $secret = '';
        $bytes = random_bytes($length);
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[ord($bytes[$i]) & 31];
        }

        return $secret;
    }

    public function provisioningUri(string $issuer, string $accountName, string $secret): string
    {
        $label = rawurlencode($issuer.':'.$accountName);
        $params = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD_SECONDS,
        ]);

        return "otpauth://totp/{$label}?{$params}";
    }

    public function generateCode(string $base32Secret, ?int $timestamp = null): string
    {
        $timeSlice = (int) floor(($timestamp ?? time()) / self::PERIOD_SECONDS);
        $secretKey = $this->base32Decode($base32Secret);

        $timeBinary = pack('N*', 0).pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $timeBinary, $secretKey, true);
        $offset = ord($hash[19]) & 0x0F;

        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        return str_pad((string) ($truncated % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public function verifyCode(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $clean = preg_replace('/\D+/', '', trim($code)) ?? '';
        if (strlen($clean) !== self::DIGITS) {
            return false;
        }

        $now = $timestamp ?? time();
        for ($drift = -$window; $drift <= $window; $drift++) {
            $expected = $this->generateCode($base32Secret, $now + ($drift * self::PERIOD_SECONDS));
            if (hash_equals($expected, $clean)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $plain = [];
        $hashed = [];

        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(4)));
            $formatted = substr($raw, 0, 4).'-'.substr($raw, 4, 4);
            $plain[] = $formatted;
            $hashed[] = Hash::make($formatted);
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * Verify and consume a single-use recovery code.
     *
     * @param  list<string>  $hashedCodes
     * @return array{valid: bool, remaining: list<string>}
     */
    public function consumeRecoveryCode(string $inputCode, array $hashedCodes): array
    {
        $normalized = strtoupper(trim($inputCode));
        if ($normalized === '') {
            return ['valid' => false, 'remaining' => $hashedCodes];
        }

        foreach ($hashedCodes as $idx => $hash) {
            if (is_string($hash) && Hash::check($normalized, $hash)) {
                unset($hashedCodes[$idx]);

                return ['valid' => true, 'remaining' => array_values($hashedCodes)];
            }
        }

        return ['valid' => false, 'remaining' => $hashedCodes];
    }

    private function base32Decode(string $secret): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?? '');
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $val = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($val === false) {
                continue;
            }
            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
