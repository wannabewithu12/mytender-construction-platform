<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Pengiriman email transaksional PHP Native melalui HTTP API (Brevo v3 / Resend),
 * dengan mode fallback `log` hanya untuk lingkungan pengembangan lokal.
 */
final class MailService
{
    /**
     * @return array{ok: bool, provider: string, message_id: ?string, error: ?string}
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): array
    {
        $toEmail = trim($toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'provider' => 'none', 'message_id' => null, 'error' => 'Alamat email penerima tidak valid.'];
        }

        $env = strtolower((string) config('app.env', 'production'));
        $mailer = strtolower((string) config('mail.mailer', 'log'));
        $provider = strtolower((string) config('mail.provider', 'brevo'));
        $fromEmail = (string) config('mail.from_address', 'noreply@mytender.id');
        $fromName = (string) config('mail.from_name', 'MyTender');
        $plainText = $textBody !== '' ? $textBody : trim(strip_tags($htmlBody));

        // Mode log hanya diizinkan pada lingkungan lokal (bukan produksi)
        if ($mailer === 'log') {
            if ($env === 'local') {
                log_app('info', "[Mail][LOG] To={$toEmail} | Subject={$subject}");
                return ['ok' => true, 'provider' => 'log', 'message_id' => null, 'error' => null];
            }
            $err = 'MAIL_MAILER masih bernilai "log" pada lingkungan non-lokal. Konfigurasikan Brevo atau Resend API.';
            log_app('error', "[Mail] {$err}");
            return ['ok' => false, 'provider' => 'log', 'message_id' => null, 'error' => $err];
        }

        if ($provider === 'resend') {
            return $this->sendViaResend($fromEmail, $fromName, $toEmail, $toName, $subject, $htmlBody, $plainText);
        }

        return $this->sendViaBrevo($fromEmail, $fromName, $toEmail, $toName, $subject, $htmlBody, $plainText);
    }

    public static function renderTemplate(string $title, string $bodyHtml, ?string $ctaLabel = null, ?string $ctaUrl = null, string $footerNote = ''): string
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $ctaBlock = '';
        if ($ctaLabel !== null && $ctaUrl !== null && $ctaUrl !== '') {
            $safeLabel = htmlspecialchars($ctaLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safeUrl = htmlspecialchars($ctaUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $ctaBlock = '<div style="margin:24px 0;"><a href="' . $safeUrl . '" style="display:inline-block;padding:12px 22px;background:#2563EB;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;font-size:14px;">' . $safeLabel . '</a></div>'
                . '<p style="font-size:12px;color:#64748b;word-break:break-all;">Jika tombol tidak berfungsi, salin tautan ini ke browser Anda:<br>' . $safeUrl . '</p>';
        }
        $safeFooter = $footerNote !== ''
            ? '<p style="margin-top:20px;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;padding-top:14px;">' . htmlspecialchars($footerNote, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            : '';

        return '<!DOCTYPE html><html lang="id"><body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">'
            . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:28px;">'
            . '<div style="font-size:18px;font-weight:700;color:#1e3a8a;margin-bottom:16px;">MyTender Indonesia</div>'
            . '<h2 style="margin:0 0 12px;font-size:18px;color:#0f172a;">' . $safeTitle . '</h2>'
            . '<div style="font-size:14px;line-height:1.65;color:#334155;">' . $bodyHtml . '</div>'
            . $ctaBlock
            . $safeFooter
            . '</div></body></html>';
    }

    /**
     * @return array{ok: bool, provider: string, message_id: ?string, error: ?string}
     */
    private function sendViaBrevo(
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        $apiKey = trim((string) config('mail.brevo_key', ''));
        if ($apiKey === '' || str_starts_with($apiKey, 'xkeysib-your-')) {
            $err = 'BREVO_API_KEY belum dikonfigurasi.';
            log_app('error', "[Mail][Brevo] {$err}");
            return ['ok' => false, 'provider' => 'brevo', 'message_id' => null, 'error' => $err];
        }

        $endpoint = rtrim((string) config('mail.brevo_url', 'https://api.brevo.com/v3'), '/') . '/smtp/email';
        $payload = [
            'sender'      => ['name' => $fromName, 'email' => $fromEmail],
            'to'          => [['email' => $toEmail, 'name' => $toName !== '' ? $toName : $toEmail]],
            'subject'     => $subject,
            'htmlContent' => $htmlBody,
            'textContent' => $textBody,
        ];

        $res = $this->postJson($endpoint, [
            'Accept: application/json',
            'Content-Type: application/json',
            'api-key: ' . $apiKey,
        ], $payload);

        if ($res['http_code'] >= 200 && $res['http_code'] < 300) {
            $msgId = is_array($res['json']) ? (string) ($res['json']['messageId'] ?? '') : '';
            return ['ok' => true, 'provider' => 'brevo', 'message_id' => $msgId !== '' ? $msgId : null, 'error' => null];
        }

        $err = $res['error'] ?: ('Brevo HTTP ' . $res['http_code'] . ': ' . mb_substr((string) ($res['json']['message'] ?? $res['raw']), 0, 200));
        log_app('warning', "[Mail][Brevo] Gagal mengirim email ke {$toEmail}: {$err}");
        return ['ok' => false, 'provider' => 'brevo', 'message_id' => null, 'error' => $err];
    }

