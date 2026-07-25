<?php
require_once __DIR__
    . "/../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../helpers/response.php";
require_once __DIR__ . "/../../middleware/auth.php";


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
| Filter opsional
|--------------------------------------------------------------------------
|
| menu.php
| menu.php?status=tersedia
| menu.php?status=habis
| menu.php?kategori_id=1
| menu.php?q=nasi
|
*/

$statusFilter = strtolower(
    trim(
        (string) ($_GET['status'] ?? 'semua')
    )
);


$statusDiizinkan = [
    'semua',
    'tersedia',
    'habis'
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
        "Status hanya boleh semua, tersedia, atau habis"
    );
}


$keyword = trim(
    (string) ($_GET['q'] ?? '')
);


if (strlen($keyword) > 100) {

    http_response_code(422);

    response(
        false,
        "Kata pencarian maksimal 100 karakter"
    );
}


$kategoriIdFilter = null;


if (
    isset($_GET['kategori_id']) &&
    $_GET['kategori_id'] !== ''
) {

    $kategoriIdFilter = filter_var(
        $_GET['kategori_id'],
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1
            ]
        ]
    );


    if ($kategoriIdFilter === false) {

        http_response_code(422);

        response(
            false,
            "kategori_id harus berupa angka yang valid"
        );
    }


    $kategoriIdFilter =
        (int) $kategoriIdFilter;
}


try {

    /*
    |--------------------------------------------------------------------------
    | Mengambil warung merchant
    |--------------------------------------------------------------------------
    */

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


    $warungId = (int) $warung['id'];


    /*
    |--------------------------------------------------------------------------
    | Menyusun query menu
    |--------------------------------------------------------------------------
    */

    $where = [
        "m.warung_id = ?"
    ];


    $parameters = [
        $warungId
    ];


    if ($statusFilter === 'tersedia') {

        $where[] = "m.status = 1";

    } elseif ($statusFilter === 'habis') {

        $where[] = "m.status = 0";
    }


    if ($kategoriIdFilter !== null) {

        $where[] = "m.kategori_id = ?";

        $parameters[] = $kategoriIdFilter;
    }


    if ($keyword !== '') {

        $where[] = "
            (
                m.nama_menu LIKE ?
                OR m.deskripsi LIKE ?
                OR km.nama_kategori LIKE ?
            )
        ";


        $keywordLike = "%" . $keyword . "%";

        $parameters[] = $keywordLike;
        $parameters[] = $keywordLike;
        $parameters[] = $keywordLike;
    }


    $whereSql = implode(
        " AND ",
        $where
    );


    $sql = "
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

        WHERE {$whereSql}

        ORDER BY
            CASE
                WHEN m.kategori_id IS NULL THEN 1
                ELSE 0
            END ASC,

            COALESCE(km.urutan, 999999) ASC,
            km.nama_kategori ASC,
            m.status DESC,
            m.nama_menu ASC
    ";


    $queryMenu = $pdo->prepare($sql);


    $queryMenu->execute(
        $parameters
    );


    $daftarMenu = $queryMenu->fetchAll(
        PDO::FETCH_ASSOC
    );


    /*
    |--------------------------------------------------------------------------
    | Normalisasi data
    |--------------------------------------------------------------------------
    */

    $totalTersedia = 0;
    $totalHabis = 0;


    foreach ($daftarMenu as &$menu) {

        $menu['id'] =
            (int) $menu['id'];

        $menu['warung_id'] =
            (int) $menu['warung_id'];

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

        $menu['harga'] =
            (float) $menu['harga'];

        $menu['status'] =
            (bool) $menu['status'];

        $menu['status_label'] =
            $menu['status']
                ? "tersedia"
                : "habis";

        $menu['kategori_label'] =
            $menu['kategori_id'] !== null
                ? $menu['nama_kategori']
                : "Tanpa Kategori";


        if ($menu['status']) {
            $totalTersedia++;
        } else {
            $totalHabis++;
        }
    }


    unset($menu);


    response(
        true,
        "Daftar menu berhasil ditemukan",
        [
            "warung" => [
                "id" =>
                    $warungId,

                "nama_warung" =>
                    $warung['nama_warung'],

                "is_active" =>
                    (bool) $warung['is_active']
            ],

            "filter" => [
                "status" =>
                    $statusFilter,

                "kategori_id" =>
                    $kategoriIdFilter,

                "q" =>
                    $keyword !== ''
                        ? $keyword
                        : null
            ],

            "ringkasan" => [
                "total_menu" =>
                    count($daftarMenu),

                "total_tersedia" =>
                    $totalTersedia,

                "total_habis" =>
                    $totalHabis
            ],

            "menu" =>
                $daftarMenu
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal mengambil daftar menu",
        [
            "error" => $e->getMessage()
        ]
    );
}