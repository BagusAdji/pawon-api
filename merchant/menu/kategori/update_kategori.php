<?php
require_once __DIR__
    . "/../../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../helpers/response.php";
require_once __DIR__ . "/../../../middleware/auth.php";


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

    /*
    |--------------------------------------------------------------------------
    | Ambil kategori sekaligus cek kepemilikan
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
        "
    );


    $cekKategori->execute([
        $kategoriId,
        $userId
    ]);


    $kategoriLama = $cekKategori->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$kategoriLama) {

        http_response_code(404);

        response(
            false,
            "Kategori tidak ditemukan atau bukan milik merchant"
        );
    }


    $namaKategori = array_key_exists(
        'nama_kategori',
        $data
    )
        ? preg_replace(
            '/\s+/',
            ' ',
            trim(
                (string) $data['nama_kategori']
            )
        )
        : $kategoriLama['nama_kategori'];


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
        : (int) $kategoriLama['urutan'];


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
    | Cek nama duplikat
    |--------------------------------------------------------------------------
    */

    $cekDuplikat = $pdo->prepare(
        "
        SELECT id

        FROM kategori_menu

        WHERE
            warung_id = ?
            AND id != ?
            AND LOWER(TRIM(nama_kategori))
                = LOWER(TRIM(?))

        LIMIT 1
        "
    );


    $cekDuplikat->execute([
        (int) $kategoriLama['warung_id'],
        $kategoriId,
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
    | Update kategori
    |--------------------------------------------------------------------------
    */

    $query = $pdo->prepare(
        "
        UPDATE kategori_menu

        SET
            nama_kategori = ?,
            urutan = ?,
            updated_at = CURRENT_TIMESTAMP

        WHERE id = ?
        "
    );


    $query->execute([
        $namaKategori,
        $urutan,
        $kategoriId
    ]);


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


    response(
        true,
        "Kategori berhasil diperbarui",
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
        "Gagal memperbarui kategori",
        [
            "error" => $e->getMessage()
        ]
    );
}