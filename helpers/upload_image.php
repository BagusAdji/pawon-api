<?php

/**
 * Exception khusus agar endpoint dapat mengembalikan HTTP status yang tepat.
 */
class ImageUploadException extends RuntimeException
{
    private $httpStatus;

    public function __construct($message, $httpStatus = 422)
    {
        parent::__construct($message);
        $this->httpStatus = (int) $httpStatus;
    }

    public function getHttpStatus()
    {
        return $this->httpStatus;
    }
}

/**
 * Menyimpan gambar upload ke folder /uploads/{subdirectory}.
 *
 * @param array  $file         Nilai dari $_FILES['foto'].
 * @param string $subdirectory Contoh: warung atau menu.
 * @param string $prefix       Awalan nama file agar mudah dikenali.
 * @param int    $maxSizeBytes Batas ukuran file. Default 2 MB.
 *
 * @return array Informasi file tersimpan, termasuk path relatif untuk database.
 * @throws ImageUploadException
 */
function uploadImage($file, $subdirectory, $prefix = 'image', $maxSizeBytes = 5242880   )
{
    if (!is_array($file)) {
        throw new ImageUploadException('File gambar wajib dikirim');
    }

    $requiredKeys = ['name', 'tmp_name', 'error', 'size'];

    foreach ($requiredKeys as $key) {
        if (!array_key_exists($key, $file)) {
            throw new ImageUploadException('Data file upload tidak lengkap');
        }
    }

    $uploadError = (int) $file['error'];

    if ($uploadError !== UPLOAD_ERR_OK) {
        $uploadErrorMessages = [
            UPLOAD_ERR_INI_SIZE => 'Ukuran gambar melebihi batas upload server',
            UPLOAD_ERR_FORM_SIZE => 'Ukuran gambar melebihi batas formulir',
            UPLOAD_ERR_PARTIAL => 'Gambar hanya terunggah sebagian',
            UPLOAD_ERR_NO_FILE => 'File gambar wajib dipilih',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara server tidak tersedia',
            UPLOAD_ERR_CANT_WRITE => 'Server gagal menyimpan gambar',
            UPLOAD_ERR_EXTENSION => 'Upload gambar dihentikan oleh ekstensi server'
        ];

        $message = isset($uploadErrorMessages[$uploadError])
            ? $uploadErrorMessages[$uploadError]
            : 'Terjadi kesalahan saat mengunggah gambar';

        $status = in_array(
            $uploadError,
            [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION],
            true
        ) ? 500 : 422;

        throw new ImageUploadException($message, $status);
    }

    $size = (int) $file['size'];

    if ($size < 1) {
        throw new ImageUploadException('File gambar kosong atau rusak');
    }

    if ($size > (int) $maxSizeBytes) {
        $maxMegabytes = round($maxSizeBytes / 1048576, 1);

        throw new ImageUploadException(
            'Ukuran gambar maksimal ' . $maxMegabytes . ' MB'
        );
    }

    $tmpName = (string) $file['tmp_name'];

    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new ImageUploadException('File upload tidak valid');
    }

    if (!function_exists('finfo_open')) {
        throw new ImageUploadException(
            'Ekstensi PHP fileinfo belum aktif pada server',
            500
        );
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);

    if ($finfo === false) {
        throw new ImageUploadException('Server gagal memeriksa tipe gambar', 500);
    }

    $mimeType = finfo_file($finfo, $tmpName);
    finfo_close($finfo);

    $allowedMimeTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowedMimeTypes[$mimeType])) {
        throw new ImageUploadException(
            'Format gambar harus JPG, PNG, atau WEBP'
        );
    }

    $imageInfo = @getimagesize($tmpName);

    if ($imageInfo === false) {
        throw new ImageUploadException('File yang dikirim bukan gambar yang valid');
    }

    $width = isset($imageInfo[0]) ? (int) $imageInfo[0] : 0;
    $height = isset($imageInfo[1]) ? (int) $imageInfo[1] : 0;

    if ($width < 1 || $height < 1) {
        throw new ImageUploadException('Dimensi gambar tidak valid');
    }

    if ($width > 8000 || $height > 8000) {
        throw new ImageUploadException(
            'Dimensi gambar maksimal 8000 × 8000 piksel'
        );
    }

    $subdirectory = strtolower(trim((string) $subdirectory));

    if (!preg_match('/^[a-z0-9_-]+$/', $subdirectory)) {
        throw new ImageUploadException('Folder tujuan gambar tidak valid', 500);
    }

    $safePrefix = preg_replace(
        '/[^a-zA-Z0-9_-]+/',
        '_',
        trim((string) $prefix)
    );

    $safePrefix = trim($safePrefix, '_-');

    if ($safePrefix === '') {
        $safePrefix = 'image';
    }

    try {
        $randomName = bin2hex(random_bytes(16));
    } catch (Exception $e) {
        throw new ImageUploadException('Server gagal membuat nama gambar', 500);
    }

    $extension = $allowedMimeTypes[$mimeType];
    $fileName = $safePrefix . '_' . $randomName . '.' . $extension;

    $apiRoot = dirname(__DIR__);
    $uploadRoot = $apiRoot . DIRECTORY_SEPARATOR . 'uploads';
    $destinationDirectory = $uploadRoot . DIRECTORY_SEPARATOR . $subdirectory;

    if (
        !is_dir($destinationDirectory) &&
        !mkdir($destinationDirectory, 0755, true) &&
        !is_dir($destinationDirectory)
    ) {
        throw new ImageUploadException(
            'Folder penyimpanan gambar tidak dapat dibuat',
            500
        );
    }

    if (!is_writable($destinationDirectory)) {
        throw new ImageUploadException(
            'Folder penyimpanan gambar tidak dapat ditulis',
            500
        );
    }

    $destinationPath = $destinationDirectory . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $destinationPath)) {
        throw new ImageUploadException('Gambar gagal disimpan ke server', 500);
    }

    @chmod($destinationPath, 0644);

    return [
        'path' => 'uploads/' . $subdirectory . '/' . $fileName,
        'file_name' => $fileName,
        'mime_type' => $mimeType,
        'size_bytes' => $size,
        'width' => $width,
        'height' => $height
    ];
}

