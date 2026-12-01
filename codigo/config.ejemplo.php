<?php
// Copia este archivo como config.php y llena los datos de la base de datos creada en hPanel.
return [
  'db_host'    => 'localhost',
  'db_nombre'  => 'u000000000_gaia',
  'db_usuario' => 'u000000000_gaia',
  'db_clave'   => 'CAMBIAR',
  // Frase secreta larga y aleatoria (firma los QR). No se comparte con nadie.
  'secreto'    => 'CAMBIAR-POR-64-CARACTERES-ALEATORIOS',
  // Clave de un solo uso para correr instalar.php. Después de instalar, borra instalar.php.
  'clave_instalacion' => 'CAMBIAR',
  'https'      => true,
  // Fase 4 (PassNinja). Vacío = pases apagados.
  'passninja_clave' => '',
  'passninja_cuenta' => '',
  'passninja_tipo' => '',
];
