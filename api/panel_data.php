<?php
declare(strict_types=1);

require __DIR__ . '/../auth_check.php';
require_login();

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/helpers.php';
require_once __DIR__ . '/../lib/entities.php';
require_once __DIR__ . '/../lib/tickets.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

$LANG = detect_lang();
$L    = load_locale($LANG);
$SOUND_URL = sound_path($LANG);

$pdo = get_pdo($DB_HOST, $DB_PORT, $DB_NAME, $DB_USER, $DB_PASS);

// Nome do usuário (robusto)
$userDisplay = current_user_display($pdo);

// ==== ENTIDADES / FILIAL ====
$ENTITY_ID = detect_entity();
$entities  = load_entities($pdo);
list($parentById, $childrenById) = build_tree_maps($entities);
$allIds = array_map(fn($e) => (int)$e['id'], $entities);

// === NOVO: restringe entidades às autorizadas do usuário (perfis 3,4,7,6)
$uid = current_user_id();
$allowedEntityIds = user_allowed_entities($pdo, $uid, $childrenById, $allIds);

if (empty($allowedEntityIds)) {
  http_response_code(403);
  echo json_encode(['error' => 'Sem entidades autorizadas.']);
  exit;
}

// Se entity_id não for permitida (ou 0), use a primeira permitida
if (!in_array($ENTITY_ID, $allowedEntityIds, true)) {
  $ENTITY_ID = $allowedEntityIds[0];
  setcookie('panel_entity', (string)$ENTITY_ID, time() + 60*60*24*180, '/');
}

// Filtra lista para o front
$entities = array_values(array_filter($entities, fn($e) => in_array((int)$e['id'], $allowedEntityIds, true)));

// Recalcula mapas no universo permitido
list($parentById, $childrenById) = build_tree_maps($entities);

// Aplica recursividade local
$isRoot = is_root($ENTITY_ID, $parentById);
$FILTER_ENTITY_IDS = $isRoot ? collect_descendants($ENTITY_ID, $childrenById) : [$ENTITY_ID];

// Garante IDs permitidos somente
$FILTER_ENTITY_IDS = array_values(array_intersect($FILTER_ENTITY_IDS, $allowedEntityIds));

$EXTRA = entity_sql_in('t', $FILTER_ENTITY_IDS);

// ==== Labels ====
$statusLabels = [
  1=>$L['status.1']??'New',
  2=>$L['status.2']??'Assigned',
  3=>$L['status.3']??'Planned',
  4=>$L['status.4']??'Pending',
  5=>$L['status.5']??'Solved',
  6=>$L['status.6']??'Closed',
];
$statusDot = [1=>'dot-new',2=>'dot-assigned',3=>'dot-planned',4=>'dot-waiting',5=>'dot-solved',6=>'dot-closed'];
$prioLabels  = [1=>$L['prio.1']??'Very low',2=>$L['prio.2']??'Low',3=>$L['prio.3']??'Medium',4=>$L['prio.4']??'High',5=>$L['prio.5']??'Very high'];

// ==== KPIs, lista e tendência ====
$counts = kpi_counts($pdo, $EXTRA);
$total_abiertos = ($counts[1]??0) + ($counts[2]??0) + ($counts[4]??0);
list($today_creados, $yesterday_creados, $trendIcon, $trendClass) = today_vs_yesterday($pdo, $EXTRA);

$rows = list_tickets($pdo, $EXTRA, $statusLabels, $statusDot, $prioLabels, $GLPI_BASE_URL);
$ids = array_map(fn($r)=> (int)$r['id'], $rows);
$max_id = $ids ? max($ids) : 0;

// ==== NEW IDS RECENTES (apenas status=Novo) ====
$window_s = isset($_GET['window_s']) ? max(1, (int)$_GET['window_s']) : 7;

/**
 * IDs de tickets criados nos últimos $windowSeconds segundos,
 * somente status=1 (New), respeitando $EXTRA (entidades).
 */
function recent_new_ticket_ids(PDO $pdo, string $extra, int $windowSeconds): array {
  $sql = "
    SELECT t.id
    FROM glpi_tickets t
    WHERE t.is_deleted = 0
      AND t.status = 1
      AND t.date >= (NOW() - INTERVAL :win SECOND)
      {$extra}
    ORDER BY t.id ASC
  ";
  $stmt = $pdo->prepare($sql);
  $stmt->bindValue(':win', $windowSeconds, PDO::PARAM_INT);
  $stmt->execute();
  $out = [];
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $out[] = (int)$row['id'];
  }
  return $out;
}

$new_ids_recent = recent_new_ticket_ids($pdo, $EXTRA, $window_s);

// ==== RESPOSTA ====
echo json_encode([
  'entity_id' => $ENTITY_ID,
  'entity_ids_applied' => $FILTER_ENTITY_IDS,
  'counts' => $counts,
  'total_abiertos' => $total_abiertos,
  'today_creados' => $today_creados,
  'yesterday_creados' => $yesterday_creados,
  'trend' => ['icon' => $trendIcon, 'class' => $trendClass],
  'ids' => $ids,                   // IDs da lista atual
  'max_id' => $max_id,             // Maior ID na lista atual
  'new_ids_recent' => $new_ids_recent, // IDs realmente novos na janela
  'window_s' => $window_s,
  'updated_at' => date('d/m/Y H:i:s'),
  'rows' => $rows,
  'sound_url' => $SOUND_URL,
  'user_display' => $userDisplay
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
