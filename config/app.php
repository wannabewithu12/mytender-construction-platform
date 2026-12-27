<?php

declare(strict_types=1);

use Core\Env;

return [
    'app' => [
        'name'            => (string) Env::get('APP_NAME', 'MyTender'),
        'env'             => (string) Env::get('APP_ENV', 'local'),
        'debug'           => Env::bool('APP_DEBUG', false),
        'url'             => rtrim((string) Env::get('APP_URL', 'http://127.0.0.1:8000'), '/'),
        'timezone'        => (string) Env::get('APP_TIMEZONE', 'Asia/Jakarta'),
        'locale'          => (string) Env::get('APP_LOCALE', 'id'),
        'fallback_locale' => (string) Env::get('APP_FALLBACK_LOCALE', 'id'),
        'supported_locales' => ['id', 'en', 'ja', 'zh'],
    ],
    'db' => [
        'connection' => (string) Env::get('DB_CONNECTION', 'mysql'),
        'host'       => (string) Env::get('DB_HOST', '127.0.0.1'),
        'port'       => Env::int('DB_PORT', 3306),
        'database'   => (string) Env::get('DB_DATABASE', 'mytender'),
        'username'   => (string) Env::get('DB_USERNAME', 'root'),
        'password'   => (string) Env::get('DB_PASSWORD', ''),
    ],
    'session' => [
        'lifetime'                   => Env::int('SESSION_LIFETIME', 30),
        'expire_on_close'            => Env::bool('SESSION_EXPIRE_ON_CLOSE', true),
        'idle_timeout_minutes'       => Env::int('SESSION_IDLE_TIMEOUT_MINUTES', 30),
        'admin_idle_timeout_minutes' => Env::int('SESSION_ADMIN_IDLE_TIMEOUT_MINUTES', 15),
    ],
    'midtrans' => [
        'is_production'    => $mtProd = Env::bool('MIDTRANS_IS_PRODUCTION', false),
        'allow_simulation' => Env::bool('MIDTRANS_ALLOW_SIMULATION', false),
        'merchant_id'   => (string) Env::get('MIDTRANS_MERCHANT_ID', ''),
        'client_key'    => (string) Env::get('MIDTRANS_CLIENT_KEY', ''),
        'server_key'    => (string) Env::get('MIDTRANS_SERVER_KEY', ''),
        'snap_url'      => (string) Env::get(
            'MIDTRANS_SNAP_URL',
            $mtProd
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions'
        ),
        'api_url'       => (string) Env::get(
            'MIDTRANS_API_URL',
            $mtProd
                ? 'https://api.midtrans.com/v2'
                : 'https://api.sandbox.midtrans.com/v2'
        ),
        'is_sanitized'  => Env::bool('MIDTRANS_IS_SANITIZED', true),
        'is_3ds'        => Env::bool('MIDTRANS_IS_3DS', true),
    ],
    'google' => [
        'client_id'             => (string) Env::get('GOOGLE_CLIENT_ID', ''),
        'client_secret'         => (string) Env::get('GOOGLE_CLIENT_SECRET', ''),
        'redirect'              => (string) Env::get('GOOGLE_REDIRECT_URI', ''),
        'allow_admin_autopromote' => Env::bool('GOOGLE_ALLOW_ADMIN_AUTOPROMOTE', false),
        'admin_emails'          => array_values(array_filter(array_map(
            static fn (string $e): string => strtolower(trim($e)),
            explode(',', (string) Env::get('GOOGLE_ADMIN_EMAILS', ''))
        ))),
    ],
    'mail' => [
        'mailer'       => (string) Env::get('MAIL_MAILER', 'log'),
        'from_address' => (string) Env::get('MAIL_FROM_ADDRESS', 'noreply@mytender.id'),
        'from_name'    => (string) Env::get('MAIL_FROM_NAME', 'MyTender'),
        'provider'     => (string) Env::get('EMAIL_BLAST_PROVIDER', 'brevo'),
        'brevo_key'    => (string) Env::get('BREVO_API_KEY', ''),
        'brevo_url'    => (string) Env::get('BREVO_API_URL', 'https://api.brevo.com/v3'),
        'resend_key'   => (string) Env::get('RESEND_API_KEY', ''),
        'resend_url'   => (string) Env::get('RESEND_API_URL', 'https://api.resend.com'),
    ],
    'fonnte' => [
        'enabled'      => Env::bool('FONNTE_ENABLED', false),
        'token'        => (string) Env::get('FONNTE_API_TOKEN', ''),
        'url'          => (string) Env::get('FONNTE_API_URL', 'https://api.fonnte.com/send'),
        'country_code' => (string) Env::get('FONNTE_COUNTRY_CODE', '62'),
    ],
    'map' => [
        'default_lat' => Env::float('MAP_DEFAULT_LAT', -6.9174639),
        'default_lng' => Env::float('MAP_DEFAULT_LNG', 107.6191228),
        'default_zoom'=> Env::int('MAP_DEFAULT_ZOOM', 12),
        'tile_url'    => (string) Env::get('MAP_TILE_URL', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'),
    ],
    'mytender' => [
        'retention_percent'      => Env::float('MYTENDER_RETENTION_PERCENT', 5.00),
        'retention_days'         => Env::int('MYTENDER_RETENTION_DAYS', 30),
        'platform_fee_percent'   => Env::float('MYTENDER_PLATFORM_FEE_PERCENT', 2.50),
        'invoice_due_days'       => Env::int('MYTENDER_INVOICE_DUE_DAYS', 7),
        'reminder_days_before'   => Env::int('MYTENDER_REMINDER_DAYS_BEFORE', 3),
        'booking_response_hours' => Env::int('MYTENDER_BOOKING_RESPONSE_HOURS', 72),
    ],
];
