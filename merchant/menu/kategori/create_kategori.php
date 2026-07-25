<?php
require_once __DIR__
    . "/../../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../helpers/response.php";
require_once __DIR__ . "/../../../middleware/auth.php";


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
| Ambil warung merchant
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
| Input kategori
|--------------------------------------------------------------------------
*/

$namaKategori = preg_replace(
    '/\s+/',
    ' ',
    trim(
        (string) ($data['nama_kategori'] ?? '')
    )
);


$urutan = array_key_exists('urutan', $data)
    ? filter_var(
        $data['urutan'],
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 0,
                'max_range' => 9999
            ]
        ]
    )
    : 0;


$isActive = 1;


if (array_key_exists('is_active', $data)) {

    $nilaiAktif = $data['is_active'];


    if (
        $nilaiAktif === true ||
        $nilaiAktif === 1 ||
        $nilaiAktif === "1"
    ) {

        $isActive = 1;

    } elseif (
        $nilaiAktif === false ||
        $nilaiAktif === 0 ||
        $nilaiAktif === "0"
    ) {

        $isActive = 0;

    } else {

        http_response_code(422);

        response(
            false,
            "is_active hanya boleh true, false, 1, atau 0"
        );
    }
}


/*
|--------------------------------------------------------------------------
| Validasi
|--------------------------------------------------------------------------
*/

if ($namaKategori === '') {

    http_response_code(422);

    response(
        false,
        "Nama kategori wajib diisi"
    );
}


if (strlen($namaKategori) > 100) {

    http_response_code(422);

    response(
        false,
        "Nama kategori maksimal 100 karakter"
    );
}


if ($urutan === false) {

    http_response_code(422);

    response(
        false,
        "Urutan harus berupa angka antara 0 sampai 9999"
    );
}


$urutan = (int) $urutan;


/*
|--------------------------------------------------------------------------
| Cek kategori duplikat
|--------------------------------------------------------------------------
*/

$cekDuplikat = $pdo->prepare(
    "
    SELECT id

    FROM kategori_menu

    WHERE
        warung_id = ?
        AND LOWER(TRIM(nama_kategori))
            = LOWER(TRIM(?))

    LIMIT 1
    "
);


$cekDuplikat->execute([
    $warungId,
    $namaKategori
]);


if ($cekDuplikat->fetch()) {

    http_response_code(409);

    response(
        false,
        "Kategori dengan nama tersebut sudah tersedia"
    );
}


/*
|--------------------------------------------------------------------------
| Simpan kategori
|--------------------------------------------------------------------------
*/

try {

    $query = $pdo->prepare(
        "
        INSERT INTO kategori_menu
        (
            warung_id,
            nama_kategori,
            urutan,
            is_active
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?
        )
        "
    );


    $query->execute([
        $warungId,
        $namaKategori,
        $urutan,
        $isActive
    ]);


    $kategoriId =
        (int) $pdo->lastInsertId();


    $getKategori = $pdo->prepare(
        "
        SELECT
            id,
            warung_id,
            nama_kategori,
            urutan,
            is_active,
            created_at,
            updated_at

        FROM kategori_menu

        WHERE id = ?

        LIMIT 1
        "
    );


    $getKategori->execute([
        $kategoriId
    ]);


    $kategori = $getKategori->fetch(
        PDO::FETCH_ASSOC
    );


    $kategori['id'] =
        (int) $kategori['id'];

    $kategori['warung_id'] =
        (int) $kategori['warung_id'];

    $kategori['urutan'] =
        (int) $kategori['urutan'];

    $kategori['is_active'] =
        (bool) $kategori['is_active'];


    http_response_code(201);

    response(
        true,
        "Kategori berhasil ditambahkan",
        $kategori
    );

} catch (PDOException $e) {

    if ($e->getCode() === '23000') {

        http_response_code(409);

        response(
            false,
            "Kategori dengan nama tersebut sudah tersedia"
        );
    }


    http_response_code(500);

    response(
        false,
        "Gagal menambahkan kategori",
        [
            "error" => $e->getMessage()
        ]
    );
}