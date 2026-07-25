<?php

require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json");

require_once "../middleware/auth.php";
require_once "../helpers/response.php";


// cek token login

$user = auth();


// hanya merchant yang boleh akses

if ($user['role'] !== 'merchant') {

    response(
        false,
        "Akses hanya untuk merchant"
    );

}


// kirim data profile

response(
    true,
    "Data profil merchant berhasil ditemukan",
    [
        "id" => $user['id'],
        "nama_lengkap" => $user['nama_lengkap'],
        "email" => $user['email'],
        "no_hp" => $user['no_hp'],
        "role" => $user['role'],
        "status" => $user['status']
    ]
);

?>