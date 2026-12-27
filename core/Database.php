<?php

declare(strict_types=1);

namespace Core;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Lapisan koneksi dan query basis data MySQL berbasis PDO PHP Native.
 * Seluruh query menggunakan prepared statement untuk mencegah SQL Injection.
 */
final class Database
{
    private static ?self $instance = null;
    private PDO $pdo;
    private int $txDepth = 0;
    /** @var array<string, mixed>|null */
    private ?array $settingsCache = null;

    private function __construct()
    {
        $cfg = config('db');
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $cfg['host'],
            (int) $cfg['port'],
            $cfg['database']
        );

        $this->pdo = new PDO($dsn, (string) $cfg['username'], (string) $cfg['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        $offset = date('P');
        if (preg_match('/^[+-]\d{2}:\d{2}$/', $offset) === 1) {
            $this->pdo->exec("SET time_zone = '{$offset}'");
        }
    }

    private static function assertIdent(string $name): string
    {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Identifier SQL tidak valid: {$name}");
        }
        return $name;
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * @param array<int|string, mixed> $params
     */
    public function fetchValue(string $sql, array $params = [], mixed $default = null): mixed
    {
        $val = $this->query($sql, $params)->fetchColumn();
        return $val === false ? $default : $val;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(string $table, array $data): int
    {
        if (empty($data)) {
            throw new \InvalidArgumentException('Data insert tidak boleh kosong.');
        }
        $safeTable = self::assertIdent($table);
        $cols = array_map(static fn (string $c): string => self::assertIdent($c), array_keys($data));
        $colSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $cols));
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $this->query("INSERT INTO `{$safeTable}` ({$colSql}) VALUES ({$placeholders})", array_values($data));
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int|string, mixed> $whereParams
     */
    public function update(string $table, array $data, string $whereSql, array $whereParams = []): int
    {
        if (empty($data)) {
            return 0;
        }
        $safeTable = self::assertIdent($table);
        $sets = [];
        $values = [];
        foreach ($data as $col => $val) {
            $safeCol = self::assertIdent((string) $col);
            $sets[] = "`{$safeCol}` = ?";
            $values[] = $val;
        }
        $sql = "UPDATE `{$safeTable}` SET " . implode(', ', $sets) . " WHERE {$whereSql}";
        return $this->query($sql, array_merge($values, array_values($whereParams)))->rowCount();
    }

    /**
     * @param array<int|string, mixed> $whereParams
     */
    public function delete(string $table, string $whereSql, array $whereParams = []): int
    {
        $safeTable = self::assertIdent($table);
        return $this->query("DELETE FROM `{$safeTable}` WHERE {$whereSql}", array_values($whereParams))->rowCount();
    }

    /**
     * Menjalankan operasi multi-tabel secara atomik (mendukung nested savepoint).
     */
    public function transaction(callable $callback): mixed
    {
        $isRoot = $this->txDepth === 0;
        if ($isRoot) {
            $this->pdo->beginTransaction();
        } else {
            $this->pdo->exec('SAVEPOINT sp_' . $this->txDepth);
        }
        $this->txDepth++;

        try {
            $result = $callback($this);
            $this->txDepth--;
            if ($isRoot) {
                $this->pdo->commit();
            } else {
                $this->pdo->exec('RELEASE SAVEPOINT sp_' . $this->txDepth);
            }
            return $result;
        } catch (Throwable $e) {
            $this->txDepth--;
            if ($isRoot) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } else {
                if ($this->pdo->inTransaction()) {
                    try {
                        $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_' . $this->txDepth);
                    } catch (Throwable) {
                    }
                }
            }
            throw $e;
        }
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        if ($this->settingsCache === null) {
            $this->settingsCache = [];
            try {
                foreach ($this->fetchAll('SELECT `key`, `value`, `type` FROM settings') as $row) {
                    $val = $row['value'];
                    $this->settingsCache[$row['key']] = match ($row['type']) {
                        'integer' => (int) $val,
                        'decimal' => (float) $val,
                        'boolean' => in_array(strtolower((string) $val), ['1', 'true'], true),
                        'json'    => json_decode((string) $val, true),
                        default   => $val,
                    };
                }
            } catch (Throwable) {
                // fallback ke default config
            }
        }
        return $this->settingsCache[$key] ?? $default;
    }

    public function clearSettingsCache(): void
    {
        $this->settingsCache = null;
    }
}
