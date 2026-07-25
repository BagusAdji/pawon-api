<?php

require_once __DIR__ . '/../helpers/cors.php';
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";


if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {

    http_response_code(405);

    response(
        false,
        "Method harus PUT"
    );
}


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
| Ambil warung merchant
|--------------------------------------------------------------------------
*/

$cekWarung = $pdo->prepare(
    "
    SELECT *

    FROM warung

    WHERE user_id = ?

    LIMIT 1
    "
);

$cekWarung->execute([
    $userId
]);

$warungLama = $cekWarung->fetch(PDO::FETCH_ASSOC);


if (!$warungLama) {

    http_response_code(404);

    response(
        false,
        "Data warung belum tersedia"
    );
}


/*
|--------------------------------------------------------------------------
| Membaca JSON
|--------------------------------------------------------------------------
*/

$data = json_decode(
    file_get_contents("php://input"),
    true
);


if (!is_array($data)) {

    http_response_code(400);

    response(
        false,
        "Format JSON tidak valid"
    );
}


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

    if (
        preg_match(
            '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',
            $value
        )
    ) {
        return $value . ":00";
    }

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
| Gabungkan data baru dengan data lama
|--------------------------------------------------------------------------
*/

$namaWarung = array_key_exists('nama_warung', $data)
    ? trim((string) $data['nama_warung'])
    : $warungLama['nama_warung'];

$deskripsi = array_key_exists('deskripsi', $data)
    ? nullableString($data['deskripsi'])
    : $warungLama['deskripsi'];

$noHpWarung = array_key_exists('no_hp_warung', $data)
    ? nullableString($data['no_hp_warung'])
    : $warungLama['no_hp_warung'];

$kodeProvinsi = array_key_exists('kode_provinsi', $data)
    ? nullableString($data['kode_provinsi'])
    : $warungLama['kode_provinsi'];

$kodeKabupaten = array_key_exists('kode_kabupaten', $data)
    ? nullableString($data['kode_kabupaten'])
    : $warungLama['kode_kabupaten'];

$alamatLengkap = array_key_exists('alamat_lengkap', $data)
    ? trim((string) $data['alamat_lengkap'])
    : $warungLama['alamat_lengkap'];

$kodePos = array_key_exists('kode_pos', $data)
    ? nullableString($data['kode_pos'])
    : $warungLama['kode_pos'];

$latitude = array_key_exists('latitude', $data)
    ? $data['latitude']
    : $warungLama['latitude'];

$longitude = array_key_exists('longitude', $data)
    ? $data['longitude']
    : $warungLama['longitude'];

$jamBukaInput = array_key_exists('jam_buka', $data)
    ? $data['jam_buka']
    : $warungLama['jam_buka'];

$jamTutupInput = array_key_exists('jam_tutup', $data)
    ? $data['jam_tutup']
    : $warungLama['jam_tutup'];

$waktuRataRataPesanan =
    array_key_exists('waktu_rata_rata_pesanan', $data)
        ? (int) $data['waktu_rata_rata_pesanan']
        : (int) $warungLama['waktu_rata_rata_pesanan'];

// Foto hanya diubah melalui upload_foto_warung.php.
// Endpoint profil ini selalu mempertahankan foto yang sudah tersimpan.
$fotoWarung = $warungLama['foto_warung'];


/*
|--------------------------------------------------------------------------
| Validasi
|--------------------------------------------------------------------------
*/

if ($namaWarung === '') {

    http_response_code(422);

    response(
        false,
        "Nama warung wajib diisi"
    );
}


if (strlen($namaWarung) > 150) {

    http_response_code(422);

    response(
        false,
        "Nama warung maksimal 150 karakter"
    );
}


if ($noHpWarung === null) {

    http_response_code(422);

    response(
        false,
        "Nomor HP warung wajib diisi"
    );
}


if (strlen($noHpWarung) > 20) {

    http_response_code(422);

    response(
        false,
        "Nomor HP warung maksimal 20 karakter"
    );
}


if ($alamatLengkap === '') {

    http_response_code(422);

    response(
        false,
        "Alamat lengkap wajib diisi"
    );
}


if (!is_numeric($latitude)) {

    http_response_code(422);

    response(
        false,
        "Latitude harus berupa angka"
    );
}


if (!is_numeric($longitude)) {

    http_response_code(422);

    response(
        false,
        "Longitude harus berupa angka"
    );
}


$latitude = (float) $latitude;
$longitude = (float) $longitude;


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


$jamBuka = normalizeTime($jamBukaInput);
$jamTutup = normalizeTime($jamTutupInput);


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


/*
|--------------------------------------------------------------------------
| Validasi wilayah
|--------------------------------------------------------------------------
*/

if (
    $kodeProvinsi !== null &&
    $kodeKabupaten !== null
) {

    $cekWilayah = $pdo->prepare(
        "
        SELECT k.kode_kabupaten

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
| Update data
|--------------------------------------------------------------------------
*/

try {

    $query = $pdo->prepare(
        "
        UPDATE warung

        SET
            nama_warung = ?,
            deskripsi = ?,
            no_hp_warung = ?,
            kode_provinsi = ?,
            kode_kabupaten = ?,
            alamat_lengkap = ?,
            kode_pos = ?,
            latitude = ?,
            longitude = ?,
            jam_buka = ?,
            jam_tutup = ?,
            waktu_rata_rata_pesanan = ?,
            foto_warung = ?,
            updated_at = CURRENT_TIMESTAMP

        WHERE user_id = ?
        "
    );


    $query->execute([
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
        $fotoWarung,
        $userId
    ]);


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

        WHERE user_id = ?

        LIMIT 1
        "
    );


    $getWarung->execute([
        $userId
    ]);


    $warung = $getWarung->fetch(PDO::FETCH_ASSOC);

    $warung['id'] = (int) $warung['id'];
    $warung['user_id'] = (int) $warung['user_id'];
    $warung['latitude'] = (float) $warung['latitude'];
    $warung['longitude'] = (float) $warung['longitude'];

    $warung['waktu_rata_rata_pesanan'] =
        (int) $warung['waktu_rata_rata_pesanan'];

    $warung['is_active'] =
        (bool) $warung['is_active'];


    response(
        true,
        "Data warung berhasil diperbarui",
        $warung
    );

} catch (PDOException $e) {

    http_response_code(500);

    response(
        false,
        "Gagal memperbarui data warung",
        [
            "error" => $e->getMessage()
        ]
    );
}