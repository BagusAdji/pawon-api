<?php
require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";


/*
|--------------------------------------------------------------------------
| Validasi method
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    response(
        false,
        "Method harus POST"
    );
}


/*
|--------------------------------------------------------------------------
| Autentikasi pengguna
|--------------------------------------------------------------------------
|
| Untuk tahap pengembangan, merchant dan admin diperbolehkan melakukan
| sinkronisasi. Setelah modul admin tersedia, sebaiknya hanya admin.
|
*/

$user = auth();


$roleDiizinkan = [
    'merchant',
    'admin'
];


if (
    !in_array(
        $user['role'],
        $roleDiizinkan,
        true
    )
) {

    http_response_code(403);

    response(
        false,
        "Anda tidak memiliki akses untuk sinkronisasi wilayah"
    );
}


/*
|--------------------------------------------------------------------------
| Konfigurasi API Ibnux
|--------------------------------------------------------------------------
*/

$sumberApi =
    "https://ibnux.github.io/data-indonesia/provinsi.json";


/*
|--------------------------------------------------------------------------
| Fungsi mengambil JSON dari API eksternal
|--------------------------------------------------------------------------
*/

function ambilJsonWilayah($url)
{
    /*
     * Gunakan cURL jika tersedia.
     */
    if (function_exists('curl_init')) {

        $curl = curl_init($url);


        curl_setopt_array(
            $curl,
            [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json'
                ],
                CURLOPT_USERAGENT =>
                    'PAWON-Wilayah-Sync/1.0'
            ]
        );


        $hasil = curl_exec($curl);


        if ($hasil === false) {

            $pesanError =
                curl_error($curl);

            curl_close($curl);


            throw new RuntimeException(
                "Gagal menghubungi API wilayah: " .
                $pesanError
            );
        }


        $httpCode = curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );


        curl_close($curl);


        if ($httpCode < 200 || $httpCode >= 300) {

            throw new RuntimeException(
                "API wilayah memberikan HTTP status " .
                $httpCode
            );
        }


        return $hasil;
    }


    /*
     * Fallback apabila ekstensi cURL tidak tersedia.
     */
    $context = stream_context_create(
        [
            'http' => [
                'method' => 'GET',
                'timeout' => 30,
                'header' =>
                    "Accept: application/json\r\n" .
                    "User-Agent: PAWON-Wilayah-Sync/1.0\r\n"
            ]
        ]
    );


    $hasil = @file_get_contents(
        $url,
        false,
        $context
    );


    if ($hasil === false) {

        throw new RuntimeException(
            "Gagal mengambil data dari API wilayah"
        );
    }


    return $hasil;
}


/*
|--------------------------------------------------------------------------
| Sinkronisasi provinsi
|--------------------------------------------------------------------------
*/

try {

    /*
     * Ambil JSON dari API Ibnux.
     */
    $rawResponse = ambilJsonWilayah(
        $sumberApi
    );


    $daftarProvinsi = json_decode(
        $rawResponse,
        true
    );


    if (
        json_last_error() !== JSON_ERROR_NONE ||
        !is_array($daftarProvinsi)
    ) {

        http_response_code(502);

        response(
            false,
            "Response API provinsi bukan JSON yang valid",
            [
                "json_error" =>
                    json_last_error_msg()
            ]
        );
    }


    if (count($daftarProvinsi) < 1) {

        http_response_code(502);

        response(
            false,
            "Data provinsi dari API kosong"
        );
    }


    /*
     * Query upsert:
     * - Jika kode belum ada, INSERT.
     * - Jika kode sudah ada, UPDATE.
     */
    $simpanProvinsi = $pdo->prepare(
        "
        INSERT INTO wilayah_provinsi
        (
            kode_provinsi,
            nama_provinsi,
            sumber_api,
            raw_json,
            synced_at
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            CURRENT_TIMESTAMP
        )

        ON DUPLICATE KEY UPDATE
            nama_provinsi =
                VALUES(nama_provinsi),

            sumber_api =
                VALUES(sumber_api),

            raw_json =
                VALUES(raw_json),

            synced_at =
                CURRENT_TIMESTAMP
        "
    );


    $pdo->beginTransaction();


    $totalDiproses = 0;
    $totalDilewati = 0;


    foreach ($daftarProvinsi as $provinsi) {

        /*
         * Pastikan setiap item memiliki id dan nama.
         */
        if (
            !is_array($provinsi) ||
            !isset($provinsi['id']) ||
            !isset($provinsi['nama'])
        ) {

            $totalDilewati++;

            continue;
        }


        $kodeProvinsi = trim(
            (string) $provinsi['id']
        );


        $namaProvinsi = trim(
            (string) $provinsi['nama']
        );


        if (
            $kodeProvinsi === '' ||
            $namaProvinsi === ''
        ) {

            $totalDilewati++;

            continue;
        }


        if (strlen($kodeProvinsi) > 10) {

            $totalDilewati++;

            continue;
        }


        if (strlen($namaProvinsi) > 100) {

            $totalDilewati++;

            continue;
        }


        $rawJsonProvinsi = json_encode(
            $provinsi,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );


        if ($rawJsonProvinsi === false) {

            $totalDilewati++;

            continue;
        }


        $simpanProvinsi->execute([
            $kodeProvinsi,
            $namaProvinsi,
            $sumberApi,
            $rawJsonProvinsi
        ]);


        $totalDiproses++;
    }


    /*
     * Jangan commit jika tidak ada satu pun
     * provinsi yang berhasil diproses.
     */
    if ($totalDiproses < 1) {

        $pdo->rollBack();


        http_response_code(502);

        response(
            false,
            "Tidak ada data provinsi yang berhasil diproses"
        );
    }


    $pdo->commit();


    /*
     * Hitung data yang saat ini tersimpan di database.
     */
    $totalDatabase = (int) $pdo
        ->query(
            "
            SELECT COUNT(*)
            FROM wilayah_provinsi
            "
        )
        ->fetchColumn();


    response(
        true,
        "Sinkronisasi provinsi berhasil",
        [
            "sumber_api" =>
                $sumberApi,

            "total_dari_api" =>
                count($daftarProvinsi),

            "total_diproses" =>
                $totalDiproses,

            "total_dilewati" =>
                $totalDilewati,

            "total_di_database" =>
                $totalDatabase,

            "disinkronkan_oleh" => [
                "id" =>
                    (int) $user['id'],

                "nama_lengkap" =>
                    $user['nama_lengkap'],

                "role" =>
                    $user['role']
            ]
        ]
    );

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }


    http_response_code(502);

    response(
        false,
        "Gagal mengambil data dari API Ibnux",
        [
            "error" => $e->getMessage()
        ]
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }


    http_response_code(500);

    response(
        false,
        "Gagal menyimpan data provinsi",
        [
            "error" => $e->getMessage()
        ]
    );
}