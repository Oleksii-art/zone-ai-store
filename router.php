<?php
declare(strict_types=1);
// Development server only. Expose an explicit allowlist, not the project root.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ($path==='/' || $path==='/index.php') { require __DIR__.'/public/index.php'; return true; }
if ($path==='/api.php') { require __DIR__.'/public/api.php'; return true; }
if (is_string($path) && preg_match('~^/assets/(?:app\.js|utils\.js|style\.css|equipment\.svg|patches\.svg|apparel\.svg)$~D',$path)) return false;
http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Not found'; return true;
