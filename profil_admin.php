<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['username'], $_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    $destination = isset($_SESSION['role']) && $_SESSION['role'] === 'user'
        ? 'beranda.php'
        : 'belajar.html';
    header('Location: ' . $destination);
    exit;
}

include 'Koneksi/koneksi.php';
mysqli_report(MYSQLI_REPORT_OFF);

function adminProfileEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminProfileDatabaseError(string $operation, string $detail): void
{
    error_log('Profil Admin - ' . $operation . ': ' . $detail);
    http_response_code(500);
    exit('Pengaturan profil belum dapat diproses saat ini. Silakan coba kembali nanti.');
}

function adminProfileOwnedPhotoPath(string $fileName, int $userId): ?string
{
    $pattern = '/\Aprofile_' . preg_quote((string) $userId, '/') . '_[a-f0-9]{32}\.(jpg|png|webp)\z/';
    if (preg_match($pattern, $fileName) !== 1) {
        return null;
    }

    return __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR
        . 'profil' . DIRECTORY_SEPARATOR . $fileName;
}

$sessionUsername = (string) $_SESSION['username'];
$accountStatement = $koneksi->prepare(
    "SELECT id, username, password, foto_profil
     FROM login
     WHERE username = ? AND role = 'admin'"
);
if (!$accountStatement) {
    adminProfileDatabaseError('Menyiapkan data akun', $koneksi->error);
}
if (
    !$accountStatement->bind_param('s', $sessionUsername)
    || !$accountStatement->execute()
    || !$accountStatement->store_result()
) {
    adminProfileDatabaseError('Mengambil data akun', $accountStatement->error);
}
if ($accountStatement->num_rows !== 1) {
    $accountStatement->close();
    http_response_code(403);
    exit('Akun administrator tidak ditemukan. Silakan masuk kembali.');
}
if (
    !$accountStatement->bind_result($userId, $username, $passwordHash, $photoFile)
    || !$accountStatement->fetch()
) {
    adminProfileDatabaseError('Membaca data akun', $accountStatement->error);
}
$accountStatement->close();
$userId = (int) $userId;
$username = (string) $username;
$passwordHash = (string) $passwordHash;
$photoFile = (string) ($photoFile ?? '');

if (!isset($_SESSION['csrf_admin_profile']) || !is_string($_SESSION['csrf_admin_profile'])) {
    $_SESSION['csrf_admin_profile'] = bin2hex(random_bytes(32));
}

