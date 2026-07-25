<?php

header("Content-Type: application/json");

require_once "../config/database.php";
require_once "../helpers/response.php";
require_once "../middleware/auth.php";


$user = auth();


$headers = getallheaders();

$token = null;


if(isset($headers['Authorization'])){

    preg_match(
        '/Bearer\s(\S+)/',
        $headers['Authorization'],
        $matches
    );

    if(isset($matches[1])){
        $token = $matches[1];
    }

}


if(!$token){

    response(
        false,
        "Token tidak ditemukan"
    );

}


// hapus token aktif

$stmt = $pdo->prepare(
    "
    DELETE FROM api_tokens
    WHERE token_hash = ?
    "
);


$stmt->execute([
    hash('sha256', $token)
]);


$deleted = $stmt->rowCount();



if($deleted == 0){

    response(
        false,
        "Token tidak ditemukan di database"
    );

}



response(
    true,
    "Logout berhasil",
    [
        "deleted_token" => $deleted
    ]
);

?>