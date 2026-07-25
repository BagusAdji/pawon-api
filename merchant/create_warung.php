<?php

require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";


/*
|--------------------------------------------------------------------------
| Validasi metode request
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    response(
        false,
        "Method harus POST"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi token dan role
|--------------------------------------------------------------------------
*/

$user = auth();


if ($user['role'] !== 'merchant') {

    http_response_code(403);

    response(
        false,
        "Akses hanya untuk merchant"
    );
}


$userId = (int) $user['id'];


/*
|--------------------------------------------------------------------------
| Membaca JSON request
|--------------------------------------------------------------------------
*/

$rawInput = file_get_contents("php://input");

$data = json_decode(
    $rawInput,
    true
);


if (!is_array($data)) {

    http_response_code(400);

    response(
        false,
        "Format JSON tidak valid"
    );
}


/*
|--------------------------------------------------------------------------
| Fungsi bantuan
|--------------------------------------------------------------------------
*/

function nullableString($value)
{
    if ($value === null) {
        return null;
    }

    $value = trim((string) $value);

    return $value === '' ? null : $value;
}


function normalizeTime($value)
{
    $value = trim((string) $value);

    // Format HH:MM
    if (
        preg_match(
            '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',
            $value
        )
    ) {
        return $value . ":00";
    }

    // Format HH:MM:SS
    if (
        preg_match(
            '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/',
            $value
        )
    ) {
        return $value;
    }

    return null;
}


/*
|--------------------------------------------------------------------------
| Mengambil data warung
|--------------------------------------------------------------------------
*/

$namaWarung = trim(
    (string) ($data['nama_warung'] ?? '')
);

$deskripsi = nullableString(
    $data['deskripsi'] ?? null
);

/*
 * Jika no_hp_warung tidak dikirim,
 * gunakan nomor HP akun merchant.
 */
$noHpWarung = nullableString(
    $data['no_hp_warung'] ??
    $user['no_hp'] ??
    null
);

$kodeProvinsi = nullableString(
    $data['kode_provinsi'] ?? null
);

$kodeKabupaten = nullableString(
    $data['kode_kabupaten'] ?? null
);

$alamatLengkap = trim(
    (string) ($data['alamat_lengkap'] ?? '')
);

$kodePos = nullableString(
    $data['kode_pos'] ?? null
);

// Foto diunggah setelah warung dibuat melalui upload_foto_warung.php.
$fotoWarung = null;

$waktuRataRataPesanan = isset(
    $data['waktu_rata_rata_pesanan']
)
    ? (int) $data['waktu_rata_rata_pesanan']
    : 5;


/*
|--------------------------------------------------------------------------
| Validasi field wajib
|--------------------------------------------------------------------------
*/

if ($namaWarung === '') {

    http_response_code(422);

    response(
        false,
        "Nama warung wajib diisi"
    );
}


if ($noHpWarung === null) {

    http_response_code(422);

    response(
        false,
        "Nomor HP warung wajib diisi"
    );
}


if ($alamatLengkap === '') {

    http_response_code(422);

    response(
        false,
        "Alamat lengkap wajib diisi"
    );
}


if (
    !array_key_exists('latitude', $data) ||
    !is_numeric($data['latitude'])
) {

    http_response_code(422);

    response(
        false,
        "Latitude wajib diisi dengan angka"
    );
}


if (
    !array_key_exists('longitude', $data) ||
    !is_numeric($data['longitude'])
) {

    http_response_code(422);

    response(
        false,
        "Longitude wajib diisi dengan angka"
    );
}


$latitude = (float) $data['latitude'];
$longitude = (float) $data['longitude'];


if ($latitude < -90 || $latitude > 90) {

    http_response_code(422);

    response(
        false,
        "Latitude harus berada antara -90 sampai 90"
    );
}


if ($longitude < -180 || $longitude > 180) {

    http_response_code(422);

    response(
        false,
        "Longitude harus berada antara -180 sampai 180"
    );
}


$jamBuka = normalizeTime(
    $data['jam_buka'] ?? ''
);

$jamTutup = normalizeTime(
    $data['jam_tutup'] ?? ''
);


if ($jamBuka === null) {

    http_response_code(422);

    response(
        false,
        "Jam buka harus menggunakan format HH:MM"
    );
}


