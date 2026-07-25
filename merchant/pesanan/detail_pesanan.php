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
| Validasi pesanan_id
|--------------------------------------------------------------------------
|
| Contoh:
| detail_pesanan.php?pesanan_id=1
|
*/

$pesananId = filter_var(
    $_GET['pesanan_id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);


if ($pesananId === false) {

    http_response_code(422);

    response(
        false,
        "pesanan_id wajib diisi dengan angka yang valid"
    );
}


$pesananId = (int) $pesananId;


/*
|--------------------------------------------------------------------------
| Mengambil detail pesanan
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | Ambil header pesanan sekaligus cek kepemilikan
    |--------------------------------------------------------------------------
    */

    $queryPesanan = $pdo->prepare(
        "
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

            w.nama_warung,
            w.status_dapur,

            u.nama_lengkap AS dibuat_oleh

        FROM pesanan AS p

        INNER JOIN warung AS w
            ON w.id = p.warung_id

        LEFT JOIN users AS u
            ON u.id = p.created_by

        WHERE
            p.id = ?
            AND w.user_id = ?

        LIMIT 1
        "
    );


    $queryPesanan->execute([
        $pesananId,
        $userId
    ]);


    $pesanan = $queryPesanan->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$pesanan) {

        http_response_code(404);

        response(
            false,
            "Pesanan tidak ditemukan atau bukan milik merchant",
            null
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Ambil seluruh item pesanan
    |--------------------------------------------------------------------------
    */

    $queryDetail = $pdo->prepare(
        "
        SELECT
            id,
            pesanan_id,
            menu_id,
            nama_menu,
            harga_satuan,
            jumlah,
            subtotal,
            catatan_item,
            created_at

        FROM detail_pesanan

        WHERE pesanan_id = ?

        ORDER BY id ASC
        "
    );


    $queryDetail->execute([
        $pesananId
    ]);


    $detailPesanan = $queryDetail->fetchAll(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Normalisasi detail dan hitung ringkasan
    |--------------------------------------------------------------------------
    */

    $totalJenisMenu = count($detailPesanan);
    $totalItem = 0;
    $totalDetail = 0;


    foreach ($detailPesanan as &$detail) {

        $detail['id'] =
            (int) $detail['id'];


        $detail['pesanan_id'] =
            (int) $detail['pesanan_id'];


        $detail['menu_id'] =
            $detail['menu_id'] !== null
                ? (int) $detail['menu_id']
                : null;


        $detail['harga_satuan'] =
            (float) $detail['harga_satuan'];


        $detail['jumlah'] =
            (int) $detail['jumlah'];


        $detail['subtotal'] =
            (float) $detail['subtotal'];


        $totalItem +=
            $detail['jumlah'];


        $totalDetail +=
            $detail['subtotal'];
    }


    unset($detail);


    /*
    |--------------------------------------------------------------------------
    | Normalisasi header pesanan
    |--------------------------------------------------------------------------
    */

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


    /*
    |--------------------------------------------------------------------------
    | Label metode pembayaran
    |--------------------------------------------------------------------------
    */

    $metodePembayaranLabel =
        $pesanan['metode_pembayaran'] === 'qris'
            ? 'QRIS'
            : 'Cash';


    /*
    |--------------------------------------------------------------------------
    | Response
    |--------------------------------------------------------------------------
    */

    response(
        true,
        "Detail pesanan berhasil ditemukan",
        [
            "pesanan" => $pesanan,

            "pembayaran" => [
                "metode" =>
                    $pesanan['metode_pembayaran'],

                "metode_label" =>
                    $metodePembayaranLabel,

                "total_harga" =>
                    $pesanan['total_harga']
            ],

            "ringkasan" => [
                "total_jenis_menu" =>
                    $totalJenisMenu,

                "total_item" =>
                    $totalItem,

                "total_detail" =>
                    $totalDetail
            ],

            "detail_pesanan" =>
                $detailPesanan
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil detail pesanan",
        [
            "error" => $e->getMessage()
        ]
    );
}