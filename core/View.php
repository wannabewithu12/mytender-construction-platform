<?php

declare(strict_types=1);

namespace Core;

/**
 * Template engine PHP Native murni (.php views) dengan dukungan layout, section, dan stack scripts.
 */
final class View
{
    private static ?string $layout = null;
    /** @var array<string, string> */
    private static array $sections = [];
    /** @var array<int, string> */
    private static array $sectionStack = [];
    /** @var array<string, array<int, string>> */
    private static array $stacks = [];
    /** @var array<int, string> */
    private static array $pushStack = [];

    /**
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = []): string
    {
        self::$layout = null;
        self::$sections = [];
        self::$sectionStack = [];
        self::$stacks = [];
        self::$pushStack = [];

        $body = self::renderFile($template, $data);

        if (self::$layout !== null) {
            $layoutName = self::$layout;
            self::$layout = null;
            if (!isset(self::$sections['content'])) {
                self::$sections['content'] = $body;
            }
            return self::renderFile($layoutName, $data);
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function partial(string $template, array $data = []): void
    {
        echo self::renderFile($template, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function renderFile(string $template, array $data = []): string
    {
        $rel = str_replace('.', DIRECTORY_SEPARATOR, $template) . '.php';
        $path = BASE_PATH . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . $rel;
        if (!is_file($path)) {
            throw new \RuntimeException("View tidak ditemukan: {$template}");
        }

        $render = static function (string $__viewPath, array $__viewData): void {
            extract($__viewData, EXTR_SKIP);
            require $__viewPath;
        };

        $obLevel = ob_get_level();
        ob_start();
        try {
            $render($path, $data);
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
            throw $e;
        }
    }

    public static function extend(string $layout): void
    {
        self::$layout = $layout;
    }

    public static function startSection(string $name, ?string $inline = null): void
    {
        if ($inline !== null) {
            self::$sections[$name] = $inline;
            return;
        }
        self::$sectionStack[] = $name;
        ob_start();
    }

    public static function endSection(): void
    {
        $name = array_pop(self::$sectionStack);
        if ($name !== null) {
            self::$sections[$name] = (string) ob_get_clean();
        }
    }

    public static function hasSection(string $name): bool
    {
        return isset(self::$sections[$name]) && trim(self::$sections[$name]) !== '';
    }

    public static function yieldSection(string $name, string $default = ''): string
    {
        return self::$sections[$name] ?? $default;
    }

    public static function startPush(string $name): void
    {
        self::$pushStack[] = $name;
        ob_start();
    }

    public static function endPush(): void
    {
        $name = array_pop(self::$pushStack);
        if ($name !== null) {
            self::$stacks[$name][] = (string) ob_get_clean();
        }
    }

    public static function stack(string $name): string
    {
        return implode("\n", self::$stacks[$name] ?? []);
    }
}
