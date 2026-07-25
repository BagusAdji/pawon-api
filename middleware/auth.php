<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";


function auth()
{

    global $pdo;


    // Ambil header Authorization

    $headers = getallheaders();


    if (!isset($headers['Authorization'])) {

        response(
            false,
            "Token tidak ditemukan"
        );
    }


    $authHeader = $headers['Authorization'];


    // Format:
    // Bearer token

    if (!preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {

        response(
            false,
            "Format token salah"
        );
    }


    $token = $matches[1];


    /*
        Cari token di database
    */

    $query = $pdo->prepare(
        "
    SELECT 
        users.id,
        users.nama_lengkap,
        users.email,
        users.no_hp,
        users.role,
        users.status

    FROM api_tokens

    JOIN users 
    ON users.id = api_tokens.user_id

    WHERE api_tokens.token_hash = ?

    LIMIT 1
    "
    );


    $tokenHash = hash('sha256', $token);

    $query->execute([
        $tokenHash
    ]);


    $user = $query->fetch();


    if (!$user) {

        response(
            false,
            "Token tidak valid"
        );
    }


    return $user;
}
