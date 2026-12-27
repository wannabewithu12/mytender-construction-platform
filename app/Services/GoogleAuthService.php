<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Integrasi Google OAuth 2.0 SSO menggunakan cURL PHP Native + PKCE S256.
 */
final class GoogleAuthService
{
    public function isConfigured(): bool
    {
        return trim((string) config('google.client_id', '')) !== ''
            && trim((string) config('google.client_secret', '')) !== '';
    }

    public function redirectUri(): string
    {
        $configured = trim((string) config('google.redirect', ''));
        if ($configured !== '') {
            return $configured;
        }
        return full_url('/auth/google/callback');
    }

    /**
     * Membuat pasangan PKCE verifier & S256 challenge.
     *
     * @return array{verifier: string, challenge: string}
     */
    public function generatePkce(): array
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return ['verifier' => $verifier, 'challenge' => $challenge];
    }

    public function buildAuthUrl(string $state, ?string $codeChallenge = null): string
    {
        $params = [
            'client_id'     => (string) config('google.client_id'),
            'redirect_uri'  => $this->redirectUri(),
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'access_type'   => 'online',
            'prompt'        => 'select_account',
        ];
        if ($codeChallenge !== null && $codeChallenge !== '') {
            $params['code_challenge'] = $codeChallenge;
            $params['code_challenge_method'] = 'S256';
        }
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    /**
     * Tukar authorization code (+ PKCE verifier) dengan profil pengguna Google.
     *
     * @return array{google_id: string, email: string, name: string, avatar: ?string}
     */
    public function fetchUserFromCode(string $code, ?string $codeVerifier = null): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi cURL PHP tidak aktif di server ini.');
        }
        $tokenFields = [
            'code'          => $code,
            'client_id'     => (string) config('google.client_id'),
            'client_secret' => (string) config('google.client_secret'),
            'redirect_uri'  => $this->redirectUri(),
            'grant_type'    => 'authorization_code',
        ];
        if ($codeVerifier !== null && $codeVerifier !== '') {
            $tokenFields['code_verifier'] = $codeVerifier;
        }

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_POSTFIELDS     => http_build_query($tokenFields),
        ]);
        $tokenRaw = curl_exec($ch);
        $tokenStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $tokenData = is_string($tokenRaw) ? json_decode($tokenRaw, true) : null;
        if ($tokenStatus >= 400 || !is_array($tokenData) || empty($tokenData['access_token'])) {
            throw new RuntimeException('Gagal menukar kode otorisasi Google OAuth.');
        }

        $ch2 = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']],
        ]);
        $infoRaw = curl_exec($ch2);
        $infoStatus = (int) curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        curl_close($ch2);

        $info = is_string($infoRaw) ? json_decode($infoRaw, true) : null;
        if ($infoStatus >= 400 || !is_array($info) || empty($info['email']) || empty($info['sub'])) {
            throw new RuntimeException('Gagal mengambil data profil dari Google.');
        }

        if (($info['email_verified'] ?? false) !== true) {
            throw new RuntimeException('Email akun Google Anda belum terverifikasi. Gunakan akun Google dengan email terverifikasi.');
        }

        return [
            'google_id' => (string) $info['sub'],
            'email'     => strtolower(trim((string) $info['email'])),
            'name'      => trim((string) ($info['name'] ?? explode('@', (string) $info['email'])[0])),
            'avatar'    => isset($info['picture']) ? (string) $info['picture'] : null,
        ];
    }

    public function isAdminEmail(string $email): bool
    {
        $admins = (array) config('google.admin_emails', []);
        return in_array(strtolower(trim($email)), $admins, true);
    }
}
