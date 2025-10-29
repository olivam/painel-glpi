<?php
declare(strict_types=1);

/**
 * Funções utilitárias: escape, i18n, som, usuário, etc.
 */

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/** Detecta idioma com querystring, cookie e Accept-Language */
function detect_lang(): string {
  if (isset($_GET['lang'])) {
    $lang = strtolower(str_replace('-', '_', trim($_GET['lang'])));
    if (in_array($lang, SUPPORTED_LANGS, true)) {
      setcookie('panel_lang', $lang, time() + 60*60*24*180, '/');
      return $lang;
    }
  }
  if (!empty($_COOKIE['panel_lang'])) {
    $lang = strtolower((string)$_COOKIE['panel_lang']);
    if (in_array($lang, SUPPORTED_LANGS, true)) return $lang;
  }
  if (!empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
    $al = strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE']);
    if (preg_match('/pt[-_]?br/', $al)) return 'pt_br';
    if (preg_match('/\bes\b/', $al))   return 'es';
    if (preg_match('/\ben\b/', $al))   return 'en';
  }
  return DEFAULT_LANG;
}

/** Carrega arquivo de locale */
function load_locale(string $lang): array {
  $base = __DIR__ . '/../locales';
  $paths = [
    "$base/$lang.php",
    "$base/".DEFAULT_LANG.".php",
    "$base/en.php"
  ];
  foreach ($paths as $p) {
    if (is_file($p)) {
      $arr = require $p;
      if (is_array($arr)) return $arr;
    }
  }
  // fallback mínimo (en)
  return [
    'page.title'           => 'Ticket Center',
    'hero.open_tickets'    => 'Open tickets',
    'hero.today'           => 'Today',
    'table.latest'         => 'Latest tickets',
    'table.updated_at'     => 'Updated at',
    'th.id'                => 'ID',
    'th.status'            => 'Status',
    'th.title'             => 'Title',
    'th.tech'              => 'Technician',
    'th.requester'         => 'Requester',
    'th.location'          => 'Location',
    'th.due'               => 'Due',
    'th.priority'          => 'Priority',
    'no.tickets'           => 'No tickets found.',
    'badge.open'           => 'Open',
    'badge.assigned'       => 'Assigned',
    'badge.pending'        => 'Pending',
    'badge.solved'         => 'Solved',
    'sla.none'             => 'No SLA',
    'popup.one'            => 'New ticket!',
    'popup.many'           => 'New tickets ({n})!',
    'popup.received'       => 'Has been received',
    'status.1' => 'New', 'status.2' => 'Assigned', 'status.3' => 'Planned', 'status.4' => 'Pending', 'status.5' => 'Solved', 'status.6' => 'Closed',
    'prio.1' => 'Very low', 'prio.2' => 'Low', 'prio.3' => 'Medium', 'prio.4' => 'High', 'prio.5' => 'Very high',
    'filter.entity' => 'Filial',
  ];
}

function t(array $L, string $key, array $repl = []): string {
  $s = $L[$key] ?? $key;
  foreach ($repl as $k=>$v) $s = str_replace('{'.$k.'}', (string)$v, $s);
  return $s;
}

/** Caminho do som baseado no idioma com fallback */
function sound_path(string $lang): string {
  $base = __DIR__ . '/../public/sounds';
  $candidates = [
    "$base/new_ticket.$lang.mp3" => "public/sounds/new_ticket.$lang.mp3",
    "$base/new_ticket.".DEFAULT_LANG.".mp3" => "public/sounds/new_ticket.".DEFAULT_LANG.".mp3",
    "$base/new_ticket.en.mp3" => "public/sounds/new_ticket.en.mp3",
  ];
  foreach ($candidates as $fs => $web) {
    if (is_file($fs)) return $web;
  }
  // compatibilidade com estrutura antiga (pasta por idioma)
  $legacy = [
    "$base/$lang/new_ticket.mp3" => "public/sounds/$lang/new_ticket.mp3",
    "$base/".DEFAULT_LANG."/new_ticket.mp3" => "public/sounds/".DEFAULT_LANG."/new_ticket.mp3",
    "$base/en/new_ticket.mp3" => "public/sounds/en/new_ticket.mp3",
  ];
  foreach ($legacy as $fs => $web) {
    if (is_file($fs)) return $web;
  }
  return "public/sounds/new_ticket.$lang.mp3";
}

/** Retorna o nome exibível do usuário autenticado, com fallbacks e consulta ao DB */
function current_user_display(PDO $pdo): string {
  $candidates = [
    $_SESSION['glpi_fullname']     ?? null,
    $_SESSION['glpi_user_name']    ?? null,
    $_SESSION['glpifullname']      ?? null,
    $_SESSION['glpiname']          ?? null,
    $_SESSION['glpi_realname']     ?? null,
    $_SESSION['glpi_user']         ?? null,
    $_SESSION['user_name']         ?? null,
  ];
  foreach ($candidates as $v) {
    $v = trim((string)$v);
    if ($v !== '') return $v;
  }

  $ids = [
    $_SESSION['glpiID']        ?? null,
    $_SESSION['glpi_user_id']  ?? null,
    $_SESSION['userid']        ?? null,
  ];
  $uid = null;
  foreach ($ids as $id) {
    $id = (int)$id;
    if ($id > 0) { $uid = $id; break; }
  }
  if ($uid) {
    try {
      $stmt = $pdo->prepare("
        SELECT TRIM(CONCAT_WS(' ', u.firstname, u.realname)) AS display
        FROM glpi_users u
        WHERE u.id = :id
        LIMIT 1
      ");
      $stmt->execute([':id' => $uid]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);
      $disp = trim((string)($row['display'] ?? ''));
      if ($disp !== '') return $disp;
    } catch (Throwable $e) {
      // silencioso
    }
  }

  return 'Usuário';
}

/** NOVO: retorna ID do usuário autenticado (várias chaves comuns) */
function current_user_id(): int {
  $candidates = [
    $_SESSION['glpi_user_id'] ?? null,
    $_SESSION['glpiID']       ?? null,
    $_SESSION['userid']       ?? null,
  ];
  foreach ($candidates as $id) {
    $id = (int)$id;
    if ($id > 0) return $id;
  }
  return 0;
}
