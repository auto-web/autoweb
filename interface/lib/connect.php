<?php
require_once __DIR__ . '/Config.class.php';

/**
 * Connection to the autoweb database. Opened once per PHP process:
 * all the queries of a request share its transactions.
 * Opened again when the server has closed it, e.g. after wait_timeout while the robot waits for a playbook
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
        try {
            // @: mysqlnd also emits a warning ("MySQL server has gone away") before the exception
            @$pdo->query('SELECT 1');
            return $pdo;
        } catch (PDOException $e) {
            $pdo = null;
        }
    }

    try {
        $dsn = 'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8';
        $pdo = new PDO($dsn, $dbUsername, $dbPassword);
        // Default of PHP 8, needed by the check above
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        die('Error : ' . $e->getMessage());
    }
    return $pdo;
}