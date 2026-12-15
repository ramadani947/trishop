<?php
/** Pengalih ke auth/register.php agar URL singkat /trishop/register.php tidak 404. */

require_once __DIR__ . '/includes/init.php';

redirect(BASE_URL . '/auth/register.php');
