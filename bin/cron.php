<?php

declare(strict_types=1);

/**
 * Tugas Pemeliharaan Terjadwal (Cron / Task Scheduler) MyTender PHP Native.
 * Disarankan dijalankan tiap 15 menit:
 *   *\/15 * * * * php /path/to/mytender/bin/cron.php >> /path/to/mytender/storage/logs/cron.log 2>&1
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
require_once BASE_PATH . '/routes/web.php';

use App\Services\NotificationService;
use Core\RateLimiter;

$logDir = BASE_PATH . '/storage/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
$lockHandle = @fopen($logDir . '/.cron.lock', 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fwrite(STDOUT, '[' . now_str() . "] Cron MyTender dilewati (eksekusi sebelumnya masih berjalan).\n");
    exit(0);
}

$db = db();
$now = now_str();
$notifier = new NotificationService();
$summary = [
    'overdue_invoices'  => 0,
    'invoice_reminders' => 0,
    'tenders_eval'      => 0,
    'tenders_failed'    => 0,
    'bookings_expired'  => 0,
    'cache_pruned'      => 0,
    'reset_pruned'      => 0,
    'log_rotated'       => 0,
    'logs_pruned'       => 0,
];

// 1. Transisi invoice unpaid melewati jatuh tempo -> overdue
$overdueRows = $db->fetchAll(
    "SELECT i.id, i.invoice_number, i.total_amount, i.due_date, c.client_id, p.title AS project_title
     FROM invoices i
     JOIN contracts c ON c.id = i.contract_id
     JOIN projects p ON p.id = c.project_id
     WHERE i.status = 'unpaid'
       AND i.due_date < CURDATE()
       AND c.status IN ('active', 'handover', 'retention')
       AND p.deleted_at IS NULL"
);
foreach ($overdueRows as $inv) {
    $affected = $db->query(
        "UPDATE invoices SET status = 'overdue', overdue_notified_at = COALESCE(overdue_notified_at, ?), updated_at = ? WHERE id = ? AND status = 'unpaid'",
        [$now, $now, (int) $inv['id']]
    )->rowCount();
    if ($affected === 1) {
        $summary['overdue_invoices']++;
        $notifier->notifyUserById(
            (int) $inv['client_id'],
            'invoice.overdue',
            "Tagihan Jatuh Tempo — {$inv['invoice_number']}",
            "Invoice {$inv['invoice_number']} sebesar " . rupiah($inv['total_amount']) . " untuk proyek {$inv['project_title']} telah melewati jatuh tempo (" . tgl((string) $inv['due_date']) . "). Segera selesaikan pembayaran ke Escrow.",
            'App\\Models\\Invoice',
            (int) $inv['id']
        );
    }
}

// 2. Pengingat pembayaran H-N (idempoten lewat kunci cache & kolom reminder_sent_at)
$reminderDays = max(1, (int) $db->setting('reminder_days_before', (int) config('mytender.reminder_days_before', 3)));
$upcomingRows = $db->fetchAll(
    "SELECT i.id, i.invoice_number, i.total_amount, i.due_date, c.client_id, p.title AS project_title
     FROM invoices i
     JOIN contracts c ON c.id = i.contract_id
     JOIN projects p ON p.id = c.project_id
     WHERE i.status = 'unpaid'
       AND i.due_date >= CURDATE()
       AND i.due_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
       AND c.status IN ('active', 'handover', 'retention')
       AND p.deleted_at IS NULL",
    [$reminderDays]
);
foreach ($upcomingRows as $inv) {
    $remKey = 'inv_rem:' . (int) $inv['id'] . ':' . (string) $inv['due_date'];
    $already = $db->fetch('SELECT `key` FROM `cache` WHERE `key` = ? AND `expiration` > ? LIMIT 1', [$remKey, time()]);
    if ($already) {
        continue;
    }
    $db->query(
        'INSERT INTO `cache` (`key`, `value`, `expiration`) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `expiration` = VALUES(`expiration`)',
        [$remKey, '1', time() + (($reminderDays + 2) * 86400)]
    );
    $db->update('invoices', ['reminder_sent_at' => $now, 'updated_at' => $now], 'id = ?', [(int) $inv['id']]);
    $summary['invoice_reminders']++;
    $notifier->notifyUserById(
        (int) $inv['client_id'],
        'invoice.reminder',
        "Pengingat Jatuh Tempo — {$inv['invoice_number']}",
        "Invoice {$inv['invoice_number']} (" . rupiah($inv['total_amount']) . ") untuk proyek {$inv['project_title']} akan jatuh tempo pada " . tgl((string) $inv['due_date']) . '.',
        'App\\Models\\Invoice',
        (int) $inv['id']
    );
}

// 3. Tutup tender melewati bid_deadline -> evaluation (jika ada bid) atau failed (0 bid)
$expiredTenders = $db->fetchAll(
    "SELECT t.id, t.tender_number, t.project_id, p.client_id, p.title AS project_title
     FROM tenders t
     JOIN projects p ON p.id = t.project_id
     WHERE t.status = 'published'
       AND t.bid_deadline <= NOW()
       AND p.deleted_at IS NULL"
);
foreach ($expiredTenders as $t) {
    $bidCnt = (int) $db->fetchValue(
        "SELECT COUNT(*) FROM bids WHERE tender_id = ? AND status IN ('submitted', 'shortlisted')",
        [(int) $t['id']],
        0
    );
    $newStatus = $bidCnt > 0 ? 'evaluation' : 'failed';
    $affected = $db->query(
        "UPDATE tenders SET status = ?, closed_at = COALESCE(closed_at, ?), bids_count = ?, updated_at = ? WHERE id = ? AND status = 'published'",
        [$newStatus, $now, $bidCnt, $now, (int) $t['id']]
    )->rowCount();
    if ($affected === 1) {
        if ($newStatus === 'evaluation') {
            $summary['tenders_eval']++;
            $notifier->notifyUserById(
                (int) $t['client_id'],
                'tender.evaluation',
                "Amplop Penawaran Terbuka — {$t['tender_number']}",
                "Batas waktu tender {$t['project_title']} telah berakhir dengan {$bidCnt} penawaran masuk. Silakan buka halaman Komparasi Penawaran untuk menetapkan pemenang.",
                'App\\Models\\Tender',
                (int) $t['id']
            );
        } else {
            $summary['tenders_failed']++;
            $db->query(
                "UPDATE projects SET status = 'cancelled', cancel_reason = COALESCE(cancel_reason, 'Tender berakhir tanpa penawaran kontraktor'), cancelled_at = COALESCE(cancelled_at, ?), updated_at = ? WHERE id = ? AND status = 'procurement'",
                [$now, $now, (int) $t['project_id']]
            );
            $notifier->notifyUserById(
                (int) $t['client_id'],
                'tender.failed',
                "Tender Berakhir Tanpa Penawaran — {$t['tender_number']}",
                "Batas waktu tender {$t['project_title']} telah berakhir tanpa penawaran kontraktor yang masuk.",
                'App\\Models\\Tender',
                (int) $t['id']
            );
        }
    }
}

// 4. Kedaluwarsakan Direct Booking melewati expires_at
$expiredBookings = $db->fetchAll(
    "SELECT b.id, b.booking_number, b.project_id, p.client_id, p.title AS project_title, cp.user_id AS contractor_user_id
     FROM bookings b
     JOIN projects p ON p.id = b.project_id
     JOIN contractor_profiles cp ON cp.id = b.contractor_profile_id
     WHERE b.status IN ('requested', 'survey_scheduled', 'surveyed')
       AND b.expires_at IS NOT NULL
       AND b.expires_at < NOW()
       AND p.deleted_at IS NULL"
);
foreach ($expiredBookings as $bk) {
    $affected = $db->query(
        "UPDATE bookings SET status = 'expired', updated_at = ? WHERE id = ? AND status IN ('requested', 'survey_scheduled', 'surveyed')",
        [$now, (int) $bk['id']]
    )->rowCount();
    if ($affected === 1) {
        $summary['bookings_expired']++;
        $db->query(
            "UPDATE site_visits SET status = 'cancelled', updated_at = ? WHERE booking_id = ? AND status IN ('proposed', 'confirmed', 'rescheduled')",
            [$now, (int) $bk['id']]
        );
        $db->query(
            "UPDATE projects SET status = 'cancelled', cancel_reason = COALESCE(cancel_reason, 'Direct Booking kedaluwarsa melewati batas respons'), cancelled_at = COALESCE(cancelled_at, ?), updated_at = ? WHERE id = ? AND status = 'procurement'",
            [$now, $now, (int) $bk['project_id']]
        );
        $notifier->notifyUserById(
            (int) $bk['client_id'],
            'booking.expired',
            "Direct Booking Kedaluwarsa — {$bk['booking_number']}",
            "Permintaan Direct Booking {$bk['booking_number']} ({$bk['project_title']}) melewati batas respons kontraktor dan berstatus kedaluwarsa.",
            'App\\Models\\Booking',
            (int) $bk['id']
        );
    }
}

// 5. Pembersihan baris kedaluwarsa di `cache` dan `password_reset_tokens` (> 24 jam)
$summary['cache_pruned'] = RateLimiter::pruneExpired();
$summary['reset_pruned'] = $db->query(
    'DELETE FROM password_reset_tokens WHERE created_at < ?',
    [now_str(-86400)]
)->rowCount();

// 6. Rotasi log lama (> 10 MB) dan pembersihan log harian > 30 hari
foreach (['mytender.log', 'cron.log'] as $rotName) {
    $rotFile = $logDir . '/' . $rotName;
    if (is_file($rotFile) && filesize($rotFile) > (10 * 1024 * 1024)) {
        $archive = $logDir . '/' . pathinfo($rotName, PATHINFO_FILENAME) . '-' . date('Ymd-His') . '.log';
        if (@rename($rotFile, $archive)) {
            $summary['log_rotated']++;
        }
    }
}
$cutoff = time() - (30 * 86400);
foreach (glob($logDir . '/mytender-*.log') ?: [] as $dailyLog) {
    if (is_file($dailyLog) && filemtime($dailyLog) < $cutoff && @unlink($dailyLog)) {
        $summary['logs_pruned']++;
    }
}

flock($lockHandle, LOCK_UN);
fclose($lockHandle);

fwrite(STDOUT, '[' . $now . '] Cron MyTender selesai: ' . json_encode($summary) . PHP_EOL);
exit(0);
