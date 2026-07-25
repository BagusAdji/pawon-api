<?php
require_once __DIR__
    . "/../../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../helpers/response.php";
require_once __DIR__ . "/../../../middleware/auth.php";


if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {

    http_response_code(405);

    response(
        false,
        "Method harus DELETE"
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


$kategoriId = filter_var(
    $data['kategori_id'] ?? null,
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
        "kategori_id wajib diisi dengan angka yang valid"
    );
}


$kategoriId = (int) $kategoriId;


try {

    $pdo->beginTransaction();


    /*
    |--------------------------------------------------------------------------
    | Cari kategori dan cek kepemilikan
    |--------------------------------------------------------------------------
    */

    $cekKategori = $pdo->prepare(
        "
        SELECT
            km.id,
            km.warung_id,
            km.nama_kategori,
            km.urutan,
            km.is_active,
            km.created_at,
            km.updated_at

        FROM kategori_menu AS km

        INNER JOIN warung AS w
            ON w.id = km.warung_id

        WHERE
            km.id = ?
            AND w.user_id = ?

        LIMIT 1

        FOR UPDATE
        "
    );


    $cekKategori->execute([
        $kategoriId,
        $userId
    ]);


    $kategori = $cekKategori->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$kategori) {

        $pdo->rollBack();

        http_response_code(404);

        response(
            false,
            "Kategori tidak ditemukan atau bukan milik merchant"
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Hitung menu yang memakai kategori
    |--------------------------------------------------------------------------
    */

    $queryJumlahMenu = $pdo->prepare(
        "
        SELECT COUNT(*)

        FROM menu

        WHERE kategori_id = ?
        "
    );


    $queryJumlahMenu->execute([
        $kategoriId
    ]);


    $jumlahMenu =
        (int) $queryJumlahMenu->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | Hapus kategori
    |--------------------------------------------------------------------------
    |
    | Karena foreign key memakai ON DELETE SET NULL,
    | menu tidak ikut terhapus.
    |
    */

    $hapusKategori = $pdo->prepare(
        "
        DELETE FROM kategori_menu

        WHERE id = ?
        "
    );


    $hapusKategori->execute([
        $kategoriId
    ]);


    if ($hapusKategori->rowCount() < 1) {

        $pdo->rollBack();

        http_response_code(409);

        response(
            false,
            "Kategori gagal dihapus"
        );
    }


    $pdo->commit();


    response(
        true,
        "Kategori berhasil dihapus",
        [
            "kategori_dihapus" => [
                "id" =>
                    (int) $kategori['id'],

                "warung_id" =>
                    (int) $kategori['warung_id'],

                "nama_kategori" =>
                    $kategori['nama_kategori'],

                "urutan" =>
                    (int) $kategori['urutan'],

                "is_active" =>
                    (bool) $kategori['is_active']
            ],

            "menu_dilepas_dari_kategori" =>
                $jumlahMenu
        ]
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }


    http_response_code(500);

    response(
        false,
        "Gagal menghapus kategori",
        [
            "error" => $e->getMessage()
        ]
    );
}