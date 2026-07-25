<?php

$host = "localhost";
$dbname = "adjixxmy_pawon_db";
$username = "adjixxmy_pawon_db";
$password = "s(lY)ah9,=f;*e?L";

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log('PAWON database error: ' . $e->getMessage());

    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');

    echo json_encode([
        'status' => false,
        'message' => 'Koneksi database gagal',
        'data' => null,
    ]);

    exit;
}
?>