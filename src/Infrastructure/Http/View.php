<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

final class View
{
    private static ?string $viewsPath = null;

    public static function setViewsPath(string $path): void
    {
        self::$viewsPath = rtrim($path, '/');
    }

    /**
     * Rendert eine View OHNE Layout (für Fehlerseiten / Ausschnitte).
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $view, array $data = []): string
    {
        return self::renderFile($view, $data);
    }

    /**
     * Rendert eine View eingebettet in resources/views/layout.php.
     *
     * @param array<string, mixed> $data
     * @param string $title Name der Funktionalität für den HTML-<title>, z. B. "Artikel".
     *                       Wird im Layout zu "(Titel) - Materialverleih Verwaltung" ergänzt;
     *                       bei leerem String bleibt es beim reinen "Materialverleih Verwaltung".
     */
    public static function page(string $view, array $data = [], string $activeNav = '', string $title = ''): string
    {
        $content = self::renderFile($view, $data);

        return self::renderFile('layout', [
            'content' => $content,
            // Create/edit pages opened in the form modal, see ModalFrame.
            'modalFrame' => ModalFrame::isCurrentRequest(),
            // Validation errors of a form shown again after a rejected
            // submit; the modal lists them at the top (see layout.php).
            'formErrors' => self::errorMessages($data['errors'] ?? []),
            'activeNav' => $activeNav,
            'title' => $title,
            'flashSuccess' => Flash::consumeSuccess(),
            'flashError' => Flash::consumeError(),
            // Wird von AuthGuard vor jedem geschützten Controller-Aufruf
            // gesetzt; auf öffentlichen Seiten (Login) bleibt es null, die
            // Navigation im Layout blendet sich dann komplett aus.
            'currentUser' => Auth\CurrentUser::get(),
            // Nicht-null, solange der angemeldete Benutzer tatsächlich ein
            // von einem Administrator imitierter Zielbenutzer ist (siehe
            // Auth\AuthGuard::guard()) — steuert den Hinweis-Banner in
            // layout.php.
            'impersonator' => Auth\ImpersonationContext::get(),
            // Wird einmal pro Request in bootstrap.php gesetzt, für die
            // Impressum-/Datenschutz-Links im Footer (siehe layout.php).
            'legalSettings' => LegalFooterLinks::get(),
        ]);
    }

    /**
     * Flat, de-duplicated list of the messages in a view's "errors" array
     * (usually field => message, occasionally nested).
     *
     * @return list<string>
     */
    public static function errorMessages(mixed $errors): array
    {
        if (!is_array($errors)) {
            return [];
        }

        $messages = [];
        array_walk_recursive($errors, static function (mixed $message) use (&$messages): void {
            if (is_string($message) && trim($message) !== '') {
                $messages[] = trim($message);
            }
        });

        return array_values(array_unique($messages));
    }

    /** @param array<string, mixed> $data */
    private static function renderFile(string $view, array $data): string
    {
        $path = self::$viewsPath . '/' . str_replace('.', '/', $view) . '.php';

        if (!is_file($path)) {
            throw new \RuntimeException("View \"{$view}\" wurde unter \"{$path}\" nicht gefunden.");
        }

        // Render in an isolated scope so data keys like "view", "path" or
        // "data" are not shadowed by this method's local variables (with
        // EXTR_SKIP they were silently dropped, e.g. the calendar's
        // 'view' => 'woche' became 'calendar/week' inside the template).
        $render = static function (string $__viewFile, array $__viewData): string {
            unset($__viewData['__viewFile'], $__viewData['__viewData']);
            extract($__viewData, EXTR_SKIP);
            unset($__viewData);
            ob_start();
            require $__viewFile;

            return (string) ob_get_clean();
        };

        return $render($path, $data);
    }
}

/** Kleiner HTML-Escaping-Helfer, global verfügbar für alle Views. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
