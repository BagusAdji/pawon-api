<?php
require_once __DIR__
    . "/../../helpers/cors.php";
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/upload_image.php';
require_once __DIR__ . '/../../middleware/auth.php';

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

$menuId = filter_var(
    $_POST['menu_id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

if ($menuId === false) {
    http_response_code(422);
    response(false, "menu_id wajib dikirim sebagai field form-data yang valid");
}

$menuId = (int) $menuId;

$queryMenu = $pdo->prepare(
    "
    SELECT
        m.id,
        m.nama_menu,
        m.foto_menu,
        m.warung_id,
        w.is_active AS warung_is_active
    FROM menu AS m
    INNER JOIN warung AS w
        ON w.id = m.warung_id
    WHERE
        m.id = ?
        AND w.user_id = ?
    LIMIT 1
    "
);

$queryMenu->execute([
    $menuId,
    $userId
]);

$menu = $queryMenu->fetch(PDO::FETCH_ASSOC);

if (!$menu) {
    http_response_code(404);
    response(false, 'Menu tidak ditemukan atau bukan milik merchant');
}

if (!(bool) $menu['warung_is_active']) {
    http_response_code(409);
    response(false, 'Warung sedang dinonaktifkan');
}

if (!isset($_FILES['foto'])) {
    http_response_code(422);
    response(false, "File gambar wajib dikirim pada field 'foto'");
}

$newImage = null;

try {
    $newImage = uploadImage(
        $_FILES['foto'],
        'menu',
        'menu_' . $menuId
    );

    $pdo->beginTransaction();

    $update = $pdo->prepare(
        "
        UPDATE menu
        SET
            foto_menu = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE
            id = ?
            AND warung_id = ?
        "
    );

    $update->execute([
        $newImage['path'],
        $menuId,
        (int) $menu['warung_id']
    ]);

    if ($update->rowCount() < 1) {
        throw new RuntimeException('Data menu gagal diperbarui');
    }

    $pdo->commit();

    $oldImageDeleted = deleteManagedImage($menu['foto_menu']);

    response(
        true,
        'Foto menu berhasil diunggah',
        [
            'menu_id' => $menuId,
            'nama_menu' => $menu['nama_menu'],
            'foto_menu' => $newImage['path'],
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
    response(false, 'Gagal memperbarui foto menu');
}

?>
