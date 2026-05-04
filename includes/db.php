<?php
date_default_timezone_set('Asia/Dhaka');

try {
    $host = 'localhost';
    $dbname = 'tastekart';
    $username = 'root';  // Update with your MySQL username
    $password = '';      // Update with your MySQL password

    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Set MySQL session timezone to Dhaka (UTC+6)
    $pdo->exec("SET time_zone = '+06:00'");

} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>