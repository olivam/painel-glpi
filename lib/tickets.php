<?php
declare(strict_types=1);

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/entities.php';

/** Conta por status (1,2,4,5) */
function kpi_counts(PDO $pdo, string $extraWhere): array {
  $fn = function(string $in) use ($pdo, $extraWhere) {
    $sql = "SELECT COUNT(*) c
            FROM glpi_tickets t
            WHERE t.is_deleted=0
              AND t.status IN ($in)
              $extraWhere";
    $row = $pdo->query($sql)->fetch();
    return (int)($row['c'] ?? 0);
  };
  return [
    1 => $fn('1'),
    2 => $fn('2'),
    4 => $fn('4'),
    5 => $fn('5'),
  ];
}

/**
 * Hoje x Ontem
 * - Usa $extraWhere (lista de entidades do painel, incluindo TODAS as descendentes quando é raiz)
 * - Garante inteiros (0 quando não houver registros)
 * - Retorna: [today, yesterday, icon, class]
 */
function today_vs_yesterday(PDO $pdo, string $extraWhere): array {
  $sqlToday = "SELECT COUNT(*) c
               FROM glpi_tickets t
               WHERE t.is_deleted = 0
                 AND DATE(t.date) = CURDATE()
                 $extraWhere";
  $sqlYday  = "SELECT COUNT(*) c
               FROM glpi_tickets t
               WHERE t.is_deleted = 0
                 AND DATE(t.date) = (CURDATE() - INTERVAL 1 DAY)
                 $extraWhere";

  $today = (int)($pdo->query($sqlToday)->fetch()['c'] ?? 0);
  $yday  = (int)($pdo->query($sqlYday)->fetch()['c'] ?? 0);

  $icon  = '—';
  $class = 'trend-flat';

  if ($today === 0) {
    $icon  = '—';
    $class = 'trend-flat';
  } else if ($today > $yday) {
    $icon  = '▲';
    $class = 'trend-up';
  } else if ($today < $yday) {
    $icon  = '▼';
    $class = 'trend-down';
  } else {
    $icon  = '—';
    $class = 'trend-flat';
  }

  return [$today, $yday, $icon, $class];
}

/** Lista de tickets (status 1,2,4) */
function list_tickets(PDO $pdo, string $extraWhere, array $statusLabels, array $statusDot, array $prioLabels, string $GLPI_BASE_URL): array {
  $sql = "SELECT
          t.id,
          t.name,
          t.status,
          t.date,
          COALESCE(t.time_to_resolve, t.time_to_own) AS due_at,
          t.priority,
          (SELECT GROUP_CONCAT(TRIM(CONCAT_WS(' ', u2.firstname, u2.realname)) SEPARATOR ', ')
             FROM glpi_tickets_users tu2
             LEFT JOIN glpi_users u2 ON u2.id = tu2.users_id
            WHERE tu2.tickets_id = t.id
              AND tu2.type = 2
              AND tu2.users_id IS NOT NULL
              AND tu2.users_id <> 0) AS technician_users,
          (SELECT GROUP_CONCAT(g.completename SEPARATOR ', ')
             FROM glpi_groups_tickets gt
             LEFT JOIN glpi_groups g ON g.id = gt.groups_id
            WHERE gt.tickets_id = t.id
              AND gt.type = 2) AS technician_groups,
          (SELECT GROUP_CONCAT(TRIM(CONCAT_WS(' ', u1.firstname, u1.realname)) SEPARATOR ', ')
             FROM glpi_tickets_users tu1
             LEFT JOIN glpi_users u1 ON u1.id = tu1.users_id
            WHERE tu1.tickets_id = t.id
              AND tu1.type = 1) AS requester_name,
          l.completename AS location_name
        FROM glpi_tickets t
        LEFT JOIN glpi_locations l ON l.id = t.locations_id
        WHERE t.is_deleted = 0
          AND t.status IN (1,2,4)
          $extraWhere
        ORDER BY t.id DESC
        LIMIT 50";
  $rows = $pdo->query($sql)->fetchAll();

  $out = [];
  foreach ($rows as $r) {
    $id   = (int)$r['id'];
    $name = $r['name'] ?: '—';
    $sid  = (int)$r['status'];
    $stxt = $statusLabels[$sid] ?? '—';
    $dot  = $statusDot[$sid] ?? 'dot-closed';

    $techUsers  = trim((string)($r['technician_users']  ?? ''));
    $techGroups = trim((string)($r['technician_groups'] ?? ''));
    if ($techUsers !== '' && $techGroups !== '')      $tech = $techUsers.' ('.$techGroups.')';
    elseif ($techUsers !== '')                         $tech = $techUsers;
    elseif ($techGroups !== '')                        $tech = $techGroups;
    else                                               $tech = '—';

    $req = $r['requester_name'] ?: '—';
    $loc = $r['location_name']  ?: '—';

    $startTs = $r['date'] ? strtotime($r['date']) : null;
    $dueTs   = $r['due_at'] ? strtotime($r['due_at']) : null;
    $dueDisp = $dueTs ? date('d/m/Y H:i', $dueTs) : '—';
    $barPct = null; $barClass='bg-primary'; $dueClass='text-muted';
    if ($startTs && $dueTs) {
      $total   = max(1, $dueTs - $startTs);
      $elapsed = min($total, max(0, time() - $startTs));
      $barPct  = (int)floor(($elapsed / $total) * 100);
      if (time() > $dueTs) { $barPct=100; $barClass='bg-danger'; $dueClass='v-bad'; }
      elseif ($barPct >= 80){ $barClass='bg-warning text-dark'; $dueClass='v-warn'; }
      else { $barClass='bg-primary'; $dueClass='v-ok'; }
    }

    $prio = (int)($r['priority'] ?? 0);
    $prioTxt   = $prioLabels[$prio] ?? '—';
    $prioClass = 'prio prio-'.($prio ?: 3);

    $ticketUrl = rtrim($GLPI_BASE_URL, '/').'/front/ticket.form.php?id=' . rawurlencode((string)$id);

    $out[] = [
      'id'=>$id, 'name'=>$name, 'status_text'=>$stxt, 'status_dot'=>$dot,
      'tech'=>$tech, 'requester'=>$req, 'location'=>$loc,
      'due_disp'=>$dueDisp, 'bar_pct'=>$barPct, 'bar_class'=>$barClass, 'due_class'=>$dueClass,
      'prio_txt'=>$prioTxt, 'prio_class'=>$prioClass,
      'ticket_url'=>$ticketUrl
    ];
  }
  return $out;
}
