<?php
declare(strict_types=1);
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/Security.php';
securityHeaders();
if (getenv('APP_ENV')==='production' && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) { http_response_code(403); exit('HTTPS required'); }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>ZONE. — Field essentials</title><link rel="stylesheet" href="/assets/style.css"><script type="module" src="/assets/app.js"></script></head>
<body><a class="skip" href="#main">Skip to content</a><header class="header"><a class="brand" href="#home">ZONE<span>.</span></a><nav aria-label="Main navigation"><a href="#shop">Shop</a><a href="#support">Support</a><a id="staff-link" href="#admin" hidden>Workspace</a></nav><div class="header-actions"><a href="#account" id="account-link">Account</a><a href="#cart" id="cart-link">Bag (0)</a></div></header>
<main id="main" tabindex="-1"><p class="muted">Loading storefront…</p></main><div id="notice" role="status" aria-live="polite"></div><footer><a class="brand" href="#home">ZONE.</a><p>Field essentials. Designed with purpose.</p><p class="muted">Portfolio demo · No real payments or shipping.</p><a href="#support">Customer support</a></footer><noscript>JavaScript is required for this demo.</noscript></body></html>
