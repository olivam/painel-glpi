<?php
declare(strict_types=1);

/** Cria conexão PDO */
function get_pdo(string $host, string $port, string $db, string $user, string $pass): PDO {
  try {
    $pdo = new PDO(
      "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
      $user, $pass,
      [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET sql_mode=''"
      ]
    );
    return $pdo;
  } catch (Throwable $e) {
    http_response_code(500);
    die('DB connection failed: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
  }
}
