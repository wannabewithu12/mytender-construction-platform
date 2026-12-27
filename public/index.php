<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require_once BASE_PATH . '/core/Autoloader.php';
Core\Autoloader::register(BASE_PATH);
Core\Env::load(BASE_PATH . '/.env');
require_once BASE_PATH . '/core/Helpers.php';

date_default_timezone_set((string) config('app.timezone', 'Asia/Jakarta'));

if ((bool) config('app.debug', false)) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED);
    ini_set('display_errors', '0');
}

set_exception_handler(static function (Throwable $e): void {
    log_app('error', $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $msg = (bool) config('app.debug', false)
        ? ($e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')')
        : 'Terjadi kesalahan internal pada server. Silakan coba beberapa saat lagi.';
    Core\Response::abort(500, $msg);
});

register_shutdown_function(static function (): void {
    $err = error_get_last();
    if (!is_array($err)) {
        return;
    }
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array($err['type'], $fatalTypes, true)) {
        return;
    }
    log_app('critical', 'FatalError: ' . $err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
    if (!headers_sent()) {
        Core\Response::sendSecurityHeaders();
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
    }
    echo (bool) config('app.debug', false)
        ? ('Fatal Error: ' . $err['message'])
        : 'Terjadi kesalahan internal pada server. Silakan coba beberapa saat lagi.';
});

$request = Core\Request::current();
if (!$request->isApi()) {
    Core\Session::start();
}
Core\Translator::init();

$router = Core\Router::getInstance();
require BASE_PATH . '/routes/api.php';
require BASE_PATH . '/routes/web.php';

$router->dispatch($request);
