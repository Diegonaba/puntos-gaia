# Puntos GAIA · billetera de fidelización compartida entre negocios

**En vivo:** [gaiastudio.com.co/billetera](https://gaiastudio.com.co/billetera/) · Hecho por [GAIA Studio](https://gaiastudio.com.co) (Santa Marta, Colombia)

> Repositorio vitrina. El servidor real es privado; aquí hay capturas, la arquitectura y fragmentos
> seleccionados. Las llaves viven en un `config.php` que nunca se sube (ver `codigo/config.ejemplo.php`).
> Las capturas de los paneles usan datos de ejemplo: los negocios, clientes y cifras son inventados.

<p>
  <img src="capturas/billetera.png" width="260" alt="Billetera GAIA: entrar con celular y PIN">
</p>

## El problema

Un restaurante pequeño no puede pagar su propio programa de puntos, ni tiene cómo hacer que el cliente
vuelva si se le olvida la tarjeta de sellos. Y el cliente no quiere una app por cada negocio.

## La solución

Una sola cuenta (celular + PIN) que suma puntos en **todos** los negocios conectados a la red GAIA:

- **Billetera web** para el cliente: saldo de puntos y monedas, nivel (Bronce, Plata, Oro), historial,
  código QR para pagar en caja y premios.
- **Tarjeta en Apple Wallet y Google Wallet** (PassNinja) que se actualiza sola cada vez que el
  cliente gana o gasta puntos.
- **Panel del negocio**: escanear el QR del cliente, sumar una compra, canjear premios, ver sus clientes.
- **Panel del dueño de la red**: negocios, reglas de puntos, códigos de conexión y reportes.
- **API para menús conectados**: el menú de un negocio (por ejemplo [Henju's](https://github.com/Diegonaba/henjus-caso))
  avisa cuando un pedido queda pagado o se anula, o cuando el cliente deja una reseña, cumple años o
  invita a un amigo.

<p>
  <img src="capturas/panel-red.png" width="780" alt="Panel del dueño de la red: resumen de puntos, gráfica semanal y negocios (datos de ejemplo)">
  <img src="capturas/panel-negocios.png" width="780" alt="Panel del negocio: atender a un cliente en caja, sumar y canjear puntos (datos de ejemplo)">
</p>

## Reglas que cuida el servidor

- Un pedido suma una sola vez (`409` si se repite) y si se anula se descuentan sus puntos, sin dejar
  nunca el saldo en negativo.
- Si el celular aún no tiene cuenta, los puntos quedan **pendientes** 90 días y se entregan al crearla.
- Los puntos vencen a los 12 meses, por lotes (al canjear, se gasta primero lo que vence antes).
- Referidos: puntos a los dos en el primer pedido pagado, no vale el mismo celular, máximo 10 por mes.
- Seguridad: cada negocio tiene un código de conexión guardado con `password_hash`; todo `POST` exige
  JSON y la cabecera `X-GAIA`; freno por IP ante intentos fallidos; PIN bloqueado 15 minutos tras 5
  errores; el QR del cliente se firma con HMAC-SHA256.

## Arquitectura

```mermaid
flowchart LR
  C["Cliente<br/>billetera web"] -- "celular + PIN" --> API
  N["Panel del negocio<br/>caja / QR"] --> API
  R["Panel de la red<br/>dueño de GAIA"] --> API
  M["Menús conectados<br/>(Henju's: Supabase Edge Function)"] -- "pedido_pagado · pedido_anulado<br/>resena · cumpleanos · referido" --> API
  API["API PHP<br/>gaiastudio.com.co/api"] --> DB[("MySQL / MariaDB<br/>lotes de puntos, movimientos,<br/>pendientes, pases")]
  API -- "crear / PATCH del pase" --> PN["PassNinja"]
  PN --> AW["Apple Wallet"]
  PN --> GW["Google Wallet"]
```

## Código seleccionado

| Archivo | Qué muestra |
|---|---|
| [`codigo/api-extracto.php`](codigo/api-extracto.php) | La puerta única de la API y cómo un menú conectado suma puntos por un pedido pagado. |
| [`codigo/pase.php`](codigo/pase.php) | Tarjetas de Apple/Google Wallet con PassNinja: crear el pase y sincronizar el saldo. |
| [`codigo/esquema.sql`](codigo/esquema.sql) | El esquema de la base: negocios, clientes, lotes de puntos, movimientos, pases. |
| [`codigo/config.ejemplo.php`](codigo/config.ejemplo.php) | Las llaves que necesita (vacías): base de datos, secreto de firma y PassNinja. |

## Tecnologías

`PHP 8` · `MySQL/MariaDB` · `PassNinja` · `Apple Wallet` · `Google Wallet` · `HTML/CSS/JS` · `Hostinger`

---

**English summary:** GAIA Points is a shared loyalty wallet for small businesses: one account (phone +
PIN) earns points across every connected merchant. It includes a customer web wallet, Apple/Google
Wallet passes through PassNinja that update on every balance change, a merchant panel, a network-owner
panel, and a PHP API that connected ordering apps call when an order is paid or voided. Live at
[gaiastudio.com.co/billetera](https://gaiastudio.com.co/billetera/).
