<?php
// Fase 4 · Tarjetas de Apple Wallet y Google Wallet con PassNinja.
// La carga index.php si existe. No se abre directamente (lo bloquea .htaccess).
// Llaves en config.php (las pone Nava, nunca van en el código): passninja_clave (API key) y passninja_cuenta (Account ID).
// Sin llaves, todo queda apagado y la billetera dice «llega muy pronto».
//
// - pase_enlace($cid): cuando el cliente toca «Agregar a Apple/Google Wallet», crea su tarjeta (una por plataforma)
//   y devuelve la dirección para instalarla. Si ya existe, devuelve la misma.
// - pase_sincronizar($cid): la llama actualizar_pase() cada vez que el cliente gana o gasta puntos o monedas.
//   Usa PATCH: solo cambia estos datos; la imagen, colores y textos fijos siguen siendo los de la plantilla.
// Lo que se le envía a PassNinja: nombre del cliente, sus saldos, su nivel y el código del QR de caja. Nada más.
if (!defined('GAIA')) { http_response_code(404); exit; }

const PASE_URL = 'https://api.passninja.com/v1/passes';
function pase_plantillas() {
  return [
    'apple'  => cfg('passninja_apple', '<plantilla-apple>'),
    'google' => cfg('passninja_google', '<plantilla-google>'),
  ];
}

/** Los datos de la tarjeta, con los nombres de campo de cada plantilla. */
function pase_campos($cid, $plataforma) {
  $c = fila('SELECT id, nombre, codigo_amigo, secreto_pase FROM clientes WHERE id=?', [$cid]);
  if (!$c) throw new RuntimeException('cliente');
  $puntos = puntos_de($cid);
  $monedas = monedas_de($cid); // solo las vigentes (vencen a los 12 meses)
  $hist = historico($cid);
  $niv = nivel_de($hist);
  $sig = null;
  foreach (niveles() as $x) if ($x[1] > $hist) { $sig = $x; break; }
  $proximo = $sig ? 'Faltan ' . number_format($sig[1] - $hist, 0, ',', '.') . ' para ' . $sig[0] : 'Nivel máximo';
  // El mismo QR fijo que acepta la caja (cliente_por_texto: «GAIA:<código de amigo>:<secreto del pase>»).
  $codigo = 'GAIA:' . $c['codigo_amigo'] . ':' . $c['secreto_pase'];
  $campos = ['puntos' => $puntos, 'monedas' => $monedas, 'cliente' => mb_substr($c['nombre'], 0, 40), 'codigo' => $codigo];
  if ($plataforma === 'apple') {
    $campos['nivel'] = $niv[0];
    $campos['proximo_nivel'] = $proximo;
    $v = valor('SELECT MIN(vence) FROM lotes_puntos WHERE cliente_id=? AND vence > NOW() AND restante > 0', [$cid]);
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $campos['vencen'] = $v ? date('j', strtotime($v)) . ' ' . $meses[(int)date('n', strtotime($v)) - 1] . ' ' . date('Y', strtotime($v)) : '—';
  }
  return $campos;
}

/** Llamada a PassNinja. Devuelve [código HTTP, respuesta]. Tiempo corto: nunca debe frenar la caja. */
function pase_http($metodo, $url, $cuerpo) {
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => $metodo,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_HTTPHEADER => [
      'Content-Type: application/json',
      'X-API-KEY: ' . cfg('passninja_clave'),
      'X-ACCOUNT-ID: ' . cfg('passninja_cuenta'),
    ],
    CURLOPT_POSTFIELDS => json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
  ]);
  $r = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($r === false) throw new RuntimeException('sin respuesta de PassNinja: ' . $err);
  $j = json_decode($r, true);
  if ($code < 200 || $code >= 300) throw new RuntimeException('PassNinja ' . $code . ': ' . mb_substr(is_array($j) ? json_encode($j, JSON_UNESCAPED_UNICODE) : $r, 0, 200));
  return is_array($j) ? $j : [];
}

/** Apple (iPhone) o Google (el resto). El cliente lo elige con el botón; si no, se adivina por el celular. */
function pase_plataforma() {
  $p = strtolower((string)in_('plataforma'));
  if ($p === 'apple' || $p === 'google') return $p;
  return preg_match('/iPhone|iPad|iPod|Macintosh/i', $_SERVER['HTTP_USER_AGENT'] ?? '') ? 'apple' : 'google';
}

function pase_enlace($cid) {
  $pl = pase_plataforma();
  $ya = fila('SELECT * FROM pases WHERE cliente_id=? AND plataforma=?', [$cid, $pl]);
  if ($ya && $ya['url']) { pase_sincronizar($cid); return $ya['url']; }
  $tpl = pase_plantillas()[$pl];
  $j = pase_http('POST', PASE_URL, ['passTemplate' => $tpl, 'pass' => pase_campos($cid, $pl)]);
  $serial = (string)($j['serialNumber'] ?? $j['id'] ?? '');
  $url = (string)($j['urls']['landing'] ?? '');
  if ($serial === '' || !preg_match('#^https://#', $url)) throw new RuntimeException('PassNinja no devolvió la tarjeta');
  q('INSERT INTO pases (cliente_id, plataforma, plantilla, serial, url) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE plantilla=VALUES(plantilla), serial=VALUES(serial), url=VALUES(url), error=NULL, actualizado=NOW()',
    [$cid, $pl, $tpl, mb_substr($serial, 0, 120), mb_substr($url, 0, 255)]);
  return $url;
}

function pase_sincronizar($cid) {
  foreach (filas('SELECT * FROM pases WHERE cliente_id=?', [$cid]) as $p) {
    try {
      pase_http('PATCH', PASE_URL . '/' . rawurlencode($p['plantilla']) . '/' . rawurlencode($p['serial']), ['pass' => pase_campos($cid, $p['plataforma'])]);
      q('UPDATE pases SET actualizado=NOW(), error=NULL WHERE id=?', [$p['id']]);
    } catch (Throwable $e) {
      // Se anota y se sigue: el punto ya quedó sumado o descontado aunque la tarjeta no se actualice.
      q('UPDATE pases SET error=? WHERE id=?', [mb_substr($e->getMessage(), 0, 250), $p['id']]);
      error_log('GAIA pase ' . $p['plataforma'] . ' cliente ' . $cid . ': ' . $e->getMessage());
    }
  }
}