/**
 * Menghapus gambar yang dikelola API.
 * Hanya path relatif di dalam folder uploads/ yang boleh dihapus.
 *
 * @param string|null $relativePath
 * @return bool true jika file tidak ada atau berhasil dihapus.
 */
function deleteManagedImage($relativePath)
{
    if ($relativePath === null) {
        return true;
    }

    $relativePath = trim((string) $relativePath);

    if ($relativePath === '') {
        return true;
    }

    $relativePath = str_replace('\\', '/', $relativePath);

    if (
        strpos($relativePath, "\0") !== false ||
        strpos($relativePath, '../') !== false ||
        strpos($relativePath, '..\\') !== false ||
        strpos($relativePath, 'uploads/') !== 0
    ) {
        return false;
    }

    $apiRoot = dirname(__DIR__);
    $uploadRoot = realpath($apiRoot . DIRECTORY_SEPARATOR . 'uploads');

    if ($uploadRoot === false) {
        return true;
    }

    $candidatePath = $apiRoot . DIRECTORY_SEPARATOR . str_replace(
        '/',
        DIRECTORY_SEPARATOR,
        $relativePath
    );

    if (!file_exists($candidatePath)) {
        return true;
    }

    $realCandidatePath = realpath($candidatePath);

    if ($realCandidatePath === false || !is_file($realCandidatePath)) {
        return false;
    }

    $uploadRootPrefix = rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    if (strpos($realCandidatePath, $uploadRootPrefix) !== 0) {
        return false;
    }

    return unlink($realCandidatePath);
}

?>
