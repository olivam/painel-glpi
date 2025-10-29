<?php
declare(strict_types=1);

/**
 * Painel GLPI — TV mode (modular, multi-idioma)
 * SALVE EM UTF-8 SEM BOM
 */

require __DIR__ . '/auth_check.php';
require_login();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/entities.php';
require_once __DIR__ . '/lib/tickets.php';

$LANG = detect_lang();
$L    = load_locale($LANG);
$SOUND_URL = sound_path($LANG);

$pdo = get_pdo($DB_HOST, $DB_PORT, $DB_NAME, $DB_USER, $DB_PASS);

// Nome do usuário (robusto)
$userDisplay = current_user_display($pdo);

// ================= ENTIDADES =================
$ENTITY_ID = detect_entity();
$entities  = load_entities($pdo);
list($parentById, $childrenById) = build_tree_maps($entities);

// === NOVO: restringe entidades às autorizadas do usuário (perfis 3,4,7,6)
$allIds = array_map(fn($e) => (int)$e['id'], $entities);
$uid = current_user_id();
$allowedEntityIds = user_allowed_entities($pdo, $uid, $childrenById, $allIds);

// Sem acesso a nenhuma entidade
if (empty($allowedEntityIds)) {
  http_response_code(403);
  die('<h1 style="font-family:system-ui">Acesso negado</h1><p>Sem entidades autorizadas para este usuário.</p>');
}

// Filtra lista de entidades visíveis (dropdown)
$entities = array_values(array_filter($entities, fn($e) => in_array((int)$e['id'], $allowedEntityIds, true)));

// Recalcula mapas dentro do universo permitido
list($parentById, $childrenById) = build_tree_maps($entities);

// Se entity atual não é permitida (ou 0), seleciona a primeira permitida
if (!in_array($ENTITY_ID, $allowedEntityIds, true)) {
  $ENTITY_ID = $allowedEntityIds[0];
  setcookie('panel_entity', (string)$ENTITY_ID, time() + 60*60*24*180, '/');
}

// root dentro do universo filtrado
$isRoot = is_root($ENTITY_ID, $parentById);
$FILTER_ENTITY_IDS = $isRoot ? collect_descendants($ENTITY_ID, $childrenById) : [$ENTITY_ID];

// Garante que só aplicamos IDs permitidos
$FILTER_ENTITY_IDS = array_values(array_intersect($FILTER_ENTITY_IDS, $allowedEntityIds));

// WHERE final para todas as consultas
$EXTRA = entity_sql_in('t', $FILTER_ENTITY_IDS);

// ================= LABELS =================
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

// ========== KPIs e lista inicial ==========
$counts = kpi_counts($pdo, $EXTRA);
$total_abiertos = ($counts[1]??0) + ($counts[2]??0) + ($counts[4]??0);
list($today_creados, $yesterday_creados, $trendIcon, $trendClass) = today_vs_yesterday($pdo, $EXTRA);
$rows = list_tickets($pdo, $EXTRA, $statusLabels, $statusDot, $prioLabels, $GLPI_BASE_URL);
$ids = array_map(fn($r)=> (int)$r['id'], $rows);
$max_id = $ids ? max($ids) : 0;

/**
 * Tendência para SSR:
 * - hoje === 0           => barra
 * - hoje === ontem       => barra
 * - hoje >  ontem        => ▲
 * - hoje <  ontem        => ▼
 */
function trend_type(int $today, int $yday): string {
  if ($today === 0) return 'bar';
  if ($today === $yday) return 'bar';
  return ($today > $yday) ? 'up' : 'down';
}
$trendType = trend_type((int)$today_creados, (int)$yesterday_creados);
?>
<!DOCTYPE html>
<html lang="<?=h(str_replace('_','-',$LANG))?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=h(t($L,'page.title'))?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="public/css/styles.css" rel="stylesheet">
</head>
<body>

<div id="appRoot"><!-- ==== TUDO DO PAINEL DENTRO DE appRoot ==== -->

