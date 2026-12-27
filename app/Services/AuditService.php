<?php

declare(strict_types=1);

namespace App\Services;

use Core\Auth;
use Core\Request;

final class AuditService
{
    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public static function record(
        string $event,
        string $auditableType,
        int $auditableId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        ?int $actorUserId = null,
        ?string $actorRole = null
    ): void {
        $user = Auth::user();
        $req = Request::current();
        try {
            db()->insert('audit_logs', [
                'user_id'        => $actorUserId ?? ($user ? (int) $user['id'] : null),
                'user_role'      => $actorRole ?? ($user ? (string) $user['role'] : null),
                'event'          => $event,
                'auditable_type' => $auditableType,
                'auditable_id'   => $auditableId,
                'old_values'     => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                'new_values'     => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                'description'    => $description !== null ? mb_substr($description, 0, 255) : null,
                'ip_address'     => substr($req->ip(), 0, 45),
                'user_agent'     => mb_substr($req->userAgent(), 0, 255),
                'created_at'     => now_str(),
            ]);
        } catch (\Throwable $e) {
            log_app('warning', 'Audit log gagal dicatat: ' . $e->getMessage());
        }
    }
}
