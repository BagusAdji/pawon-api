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
| Autentikasi
|--------------------------------------------------------------------------
|
| Untuk tahap pengembangan, merchant dan admin diperbolehkan.
| Setelah modul admin selesai, sebaiknya hanya role admin.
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
| Membaca body opsional
|--------------------------------------------------------------------------
|
| Body kosong:
| Sinkronkan semua provinsi.
|
| Body:
| {
|     "kode_provinsi": "33"
| }
|
| Hanya menyinkronkan kabupaten/kota Jawa Tengah.
|
*/

$rawInput = trim(
    file_get_contents("php://input")
);


if ($rawInput === '') {

    $data = [];

} else {

    $data = json_decode(
        $rawInput,
        true
    );


    if (!is_array($data)) {

        http_response_code(400);

        response(
            false,
            "Format JSON tidak valid"
        );
    }
}


$kodeProvinsiInput = null;


if (array_key_exists('kode_provinsi', $data)) {

    $kodeProvinsiInput = trim(
        (string) $data['kode_provinsi']
    );


    if ($kodeProvinsiInput === '') {

        http_response_code(422);

        response(
            false,
            "kode_provinsi tidak boleh kosong"
        );
    }


    if (strlen($kodeProvinsiInput) > 10) {

        http_response_code(422);

        response(
            false,
            "kode_provinsi maksimal 10 karakter"
        );
    }
}


/*
|--------------------------------------------------------------------------
| Konfigurasi API Ibnux
|--------------------------------------------------------------------------
*/

$baseUrlApi =
    "https://ibnux.github.io/data-indonesia/kabupaten";


/*
|--------------------------------------------------------------------------
| Fungsi mengambil JSON
|--------------------------------------------------------------------------
*/

