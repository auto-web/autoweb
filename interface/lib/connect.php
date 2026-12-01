<?php
require_once __DIR__ . '/Config.class.php';

/**
 * Connection to the autoweb database. Opened once per PHP process:
 * all the queries of a request share its transactions.
 * Stops the script when the connection fails.
 *
 * @return PDO
 */
function connect() {
    static $pdo = null;
    $dbUsername = 'autoweb';
    // From the Config class: config.php may already be loaded by it, in its own scope (no global variable)
    $dbPassword = Config::getValue('dbPassword');
    $dbName = 'autoweb';
    $dbHost = 'localhost';

    if ($pdo !== null) {
        return $pdo;
    }

    try {
        $dsn = 'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8';
        $pdo = new PDO($dsn, $dbUsername, $dbPassword);
    } catch (PDOException $e) {
        die('Error : ' . $e->getMessage());
    }
    return $pdo;
}