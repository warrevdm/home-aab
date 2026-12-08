<?php

declare(strict_types=1);

require __DIR__ . '/src/auth.php';
authRequireLogin();

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
readfile(__DIR__ . '/src/stromer-actie.html');
