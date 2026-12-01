<?php
// Extracto de api/index.php de la red de Puntos GAIA: la puerta por la que un menú conectado avisa que un pedido quedó pagado.
// Funciones de ayuda (q, fila, valor, in_, responder, registrar_compra…) viven en lib.php.

// Servidor de la billetera y el panel GAIA. Una sola puerta: /api/?a=<acción>
define('GAIA', 1);
if (!is_file(__DIR__ . '/config.php')) { http_response_code(503); echo 'Falta config.php'; exit; }
$CONFIG = require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';
if (is_file(__DIR__ . '/pase.php')) require __DIR__ . '/pase.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$a = preg_replace('/[^a-z_]/', '', (string)($_GET['a'] ?? ''));
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
// Toda acción que cambia algo exige POST con JSON y la cabecera X-GAIA (frena envíos desde otros sitios).
if ($metodo === 'POST') {
  if (($_SERVER['HTTP_X_GAIA'] ?? '') !== '1' || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) error_('Solicitud no válida', 400);
}
function exigir_post() { global $metodo; if ($metodo !== 'POST') error_('Método no permitido', 405); }

try {
  if ($a === 'pedido_pagado') pedido_pagado();
  if ($a === 'pedido_anulado') pedido_anulado();
  if ($a === 'resena' || $a === 'cumpleanos' || $a === 'referido') accion_conectada($a);
  if (strpos($a, 'p_') === 0) panel($a); else cliente($a);
} catch (Throwable $e) {
  if (db()->inTransaction()) db()->rollBack();
  error_log('GAIA API: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
  error_('Algo salió mal en el servidor. Intenta de nuevo.', 500);


// =====================================================================
// CONEXIÓN DE UN MENÚ / APP DEL NEGOCIO: suma puntos cuando un pedido queda pagado.
// POST JSON { "negocio": "henjus", "clave": "<código de conexión>", "pedido": "123", "valor": 45000, "cliente": "3001234567" o el texto del QR GAIA }
// =====================================================================
function negocio_conectado() {
  exigir_post(); freno_ip();
  $neg = (string)in_('negocio');
  $h = valor("SELECT valor FROM ajustes WHERE clave=?", ['conexion_' . $neg]);
  if (!$h || !password_verify((string)in_('clave'), $h)) { anotar_fallo_ip(); error_('Código de conexión no válido.', 401); }
  return $neg;
}
function pedido_pagado() {
  $neg = negocio_conectado();
  if (valor('SELECT estado FROM negocios WHERE id=?', [$neg]) !== 'activo') error_('El negocio no está activo en GAIA.');
  $ped = mb_substr(trim((string)in_('pedido')), 0, 60); $v = entero('valor');
  if ($ped === '') error_('Falta el número de pedido.');
  if ($v < 1000 || $v > 5000000) error_('Valor no válido.');
  list($c, $err) = cliente_por_texto(in_('cliente'));
  $cel = solo_digitos(in_('cliente'));
  if (!$c && preg_match('/^3\d{9}$/', $cel)) {
    // Aún no tiene cuenta: se guardan los puntos y se entregan cuando la cree con ese celular.
    if (valor('SELECT 1 FROM puntos_pendientes WHERE negocio_id=? AND pedido=?', [$neg, $ped])) responder(['ok' => true, 'repetido' => true, 'mensaje' => 'Ese pedido ya estaba guardado.']);
    $R = reglas(); $pts = min((int)$R['tope'], intdiv($v, 1000) * (int)$R['porMil']);
    q('INSERT INTO puntos_pendientes (celular, negocio_id, pedido, valor, puntos) VALUES (?,?,?,?,?)', [$cel, $neg, $ped, $v, $pts]);
    responder(['ok' => true, 'pendiente' => true, 'puntos' => $pts, 'mensaje' => 'Ese celular aún no tiene cuenta GAIA: los ' . $pts . ' puntos quedan guardados para cuando la cree.']);
  }
  if (!$c) error_($err, 404);
  try { q('INSERT INTO pedidos_conectados (negocio_id, pedido, cliente_id, valor) VALUES (?,?,?,?)', [$neg, $ped, $c['id'], $v]); }
  catch (PDOException $e) { responder(['ok' => true, 'repetido' => true, 'mensaje' => 'Ese pedido ya había sumado puntos.']); }
  $r = registrar_compra($c, $neg, $v, null, 'Pedido ' . $ped . ' pagado: ' . cop($v));
  q('UPDATE pedidos_conectados SET puntos=?, lote_id=? WHERE negocio_id=? AND pedido=?', [(int)$r['puntos'], $r['lote'], $neg, $ped]);
  actualizar_pase($c['id']);
  responder(['ok' => true, 'puntos' => $r['puntos'], 'mensaje' => $r['mensaje']]);
}
