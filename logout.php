<?php
require __DIR__ . '/lib/bootstrap.php';
send_security_headers();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
verify_csrf();
clear_session();
redirect('login.php');
