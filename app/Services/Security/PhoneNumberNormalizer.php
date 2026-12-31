<?php

namespace App\Services\Security;

class PhoneNumberNormalizer
{
    /** @var array<string, string> */
    public const COUNTRY_CODES = [
        '+62' => 'Indonesia (+62)',
        '+65' => 'Singapore (+65)',
        '+60' => 'Malaysia (+60)',
        '+1' => 'United States / Canada (+1)',
        '+44' => 'United Kingdom (+44)',
        '+61' => 'Australia (+61)',
        '+81' => 'Japan (+81)',
        '+91' => 'India (+91)',
    ];

    /**
     * Normalize a country code + national number (or direct +E164 input) into strict E.164 format.
     *
     * @return array{ok: bool, e164: ?string, country_code: ?string, error: ?string}
     */
    public function normalize(?string $countryCode, ?string $rawNumber): array
    {
        $raw = trim((string) $rawNumber);
        if ($raw === '') {
            return ['ok' => false, 'e164' => null, 'country_code' => null, 'error' => 'Nomor telepon wajib diisi.'];
        }

        // Allow direct +<digits> input regardless of dropdown
        if (str_starts_with($raw, '+')) {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            if (strlen($digits) < 8 || strlen($digits) > 15) {
                return ['ok' => false, 'e164' => null, 'country_code' => null, 'error' => 'Format nomor telepon internasional (E.164) harus 8–15 digit.'];
            }

            $detectedCode = $this->detectCountryCode('+'.$digits) ?? (trim((string) $countryCode) ?: '+62');

            return [
                'ok' => true,
                'e164' => '+'.$digits,
                'country_code' => $detectedCode,
                'error' => null,
            ];
        }

        $ccDigits = preg_replace('/\D+/', '', (string) ($countryCode ?: '+62')) ?? '62';
        if ($ccDigits === '') {
            $ccDigits = '62';
        }

        $nationalDigits = preg_replace('/\D+/', '', $raw) ?? '';

        // Strip leading trunk 0 (e.g. 0812... -> 812...) or duplicated country prefix
        if (str_starts_with($nationalDigits, '00'.$ccDigits)) {
            $nationalDigits = substr($nationalDigits, 2 + strlen($ccDigits));
        } elseif (str_starts_with($nationalDigits, $ccDigits) && strlen($nationalDigits) > 10) {
            $nationalDigits = substr($nationalDigits, strlen($ccDigits));
        } else {
            $nationalDigits = ltrim($nationalDigits, '0');
        }

        $fullDigits = $ccDigits.$nationalDigits;
        if (strlen($fullDigits) < 8 || strlen($fullDigits) > 15 || strlen($nationalDigits) < 6) {
            return [
                'ok' => false,
                'e164' => null,
                'country_code' => '+'.$ccDigits,
                'error' => 'Nomor telepon tidak valid. Masukkan 6–13 digit nomor lokal yang aktif.',
            ];
        }

        return [
            'ok' => true,
            'e164' => '+'.$fullDigits,
            'country_code' => '+'.$ccDigits,
            'error' => null,
        ];
    }

    private function detectCountryCode(string $e164): ?string
    {
        foreach (array_keys(self::COUNTRY_CODES) as $code) {
            if (str_starts_with($e164, $code)) {
                return $code;
            }
        }

        return null;
    }
}
