<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\AuditService;
use Core\Request;
use Core\Session;
use Core\Validator;

final class SystemController
{
    public function audit(Request $request): string
    {
        $db = db();
        $event = trim((string) $request->query('event', ''));
        $where = '1=1';
        $params = [];
        if ($event !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $event);
            $where .= ' AND a.event LIKE ?';
            $params[] = "%{$escaped}%";
        }
        $logs = $db->fetchAll(
            "SELECT a.*, u.name AS actor_name, u.email AS actor_email
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE {$where} ORDER BY a.id DESC LIMIT 100",
            $params
        );

        return view('admin.audit', compact('logs', 'event'));
    }

    public function settings(Request $request): string
    {
        $settings = db()->fetchAll('SELECT * FROM settings ORDER BY id ASC');
        return view('admin.settings', compact('settings'));
    }

    public function updateSettings(Request $request): never
    {
        $v = new Validator($request->all(), [
            'platform_fee_percent'   => 'required|numeric|between:0,20',
            'retention_percent'      => 'required|numeric|between:0,10',
            'retention_days'         => 'required|integer|between:7,180',
            'invoice_due_days'       => 'required|integer|between:1,60',
            'reminder_days_before'   => 'required|integer|between:1,14',
            'booking_response_hours' => 'required|integer|between:12,168',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        if ((int) $data['reminder_days_before'] >= (int) $data['invoice_due_days']) {
            back('error', 'Hari pengingat jatuh tempo (reminder_days_before) harus lebih kecil dari masa jatuh tempo invoice (invoice_due_days).');
        }

        $db = db();
        $now = now_str();
        $types = [
            'platform_fee_percent'   => 'decimal',
            'retention_percent'      => 'decimal',
            'retention_days'         => 'integer',
            'invoice_due_days'       => 'integer',
            'reminder_days_before'   => 'integer',
            'booking_response_hours' => 'integer',
        ];
        $oldValues = [];
        $db->transaction(function () use ($db, $data, $types, $now, &$oldValues): void {
            foreach ($data as $key => $val) {
                $existing = $db->fetch('SELECT id, value FROM settings WHERE `key` = ? LIMIT 1', [$key]);
                if ($existing) {
                    $oldValues[$key] = $existing['value'];
                    $db->update('settings', ['value' => (string) $val, 'updated_at' => $now], 'id = ?', [(int) $existing['id']]);
                } else {
                    $oldValues[$key] = null;
                    $db->insert('settings', [
                        'key'        => $key,
                        'value'      => (string) $val,
                        'type'       => $types[$key] ?? 'string',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
        $db->clearSettingsCache();

        AuditService::record('settings.updated', 'App\\Models\\Setting', 0, $oldValues, $data, 'Admin memperbarui parameter kebijakan platform.');
        redirect(route('admin.settings.index'), 'success', 'Pengaturan kebijakan platform berhasil diperbarui.');
    }
}
