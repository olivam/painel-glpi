<?php
declare(strict_types=1);
session_start();

/* ===== Config DB ===== */
require_once __DIR__ . '/config.php';

date_default_timezone_set('America/Sao_Paulo');

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/* ===== Perfis permitidos (case-insensitive) =====
   OBS: não usamos mais nomes; mantido só por compatibilidade */
const ALLOWED_PROFILES = ['admin','super-admin','super admin','super_admin','superadmin','supervisor','technician'];

/* ===== Verificadores de hash ===== */
class PHPassPortable {
  public static function check(string $password, string $stored): bool {
    if (strlen($stored) < 12 || ($stored[0] !== '$')) return false;
    $itoa64 = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $count_log2 = strpos($itoa64, $stored[3]);
    if ($count_log2 === false || $count_log2 < 7 || $count_log2 > 30) return false;
    $salt = substr($stored, 4, 8);
    if (strlen($salt) !== 8) return false;
    $count = 1 << $count_log2;
    $hash = md5($salt.$password, true);
    for ($i = 0; $i < $count; $i++) $hash = md5($hash.$password, true);
    $output = substr($stored, 0, 12) . self::encode64($hash, 16, $itoa64);
    return hash_equals($stored, $output);
  }
  private static function encode64(string $input, int $count, string $itoa64): string {
    $output = ''; $i = 0;
    do {
      $value = ord($input[$i++]); $output .= $itoa64[$value & 0x3f];
      if ($i < $count) $value |= ord($input[$i]) << 8;
      $output .= $itoa64[($value >> 6) & 0x3f];
      if ($i++ >= $count) break;
      if ($i < $count) $value |= ord($input[$i]) << 16;
      $output .= $itoa64[($value >> 12) & 0x3f];
      if ($i++ >= $count) break;
      $output .= $itoa64[($value >> 18) & 0x3f];
    } while ($i < $count);
    return $output;
  }
}

/** Detecta e valida hash guardado pelo GLPI */
function verify_glpi_password(string $plain, ?string $stored): bool {
  $stored = $stored ?? '';
  if ($stored === '') return false;

  // bcrypt / argon2
  if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$2a$') ||
      str_starts_with($stored, '$argon2i$') || str_starts_with($stored, '$argon2id$')) {
    return password_verify($plain, $stored);
  }

  // Portable PHPass ($P$ / $H$)
  if (str_starts_with($stored, '$P$') || str_starts_with($stored, '$H$')) {
    return PHPassPortable::check($plain, $stored);
  }

  // (legado) MD5 em texto
  if (strlen($stored) === 32 && ctype_xdigit($stored)) {
    return (md5($plain) === strtolower($stored));
  }

  // Outros formatos não suportados
  return false;
}

/* ===== Se já logado, manda pro painel ===== */
if (!empty($_SESSION['glpi_user_id'])) {
  header('Location: index.php'); exit;
}

/* ===== Processa POST ===== */
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $login = trim((string)($_POST['login'] ?? ''));
  $pass  = (string)($_POST['password'] ?? '');

  if ($login === '' || $pass === '') {
    $error = 'Informe usuário e senha.';
  } else {
    try {
      $pdo = new PDO(
        "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER, $DB_PASS,
        [
          PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
          PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
          PDO::MYSQL_ATTR_INIT_COMMAND => "SET sql_mode=''"
        ]
      );

      // login por name OU email (case-insensitive)
      $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.realname, u.firstname, u.password, u.authtype, u.is_active, u.is_deleted
        FROM glpi_users u
        LEFT JOIN glpi_useremails ue ON ue.users_id = u.id
        WHERE LOWER(u.name) = LOWER(:login) OR LOWER(ue.email) = LOWER(:login)
        GROUP BY u.id
        LIMIT 1
      ");
      $stmt->execute([':login' => $login]);
      $user = $stmt->fetch();

      if (!$user || (int)$user['is_deleted'] === 1 || (int)$user['is_active'] !== 1) {
        $error = 'Usuário não encontrado ou inativo.';
      } else {
        $stored = (string)($user['password'] ?? '');
        $authtype = (int)$user['authtype']; // 1=local; >1=externo

        if ($stored === '' && $authtype !== 1) {
          $error = 'Sua conta usa autenticação externa. Faça login pelo GLPI e depois acesse o painel.';
        } else {
          $passOk = verify_glpi_password($pass, $stored);
          if ($passOk) {
            // ===== PERFIS POR ID (3,4,7,6) =====
            $pstmt = $pdo->prepare("
              SELECT pu.profiles_id
              FROM glpi_profiles_users pu
              WHERE pu.users_id = :uid
            ");
            $pstmt->execute([':uid' => (int)$user['id']]);

            $allowedProfileIds = [3,4,7,6];
            $okProfile = false;
            foreach ($pstmt as $row) {
              if (in_array((int)$row['profiles_id'], $allowedProfileIds, true)) { $okProfile = true; break; }
            }

            if (!$okProfile) {
              $error = 'Acesso negado. Seu perfil não possui permissão para este painel.';
            } else {
              $_SESSION['glpi_user_id']   = (int)$user['id'];
              $_SESSION['glpi_user_name'] = (string)$user['name'];
              $_SESSION['glpi_fullname']  = trim(($user['firstname'] ?? '').' '.($user['realname'] ?? ''));

              $goto = isset($_GET['redirect']) ? $_GET['redirect'] : 'index.php';
              header('Location: '.$goto);
              exit;
            }
          } else {
            $error = 'Senha inválida.';
          }
        }
      }
    } catch (Throwable $e) {
      $error = 'Falha na autenticação: '.h($e->getMessage());
    }
  }
}
?>
<!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login — Painel GLPI</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{background:#f6f7fb;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial}
  .login-card{max-width:440px;margin:10vh auto;background:#fff;border-radius:16px;box-shadow:0 10px 40px rgba(0,0,0,.08)}
  .login-card .card-body{padding:28px}
  .brand{font-weight:800;font-size:26px;letter-spacing:.2px}
</style>
</head>
<body>
<div class="login-card card border-0">
  <div class="card-body">
    <div class="brand mb-3">Painel GLPI</div>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>
    <form method="post" novalidate>
      <div class="mb-3">
        <label class="form-label">Usuário ou e-mail</label>
        <input type="text" name="login" class="form-control" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label">Senha</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <button class="btn btn-primary w-100" type="submit">Entrar</button>
    </form>
    <hr class="my-4">
    <small class="text-muted d-block">
      Perfis permitidos: Admin, Super-Admin, Supervisor, Technician.
    </small>
    <small class="text-muted d-block">
      Se sua conta usa LDAP/SSO e não tem senha local, faça login no GLPI e volte para o painel.
    </small>
  </div>
</div>
</body>
</html>
