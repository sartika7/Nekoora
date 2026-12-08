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
$returnTo = interaksiNavigationContext('beranda.php');

function profilGagalDatabase(string $operasi, string $detail): void
{
    error_log('Profil User - ' . $operasi . ': ' . $detail);
    http_response_code(500);
    exit('Informasi profil tidak dapat dimuat saat ini. Silakan coba kembali nanti.');
}

function profilGagalMenyimpan(string $operasi, string $detail): void
{
    error_log('Profil User - ' . $operasi . ': ' . $detail);
    http_response_code(500);
    exit('Perubahan profil gagal disimpan. Silakan coba kembali nanti.');
}

function escapeProfil($nilai): string
{
    return htmlspecialchars((string) ($nilai ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function namaFotoProfilValid(string $namaFile): bool
{
    return preg_match('/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/', $namaFile) === 1;
}

$usernameSesi = (string) $_SESSION['username'];
$roleSesi = (string) $_SESSION['role'];
$profilStatement = $koneksi->prepare(
    'SELECT id, username, provinsi, kabupaten, kecamatan, desa, foto_profil
     FROM login
     WHERE username = ? AND role = ?'
);
if (!$profilStatement) {
    profilGagalDatabase('Menyiapkan data profil', $koneksi->error);
}
if (
    !$profilStatement->bind_param('ss', $usernameSesi, $roleSesi)
    || !$profilStatement->execute()
    || !$profilStatement->store_result()
) {
    profilGagalDatabase('Mengambil data profil', $profilStatement->error);
}

if ($profilStatement->num_rows !== 1) {
    $profilStatement->close();
    http_response_code(403);
    exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
}

if (
    !$profilStatement->bind_result($userId, $username, $provinsi, $kabupaten, $kecamatan, $desa, $fotoProfil)
    || !$profilStatement->fetch()
) {
    profilGagalDatabase('Membaca data profil', $profilStatement->error);
}
$profilStatement->close();
$userId = (int) $userId;
$fotoProfil = (string) ($fotoProfil ?? '');

if (!isset($_SESSION['csrf_profil']) || !is_string($_SESSION['csrf_profil'])) {
    $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
}

$successMessage = (string) ($_SESSION['flash_profil'] ?? '');
unset($_SESSION['flash_profil']);
$errorMessage = '';
$formUsername = (string) $username;
$editFormOpen = $_SERVER['REQUEST_METHOD'] === 'POST';
$photoUploaded = false;
$newPhotoName = $fotoProfil;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!is_string($csrfToken) || !hash_equals($_SESSION['csrf_profil'], $csrfToken)) {
        http_response_code(400);
        $errorMessage = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    }

    $postedUsername = $_POST['username'] ?? '';
    if ($errorMessage === '' && !is_string($postedUsername)) {
        $errorMessage = 'Username tidak valid.';
    }
    if ($errorMessage === '') {
        $formUsername = trim($postedUsername);
        $characterCount = preg_match_all('/./us', $formUsername, $matches);
        if ($formUsername === '' || $characterCount === false) {
            $errorMessage = 'Username wajib diisi dengan teks yang valid.';
        } elseif ($characterCount > 50) {
            $errorMessage = 'Username maksimal 50 karakter.';
        }
    }

    if ($errorMessage === '') {
        $cekUsername = $koneksi->prepare('SELECT id FROM login WHERE username = ? AND id <> ?');
        if (!$cekUsername) {
            profilGagalDatabase('Menyiapkan pemeriksaan username', $koneksi->error);
        }
        if (
            !$cekUsername->bind_param('si', $formUsername, $userId)
            || !$cekUsername->execute()
            || !$cekUsername->store_result()
        ) {
            profilGagalDatabase('Memeriksa ketersediaan username', $cekUsername->error);
        }
        $usernameSudahDipakai = $cekUsername->num_rows > 0;
        $cekUsername->close();
        if ($usernameSudahDipakai) {
            $errorMessage = 'Username tersebut sudah digunakan akun lain.';
        }
    }

    $fileFoto = $_FILES['foto_profil'] ?? null;
    if ($errorMessage === '' && is_array($fileFoto) && ($fileFoto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadError = $fileFoto['error'] ?? UPLOAD_ERR_NO_FILE;
        $temporaryFile = $fileFoto['tmp_name'] ?? '';
        $fileSize = $fileFoto['size'] ?? 0;
        $originalName = $fileFoto['name'] ?? '';

        if (!is_int($uploadError) || $uploadError !== UPLOAD_ERR_OK) {
            $errorMessage = 'Foto gagal diunggah. Silakan pilih ulang berkas foto.';
        } elseif (!is_string($temporaryFile) || !is_uploaded_file($temporaryFile)) {
            $errorMessage = 'Berkas foto tidak valid.';
        } elseif (!is_int($fileSize) || $fileSize < 1 || $fileSize > 5 * 1024 * 1024) {
            $errorMessage = 'Ukuran foto harus lebih kecil dari 5 MB.';
        } elseif (!is_string($originalName)) {
            $errorMessage = 'Nama berkas foto tidak valid.';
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
                $errorMessage = 'Format foto tidak didukung. Gunakan gambar JPG, PNG, atau WebP yang valid.';
            } else {
                $extension = $extension === 'jpeg' ? 'jpg' : $extension;
                $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profil';
                if (!is_dir($uploadDirectory) && !@mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    $errorMessage = 'Folder penyimpanan foto belum dapat digunakan.';
                } else {
                    $newPhotoName = 'profile_' . $userId . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
                    $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $newPhotoName;
                    if (!move_uploaded_file($temporaryFile, $destination)) {
                        $errorMessage = 'Foto tidak dapat disimpan. Silakan coba kembali.';
                    } else {
                        $photoUploaded = true;
                    }
                }
            }
        }
    } elseif ($errorMessage === '' && $fileFoto !== null && !is_array($fileFoto)) {
        $errorMessage = 'Berkas foto tidak valid.';
    }

    if ($errorMessage === '') {
        $fotoDatabase = $newPhotoName !== '' ? $newPhotoName : null;
        $updateStatement = $koneksi->prepare(
            'UPDATE login SET username = ?, foto_profil = ? WHERE id = ? AND role = ?'
        );
        if (!$updateStatement) {
            if ($photoUploaded) {
                @unlink($destination);
            }
            profilGagalMenyimpan('Menyiapkan pembaruan profil', $koneksi->error);
        }
        if (
            !$updateStatement->bind_param('ssis', $formUsername, $fotoDatabase, $userId, $roleSesi)
            || !$updateStatement->execute()
        ) {
            $detailError = $updateStatement->error;
            $updateStatement->close();
            if ($photoUploaded) {
                @unlink($destination);
            }
            profilGagalMenyimpan('Menyimpan perubahan profil', $detailError);
        }
        $updateStatement->close();

        $_SESSION['username'] = $formUsername;
        $username = $formUsername;

        if ($photoUploaded && $fotoProfil !== '' && namaFotoProfilValid($fotoProfil)) {
            $oldPhotoPath = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR
                . 'profil' . DIRECTORY_SEPARATOR . $fotoProfil;
            if (is_file($oldPhotoPath) && !@unlink($oldPhotoPath)) {
                error_log('Profil User - Foto lama tidak dapat dibersihkan untuk akun ID ' . $userId);
            }
        }

        $_SESSION['flash_profil'] = 'Perubahan profil berhasil disimpan.';
        interaksiRedirect('profil.php');
    }
}

$profilePhotoUrl = $fotoProfil !== '' && namaFotoProfilValid($fotoProfil)
    ? 'uploads/profil/' . rawurlencode($fotoProfil)
    : '';
$activeUserNav = '';
$activeUserTopbar = 'profil';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Profil Saya - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
</head>
<body class="user-home">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main profile-main">
    <?php include __DIR__ . '/user_layout_topbar.php'; ?>

    <section class="profile-heading" aria-labelledby="profile-title">
      <p class="user-eyebrow">AKUN ANDA</p>
      <h1 id="profile-title">Profil Saya</h1>
      <p>Kelola informasi dasar akun Nekoora Find Anda.</p>
    </section>

    <?php if ($successMessage !== ''): ?>
      <p class="profile-message profile-message-success" role="status"><?= escapeProfil($successMessage) ?></p>
    <?php endif; ?>
    <?php if ($errorMessage !== ''): ?>
      <p class="profile-message profile-message-error" role="alert"><?= escapeProfil($errorMessage) ?></p>
    <?php endif; ?>

    <section class="profile-card" aria-label="Informasi akun">
      <div class="profile-card-heading">
        <?php if ($profilePhotoUrl !== ''): ?>
          <img class="profile-avatar-image" src="<?= escapeProfil($profilePhotoUrl) ?>" alt="Foto profil <?= escapeProfil($username) ?>">
        <?php else: ?>
          <div class="profile-avatar" role="img" aria-label="Avatar default Nekoora">
            <svg viewBox="0 0 48 48" aria-hidden="true">
              <circle cx="24" cy="17" r="8"></circle>
              <path d="M9 41c1.4-8 6.7-12 15-12s13.6 4 15 12"></path>
            </svg>
          </div>
        <?php endif; ?>
        <div class="profile-card-identity">
          <p class="profile-label">Pengguna Nekoora Find</p>
          <h2><?= escapeProfil($username) ?></h2>
          <p class="profile-user-id">ID pengguna: <?= escapeProfil($userId) ?></p>
        </div>
        <button class="profile-edit-toggle" id="profile-edit-toggle" type="button" aria-expanded="<?= $editFormOpen ? 'true' : 'false' ?>" aria-controls="profile-edit-form">
          <?= $editFormOpen ? 'Tutup Edit' : 'Edit Profil' ?>
        </button>
      </div>

      <dl class="profile-details">
        <div class="profile-detail">
          <dt>Username</dt>
          <dd><?= escapeProfil($username) ?></dd>
        </div>
        <div class="profile-detail">
          <dt>Provinsi</dt>
          <dd><?= escapeProfil($provinsi) ?></dd>
        </div>
        <div class="profile-detail">
          <dt>Kabupaten/Kota</dt>
          <dd><?= escapeProfil($kabupaten) ?></dd>
        </div>
        <div class="profile-detail">
          <dt>Kecamatan</dt>
          <dd><?= escapeProfil($kecamatan) ?></dd>
        </div>
        <div class="profile-detail">
          <dt>Desa/Kelurahan</dt>
          <dd><?= escapeProfil($desa) ?></dd>
        </div>
      </dl>

      <form class="profile-edit-form" id="profile-edit-form" action="profil.php?return_to=<?= rawurlencode($returnTo) ?>" method="post" enctype="multipart/form-data" <?= $editFormOpen ? '' : 'hidden' ?>>
        <input type="hidden" name="csrf_token" value="<?= escapeProfil($_SESSION['csrf_profil']) ?>">
        <div class="profile-form-field">
          <label for="profile-username">Username</label>
          <input id="profile-username" type="text" name="username" maxlength="50" value="<?= escapeProfil($formUsername) ?>" autocomplete="username" required>
          <small>Maksimal 50 karakter.</small>
        </div>
        <div class="profile-form-field">
          <label for="profile-photo">Foto profil</label>
          <input id="profile-photo" type="file" name="foto_profil" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
          <small>JPG, PNG, atau WebP; ukuran maksimal 5 MB. Kosongkan jika tidak ingin mengganti foto.</small>
        </div>
        <div class="profile-photo-preview" id="profile-photo-preview-wrap" hidden>
          <img id="profile-photo-preview" src="<?= escapeProfil($profilePhotoUrl) ?>" alt="Pratinjau foto profil baru">
          <span>Pratinjau foto</span>
        </div>
        <div class="profile-form-actions">
          <button class="profile-save-button" type="submit">Simpan Perubahan</button>
          <button class="profile-cancel-button" id="profile-edit-cancel" type="button">Batal</button>
        </div>
      </form>

      <p class="profile-note">Password dan informasi sensitif lainnya tidak ditampilkan.</p>
    </section>
  </main>

  <footer class="user-footer">
    <p>&copy; <?= date('Y') ?> Nekoora Find</p>
    <p>Membantu barang hilang menemukan jalan pulang.</p>
  </footer>

  <script>
    const toggle = document.getElementById('user-nav-toggle');
    const sidebar = document.getElementById('user-sidebar');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');

    function setSidebar(open) {
      sidebar.classList.toggle('is-open', open);
      document.body.classList.toggle('sidebar-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Tutup navigasi' : 'Buka navigasi');
    }

    toggle.addEventListener('click', () => {
      setSidebar(toggle.getAttribute('aria-expanded') !== 'true');
    });
    backdrop.addEventListener('click', () => setSidebar(false));
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') setSidebar(false);
    });

    const editToggle = document.getElementById('profile-edit-toggle');
    const editForm = document.getElementById('profile-edit-form');
    const editCancel = document.getElementById('profile-edit-cancel');
    const photoInput = document.getElementById('profile-photo');
    const photoPreviewWrap = document.getElementById('profile-photo-preview-wrap');
    const photoPreview = document.getElementById('profile-photo-preview');
    let previewUrl = '';

    function showEditForm(open) {
      editForm.hidden = !open;
      editToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      editToggle.textContent = open ? 'Tutup Edit' : 'Edit Profil';
    }

    function clearPhotoPreview() {
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = '';
      }
      photoPreview.removeAttribute('src');
      photoPreviewWrap.hidden = true;
    }

    editToggle.addEventListener('click', () => {
      showEditForm(editForm.hidden);
    });

    editCancel.addEventListener('click', () => {
      editForm.reset();
      clearPhotoPreview();
      showEditForm(false);
    });

    photoInput.addEventListener('change', () => {
      clearPhotoPreview();
      const file = photoInput.files && photoInput.files[0];
      if (file) {
        previewUrl = URL.createObjectURL(file);
        photoPreview.src = previewUrl;
        photoPreviewWrap.hidden = false;
      }
    });
  </script>
</body>
</html>
