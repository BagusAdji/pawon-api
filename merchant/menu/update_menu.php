<?php
require_once __DIR__
    . "/../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../helpers/response.php";
require_once __DIR__ . "/../../middleware/auth.php";


if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {

    http_response_code(405);

    response(
        false,
        "Method harus PUT"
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


function bacaBooleanUpdateMenu($nilai, &$valid)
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


$menuId = filter_var(
    $data['menu_id'] ?? null,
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
        "menu_id wajib diisi dengan angka yang valid"
    );
}


$menuId = (int) $menuId;


try {

    /*
    |--------------------------------------------------------------------------
    | Ambil menu dan cek kepemilikan
    |--------------------------------------------------------------------------
    */

    $queryMenuLama = $pdo->prepare(
        "
        SELECT
            m.id,
            m.warung_id,
            m.kategori_id,
            m.nama_menu,
            m.deskripsi,
            m.harga,
            m.status,
            m.foto_menu,
            w.is_active AS warung_is_active

        FROM menu AS m

        INNER JOIN warung AS w
            ON w.id = m.warung_id

        WHERE
            m.id = ?
            AND w.user_id = ?

        LIMIT 1
        "
    );


    $queryMenuLama->execute([
        $menuId,
        $userId
    ]);


    $menuLama = $queryMenuLama->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$menuLama) {

        http_response_code(404);

        response(
            false,
            "Menu tidak ditemukan atau bukan milik merchant"
        );
    }


    if (!(bool) $menuLama['warung_is_active']) {

        http_response_code(409);

        response(
            false,
            "Warung sedang dinonaktifkan"
        );
    }


    $warungId = (int) $menuLama['warung_id'];


    /*
    |--------------------------------------------------------------------------
    | Menentukan kategori
    |--------------------------------------------------------------------------
    */

    $kategoriId = $menuLama['kategori_id'] !== null
        ? (int) $menuLama['kategori_id']
        : null;


    if (array_key_exists('kategori_id', $data)) {

        if (
            $data['kategori_id'] === null ||
            $data['kategori_id'] === ''
        ) {

            $kategoriId = null;

        } else {

            $kategoriIdBaru = filter_var(
                $data['kategori_id'],
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1
                    ]
                ]
            );


            if ($kategoriIdBaru === false) {

                http_response_code(422);

                response(
                    false,
                    "kategori_id harus berupa angka yang valid atau null"
                );
            }


            $kategoriIdBaru = (int) $kategoriIdBaru;


            $queryKategori = $pdo->prepare(
                "
                SELECT
                    id,
                    nama_kategori,
                    is_active

                FROM kategori_menu

                WHERE
                    id = ?
                    AND warung_id = ?

                LIMIT 1
                "
            );


            $queryKategori->execute([
                $kategoriIdBaru,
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


            $kategoriId = $kategoriIdBaru;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Menentukan data menu terbaru
    |--------------------------------------------------------------------------
    */

    $namaMenu = array_key_exists('nama_menu', $data)
        ? preg_replace(
            '/\s+/',
            ' ',
            trim((string) $data['nama_menu'])
        )
        : $menuLama['nama_menu'];


    $deskripsi = array_key_exists('deskripsi', $data)
        ? trim((string) $data['deskripsi'])
        : $menuLama['deskripsi'];


    if ($deskripsi === '') {
        $deskripsi = null;
    }


    $harga = (float) $menuLama['harga'];


    if (array_key_exists('harga', $data)) {

        if (!is_numeric($data['harga'])) {

            http_response_code(422);

            response(
                false,
                "Harga harus berupa angka"
            );
        }


        $harga = (float) $data['harga'];
    }


    $status = (int) $menuLama['status'];


    if (array_key_exists('status', $data)) {

        $statusValid = false;

        $status = bacaBooleanUpdateMenu(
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


    // Foto hanya diubah melalui upload_foto_menu.php.
    // Endpoint update data menu mempertahankan foto yang sudah tersimpan.
    $fotoMenu = $menuLama['foto_menu'];


    /*
    |--------------------------------------------------------------------------
    | Validasi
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
    | Cek nama menu duplikat
    |--------------------------------------------------------------------------
    */

    $cekDuplikat = $pdo->prepare(
        "
        SELECT id

        FROM menu

        WHERE
            warung_id = ?
            AND id != ?
            AND LOWER(TRIM(nama_menu))
                = LOWER(TRIM(?))

        LIMIT 1
        "
    );


    $cekDuplikat->execute([
        $warungId,
        $menuId,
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
    | Update menu
    |--------------------------------------------------------------------------
    */

    $queryUpdate = $pdo->prepare(
        "
        UPDATE menu

        SET
            kategori_id = ?,
            nama_menu = ?,
            deskripsi = ?,
            harga = ?,
            status = ?,
            foto_menu = ?,
            updated_at = CURRENT_TIMESTAMP

        WHERE id = ?
        "
    );


    $queryUpdate->execute([
        $kategoriId,
        $namaMenu,
        $deskripsi,
        $harga,
        $status,
        $fotoMenu,
        $menuId
    ]);


    /*
    |--------------------------------------------------------------------------
    | Ambil data terbaru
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


    response(
        true,
        "Menu berhasil diperbarui",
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
        "Gagal memperbarui menu",
        [
            "error" => $e->getMessage()
        ]
    );
}