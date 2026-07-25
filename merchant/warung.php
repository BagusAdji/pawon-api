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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    http_response_code(405);

    response(
        false,
        "Method harus GET"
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
| Mengambil warung milik merchant
|--------------------------------------------------------------------------
*/

try {

    $query = $pdo->prepare(
        "
        SELECT
            id,
            user_id,
            nama_warung,
            deskripsi,
            no_hp_warung,
            kode_provinsi,
            kode_kabupaten,
            alamat_lengkap,
            kode_pos,
            latitude,
            longitude,
            jam_buka,
            jam_tutup,
            waktu_rata_rata_pesanan,
            status_dapur,
            foto_warung,
            is_active,
            created_at,
            updated_at

        FROM warung

        WHERE user_id = ?

        LIMIT 1
        "
    );


    $query->execute([
        $userId
    ]);


    $warung = $query->fetch(PDO::FETCH_ASSOC);


    if (!$warung) {

        http_response_code(404);

        response(
            false,
            "Data warung belum tersedia",
            null
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Normalisasi tipe data response
    |--------------------------------------------------------------------------
    */

    $warung['id'] = (int) $warung['id'];
    $warung['user_id'] = (int) $warung['user_id'];

    $warung['latitude'] =
        $warung['latitude'] !== null
            ? (float) $warung['latitude']
            : null;

    $warung['longitude'] =
        $warung['longitude'] !== null
            ? (float) $warung['longitude']
            : null;

    $warung['waktu_rata_rata_pesanan'] =
        (int) $warung['waktu_rata_rata_pesanan'];

    $warung['is_active'] =
        (bool) $warung['is_active'];


    response(
        true,
        "Data warung berhasil ditemukan",
        $warung
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil data warung",
        [
            "error" => $e->getMessage()
        ]
    );
}