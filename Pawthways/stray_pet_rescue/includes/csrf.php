<?php
require_once __DIR__ . '/auth.php';

function pawthways_csrf_token(): string
{
    if (empty($_SESSION['pawthways_csrf_token'])) {
        $_SESSION['pawthways_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['pawthways_csrf_token'];
}

function pawthways_verify_csrf(): void
{
    $submitted = (string)($_POST['_csrf'] ?? '');
    $known = (string)($_SESSION['pawthways_csrf_token'] ?? '');

    if ($known === '' || $submitted === '' || !hash_equals($known, $submitted)) {
        http_response_code(400);
        exit('This form expired. Reload the page and try again.');
    }
}