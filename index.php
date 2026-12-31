<?php
session_start();

if (isset($_SESSION['ID_petugas'])) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}

exit;