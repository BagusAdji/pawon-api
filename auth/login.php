<?php
require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json");


require_once "../config/database.php";
require_once "../helpers/response.php";



if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    response(
        false,
        "Method harus POST"
    );
}



$data = json_decode(
    file_get_contents("php://input"),
    true
);



if (
    empty($data['email']) ||
    empty($data['password'])
) {

    response(
        false,
        "Email dan password wajib diisi"
    );
}



$email = $data['email'];
$password = $data['password'];



// cari user berdasarkan email

$query = $pdo->prepare(
    "
SELECT
id,
nama_lengkap,
email,
no_hp,
password_hash,
role,
status

FROM users

WHERE email = ?

LIMIT 1
"
);


$query->execute([
    $email
]);



$user = $query->fetch();



if (!$user) {

    response(
        false,
        "Email tidak ditemukan"
    );
}



// cek password

if (
    !password_verify(
        $password,
        $user['password_hash']
    )
) {

    response(
        false,
        "Password salah"
    );
}



// cek status akun

if ($user['status'] !== "aktif") {

    response(
        false,
        "Akun tidak aktif"
    );
}



// buat token


$token = bin2hex(
    random_bytes(32)
);


// simpan token dalam bentuk hash

$token_hash = hash(
    'sha256',
    $token
);



$expires = date(
    "Y-m-d H:i:s",
    strtotime("+30 days")
);




// simpan token

$insert = $pdo->prepare(
    "
INSERT INTO api_tokens

(
user_id,
token_hash,
expires_at
)

VALUES

(
?,
?,
?
)

"
);


$insert->execute([

    $user['id'],

    $token_hash,

    $expires

]);



// update last login

$update = $pdo->prepare(
    "
UPDATE users

SET last_login_at = NOW()

WHERE id = ?
"
);


$update->execute([
    $user['id']
]);




// hapus password sebelum dikirim

unset(
    $user['password_hash']
);



response(
    true,
    "Login berhasil",
    [
        "token" => $token,
        "user" => $user
    ]
);
