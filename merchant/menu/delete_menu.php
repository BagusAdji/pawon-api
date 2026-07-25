<?php
require_once __DIR__
    . "/../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../helpers/response.php";
require_once __DIR__ . "/../../helpers/upload_image.php";
require_once __DIR__ . "/../../middleware/auth.php";


/*
|--------------------------------------------------------------------------
| Validasi method
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {

    http_response_code(405);

    response(
        false,
        "Method harus DELETE"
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
| Hapus menu
|--------------------------------------------------------------------------
*/

try {

    /*
     * Cari menu sekaligus memastikan menu tersebut
     * dimiliki oleh merchant yang sedang login.
     */
    $cekMenu = $pdo->prepare(
        "
        SELECT
            m.id,
            m.warung_id,
            m.nama_menu,
            m.deskripsi,
            m.harga,
            m.status,
            m.foto_menu,
            m.created_at,
            m.updated_at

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
     * Hapus menu dengan pengecekan warung_id
     * agar lebih aman.
     */
    $hapusMenu = $pdo->prepare(
        "
        DELETE FROM menu

        WHERE
            id = ?
            AND warung_id = ?
        "
    );


    $hapusMenu->execute([
        $menuId,
        (int) $menu['warung_id']
    ]);


    if ($hapusMenu->rowCount() < 1) {

        http_response_code(409);

        response(
            false,
            "Menu gagal dihapus"
        );
    }


    /*
     * Hapus file foto setelah data menu berhasil dihapus.
     * Kegagalan menghapus file tidak membatalkan penghapusan data menu.
     */
    $fotoTerhapus = deleteManagedImage(
        $menu['foto_menu']
    );


    /*
     * Normalisasi data untuk response.
     */
    $menu['id'] = (int) $menu['id'];
    $menu['warung_id'] = (int) $menu['warung_id'];
    $menu['harga'] = (float) $menu['harga'];
    $menu['status'] = (bool) $menu['status'];


    response(
        true,
        "Menu berhasil dihapus",
        [
            "menu_dihapus" => $menu,
            "file_foto_terhapus" => $fotoTerhapus
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal menghapus menu",
        [
            "error" => $e->getMessage()
        ]
    );
}