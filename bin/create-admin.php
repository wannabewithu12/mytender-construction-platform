<?php

declare(strict_types=1);

/**
 * CLI Provisioning Akun Super-Admin MyTender (khusus server produksi).
 * Penggunaan:
 *   php bin/create-admin.php --email=admin@domain.id --name="Admin MyTender" --password="SandiKuatMin12Karakter!"
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/core/Autoloader.php';
Core\Autoloader::register(BASE_PATH);
Core\Env::load(BASE_PATH . '/.env');
require_once BASE_PATH . '/core/Helpers.php';
date_default_timezone_set((string) config('app.timezone', 'Asia/Jakarta'));

$opts = getopt('', ['email:', 'name:', 'password::']);
$email = strtolower(trim((string) ($opts['email'] ?? '')));
$name = trim((string) ($opts['name'] ?? 'Administrator MyTender'));
$password = (string) ($opts['password'] ?? '');

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "[ERROR] Parameter --email wajib berupa alamat email yang valid.\n");
    exit(1);
}
if ($password === '') {
    fwrite(STDOUT, "Masukkan kata sandi Admin (min. 12 karakter): ");
    $password = trim((string) fgets(STDIN));
}
if (mb_strlen($password) < 12) {
    fwrite(STDERR, "[ERROR] Kata sandi Admin minimal 12 karakter untuk keamanan produksi.\n");
    exit(1);
}

$db = db();
$existing = $db->fetch('SELECT id, role FROM users WHERE email = ? LIMIT 1', [$email]);
if ($existing) {
    fwrite(STDERR, "[ERROR] Akun dengan email {$email} sudah terdaftar (ID={$existing['id']}, role={$existing['role']}).\n");
    exit(1);
}

$rounds = max(10, min(14, Core\Env::int('BCRYPT_ROUNDS', 12)));
$now = now_str();
$uid = $db->insert('users', [
    'name'                       => $name !== '' ? mb_substr($name, 0, 150) : 'Administrator MyTender',
    'email'                      => $email,
    'password'                   => password_hash($password, PASSWORD_BCRYPT, ['cost' => $rounds]),
    'role'                       => 'admin',
    'is_active'                  => 1,
    'wa_notification_enabled'    => 1,
    'email_notification_enabled' => 1,
    'email_verified_at'          => $now,
    'created_at'                 => $now,
    'updated_at'                 => $now,
]);

fwrite(STDOUT, "[OK] Akun Super-Admin berhasil dibuat (ID={$uid}, email={$email}).\n");
exit(0);
