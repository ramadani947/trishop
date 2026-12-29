<?php
/** Pengalih ke auth/login.php agar URL singkat /trishop/login.php tidak 404. */

require_once __DIR__ . '/includes/init.php';

redirect(BASE_URL . '/auth/login.php');
