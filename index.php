<?php
session_start();

// jika belum login
if (!isset($_SESSION['role'])) {
    header("Location: auth/login.php");
    exit;
}

// jika admin
if ($_SESSION['role'] === 'admin') {
    header("Location: screen/admin/dashboard.php");
    exit;
}

// jika user
if ($_SESSION['role'] === 'user') {
    header("Location: screen/users/katalog.php");
    exit;
}
