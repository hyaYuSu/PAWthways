<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function require_login(): void
{
    if (empty($_SESSION['person_id'])) {
        header('Location: /stray_pet_rescue/login.php');
        exit;
    }
}

function require_roles(array $allowedRoles): void
{
    require_login();

    if (!in_array($_SESSION['role'] ?? '', $allowedRoles, true)) {
        http_response_code(403);
        exit('You do not have permission to view this page.');
    }
}
