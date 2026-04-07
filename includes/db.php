<?php
// includes/db.php
$host = 'localhost';
$dbname = 'time'; 
$username = 'root'; 
$password = ''; 

try {
    // Ginamit ang utf8mb4 para sa full emoji support
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Set timezone to Philippine Time for all date/time operations
$pdo->exec("SET time_zone = '+08:00'");
date_default_timezone_set('Asia/Manila');