$successMessage = (string) ($_SESSION['flash_admin_profile'] ?? '');
unset($_SESSION['flash_admin_profile']);
$errorMessage = '';
$formUsername = $username;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (
        !is_string($csrfToken)
        || !hash_equals($_SESSION['csrf_admin_profile'], $csrfToken)
    ) {
        http_response_code(400);
        $errorMessage = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } else {
        $action = $_POST['action'] ?? '';
        if (!is_string($action)) {
            http_response_code(400);
            $errorMessage = 'Tindakan profil tidak valid.';
        } elseif ($action === 'update_profile') {
            $postedUsername = $_POST['username'] ?? '';
            if (!is_string($postedUsername)) {
                $errorMessage = 'Username tidak valid.';
            } else {
                $formUsername = trim($postedUsername);
                $characterCount = preg_match_all('/./us', $formUsername, $usernameCharacters);
                if ($formUsername === '' || $characterCount === false) {
                    $errorMessage = 'Username wajib diisi dengan teks yang valid.';
                } elseif ($characterCount > 50) {
                    $errorMessage = 'Username maksimal 50 karakter.';
                }
            }

            if ($errorMessage === '') {
                $duplicateStatement = $koneksi->prepare(
                    'SELECT id FROM login WHERE username = ? AND id <> ?'
                );
                if (!$duplicateStatement) {
                    adminProfileDatabaseError('Menyiapkan pemeriksaan username', $koneksi->error);
                }
                if (
                    !$duplicateStatement->bind_param('si', $formUsername, $userId)
                    || !$duplicateStatement->execute()
                    || !$duplicateStatement->store_result()
                ) {
                    adminProfileDatabaseError('Memeriksa ketersediaan username', $duplicateStatement->error);
                }
                $usernameIsTaken = $duplicateStatement->num_rows > 0;
                $duplicateStatement->close();
                if ($usernameIsTaken) {
                    $errorMessage = 'Username tersebut sudah digunakan akun lain.';
                }
            }

            $newPhotoFile = $photoFile;
            $photoUploaded = false;
            $newPhotoPath = '';
            $uploadedPhoto = $_FILES['foto_profil'] ?? null;
            if ($errorMessage === '' && $uploadedPhoto !== null) {
                if (!is_array($uploadedPhoto)) {
                    $errorMessage = 'Berkas foto tidak valid.';
                } else {
                    $uploadError = $uploadedPhoto['error'] ?? UPLOAD_ERR_NO_FILE;
                    if (!is_int($uploadError)) {
                        $errorMessage = 'Berkas foto tidak valid.';
                    } elseif ($uploadError !== UPLOAD_ERR_NO_FILE) {
                        $temporaryFile = $uploadedPhoto['tmp_name'] ?? '';
                        $fileSize = $uploadedPhoto['size'] ?? 0;
                        $originalName = $uploadedPhoto['name'] ?? '';
                        if ($uploadError !== UPLOAD_ERR_OK) {
                            $errorMessage = 'Foto gagal diunggah. Silakan pilih ulang berkas foto.';
                        } elseif (!is_string($temporaryFile) || !is_uploaded_file($temporaryFile)) {
                            $errorMessage = 'Berkas foto tidak valid.';
                        } elseif (!is_int($fileSize) || $fileSize < 1 || $fileSize > 5 * 1024 * 1024) {
                            $errorMessage = 'Ukuran foto harus maksimal 5 MB.';
                        } elseif (!is_string($originalName)) {
                            $errorMessage = 'Nama berkas foto tidak valid.';
                        } elseif (!function_exists('finfo_open')) {
                            $errorMessage = 'Validasi foto belum tersedia pada server.';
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
                            $detectedMime = $fileInfo !== false
                                ? finfo_file($fileInfo, $temporaryFile)
                                : false;
                            if ($fileInfo !== false) {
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
                                $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR
                                    . 'uploads' . DIRECTORY_SEPARATOR . 'profil';
                                if (
                                    !is_dir($uploadDirectory)
                                    && !@mkdir($uploadDirectory, 0755, true)
                                    && !is_dir($uploadDirectory)
                                ) {
                                    $errorMessage = 'Folder penyimpanan foto belum dapat digunakan.';
                                } else {
                                    $newPhotoFile = 'profile_' . $userId . '_'
                                        . bin2hex(random_bytes(16)) . '.' . $extension;
                                    $newPhotoPath = $uploadDirectory . DIRECTORY_SEPARATOR . $newPhotoFile;
                                    if (!move_uploaded_file($temporaryFile, $newPhotoPath)) {
                                        $errorMessage = 'Foto tidak dapat disimpan. Silakan coba kembali.';
                                    } else {
                                        $photoUploaded = true;
                                    }
                                }
                            }
                        }
                    }
                }
            }

            if ($errorMessage === '') {
                $updateStatement = $koneksi->prepare(
                    "UPDATE login
                     SET username = ?, foto_profil = ?
                     WHERE id = ? AND role = 'admin'"
                );
                if (!$updateStatement) {
                    if ($photoUploaded) {
                        @unlink($newPhotoPath);
                    }
                    adminProfileDatabaseError('Menyiapkan pembaruan profil', $koneksi->error);
                }
                if (
                    !$updateStatement->bind_param('ssi', $formUsername, $newPhotoFile, $userId)
                    || !$updateStatement->execute()
                ) {
                    $errorNumber = $updateStatement->errno;
                    $detailError = $updateStatement->error;
                    $updateStatement->close();
                    if ($photoUploaded) {
                        @unlink($newPhotoPath);
                    }
                    if ($errorNumber === 1062) {
                        $errorMessage = 'Username tersebut sudah digunakan akun lain.';
                    } else {
                        adminProfileDatabaseError('Menyimpan perubahan profil', $detailError);
                    }
                } else {
                    $updateStatement->close();
                    $_SESSION['username'] = $formUsername;
                    if ($photoUploaded && $photoFile !== '') {
                        $oldPhotoPath = adminProfileOwnedPhotoPath($photoFile, $userId);
                        if ($oldPhotoPath !== null && is_file($oldPhotoPath) && !@unlink($oldPhotoPath)) {
                            error_log('Profil Admin - Foto profil lama tidak dapat dibersihkan untuk akun ID ' . $userId);
                        }
                    }

                    $_SESSION['flash_admin_profile'] = 'Profil admin berhasil diperbarui.';
                    header('Location: profil_admin.php');
                    exit;
                }
            }
        } elseif ($action === 'change_password') {
            $currentPassword = $_POST['password_lama'] ?? '';
            $newPassword = $_POST['password_baru'] ?? '';
            $confirmation = $_POST['konfirmasi_password'] ?? '';
            if (
                !is_string($currentPassword)
                || !is_string($newPassword)
                || !is_string($confirmation)
                || $currentPassword === ''
                || $newPassword === ''
                || $confirmation === ''
            ) {
                $errorMessage = 'Isi password lama, password baru, dan konfirmasinya.';
            } elseif (!password_verify($currentPassword, $passwordHash)) {
                $errorMessage = 'Password lama tidak sesuai.';
            } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
                $errorMessage = 'Password baru harus terdiri dari 8 hingga 72 byte.';
            } elseif (!hash_equals($newPassword, $confirmation)) {
                $errorMessage = 'Konfirmasi password baru tidak cocok.';
            } else {
                $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                if (!is_string($newPasswordHash)) {
                    adminProfileDatabaseError('Membuat hash password', 'password_hash gagal.');
                }
                $passwordStatement = $koneksi->prepare(
                    "UPDATE login SET password = ? WHERE id = ? AND role = 'admin'"
                );
                if (!$passwordStatement) {
                    adminProfileDatabaseError('Menyiapkan pembaruan password', $koneksi->error);
                }
                if (
                    !$passwordStatement->bind_param('si', $newPasswordHash, $userId)
                    || !$passwordStatement->execute()
                ) {
                    $detailError = $passwordStatement->error;
                    $passwordStatement->close();
                    adminProfileDatabaseError('Menyimpan password baru', $detailError);
                }
                $passwordStatement->close();
                if (!session_regenerate_id(true)) {
                    error_log('Profil Admin - Sesi tidak dapat diperbarui setelah penggantian password.');
                    $_SESSION = [];
                    session_destroy();
                    header('Location: belajar.html#form-login');
                    exit;
                }
                $_SESSION['flash_admin_profile'] = 'Password berhasil diperbarui.';
                header('Location: profil_admin.php');
                exit;
            }
        } elseif ($action === 'remove_photo') {
            $removePhotoStatement = $koneksi->prepare(
                "UPDATE login SET foto_profil = NULL WHERE id = ? AND role = 'admin'"
            );
            if (!$removePhotoStatement) {
                adminProfileDatabaseError('Menyiapkan penghapusan foto profil', $koneksi->error);
            }
            if (
                !$removePhotoStatement->bind_param('i', $userId)
                || !$removePhotoStatement->execute()
            ) {
                $detailError = $removePhotoStatement->error;
                $removePhotoStatement->close();
                adminProfileDatabaseError('Menghapus foto profil', $detailError);
            }
            $removePhotoStatement->close();

            if ($photoFile !== '') {
                $oldPhotoPath = adminProfileOwnedPhotoPath($photoFile, $userId);
                if ($oldPhotoPath !== null && is_file($oldPhotoPath) && !@unlink($oldPhotoPath)) {
                    error_log('Profil Admin - Foto profil tidak dapat dihapus untuk akun ID ' . $userId);
                }
            }
            $_SESSION['flash_admin_profile'] = 'Foto profil berhasil dihapus.';
            header('Location: profil_admin.php');
            exit;
        } else {
            http_response_code(400);
            $errorMessage = 'Tindakan profil tidak dikenali.';
        }
    }
}

