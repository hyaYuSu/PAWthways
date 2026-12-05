<?php

$localConfigPath = __DIR__ . '/db.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
if (!is_array($localConfig)) {
    $localConfig = [];
}

$host = $localConfig['host'] ?? (getenv('PAWTHWAYS_DB_HOST') ?: 'localhost');
$port = $localConfig['port'] ?? (getenv('PAWTHWAYS_DB_PORT') ?: '3307');
$database = $localConfig['database'] ?? (getenv('PAWTHWAYS_DB_NAME') ?: 'stray_pet_rescue');
$username = $localConfig['username'] ?? getenv('PAWTHWAYS_DB_USER');
$password = $localConfig['password'] ?? getenv('PAWTHWAYS_DB_PASSWORD');

if (!is_string($username) || $username === '' || !is_string($password)) {
    exit('Database settings are missing. Create config/db.local.php from config/db.local.example.php.');
}

$dsn = "mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $exception) {
    error_log('Pawthways database connection failed: ' . $exception->getMessage());
    exit('Could not connect to the database. Check the local database settings and confirm MySQL is running.');
}