<?php

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

$allowedProductionOrigins = [
    'https://adjixx.my.id',
];

$isLocalFlutterWeb =
    preg_match(
        '#^http://(localhost|127\.0\.0\.1):\d+$#',
        $origin
    ) === 1;

$isAllowedOrigin =
    $isLocalFlutterWeb ||
    in_array(
        $origin,
        $allowedProductionOrigins,
        true
    );

if ($isAllowedOrigin) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Vary: Origin');
}

header(
    'Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS'
);

header(
    'Access-Control-Allow-Headers: Content-Type, Authorization, Accept'
);

header('Access-Control-Max-Age: 86400');

if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') ===
    'OPTIONS'
) {
    http_response_code(204);
    exit;
}