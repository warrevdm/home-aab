<?php

declare(strict_types=1);

require __DIR__ . '/src/auth.php';
authRequireLogin();

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
$page = file_get_contents(__DIR__ . '/src/stromer-actie.html');
$token = htmlspecialchars(authCsrfToken(), ENT_QUOTES, 'UTF-8');
echo str_replace('<meta name="stromer-csrf" content="">', '<meta name="stromer-csrf" content="' . $token . '">', $page);
