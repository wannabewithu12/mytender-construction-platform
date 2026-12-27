<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use Core\Request;

final class HealthController
{
    public function index(Request $request): never
    {
        json_response([
            'status'  => 'ok',
            'app'     => config('app.name'),
            'runtime' => 'PHP Native',
            'time'    => now_str(),
        ]);
    }

    public function ready(Request $request): never
    {
        $dbOk = false;
        try {
            db()->fetchValue('SELECT 1');
            $dbOk = true;
        } catch (\Throwable) {
        }

        $checkDirWritable = static function (string $dir): bool {
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            if (!is_dir($dir)) {
                return false;
            }
            if (is_writable($dir)) {
                return true;
            }
            // Fallback Windows/OneDrive di mana is_writable() pada direktori dapat false-negative
            $probe = $dir . DIRECTORY_SEPARATOR . '.writable_check';
            $fh = @fopen($probe, 'c');
            if ($fh !== false) {
                fclose($fh);
                @unlink($probe);
                return true;
            }
            return false;
        };

        $logsOk = $checkDirWritable(BASE_PATH . '/storage/logs');
        $privOk = $checkDirWritable(BASE_PATH . '/storage/app/private');
        $pubOk = $checkDirWritable(BASE_PATH . '/storage/app/public');
        $storageOk = $logsOk && $privOk && $pubOk;

        $requiredExt = ['pdo_mysql', 'fileinfo', 'gd', 'curl', 'mbstring'];
        $missingExt = [];
        foreach ($requiredExt as $ext) {
            if (!extension_loaded($ext)) {
                $missingExt[] = $ext;
            }
        }
        $extOk = empty($missingExt);

        $ok = $dbOk && $storageOk && $extOk;
        json_response([
            'status'  => $ok ? 'ready' : 'degraded',
            'checks'  => [
                'database'        => $dbOk ? 'ok' : 'fail',
                'storage'         => $storageOk ? 'ok' : 'fail',
                'storage_logs'    => $logsOk ? 'ok' : 'fail',
                'storage_private' => $privOk ? 'ok' : 'fail',
                'storage_public'  => $pubOk ? 'ok' : 'fail',
                'extensions'      => $extOk ? 'ok' : ('missing: ' . implode(', ', $missingExt)),
            ],
            'runtime' => 'PHP Native',
        ], $ok ? 200 : 503);
    }
}
