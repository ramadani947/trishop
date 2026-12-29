<?php
/**
 * Halaman login untuk admin dan pelanggan.
 * Implementasi jalur "Mengisi form login" dan "Validasi kredensial"
 * pada Activity Diagram Registrasi dan Login (Gambar 3.3).
 */

require_once __DIR__ . '/../includes/init.php';

// Pengguna yang sudah login tidak perlu membuka halaman ini lagi.
if (is_login()) {
    redirect(is_admin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/index.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Batasi percobaan login gagal per gabungan email + IP, dengan jeda setelah
    // beberapa kali gagal untuk menghindari percobaan paksa (brute force).
    $ip          = $_SERVER['REMOTE_ADDR'] ?? '';
    $kunciGagal  = 'login_gagal_' . md5($email . '|' . $ip);
    $batasGagal  = 5;
    $jedaDetik   = 15 * 60; // 15 menit

    $catatanGagal = $_SESSION[$kunciGagal] ?? ['count' => 0, 'waktu' => 0];

    $dalamJeda = !empty($catatanGagal['waktu'])
        && $catatanGagal['count'] >= $batasGagal
        && (time() - $catatanGagal['waktu']) < $jedaDetik;

    if ($dalamJeda) {
        $error = 'Terlalu banyak percobaan login gagal. Silakan coba lagi dalam beberapa saat.';
    } elseif ($email === '' || $password === '') {
        $error = 'Email dan kata sandi wajib diisi.';
    } else {
        $user = verifikasi_login($pdo, $email, $password);

        if ($user) {
            login_user($user);
            unset($_SESSION[$kunciGagal]);
            set_flash('success', 'Selamat datang, ' . $user['nama'] . '.');
            redirect($user['role'] === 'admin'
                ? BASE_URL . '/admin/dashboard.php'
                : BASE_URL . '/index.php');
        } else {
            $catatanGagal['count']++;
            $catatanGagal['waktu'] = time();
            $_SESSION[$kunciGagal] = $catatanGagal;
            $error = 'Email atau kata sandi salah.';
        }
    }
}

$judulHalaman = 'Login';
$judulPanel   = '';
$subJudul     = 'Masuk ke akun Anda';
$lebarPanel   = '430px';

require_once __DIR__ . '/../includes/auth_header.php';
?>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($flash = get_flash()): ?>
                <div class="alert alert-<?= e($flash['tipe']) ?> py-2"><?= e($flash['pesan']) ?></div>
            <?php endif; ?>

            <form method="post" action=""><?= csrf_field() ?>

                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= e($email) ?>" required autofocus>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Kata Sandi</label>
                    <!-- Tombol "Lihat" dipasang otomatis oleh assets/js/sandi.js -->
                    <input type="password" class="form-control" id="password" name="password" required>
                    <div class="form-text">Klik &ldquo;Lihat&rdquo; untuk memperlihatkan kata sandi.</div>
                </div>

                <button type="submit" class="btn-auth-kirim">
                    <i class="bi bi-person"></i> Login
                </button>
            </form>

            <p class="text-center text-muted mt-3 mb-0" id="tautan-daftar">
                Belum punya akun?
                <a href="<?= BASE_URL ?>/auth/register.php">Daftar di sini</a>
            </p>

<?php require_once __DIR__ . '/../includes/auth_footer.php'; ?>
