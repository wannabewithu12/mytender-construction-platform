<?php

declare(strict_types=1);

namespace Core;

/**
 * Rate Limiter lintas-proses berbasis tabel `cache` (anti brute-force, spraying, & flood).
 */
final class RateLimiter
{
    public static function bucketKey(string $scope, string $identifier): string
    {
        return 'rl:' . preg_replace('/[^a-z0-9_:-]/i', '_', $scope) . ':' . hash('sha256', strtolower($identifier));
    }

    public static function tooManyAttempts(string $bucketKey, int $maxAttempts): bool
    {
        $row = self::fetchActive($bucketKey);
        if (!$row) {
            return false;
        }
        return ((int) $row['value']) >= $maxAttempts;
    }

    public static function availableIn(string $bucketKey): int
    {
        $row = self::fetchActive($bucketKey);
        if (!$row) {
            return 0;
        }
        return max(1, ((int) $row['expiration']) - time());
    }

    public static function hit(string $bucketKey, int $decaySeconds): int
    {
        $db = Database::getInstance();
        $now = time();
        $newExp = $now + max(1, $decaySeconds);

        try {
            $db->query(
                'INSERT INTO `cache` (`key`, `value`, `expiration`) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    `value` = IF(`expiration` <= ?, 1, CAST(`value` AS UNSIGNED) + 1),
                    `expiration` = IF(`expiration` <= ?, ?, `expiration`)',
                [$bucketKey, '1', $newExp, $now, $now, $newExp]
            );
            // Pembersihan probabilistik baris kedaluwarsa (~2% panggilan)
            if (random_int(1, 50) === 1) {
                self::pruneExpired();
            }
            $row = self::fetchActive($bucketKey);
            return $row ? (int) $row['value'] : 1;
        } catch (\Throwable $e) {
            log_app('warning', 'RateLimiter hit gagal: ' . $e->getMessage());
            return 1;
        }
    }

    /**
     * Cek apakah kuota terlampaui; bila belum, catat 1 hit dan kembalikan true (diizinkan).
     * Mengembalikan false jika kuota sudah habis.
     */
    public static function allow(string $bucketKey, int $maxAttempts, int $decaySeconds): bool
    {
        if (self::tooManyAttempts($bucketKey, $maxAttempts)) {
            return false;
        }
        $hits = self::hit($bucketKey, $decaySeconds);
        return $hits <= $maxAttempts;
    }

    public static function clear(string $bucketKey): void
    {
        try {
            Database::getInstance()->delete('cache', '`key` = ?', [$bucketKey]);
        } catch (\Throwable) {
        }
    }

    public static function pruneExpired(): int
    {
        try {
            $stmt = Database::getInstance()->query('DELETE FROM `cache` WHERE `expiration` < ?', [time()]);
            return $stmt->rowCount();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function fetchActive(string $bucketKey): ?array
    {
        try {
            return Database::getInstance()->fetch(
                'SELECT `value`, `expiration` FROM `cache` WHERE `key` = ? AND `expiration` > ? LIMIT 1',
                [$bucketKey, time()]
            );
        } catch (\Throwable) {
            return null;
        }
    }
}
