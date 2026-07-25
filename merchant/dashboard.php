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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    http_response_code(405);

    response(
        false,
        "Method harus GET"
    );
}


/*
|--------------------------------------------------------------------------
| Autentikasi merchant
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


try {

    /*
    |--------------------------------------------------------------------------
    | Mengambil data warung merchant
    |--------------------------------------------------------------------------
    */

    $queryWarung = $pdo->prepare(
        "
        SELECT
            w.id,
            w.user_id,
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
            w.updated_at

        FROM warung AS w

        LEFT JOIN wilayah_provinsi AS wp
            ON wp.kode_provinsi = w.kode_provinsi

        LEFT JOIN wilayah_kabupaten AS wk
            ON wk.kode_kabupaten = w.kode_kabupaten

        WHERE w.user_id = ?

        LIMIT 1
        "
    );


    $queryWarung->execute([
        $userId
    ]);


    $warung = $queryWarung->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$warung) {

        http_response_code(404);

        response(
            false,
            "Data warung belum tersedia"
        );
    }


    $warungId = (int) $warung['id'];


    /*
    |--------------------------------------------------------------------------
    | Mengambil tanggal dan waktu database
    |--------------------------------------------------------------------------
    |
    | Menggunakan tanggal database agar konsisten dengan CURDATE()
    | yang digunakan pada modul pesanan.
    |
    */

    $queryWaktu = $pdo->query(
        "
        SELECT
            CURDATE() AS tanggal_hari_ini,
            NOW() AS waktu_server
        "
    );


    $waktuDatabase = $queryWaktu->fetch(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Ringkasan pesanan hari ini
    |--------------------------------------------------------------------------
    */

    $queryRingkasanPesanan = $pdo->prepare(
        "
        SELECT
            COUNT(*) AS total_pesanan,

            SUM(
                CASE
                    WHEN status = 'diproses'
                    THEN 1
                    ELSE 0
                END
            ) AS total_diproses,

            SUM(
                CASE
                    WHEN status = 'selesai'
                    THEN 1
                    ELSE 0
                END
            ) AS total_selesai,

            SUM(
                CASE
                    WHEN status = 'dibatalkan'
                    THEN 1
                    ELSE 0
                END
            ) AS total_dibatalkan,

            SUM(
                CASE
                    WHEN status != 'dibatalkan'
                    THEN 1
                    ELSE 0
                END
            ) AS total_transaksi_valid,

            COALESCE(
                SUM(
                    CASE
                        WHEN status != 'dibatalkan'
                        THEN total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS omzet_non_batal,

            COALESCE(
                SUM(
                    CASE
                        WHEN status = 'selesai'
                        THEN total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS omzet_pesanan_selesai,

            COALESCE(
                SUM(
                    CASE
                        WHEN status = 'dibatalkan'
                        THEN total_harga
                        ELSE 0
                    END
                ),
                0
            ) AS nominal_dibatalkan

        FROM pesanan

        WHERE
            warung_id = ?
            AND tanggal_antrean = CURDATE()
        "
    );


    $queryRingkasanPesanan->execute([
        $warungId
    ]);


    $ringkasanPesanan = $queryRingkasanPesanan->fetch(
        PDO::FETCH_ASSOC
    );


    $totalPesanan =
        (int) $ringkasanPesanan['total_pesanan'];

    $totalDiproses =
        (int) $ringkasanPesanan['total_diproses'];

    $totalSelesai =
        (int) $ringkasanPesanan['total_selesai'];

    $totalDibatalkan =
        (int) $ringkasanPesanan['total_dibatalkan'];

    $totalTransaksiValid =
        (int) $ringkasanPesanan['total_transaksi_valid'];

    $omzetNonBatal =
        (float) $ringkasanPesanan['omzet_non_batal'];

    $omzetPesananSelesai =
        (float) $ringkasanPesanan['omzet_pesanan_selesai'];

    $nominalDibatalkan =
        (float) $ringkasanPesanan['nominal_dibatalkan'];


    $rataRataTransaksi =
        $totalTransaksiValid > 0
            ? $omzetNonBatal / $totalTransaksiValid
            : 0;


    /*
    |--------------------------------------------------------------------------
    | Ringkasan pembayaran hari ini
    |--------------------------------------------------------------------------
    |
    | Pesanan dibatalkan tidak dihitung sebagai transaksi pembayaran.
    |
    */

    $queryPembayaran = $pdo->prepare(
        "
        SELECT
            metode_pembayaran,
            COUNT(*) AS total_transaksi,
            COALESCE(SUM(total_harga), 0) AS total_nominal

        FROM pesanan

        WHERE
            warung_id = ?
            AND tanggal_antrean = CURDATE()
            AND status != 'dibatalkan'

        GROUP BY metode_pembayaran
        "
    );


    $queryPembayaran->execute([
        $warungId
    ]);


    $hasilPembayaran = $queryPembayaran->fetchAll(
        PDO::FETCH_ASSOC
    );


    $ringkasanPembayaran = [
        "cash" => [
            "total_transaksi" => 0,
            "total_nominal" => 0
        ],
        "qris" => [
            "total_transaksi" => 0,
            "total_nominal" => 0
        ]
    ];


    foreach ($hasilPembayaran as $pembayaran) {

        $metode =
            strtolower(
                (string) $pembayaran['metode_pembayaran']
            );


        if (
            array_key_exists(
                $metode,
                $ringkasanPembayaran
            )
        ) {

            $ringkasanPembayaran[$metode] = [
                "total_transaksi" =>
                    (int) $pembayaran['total_transaksi'],

                "total_nominal" =>
                    (float) $pembayaran['total_nominal']
            ];
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Ringkasan kategori
    |--------------------------------------------------------------------------
    */

    $queryKategori = $pdo->prepare(
        "
        SELECT
            COUNT(*) AS total_kategori,

            SUM(
                CASE
                    WHEN is_active = 1
                    THEN 1
                    ELSE 0
                END
            ) AS total_kategori_aktif,

            SUM(
                CASE
                    WHEN is_active = 0
                    THEN 1
                    ELSE 0
                END
            ) AS total_kategori_nonaktif

        FROM kategori_menu

        WHERE warung_id = ?
        "
    );


    $queryKategori->execute([
        $warungId
    ]);


    $ringkasanKategori = $queryKategori->fetch(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Ringkasan menu
    |--------------------------------------------------------------------------
    */

    $queryMenu = $pdo->prepare(
        "
        SELECT
            COUNT(*) AS total_menu,

            SUM(
                CASE
                    WHEN status = 1
                    THEN 1
                    ELSE 0
                END
            ) AS total_menu_tersedia,

            SUM(
                CASE
                    WHEN status = 0
                    THEN 1
                    ELSE 0
                END
            ) AS total_menu_habis,

            SUM(
                CASE
                    WHEN kategori_id IS NULL
                    THEN 1
                    ELSE 0
                END
            ) AS total_tanpa_kategori

        FROM menu

        WHERE warung_id = ?
        "
    );


    $queryMenu->execute([
        $warungId
    ]);


    $ringkasanMenu = $queryMenu->fetch(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Menu terlaris hari ini
    |--------------------------------------------------------------------------
    |
    | Pesanan yang dibatalkan tidak dihitung.
    |
    */

    $queryMenuTerlaris = $pdo->prepare(
        "
        SELECT
            dp.menu_id,
            dp.nama_menu,

            SUM(dp.jumlah) AS total_terjual,

            COUNT(
                DISTINCT dp.pesanan_id
            ) AS total_pesanan,

            COALESCE(
                SUM(dp.subtotal),
                0
            ) AS total_penjualan

        FROM detail_pesanan AS dp

        INNER JOIN pesanan AS p
            ON p.id = dp.pesanan_id

        WHERE
            p.warung_id = ?
            AND p.tanggal_antrean = CURDATE()
            AND p.status != 'dibatalkan'

        GROUP BY
            dp.menu_id,
            dp.nama_menu

        ORDER BY
            total_terjual DESC,
            total_penjualan DESC,
            dp.nama_menu ASC

        LIMIT 5
        "
    );


    $queryMenuTerlaris->execute([
        $warungId
    ]);


    $menuTerlaris = $queryMenuTerlaris->fetchAll(
        PDO::FETCH_ASSOC
    );


    foreach ($menuTerlaris as &$menu) {

        $menu['menu_id'] =
            $menu['menu_id'] !== null
                ? (int) $menu['menu_id']
                : null;

        $menu['total_terjual'] =
            (int) $menu['total_terjual'];

        $menu['total_pesanan'] =
            (int) $menu['total_pesanan'];

        $menu['total_penjualan'] =
            (float) $menu['total_penjualan'];
    }


    unset($menu);


    /*
    |--------------------------------------------------------------------------
    | Pesanan terbaru hari ini
    |--------------------------------------------------------------------------
    */

    $queryPesananTerbaru = $pdo->prepare(
        "
        SELECT
            p.id,
            p.kode_pesanan,
            p.tanggal_antrean,
            p.nomor_antrean,
            p.nama_pelanggan,
            p.total_harga,
            p.metode_pembayaran,
            p.status,
            p.catatan,
            p.selesai_at,
            p.created_at,
            p.updated_at,

            COALESCE(
                (
                    SELECT SUM(dp.jumlah)

                    FROM detail_pesanan AS dp

                    WHERE dp.pesanan_id = p.id
                ),
                0
            ) AS total_item

        FROM pesanan AS p

        WHERE
            p.warung_id = ?
            AND p.tanggal_antrean = CURDATE()

        ORDER BY
            p.created_at DESC,
            p.id DESC

        LIMIT 5
        "
    );


    $queryPesananTerbaru->execute([
        $warungId
    ]);


    $pesananTerbaru = $queryPesananTerbaru->fetchAll(
        PDO::FETCH_ASSOC
    );


    foreach ($pesananTerbaru as &$pesanan) {

        $pesanan['id'] =
            (int) $pesanan['id'];

        $pesanan['nomor_antrean'] =
            (int) $pesanan['nomor_antrean'];

        $pesanan['total_harga'] =
            (float) $pesanan['total_harga'];

        $pesanan['total_item'] =
            (int) $pesanan['total_item'];


        if ($pesanan['status'] === 'diproses') {

            $pesanan['status_label'] =
                "Diproses";

        } elseif ($pesanan['status'] === 'selesai') {

            $pesanan['status_label'] =
                "Selesai";

        } else {

            $pesanan['status_label'] =
                "Dibatalkan";
        }


        $pesanan['metode_pembayaran_label'] =
            $pesanan['metode_pembayaran'] === 'qris'
                ? "QRIS"
                : "Cash";
    }


    unset($pesanan);


    /*
    |--------------------------------------------------------------------------
    | Menghitung antrean dan estimasi waktu tunggu
    |--------------------------------------------------------------------------
    |
    | Antrean aktif sama dengan jumlah pesanan berstatus diproses.
    |
    | normal = antrean × waktu rata-rata
    | sibuk  = antrean × waktu rata-rata × 2
    | tutup  = estimasi tidak dihitung
    |
    */

    $antreanAktif =
        $totalDiproses;

    $waktuRataRata =
        (int) $warung['waktu_rata_rata_pesanan'];

    $statusDapur =
        $warung['status_dapur'];


    if ($statusDapur === 'tutup') {

        $pengaliStatus = null;
        $estimasiMenit = null;
        $estimasiLabel = "Tutup sementara";
        $statusDapurLabel = "Tutup";

    } elseif ($statusDapur === 'sibuk') {

        $pengaliStatus = 2;

        $estimasiMenit =
            $antreanAktif *
            $waktuRataRata *
            $pengaliStatus;

        $estimasiLabel =
            $estimasiMenit . " menit";

        $statusDapurLabel =
            "Sibuk";

    } else {

        $pengaliStatus = 1;

        $estimasiMenit =
            $antreanAktif *
            $waktuRataRata;

        $estimasiLabel =
            $estimasiMenit . " menit";

        $statusDapurLabel =
            "Normal";
    }


    /*
    |--------------------------------------------------------------------------
    | Normalisasi data warung
    |--------------------------------------------------------------------------
    */

    $warung['id'] =
        (int) $warung['id'];

    $warung['user_id'] =
        (int) $warung['user_id'];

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


    /*
    |--------------------------------------------------------------------------
    | Response dashboard
    |--------------------------------------------------------------------------
    */

    response(
        true,
        "Dashboard merchant berhasil ditemukan",
        [
            "tanggal_dashboard" =>
                $waktuDatabase['tanggal_hari_ini'],

            "waktu_server" =>
                $waktuDatabase['waktu_server'],

            "merchant" => [
                "id" =>
                    $userId,

                "nama_lengkap" =>
                    $user['nama_lengkap'],

                "email" =>
                    $user['email'] ?? null,

                "role" =>
                    $user['role']
            ],

            "warung" =>
                $warung,

            "operasional" => [
                "is_active" =>
                    $warung['is_active'],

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

                "pengali_status" =>
                    $pengaliStatus,

                "estimasi_waktu_tunggu_menit" =>
                    $estimasiMenit,

                "estimasi_label" =>
                    $estimasiLabel
            ],

            "ringkasan_pesanan_hari_ini" => [
                "total_pesanan" =>
                    $totalPesanan,

                "diproses" =>
                    $totalDiproses,

                "selesai" =>
                    $totalSelesai,

                "dibatalkan" =>
                    $totalDibatalkan,

                "total_transaksi_non_batal" =>
                    $totalTransaksiValid
            ],

            "ringkasan_keuangan_hari_ini" => [
                "omzet_non_batal" =>
                    $omzetNonBatal,

                "omzet_pesanan_selesai" =>
                    $omzetPesananSelesai,

                "nominal_dibatalkan" =>
                    $nominalDibatalkan,

                "rata_rata_transaksi" =>
                    round(
                        $rataRataTransaksi,
                        2
                    ),

                "pembayaran" =>
                    $ringkasanPembayaran
            ],

            "ringkasan_kategori" => [
                "total_kategori" =>
                    (int) $ringkasanKategori[
                        'total_kategori'
                    ],

                "kategori_aktif" =>
                    (int) $ringkasanKategori[
                        'total_kategori_aktif'
                    ],

                "kategori_nonaktif" =>
                    (int) $ringkasanKategori[
                        'total_kategori_nonaktif'
                    ]
            ],

            "ringkasan_menu" => [
                "total_menu" =>
                    (int) $ringkasanMenu[
                        'total_menu'
                    ],

                "menu_tersedia" =>
                    (int) $ringkasanMenu[
                        'total_menu_tersedia'
                    ],

                "menu_habis" =>
                    (int) $ringkasanMenu[
                        'total_menu_habis'
                    ],

                "menu_tanpa_kategori" =>
                    (int) $ringkasanMenu[
                        'total_tanpa_kategori'
                    ]
            ],

            "menu_terlaris_hari_ini" =>
                $menuTerlaris,

            "pesanan_terbaru_hari_ini" =>
                $pesananTerbaru
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil dashboard merchant",
        [
            "error" => $e->getMessage()
        ]
    );
}