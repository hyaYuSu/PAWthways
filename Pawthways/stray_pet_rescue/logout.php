<?php
require __DIR__ . '/includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the Log out option in your account menu.');
}

pawthways_verify_csrf();

$_SESSION = [];
session_destroy();

$scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/logout.php'));
$appBase = rtrim(str_replace('\\', '/', dirname($scriptPath)), '/');
header('Location: ' . ($appBase === '' ? '' : $appBase) . '/index.php');
exit;