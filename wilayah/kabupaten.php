<?php
require_once __DIR__ . "/../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";


/*
|--------------------------------------------------------------------------
| Validasi method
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
| Validasi kode_provinsi
|--------------------------------------------------------------------------
|
| Contoh:
| kabupaten.php?kode_provinsi=33
|
*/

$kodeProvinsi = trim(
    (string) ($_GET['kode_provinsi'] ?? '')
);


if ($kodeProvinsi === '') {

    http_response_code(422);

    response(
        false,
        "kode_provinsi wajib diisi"
    );
}


if (strlen($kodeProvinsi) > 10) {

    http_response_code(422);

    response(
        false,
        "kode_provinsi maksimal 10 karakter"
    );
}


/*
|--------------------------------------------------------------------------
| Mengambil kabupaten/kota
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | Memastikan provinsi tersedia
    |--------------------------------------------------------------------------
    */

    $cekProvinsi = $pdo->prepare(
        "
        SELECT
            kode_provinsi,
            nama_provinsi

        FROM wilayah_provinsi

        WHERE kode_provinsi = ?

        LIMIT 1
        "
    );


    $cekProvinsi->execute([
        $kodeProvinsi
    ]);


    $provinsi = $cekProvinsi->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$provinsi) {

        http_response_code(404);

        response(
            false,
            "Provinsi tidak ditemukan",
            null
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Mengambil daftar kabupaten/kota
    |--------------------------------------------------------------------------
    */

    $queryKabupaten = $pdo->prepare(
        "
        SELECT
            kode_kabupaten,
            kode_provinsi,
            nama_kabupaten,
            synced_at

        FROM wilayah_kabupaten

        WHERE kode_provinsi = ?

        ORDER BY nama_kabupaten ASC
        "
    );


    $queryKabupaten->execute([
        $kodeProvinsi
    ]);


    $daftarKabupaten = $queryKabupaten->fetchAll(
        PDO::FETCH_ASSOC
    );


    response(
        true,
        "Daftar kabupaten/kota berhasil ditemukan",
        [
            "provinsi" => [
                "kode_provinsi" =>
                    $provinsi['kode_provinsi'],

                "nama_provinsi" =>
                    $provinsi['nama_provinsi']
            ],

            "total_data" =>
                count($daftarKabupaten),

            "kabupaten" =>
                $daftarKabupaten
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil daftar kabupaten/kota",
        [
            "error" => $e->getMessage()
        ]
    );
}