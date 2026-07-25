<?php
require_once __DIR__ . '/../helpers/cors.php';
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
| Filter opsional
|--------------------------------------------------------------------------
|
| Contoh:
| warung.php
| warung.php?q=ayam
| warung.php?kode_provinsi=33
| warung.php?kode_kabupaten=3307
| warung.php?page=1&limit=10
|| warung.php?status_dapur=normal
| warung.php?status_dapur=sibuk
| warung.php?status_dapur=tutup
| warung.php?q=ayam&status_dapur=normal
*/

$keyword = trim(
    (string) ($_GET['q'] ?? '')
);

$kodeProvinsi = trim(
    (string) ($_GET['kode_provinsi'] ?? '')
);

$kodeKabupaten = trim(
    (string) ($_GET['kode_kabupaten'] ?? '')
);

$statusDapur = strtolower(
    trim(
        (string) ($_GET['status_dapur'] ?? '')
    )
);

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);


$limit = filter_var(
    $_GET['limit'] ?? 10,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
            'max_range' => 100
        ]
    ]
);


if ($page === false) {
    $page = 1;
}


if ($limit === false) {
    $limit = 10;
}


$offset = ($page - 1) * $limit;


/*
|--------------------------------------------------------------------------
| Validasi filter
|--------------------------------------------------------------------------
*/

if (strlen($keyword) > 100) {

    http_response_code(422);

    response(
        false,
        "Kata pencarian maksimal 100 karakter"
    );
}


if (
    $kodeProvinsi !== '' &&
    strlen($kodeProvinsi) > 10
) {

    http_response_code(422);

    response(
        false,
        "kode_provinsi maksimal 10 karakter"
    );
}


if (
    $kodeKabupaten !== '' &&
    strlen($kodeKabupaten) > 10
) {

    http_response_code(422);

    response(
        false,
        "kode_kabupaten maksimal 10 karakter"
    );
}

$statusDapurDiizinkan = [
    'normal',
    'sibuk',
    'tutup'
];

if (
    $statusDapur !== '' &&
    !in_array(
        $statusDapur,
        $statusDapurDiizinkan,
        true
    )
) {
    http_response_code(422);

    response(
        false,
        "status_dapur harus normal, sibuk, atau tutup"
    );
}


/*
|--------------------------------------------------------------------------
| Mengambil daftar warung
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | Menyusun kondisi filter
    |--------------------------------------------------------------------------
    */

    $where = [
        "w.is_active = 1"
    ];

    $parameters = [];


    if ($keyword !== '') {

        $where[] = "
            (
                w.nama_warung LIKE ?
                OR w.deskripsi LIKE ?
                OR w.alamat_lengkap LIKE ?
            )
        ";

        $keywordLike = "%" . $keyword . "%";

        $parameters[] = $keywordLike;
        $parameters[] = $keywordLike;
        $parameters[] = $keywordLike;
    }


    if ($kodeProvinsi !== '') {

        $where[] = "w.kode_provinsi = ?";

        $parameters[] = $kodeProvinsi;
    }


    if ($kodeKabupaten !== '') {

        $where[] = "w.kode_kabupaten = ?";

        $parameters[] = $kodeKabupaten;
    }

    if ($statusDapur !== '') {

        $where[] = "w.status_dapur = ?";

        $parameters[] = $statusDapur;
    }

    $whereSql = implode(
        " AND ",
        $where
    );


    /*
    |--------------------------------------------------------------------------
    | Menghitung total data
    |--------------------------------------------------------------------------
    */

    $queryTotal = $pdo->prepare(
        "
        SELECT COUNT(*)

        FROM warung AS w

        WHERE {$whereSql}
        "
    );


    $queryTotal->execute(
        $parameters
    );


    $totalData = (int) $queryTotal->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Mengambil daftar warung dan antrean aktif
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            w.id,
            w.nama_warung,
            w.deskripsi,
            w.no_hp_warung,
            w.kode_provinsi,
            wp.nama_provinsi,
            w.kode_kabupaten,
            wk.nama_kabupaten,
            w.alamat_lengkap,
            w.kode_pos,
            w.latitude,
            w.longitude,
            w.jam_buka,
            w.jam_tutup,
            w.waktu_rata_rata_pesanan,
            w.status_dapur,
            w.foto_warung,

            (
                SELECT COUNT(*)

                FROM pesanan AS ps

                WHERE
                    ps.warung_id = w.id
                    AND ps.tanggal_antrean = CURDATE()
                    AND ps.status = 'diproses'
            ) AS antrean_aktif,

            (
                SELECT COUNT(*)

                FROM menu AS m

                WHERE
                    m.warung_id = w.id
                    AND m.status = 1
            ) AS total_menu_tersedia

        FROM warung AS w

        LEFT JOIN wilayah_provinsi AS wp
            ON wp.kode_provinsi = w.kode_provinsi

        LEFT JOIN wilayah_kabupaten AS wk
            ON wk.kode_kabupaten = w.kode_kabupaten

        WHERE {$whereSql}

        ORDER BY
            CASE
                WHEN w.status_dapur = 'normal' THEN 0
                WHEN w.status_dapur = 'sibuk' THEN 1
                ELSE 2
            END ASC,

            w.nama_warung ASC

        LIMIT {$limit}
        OFFSET {$offset}
    ";


    $query = $pdo->prepare($sql);

    $query->execute(
        $parameters
    );


    $daftarWarung = $query->fetchAll(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Normalisasi dan hitung EWT
    |--------------------------------------------------------------------------
    */

    foreach ($daftarWarung as &$warung) {

        $warung['id'] =
            (int) $warung['id'];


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


        $warung['antrean_aktif'] =
            (int) $warung['antrean_aktif'];


        $warung['total_menu_tersedia'] =
            (int) $warung['total_menu_tersedia'];


        /*
         * Perhitungan EWT sesuai PRD:
         *
         * normal = antrean × waktu rata-rata
         * sibuk  = antrean × waktu rata-rata × 2
         * tutup  = tidak dihitung
         */

        if ($warung['status_dapur'] === 'tutup') {

            $estimasiMenit = null;
            $estimasiLabel = "Tutup sementara";
        } else {

            $pengaliStatus =
                $warung['status_dapur'] === 'sibuk'
                ? 2
                : 1;


            $estimasiMenit =
                $warung['antrean_aktif'] *
                $warung['waktu_rata_rata_pesanan'] *
                $pengaliStatus;


            $estimasiLabel =
                $estimasiMenit . " menit";
        }


        $warung['estimasi_waktu_tunggu_menit'] =
            $estimasiMenit;


        $warung['estimasi_label'] =
            $estimasiLabel;
    }


    unset($warung);


    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */

    $totalHalaman =
        $totalData > 0
        ? (int) ceil($totalData / $limit)
        : 0;


    response(
        true,
        "Daftar warung berhasil ditemukan",
        [
            "filter" => [
                "q" =>
                $keyword !== ''
                    ? $keyword
                    : null,

                "kode_provinsi" =>
                $kodeProvinsi !== ''
                    ? $kodeProvinsi
                    : null,

                "kode_kabupaten" =>
                $kodeKabupaten !== ''
                    ? $kodeKabupaten
                    : null,

                "status_dapur" =>
                $statusDapur !== ''
                    ? $statusDapur
                    : null
            ],

            "pagination" => [
                "page" =>
                $page,

                "limit" =>
                $limit,

                "total_data" =>
                $totalData,

                "total_halaman" =>
                $totalHalaman
            ],

            "warung" =>
            $daftarWarung
        ]
    );
} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil daftar warung",
        [
            "error" => $e->getMessage()
        ]
    );
}
