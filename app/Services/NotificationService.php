<?php

declare(strict_types=1);

namespace App\Services;

final class NotificationService
{
    public function notifyUser(?array $user, string $event, string $subject, string $message, ?string $relatedType = null, ?int $relatedId = null): void
    {
        if (!$user || empty($user['id'])) {
            return;
        }
        $uid = (int) $user['id'];
        $role = (string) ($user['role'] ?? 'client');

        $url = match ($role) {
            'client' => match (true) {
                str_contains($event, 'booking') => route('klien.bookings.index'),
                str_contains($event, 'invoice') || str_contains($event, 'payment') => route('klien.payments.index'),
                default => route('klien.projects.index'),
            },
            'contractor' => match (true) {
                str_contains($event, 'disbursement') || str_contains($event, 'payment') => route('kontraktor.payments.index'),
                str_contains($event, 'booking') || str_contains($event, 'contract') || str_contains($event, 'addendum') || str_contains($event, 'handover') => route('kontraktor.projects.index'),
                str_contains($event, 'contractor.') => route('kontraktor.profile.edit'),
                default => route('kontraktor.bids.index'),
            },
            'admin' => match (true) {
                str_contains($event, 'dispute') => route('admin.disputes.index'),
                str_contains($event, 'tender') => route('admin.tenders.index'),
                str_contains($event, 'milestone') || str_contains($event, 'escrow') || str_contains($event, 'payment') || str_contains($event, 'webhook') || str_contains($event, 'disbursement') || str_contains($event, 'retention') || str_contains($event, 'handover') => route('admin.escrow.index'),
                default => route('admin.verification.index'),
            },
            default => route('dashboard'),
        };

        $tone = match (true) {
            str_contains($event, 'reject') || str_contains($event, 'overdue') || str_contains($event, 'dispute') || str_contains($event, 'ban') => 'rose',
            str_contains($event, 'paid') || str_contains($event, 'approved') || str_contains($event, 'disbursed') || str_contains($event, 'verified') => 'emerald',
            str_contains($event, 'invoice') || str_contains($event, 'pending') || str_contains($event, 'reminder') => 'amber',
            default => 'blue',
        };

        $now = now_str();
        try {
            db()->insert('notifications', [
                'id'              => uuid_v4(),
                'type'            => 'platform.' . $event,
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $uid,
                'data'            => json_encode([
                    'event'        => $event,
                    'title'        => $subject,
                    'message'      => str_limit($message, 180),
                    'url'          => $url,
                    'tone'         => $tone,
                    'related_type' => $relatedType,
                    'related_id'   => $relatedId,
                ], JSON_UNESCAPED_UNICODE),
                'read_at'    => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $e) {
            log_app('warning', 'Gagal menyimpan in-app notification: ' . $e->getMessage());
        }

        // Kirim email melalui MailService (Brevo/Resend di produksi, log hanya di lokal)
        if (!empty($user['email_notification_enabled']) && !empty($user['email'])) {
            $safeBody = '<p>' . nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
            $ctaUrl = full_url($url);
            $htmlEmail = MailService::renderTemplate($subject, $safeBody, 'Buka MyTender', $ctaUrl, 'Anda menerima email ini karena notifikasi email diaktifkan pada akun MyTender Anda.');
            $mailRes = (new MailService())->send((string) $user['email'], (string) ($user['name'] ?? ''), $subject, $htmlEmail, $message);
            $safeProvider = in_array($mailRes['provider'], ['brevo', 'resend', 'fonnte', 'log'], true)
                ? $mailRes['provider']
                : 'log';
            $this->logChannel(
                $uid,
                'email',
                $safeProvider,
                $event,
                (string) $user['email'],
                $subject,
                $message,
                $mailRes['ok'] ? 'sent' : 'failed',
                $relatedType,
                $relatedId,
                $mailRes['error'],
                $mailRes['message_id']
            );
        }

        // Kirim WhatsApp Fonnte bila aktif dan token valid
        if (config('fonnte.enabled') && !empty($user['wa_notification_enabled']) && !empty($user['phone'])) {
            $token = (string) config('fonnte.token', '');
            if ($token !== '' && $token !== 'your_fonnte_device_token') {
                $this->sendFonnte($uid, $event, (string) $user['phone'], "*{$subject}*\n{$message}", $relatedType, $relatedId, $token);
            }
        }
    }

    public function notifyUserById(int $userId, string $event, string $subject, string $message, ?string $relatedType = null, ?int $relatedId = null): void
    {
        $user = db()->fetch('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1', [$userId]);
        $this->notifyUser($user, $event, $subject, $message, $relatedType, $relatedId);
    }

    public function notifyAdmins(string $event, string $subject, string $message, ?string $relatedType = null, ?int $relatedId = null): void
    {
        $admins = db()->fetchAll("SELECT * FROM users WHERE role = 'admin' AND is_active = 1 AND deleted_at IS NULL");
        foreach ($admins as $admin) {
            $this->notifyUser($admin, $event, $subject, $message, $relatedType, $relatedId);
        }
    }

    private function sendFonnte(int $uid, string $event, string $phone, string $body, ?string $relType, ?int $relId, string $token): void
    {
        $status = 'sent';
        $err = null;
        $providerMsgId = null;
        if (!function_exists('curl_init')) {
            $this->logChannel($uid, 'whatsapp', 'fonnte', $event, $phone, null, $body, 'failed', $relType, $relId, 'Ekstensi cURL PHP tidak tersedia.', null);
            return;
        }
        $normalizedPhone = normalize_phone_id($phone) ?: $phone;
        try {
            $ch = curl_init((string) config('fonnte.url', 'https://api.fonnte.com/send'));
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => ['Authorization: ' . $token],
                CURLOPT_POSTFIELDS     => ['target' => $normalizedPhone, 'message' => $body, 'countryCode' => (string) config('fonnte.country_code', '62')],
            ]);
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);
            if ($resp === false || $code >= 400) {
                $status = 'failed';
                $err = $curlErr !== '' ? $curlErr : "HTTP {$code}";
            } else {
                $decoded = json_decode((string) $resp, true);
                if (is_array($decoded) && array_key_exists('status', $decoded) && !$decoded['status']) {
                    $status = 'failed';
                    $err = (string) ($decoded['reason'] ?? 'Fonnte menolak pengiriman.');
                } elseif (is_array($decoded) && !empty($decoded['id'])) {
                    $providerMsgId = is_array($decoded['id']) ? (string) reset($decoded['id']) : (string) $decoded['id'];
                }
            }
        } catch (\Throwable $e) {
            $status = 'failed';
            $err = $e->getMessage();
        }
        $this->logChannel($uid, 'whatsapp', 'fonnte', $event, $phone, null, $body, $status, $relType, $relId, $err, $providerMsgId);
    }

    private function logChannel(int $uid, string $channel, string $provider, string $event, string $recipient, ?string $subject, string $body, string $status, ?string $relType, ?int $relId, ?string $err = null, ?string $providerMsgId = null): void
    {
        try {
            $now = now_str();
            db()->insert('notification_logs', [
                'user_id'             => $uid,
                'channel'             => $channel,
                'provider'            => $provider,
                'event'               => $event,
                'recipient'           => $recipient,
                'subject'             => $subject,
                'payload'             => json_encode(['message' => $body], JSON_UNESCAPED_UNICODE),
                'related_type'        => $relType,
                'related_id'          => $relId,
                'status'              => $status,
                'attempts'            => 1,
                'provider_message_id' => $providerMsgId ? substr($providerMsgId, 0, 191) : null,
                'error_message'       => $err,
                'sent_at'             => $status === 'sent' ? $now : null,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        } catch (\Throwable) {
        }
    }
}
