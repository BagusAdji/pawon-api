<?php
require_once __DIR__ . "/../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";


if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    http_response_code(405);

    response(
        false,
        "Method harus GET"
    );
}


try {

    $query = $pdo->query(
        "
        SELECT
            kode_provinsi,
            nama_provinsi,
            synced_at

        FROM wilayah_provinsi

        ORDER BY nama_provinsi ASC
        "
    );


    $provinsi = $query->fetchAll(
        PDO::FETCH_ASSOC
    );


    response(
        true,
        "Daftar provinsi berhasil ditemukan",
        [
            "total_data" => count($provinsi),
            "provinsi" => $provinsi
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil daftar provinsi",
        [
            "error" => $e->getMessage()
        ]
    );
}