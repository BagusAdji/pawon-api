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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    response(
        false,
        "Method harus POST"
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
| Fungsi bantuan
|--------------------------------------------------------------------------
*/

function nullablePesananString($value)
{
    if ($value === null) {
        return null;
    }

    $value = trim((string) $value);

    return $value === ''
        ? null
        : $value;
}


/*
|--------------------------------------------------------------------------
| Mengambil input pesanan
|--------------------------------------------------------------------------
*/

$namaPelanggan = nullablePesananString(
    $data['nama_pelanggan'] ?? null
);


$catatan = nullablePesananString(
    $data['catatan'] ?? null
);


$metodePembayaran = strtolower(
    trim(
        (string) (
            $data['metode_pembayaran']
            ?? ''
        )
    )
);


$items = $data['items'] ?? null;


/*
|--------------------------------------------------------------------------
| Validasi nama pelanggan
|--------------------------------------------------------------------------
*/

if (
    $namaPelanggan !== null &&
    strlen($namaPelanggan) > 100
) {

    http_response_code(422);

    response(
        false,
        "Nama pelanggan maksimal 100 karakter"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi catatan pesanan
|--------------------------------------------------------------------------
*/

if (
    $catatan !== null &&
    strlen($catatan) > 2000
) {

    http_response_code(422);

    response(
        false,
        "Catatan pesanan maksimal 2000 karakter"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi metode pembayaran
|--------------------------------------------------------------------------
*/

$metodePembayaranDiizinkan = [
    'cash',
    'qris'
];


if (
    !in_array(
        $metodePembayaran,
        $metodePembayaranDiizinkan,
        true
    )
) {

    http_response_code(422);

    response(
        false,
        "Metode pembayaran hanya boleh cash atau qris"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi daftar item
|--------------------------------------------------------------------------
*/

if (
    !is_array($items) ||
    count($items) < 1
) {

    http_response_code(422);

    response(
        false,
        "Pesanan minimal memiliki satu item"
    );
}


if (count($items) > 100) {

    http_response_code(422);

    response(
        false,
        "Jumlah jenis menu dalam satu pesanan maksimal 100"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi setiap item
|--------------------------------------------------------------------------
*/

$itemsTervalidasi = [];
$menuIds = [];
$menuSudahAda = [];


foreach ($items as $index => $item) {

    $nomorItem = $index + 1;


    if (!is_array($item)) {

        http_response_code(422);

        response(
            false,
            "Format item ke-{$nomorItem} tidak valid"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Validasi menu_id
    |--------------------------------------------------------------------------
    */

    $menuId = filter_var(
        $item['menu_id'] ?? null,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1
            ]
        ]
    );


    if ($menuId === false) {

        http_response_code(422);

        response(
            false,
            "menu_id pada item ke-{$nomorItem} tidak valid"
        );
    }


    $menuId = (int) $menuId;


    /*
    |--------------------------------------------------------------------------
    | Validasi jumlah
    |--------------------------------------------------------------------------
    */

    $jumlah = filter_var(
        $item['jumlah'] ?? null,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 999
            ]
        ]
    );


    if ($jumlah === false) {

        http_response_code(422);

        response(
            false,
            "Jumlah item ke-{$nomorItem} harus antara 1 sampai 999"
        );
    }


    $jumlah = (int) $jumlah;


    /*
    |--------------------------------------------------------------------------
    | Mencegah menu sama dikirim dua kali
    |--------------------------------------------------------------------------
    */

    if (isset($menuSudahAda[$menuId])) {

        http_response_code(422);

        response(
            false,
            "Menu yang sama tidak boleh dimasukkan dua kali"
        );
    }


    $menuSudahAda[$menuId] = true;


    /*
    |--------------------------------------------------------------------------
    | Validasi catatan item
    |--------------------------------------------------------------------------
    */

    $catatanItem = nullablePesananString(
        $item['catatan_item'] ?? null
    );


    if (
        $catatanItem !== null &&
        strlen($catatanItem) > 255
    ) {

        http_response_code(422);

        response(
            false,
            "Catatan item ke-{$nomorItem} maksimal 255 karakter"
        );
    }


    $itemsTervalidasi[] = [
        'menu_id' => $menuId,
        'jumlah' => $jumlah,
        'catatan_item' => $catatanItem
    ];


    $menuIds[] = $menuId;
}


/*
|--------------------------------------------------------------------------
| Membuat transaksi pesanan
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();


    /*
    |--------------------------------------------------------------------------
    | Mengambil dan mengunci warung merchant
    |--------------------------------------------------------------------------
    |
    | Lock pada warung membantu mencegah dua request membuat nomor
    | antrean yang sama dalam waktu bersamaan.
    |
    */

    $cekWarung = $pdo->prepare(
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

        FOR UPDATE
        "
    );


    $cekWarung->execute([
        $userId
    ]);


    $warung = $cekWarung->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$warung) {

        $pdo->rollBack();

        http_response_code(404);

        response(
            false,
            "Data warung belum tersedia"
        );
    }


    if (!(bool) $warung['is_active']) {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Warung sedang dinonaktifkan"
        );
    }


    if ($warung['status_dapur'] === 'tutup') {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Dapur sedang tutup dan tidak menerima pesanan"
        );
    }


    $warungId = (int) $warung['id'];


    /*
    |--------------------------------------------------------------------------
    | Mengambil menu dari database
    |--------------------------------------------------------------------------
    |
    | Flutter hanya mengirim menu_id dan jumlah.
    | Nama menu, harga, status, dan kepemilikan dibaca dari database.
    |
    */

    $placeholders = implode(
        ',',
        array_fill(
            0,
            count($menuIds),
            '?'
        )
    );


    $queryMenu = $pdo->prepare(
        "
        SELECT
            id,
            nama_menu,
            harga,
            status

        FROM menu

        WHERE
            warung_id = ?
            AND id IN ($placeholders)

        FOR UPDATE
        "
    );


    $parameterMenu = array_merge(
        [$warungId],
        $menuIds
    );


    $queryMenu->execute(
        $parameterMenu
    );


    $daftarMenuDatabase = $queryMenu->fetchAll(
        PDO::FETCH_ASSOC
    );


    $menuMap = [];


    foreach (
        $daftarMenuDatabase as $menuDatabase
    ) {

        $menuMap[
            (int) $menuDatabase['id']
        ] = $menuDatabase;
    }


    /*
    |--------------------------------------------------------------------------
    | Menghitung subtotal dan total harga
    |--------------------------------------------------------------------------
    */

    $detailPesanan = [];

    /*
     * Menggunakan satuan sen agar perhitungan uang
     * tidak bergantung pada float secara langsung.
     */
    $totalHargaCents = 0;


    foreach ($itemsTervalidasi as $item) {

        $menuId = $item['menu_id'];


        if (!isset($menuMap[$menuId])) {

            $pdo->rollBack();

            http_response_code(422);

            response(
                false,
                "Salah satu menu tidak ditemukan atau bukan milik warung"
            );
        }


        $menuDatabase = $menuMap[$menuId];


        if (!(bool) $menuDatabase['status']) {

            $pdo->rollBack();

            http_response_code(409);

            response(
                false,
                "Menu {$menuDatabase['nama_menu']} sedang tidak tersedia"
            );
        }


        $hargaSatuanCents = (int) round(
            ((float) $menuDatabase['harga']) * 100
        );


        $subtotalCents =
            $hargaSatuanCents *
            $item['jumlah'];


        $totalHargaCents +=
            $subtotalCents;


        $detailPesanan[] = [
            'menu_id' => $menuId,
            'nama_menu' =>
                $menuDatabase['nama_menu'],
            'harga_satuan_cents' =>
                $hargaSatuanCents,
            'jumlah' =>
                $item['jumlah'],
            'subtotal_cents' =>
                $subtotalCents,
            'catatan_item' =>
                $item['catatan_item']
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | Validasi batas total harga
    |--------------------------------------------------------------------------
    */

    if ($totalHargaCents > 999999999999) {

        $pdo->rollBack();

        http_response_code(422);

        response(
            false,
            "Total harga pesanan melebihi batas maksimal"
        );
    }


    $totalHarga =
        $totalHargaCents / 100;


    /*
    |--------------------------------------------------------------------------
    | Menentukan tanggal antrean
    |--------------------------------------------------------------------------
    */

    $tanggalAntrean = $pdo
        ->query("SELECT CURDATE()")
        ->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Menentukan nomor antrean berikutnya
    |--------------------------------------------------------------------------
    */

    $queryNomorAntrean = $pdo->prepare(
        "
        SELECT
            COALESCE(
                MAX(nomor_antrean),
                0
            )

        FROM pesanan

        WHERE
            warung_id = ?
            AND tanggal_antrean = ?
        "
    );


    $queryNomorAntrean->execute([
        $warungId,
        $tanggalAntrean
    ]);


    $nomorAntrean =
        (int) $queryNomorAntrean
            ->fetchColumn() + 1;


    /*
    |--------------------------------------------------------------------------
    | Membuat kode pesanan
    |--------------------------------------------------------------------------
    |
    | Contoh:
    | PWN-20260719-1-0001
    |
    */

    $tanggalKode = str_replace(
        '-',
        '',
        $tanggalAntrean
    );


    $kodePesanan =
        "PWN-" .
        $tanggalKode .
        "-" .
        $warungId .
        "-" .
        str_pad(
            (string) $nomorAntrean,
            4,
            "0",
            STR_PAD_LEFT
        );


    /*
    |--------------------------------------------------------------------------
    | Menyimpan header pesanan
    |--------------------------------------------------------------------------
    */

    $insertPesanan = $pdo->prepare(
        "
        INSERT INTO pesanan
        (
            warung_id,
            created_by,
            kode_pesanan,
            tanggal_antrean,
            nomor_antrean,
            nama_pelanggan,
            total_harga,
            metode_pembayaran,
            status,
            catatan
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            'diproses',
            ?
        )
        "
    );


    $insertPesanan->execute([
        $warungId,
        $userId,
        $kodePesanan,
        $tanggalAntrean,
        $nomorAntrean,
        $namaPelanggan,
        $totalHarga,
        $metodePembayaran,
        $catatan
    ]);


    $pesananId =
        (int) $pdo->lastInsertId();


    /*
    |--------------------------------------------------------------------------
    | Menyimpan detail pesanan
    |--------------------------------------------------------------------------
    */

    $insertDetail = $pdo->prepare(
        "
        INSERT INTO detail_pesanan
        (
            pesanan_id,
            menu_id,
            nama_menu,
            harga_satuan,
            jumlah,
            subtotal,
            catatan_item
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?
        )
        "
    );


    $detailResponse = [];


    foreach ($detailPesanan as $detail) {

        $hargaSatuan =
            $detail['harga_satuan_cents']
            / 100;


        $subtotal =
            $detail['subtotal_cents']
            / 100;


        $insertDetail->execute([
            $pesananId,
            $detail['menu_id'],
            $detail['nama_menu'],
            $hargaSatuan,
            $detail['jumlah'],
            $subtotal,
            $detail['catatan_item']
        ]);


        $detailResponse[] = [
            'id' =>
                (int) $pdo->lastInsertId(),

            'pesanan_id' =>
                $pesananId,

            'menu_id' =>
                $detail['menu_id'],

            'nama_menu' =>
                $detail['nama_menu'],

            'harga_satuan' =>
                $hargaSatuan,

            'jumlah' =>
                $detail['jumlah'],

            'subtotal' =>
                $subtotal,

            'catatan_item' =>
                $detail['catatan_item']
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | Menghitung antrean aktif
    |--------------------------------------------------------------------------
    */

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
        (int) $queryAntreanAktif
            ->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Menghitung estimasi waktu tunggu
    |--------------------------------------------------------------------------
    */

    $waktuRataRata =
        (int) $warung[
            'waktu_rata_rata_pesanan'
        ];


    $pengaliStatus =
        $warung['status_dapur'] === 'sibuk'
            ? 2
            : 1;


    $estimasiMenit =
        $antreanAktif *
        $waktuRataRata *
        $pengaliStatus;


    /*
    |--------------------------------------------------------------------------
    | Mengambil waktu pembuatan pesanan
    |--------------------------------------------------------------------------
    */

    $getPesanan = $pdo->prepare(
        "
        SELECT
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


    $waktuPesanan = $getPesanan->fetch(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Commit transaksi
    |--------------------------------------------------------------------------
    */

    $pdo->commit();


    http_response_code(201);

    response(
        true,
        "Pesanan berhasil dibuat",
        [
            "pesanan" => [
                "id" =>
                    $pesananId,

                "warung_id" =>
                    $warungId,

                "created_by" =>
                    $userId,

                "kode_pesanan" =>
                    $kodePesanan,

                "tanggal_antrean" =>
                    $tanggalAntrean,

                "nomor_antrean" =>
                    $nomorAntrean,

                "nama_pelanggan" =>
                    $namaPelanggan,

                "total_harga" =>
                    $totalHarga,

                "metode_pembayaran" =>
                    $metodePembayaran,

                "status" =>
                    "diproses",

                "catatan" =>
                    $catatan,

                "selesai_at" =>
                    null,

                "created_at" =>
                    $waktuPesanan['created_at'],

                "updated_at" =>
                    $waktuPesanan['updated_at']
            ],

            "detail_pesanan" =>
                $detailResponse,

            "antrean" => [
                "status_dapur" =>
                    $warung['status_dapur'],

                "antrean_aktif" =>
                    $antreanAktif,

                "waktu_rata_rata_pesanan" =>
                    $waktuRataRata,

                "estimasi_waktu_tunggu_menit" =>
                    $estimasiMenit,

                "estimasi_label" =>
                    $estimasiMenit . " menit"
            ]
        ]
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }


    /*
     * Benturan unique constraint nomor antrean
     * atau kode pesanan.
     */
    if ($e->getCode() === '23000') {

        http_response_code(409);

        response(
            false,
            "Terjadi benturan nomor antrean, silakan kirim ulang pesanan"
        );
    }


    http_response_code(500);

    response(
        false,
        "Gagal membuat pesanan",
        [
            "error" => $e->getMessage()
        ]
    );
}