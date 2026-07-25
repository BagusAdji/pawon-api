<?php
require_once __DIR__ . '/../helpers/cors.php';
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


$warungId = filter_var(
    $_GET['warung_id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);


if ($warungId === false) {

    http_response_code(422);

    response(
        false,
        "warung_id wajib diisi dengan angka yang valid"
    );
}


$warungId = (int) $warungId;


try {

    /*
    |--------------------------------------------------------------------------
    | Mengambil profil warung
    |--------------------------------------------------------------------------
    */

    $queryWarung = $pdo->prepare(
        "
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
            w.is_active,
            w.created_at,
            w.updated_at,

            (
                SELECT COUNT(*)

                FROM pesanan AS p

                WHERE
                    p.warung_id = w.id
                    AND p.tanggal_antrean = CURDATE()
                    AND p.status = 'diproses'
            ) AS antrean_aktif

        FROM warung AS w

        LEFT JOIN wilayah_provinsi AS wp
            ON wp.kode_provinsi = w.kode_provinsi

        LEFT JOIN wilayah_kabupaten AS wk
            ON wk.kode_kabupaten = w.kode_kabupaten

        WHERE
            w.id = ?
            AND w.is_active = 1

        LIMIT 1
        "
    );


    $queryWarung->execute([
        $warungId
    ]);


    $warung = $queryWarung->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$warung) {

        http_response_code(404);

        response(
            false,
            "Warung tidak ditemukan atau sedang dinonaktifkan"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Mengambil menu publik
    |--------------------------------------------------------------------------
    |
    | Menu dengan kategori nonaktif tidak ditampilkan.
    | Menu tanpa kategori tetap ditampilkan.
    |
    */

    $queryMenu = $pdo->prepare(
        "
        SELECT
            m.id,
            m.warung_id,
            m.kategori_id,

            km.nama_kategori,
            km.urutan AS kategori_urutan,
            km.is_active AS kategori_is_active,

            m.nama_menu,
            m.deskripsi,
            m.harga,
            m.status,
            m.foto_menu,
            m.created_at,
            m.updated_at

        FROM menu AS m

        LEFT JOIN kategori_menu AS km
            ON
                km.id = m.kategori_id
                AND km.warung_id = m.warung_id

        WHERE
            m.warung_id = ?

            AND
            (
                m.kategori_id IS NULL
                OR km.is_active = 1
            )

        ORDER BY
            CASE
                WHEN m.kategori_id IS NULL THEN 1
                ELSE 0
            END ASC,

            COALESCE(km.urutan, 999999) ASC,
            km.nama_kategori ASC,
            m.status DESC,
            m.nama_menu ASC
        "
    );


    $queryMenu->execute([
        $warungId
    ]);


    $daftarMenu = $queryMenu->fetchAll(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Normalisasi dan pengelompokan menu
    |--------------------------------------------------------------------------
    */

    $kategoriMenu = [];

    $totalMenuTersedia = 0;
    $totalMenuHabis = 0;


    foreach ($daftarMenu as &$menu) {

        $menu['id'] =
            (int) $menu['id'];

        $menu['warung_id'] =
            (int) $menu['warung_id'];

        $menu['kategori_id'] =
            $menu['kategori_id'] !== null
                ? (int) $menu['kategori_id']
                : null;

        $menu['kategori_urutan'] =
            $menu['kategori_urutan'] !== null
                ? (int) $menu['kategori_urutan']
                : null;

        $menu['kategori_is_active'] =
            $menu['kategori_is_active'] !== null
                ? (bool) $menu['kategori_is_active']
                : null;

        $menu['harga'] =
            (float) $menu['harga'];

        $menu['status'] =
            (bool) $menu['status'];

        $menu['status_label'] =
            $menu['status']
                ? "tersedia"
                : "habis";

        $menu['kategori_label'] =
            $menu['kategori_id'] !== null
                ? $menu['nama_kategori']
                : "Tanpa Kategori";


        if ($menu['status']) {
            $totalMenuTersedia++;
        } else {
            $totalMenuHabis++;
        }


        /*
         * Menentukan key untuk pengelompokan.
         */
        $groupKey =
            $menu['kategori_id'] !== null
                ? "kategori_" . $menu['kategori_id']
                : "tanpa_kategori";


        if (!isset($kategoriMenu[$groupKey])) {

            $kategoriMenu[$groupKey] = [
                "id" =>
                    $menu['kategori_id'],

                "nama_kategori" =>
                    $menu['kategori_label'],

                "urutan" =>
                    $menu['kategori_urutan'],

                "is_active" =>
                    $menu['kategori_is_active'],

                "total_menu" =>
                    0,

                "total_menu_tersedia" =>
                    0,

                "total_menu_habis" =>
                    0,

                "menu" =>
                    []
            ];
        }


        $kategoriMenu[$groupKey]['total_menu']++;


        if ($menu['status']) {

            $kategoriMenu[$groupKey]
                ['total_menu_tersedia']++;

        } else {

            $kategoriMenu[$groupKey]
                ['total_menu_habis']++;
        }


        $kategoriMenu[$groupKey]['menu'][] = [
            "id" =>
                $menu['id'],

            "warung_id" =>
                $menu['warung_id'],

            "nama_menu" =>
                $menu['nama_menu'],

            "deskripsi" =>
                $menu['deskripsi'],

            "harga" =>
                $menu['harga'],

            "status" =>
                $menu['status'],

            "status_label" =>
                $menu['status_label'],

            "foto_menu" =>
                $menu['foto_menu'],

            "created_at" =>
                $menu['created_at'],

            "updated_at" =>
                $menu['updated_at']
        ];
    }


    unset($menu);


    $kategoriMenu = array_values(
        $kategoriMenu
    );


    /*
    |--------------------------------------------------------------------------
    | Normalisasi warung
    |--------------------------------------------------------------------------
    */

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
        (int) $warung[
            'waktu_rata_rata_pesanan'
        ];


    $warung['antrean_aktif'] =
        (int) $warung['antrean_aktif'];


    $warung['is_active'] =
        (bool) $warung['is_active'];


    /*
    |--------------------------------------------------------------------------
    | Menghitung estimasi waktu tunggu
    |--------------------------------------------------------------------------
    */

    $statusDapur =
        $warung['status_dapur'];


    $antreanAktif =
        $warung['antrean_aktif'];


    $waktuRataRata =
        $warung['waktu_rata_rata_pesanan'];


    if ($statusDapur === 'tutup') {

        $estimasiMenit = null;
        $estimasiLabel = "Tutup sementara";
        $statusDapurLabel = "Tutup";

    } elseif ($statusDapur === 'sibuk') {

        $estimasiMenit =
            $antreanAktif *
            $waktuRataRata *
            2;

        $estimasiLabel =
            $estimasiMenit . " menit";

        $statusDapurLabel =
            "Sibuk";

    } else {

        $estimasiMenit =
            $antreanAktif *
            $waktuRataRata;

        $estimasiLabel =
            $estimasiMenit . " menit";

        $statusDapurLabel =
            "Normal";
    }


    unset(
        $warung['antrean_aktif']
    );


    /*
    |--------------------------------------------------------------------------
    | Response
    |--------------------------------------------------------------------------
    */

    response(
        true,
        "Detail warung berhasil ditemukan",
        [
            "warung" =>
                $warung,

            "operasional" => [
                "jam_buka" =>
                    $warung['jam_buka'],

                "jam_tutup" =>
                    $warung['jam_tutup'],

                "status_dapur" =>
                    $statusDapur,

                "status_dapur_label" =>
                    $statusDapurLabel
            ],

            "antrean" => [
                "antrean_aktif" =>
                    $antreanAktif,

                "waktu_rata_rata_pesanan" =>
                    $waktuRataRata,

                "estimasi_waktu_tunggu_menit" =>
                    $estimasiMenit,

                "estimasi_label" =>
                    $estimasiLabel
            ],

            "ringkasan_menu" => [
                "total_kategori" =>
                    count($kategoriMenu),

                "total_menu" =>
                    count($daftarMenu),

                "total_menu_tersedia" =>
                    $totalMenuTersedia,

                "total_menu_habis" =>
                    $totalMenuHabis
            ],

            /*
             * Daftar datar untuk kompatibilitas Flutter lama.
             */
            "menu" =>
                $daftarMenu,

            /*
             * Daftar berkelompok untuk tampilan berdasarkan kategori.
             */
            "kategori_menu" =>
                $kategoriMenu
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil detail warung",
        [
            "error" => $e->getMessage()
        ]
    );
}