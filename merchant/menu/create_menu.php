<?php
require_once __DIR__
    . "/../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../helpers/response.php";
require_once __DIR__ . "/../../middleware/auth.php";


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    response(
        false,
        "Method harus POST"
    );
}


$user = auth();


if ($user['role'] !== 'merchant') {

    http_response_code(403);

    response(
        false,
        "Akses hanya untuk merchant"
    );
}


$userId = (int) $user['id'];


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
| Fungsi membaca nilai boolean
|--------------------------------------------------------------------------
*/

function bacaBooleanMenu($nilai, &$valid)
{
    $valid = true;

    if (
        $nilai === true ||
        $nilai === 1 ||
        $nilai === "1"
    ) {
        return 1;
    }

    if (
        $nilai === false ||
        $nilai === 0 ||
        $nilai === "0"
    ) {
        return 0;
    }

    $valid = false;

    return null;
}


/*
|--------------------------------------------------------------------------
| Mengambil warung merchant
|--------------------------------------------------------------------------
*/

try {

    $queryWarung = $pdo->prepare(
        "
        SELECT
            id,
            nama_warung,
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
            "Data warung belum tersedia"
        );
    }


    if (!(bool) $warung['is_active']) {

        http_response_code(409);

        response(
            false,
            "Warung sedang dinonaktifkan"
        );
    }


    $warungId = (int) $warung['id'];


    /*
    |--------------------------------------------------------------------------
    | Membaca kategori_id
    |--------------------------------------------------------------------------
    |
    | kategori_id boleh tidak dikirim atau bernilai null.
    |
    */

    $kategoriId = null;


    if (
        array_key_exists('kategori_id', $data) &&
        $data['kategori_id'] !== null &&
        $data['kategori_id'] !== ''
    ) {

        $kategoriId = filter_var(
            $data['kategori_id'],
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );


        if ($kategoriId === false) {

            http_response_code(422);

            response(
                false,
                "kategori_id harus berupa angka yang valid"
            );
        }


        $kategoriId = (int) $kategoriId;
    }


    /*
    |--------------------------------------------------------------------------
    | Membaca input menu
    |--------------------------------------------------------------------------
    */

    $namaMenu = preg_replace(
        '/\s+/',
        ' ',
        trim(
            (string) ($data['nama_menu'] ?? '')
        )
    );


    $deskripsi = array_key_exists('deskripsi', $data)
        ? trim((string) $data['deskripsi'])
        : null;


    if ($deskripsi === '') {
        $deskripsi = null;
    }


    $hargaInput = $data['harga'] ?? null;


    // Foto diunggah setelah menu dibuat melalui upload_foto_menu.php.
    $fotoMenu = null;


    $status = 1;


    if (array_key_exists('status', $data)) {

        $statusValid = false;

        $status = bacaBooleanMenu(
            $data['status'],
            $statusValid
        );


        if (!$statusValid) {

            http_response_code(422);

            response(
                false,
                "status hanya boleh true, false, 1, atau 0"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Validasi input
    |--------------------------------------------------------------------------
    */

    if ($namaMenu === '') {

        http_response_code(422);

        response(
            false,
            "Nama menu wajib diisi"
        );
    }


    if (strlen($namaMenu) > 150) {

        http_response_code(422);

        response(
            false,
            "Nama menu maksimal 150 karakter"
        );
    }


    if (
        $hargaInput === null ||
        !is_numeric($hargaInput)
    ) {

        http_response_code(422);

        response(
            false,
            "Harga wajib diisi dengan angka"
        );
    }


    $harga = (float) $hargaInput;


    if ($harga <= 0) {

        http_response_code(422);

        response(
            false,
            "Harga harus lebih dari 0"
        );
    }


    if (
        $fotoMenu !== null &&
        strlen($fotoMenu) > 255
    ) {

        http_response_code(422);

        response(
            false,
            "Alamat foto menu maksimal 255 karakter"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Validasi kategori
    |--------------------------------------------------------------------------
    */

    $kategori = null;


    if ($kategoriId !== null) {

        $queryKategori = $pdo->prepare(
            "
            SELECT
                id,
                nama_kategori,
                urutan,
                is_active

            FROM kategori_menu

            WHERE
                id = ?
                AND warung_id = ?

            LIMIT 1
            "
        );


        $queryKategori->execute([
            $kategoriId,
            $warungId
        ]);


        $kategori = $queryKategori->fetch(
            PDO::FETCH_ASSOC
        );


        if (!$kategori) {

            http_response_code(404);

            response(
                false,
                "Kategori tidak ditemukan atau bukan milik warung"
            );
        }


        if (!(bool) $kategori['is_active']) {

            http_response_code(409);

            response(
                false,
                "Kategori sedang nonaktif. Aktifkan kategori terlebih dahulu"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Cek nama menu duplikat
    |--------------------------------------------------------------------------
    */

    $cekDuplikat = $pdo->prepare(
        "
        SELECT id

        FROM menu

        WHERE
            warung_id = ?
            AND LOWER(TRIM(nama_menu))
                = LOWER(TRIM(?))

        LIMIT 1
        "
    );


    $cekDuplikat->execute([
        $warungId,
        $namaMenu
    ]);


    if ($cekDuplikat->fetch()) {

        http_response_code(409);

        response(
            false,
            "Menu dengan nama tersebut sudah tersedia"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Menyimpan menu
    |--------------------------------------------------------------------------
    */

    $querySimpan = $pdo->prepare(
        "
        INSERT INTO menu
        (
            warung_id,
            kategori_id,
            nama_menu,
            deskripsi,
            harga,
            status,
            foto_menu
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


    $querySimpan->execute([
        $warungId,
        $kategoriId,
        $namaMenu,
        $deskripsi,
        $harga,
        $status,
        $fotoMenu
    ]);


    $menuId = (int) $pdo->lastInsertId();


    /*
    |--------------------------------------------------------------------------
    | Mengambil menu yang baru dibuat
    |--------------------------------------------------------------------------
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
            ON km.id = m.kategori_id

        WHERE m.id = ?

        LIMIT 1
        "
    );


    $queryMenu->execute([
        $menuId
    ]);


    $menu = $queryMenu->fetch(
        PDO::FETCH_ASSOC
    );


    $menu['id'] = (int) $menu['id'];
    $menu['warung_id'] = (int) $menu['warung_id'];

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

    $menu['harga'] = (float) $menu['harga'];
    $menu['status'] = (bool) $menu['status'];

    $menu['status_label'] =
        $menu['status']
            ? "tersedia"
            : "habis";


    http_response_code(201);

    response(
        true,
        "Menu berhasil ditambahkan",
        $menu
    );

} catch (PDOException $e) {

    if ($e->getCode() === '23000') {

        http_response_code(409);

        response(
            false,
            "Menu dengan nama tersebut sudah tersedia"
        );
    }


    http_response_code(500);

    response(
        false,
        "Gagal menambahkan menu",
        [
            "error" => $e->getMessage()
        ]
    );
}