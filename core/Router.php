<?php

declare(strict_types=1);

namespace Core;

/**
 * Router OOP PHP Native dengan dukungan named route, parameter URL, middleware RBAC, dan CSRF.
 */
final class Router
{
    private static ?self $instance = null;

    /** @var array<int, array<string, mixed>> */
    private array $routes = [];

    /** @var array<string, array<string, mixed>> */
    private array $named = [];

    private string $currentRouteName = '';

    /** @var array<int, array{prefix: string, name: string, middleware: array<int, string>}> */
    private array $groupStack = [];

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * @param array<int, string> $middleware
     */
    public function group(array $attrs, callable $callback): void
    {
        $this->groupStack[] = [
            'prefix'     => trim((string) ($attrs['prefix'] ?? ''), '/'),
            'name'       => (string) ($attrs['name'] ?? ''),
            'middleware' => (array) ($attrs['middleware'] ?? []),
        ];
        $callback($this);
        array_pop($this->groupStack);
    }

    /**
     * @param array<int, string> $middleware
     */
    public function add(string $method, string $uri, array|callable $handler, string $name = '', array $middleware = []): self
    {
        $prefixParts = [];
        $namePrefix = '';
        $groupMw = [];
        foreach ($this->groupStack as $g) {
            if ($g['prefix'] !== '') {
                $prefixParts[] = $g['prefix'];
            }
            $namePrefix .= $g['name'];
            $groupMw = array_merge($groupMw, $g['middleware']);
        }

        $cleanUri = trim($uri, '/');
        $fullPath = '/' . trim(implode('/', array_filter(array_merge($prefixParts, [$cleanUri]))), '/');
        if ($fullPath === '') {
            $fullPath = '/';
        }

        $fullName = $name !== '' ? ($namePrefix . $name) : '';
        $allMw = array_values(array_unique(array_merge($groupMw, $middleware)));

        // Konversi {param}, {param?}, dan {param:.+} menjadi regex
        $paramNames = [];
        $regex = preg_replace_callback('/\/?\{([a-zA-Z_][a-zA-Z0-9_]*)(?:(:[^}]+)|(\?))?\}/', static function (array $m) use (&$paramNames): string {
            $paramNames[] = $m[1];
            if (!empty($m[2]) && $m[2] === ':.+') {
                return '/(.+)';
            }
            $opt = !empty($m[3]);
            return $opt ? '(?:/([^/]+))?' : '/([^/]+)';
        }, $fullPath);
        if ($fullPath === '/') {
            $regex = '/';
        }
        $pattern = '#^' . $regex . '$#';

        $entry = [
            'method'      => strtoupper($method),
            'uri'         => $fullPath,
            'pattern'     => $pattern,
            'param_names' => $paramNames,
            'handler'     => $handler,
            'name'        => $fullName,
            'middleware'  => $allMw,
        ];

        $this->routes[] = $entry;
        if ($fullName !== '') {
            $this->named[$fullName] = $entry;
        }
        return $this;
    }

    public function get(string $uri, array|callable $handler, string $name = '', array $mw = []): self
    {
        return $this->add('GET', $uri, $handler, $name, $mw);
    }

    public function post(string $uri, array|callable $handler, string $name = '', array $mw = []): self
    {
        return $this->add('POST', $uri, $handler, $name, $mw);
    }

    public function put(string $uri, array|callable $handler, string $name = '', array $mw = []): self
    {
        return $this->add('PUT', $uri, $handler, $name, $mw);
    }

    public function delete(string $uri, array|callable $handler, string $name = '', array $mw = []): self
    {
        return $this->add('DELETE', $uri, $handler, $name, $mw);
    }

    public function currentName(): string
    {
        return $this->currentRouteName;
    }