$profilePhotoUrl = '';
$photoPath = adminProfileOwnedPhotoPath($photoFile, $userId);
if ($photoPath !== null && is_file($photoPath)) {
    $profilePhotoUrl = 'uploads/profil/' . rawurlencode($photoFile);
}
$avatarInitial = preg_match('/\A./us', $username, $initialMatch) === 1
    ? $initialMatch[0]
    : 'A';
$csrfToken = $_SESSION['csrf_admin_profile'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Pengaturan Profil Admin - Nekoora Find</title>
  <link rel="stylesheet" href="css/design-tokens.css">
  <link rel="stylesheet" href="css/admin-profile.css">
</head>
<body class="admin-profile-page">
  <main class="admin-profile-main">
    <header class="admin-profile-header">
      <div>
        <p class="admin-profile-eyebrow">RUANG ADMIN NEKOORA FIND</p>
        <h1>Pengaturan Profil</h1>
        <p>Kelola informasi akun administrator Anda.</p>
      </div>
      <a class="admin-profile-back" href="dashboard.php">Kembali ke Dashboard</a>
    </header>

    <?php if ($successMessage !== ''): ?>
      <p class="admin-profile-message is-success" role="status"><?= adminProfileEscape($successMessage) ?></p>
    <?php endif; ?>
    <?php if ($errorMessage !== ''): ?>
      <p class="admin-profile-message is-error" role="alert"><?= adminProfileEscape($errorMessage) ?></p>
    <?php endif; ?>

    <section class="admin-profile-card" aria-label="Informasi akun administrator">
      <div class="admin-profile-identity">
        <?php if ($profilePhotoUrl !== ''): ?>
          <img class="admin-profile-avatar" src="<?= adminProfileEscape($profilePhotoUrl) ?>" alt="Foto profil <?= adminProfileEscape($username) ?>">
        <?php else: ?>
          <span class="admin-profile-avatar is-initial" aria-label="Avatar <?= adminProfileEscape($avatarInitial) ?>"><?= adminProfileEscape($avatarInitial) ?></span>
        <?php endif; ?>
        <div>
          <p>Administrator</p>
          <h2><?= adminProfileEscape($username) ?></h2>
        </div>
      </div>
      <dl class="admin-profile-details">
        <div>
          <dt>Username</dt>
          <dd><?= adminProfileEscape($username) ?></dd>
        </div>
        <div>
          <dt>Peran</dt>
          <dd>Administrator</dd>
        </div>
      </dl>
    </section>

    <section class="admin-profile-card" aria-labelledby="profile-info-title">
      <h2 id="profile-info-title">Informasi profil</h2>
      <form class="admin-profile-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= adminProfileEscape($csrfToken) ?>">
        <input type="hidden" name="action" value="update_profile">
        <div class="admin-profile-field">
          <label for="profile-username">Username</label>
          <input id="profile-username" type="text" name="username" maxlength="50" value="<?= adminProfileEscape($formUsername) ?>" autocomplete="username" required>
          <small>Maksimal 50 karakter. Username harus berbeda dari akun lain.</small>
        </div>
        <div class="admin-profile-field">
          <label for="profile-photo">Foto profil</label>
          <input id="profile-photo" type="file" name="foto_profil" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
          <small>JPG, PNG, atau WebP; ukuran maksimal 5 MB.</small>
        </div>
        <button class="admin-profile-button is-primary" type="submit">Simpan Profil</button>
      </form>
      <?php if ($profilePhotoUrl !== ''): ?>
        <form class="admin-profile-remove-form" method="post" onsubmit="return confirm('Hapus foto profil admin?')">
          <input type="hidden" name="csrf_token" value="<?= adminProfileEscape($csrfToken) ?>">
          <input type="hidden" name="action" value="remove_photo">
          <button class="admin-profile-button is-secondary" type="submit">Hapus Foto Profil</button>
        </form>
      <?php endif; ?>
    </section>

    <section class="admin-profile-card" aria-labelledby="password-title">
      <h2 id="password-title">Ubah password</h2>
      <form class="admin-profile-form" method="post">
        <input type="hidden" name="csrf_token" value="<?= adminProfileEscape($csrfToken) ?>">
        <input type="hidden" name="action" value="change_password">
        <div class="admin-profile-field">
          <label for="password-current">Password lama</label>
          <input id="password-current" type="password" name="password_lama" autocomplete="current-password" required>
        </div>
        <div class="admin-profile-field">
          <label for="password-new">Password baru</label>
          <input id="password-new" type="password" name="password_baru" minlength="8" maxlength="72" autocomplete="new-password" required>
          <small>Gunakan 8 hingga 72 byte.</small>
        </div>
        <div class="admin-profile-field">
          <label for="password-confirm">Konfirmasi password baru</label>
          <input id="password-confirm" type="password" name="konfirmasi_password" minlength="8" maxlength="72" autocomplete="new-password" required>
        </div>
        <button class="admin-profile-button is-primary" type="submit">Perbarui Password</button>
      </form>
    </section>

    <footer class="admin-profile-footer">
      <span>&copy; <?= date('Y') ?> Nekoora Find</span>
      <a href="logout.php">Keluar</a>
    </footer>
  </main>
</body>
</html>