if ($jamTutup === null) {

    http_response_code(422);

    response(
        false,
        "Jam tutup harus menggunakan format HH:MM"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi panjang data
|--------------------------------------------------------------------------
*/

if (strlen($namaWarung) > 150) {

    http_response_code(422);

    response(
        false,
        "Nama warung maksimal 150 karakter"
    );
}


if (strlen($noHpWarung) > 20) {

    http_response_code(422);

    response(
        false,
        "Nomor HP warung maksimal 20 karakter"
    );
}


if (
    $kodePos !== null &&
    strlen($kodePos) > 10
) {

    http_response_code(422);

    response(
        false,
        "Kode pos maksimal 10 karakter"
    );
}


if (
    $fotoWarung !== null &&
    strlen($fotoWarung) > 255
) {

    http_response_code(422);

    response(
        false,
        "Lokasi foto warung maksimal 255 karakter"
    );
}


if (
    $waktuRataRataPesanan < 1 ||
    $waktuRataRataPesanan > 1440
) {

    http_response_code(422);

    response(
        false,
        "Waktu rata-rata pesanan harus antara 1 sampai 1440 menit"
    );
}


/*
|--------------------------------------------------------------------------
| Validasi provinsi dan kabupaten
|--------------------------------------------------------------------------
|
| Kedua kode boleh dikosongkan sementara.
| Tetapi jika salah satu diisi, keduanya harus diisi.
|
*/

if (
    ($kodeProvinsi === null && $kodeKabupaten !== null) ||
    ($kodeProvinsi !== null && $kodeKabupaten === null)
) {

    http_response_code(422);

    response(
        false,
        "Kode provinsi dan kode kabupaten harus diisi bersamaan"
    );
}


if (
    $kodeProvinsi !== null &&
    $kodeKabupaten !== null
) {

    $cekWilayah = $pdo->prepare(
        "
        SELECT
            k.kode_kabupaten

        FROM wilayah_kabupaten AS k

        INNER JOIN wilayah_provinsi AS p
            ON p.kode_provinsi = k.kode_provinsi

        WHERE
            p.kode_provinsi = ?
            AND k.kode_kabupaten = ?

        LIMIT 1
        "
    );


    $cekWilayah->execute([
        $kodeProvinsi,
        $kodeKabupaten
    ]);


    if (!$cekWilayah->fetch()) {

        http_response_code(422);

        response(
            false,
            "Provinsi atau kabupaten tidak valid"
        );
    }
}


/*
|--------------------------------------------------------------------------
| Memastikan merchant belum mempunyai warung
|--------------------------------------------------------------------------
*/

$cekWarung = $pdo->prepare(
    "
    SELECT id

    FROM warung

    WHERE user_id = ?

    LIMIT 1
    "
);


$cekWarung->execute([
    $userId
]);


if ($cekWarung->fetch()) {

    http_response_code(409);

    response(
        false,
        "Merchant sudah mempunyai warung"
    );
}


/*
|--------------------------------------------------------------------------
| Menyimpan data warung
|--------------------------------------------------------------------------
*/

try {

    $query = $pdo->prepare(
        "
        INSERT INTO warung
        (
            user_id,
            nama_warung,
            deskripsi,
            no_hp_warung,
            kode_provinsi,
            kode_kabupaten,
            alamat_lengkap,
            kode_pos,
            latitude,
            longitude,
            jam_buka,
            jam_tutup,
            waktu_rata_rata_pesanan,
            status_dapur,
            foto_warung,
            is_active
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            'tutup',
            ?,
            1
        )
        "
    );


    $query->execute([
        $userId,
        $namaWarung,
        $deskripsi,
        $noHpWarung,
        $kodeProvinsi,
        $kodeKabupaten,
        $alamatLengkap,
        $kodePos,
        $latitude,
        $longitude,
        $jamBuka,
        $jamTutup,
        $waktuRataRataPesanan,
        $fotoWarung
    ]);


    $warungId = (int) $pdo->lastInsertId();


    /*
    |--------------------------------------------------------------------------
    | Mengambil kembali data yang baru dibuat
    |--------------------------------------------------------------------------
    */

    $getWarung = $pdo->prepare(
        "
        SELECT
            id,
            user_id,
            nama_warung,
            deskripsi,
            no_hp_warung,
            kode_provinsi,
            kode_kabupaten,
            alamat_lengkap,
            kode_pos,
            latitude,
            longitude,
            jam_buka,
            jam_tutup,
            waktu_rata_rata_pesanan,
            status_dapur,
            foto_warung,
            is_active,
            created_at,
            updated_at

        FROM warung

        WHERE id = ?

        LIMIT 1
        "
    );


    $getWarung->execute([
        $warungId
    ]);


    $warung = $getWarung->fetch();


    $warung['id'] = (int) $warung['id'];
    $warung['user_id'] = (int) $warung['user_id'];
    $warung['latitude'] = (float) $warung['latitude'];
    $warung['longitude'] = (float) $warung['longitude'];

    $warung['waktu_rata_rata_pesanan'] =
        (int) $warung['waktu_rata_rata_pesanan'];

    $warung['is_active'] =
        (bool) $warung['is_active'];


    http_response_code(201);

    response(
        true,
        "Warung berhasil dibuat",
        $warung
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal membuat warung",
        [
            "error" => $e->getMessage()
        ]
    );
}