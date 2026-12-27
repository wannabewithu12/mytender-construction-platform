<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Terjemahan HTML server-side tanpa delay menggunakan cache kamus JSON lokal
 * pada storage/app/private/translations/{locale}.json + aturan pola dinamis
 * (angka, tanggal Indonesia, termin, pemisah titik tengah, label:value, dan atribut UI).
 */
final class AutoTranslateService
{
    /** @var array<string, array<string, string>> */
    private static array $dicts = [];
    /** @var array<string, array<string, string>> */
    private static array $lowerDicts = [];
    /** @var array<string, array<string, string>> */
    private static array $memo = [];

    private const MONTHS_ID = [
        'Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'Mei' => 5, 'Jun' => 6,
        'Jul' => 7, 'Agu' => 8, 'Sep' => 9, 'Okt' => 10, 'Nov' => 11, 'Des' => 12,
    ];
    private const MONTHS_EN = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
        7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
    ];

    public function translateHtml(string $html, string $targetLocale): string
    {
        if ($targetLocale === 'id' || !in_array($targetLocale, ['en', 'ja', 'zh'], true)) {
            return $html;
        }

        $dict = $this->loadDictionary($targetLocale);
        if (empty($dict)) {
            return $html;
        }

        // Nonce kriptografis acak per-eksekusi agar input user tidak bertabrakan dengan placeholder
        $nonce = bin2hex(random_bytes(16));
        while (str_contains($html, $nonce)) {
            $nonce = bin2hex(random_bytes(16));
        }

        // Lindungi blok <script>, <style>, <textarea>, <pre>, <code>, elemen data-no-translate, dan komentar HTML
        $protected = [];
        $masked = preg_replace_callback(
            '/<!--[\s\S]*?-->|<(script|style|textarea|pre|code)\b[^>]*>[\s\S]*?<\/\1>|<select\b[^>]*data-no-translate[^>]*>[\s\S]*?<\/select>/i',
            static function (array $m) use (&$protected, $nonce): string {
                $key = '__MT_PROT_' . $nonce . '_' . count($protected) . '__';
                $protected[$key] = $m[0];
                return $key;
            },
            $html
        ) ?? $html;

        // 1. Terjemahkan atribut UI (placeholder, title, aria-label, data-confirm)
        $translated = preg_replace_callback(
            '/\b(placeholder|title|aria-label|data-confirm)="([^"]+)"/i',
            function (array $m) use ($targetLocale): string {
                $decoded = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $res = $this->translateText($decoded, $targetLocale);
                if ($res === $decoded) {
                    return $m[0];
                }
                return $m[1] . '="' . htmlspecialchars($res, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            },
            $masked
        ) ?? $masked;

        // 2. Terjemahkan text node di antara tag HTML (termasuk <title>)
        $translated = preg_replace_callback('/>([^<]+)</', function (array $m) use ($targetLocale): string {
            $raw = $m[1];
            if (trim($raw) === '' || str_contains($raw, '__MT_PROT_')) {
                return $m[0];
            }
            $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $res = $this->translateText($decoded, $targetLocale);
            if ($res === $decoded) {
                return $m[0];
            }
            return '>' . htmlspecialchars($res, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<';
        }, $translated) ?? $translated;

        if (!empty($protected)) {
            $translated = strtr($translated, $protected);
        }
        return $translated;
    }

    public function translateText(string $rawText, string $loc): string
    {
        if (isset(self::$memo[$loc][$rawText])) {
            return self::$memo[$loc][$rawText];
        }

        preg_match('/^\s*/u', $rawText, $leadM);
        preg_match('/\s*$/u', $rawText, $trailM);
        $lead = $leadM[0] ?? '';
        $trail = $trailM[0] ?? '';
        $clean = trim((string) preg_replace('/\s+/u', ' ', $rawText));

        if ($clean === '' || $this->isProtected($clean)) {
            return self::$memo[$loc][$rawText] = $rawText;
        }

        $translated = $this->translateCore($clean, $loc);
        $out = ($translated === $clean) ? $rawText : ($lead . $translated . $trail);
        return self::$memo[$loc][$rawText] = $out;
    }

    private function isProtected(string $s): bool
    {
        if (mb_strlen($s) < 2 || $s === 'MyTender') {
            return true;
        }
        if (preg_match('/^(?:PRJ|SPK|INV|TND|BID|DSB|ESC|BKG|BAST|ADD|DSP|TRF|MYT)[-\/][A-Z0-9\/-]+$/i', $s) === 1) {
            return true;
        }
        if (preg_match('/^(?:https?:\/\/|mailto:|[\d\s.,:%+\-–—\/→←·()•Rp$€¥]+$|[^\s@]+@[^\s@]+\.[^\s@]+$)/u', $s) === 1) {
            return true;
        }
        return false;
    }

    private function lookupExact(string $core, string $loc): ?string
    {
        $dict = $this->loadDictionary($loc);
        if (isset($dict[$core])) {
            return $dict[$core];
        }
        $low = mb_strtolower($core, 'UTF-8');
        return self::$lowerDicts[$loc][$low] ?? null;
    }

    private function translateCore(string $core, string $loc): string
    {
        if ($core === '' || $this->isProtected($core)) {
            return $core;
        }

        $hit = $this->lookupExact($core, $loc);
        if ($hit !== null) {
            return $hit;
        }

        // Pisahkan simbol dekorasi di tepi (+ , ↑ , →, *, :)
        $pre = '';
        $suf = '';
        $stripped = $core;
        if (preg_match('/^([+↑↓←→•·\s]+)(.+)$/u', $stripped, $mp) === 1 && trim($mp[1]) !== '') {
            $pre = $mp[1];
            $stripped = trim($mp[2]);
        }
        if (preg_match('/^(.+?)(\s*(?:→|←|\*|:|\.\.\.))$/u', $stripped, $ms) === 1 && trim($ms[1]) !== '') {
            $suf = $ms[2];
            $stripped = trim($ms[1]);
        }
        if ($pre !== '' || $suf !== '') {
            $dh = $this->lookupExact($stripped, $loc);
            if ($dh !== null) {
                return $pre . $dh . $suf;
            }
            if ($pre !== '' && $stripped !== $core) {
                $rec = $this->translateCore($stripped, $loc);
                if ($rec !== $stripped) {
                    return $pre . $rec . $suf;
                }
            }
        }

        // Tab bernomor Project Room: "1. Milestone & SPK", "2. Log Progres (2)"
        if (preg_match('/^(\d+\.\s+)(.+?)(?:\s*\((\d+)\))?$/u', $core, $m) === 1) {
            $th = $this->lookupExact(trim($m[2]), $loc);
            if ($th !== null) {
                return $m[1] . $th . (isset($m[3]) ? ' (' . $m[3] . ')' : '');
            }
        }

        // Label dengan hitungan dalam kurung: "Komparasi (3)"
        if (preg_match('/^(.+?)\s*\((\d+)\)$/u', $core, $m) === 1) {
            $lh = $this->lookupExact(trim($m[1]), $loc);
            if ($lh !== null) {
                return $lh . ' (' . $m[2] . ')';
            }
        }

        // Detail (N Bid)
        if (preg_match('/^Detail\s*\((\d+)\s*Bid\)$/i', $core, $m) === 1) {
            return match ($loc) {
                'en' => "Details ({$m[1]} Bids)",
                'ja' => "詳細 ({$m[1]}件)",
                default => "详情 ({$m[1]} 份报价)",
            };
        }

        // Pemisah titik tengah " · "
        if (str_contains($core, ' · ')) {
            $parts = explode(' · ', $core);
            $changed = false;
            $out = [];
            foreach ($parts as $part) {
                $pTrim = trim($part);
                $tp = $this->translateCore($pTrim, $loc);
                if ($tp !== $pTrim) {
                    $changed = true;
                }
                $out[] = $tp;
            }
            if ($changed) {
                return implode(' · ', $out);
            }
        }

        // Label: Value
        if (preg_match('/^([^:]{2,45}):\s*(.+)$/u', $core, $m) === 1) {
            $kPart = trim($m[1]);
            $vPart = trim($m[2]);
            $kTr = $this->lookupExact($kPart, $loc) ?? $this->lookupExact($kPart . ':', $loc);
            if ($kTr !== null) {
                $kTr = (string) preg_replace('/[:：]\s*$/u', '', $kTr);
                $vTr = $this->translateCore($vPart, $loc);
                $sep = ($loc === 'ja' || $loc === 'zh') ? '：' : ': ';
                return $kTr . $sep . $vTr;
            }
        }

        // Judul dengan em-dash: "Dashboard Klien — MyTender"
        if (preg_match('/^(.+?)\s+—\s+(.+)$/u', $core, $m) === 1) {
            $lTr = $this->translateCore(trim($m[1]), $loc);
            $rRaw = trim($m[2]);
            $rTr = $rRaw === 'MyTender' ? 'MyTender' : $this->translateCore($rRaw, $loc);
            if ($lTr !== trim($m[1]) || $rTr !== $rRaw) {
                return $lTr . ' — ' . $rTr;
            }
        }

        // Nama Termin: "Termin 1 — Uang Muka (DP 30%)"
        if (preg_match('/^Termin\s+(\d+)\s*[—–-]\s*(.+)$/iu', $core, $m) === 1) {
            $rest = $m[2];
            if ($loc === 'en') {
                $rest = (string) preg_replace(
                    ['/Uang Muka/i', '/Pondasi/i', '/Struktur/i', '/Dinding/i', '/Atap/i', '/Lantai\s*(\d+)/i', '/Progres/i', '/Persiapan/i', '/Arsitektur/i', '/Serah Terima/i', '/Pelunasan/i'],
                    ['Down Payment', 'Foundation', 'Structure', 'Walls', 'Roofing', 'Floor $1', 'Progress', 'Preparation', 'Architecture', 'Handover', 'Final Payment'],
                    $rest
                );
                return "Milestone {$m[1]} — {$rest}";
            }
            if ($loc === 'ja') {
                $rest = (string) preg_replace(
                    ['/Uang Muka/i', '/Progres/i', '/Struktur/i', '/Serah Terima/i', '/Pelunasan/i', '/Finishing/i'],
                    ['前払金', '進捗', '構造', '引渡し', '残金決済', '仕上げ'],
                    $rest
                );
                return "出来高 {$m[1]} — {$rest}";
            }
            $rest = (string) preg_replace(
                ['/Uang Muka/i', '/Progres/i', '/Struktur/i', '/Serah Terima/i', '/Pelunasan/i', '/Finishing/i'],
                ['预付款', '进度', '主体结构', '竣工验收', '尾款结算', '装饰装修'],
                $rest
            );
            return "阶段 {$m[1]} — {$rest}";
        }

        // Tahap #N
        if (preg_match('/^Tahap\s*#(\d+)$/i', $core, $m) === 1) {
            return match ($loc) {
                'en' => "Stage #{$m[1]}",
                'ja' => "段階 #{$m[1]}",
                default => "阶段 #{$m[1]}",
            };
        }

        // Tanggal Indonesia: "24 Des 2026"
        if (preg_match('/^(\d{1,2})\s+(Jan|Feb|Mar|Apr|Mei|Jun|Jul|Agu|Sep|Okt|Nov|Des)\s+(\d{4})(.*)$/u', $core, $m) === 1) {
            $mNum = self::MONTHS_ID[$m[2]] ?? null;
            if ($mNum !== null) {
                if ($loc === 'en') {
                    return $m[1] . ' ' . self::MONTHS_EN[$mNum] . ' ' . $m[3] . $m[4];
                }
                return $m[3] . '年' . $mNum . '月' . ((int) $m[1]) . '日' . $m[4];
            }
        }

        // Pola dinamis angka & frasa
        $locIdx = $loc === 'en' ? 1 : ($loc === 'ja' ? 2 : 3);
        $patterns = [
            ['/^(\d+)\s+tender aktif$/i', '$1 active tenders', '進行中入札 $1件', '$1 个活跃招标'],
            ['/^(\d+)\s+invoice belum lunas$/i', '$1 unpaid invoices', '未払い請求書 $1件', '$1 张未付发票'],
            ['/^(\d+)\s+penawaran(?:\s+masuk)?$/i', '$1 bids', '入札 $1件', '$1 份报价'],
            ['/^(\d+)\s+penawaran RAB$/i', '$1 BOQ bids', '見積入札 $1件', '$1 份预算报价'],
            ['/^(\d+)\s+proyek selesai$/i', '$1 completed projects', '完了案件 $1件', '已完成 $1 个项目'],
            ['/^(\d+)\s+proyek$/i', '$1 projects', '$1件の案件', '$1 个项目'],
            ['/^(\d+)\s+kontrak$/i', '$1 contracts', '$1件の契約', '$1 份合同'],
            ['/^(\d+)\s+Tender$/i', '$1 Tenders', '$1件の入札', '$1 个招标'],
            ['/^(\d+)\s+SPK$/i', '$1 SPK', '$1件の契約', '$1 份合同'],
            ['/^(\d+)\s+Verified$/i', '$1 Verified', '認証済 $1社', '$1 家认证'],
            ['/^(\d+)\s+tunggu verifikasi$/i', '$1 awaiting verification', '審査待ち $1件', '$1 待审核'],
            ['/^(\d+)\s+arsip Vault$/i', '$1 Vault files', 'Vault書類 $1件', '$1 份文件库归档'],
            ['/^(\d+)\s+dokumen(?: legal)?$/i', '$1 documents', '書類 $1件', '$1 份文件'],
            ['/^(\d+)\s+portofolio$/i', '$1 portfolios', '施工実績 $1件', '$1 个案例'],
            ['/^(\d+)\s+layanan$/i', '$1 services', 'サービス $1件', '$1 项服务'],
            ['/^(\d+)\s+ulasan$/i', '$1 reviews', 'レビュー $1件', '$1 条评价'],
            ['/^(\d+)\s+Pertanyaan$/i', '$1 Questions', '質問 $1件', '$1 个问题'],
            ['/^(\d+)\s+foto$/i', '$1 photos', '写真 $1枚', '$1 张照片'],
            ['/^(\d+)\s+hari(?:\s+kalender)?$/i', '$1 days', '$1日間', '$1 天'],
            ['/^(\d+)\s+Hari$/i', '$1 Days', '$1日間', '$1 天'],
            ['/^(\d+)\s+lantai$/i', '$1 floors', '$1階建て', '$1 层'],
            ['/^(\d+)\s+Lantai$/i', '$1 Floors', '$1階建て', '$1 层'],
            ['/^(\d+)\s+jam$/i', '$1 hours', '$1時間', '$1 小时'],
            ['/^(\d+)\s+menit lalu$/i', '$1 min ago', '$1分前', '$1 分钟前'],
            ['/^(\d+)\s+jam lalu$/i', '$1 hr ago', '$1時間前', '$1 小时前'],
            ['/^(\d+)\s+hari lalu$/i', '$1 days ago', '$1日前', '$1 天前'],
            ['/^(\d+)\s+detik$/i', '$1 seconds', '$1秒', '$1 秒'],
            ['/^Hemat\s+(.+)$/i', 'Save $1', '$1 節約', '节省 $1'],
            ['/^Di atas pagu\s+(.+)$/i', 'Above budget $1', '予算超過 $1', '超出预算 $1'],
            ['/^Ditandatangani\s+(.+)$/i', 'Signed $1', '署名済 $1', '已签署 $1'],
            ['/^Fee\s+([\d.,]+%)$/i', 'Fee $1', '手数料 $1', '服务费 $1'],
            ['/^Retensi\s+([\d.,]+%)$/i', 'Retention $1', '留保金 $1', '质保金 $1'],
            ['/^Estimasi Total Anggaran \(termasuk kontingensi\s+([\d.,]+%)\)$/i', 'Total Estimated Budget (incl. $1 contingency)', '総見積予算（予備費 $1 含む）', '预算总估算（含 $1 不可预见费）'],
            ['/^(\d+)\s+klien\s*·\s*(\d+)\s+kontraktor$/u', '$1 clients · $2 contractors', '発注者 $1名 · 施工業者 $2社', '$1 位业主 · $2 家承包商'],
            ['/^(\d+)\s+siap cair$/i', '$1 ready to disburse', '出金可能 $1件', '$1 笔待放款'],
        ];
        foreach ($patterns as $pat) {
            if (preg_match($pat[0], $core) === 1) {
                return (string) preg_replace($pat[0], $pat[$locIdx], $core);
            }
        }

        $statusUpper = [
            'ACTIVE'            => ['Active', '有効', '进行中'],
            'PENDING_SIGNATURE' => ['Awaiting Signature', '署名待ち', '待签署'],
            'HANDOVER'          => ['Handover', '引渡し', '验收中'],
            'RETENTION'         => ['Retention', '瑕疵保証期間', '质保期'],
            'COMPLETED'         => ['Completed', '完了', '已完成'],
            'SUSPENDED'         => ['Suspended', '一時停止', '已暂停'],
            'TERMINATED'        => ['Terminated', '解除', '已终止'],
            'DOWN_PAYMENT'      => ['Down Payment', '前払金', '预付款'],
            'PROGRESS'          => ['Progress', '出来高', '进度款'],
        ];
        if (isset($statusUpper[$core])) {
            return $statusUpper[$core][$locIdx - 1];
        }

        return $core;
    }

    /**
     * @return array<string, string>
     */
    private function loadDictionary(string $locale): array
    {
        if (isset(self::$dicts[$locale])) {
            return self::$dicts[$locale];
        }
        $file = $this->dictFile($locale);
        if (!is_file($file)) {
            self::$lowerDicts[$locale] = [];
            return self::$dicts[$locale] = [];
        }
        $raw = @file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $dict = is_array($decoded) ? $decoded : [];
        $lower = [];
        foreach ($dict as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $lk = mb_strtolower($k, 'UTF-8');
                if (!isset($lower[$lk])) {
                    $lower[$lk] = $v;
                }
            }
        }
        self::$lowerDicts[$locale] = $lower;
        return self::$dicts[$locale] = $dict;
    }

    private function dictFile(string $locale): string
    {
        return BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app'
            . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'translations'
            . DIRECTORY_SEPARATOR . $locale . '.json';
    }
}
