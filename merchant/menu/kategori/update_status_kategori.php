<?php
require_once __DIR__
    . "/../../../helpers/cors.php";
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../helpers/response.php";
require_once __DIR__ . "/../../../middleware/auth.php";


if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {

    http_response_code(405);

    response(
        false,
        "Method harus PATCH"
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


if (!array_key_exists('is_active', $data)) {

    http_response_code(422);

    response(
        false,
        "is_active wajib diisi"
    );
}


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


$kategoriId = (int) $kategoriId;


try {

    $cekKategori = $pdo->prepare(
        "
        SELECT
            km.id,
            km.warung_id,
            km.nama_kategori,
            km.urutan,
            km.is_active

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


    $kategori = $cekKategori->fetch(
        PDO::FETCH_ASSOC
    );


    if (!$kategori) {

        http_response_code(404);

        response(
            false,
            "Kategori tidak ditemukan atau bukan milik merchant"
        );
    }


    if ((int) $kategori['is_active'] === $isActive) {

        response(
            true,
            "Status kategori tidak berubah",
            [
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
            ]
        );
    }


    $query = $pdo->prepare(
        "
        UPDATE kategori_menu

        SET
            is_active = ?,
            updated_at = CURRENT_TIMESTAMP

        WHERE id = ?
        "
    );


    $query->execute([
        $isActive,
        $kategoriId
    ]);


    response(
        true,
        "Status kategori berhasil diperbarui",
        [
            "id" =>
                (int) $kategori['id'],

            "warung_id" =>
                (int) $kategori['warung_id'],

            "nama_kategori" =>
                $kategori['nama_kategori'],

            "urutan" =>
                (int) $kategori['urutan'],

            "is_active" =>
                (bool) $isActive,

            "status_label" =>
                $isActive === 1
                    ? "aktif"
                    : "nonaktif"
        ]
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal memperbarui status kategori",
        [
            "error" => $e->getMessage()
        ]
    );
}