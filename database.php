<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

try {
    $pdo = new PDO(
        "pgsql:host=" . DB_HOST .
        ";port=" . DB_PORT .
        ";dbname=" . DB_NAME .
        ";sslmode=" . DB_SSLMODE,
        DB_USERNAME,
        DB_PASSWORD,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Keep PostgreSQL dates consistent with PHP's timezone.
    $pdo->exec("SET TIME ZONE 'Africa/Lagos'");

} catch (PDOException $e) {
    error_log('Ironcore database connection error: ' . $e->getMessage());

    http_response_code(500);
    exit('A database error occurred. Please try again later.');
}
