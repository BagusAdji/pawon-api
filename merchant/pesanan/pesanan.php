<?php

require_once __DIR__
    . "/../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../helpers/response.php";
require_once __DIR__ . "/../../middleware/auth.php";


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


/*
|--------------------------------------------------------------------------
| Filter status
|--------------------------------------------------------------------------
|
| Contoh:
|
| pesanan.php
| pesanan.php?status=diproses
| pesanan.php?status=selesai
| pesanan.php?status=dibatalkan
| pesanan.php?status=semua
|
*/

$statusFilter = strtolower(
    trim(
        (string) ($_GET['status'] ?? 'diproses')
    )
);


$statusDiizinkan = [
    'diproses',
    'selesai',
    'dibatalkan',
    'semua'
];


if (
    !in_array(
        $statusFilter,
        $statusDiizinkan,
        true
    )
) {

    http_response_code(422);

    response(
        false,
        "Status hanya boleh diproses, selesai, dibatalkan, atau semua"
    );
}


/*
|--------------------------------------------------------------------------
| Proses mengambil daftar pesanan
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | Mengambil warung milik merchant
    |--------------------------------------------------------------------------
    */

    $queryWarung = $pdo->prepare(
        "
        SELECT
            id,
            nama_warung,
            status_dapur,
            waktu_rata_rata_pesanan,
            is_active

        FROM warung

        WHERE user_id = ?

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
            "Data warung belum tersedia",
            null
        );
    }


    $warungId = (int) $warung['id'];


    /*
    |--------------------------------------------------------------------------
    | Mengambil tanggal dari database server
    |--------------------------------------------------------------------------
    */

    $tanggalHariIni = $pdo
        ->query("SELECT CURDATE()")
        ->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Menyiapkan query daftar pesanan
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            p.id,
            p.warung_id,
            p.created_by,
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

            u.nama_lengkap AS dibuat_oleh,

            COALESCE(
                (
                    SELECT SUM(dp.jumlah)

                    FROM detail_pesanan AS dp

                    WHERE dp.pesanan_id = p.id
                ),
                0
            ) AS jumlah_item,

            COALESCE(
                (
                    SELECT COUNT(*)

                    FROM detail_pesanan AS dp2

                    WHERE dp2.pesanan_id = p.id
                ),
                0
            ) AS total_jenis_menu

        FROM pesanan AS p

        LEFT JOIN users AS u
            ON u.id = p.created_by

        WHERE
            p.warung_id = ?
            AND p.tanggal_antrean = ?
    ";


    $parameters = [
        $warungId,
        $tanggalHariIni
    ];


    /*
    |--------------------------------------------------------------------------
    | Menambahkan filter status
    |--------------------------------------------------------------------------
    */

    if ($statusFilter !== 'semua') {

        $sql .= "
            AND p.status = ?
        ";

        $parameters[] = $statusFilter;
    }


    /*
    |--------------------------------------------------------------------------
    | Urutan daftar pesanan
    |--------------------------------------------------------------------------
    |
    | Pesanan diproses ditampilkan lebih dahulu.
    | Nomor antrean terkecil berada paling atas.
    |
    */

    $sql .= "
        ORDER BY
            CASE
                WHEN p.status = 'diproses' THEN 0
                ELSE 1
            END ASC,

            p.nomor_antrean ASC,
            p.created_at ASC
    ";


    $queryPesanan = $pdo->prepare($sql);


    $queryPesanan->execute(
        $parameters
    );


    $daftarPesanan = $queryPesanan->fetchAll(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Normalisasi tipe data response
    |--------------------------------------------------------------------------
    */

    foreach ($daftarPesanan as &$pesanan) {

        $pesanan['id'] =
            (int) $pesanan['id'];

        $pesanan['warung_id'] =
            (int) $pesanan['warung_id'];


        $pesanan['created_by'] =
            $pesanan['created_by'] !== null
                ? (int) $pesanan['created_by']
                : null;


        $pesanan['nomor_antrean'] =
            (int) $pesanan['nomor_antrean'];


        $pesanan['total_harga'] =
            (float) $pesanan['total_harga'];


        $pesanan['jumlah_item'] =
            (int) $pesanan['jumlah_item'];


        $pesanan['total_jenis_menu'] =
            (int) $pesanan['total_jenis_menu'];
    }


    unset($pesanan);


    /*
    |--------------------------------------------------------------------------
    | Menghitung antrean aktif
    |--------------------------------------------------------------------------
    */

    $queryAntrean = $pdo->prepare(
        "
        SELECT COUNT(*)

        FROM pesanan

        WHERE
            warung_id = ?
            AND tanggal_antrean = ?
            AND status = 'diproses'
        "
    );


    $queryAntrean->execute([
        $warungId,
        $tanggalHariIni
    ]);


    $antreanAktif =
        (int) $queryAntrean->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Menghitung ringkasan metode pembayaran
    |--------------------------------------------------------------------------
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
            AND tanggal_antrean = ?
            AND status != 'dibatalkan'

        GROUP BY metode_pembayaran
        "
    );


    $queryPembayaran->execute([
        $warungId,
        $tanggalHariIni
    ]);


    $ringkasanPembayaranDatabase =
        $queryPembayaran->fetchAll(
            PDO::FETCH_ASSOC
        );


    /*
     * Nilai awal agar cash dan QRIS selalu
     * muncul di response meskipun masih 0.
     */
    $ringkasanPembayaran = [
        'cash' => [
            'total_transaksi' => 0,
            'total_nominal' => 0
        ],
        'qris' => [
            'total_transaksi' => 0,
            'total_nominal' => 0
        ]
    ];


    foreach (
        $ringkasanPembayaranDatabase
        as $pembayaran
    ) {

        $metode =
            $pembayaran['metode_pembayaran'];


        if (
            isset(
                $ringkasanPembayaran[$metode]
            )
        ) {

            $ringkasanPembayaran[$metode] = [
                'total_transaksi' =>
                    (int) $pembayaran['total_transaksi'],

                'total_nominal' =>
                    (float) $pembayaran['total_nominal']
            ];
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Menghitung estimasi waktu tunggu
    |--------------------------------------------------------------------------
    */

    $statusDapur =
        $warung['status_dapur'];


    $waktuRataRata =
        (int) $warung[
            'waktu_rata_rata_pesanan'
        ];


    if ($statusDapur === 'tutup') {

        $estimasiMenit = null;

        $estimasiLabel =
            "Tutup sementara";

    } else {

        $pengaliStatus =
            $statusDapur === 'sibuk'
                ? 2
                : 1;


        $estimasiMenit =
            $antreanAktif *
            $waktuRataRata *
            $pengaliStatus;


        $estimasiLabel =
            $estimasiMenit . " menit";
    }


    /*
    |--------------------------------------------------------------------------
    | Response
    |--------------------------------------------------------------------------
    */

    response(
        true,
        "Daftar pesanan berhasil ditemukan",
        [
            "warung" => [
                "id" =>
                    $warungId,

                "nama_warung" =>
                    $warung['nama_warung'],

                "status_dapur" =>
                    $statusDapur,

                "is_active" =>
                    (bool) $warung['is_active']
            ],

            "antrean" => [
                "tanggal" =>
                    $tanggalHariIni,

                "antrean_aktif" =>
                    $antreanAktif,

                "waktu_rata_rata_pesanan" =>
                    $waktuRataRata,

                "estimasi_waktu_tunggu_menit" =>
                    $estimasiMenit,

                "estimasi_label" =>
                    $estimasiLabel
            ],

            "ringkasan_pembayaran" =>
                $ringkasanPembayaran,

            "filter_status" =>
                $statusFilter,

            "total_data" =>
                count($daftarPesanan),

            "pesanan" =>
                $daftarPesanan
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil daftar pesanan",
        [
            "error" => $e->getMessage()
        ]
    );
}