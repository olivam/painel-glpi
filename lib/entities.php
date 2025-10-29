<?php
declare(strict_types=1);

/** Lê entidades e monta árvore */
function load_entities(PDO $pdo): array {
  try {
    return $pdo->query("SELECT id, completename, entities_id FROM glpi_entities ORDER BY completename")->fetchAll();
  } catch (Throwable $e) {
    return [];
  }
}

/** Detecta entity via querystring/cookie; 0 será convertido p/ primeira disponível */
function detect_entity(): int {
  if (isset($_GET['entity_id'])) {
    $eid = (int)$_GET['entity_id'];
    setcookie('panel_entity', (string)$eid, time() + 60*60*24*180, '/');
    return $eid;
  }
  if (isset($_COOKIE['panel_entity'])) {
    return (int)$_COOKIE['panel_entity'];
  }
  return 0;
}

/** Monta mapa de pais e filhos */
function build_tree_maps(array $entities): array {
  $parentById=[]; $childrenById=[];
  foreach ($entities as $e) {
    $id=(int)$e['id']; $pid=(int)$e['entities_id'];
    $parentById[$id]=$pid;
    if (!isset($childrenById[$pid])) $childrenById[$pid]=[];
    $childrenById[$pid][]=$id;
  }
  return [$parentById, $childrenById];
}

function collect_descendants(int $rootId, array $childrenById): array {
  $out=[]; $stack=[$rootId]; $seen=[];
  while ($stack) {
    $cur=array_pop($stack);
    if (isset($seen[$cur])) continue;
    $seen[$cur]=true; $out[]=$cur;
    if (!empty($childrenById[$cur])) foreach ($childrenById[$cur] as $ch) $stack[]=$ch;
  }
  return $out;
}

function is_root(int $entityId, array $parentById): bool {
  return isset($parentById[$entityId]) && $parentById[$entityId] === 0;
}

function entity_sql_in(string $alias, array $ids): string {
  $ids = array_values(array_unique(array_map('intval',$ids)));
  if (empty($ids)) return " AND 1=0 ";
  return " AND {$alias}.entities_id IN (".implode(',', $ids).") ";
}

/* ==================== NOVO: escopos por usuário ==================== */

/**
 * Retorna os pares (entities_id, is_recursive) do usuário,
 * limitando aos perfis 3,4,7,6 (Admin, Super-Admin, Supervisor, Technician).
 */
function raw_user_profile_scopes(PDO $pdo, int $userId): array {
  $sql = "
    SELECT pu.entities_id, pu.is_recursive
    FROM glpi_profiles_users pu
    WHERE pu.users_id = :uid
      AND pu.profiles_id IN (3,4,7,6)
  ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute([':uid' => $userId]);
  $out = [];
  while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $out[] = ['entities_id' => (int)$r['entities_id'], 'is_recursive' => (int)$r['is_recursive']];
  }
  return $out;
}

/**
 * Expande escopos para lista final de entidades:
 * - (0, recursivo=1) => todas as entidades
 * - (E, recursivo=1) => E + descendentes
 * - (E, recursivo=0) => apenas E
 */
function user_allowed_entities(PDO $pdo, int $userId, array $childrenById, array $allEntityIds): array {
  $scopes = raw_user_profile_scopes($pdo, $userId);
  if (!$scopes) return [];

  // Acesso global (root recursivo)
  foreach ($scopes as $s) {
    if ($s['entities_id'] === 0 && $s['is_recursive'] === 1) {
      return array_values(array_unique(array_map('intval', $allEntityIds)));
    }
  }

  $allowed = [];
  foreach ($scopes as $s) {
    $eid = $s['entities_id'];
    if ($eid === 0) continue; // root não-recursivo não amplia visão
    if ($s['is_recursive'] === 1) {
      $allowed = array_merge($allowed, collect_descendants($eid, $childrenById));
    } else {
      $allowed[] = $eid;
    }
  }
  $allowed = array_values(array_unique(array_map('intval', $allowed)));

  // Interseção com entidades existentes (robustez)
  $allowed = array_values(array_intersect($allowed, $allEntityIds));

  return $allowed;
}
