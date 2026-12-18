<?php
// Return one shared PDO connection.
function getDB(): PDO
{
    static $db = null;

    if ($db instanceof PDO) {
        return $db;
    }

    try {
        $db = new PDO(
            'mysql:host=127.0.0.1;dbname=socialclub;charset=utf8mb4',
            'root',
            '',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        return $db;
    } catch (PDOException $error) {
        http_response_code(500);
        exit('Database connection failed. Please make sure MySQL is running.');
    }
}
