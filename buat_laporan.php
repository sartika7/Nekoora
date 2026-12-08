<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['username'], $_SESSION['role']) || $_SESSION['role'] !== 'user') {
    $tujuan = isset($_SESSION['role']) && $_SESSION['role'] === 'admin'
        ? 'dashboard.php'
        : 'belajar.html';
    header('Location: ' . $tujuan);
    exit;
}

include 'Koneksi/koneksi.php';
include __DIR__ . '/interaksi_helpers.php';
$returnTo = interaksiNavigationContext('laporan.php');

function laporanGagalDatabase(string $operasi, string $detail): void
{
    error_log('Form Laporan - ' . $operasi . ': ' . $detail);
    http_response_code(500);
    exit('Formulir laporan belum dapat dimuat. Silakan coba kembali nanti.');
}

function escapeLaporan($nilai): string
{
    return htmlspecialchars((string) ($nilai ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function panjangTeks(string $nilai)
{
    $jumlah = preg_match_all('/./us', $nilai, $karakter);
    return $jumlah === false ? null : $jumlah;
}

$usernameSesi = (string) $_SESSION['username'];
$roleSesi = (string) $_SESSION['role'];
$akunStatement = $koneksi->prepare(
    'SELECT id, foto_profil FROM login WHERE username = ? AND role = ?'
);
if (!$akunStatement) {
    laporanGagalDatabase('Menyiapkan pencarian akun', $koneksi->error);
}
if (
    !$akunStatement->bind_param('ss', $usernameSesi, $roleSesi)
    || !$akunStatement->execute()
    || !$akunStatement->store_result()
) {
    laporanGagalDatabase('Mencari akun pengguna', $akunStatement->error);
}
if ($akunStatement->num_rows !== 1) {
    $akunStatement->close();
    http_response_code(403);
    exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
}
if (!$akunStatement->bind_result($userId, $fotoProfil) || !$akunStatement->fetch()) {
    laporanGagalDatabase('Membaca akun pengguna', $akunStatement->error);
}
$akunStatement->close();
$userId = (int) $userId;
$fotoProfil = (string) ($fotoProfil ?? '');
$profilePhotoUrl = preg_match('/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/', $fotoProfil) === 1
    ? 'uploads/profil/' . rawurlencode($fotoProfil)
    : '';
$activeUserNav = 'laporan';
$activeUserTopbar = '';

$lokasiStatement = $koneksi->prepare(
    "SELECT id, nama_lokasi
     FROM lokasi_kampus
     WHERE status = ?
     ORDER BY nama_lokasi"
);
if (!$lokasiStatement) {
    laporanGagalDatabase('Menyiapkan pilihan lokasi kampus', $koneksi->error);
}
$statusLokasiAktif = 'Aktif';
if (
    !$lokasiStatement->bind_param('s', $statusLokasiAktif)
    || !$lokasiStatement->execute()
    || !$lokasiStatement->bind_result($lokasiId, $namaLokasi)
) {
    laporanGagalDatabase('Memuat pilihan lokasi kampus', $lokasiStatement->error);
}
$lokasiKampusPilihan = [];
while ($lokasiStatement->fetch()) {
    $lokasiKampusPilihan[] = [
        'id' => (int) $lokasiId,
        'nama_lokasi' => (string) $namaLokasi,
    ];
}
$lokasiStatement->close();

$jenisPilihanUrl = $_GET['jenis'] ?? '';
if (!is_string($jenisPilihanUrl) || !in_array($jenisPilihanUrl, ['Kehilangan', 'Temuan'], true)) {
    $jenisPilihanUrl = '';
}

$kategoriPilihan = [
    'Elektronik',
    'Tas',
    'Dompet',
    'Dokumen',
    'Aksesori',
    'Pakaian',
    'Perlengkapan',
    'Lainnya',
];
$jenisPilihan = ['Kehilangan', 'Temuan'];
$form = [
    'jenis_laporan' => $jenisPilihanUrl,
    'nama_barang' => '',
    'kategori' => '',
    'deskripsi' => '',
    'tanggal_kejadian' => '',
    'lokasi_umum' => '',
    'lokasi_kampus_id' => '',
];
$errors = [];
$successMessage = (string) ($_SESSION['flash_laporan'] ?? '');
$fotoPublikConsent = false;
unset($_SESSION['flash_laporan']);

if (!isset($_SESSION['csrf_laporan']) || !is_string($_SESSION['csrf_laporan'])) {
    $_SESSION['csrf_laporan'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawFotoPublikConsent = $_POST['foto_publikasi'] ?? '';
    if (!is_string($rawFotoPublikConsent) || !in_array($rawFotoPublikConsent, ['', '1'], true)) {
        $errors[] = 'Persetujuan publikasi foto tidak valid.';
    } else {
        $fotoPublikConsent = $rawFotoPublikConsent === '1';
    }

    foreach ($form as $field => $default) {
        $postedValue = $_POST[$field] ?? '';
        if (!is_string($postedValue)) {
            $errors[] = 'Ada isian formulir yang tidak valid.';
            $form[$field] = '';
        } else {
            $form[$field] = trim($postedValue);
        }
    }

    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!is_string($csrfToken) || !hash_equals($_SESSION['csrf_laporan'], $csrfToken)) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman lalu kirim kembali.';
        http_response_code(400);
    }

    if (!in_array($form['jenis_laporan'], $jenisPilihan, true)) {
        $errors[] = 'Pilih jenis laporan yang tersedia.';
    }
    if ($form['nama_barang'] === '') {
        $errors[] = 'Nama barang wajib diisi.';
    } elseif (($jumlahKarakter = panjangTeks($form['nama_barang'])) === null || $jumlahKarakter > 100) {
        $errors[] = 'Nama barang harus berisi maksimal 100 karakter yang valid.';
    }
    if (!in_array($form['kategori'], $kategoriPilihan, true)) {
        $errors[] = 'Pilih kategori barang yang tersedia.';
    }
    if ($form['deskripsi'] === '') {
        $errors[] = 'Deskripsi barang wajib diisi.';
    } elseif (panjangTeks($form['deskripsi']) === null || strlen($form['deskripsi']) > 60000) {
        $errors[] = 'Deskripsi terlalu panjang atau berisi teks yang tidak valid.';
    }

    $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $form['tanggal_kejadian']);
    $kesalahanTanggal = DateTimeImmutable::getLastErrors();
    if (
        !$tanggal
        || $tanggal->format('Y-m-d') !== $form['tanggal_kejadian']
        || ($kesalahanTanggal !== false && ($kesalahanTanggal['warning_count'] > 0 || $kesalahanTanggal['error_count'] > 0))
        || $tanggal > new DateTimeImmutable('today')
    ) {
        $errors[] = 'Masukkan tanggal kejadian yang valid dan tidak melebihi hari ini.';
    }

    if (($jumlahKarakter = panjangTeks($form['lokasi_umum'])) === null || $jumlahKarakter > 200) {
        $errors[] = 'Lokasi umum harus berisi maksimal 200 karakter yang valid.';
    }

    $lokasiKampusSimpan = null;
    $lokasiKampusId = filter_var(
        $form['lokasi_kampus_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 2147483647]]
    );
    if ($lokasiKampusId === false) {
        $errors[] = 'Pilih lokasi kampus yang tersedia.';
    } else {
        $validasiLokasiStatement = $koneksi->prepare(
            "SELECT id
             FROM lokasi_kampus
             WHERE id = ? AND status = 'Aktif'"
        );
        if (!$validasiLokasiStatement) {
            laporanGagalDatabase('Menyiapkan validasi lokasi kampus', $koneksi->error);
        }
        if (
            !$validasiLokasiStatement->bind_param('i', $lokasiKampusId)
            || !$validasiLokasiStatement->execute()
            || !$validasiLokasiStatement->store_result()
        ) {
            laporanGagalDatabase('Memvalidasi lokasi kampus', $validasiLokasiStatement->error);
        }
        if ($validasiLokasiStatement->num_rows !== 1) {
            $errors[] = 'Lokasi kampus tidak tersedia atau sudah tidak aktif. Pilih lokasi lain.';
        } else {
            $lokasiKampusSimpan = $lokasiKampusId;
        }
        $validasiLokasiStatement->close();
    }

    $fotoRelatif = null;
    $fileFoto = $_FILES['foto_barang'] ?? null;
    if (count($errors) === 0 && $fileFoto !== null) {
        if (!is_array($fileFoto)) {
            $errors[] = 'Berkas foto tidak valid.';
        } else {
            $uploadError = $fileFoto['error'] ?? UPLOAD_ERR_NO_FILE;
            if (!is_int($uploadError)) {
                $errors[] = 'Berkas foto tidak valid.';
            } elseif ($uploadError !== UPLOAD_ERR_NO_FILE) {
                if (!$fotoPublikConsent) {
                    $errors[] = 'Setujui publikasi foto sebelum mengunggah foto laporan.';
                }

                $temporaryFile = $fileFoto['tmp_name'] ?? '';
                $fileSize = $fileFoto['size'] ?? 0;
                $originalName = $fileFoto['name'] ?? '';
                if ($uploadError !== UPLOAD_ERR_OK) {
                    $errors[] = 'Foto gagal diunggah. Silakan pilih ulang berkas foto.';
                } elseif (!is_string($temporaryFile) || !is_uploaded_file($temporaryFile)) {
                    $errors[] = 'Berkas foto tidak valid.';
                } elseif (!is_int($fileSize) || $fileSize < 1 || $fileSize > 5 * 1024 * 1024) {
                    $errors[] = 'Ukuran foto harus maksimal 5 MB.';
                } elseif (!is_string($originalName)) {
                    $errors[] = 'Nama berkas foto tidak valid.';
                } else {
                    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                    $mimeByExtension = [
                        'jpg' => 'image/jpeg',
                        'jpeg' => 'image/jpeg',
                        'png' => 'image/png',
                        'webp' => 'image/webp',
                    ];
                    $expectedMime = $mimeByExtension[$extension] ?? '';
                    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
                    $detectedMime = $fileInfo ? finfo_file($fileInfo, $temporaryFile) : false;
                    if ($fileInfo) {
                        finfo_close($fileInfo);
                    }
                    $imageInfo = @getimagesize($temporaryFile);

                    if (
                        $expectedMime === ''
                        || $detectedMime !== $expectedMime
                        || !is_array($imageInfo)
                        || ($imageInfo['mime'] ?? '') !== $expectedMime
                        || ($imageInfo[0] ?? 0) < 1
                        || ($imageInfo[1] ?? 0) < 1
                        || ($imageInfo[0] ?? 0) > 5000
                        || ($imageInfo[1] ?? 0) > 5000
                    ) {
                        $errors[] = 'Format foto tidak didukung. Gunakan gambar JPG, PNG, atau WebP yang valid.';
                    } else {
                        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
                    }
                }
            }
        }
    }

    $namaFotoTersimpan = '';
    $lokasiFotoServer = '';
    if (count($errors) === 0 && isset($extension)) {
        $direktoriFoto = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'barang';
        if (!is_dir($direktoriFoto) && !@mkdir($direktoriFoto, 0755, true) && !is_dir($direktoriFoto)) {
            $errors[] = 'Folder penyimpanan foto belum dapat digunakan.';
        } else {
            $namaFotoTersimpan = 'barang_' . $userId . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
            $lokasiFotoServer = $direktoriFoto . DIRECTORY_SEPARATOR . $namaFotoTersimpan;
            if (!move_uploaded_file($temporaryFile, $lokasiFotoServer)) {
                $errors[] = 'Foto tidak dapat disimpan. Silakan coba kembali.';
            } else {
                $fotoRelatif = 'uploads/barang/' . $namaFotoTersimpan;
            }
        }
    }

    if (count($errors) === 0) {
        $provinsiLegacy = 'Gorontalo';
        $kabupatenLegacy = 'Bone Bolango';
        $kecamatanLegacy = null;
        $desaLegacy = null;
        $lokasiUmumSimpan = $form['lokasi_umum'];
        $insertStatement = $koneksi->prepare(
            "INSERT INTO laporan_barang (
                user_id, lokasi_kampus_id, jenis_laporan, nama_barang, kategori, deskripsi, tanggal_kejadian,
                provinsi, kabupaten, kecamatan, desa, lokasi_umum, foto, status
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu')"
        );
        if (!$insertStatement) {
            if ($lokasiFotoServer !== '') {
                @unlink($lokasiFotoServer);
            }
            error_log('Form Laporan - Menyiapkan penyimpanan laporan: ' . $koneksi->error);
            http_response_code(500);
            $errors[] = 'Laporan belum dapat disimpan. Silakan coba kembali nanti.';
        } elseif (
            !$insertStatement->bind_param(
                'iisssssssssss',
                $userId,
                $lokasiKampusSimpan,
                $form['jenis_laporan'],
                $form['nama_barang'],
                $form['kategori'],
                $form['deskripsi'],
                $form['tanggal_kejadian'],
                $provinsiLegacy,
                $kabupatenLegacy,
                $kecamatanLegacy,
                $desaLegacy,
                $lokasiUmumSimpan,
                $fotoRelatif
            )
            || !$insertStatement->execute()
        ) {
            $detailError = $insertStatement->error;
            $insertStatement->close();
            if ($lokasiFotoServer !== '') {
                @unlink($lokasiFotoServer);
            }
            error_log('Form Laporan - Menyimpan laporan: ' . $detailError);
            http_response_code(500);
            $errors[] = 'Laporan belum dapat disimpan. Silakan periksa kembali data dan coba lagi.';
        } else {
            $insertStatement->close();
            $_SESSION['flash_laporan'] = 'Laporan berhasil dikirim dan berstatus Menunggu.';
            header('Location: ' . $returnTo);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Buat Laporan - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
  <link rel="stylesheet" href="css/buat-laporan.css?v=form-photo-consent-20261124-1">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
</head>
<body class="user-home report-form-page">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main report-form-main">
    <?php include __DIR__ . '/user_layout_topbar.php'; ?>
    <div class="report-form-intro">
      <a class="report-back-link" href="<?= htmlspecialchars($returnTo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">&larr; Kembali ke Laporan</a>
      <p class="user-eyebrow">LAPORAN BARANG</p>
      <h1>Bantu barang menemukan jalannya</h1>
      <p>Lengkapi informasi berikut agar laporan mudah dipahami. Jangan cantumkan alamat rumah atau informasi pribadi.</p>
    </div>

    <?php if ($successMessage !== ''): ?>
      <p class="report-message report-message-success" role="status"><?= escapeLaporan($successMessage) ?></p>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
      <div class="report-message report-message-error" role="alert">
        <p>Periksa kembali formulir:</p>
        <ul>
          <?php foreach (array_unique($errors) as $error): ?>
            <li><?= escapeLaporan($error) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form class="report-form-card" action="buat_laporan.php?return_to=<?= rawurlencode($returnTo) ?>" method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= escapeLaporan($_SESSION['csrf_laporan']) ?>">

      <div class="report-form-section">
        <p class="report-form-section-kicker">01 &mdash; INFORMASI BARANG</p>
        <div class="report-form-grid">
          <div class="report-field">
            <label for="jenis_laporan">Jenis laporan <span aria-hidden="true">*</span></label>
            <select id="jenis_laporan" name="jenis_laporan" required>
              <option value="">Pilih jenis laporan</option>
              <?php foreach ($jenisPilihan as $jenis): ?>
                <option value="<?= escapeLaporan($jenis) ?>" <?= $form['jenis_laporan'] === $jenis ? 'selected' : '' ?>><?= escapeLaporan($jenis) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="report-field">
            <label for="nama_barang">Nama barang <span aria-hidden="true">*</span></label>
            <input id="nama_barang" name="nama_barang" type="text" maxlength="100" value="<?= escapeLaporan($form['nama_barang']) ?>" placeholder="Contoh: Tas ransel hitam" required>
          </div>
          <div class="report-field">
            <label for="kategori">Kategori barang <span aria-hidden="true">*</span></label>
            <select id="kategori" name="kategori" required>
              <option value="">Pilih kategori</option>
              <?php foreach ($kategoriPilihan as $kategori): ?>
                <option value="<?= escapeLaporan($kategori) ?>" <?= $form['kategori'] === $kategori ? 'selected' : '' ?>><?= escapeLaporan($kategori) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="report-field report-field-full">
            <label for="deskripsi">Deskripsi barang <span aria-hidden="true">*</span></label>
            <textarea id="deskripsi" name="deskripsi" rows="5" maxlength="60000" placeholder="Jelaskan ciri khusus barang, misalnya warna, merek, atau tanda pembeda." required><?= escapeLaporan($form['deskripsi']) ?></textarea>
            <small>Jelaskan ciri barang secara jelas tanpa menyertakan informasi pribadi.</small>
          </div>
          <div class="report-field">
            <label for="tanggal_kejadian">Tanggal kejadian <span aria-hidden="true">*</span></label>
            <input id="tanggal_kejadian" name="tanggal_kejadian" type="date" max="<?= date('Y-m-d') ?>" value="<?= escapeLaporan($form['tanggal_kejadian']) ?>" required>
          </div>
          <div class="report-field">
            <label for="foto_barang">Foto barang <span class="report-optional">(opsional)</span></label>
            <input id="foto_barang" name="foto_barang" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
            <small>JPG, PNG, atau WebP; ukuran maksimal 5 MB.</small>
          </div>
          <div class="report-field report-field-full report-photo-consent">
            <p>Foto hanya akan ditampilkan kepada publik jika laporan disetujui admin. Sistem belum dapat menghapus metadata foto otomatis, jadi hapus metadata lokasi dari foto terlebih dahulu dan hindari wajah, dokumen, alamat, atau nomor seri.</p>
            <label class="report-photo-consent-check" for="foto_publikasi">
              <input
                id="foto_publikasi"
                name="foto_publikasi"
                type="checkbox"
                value="1"
                <?= $fotoPublikConsent ? 'checked' : '' ?>
              >
              <span>Saya memahami dan menyetujui bahwa foto laporan ini akan ditampilkan kepada publik jika disetujui admin.</span>
            </label>
          </div>
        </div>
      </div>

      <div class="report-form-section">
        <p class="report-form-section-kicker">02 &mdash; LOKASI KAMPUS</p>
        <p class="report-location-note">Pilih fakultas atau area di lingkungan Kampus 4 UNG. Anda tidak perlu mengisi alamat administratif.</p>
        <div class="report-form-grid">
          <div class="report-field">
            <label for="lokasi_kampus_id">Fakultas / Area Kampus <span aria-hidden="true">*</span></label>
            <select id="lokasi_kampus_id" name="lokasi_kampus_id" required>
              <option value="">Pilih fakultas atau area</option>
              <?php foreach ($lokasiKampusPilihan as $lokasiKampus): ?>
                <option
                  value="<?= $lokasiKampus['id'] ?>"
                  <?= $form['lokasi_kampus_id'] === (string) $lokasiKampus['id'] ? 'selected' : '' ?>
                ><?= escapeLaporan($lokasiKampus['nama_lokasi']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($lokasiKampusPilihan === []): ?>
              <small role="status">Belum ada fakultas atau area kampus yang aktif. Silakan hubungi admin.</small>
            <?php endif; ?>
          </div>
          <div class="report-field report-field-full">
            <label for="lokasi_umum">Detail Lokasi <span class="report-optional">(opsional)</span></label>
            <input id="lokasi_umum" name="lokasi_umum" type="text" maxlength="200" value="<?= escapeLaporan($form['lokasi_umum']) ?>" placeholder="Contoh: gedung, lantai, ruangan, atau patokan sekitar">
            <small>Jangan mencantumkan alamat rumah atau informasi pribadi.</small>
          </div>
        </div>
      </div>

      <div class="report-form-footer">
        <p><span aria-hidden="true">*</span> Wajib diisi. Status laporan baru akan dimulai sebagai Menunggu.</p>
        <button class="report-submit-button" type="submit">Kirim Laporan</button>
      </div>
    </form>
  </main>

  <footer class="user-footer">
    <p>&copy; <?= date('Y') ?> Nekoora Find</p>
    <p>Membantu barang hilang menemukan jalan pulang.</p>
  </footer>

  <script>
    const reportPhotoInput = document.getElementById('foto_barang');
    const reportPhotoConsent = document.getElementById('foto_publikasi');

    const updatePhotoConsentRequirement = () => {
      reportPhotoConsent.required = reportPhotoInput.files.length > 0;
    };

    reportPhotoInput.addEventListener('change', updatePhotoConsentRequirement);
    updatePhotoConsentRequirement();

    const userNavToggle = document.querySelector('.user-nav-toggle');
    const userSidebar = document.getElementById('user-sidebar');
    const userSidebarBackdrop = document.querySelector('[data-sidebar-backdrop]');

    const aturSidebar = (terbuka) => {
      userSidebar.classList.toggle('is-open', terbuka);
      document.body.classList.toggle('sidebar-open', terbuka);
      userNavToggle.setAttribute('aria-expanded', terbuka ? 'true' : 'false');
      userNavToggle.setAttribute('aria-label', terbuka ? 'Tutup menu navigasi' : 'Buka menu navigasi');
    };

    userNavToggle.addEventListener('click', () => {
      aturSidebar(userNavToggle.getAttribute('aria-expanded') !== 'true');
    });
    userSidebarBackdrop.addEventListener('click', () => aturSidebar(false));

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        aturSidebar(false);
      }
    });
  </script>
</body>
</html>
