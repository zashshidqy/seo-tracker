<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $heading ?? config('app.name', 'SEO TRACKER') }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#111111;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f4f4f0;padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border:2px solid #111111;border-radius:10px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#ffe45e;border-bottom:2px solid #111111;padding:20px 24px;">
                            <div style="font-size:18px;font-weight:800;letter-spacing:0.4px;color:#111111;">
                                {{ config('app.name', 'SEO TRACKER') }}
                            </div>
                            <div style="font-size:12px;font-weight:600;color:#333333;margin-top:2px;">
                                Platform Pemantauan Performa Google &amp; Audit SEO
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px 24px;">
                            <h1 style="margin:0 0 14px 0;font-size:20px;line-height:1.35;color:#111111;">
                                {{ $heading ?? 'Notifikasi SEO TRACKER' }}
                            </h1>

                            @if (! empty($intro))
                                <p style="margin:0 0 18px 0;font-size:14px;line-height:1.6;color:#222222;">
                                    {{ $intro }}
                                </p>
                            @endif

                            @if (! empty($otp_code))
                                <div style="margin:22px 0;padding:18px 20px;background-color:#f9fafb;border:2px dashed #111111;border-radius:8px;text-align:center;">
                                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:#555555;margin-bottom:8px;">
                                        Kode Verifikasi OTP (6 Digit)
                                    </div>
                                    <div style="font-size:32px;font-weight:800;letter-spacing:10px;color:#111111;font-family:'Courier New',Courier,monospace;">
                                        {{ $otp_code }}
                                    </div>
                                    @if (! empty($expires_minutes))
                                        <div style="font-size:12px;color:#555555;margin-top:8px;">
                                            Berlaku selama {{ $expires_minutes }} menit &bull; Hanya dapat digunakan sekali
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if (! empty($action_url) && ! empty($action_label))
                                <div style="margin:24px 0;text-align:center;">
                                    <a href="{{ $action_url }}"
                                       style="display:inline-block;padding:12px 24px;background-color:#111111;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;border-radius:8px;">
                                        {{ $action_label }}
                                    </a>
                                </div>
                            @endif

                            @if (! empty($security_note))
                                <div style="margin-top:20px;padding:12px 14px;background-color:#fff8dc;border:1px solid #d4b830;border-radius:6px;font-size:12px;line-height:1.55;color:#443b0a;">
                                    <strong>Catatan Keamanan:</strong> {{ $security_note }}
                                </div>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px;background-color:#f9fafb;border-top:1px solid #e5e7eb;font-size:11px;line-height:1.5;color:#666666;">
                            Email ini dikirim otomatis oleh {{ config('app.name', 'SEO TRACKER') }}. Jangan pernah membagikan kode OTP Anda kepada siapa pun, termasuk tim dukungan.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
