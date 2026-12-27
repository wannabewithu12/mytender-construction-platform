<?php

declare(strict_types=1);

namespace Core;

/**
 * Abstraksi HTTP Request PHP Native.
 */
final class Request
{
    private static ?self $current = null;
    private string $method;
    private string $path;
    /** @var array<string, mixed> */
    private array $query;
    /** @var array<string, mixed> */
    private array $post;
    /** @var array<string, mixed> */
    private array $jsonBody;
    /** @var array<string, mixed> */
    private array $files;
    private string $rawBody;

    public function __construct()
    {
        $rawMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $this->post = $this->sanitizeRupiahFields($_POST);
        $this->query = $_GET;
        $this->files = $_FILES;
        $this->rawBody = (string) (file_get_contents('php://input') ?: '');

        // Support HTML form method spoofing (_method = PUT / DELETE / PATCH)
        if ($rawMethod === 'POST' && !empty($this->post['_method'])) {
            $spoof = strtoupper((string) $this->post['_method']);
            if (in_array($spoof, ['PUT', 'PATCH', 'DELETE'], true)) {
                $rawMethod = $spoof;
            }
        }
        $this->method = $rawMethod;

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $parsedPath = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $this->path = $parsedPath === '/' ? '/' : rtrim($parsedPath, '/');

        $decoded = null;
        if ($this->rawBody !== '' && str_contains(strtolower($this->header('Content-Type')), 'application/json')) {
            $decoded = json_decode($this->rawBody, true);
        }
        $this->jsonBody = is_array($decoded) ? $decoded : [];
    }

    public static function current(): self
    {
        if (self::$current === null) {
            self::$current = new self();
        }
        return self::$current;
    }

