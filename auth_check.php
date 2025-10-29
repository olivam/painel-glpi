<?php
declare(strict_types=1);
session_start();

function require_login(): void {
  if (empty($_SESSION['glpi_user_id'])) {
    $redirect = rawurlencode((isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'index.php'));
    header('Location: login.php?redirect='.$redirect);
    exit;
  }
}

// Chame require_login() onde precisar
