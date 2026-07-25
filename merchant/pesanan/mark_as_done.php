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

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {

    http_response_code(405);

    response(
        false,
        "Method harus PATCH"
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
| Validasi pesanan_id
|--------------------------------------------------------------------------
*/

$pesananId = filter_var(
    $data['pesanan_id'] ?? null,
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
| Menyelesaikan pesanan
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();


    /*
    |--------------------------------------------------------------------------
    | Mengambil dan mengunci pesanan
    |--------------------------------------------------------------------------
    |
    | Pesanan hanya dapat diselesaikan oleh merchant pemilik warung.
    |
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
            w.waktu_rata_rata_pesanan,
            w.is_active

        FROM pesanan AS p

        INNER JOIN warung AS w
            ON w.id = p.warung_id

        WHERE
            p.id = ?
            AND w.user_id = ?

        LIMIT 1

        FOR UPDATE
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

        $pdo->rollBack();

        http_response_code(404);

        response(
            false,
            "Pesanan tidak ditemukan atau bukan milik merchant"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Validasi status pesanan
    |--------------------------------------------------------------------------
    */

    if ($pesanan['status'] === 'dibatalkan') {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Pesanan yang dibatalkan tidak dapat diselesaikan"
        );
    }


    if ($pesanan['status'] === 'selesai') {

        $pdo->rollBack();

        response(
            true,
            "Pesanan sudah selesai sebelumnya",
            [
                "pesanan" => [
                    "id" =>
                        (int) $pesanan['id'],

                    "kode_pesanan" =>
                        $pesanan['kode_pesanan'],

                    "nomor_antrean" =>
                        (int) $pesanan['nomor_antrean'],

                    "nama_pelanggan" =>
                        $pesanan['nama_pelanggan'],

                    "status" =>
                        $pesanan['status'],

                    "selesai_at" =>
                        $pesanan['selesai_at']
                ]
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Update pesanan menjadi selesai
    |--------------------------------------------------------------------------
    */

    $updatePesanan = $pdo->prepare(
        "
        UPDATE pesanan

        SET
            status = 'selesai',
            selesai_at = CURRENT_TIMESTAMP,
            updated_at = CURRENT_TIMESTAMP

        WHERE
            id = ?
            AND status = 'diproses'
        "
    );


    $updatePesanan->execute([
        $pesananId
    ]);


    if ($updatePesanan->rowCount() < 1) {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Status pesanan gagal diperbarui"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Mengambil data pesanan terbaru
    |--------------------------------------------------------------------------
    */

    $getPesanan = $pdo->prepare(
        "
        SELECT
            id,
            warung_id,
            created_by,
            kode_pesanan,
            tanggal_antrean,
            nomor_antrean,
            nama_pelanggan,
            total_harga,
            metode_pembayaran,
            status,
            catatan,
            selesai_at,
            created_at,
            updated_at

        FROM pesanan

        WHERE id = ?

        LIMIT 1
        "
    );


    $getPesanan->execute([
        $pesananId
    ]);


    $pesananTerbaru = $getPesanan->fetch(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Menghitung antrean aktif setelah pesanan selesai
    |--------------------------------------------------------------------------
    */

    $warungId =
        (int) $pesanan['warung_id'];


    $tanggalAntrean =
        $pesanan['tanggal_antrean'];


    $queryAntreanAktif = $pdo->prepare(
        "
        SELECT COUNT(*)

        FROM pesanan

        WHERE
            warung_id = ?
            AND tanggal_antrean = ?
            AND status = 'diproses'
        "
    );


    $queryAntreanAktif->execute([
        $warungId,
        $tanggalAntrean
    ]);


    $antreanAktif =
        (int) $queryAntreanAktif->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Menghitung EWT terbaru
    |--------------------------------------------------------------------------
    */

    $statusDapur =
        $pesanan['status_dapur'];


    $waktuRataRata =
        (int) $pesanan[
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
    | Normalisasi data response
    |--------------------------------------------------------------------------
    */

    $pesananTerbaru['id'] =
        (int) $pesananTerbaru['id'];


    $pesananTerbaru['warung_id'] =
        (int) $pesananTerbaru['warung_id'];


    $pesananTerbaru['created_by'] =
        $pesananTerbaru['created_by'] !== null
            ? (int) $pesananTerbaru['created_by']
            : null;


    $pesananTerbaru['nomor_antrean'] =
        (int) $pesananTerbaru['nomor_antrean'];


    $pesananTerbaru['total_harga'] =
        (float) $pesananTerbaru['total_harga'];


    /*
    |--------------------------------------------------------------------------
    | Commit transaksi
    |--------------------------------------------------------------------------
    */

    $pdo->commit();


    response(
        true,
        "Pesanan berhasil diselesaikan",
        [
            "pesanan" =>
                $pesananTerbaru,

            "warung" => [
                "id" =>
                    $warungId,

                "nama_warung" =>
                    $pesanan['nama_warung'],

                "status_dapur" =>
                    $statusDapur
            ],

            "antrean" => [
                "tanggal" =>
                    $tanggalAntrean,

                "antrean_aktif" =>
                    $antreanAktif,

                "waktu_rata_rata_pesanan" =>
                    $waktuRataRata,

                "estimasi_waktu_tunggu_menit" =>
                    $estimasiMenit,

                "estimasi_label" =>
                    $estimasiLabel
            ]
        ]
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }


    http_response_code(500);

    response(
        false,
        "Gagal menyelesaikan pesanan",
        [
            "error" => $e->getMessage()
        ]
    );
}