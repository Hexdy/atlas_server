<?php
/* =====================================================================
   conexion.php -> EL 3ER ARCHIVO (v0.1): conexion a la bd + el token de sesion
   login.php y componentes.php lo traen con require_once, asi no se repite el codigo.

   EL TOKEN: es una lista de 4 valores separados por punto, guardada en la cookie "atlas_token"
        cedula . rol . vence . firma
     - vence = hasta cuando sirve (segundos desde 1970). Una sesion dura 1 dia
       y el js la renueva cada minuto mientras la pagina esta abierta
     - firma = una huella calculada con la frase secreta + la contraseña ENCRIPTADA de la bd.
       Asi el token NO lleva la clave, pero igual sirve pa comprobar q la cedula existe y q la
       contraseña no cambio. Si alguien toca algun valor la firma ya no coincide.

   !!!!! NO BORRAR NI CAMBIARLE EL NOMBRE !!!!!
   OJO: la clave y el nombre de la bd se cambian ACA y en ningun otro lado
   ===================================================================== */

// ------- 1) datos de la bd ------------------------------------------
$srv  = 'localhost';          // el mysql esta en el mismo server q el iis
$user = 'web_lector';         // SOLO LECTURA. no poner tecnico ni admin aca (xq? xq no)
$pass = 'CAMBIAR_lector';     // TODO: cambiar esto dsp de importar el sql!!
$bd   = 'atlas';

// frase pa firmar el token. Larga y rara. CAMBIARLA!! y no mostrarla a nadie
$clave_secreta = 'CAMBIAR_esta_frase_secreta';

// cuanto dura una sesion: 1 dia, en segundos (60 * 60 * 24)
define('VIDA_TOKEN', 86400);

// php 8.1+ tira una excepcion si falla la conx. Con esto devuelve false y el if de cada php funciona
mysqli_report(MYSQLI_REPORT_OFF);

$con = mysqli_connect($srv, $user, $pass, $bd);
if ($con) {
    mysqli_set_charset($con, 'utf8mb4');   // NO BORRAR!! sin esto los acentos y la Ω salen como jeroglificos
}
// si $con es false NO se corta aca: cada php avisa a su manera

// ------- 2) funcioncita pa escapar texto (NOBORRAR, se usa en todos lados) ----
function h($t) {
    return htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
}

// ------- 3) crear el token (se llama al hacer login y al renovar) ------
function crear_token($cedula, $rol, $hash_clave) {
    global $clave_secreta;
    $vence = time() + VIDA_TOKEN;
    $datos = $cedula . '.' . $rol . '.' . $vence;
    $firma = hash_hmac('sha256', $datos, $clave_secreta . $hash_clave);
    return $datos . '.' . $firma;
}

// ------- 4) guardar el token en la cookie -----------------------------
function guardar_token($token) {
    // en IIS $_SERVER['HTTPS'] vale "off" cuando es http, por eso no alcanza con isset()
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie('atlas_token', $token, [
        'expires'  => time() + VIDA_TOKEN,
        'path'     => '/',
        'httponly' => false,     // a proposito: el js la lee pa revisar la fecha. Por eso el token no lleva la clave
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
}

// ------- 5) borrar la cookie (al salir) ---------------------------------
function borrar_token() {
    setcookie('atlas_token', '', ['expires' => time() - 3600, 'path' => '/']);
}

// ------- 6) revisar el token de la cookie -------------------------------
// devuelve los datos del usuario si el token es bueno, o false si no.
// OJO: el array trae contrasena_hash (se usa pa renovar), NUNCA mandarlo al navegador
function usuario_del_token($con) {
    global $clave_secreta;

    if (!$con || !isset($_COOKIE['atlas_token'])) {
        return false;
    }

    // 6.1) tiene q tener los 4 valores
    $partes = explode('.', $_COOKIE['atlas_token']);
    if (count($partes) !== 4) {
        return false;
    }
    $cedula = $partes[0];
    $rol    = $partes[1];
    $vence  = $partes[2];
    $firma  = $partes[3];

    // 6.2) la fecha: tiene q ser un numero y no estar vencido
    if (!ctype_digit($vence) || (int) $vence < time()) {
        return false;
    }

    // 6.3) la cedula tiene q tener forma de cedula (y asi no mandamos cualquier cosa a la bd)
    if (!preg_match('/^[0-9]{7,8}$/', $cedula)) {
        return false;
    }

    // 6.4) la cedula tiene q existir en la bd
    $stmt = mysqli_prepare($con, 'SELECT cedula, nombre, apellido, rol, contrasena_hash FROM usuarios WHERE cedula = ?');
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 's', $cedula);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_bind_result($stmt, $u_cedula, $u_nombre, $u_apellido, $u_rol, $u_hash);
    $existe = mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    if (!$existe) {
        return false;
    }

    // 6.5) la firma: se vuelve a calcular con la contraseña encriptada de la bd y tiene q dar igual
    $esperada = hash_hmac('sha256', $cedula . '.' . $rol . '.' . $vence, $clave_secreta . $u_hash);
    if (!hash_equals($esperada, $firma)) {
        return false;
    }

    // 6.6) el rol del token tiene q ser el mismo q el de la bd
    if ($rol !== $u_rol) {
        return false;
    }

    return array(
        'cedula'          => $u_cedula,
        'nombre'          => $u_nombre,
        'apellido'        => $u_apellido,
        'rol'             => $u_rol,
        'contrasena_hash' => $u_hash,
    );
}