<!-- HERO -->
<div class="hero">
  <div class="hero-time" id="clock">--:--:--</div>
  <div class="hero-center">
    <?=h(t($L,'hero.open_tickets'))?>:
    <span class="count" id="countOpen"><?=h($total_abiertos)?></span>
    &nbsp;/&nbsp;
    <?=h(t($L,'hero.today'))?>:
    <span class="count" id="countToday"><?=h($today_creados)?></span>

    <?php
      $isBar   = ($trendType === 'bar');
      $isUp    = ($trendType === 'up');
      $isDown  = ($trendType === 'down');
      $iconClass = $isUp ? 'trend-up' : ($isDown ? 'trend-down' : 'trend-flat');
      $iconChar  = $isUp ? '▲' : ($isDown ? '▼' : '—');
    ?>

    <span id="trendIcon"
          class="<?=h($iconClass)?>"
          style="display: <?= $isBar ? 'none' : 'inline-block' ?>;">
      <?=h($iconChar)?>
    </span>

    <span id="trendNoneBar"
          class="trend-nonebar"
          style="display: <?= $isBar ? 'inline-block' : 'none' ?>;">
    </span>
  </div>
  <div class="hero-right">
    <span class="user" id="userDisplay"><?= h($userDisplay) ?></span>
    <a href="logout.php" class="btn btn-light btn-sm" title="Encerrar sessão">Sair</a>
  </div>
</div>

