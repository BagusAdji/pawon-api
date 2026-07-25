<?php
require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json");


require_once "../middleware/auth.php";


$user = auth();


response(
    true,
    "User berhasil ditemukan",
    $user
);

?>