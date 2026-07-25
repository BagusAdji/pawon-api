<?php
require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json");

require_once "../config/database.php";


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    echo json_encode([
        "status" => false,
        "message" => "Method harus POST"
    ]);

    exit;
}



$data = json_decode(
    file_get_contents("php://input"),
    true
);



if (
    empty($data['nama_lengkap']) ||
    empty($data['email']) ||
    empty($data['password'])
) {

    echo json_encode([
        "status" => false,
        "message" => "Data tidak lengkap"
    ]);

    exit;
}



$nama = $data['nama_lengkap'];
$email = $data['email'];
$password = $data['password'];
$no_hp = $data['no_hp'] ?? null;



// cek email sudah ada atau belum

$cek = $pdo->prepare(
    "SELECT id FROM users WHERE email = ?"
);

$cek->execute([$email]);



if ($cek->rowCount() > 0) {

    echo json_encode([
        "status" => false,
        "message" => "Email sudah digunakan"
    ]);

    exit;
}



// encrypt password

$password_hash = password_hash(
    $password,
    PASSWORD_DEFAULT
);



// simpan user

$query = $pdo->prepare(
    "
INSERT INTO users
(
nama_lengkap,
email,
no_hp,
password_hash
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



$simpan = $query->execute([
    $nama,
    $email,
    $no_hp,
    $password_hash
]);



if ($simpan) {

    echo json_encode([

        "status" => true,

        "message" => "Register berhasil"

    ]);
} else {

    echo json_encode([

        "status" => false,

        "message" => "Register gagal"

    ]);
}
