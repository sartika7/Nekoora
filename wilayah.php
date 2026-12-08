<?php
header('Content-Type: application/json');

// Alamat API. Kalau tidak jalan, ganti dengan alamat cadangan di bawahnya.
$base = 'https://wilayah.id/api';
// $base = 'https://emsifa.github.io/api-wilayah-indonesia/api';

// if (isset($_GET['provinsi'])) {
//     $url = $base . '/regencies/' . urlencode($_GET['provinsi']) . '.json';   // kabupaten/kota
// } else {
//     $url = $base . '/provinces.json';                                        // semua provinsi
// }

// tipe: provinces, regencies, districts, villages | kode: kode wilayah induknya
$tipe = $_GET['tipe'] ?? (isset($_GET['provinsi']) ? 'regencies' : 'provinces');
$kode = $_GET['kode'] ?? $_GET['provinsi'] ?? '';

if (!in_array($tipe, ['provinces', 'regencies', 'districts', 'villages'])) {
    exit;
}

$url = ($tipe == 'provinces') ? "$base/provinces.json" : "$base/$tipe/" . urlencode($kode) . ".json";



// Identitas browser + lewati cek sertifikat (hanya untuk latihan di komputer sendiri)
$konteks = stream_context_create([
    'http' => ['header' => "User-Agent: Mozilla/5.0\r\n"],
    'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false]
]);

$hasil = @file_get_contents($url, false, $konteks);

if ($hasil === false) {
    echo json_encode([
        'status'  => false,
        'message' => 'Gagal menghubungi API',
        'detail'  => error_get_last()['message'] ?? '',
        'data'    => null
    ]);
    exit;
}

// Samakan bentuk data dari API mana pun menjadi: id dan name
$json   = json_decode($hasil, true);
$daftar = $json['data'] ?? $json;

$data = [];
foreach ($daftar as $baris) {
    $data[] = [
        'id'   => $baris['id'] ?? $baris['code'] ?? '',
        'name' => $baris['name'] ?? ''
    ];
}

echo json_encode(['status' => true, 'jumlah' => count($data), 'data' => $data]);
?>