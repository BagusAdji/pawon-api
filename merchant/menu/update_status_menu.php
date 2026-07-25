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
| Validasi menu_id
|--------------------------------------------------------------------------
*/

if (
    !array_key_exists('menu_id', $data) ||
    !is_numeric($data['menu_id'])
) {

    http_response_code(422);

    response(
        false,
        "menu_id wajib diisi dengan angka"
    );
}


$menuId = (int) $data['menu_id'];


if ($menuId < 1) {

    http_response_code(422);

    response(
        false,
        "menu_id tidak valid"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi status
|--------------------------------------------------------------------------
*/

if (!array_key_exists('status', $data)) {

    http_response_code(422);

    response(
        false,
        "Status menu wajib diisi"
    );
}


$nilaiStatus = $data['status'];


if (
    $nilaiStatus === true ||
    $nilaiStatus === 1 ||
    $nilaiStatus === "1"
) {

    $status = 1;

} elseif (
    $nilaiStatus === false ||
    $nilaiStatus === 0 ||
    $nilaiStatus === "0"
) {

    $status = 0;

} else {

    http_response_code(422);

    response(
        false,
        "Status hanya boleh true, false, 1, atau 0"
    );
}


/*
|--------------------------------------------------------------------------
| Memeriksa kepemilikan menu
|--------------------------------------------------------------------------
*/

try {

    $cekMenu = $pdo->prepare(
        "
        SELECT
            m.id,
            m.warung_id,
            m.nama_menu,
            m.status

        FROM menu AS m

        INNER JOIN warung AS w
            ON w.id = m.warung_id

        WHERE
            m.id = ?
            AND w.user_id = ?

        LIMIT 1
        "
    );


    $cekMenu->execute([
        $menuId,
        $userId
    ]);


    $menu = $cekMenu->fetch(PDO::FETCH_ASSOC);


    if (!$menu) {

        http_response_code(404);

        response(
            false,
            "Menu tidak ditemukan atau bukan milik merchant"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Jika status tidak berubah
    |--------------------------------------------------------------------------
    */

    if ((int) $menu['status'] === $status) {

        response(
            true,
            "Status menu tidak berubah",
            [
                "id" => (int) $menu['id'],
                "warung_id" => (int) $menu['warung_id'],
                "nama_menu" => $menu['nama_menu'],
                "status" => (bool) $menu['status'],
                "status_label" =>
                    (bool) $menu['status']
                        ? "tersedia"
                        : "habis"
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Update status menu
    |--------------------------------------------------------------------------
    */

    $query = $pdo->prepare(
        "
        UPDATE menu

        SET
            status = ?,
            updated_at = CURRENT_TIMESTAMP

        WHERE id = ?
        "
    );


    $query->execute([
        $status,
        $menuId
    ]);


    response(
        true,
        "Status menu berhasil diperbarui",
        [
            "id" => (int) $menu['id'],
            "warung_id" => (int) $menu['warung_id'],
            "nama_menu" => $menu['nama_menu'],
            "status" => (bool) $status,
            "status_label" =>
                $status === 1
                    ? "tersedia"
                    : "habis"
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal memperbarui status menu",
        [
            "error" => $e->getMessage()
        ]
    );
}       