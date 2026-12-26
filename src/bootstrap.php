<?php
declare(strict_types=1);

const ROOT = __DIR__ . '/..';
umask(0077);
// Only explicitly supported settings are read; real environment variables win.
if (is_file(ROOT . '/.env')) {
    foreach (file(ROOT . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^(APP_ENV|OPENROUTER_API_KEY|OPENROUTER_MODEL)=(.*)$/D', $line, $m) && getenv($m[1]) === false) {
            putenv($m[1] . '=' . trim($m[2]));
        }
    }
}
require_once __DIR__ . '/Store.php';
require_once __DIR__ . '/Domain.php';
require_once __DIR__ . '/Assistant.php';
function store(): Store { return new Store(ROOT . '/storage'); }
function uid(): string { return bin2hex(random_bytes(16)); }
function now(): string { return gmdate(DATE_ATOM); }
function fail(int $status, string $message): never { throw new HttpError($status, $message); }
final class HttpError extends RuntimeException {
    public function __construct(public readonly int $status, string $message) { parent::__construct($message); }
}