    /**
     * @param array<int|string, mixed>|scalar $params
     */
    public function url(string $name, mixed $params = []): string
    {
        if (!isset($this->named[$name])) {
            return '#missing-route-' . $name;
        }
        $uri = (string) $this->named[$name]['uri'];
        $list = is_array($params) ? $params : [$params];

        $query = [];
        $positional = [];
        foreach ($list as $k => $v) {
            if (is_int($k)) {
                $positional[] = $v;
            }
        }
        $posIdx = 0;
        $usedNamed = [];

        $uri = preg_replace_callback('/\/?\{([a-zA-Z_][a-zA-Z0-9_]*)(?:(:[^}]+)|(\?))?\}/', static function (array $m) use ($list, $positional, &$posIdx, &$usedNamed): string {
            $pName = $m[1];
            $isWildcard = !empty($m[2]) && $m[2] === ':.+';
            $opt = !empty($m[3]);
            $val = null;
            if (array_key_exists($pName, $list)) {
                $val = $list[$pName];
                $usedNamed[$pName] = true;
            } elseif (isset($positional[$posIdx])) {
                $val = $positional[$posIdx++];
            }
            if ($val === null || $val === '') {
                return $opt ? '' : '/0';
            }
            if ($isWildcard) {
                $parts = array_map('rawurlencode', explode('/', ltrim((string) $val, '/')));
                return '/' . implode('/', $parts);
            }
            return '/' . rawurlencode((string) $val);
        }, $uri) ?? $uri;

        foreach ($list as $k => $v) {
            if (is_string($k) && !isset($usedNamed[$k]) && $v !== null && $v !== '') {
                $query[$k] = $v;
            }
        }

        $base = rtrim(url($uri), '/');
        if ($base === '') {
            $base = '/';
        }
        if (!empty($query)) {
            $base .= '?' . http_build_query($query);
        }
        return $base;
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $path = $request->path();

        // HEAD ditangani sebagai GET
        $matchMethod = $method === 'HEAD' ? 'GET' : $method;

        foreach ($this->routes as $route) {
            if ($route['method'] !== $matchMethod) {
                continue;
            }
            if (!preg_match($route['pattern'], $path, $matches)) {
                continue;
            }

            $this->currentRouteName = (string) $route['name'];

            // 0. Deteksi body POST melampaui batas post_max_size sebelum cek CSRF agar pesan tidak menyesatkan (419)
            if ($request->exceedsPostMaxSize()) {
                Response::abort(413, 'Ukuran berkas atau data yang dikirim melebihi batas maksimal server (' . ini_get('post_max_size') . '). Kompres berkas Anda dan coba lagi.');
            }

            // 1. Cek CSRF untuk seluruh non-GET Web request (kecuali /api/*)
            if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && !$request->isApi()) {
                $token = $request->csrfToken();
                if (!Session::verifyCsrf($token)) {
                    Response::abort(419, 'Sesi formulir atau token CSRF tidak valid. Silakan muat ulang halaman.');
                }
            }

            // 1b. Validasi sesi global untuk rute publik / non-auth / non-guest agar akun banned/revoked segera logout
            $hasAuthOrGuest = in_array('auth', $route['middleware'], true) || in_array('guest', $route['middleware'], true);
            if (
                !$hasAuthOrGuest
                && !$request->isApi()
                && $route['name'] !== 'public.storage'
                && Session::get('auth_user_id') !== null
            ) {
                $expiredMsg = Auth::checkSessionValidity();
                if ($expiredMsg !== null) {
                    Session::flashNow('error', $expiredMsg);
                }
            }

            // 2. Jalankan Middleware
            foreach ($route['middleware'] as $mw) {
                if ($mw === 'auth') {
                    if (Auth::guest()) {
                        if ($request->expectsJson()) {
                            Response::json(['success' => false, 'message' => 'Unauthenticated.'], 401);
                        }
                        if ($method === 'GET') {
                            Session::put('url_intended', $request->relativeUrl());
                        }
                        Response::redirect(route('login'));
                    }
                    $expiredMsg = Auth::checkSessionValidity();
                    if ($expiredMsg !== null) {
                        if ($request->expectsJson()) {
                            Response::json(['success' => false, 'message' => $expiredMsg], 401);
                        }
                        Session::flash('error', $expiredMsg);
                        Response::redirect(route('login'));
                    }
                } elseif ($mw === 'guest') {
                    if (Auth::check()) {
                        $expiredMsg = Auth::checkSessionValidity();
                        if ($expiredMsg === null) {
                            Response::redirect(route('dashboard'));
                        }
                        Session::flash('error', $expiredMsg);
                    }
                } elseif (str_starts_with($mw, 'role:')) {
                    $allowed = explode(',', substr($mw, 5));
                    if (!Auth::check()) {
                        Response::redirect(route('login'));
                    }
                    if (!in_array('auth', $route['middleware'], true)) {
                        $expiredMsg = Auth::checkSessionValidity();
                        if ($expiredMsg !== null) {
                            Session::flash('error', $expiredMsg);
                            Response::redirect(route('login'));
                        }
                    }
                    if (!Auth::isRole(...$allowed)) {
                        Response::abort(403, 'Halaman ini tidak tersedia untuk peran akun Anda.');
                    }
                }
            }

            // 3. Kumpulkan argumen URL
            $args = [$request];
            for ($i = 1; $i < count($matches); $i++) {
                $args[] = isset($matches[$i]) && $matches[$i] !== '' ? rawurldecode($matches[$i]) : null;
            }

            // 4. Eksekusi Handler
            $handler = $route['handler'];
            if (is_array($handler)) {
                [$class, $action] = $handler;
                $controller = new $class();
                $result = $controller->$action(...$args);
            } else {
                $result = $handler(...$args);
            }

            if (is_string($result)) {
                Response::html($result);
            }
            return;
        }

        Response::abort(404);
    }
}
