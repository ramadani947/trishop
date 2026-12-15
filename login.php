<?php
/** Pengalih ke auth/login.php agar URL singkat /trishop/login.php tidak 404. Pilihan peran ikut diteruskan. */

require_once __DIR__ . '/includes/init.php';

$role = $_GET['role'] ?? '';
$tujuan = BASE_URL . '/auth/login.php';
if (in_array($role, ['pelanggan', 'admin'], true)) {
    $tujuan .= '?role=' . $role;
}

redirect($tujuan);