    public static function resetCurrent(): void
    {
        self::$current = null;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function relativeUrl(): string
    {
        $path = $this->path === '' ? '/' : $this->path;
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        return $qs !== '' ? ($path . '?' . $qs) : $path;
    }

    public function fullUrl(): string
    {
        $base = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');
        return $base . $this->relativeUrl();
    }

    public function csrfToken(): string
    {
        if (isset($this->post['_token']) && is_string($this->post['_token']) && $this->post['_token'] !== '') {
            return $this->post['_token'];
        }
        if (isset($this->jsonBody['_token']) && is_string($this->jsonBody['_token']) && $this->jsonBody['_token'] !== '') {
            return $this->jsonBody['_token'];
        }
        return $this->header('X-CSRF-TOKEN');
    }

    /**
     * Daftar IP atau subnet CIDR reverse proxy tepercaya (Cloudflare / Nginx / Caddy).
     * Pada APP_ENV=production, hanya IP/CIDR yang terdaftar di TRUSTED_PROXIES yang dipercaya.
     *
     * @return array<int, string>
     */
    private function trustedProxies(): array
    {
        $trustedProxies = [];
        if (strtolower((string) Env::get('APP_ENV', 'local')) === 'local') {
            $trustedProxies = ['127.0.0.1', '::1'];
        }
        $trustedEnv = trim((string) Env::get('TRUSTED_PROXIES', ''));
        if ($trustedEnv !== '') {
            foreach (explode(',', $trustedEnv) as $p) {
                $p = trim($p);
                if ($p === '') {
                    continue;
                }
                if (filter_var($p, FILTER_VALIDATE_IP) !== false) {
                    $trustedProxies[] = $p;
                } elseif (str_contains($p, '/')) {
                    [$subnet, $prefix] = explode('/', $p, 2);
                    if (filter_var($subnet, FILTER_VALIDATE_IP) !== false && ctype_digit($prefix)) {
                        $maxBits = str_contains($subnet, ':') ? 128 : 32;
                        if ((int) $prefix >= 0 && (int) $prefix <= $maxBits) {
                            $trustedProxies[] = $p;
                        }
                    }
                }
            }
        }
        return array_values(array_unique($trustedProxies));
    }

    private static function ipMatchesTrusted(string $ip, array $trustedList): bool
    {
        $ipBin = @inet_pton($ip);
        if ($ipBin === false) {
            return false;
        }
        $ipLen = strlen($ipBin);

        foreach ($trustedList as $entry) {
            if (!str_contains($entry, '/')) {
                $entryBin = @inet_pton($entry);
                if ($entryBin !== false && $entryBin === $ipBin) {
                    return true;
                }
                continue;
            }

            [$subnet, $bitsStr] = explode('/', $entry, 2);
            $subBin = @inet_pton($subnet);
            if ($subBin === false || strlen($subBin) !== $ipLen) {
                continue;
            }
            $bits = (int) $bitsStr;
            $fullBytes = intdiv($bits, 8);
            $remBits = $bits % 8;

            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subBin, 0, $fullBytes)) {
                continue;
            }
            if ($remBits > 0) {
                $mask = (0xFF << (8 - $remBits)) & 0xFF;
                if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subBin[$fullBytes]) & $mask)) {
                    continue;
                }
            }
            return true;
        }
        return false;
    }

    public function isFromTrustedProxy(): bool
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($remote === '' || filter_var($remote, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        return self::ipMatchesTrusted($remote, $this->trustedProxies());
    }

    /**
     * Deteksi apakah body POST terpotong oleh batas PHP `post_max_size`.
     */
    public function exceedsPostMaxSize(): bool
    {
        if (!in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['POST', 'PUT', 'PATCH'], true)) {
            return false;
        }
        $contentLength = (int) $this->header('Content-Length', '0');
        if ($contentLength <= 0 || !empty($this->post) || !empty($this->files) || $this->rawBody !== '') {
            return false;
        }
        $maxBytes = self::parseIniBytes((string) ini_get('post_max_size'));
        return $maxBytes > 0 && $contentLength > $maxBytes;
    }

    private static function parseIniBytes(string $val): int
    {
        $val = trim($val);
        if ($val === '' || $val === '0') {
            return 0;
        }
        $unit = strtolower(substr($val, -1));
        $num = (float) $val;
        return match ($unit) {
            'g' => (int) ($num * 1024 * 1024 * 1024),
            'm' => (int) ($num * 1024 * 1024),
            'k' => (int) ($num * 1024),
            default => (int) $num,
        };
    }

    public function isSecure(): bool
    {
        if ((!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)) {
            return true;
        }
        if ($this->isFromTrustedProxy()) {
            $proto = $this->header('X-Forwarded-Proto');
            if ($proto !== '') {
                $first = strtolower(trim(explode(',', $proto)[0]));
                return $first === 'https';
            }
        }
        return false;
    }

    public function header(string $name, string $default = ''): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($_SERVER[$key])) {
            return (string) $_SERVER[$key];
        }
        if (strcasecmp($name, 'Content-Type') === 0 && isset($_SERVER['CONTENT_TYPE'])) {
            return (string) $_SERVER['CONTENT_TYPE'];
        }
        if (strcasecmp($name, 'Content-Length') === 0 && isset($_SERVER['CONTENT_LENGTH'])) {
            return (string) $_SERVER['CONTENT_LENGTH'];
        }
        return $default;
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }

    public function expectsJson(): bool
    {
        $accept = strtolower($this->header('Accept'));
        $xhr = strtolower($this->header('X-Requested-With'));
        return $this->isApi() || str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest';
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->jsonBody, $this->post);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }
        if (array_key_exists($key, $this->jsonBody)) {
            return $this->jsonBody[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        return $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $val = $this->input($key, $default);
        return is_scalar($val) ? trim((string) $val) : $default;
    }

    public function queryString(string $key, string $default = ''): string
    {
        $val = $this->query[$key] ?? $default;
        return is_scalar($val) ? trim((string) $val) : $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        return $this->jsonBody;
    }

    public function hasFile(string $key): bool
    {
        if (!isset($this->files[$key])) {
            return false;
        }
        $f = $this->files[$key];
        if (is_array($f['error'])) {
            foreach ($f['error'] as $err) {
                if ($err === UPLOAD_ERR_OK) {
                    return true;
                }
            }
            return false;
        }
        return ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        if (!isset($this->files[$key])) {
            return null;
        }
        $f = $this->files[$key];
        if (is_array($f['error'])) {
            return $this->hasFile($key) ? $f : null;
        }
        return (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) ? $f : null;
    }

    /**
     * Normalisasi input file multiple (mis. photos[]) menjadi array file individual.
     *
     * @return array<int, array<string, mixed>>
     */
    public function multiFiles(string $key): array
    {
        if (!isset($this->files[$key])) {
            return [];
        }
        $f = $this->files[$key];
        if (!is_array($f['name'])) {
            return (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) ? [$f] : [];
        }
        $out = [];
        $count = count($f['name']);
        for ($i = 0; $i < $count; $i++) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $out[] = [
                    'name'     => $f['name'][$i],
                    'type'     => $f['type'][$i],
                    'tmp_name' => $f['tmp_name'][$i],
                    'error'    => $f['error'][$i],
                    'size'     => $f['size'][$i],
                ];
            }
        }
        return $out;
    }

    public function ip(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
            $remote = '127.0.0.1';
        }

        $trustedProxies = $this->trustedProxies();
        if (self::ipMatchesTrusted($remote, $trustedProxies)) {
            $cfIp = trim($this->header('CF-Connecting-IP'));
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false && !self::ipMatchesTrusted($cfIp, $trustedProxies)) {
                return substr($cfIp, 0, 45);
            }
            // Baca X-Forwarded-For dari KANAN ke KIRI (mencegah spoofing IP paling kiri oleh klien)
            $forwarded = $this->header('X-Forwarded-For');
            if ($forwarded !== '') {
                $parts = array_reverse(explode(',', $forwarded));
                foreach ($parts as $rawIp) {
                    $candidate = trim($rawIp);
                    if ($candidate === '' || filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                        continue;
                    }
                    if (!self::ipMatchesTrusted($candidate, $trustedProxies)) {
                        return substr($candidate, 0, 45);
                    }
                }
            }
        }

        return substr($remote, 0, 45);
    }

    public function userAgent(): string
    {
        return mb_substr($this->header('User-Agent'), 0, 255);
    }

    public function referer(string $fallback = '/'): string
    {
        $ref = trim($this->header('Referer'));
        if ($ref === '' || str_contains($ref, "\r") || str_contains($ref, "\n")) {
            return $fallback;
        }

        $parts = parse_url($ref);
        if (!is_array($parts)) {
            return $fallback;
        }

        if (isset($parts['host'])) {
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true)) {
                return $fallback;
            }
            $refHost = strtolower((string) $parts['host']);
            $allowedHosts = [];
            $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);
            if (is_string($appHost) && $appHost !== '') {
                $allowedHosts[] = strtolower($appHost);
            }
            foreach ([(string) ($_SERVER['HTTP_HOST'] ?? ''), (string) ($_SERVER['SERVER_NAME'] ?? '')] as $rawHost) {
                if ($rawHost !== '') {
                    $h = strtolower((string) preg_replace('/:\d+$/', '', $rawHost));
                    if ($h !== '') {
                        $allowedHosts[] = $h;
                    }
                }
            }
            if (!in_array($refHost, array_unique($allowedHosts), true)) {
                return $fallback;
            }
        }

        $path = (string) ($parts['path'] ?? '/');
        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//') || str_starts_with($path, '/\\')) {
            return $fallback;
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? ('?' . $parts['query']) : '';
        $frag = isset($parts['fragment']) && $parts['fragment'] !== '' ? ('#' . $parts['fragment']) : '';
        return $path . $query . $frag;
    }

    /**
     * Normalisasi input nominal Rupiah bertitik ribuan (mis. "150.000.000" -> "150000000")
     * secara aman di sisi server tanpa merusak angka desimal biasa.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function sanitizeRupiahFields(array $input): array
    {
        $rupiahKeys = [
            'budget_ceiling',
            'offered_price',
            'quoted_price',
            'project_value',
            'price_min',
            'price_max',
            'value_change',
            'unit_price',
        ];
        foreach ($rupiahKeys as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $clean = trim(str_replace(['Rp', 'rp', ' '], '', $input[$key]));
                if (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $clean) === 1) {
                    $input[$key] = str_replace('.', '', $clean);
                }
            }
        }
        return $input;
    }
}
