<?php

declare(strict_types=1);

namespace Core;

/**
 * Validator input server-side PHP Native.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $validated = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|array<int, string>> $rules
     */
    public function __construct(array $data, array $rules)
    {
        $db = null;
        $preserveWhitespaceFields = ['password', 'password_confirmation', 'current_password'];

        foreach ($rules as $field => $ruleDef) {
            $ruleList = is_array($ruleDef) ? $ruleDef : explode('|', $ruleDef);
            $val = $data[$field] ?? null;
            if (is_string($val) && !in_array($field, $preserveWhitespaceFields, true)) {
                $val = trim($val);
            }

            $isNullable = in_array('nullable', $ruleList, true);
            $isEmpty = ($val === null || $val === '' || (is_array($val) && count($val) === 0));

            if ($isEmpty && $isNullable && !in_array('required', $ruleList, true)) {
                $this->validated[$field] = null;
                continue;
            }

            $isNumericField = in_array('numeric', $ruleList, true) || in_array('integer', $ruleList, true);
            $label = self::labelFor($field);

            foreach ($ruleList as $rule) {
                if ($rule === 'nullable' || $rule === '') {
                    continue;
                }
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

                if ($name === 'required') {
                    if ($isEmpty) {
                        $this->addError($field, "{$label} wajib diisi.");
                        break;
                    }
                    continue;
                }

                // Tolak input array pada rule skalar agar tidak memicu Array to string conversion
                if (is_array($val)) {
                    $this->addError($field, "Format {$label} tidak valid.");
                    break;
                }

                if ($name === 'string') {
                    if (!is_string($val) && !is_numeric($val)) {
                        $this->addError($field, "{$label} harus berupa teks.");
                        break;
                    }
                } elseif ($name === 'email') {
                    if (!filter_var((string) $val, FILTER_VALIDATE_EMAIL)) {
                        $this->addError($field, "Format email pada {$label} tidak valid.");
                        break;
                    }
                } elseif ($name === 'phone_id') {
                    $normalizedPhone = preg_replace('/[\s\-()]+/', '', (string) $val);
                    if (!is_string($normalizedPhone) || !preg_match('/^(\+?62|0)[0-9]{8,14}$/', $normalizedPhone)) {
                        $this->addError($field, "Format {$label} tidak valid (gunakan awalan 08 atau 628, 9–15 digit).");
                        break;
                    }
                } elseif ($name === 'url') {
                    $urlStr = (string) $val;
                    $scheme = strtolower((string) parse_url($urlStr, PHP_URL_SCHEME));
                    $host = (string) parse_url($urlStr, PHP_URL_HOST);
                    if (
                        filter_var($urlStr, FILTER_VALIDATE_URL) === false
                        || !in_array($scheme, ['http', 'https'], true)
                        || $host === ''
                    ) {
                        $this->addError($field, "{$label} harus diawali http:// atau https:// yang valid.");
                        break;
                    }
                } elseif ($name === 'numeric') {
                    if (!is_numeric($val) || !is_finite((float) $val)) {
                        $this->addError($field, "{$label} harus berupa angka yang valid.");
                        break;
                    }
                } elseif ($name === 'integer') {
                    if (filter_var($val, FILTER_VALIDATE_INT) === false) {
                        $this->addError($field, "{$label} harus berupa bilangan bulat.");
                        break;
                    }
                } elseif ($name === 'min' && $param !== null) {
                    if ($isNumericField) {
                        if ((float) $val < (float) $param) {
                            $this->addError($field, "{$label} minimal " . number_format((float) $param, 0, ',', '.') . '.');
                            break;
                        }
                    } else {
                        if (mb_strlen((string) $val) < (int) $param) {
                            $this->addError($field, "Panjang {$label} minimal {$param} karakter.");
                            break;
                        }
                    }
                } elseif ($name === 'max' && $param !== null) {
                    if ($isNumericField) {
                        if ((float) $val > (float) $param) {
                            $this->addError($field, "{$label} maksimal " . number_format((float) $param, 0, ',', '.') . '.');
                            break;
                        }
                    } else {
                        if (mb_strlen((string) $val) > (int) $param) {
                            $this->addError($field, "Panjang {$label} maksimal {$param} karakter.");
                            break;
                        }
                    }
                } elseif ($name === 'between' && $param !== null) {
                    [$lo, $hi] = array_map('floatval', explode(',', $param));
                    $num = (float) $val;
                    if ($num < $lo || $num > $hi) {
                        $this->addError($field, "{$label} harus di antara " . number_format($lo, 0, ',', '.') . ' dan ' . number_format($hi, 0, ',', '.') . '.');
                        break;
                    }
                } elseif ($name === 'in' && $param !== null) {
                    $allowed = explode(',', $param);
                    if (!in_array((string) $val, $allowed, true)) {
                        $this->addError($field, "Pilihan pada {$label} tidak valid.");
                        break;
                    }
                } elseif ($name === 'date') {
                    if (!self::isValidStrictDate((string) $val)) {
                        $this->addError($field, "Format {$label} tidak valid (gunakan YYYY-MM-DD).");
                        break;
                    }
                } elseif ($name === 'after' && $param !== null) {
                    $dt = self::parseStrictDate((string) $val);
                    $ts = $dt ? $dt->getTimestamp() : false;
                    $cmp = $param === 'today' ? strtotime('today 23:59:59') : ($param === 'now' ? time() : strtotime($param));
                    if ($ts === false || $cmp === false || $ts <= $cmp) {
                        $this->addError($field, "{$label} harus setelah {$param}.");
                        break;
                    }
                } elseif ($name === 'confirmed') {
                    $confirm = $data[$field . '_confirmation'] ?? null;
                    if (!is_string($confirm) && !is_numeric($confirm)) {
                        $this->addError($field, "Konfirmasi {$label} tidak cocok.");
                        break;
                    }
                    if ((string) $val !== (string) $confirm) {
                        $this->addError($field, "Konfirmasi {$label} tidak cocok.");
                        break;
                    }
                } elseif ($name === 'unique' && $param !== null) {
                    $parts = explode(',', $param);
                    $table = $parts[0];
                    $col = $parts[1] ?? $field;
                    $ignoreId = $parts[2] ?? null;
                    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $col)) {
                        throw new \InvalidArgumentException('Identifier tabel/kolom validasi tidak valid.');
                    }
                    $db ??= Database::getInstance();
                    $sql = "SELECT COUNT(*) FROM `{$table}` WHERE `{$col}` = ?";
                    $params = [$val];
                    if ($ignoreId !== null && $ignoreId !== '') {
                        $sql .= ' AND id != ?';
                        $params[] = (int) $ignoreId;
                    }
                    if ((int) $db->fetchValue($sql, $params, 0) > 0) {
                        $this->addError($field, "{$label} sudah digunakan.");
                        break;
                    }
                } elseif ($name === 'exists' && $param !== null) {
                    $parts = explode(',', $param);
                    $table = $parts[0];
                    $col = $parts[1] ?? 'id';
                    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $col)) {
                        throw new \InvalidArgumentException('Identifier tabel/kolom validasi tidak valid.');
                    }
                    $db ??= Database::getInstance();
                    if ((int) $db->fetchValue("SELECT COUNT(*) FROM `{$table}` WHERE `{$col}` = ?", [$val], 0) === 0) {
                        $this->addError($field, "{$label} yang dipilih tidak ditemukan.");
                        break;
                    }
                }
            }

            if (!isset($this->errors[$field])) {
                $this->validated[$field] = $val;
            }
        }
    }

    private function addError(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    private static function labelFor(string $field): string
    {
        $key = 'validation.attributes.' . $field;
        $translated = Translator::get($key);
        if ($translated !== $key && $translated !== '') {
            return $translated;
        }
        return ucfirst(str_replace('_', ' ', $field));
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        if (empty($this->errors)) {
            return null;
        }
        return reset($this->errors) ?: null;
    }

    /** @return array<string, mixed> */
    public function validated(): array
    {
        return $this->validated;
    }

    /**
     * Validasi unggahan berkas (ekstensi, MIME nyata via finfo, magic bytes gambar, dan ukuran maks KB).
     *
     * @param array<string, mixed>|null $file
     * @param array<int, string> $allowedExts
     */
    public static function validateFile(?array $file, array $allowedExts, int $maxKb, bool $required = false): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $required ? 'Berkas wajib diunggah.' : null;
        }

        $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            return match ($errCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran berkas melebihi batas maksimal unggahan server.',
                UPLOAD_ERR_PARTIAL                        => 'Unggahan berkas terputus. Silakan coba lagi.',
                default                                   => 'Gagal mengunggah berkas.',
            };
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            return 'Berkas tidak boleh kosong.';
        }
        if ($size > ($maxKb * 1024)) {
            $mb = round($maxKb / 1024, 1);
            return "Ukuran berkas melebihi batas maksimal {$mb} MB.";
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp))) {
            return 'Berkas unggahan tidak valid.';
        }

        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $normalizedAllowed = array_map('strtolower', $allowedExts);
        if ($ext === '' || !in_array($ext, $normalizedAllowed, true)) {
            return 'Format berkas harus berupa: ' . strtoupper(implode(', ', $normalizedAllowed)) . '.';
        }

        // Inspeksi MIME nyata melalui magic bytes (finfo)
        $detectedMime = '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi !== false) {
                $res = finfo_file($fi, $tmp);
                finfo_close($fi);
                if (is_string($res)) {
                    $detectedMime = strtolower(trim($res));
                }
            }
        } elseif (function_exists('mime_content_type')) {
            $res = mime_content_type($tmp);
            if (is_string($res)) {
                $detectedMime = strtolower(trim($res));
            }
        }

        $blockedMimes = [
            'text/html',
            'application/xhtml+xml',
            'image/svg+xml',
            'text/javascript',
            'application/javascript',
            'application/x-javascript',
            'text/x-php',
            'application/x-php',
            'application/x-httpd-php',
            'text/xml',
            'application/xml',
        ];
        if ($detectedMime === '' || in_array($detectedMime, $blockedMimes, true)) {
            return 'Isi berkas tidak diizinkan karena alasan keamanan.';
        }

        $mimeMap = [
            'pdf'  => ['application/pdf'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'webp' => ['image/webp'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'xls'  => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/cdfv2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'doc'  => ['application/msword', 'application/x-ole-storage', 'application/cdfv2'],
        ];

        // Fail-closed: ekstensi wajib terdaftar di $mimeMap dan MIME harus cocok
        if (!isset($mimeMap[$ext]) || !in_array($detectedMime, $mimeMap[$ext], true)) {
            return 'Isi berkas tidak sesuai dengan ekstensi .' . strtoupper($ext) . '.';
        }

        // Validasi header magic bytes OLE2 untuk legacy .xls/.doc (tolak biner bebas)
        if (in_array($ext, ['xls', 'doc'], true)) {
            $fh = @fopen($tmp, 'rb');
            $magic = $fh ? fread($fh, 8) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($magic !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
                return 'Struktur berkas .' . strtoupper($ext) . ' tidak valid.';
            }
        }

        // Inspeksi struktur internal OOXML untuk .xlsx/.docx (anti ZIP bebas, macro VBA, & zip-bomb)
        if (in_array($ext, ['xlsx', 'docx'], true)) {
            $zipErr = self::inspectOoxmlZip($tmp, $ext);
            if ($zipErr !== null) {
                return $zipErr;
            }
        }

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && @getimagesize($tmp) === false) {
            return 'Berkas gambar tidak valid atau rusak.';
        }

        return null;
    }

    /**
     * Memeriksa struktur arsip OOXML (.xlsx/.docx) memakai ZipArchive bila aktif,
     * atau parser Central Directory ZIP PHP Native murni bila ext-zip belum aktif.
     */
    private static function inspectOoxmlZip(string $path, string $ext): ?string
    {
        $entries = [];
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                return 'Arsip berkas .' . strtoupper($ext) . ' rusak atau tidak valid.';
            }
            $numFiles = $zip->numFiles;
            if ($numFiles <= 0 || $numFiles > 500) {
                $zip->close();
                return 'Jumlah entri dalam berkas .' . strtoupper($ext) . ' tidak diizinkan.';
            }
            for ($i = 0; $i < $numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (is_array($stat)) {
                    $entries[] = [
                        'name' => (string) ($stat['name'] ?? ''),
                        'size' => max(0, (int) ($stat['size'] ?? 0)),
                    ];
                }
            }
            $zip->close();
        } else {
            // Parser Central Directory ZIP murni (PK\x05\x06 -> PK\x01\x02)
            $bytes = @file_get_contents($path);
            if (!is_string($bytes) || strlen($bytes) < 22 || !str_starts_with($bytes, "PK\x03\x04")) {
                return 'Arsip berkas .' . strtoupper($ext) . ' rusak atau tidak valid.';
            }
            $eocdPos = strrpos($bytes, "PK\x05\x06");
            if ($eocdPos === false || ($eocdPos + 22) > strlen($bytes)) {
                return 'Struktur arsip .' . strtoupper($ext) . ' tidak valid.';
            }
            $eocd = unpack('vtotal/Vcd_size/Vcd_offset', substr($bytes, $eocdPos + 10, 10));
            if (!is_array($eocd)) {
                return 'Struktur arsip .' . strtoupper($ext) . ' tidak valid.';
            }
            $total = (int) $eocd['total'];
            $cdOffset = (int) $eocd['cd_offset'];
            if ($total <= 0 || $total > 500 || $cdOffset < 0 || $cdOffset >= strlen($bytes)) {
                return 'Jumlah entri dalam berkas .' . strtoupper($ext) . ' tidak diizinkan.';
            }
            $pos = $cdOffset;
            $len = strlen($bytes);
            for ($i = 0; $i < $total; $i++) {
                if (($pos + 46) > $len || substr($bytes, $pos, 4) !== "PK\x01\x02") {
                    return 'Entri arsip .' . strtoupper($ext) . ' korup atau tidak valid.';
                }
                $hdr = unpack('Vuncomp/vnameLen/vextraLen/vcommentLen', substr($bytes, $pos + 24, 10));
                if (!is_array($hdr)) {
                    return 'Entri arsip .' . strtoupper($ext) . ' tidak dapat dibaca.';
                }
                $nameLen = (int) $hdr['nameLen'];
                $extraLen = (int) $hdr['extraLen'];
                $commentLen = (int) $hdr['commentLen'];
                if (($pos + 46 + $nameLen) > $len) {
                    return 'Entri arsip .' . strtoupper($ext) . ' terpotong.';
                }
                $entries[] = [
                    'name' => substr($bytes, $pos + 46, $nameLen),
                    'size' => max(0, (int) $hdr['uncomp']),
                ];
                $pos += 46 + $nameLen + $extraLen + $commentLen;
            }
        }

        $hasContentTypes = false;
        $hasExpectedDir = false;
        $expectedPrefix = $ext === 'xlsx' ? 'xl/' : 'word/';
        $totalUncompressed = 0;

        foreach ($entries as $entry) {
            $entryName = str_replace('\\', '/', $entry['name']);
            $lowerName = strtolower($entryName);
            if (
                str_contains($entryName, '..')
                || str_contains($lowerName, 'vbaproject.bin')
                || str_ends_with($lowerName, '.exe')
                || str_ends_with($lowerName, '.php')
            ) {
                return 'Berkas Office mengandung makro atau konten yang tidak diizinkan.';
            }
            if ($entryName === '[Content_Types].xml') {
                $hasContentTypes = true;
            }
            if (str_starts_with($lowerName, $expectedPrefix)) {
                $hasExpectedDir = true;
            }
            $totalUncompressed += $entry['size'];
            if ($totalUncompressed > (50 * 1024 * 1024)) {
                return 'Ukuran dekompresi berkas melebihi batas aman (50 MB).';
            }
        }

        if (!$hasContentTypes || !$hasExpectedDir) {
            return 'Berkas bukan dokumen .' . strtoupper($ext) . ' yang sah.';
        }

        return null;
    }

    public static function parseStrictDate(string $val): ?\DateTimeImmutable
    {
        $val = trim($val);
        if ($val === '') {
            return null;
        }
        $formats = ['Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i', 'Y-m-d\TH:i:s'];
        foreach ($formats as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $fmt, $val);
            $errs = \DateTimeImmutable::getLastErrors();
            $hasErrors = is_array($errs) && (($errs['warning_count'] ?? 0) > 0 || ($errs['error_count'] ?? 0) > 0);
            if ($dt instanceof \DateTimeImmutable && !$hasErrors && $dt->format($fmt) === $val) {
                $year = (int) $dt->format('Y');
                if ($year >= 2000 && $year <= 2100) {
                    return $dt;
                }
            }
        }
        return null;
    }

    public static function isValidStrictDate(string $val): bool
    {
        return self::parseStrictDate($val) !== null;
    }
}
