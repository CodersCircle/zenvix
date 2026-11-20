<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
admin_boot();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php'); // sign-out only via form (CSRF-protected)
require_csrf();
$admin = current_admin();
if ($admin) audit('Signed out', $admin['email']);
sign_out();
header('Location: login.php');