function ambilJsonKabupaten($url)
{
    /*
     * Menggunakan cURL jika tersedia.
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

            $pesanError = curl_error($curl);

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


        if (
            $httpCode < 200 ||
            $httpCode >= 300
        ) {

            throw new RuntimeException(
                "API wilayah memberikan HTTP status " .
                $httpCode
            );
        }


        return $hasil;
    }


    /*
     * Fallback apabila cURL tidak tersedia.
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
| Sinkronisasi kabupaten/kota
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | Mengambil provinsi dari database lokal
    |--------------------------------------------------------------------------
    */

    if ($kodeProvinsiInput !== null) {

        $queryProvinsi = $pdo->prepare(
            "
            SELECT
                kode_provinsi,
                nama_provinsi

            FROM wilayah_provinsi

            WHERE kode_provinsi = ?

            LIMIT 1
            "
        );


        $queryProvinsi->execute([
            $kodeProvinsiInput
        ]);


        $provinsiTarget =
            $queryProvinsi->fetchAll(
                PDO::FETCH_ASSOC
            );

    } else {

        $queryProvinsi = $pdo->query(
            "
            SELECT
                kode_provinsi,
                nama_provinsi

            FROM wilayah_provinsi

            ORDER BY kode_provinsi ASC
            "
        );


        $provinsiTarget =
            $queryProvinsi->fetchAll(
                PDO::FETCH_ASSOC
            );
    }


    if (count($provinsiTarget) < 1) {

        http_response_code(404);

        response(
            false,
            $kodeProvinsiInput !== null
                ? "Kode provinsi tidak ditemukan"
                : "Data provinsi belum tersedia. Jalankan sync_provinsi.php terlebih dahulu"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Mengambil seluruh data dari API terlebih dahulu
    |--------------------------------------------------------------------------
    |
    | Proses HTTP dilakukan sebelum transaksi database agar tabel
    | tidak terkunci selama menunggu API eksternal.
    |
    */

    $semuaKabupaten = [];
    $ringkasanProvinsi = [];

    $totalDariApi = 0;
    $totalDilewati = 0;


    foreach (
        $provinsiTarget as $index => $provinsi
    ) {

        $kodeProvinsi = trim(
            (string) $provinsi['kode_provinsi']
        );


        $namaProvinsi = trim(
            (string) $provinsi['nama_provinsi']
        );


        $sumberApi =
            $baseUrlApi .
            "/" .
            rawurlencode($kodeProvinsi) .
            ".json";


        $rawResponse = ambilJsonKabupaten(
            $sumberApi
        );


        $daftarKabupaten = json_decode(
            $rawResponse,
            true
        );


        if (
            json_last_error() !== JSON_ERROR_NONE ||
            !is_array($daftarKabupaten)
        ) {

            throw new RuntimeException(
                "Response kabupaten untuk provinsi " .
                $namaProvinsi .
                " bukan JSON yang valid: " .
                json_last_error_msg()
            );
        }


        if (count($daftarKabupaten) < 1) {

            throw new RuntimeException(
                "Data kabupaten/kota untuk provinsi " .
                $namaProvinsi .
                " kosong"
            );
        }


        $totalValidProvinsi = 0;
        $totalDilewatiProvinsi = 0;


        foreach (
            $daftarKabupaten as $kabupaten
        ) {

            if (
                !is_array($kabupaten) ||
                !isset($kabupaten['id']) ||
                !isset($kabupaten['nama'])
            ) {

                $totalDilewati++;
                $totalDilewatiProvinsi++;

                continue;
            }


            $kodeKabupaten = trim(
                (string) $kabupaten['id']
            );


            $namaKabupaten = trim(
                (string) $kabupaten['nama']
            );


            if (
                $kodeKabupaten === '' ||
                $namaKabupaten === ''
            ) {

                $totalDilewati++;
                $totalDilewatiProvinsi++;

                continue;
            }


            if (strlen($kodeKabupaten) > 10) {

                $totalDilewati++;
                $totalDilewatiProvinsi++;

                continue;
            }


            if (strlen($namaKabupaten) > 150) {

                $totalDilewati++;
                $totalDilewatiProvinsi++;

                continue;
            }


            $rawJsonKabupaten = json_encode(
                $kabupaten,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            );


            if ($rawJsonKabupaten === false) {

                $totalDilewati++;
                $totalDilewatiProvinsi++;

                continue;
            }


            $semuaKabupaten[] = [
                'kode_kabupaten' =>
                    $kodeKabupaten,

                'kode_provinsi' =>
                    $kodeProvinsi,

                'nama_kabupaten' =>
                    $namaKabupaten,

                'sumber_api' =>
                    $sumberApi,

                'raw_json' =>
                    $rawJsonKabupaten
            ];


            $totalValidProvinsi++;
        }


        $totalDariApi +=
            count($daftarKabupaten);


        $ringkasanProvinsi[] = [
            'kode_provinsi' =>
                $kodeProvinsi,

            'nama_provinsi' =>
                $namaProvinsi,

            'total_dari_api' =>
                count($daftarKabupaten),

            'total_valid' =>
                $totalValidProvinsi,

            'total_dilewati' =>
                $totalDilewatiProvinsi
        ];


        /*
         * Jeda ringan agar request tidak dikirim terlalu cepat.
         */
        if (
            $index <
            count($provinsiTarget) - 1
        ) {

            usleep(100000);
        }
    }


    if (count($semuaKabupaten) < 1) {

        http_response_code(502);

        response(
            false,
            "Tidak ada data kabupaten/kota yang berhasil diproses"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Menyimpan data ke database
    |--------------------------------------------------------------------------
    */

    $simpanKabupaten = $pdo->prepare(
        "
        INSERT INTO wilayah_kabupaten
        (
            kode_kabupaten,
            kode_provinsi,
            nama_kabupaten,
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
            ?,
            CURRENT_TIMESTAMP
        )

        ON DUPLICATE KEY UPDATE
            kode_provinsi =
                VALUES(kode_provinsi),

            nama_kabupaten =
                VALUES(nama_kabupaten),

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


    foreach (
        $semuaKabupaten as $kabupaten
    ) {

        $simpanKabupaten->execute([
            $kabupaten['kode_kabupaten'],
            $kabupaten['kode_provinsi'],
            $kabupaten['nama_kabupaten'],
            $kabupaten['sumber_api'],
            $kabupaten['raw_json']
        ]);


        $totalDiproses++;
    }


    $pdo->commit();


    /*
    |--------------------------------------------------------------------------
    | Menghitung total dalam database
    |--------------------------------------------------------------------------
    */

    $totalDatabase = (int) $pdo
        ->query(
            "
            SELECT COUNT(*)
            FROM wilayah_kabupaten
            "
        )
        ->fetchColumn();


    response(
        true,
        "Sinkronisasi kabupaten/kota berhasil",
        [
            "mode_sinkronisasi" =>
                $kodeProvinsiInput !== null
                    ? "satu_provinsi"
                    : "semua_provinsi",

            "kode_provinsi" =>
                $kodeProvinsiInput,

            "total_provinsi_diproses" =>
                count($provinsiTarget),

            "total_dari_api" =>
                $totalDariApi,

            "total_diproses" =>
                $totalDiproses,

            "total_dilewati" =>
                $totalDilewati,

            "total_di_database" =>
                $totalDatabase,

            "ringkasan_provinsi" =>
                $ringkasanProvinsi,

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
        "Gagal mengambil data kabupaten/kota dari API Ibnux",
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
        "Gagal menyimpan data kabupaten/kota",
        [
            "error" => $e->getMessage()
        ]
    );
}