    /**
     * @return array{ok: bool, provider: string, message_id: ?string, error: ?string}
     */
    private function sendViaResend(
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        $apiKey = trim((string) config('mail.resend_key', ''));
        if ($apiKey === '' || str_starts_with($apiKey, 're_your_')) {
            $err = 'RESEND_API_KEY belum dikonfigurasi.';
            log_app('error', "[Mail][Resend] {$err}");
            return ['ok' => false, 'provider' => 'resend', 'message_id' => null, 'error' => $err];
        }

        $endpoint = rtrim((string) config('mail.resend_url', 'https://api.resend.com'), '/') . '/emails';
        $payload = [
            'from'    => $fromName !== '' ? "{$fromName} <{$fromEmail}>" : $fromEmail,
            'to'      => [$toEmail],
            'subject' => $subject,
            'html'    => $htmlBody,
            'text'    => $textBody,
        ];

        $res = $this->postJson($endpoint, [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ], $payload);

        if ($res['http_code'] >= 200 && $res['http_code'] < 300) {
            $msgId = is_array($res['json']) ? (string) ($res['json']['id'] ?? '') : '';
            return ['ok' => true, 'provider' => 'resend', 'message_id' => $msgId !== '' ? $msgId : null, 'error' => null];
        }

        $err = $res['error'] ?: ('Resend HTTP ' . $res['http_code'] . ': ' . mb_substr((string) ($res['json']['message'] ?? $res['raw']), 0, 200));
        log_app('warning', "[Mail][Resend] Gagal mengirim email ke {$toEmail}: {$err}");
        return ['ok' => false, 'provider' => 'resend', 'message_id' => null, 'error' => $err];
    }

    /**
     * @param array<int, string> $headers
     * @param array<string, mixed> $payload
     * @return array{http_code: int, raw: string, json: ?array<string, mixed>, error: ?string}
     */
    private function postJson(string $url, array $headers, array $payload): array
    {
        if (!function_exists('curl_init')) {
            return ['http_code' => 0, 'raw' => '', 'json' => null, 'error' => 'Ekstensi cURL PHP tidak tersedia.'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = (string) (curl_exec($ch) ?: '');
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = $raw !== '' ? json_decode($raw, true) : null;
        return [
            'http_code' => $httpCode,
            'raw'       => $raw,
            'json'      => is_array($decoded) ? $decoded : null,
            'error'     => $curlErr !== '' ? $curlErr : null,
        ];
    }
}
