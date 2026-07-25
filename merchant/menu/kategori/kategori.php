<?php
require_once __DIR__
    . "/../../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../helpers/response.php";
require_once __DIR__ . "/../../../middleware/auth.php";


if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    http_response_code(405);

    response(
        false,
        "Method harus GET"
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


/*
|--------------------------------------------------------------------------
| Filter status
|--------------------------------------------------------------------------
|
| kategori.php
| kategori.php?status=aktif
| kategori.php?status=nonaktif
| kategori.php?status=semua
|
*/

$statusFilter = strtolower(
    trim(
        (string) ($_GET['status'] ?? 'semua')
    )
);


$statusDiizinkan = [
    'aktif',
    'nonaktif',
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
        "Status hanya boleh aktif, nonaktif, atau semua"
    );
}


try {

    $queryWarung = $pdo->prepare(
        "
        SELECT
            id,
            nama_warung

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


    $warungId = (int) $warung['id'];


    $sql = "
        SELECT
            km.id,
            km.warung_id,
            km.nama_kategori,
            km.urutan,
            km.is_active,
            km.created_at,
            km.updated_at,

            (
                SELECT COUNT(*)

                FROM menu AS m

                WHERE m.kategori_id = km.id
            ) AS total_menu,

            (
                SELECT COUNT(*)

                FROM menu AS m

                WHERE
                    m.kategori_id = km.id
                    AND m.status = 1
            ) AS total_menu_tersedia

        FROM kategori_menu AS km

        WHERE km.warung_id = ?
    ";


    $parameters = [
        $warungId
    ];


    if ($statusFilter === 'aktif') {

        $sql .= "
            AND km.is_active = 1
        ";

    } elseif ($statusFilter === 'nonaktif') {

        $sql .= "
            AND km.is_active = 0
        ";
    }


    $sql .= "
        ORDER BY
            km.urutan ASC,
            km.nama_kategori ASC
    ";


    $query = $pdo->prepare($sql);


    $query->execute(
        $parameters
    );


    $daftarKategori = $query->fetchAll(
        PDO::FETCH_ASSOC
    );


    foreach ($daftarKategori as &$kategori) {

        $kategori['id'] =
            (int) $kategori['id'];

        $kategori['warung_id'] =
            (int) $kategori['warung_id'];

        $kategori['urutan'] =
            (int) $kategori['urutan'];

        $kategori['is_active'] =
            (bool) $kategori['is_active'];

        $kategori['total_menu'] =
            (int) $kategori['total_menu'];

        $kategori['total_menu_tersedia'] =
            (int) $kategori[
                'total_menu_tersedia'
            ];

        $kategori['total_menu_habis'] =
            $kategori['total_menu'] -
            $kategori['total_menu_tersedia'];
    }


    unset($kategori);


    response(
        true,
        "Daftar kategori berhasil ditemukan",
        [
            "warung" => [
                "id" =>
                    $warungId,

                "nama_warung" =>
                    $warung['nama_warung']
            ],

            "filter_status" =>
                $statusFilter,

            "total_data" =>
                count($daftarKategori),

            "kategori" =>
                $daftarKategori
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil daftar kategori",
        [
            "error" => $e->getMessage()
        ]
    );
}