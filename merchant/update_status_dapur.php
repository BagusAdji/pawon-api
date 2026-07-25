<?php

require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";


/*
|--------------------------------------------------------------------------
| Validasi metode request
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {

    http_response_code(405);

    response(
        false,
        "Method harus PATCH"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi token dan role
|--------------------------------------------------------------------------
*/

$user = auth();


if ($user['role'] !== 'merchant') {

    http_response_code(403);

    response(
        false,
        "Akses hanya untuk merchant"
    );
}


$userId = (int) $user['id'];


/*
|--------------------------------------------------------------------------
| Membaca JSON request
|--------------------------------------------------------------------------
*/

$data = json_decode(
    file_get_contents("php://input"),
    true
);


if (!is_array($data)) {

    http_response_code(400);

    response(
        false,
        "Format JSON tidak valid"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi status dapur
|--------------------------------------------------------------------------
*/

$statusDapur = strtolower(
    trim(
        (string) ($data['status_dapur'] ?? '')
    )
);


$statusDiizinkan = [
    "normal",
    "sibuk",
    "tutup"
];


if (!in_array($statusDapur, $statusDiizinkan, true)) {

    http_response_code(422);

    response(
        false,
        "Status dapur hanya boleh normal, sibuk, atau tutup"
    );
}


/*
|--------------------------------------------------------------------------
| Mengubah status dapur
|--------------------------------------------------------------------------
*/

try {

    /*
     * Cari warung milik merchant.
     */
    $cekWarung = $pdo->prepare(
        "
        SELECT
            id,
            nama_warung,
            status_dapur,
            is_active

        FROM warung

        WHERE user_id = ?

        LIMIT 1
        "
    );


    $cekWarung->execute([
        $userId
    ]);


    $warung = $cekWarung->fetch(PDO::FETCH_ASSOC);


    if (!$warung) {

        http_response_code(404);

        response(
            false,
            "Data warung belum tersedia"
        );
    }


    /*
     * Warung nonaktif tidak boleh dibuka.
     */
    if (!(bool) $warung['is_active']) {

        http_response_code(409);

        response(
            false,
            "Warung sedang dinonaktifkan"
        );
    }


    /*
     * Jika statusnya sudah sama, tidak perlu update database.
     */
    if ($warung['status_dapur'] === $statusDapur) {

        response(
            true,
            "Status dapur tidak berubah",
            [
                "id" => (int) $warung['id'],
                "nama_warung" => $warung['nama_warung'],
                "status_dapur" => $warung['status_dapur'],
                "is_active" => (bool) $warung['is_active']
            ]
        );
    }


    $query = $pdo->prepare(
        "
        UPDATE warung

        SET
            status_dapur = ?,
            updated_at = CURRENT_TIMESTAMP

        WHERE user_id = ?
        "
    );


    $query->execute([
        $statusDapur,
        $userId
    ]);


    response(
        true,
        "Status dapur berhasil diperbarui",
        [
            "id" => (int) $warung['id'],
            "nama_warung" => $warung['nama_warung'],
            "status_dapur" => $statusDapur,
            "is_active" => true
        ]
    );
} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal memperbarui status dapur",
        [
            "error" => $e->getMessage()
        ]
    );
}