<div class="container-fluid my-3">
  <!-- CARDS -->
  <div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-lg-3">
      <div class="card border-0 shadow-sm"><div class="card-body">
        <h5 class="mb-2"><?=h(t($L,'hero.open_tickets'))?></h5>
        <div class="d-flex align-items-baseline gap-3">
          <div class="display-5"><?=h($total_abiertos)?></div>
          <span class="badge rounded-pill bg-primary"><?=h(t($L,'badge.open'))?></span>
        </div>
      </div></div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
      <div class="card border-0 shadow-sm"><div class="card-body">
        <h5 class="mb-2"><?=h(t($L,'badge.assigned'))?></h5>
        <div class="d-flex align-items-baseline gap-3">
          <div class="display-5"><?=h($counts[2]??0)?></div>
          <span class="badge rounded-pill badge-purple"><?=h(t($L,'badge.assigned'))?></span>
        </div>
      </div></div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
      <div class="card border-0 shadow-sm"><div class="card-body">
        <h5 class="mb-2"><?=h(t($L,'badge.pending'))?></h5>
        <div class="d-flex align-items-baseline gap-3">
          <div class="display-5"><?=h($counts[4]??0)?></div>
          <span class="badge rounded-pill bg-warning text-dark"><?=h(t($L,'badge.pending'))?></span>
        </div>
      </div></div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
      <div class="card border-0 shadow-sm"><div class="card-body">
        <h5 class="mb-2"><?=h(t($L,'badge.solved'))?></h5>
        <div class="d-flex align-items-baseline gap-3">
          <div class="display-5"><?=h($counts[5]??0)?></div>
          <span class="badge rounded-pill bg-secondary"><?=h(t($L,'badge.solved'))?></span>
        </div>
      </div></div>
    </div>
  </div>

  <div class="board">
    <div class="d-flex align-items-center justify-content-between mb-2">
      <h3 class="m-0" style="font-weight:800; letter-spacing:.2px;"><?=h(t($L,'table.latest'))?></h3>
      <small class="text-muted" id="updatedAt"><?=h(t($L,'table.updated_at'))?> <?=h(date('d/m/Y H:i:s'))?></small>
    </div>

    <!-- Filtro por Filial -->
    <div class="d-flex align-items-center gap-2 mb-2">
      <label class="form-label m-0" for="entitySelect" style="font-weight:700;">
        <?=h(t($L,'filter.entity'))?>:
      </label>
      <select id="entitySelect" class="form-select form-select-sm" style="max-width:420px;">
        <?php foreach ($entities as $e): ?>
          <?php
            $label = $e['completename'] ?: ('#'.(int)$e['id']);
            $label = preg_replace('/\s*\(todas\)$/ui', '', $label);
          ?>
          <option value="<?= (int)$e['id'] ?>" <?= ((int)$e['id']===$ENTITY_ID)?'selected':'' ?>>
            <?= h($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead>
          <tr>
            <th style="width:90px;"><?=h(t($L,'th.id'))?></th>
            <th style="width:170px;"><?=h(t($L,'th.status'))?></th>
            <th class="col-title"><?=h(t($L,'th.title'))?></th>
            <th style="width:260px;"><?=h(t($L,'th.tech'))?></th>
            <th style="width:260px;"><?=h(t($L,'th.requester'))?></th>
            <th style="width:220px;"><?=h(t($L,'th.location'))?></th>
            <th style="width:280px;"><?=h(t($L,'th.due'))?></th>
            <th style="width:160px;"><?=h(t($L,'th.priority'))?></th>
          </tr>
        </thead>
        <tbody>
          <?php if(!$rows): ?>
            <tr><td colspan="8" class="text-center text-muted py-4"><?=h(t($L,'no.tickets'))?></td></tr>
          <?php else: foreach($rows as $r): ?>
            <tr>
              <td><a class="link-blue" href="<?=h($r['ticket_url'])?>" target="_blank" rel="noopener" style="font-weight:700;"><?=h($r['id'])?></a></td>
              <td><span class="status-dot <?=h($r['status_dot'])?>"></span><?=h($r['status_text'])?></td>
              <td class="col-title">
                <a class="link-blue title-two-lines" href="<?=h($r['ticket_url'])?>" target="_blank" rel="noopener"><?=h($r['name'])?></a>
              </td>
              <td><?=h($r['tech'])?></td>
              <td><?=h($r['requester'])?></td>
              <td><?=h($r['location'])?></td>
              <td>
                <div class="<?=h($r['due_class'])?>" style="font-weight:600;"><?=h($r['due_disp'])?></div>
                <?php if ($r['bar_pct'] !== null): ?>
                  <div class="progress mt-1"><div class="progress-bar <?=h($r['bar_class'])?>" style="width: <?=h($r['bar_pct'])?>%;"><?=h($r['bar_pct'])?>%</div></div>
                <?php else: ?>
                  <small class="text-muted"><?=h(t($L,'sla.none'))?></small>
                <?php endif; ?>
              </td>
              <td><div class="<?=h($r['prio_class'])?>"><?=h($r['prio_txt'])?></div></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

</div><!-- /#appRoot -->

<!-- Áudio por idioma -->
<audio id="newTicketSound" src="<?=h($SOUND_URL)?>" preload="auto"></audio>

<!-- CTA de som -->
<button id="soundToggle" class="sound-toggle-text" type="button" aria-live="polite">
  <span class="bell">🔕</span>
  <span class="label">
    <?=h($LANG==='pt_br'?'Ligar som':($LANG==='es'?'Activar sonido':'Enable sound'))?>
  </span>
</button>

<script>
// Dados iniciais para o app.js
window.BOOTSTRAP_LANG = <?= json_encode($LANG, JSON_UNESCAPED_UNICODE) ?>;
window.BOOTSTRAP_SOUND_URL = <?= json_encode($SOUND_URL, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
window.BOOTSTRAP_I18N = {
  updatedAt: <?= json_encode($L['table.updated_at'] ?? 'Updated at', JSON_UNESCAPED_UNICODE) ?>,
  none: <?= json_encode($L['no.tickets'] ?? 'No tickets found.', JSON_UNESCAPED_UNICODE) ?>,
  slaNone: <?= json_encode($L['sla.none'] ?? 'No SLA', JSON_UNESCAPED_UNICODE) ?>,
  popupOne:  <?= json_encode($L['popup.one']   ?? 'New ticket!', JSON_UNESCAPED_UNICODE) ?>,
  popupMany: <?= json_encode($L['popup.many']  ?? 'New tickets ({n})!', JSON_UNESCAPED_UNICODE) ?>,
  popupText: <?= json_encode($L['popup.received'] ?? 'Has been received', JSON_UNESCAPED_UNICODE) ?>
};
window.INITIAL_DATA = <?= json_encode([
  'counts' => $counts,
  'total_abiertos' => $total_abiertos,
  'today_creados' => $today_creados,
  'yesterday_creados' => $yesterday_creados,
  'trendIcon' => $trendIcon,
  'trendClass' => $trendClass,
  'ids' => $ids,
  'max_id' => $max_id,
  'updated_at' => date('d/m/Y H:i:s'),
  'rows' => $rows,
  'user_display' => $userDisplay
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="public/js/app.js"></script>
</body>
</html>
