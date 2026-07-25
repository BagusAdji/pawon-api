<?php

require_once __DIR__ . '/../helpers/cors.php';
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/upload_image.php';
require_once __DIR__ . '/../middleware/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    response(false, 'Method harus POST');
}

$user = auth();

if ($user['role'] !== 'merchant') {
    http_response_code(403);
    response(false, 'Akses hanya untuk merchant');
}

$userId = (int) $user['id'];

$queryWarung = $pdo->prepare(
    "
    SELECT
        id,
        nama_warung,
        foto_warung
    FROM warung
    WHERE user_id = ?
    LIMIT 1
    "
);

$queryWarung->execute([$userId]);
$warung = $queryWarung->fetch(PDO::FETCH_ASSOC);

if (!$warung) {
    http_response_code(404);
    response(false, 'Data warung belum tersedia. Buat warung terlebih dahulu');
}

if (!isset($_FILES['foto'])) {
    http_response_code(422);
    response(false, "File gambar wajib dikirim pada field 'foto'");
}

$newImage = null;

try {
    $newImage = uploadImage(
        $_FILES['foto'],
        'warung',
        'warung_' . (int) $warung['id']
    );

    $pdo->beginTransaction();

    $update = $pdo->prepare(
        "
        UPDATE warung
        SET
            foto_warung = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE
            id = ?
            AND user_id = ?
        "
    );

    $update->execute([
        $newImage['path'],
        (int) $warung['id'],
        $userId
    ]);

    if ($update->rowCount() < 1) {
        throw new RuntimeException('Data warung gagal diperbarui');
    }

    $pdo->commit();

    $oldImageDeleted = deleteManagedImage($warung['foto_warung']);

    response(
        true,
        'Foto warung berhasil diunggah',
        [
            'warung_id' => (int) $warung['id'],
            'nama_warung' => $warung['nama_warung'],
            'foto_warung' => $newImage['path'],
            'file' => $newImage,
            'foto_lama_terhapus' => $oldImageDeleted
        ]
    );
} catch (ImageUploadException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (is_array($newImage) && isset($newImage['path'])) {
        deleteManagedImage($newImage['path']);
    }

    http_response_code($e->getHttpStatus());
    response(false, $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (is_array($newImage) && isset($newImage['path'])) {
        deleteManagedImage($newImage['path']);
    }

    http_response_code(500);
    response(false, 'Gagal memperbarui foto warung');
}

?>
