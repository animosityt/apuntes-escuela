<?php
// Backend único: api.php?a=accion  (responde JSON)
session_start();
header('Content-Type: application/json; charset=utf-8');
const ADMIN_EMAIL = 'admin@escuela.local'; // quien se registre con este mail queda como administrador
try {
  $db = new PDO('mysql:host=localhost;dbname=apuntes_escuela;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false]);
} catch (Exception $e) { fail('No se pudo conectar a la base de datos', 500); }

function out($d) { echo json_encode($d); exit; }
function fail($m, $c = 400) { http_response_code($c); echo json_encode(['error' => $m]); exit; }
function q($sql, $p = []) { global $db; $s = $db->prepare($sql); $s->execute($p); return $s; }
function uid() { if (empty($_SESSION['u'])) fail('Iniciá sesión', 401); return (int)$_SESSION['u']['id']; }
function admin() { uid(); if ($_SESSION['u']['rol'] !== 'admin') fail('Solo administradores', 403); }
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$t = fn($k, $src = null) => trim(($src ?? $in)[$k] ?? '');
$a = $_GET['a'] ?? '';

switch ($a) {
case 'me': out(['u' => $_SESSION['u'] ?? null]);

case 'registro':
  $n = $t('nombre'); $ap = $t('apellido'); $c = $t('curso'); $e = strtolower($t('email')); $p = $in['password'] ?? '';
  if (!$n || !$ap || !$c || !$e || !$p) fail('Completá todos los campos');
  if (!filter_var($e, FILTER_VALIDATE_EMAIL)) fail('Email inválido');
  if (strlen($p) < 6) fail('La contraseña necesita al menos 6 caracteres');
  if (q('SELECT 1 FROM usuarios WHERE email=?', [$e])->fetch()) fail('Ese email ya está registrado');
  $rol = $e === ADMIN_EMAIL ? 'admin' : 'alumno';
  q('INSERT INTO usuarios(nombre,apellido,curso,email,password_hash,rol) VALUES(?,?,?,?,?,?)', [$n, $ap, $c, $e, password_hash($p, PASSWORD_DEFAULT), $rol]);
  $_SESSION['u'] = ['id' => $db->lastInsertId(), 'nombre' => $n, 'apellido' => $ap, 'curso' => $c, 'rol' => $rol];
  out(['u' => $_SESSION['u']]);

case 'login':
  $r = q('SELECT * FROM usuarios WHERE email=?', [strtolower($t('email'))])->fetch();
  if (!$r || !password_verify($in['password'] ?? '', $r['password_hash'])) fail('Email o contraseña incorrectos', 401);
  $_SESSION['u'] = ['id' => $r['id'], 'nombre' => $r['nombre'], 'apellido' => $r['apellido'], 'curso' => $r['curso'], 'rol' => $r['rol']];
  out(['u' => $_SESSION['u']]);

case 'logout': session_destroy(); out(['ok' => 1]);

case 'materias': out(q('SELECT id,nombre FROM materias ORDER BY nombre')->fetchAll());

case 'apuntes':
  $me = uid();
  out(q("SELECT a.id,a.titulo,a.descripcion,a.anio,a.archivo,a.enlace,a.materia_id,m.nombre materia,
    CONCAT(u.nombre,' ',u.apellido) autor,
    (SELECT COUNT(*) FROM votos WHERE apunte_id=a.id) votos,
    EXISTS(SELECT 1 FROM votos WHERE apunte_id=a.id AND usuario_id=?) votado
    FROM apuntes a JOIN materias m ON m.id=a.materia_id JOIN usuarios u ON u.id=a.usuario_id
    WHERE a.oculto=0 ORDER BY a.id DESC", [$me])->fetchAll());

case 'subir': // multipart/form-data
  $me = uid();
  $ti = $t('titulo', $_POST); $de = $t('descripcion', $_POST); $mat = (int)($_POST['materia_id'] ?? 0);
  $an = (int)($_POST['anio'] ?? 0); $en = $t('enlace', $_POST); $arch = null;
  if (!$ti || !$de || !$mat || $an < 1 || $an > 7) fail('Completá todos los campos');
  if (!empty($_FILES['archivo']['name'])) {
    $ext = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'])) fail('Solo PDF, JPG o PNG');
    if ($_FILES['archivo']['size'] > 8 * 1024 * 1024) fail('El archivo supera los 8 MB');
    $arch = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($_FILES['archivo']['tmp_name'], __DIR__ . '/uploads/' . $arch)) fail('No se pudo guardar el archivo', 500);
  } elseif (!preg_match('~^https?://~i', $en)) fail('Adjuntá un archivo o pegá un enlace que empiece con http');
  q('INSERT INTO apuntes(usuario_id,materia_id,titulo,descripcion,anio,archivo,enlace) VALUES(?,?,?,?,?,?,?)',
    [$me, $mat, $ti, $de, $an, $arch, $arch ? null : $en]);
  out(['ok' => 1]);

case 'votar':
  $me = uid(); $id = (int)($in['id'] ?? 0);
  if (!q('SELECT 1 FROM apuntes WHERE id=? AND oculto=0', [$id])->fetch()) fail('Apunte no disponible');
  if (q('INSERT IGNORE INTO votos(usuario_id,apunte_id) VALUES(?,?)', [$me, $id])->rowCount() === 0) fail('Ya votaste este apunte');
  out(['ok' => 1]);

case 'reportar':
  $me = uid(); $mo = $t('motivo');
  if (!$mo) fail('Indicá el motivo');
  if (q('INSERT IGNORE INTO reportes(apunte_id,usuario_id,motivo) VALUES(?,?,?)', [(int)$in['id'], $me, mb_substr($mo, 0, 200)])->rowCount() === 0) fail('Ya reportaste este apunte');
  out(['ok' => 1]);

case 'grupos':
  $me = uid();
  out(q("SELECT g.id,g.tema,g.fecha,TIME_FORMAT(g.hora,'%H:%i') hora,g.lugar,g.cupo,m.nombre materia,
    (SELECT COUNT(*) FROM inscripciones WHERE grupo_id=g.id) inscriptos,
    EXISTS(SELECT 1 FROM inscripciones WHERE grupo_id=g.id AND usuario_id=?) anotado
    FROM grupos g JOIN materias m ON m.id=g.materia_id
    WHERE TIMESTAMP(g.fecha,g.hora)>=NOW() ORDER BY g.fecha,g.hora", [$me])->fetchAll());

case 'crear_grupo':
  $me = uid(); $mat = (int)($in['materia_id'] ?? 0); $tema = $t('tema'); $f = $t('fecha'); $h = $t('hora'); $l = $t('lugar'); $cu = (int)($in['cupo'] ?? 0);
  if (!$mat || !$tema || !$f || !$h || !$l) fail('Completá todos los campos');
  if ($cu < 2 || $cu > 50) fail('El cupo mínimo es 2 personas');
  if (strtotime("$f $h") === false || strtotime("$f $h") < time()) fail('La fecha y hora no pueden estar en el pasado');
  q('INSERT INTO grupos(creador_id,materia_id,tema,fecha,hora,lugar,cupo) VALUES(?,?,?,?,?,?,?)', [$me, $mat, $tema, $f, $h, $l, $cu]);
  q('INSERT INTO inscripciones(grupo_id,usuario_id) VALUES(?,?)', [$db->lastInsertId(), $me]);
  out(['ok' => 1]);

case 'unirse':
  $me = uid(); $id = (int)($in['id'] ?? 0);
  $db->beginTransaction();
  $g = q('SELECT cupo FROM grupos WHERE id=? FOR UPDATE', [$id])->fetch();
  if (!$g) { $db->rollBack(); fail('El grupo no existe'); }
  if (q('SELECT COUNT(*) FROM inscripciones WHERE grupo_id=?', [$id])->fetchColumn() >= $g['cupo']) { $db->rollBack(); fail('El grupo ya no tiene lugares'); }
  if (q('INSERT IGNORE INTO inscripciones(grupo_id,usuario_id) VALUES(?,?)', [$id, $me])->rowCount() === 0) { $db->rollBack(); fail('Ya estás anotado'); }
  $db->commit(); out(['ok' => 1]);

case 'ranking':
  uid();
  out(q("SELECT u.nombre,u.apellido,u.curso,COUNT(DISTINCT a.id) apuntes,COUNT(v.usuario_id) votos,
    COUNT(DISTINCT a.id)+COUNT(v.usuario_id) puntos
    FROM usuarios u JOIN apuntes a ON a.usuario_id=u.id AND a.oculto=0
    LEFT JOIN votos v ON v.apunte_id=a.id
    GROUP BY u.id ORDER BY puntos DESC, votos DESC LIMIT 5")->fetchAll());

case 'perfil':
  $me = uid();
  out(['apuntes' => q("SELECT a.titulo,m.nombre materia,a.oculto,(SELECT COUNT(*) FROM votos WHERE apunte_id=a.id) votos
      FROM apuntes a JOIN materias m ON m.id=a.materia_id WHERE a.usuario_id=? ORDER BY a.id DESC", [$me])->fetchAll(),
    'grupos' => q("SELECT g.tema,g.fecha,TIME_FORMAT(g.hora,'%H:%i') hora,g.lugar,m.nombre materia
      FROM inscripciones i JOIN grupos g ON g.id=i.grupo_id JOIN materias m ON m.id=g.materia_id
      WHERE i.usuario_id=? ORDER BY g.fecha DESC", [$me])->fetchAll()]);

case 'admin_reportes':
  admin();
  out(q("SELECT r.id,r.motivo,a.id apunte_id,a.titulo,a.oculto,CONCAT(u.nombre,' ',u.apellido) reporta
    FROM reportes r JOIN apuntes a ON a.id=r.apunte_id JOIN usuarios u ON u.id=r.usuario_id ORDER BY r.id DESC")->fetchAll());

case 'admin_accion':
  admin(); $id = (int)($in['id'] ?? 0); $ac = $in['accion'] ?? '';
  if ($ac === 'ocultar') q('UPDATE apuntes SET oculto=1-oculto WHERE id=?', [$id]);
  elseif ($ac === 'eliminar') {
    $f = q('SELECT archivo FROM apuntes WHERE id=?', [$id])->fetchColumn();
    if ($f) @unlink(__DIR__ . '/uploads/' . $f);
    q('DELETE FROM apuntes WHERE id=?', [$id]);
  } elseif ($ac === 'descartar') q('DELETE FROM reportes WHERE id=?', [$id]);
  else fail('Acción inválida');
  out(['ok' => 1]);

default: fail('Acción desconocida', 404);
}
