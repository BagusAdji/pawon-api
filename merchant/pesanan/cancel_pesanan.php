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
| Membaca JSON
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
| Proses pembatalan
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();


    /*
    |--------------------------------------------------------------------------
    | Mengambil pesanan dan memastikan kepemilikannya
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
            w.waktu_rata_rata_pesanan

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


    $warungId = (int) $pesanan['warung_id'];
    $statusLama = $pesanan['status'];


    /*
    |--------------------------------------------------------------------------
    | Validasi status pesanan
    |--------------------------------------------------------------------------
    */

    if ($statusLama === 'selesai') {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Pesanan yang sudah selesai tidak dapat dibatalkan"
        );
    }


    if ($statusLama === 'dibatalkan') {

        /*
         * Tidak perlu melakukan update kembali.
         * Tetap hitung antrean terbaru.
         */

        $queryAntrean = $pdo->prepare(
            "
            SELECT COUNT(*)

            FROM pesanan

            WHERE
                warung_id = ?
                AND tanggal_antrean = CURDATE()
                AND status = 'diproses'
            "
        );


        $queryAntrean->execute([
            $warungId
        ]);


        $antreanAktif =
            (int) $queryAntrean->fetchColumn();


        $waktuRataRata =
            (int) $pesanan[
                'waktu_rata_rata_pesanan'
            ];


        $statusDapur =
            $pesanan['status_dapur'];


        if ($statusDapur === 'tutup') {

            $estimasiMenit = null;
            $estimasiLabel = "Tutup sementara";

        } elseif ($statusDapur === 'sibuk') {

            $estimasiMenit =
                $antreanAktif *
                $waktuRataRata *
                2;

            $estimasiLabel =
                $estimasiMenit . " menit";

        } else {

            $estimasiMenit =
                $antreanAktif *
                $waktuRataRata;

            $estimasiLabel =
                $estimasiMenit . " menit";
        }


        $pdo->commit();


        response(
            true,
            "Pesanan sudah dibatalkan sebelumnya",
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
                        "dibatalkan",

                    "status_label" =>
                        "Dibatalkan"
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
                ]
            ]
        );
    }


    if ($statusLama !== 'diproses') {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Status pesanan tidak dapat dibatalkan"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Mengubah status menjadi dibatalkan
    |--------------------------------------------------------------------------
    */

    $queryUpdate = $pdo->prepare(
        "
        UPDATE pesanan

        SET
            status = 'dibatalkan',
            selesai_at = NULL,
            updated_at = CURRENT_TIMESTAMP

        WHERE
            id = ?
            AND status = 'diproses'
        "
    );


    $queryUpdate->execute([
        $pesananId
    ]);


    if ($queryUpdate->rowCount() < 1) {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Pesanan gagal dibatalkan karena status telah berubah"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Menghitung ulang antrean aktif
    |--------------------------------------------------------------------------
    */

    $queryAntrean = $pdo->prepare(
        "
        SELECT COUNT(*)

        FROM pesanan

        WHERE
            warung_id = ?
            AND tanggal_antrean = CURDATE()
            AND status = 'diproses'
        "
    );


    $queryAntrean->execute([
        $warungId
    ]);


    $antreanAktif =
        (int) $queryAntrean->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Menghitung ulang estimasi waktu tunggu
    |--------------------------------------------------------------------------
    |
    | normal = antrean aktif × waktu rata-rata
    | sibuk  = antrean aktif × waktu rata-rata × 2
    | tutup  = tidak dihitung
    |
    */

    $statusDapur =
        $pesanan['status_dapur'];


    $waktuRataRata =
        (int) $pesanan[
            'waktu_rata_rata_pesanan'
        ];


    if ($statusDapur === 'tutup') {

        $estimasiMenit = null;
        $estimasiLabel = "Tutup sementara";

    } elseif ($statusDapur === 'sibuk') {

        $estimasiMenit =
            $antreanAktif *
            $waktuRataRata *
            2;

        $estimasiLabel =
            $estimasiMenit . " menit";

    } else {

        $estimasiMenit =
            $antreanAktif *
            $waktuRataRata;

        $estimasiLabel =
            $estimasiMenit . " menit";
    }


    $pdo->commit();


    /*
    |--------------------------------------------------------------------------
    | Response
    |--------------------------------------------------------------------------
    */

    response(
        true,
        "Pesanan berhasil dibatalkan",
        [
            "pesanan" => [
                "id" =>
                    (int) $pesanan['id'],

                "warung_id" =>
                    $warungId,

                "nama_warung" =>
                    $pesanan['nama_warung'],

                "kode_pesanan" =>
                    $pesanan['kode_pesanan'],

                "tanggal_antrean" =>
                    $pesanan['tanggal_antrean'],

                "nomor_antrean" =>
                    (int) $pesanan['nomor_antrean'],

                "nama_pelanggan" =>
                    $pesanan['nama_pelanggan'],

                "total_harga" =>
                    (float) $pesanan['total_harga'],

                "metode_pembayaran" =>
                    $pesanan['metode_pembayaran'],

                "status_sebelumnya" =>
                    $statusLama,

                "status" =>
                    "dibatalkan",

                "status_label" =>
                    "Dibatalkan",

                "catatan" =>
                    $pesanan['catatan']
            ],

            "antrean" => [
                "status_dapur" =>
                    $statusDapur,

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
        "Gagal membatalkan pesanan",
        [
            "error" => $e->getMessage()
        ]
    );
}