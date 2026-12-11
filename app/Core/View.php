<?php
declare(strict_types=1);

namespace VT\Core;

final class View
{
    /** Rendert eine Seite innerhalb des App-Layouts. */
    public static function page(string $view, array $vars = [], string $layout = 'app'): never
    {
        $vars['_view'] = $view;
        $content = self::partial('pages/' . $view, $vars);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-eval' 'unsafe-inline'; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
        echo self::partial('layout/' . $layout, $vars + ['content' => $content]);
        exit;
    }

    public static function partial(string $name, array $vars = []): string
    {
        $file = APP_ROOT . '/app/Views/' . $name . '.php';
        if (!is_file($file)) throw new \RuntimeException("View nicht gefunden: $name");
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string)ob_get_clean();
    }

    public static function renderMail(string $tpl, string $subject, array $vars): string
    {
        $vars['subject'] = $subject;
        $vars['content'] = self::partial('mail/' . $tpl, $vars);
        return self::partial('layout/mail', $vars);
    }
}
