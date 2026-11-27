<?php
/* =====================================================================
   login.php -> la vista y la logica del login (v0.1)

   hace 5 cosas segun ?accion=
     vista      (GET)  -> devuelve el html del formulario de login (es fijo, no cambia)
     verificar  (GET)  -> dice si el token de la cookie es valido
     entrar     (POST) -> login: recibe cedula + password, si estan bien guarda el token en la cookie
     renovar    (POST) -> si el token sigue siendo valido, lo cambia por uno nuevo de 1 dia
     salir      (POST) -> borra la cookie del token
   todo responde json { ok, mensaje } menos "vista", q responde html

   - la conexion y las funciones del token vienen de conexion.php (el 3er archivo)
   - la clave se compara con password_verify() contra la contraseña encriptada de la bd
   !!!!! NO BORRAR NI CAMBIARLE EL NOMBRE !!!!!  el js lo llama asi (js/script.js)
   ===================================================================== */

require_once __DIR__ . '/conexion.php';   // NO BORRAR: de ahi salen $con y las funciones del token

$accion = isset($_GET['accion']) ? $_GET['accion'] : '';

// ===== A) la vista del login (html fijo) =====
if ($accion == 'vista') {
    header('Content-Type: text/html; charset=utf-8');
    ?>
<section class="vista-login">
  <form id="form-login" class="login-caja">
    <h1>Atlas de Componentes</h1>
    <label>Cédula (sin puntos ni guion)
      <input type="text" name="cedula" inputmode="numeric" autocomplete="username" required>
    </label>
    <label>Contraseña
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button type="submit">Ingresar</button>
    <p id="login-msg" class="login-msg"></p>
  </form>
</section>
<?php
    exit;   // este exit evita q siga y mande json atras del html, no sacar
}

// de aca para abajo todo responde json
header('Content-Type: application/json; charset=utf-8');

if (!$con) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'mensaje' => 'no hay conx con la bd :(']);
    exit;
}

// ===== B) verificar el token =====
if ($accion == 'verificar') {
    $u = usuario_del_token($con);
    if ($u) {
        echo json_encode(['ok' => true, 'mensaje' => 'token valido']);
    } else {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'token invalido o vencido']);
    }
    mysqli_close($con);
    exit;
}

// las 3 de abajo cambian cosas, asi q solo se aceptan por POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'mensaje' => 'metodo no permitido']);
    mysqli_close($con);
    exit;
}

// ===== C) renovar el token (el js lo llama cada minuto mientras la pagina esta abierta) =====
if ($accion == 'renovar') {
    $u = usuario_del_token($con);
    if (!$u) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'token invalido o vencido']);
    } else {
        // token nuevo con 1 dia mas desde ahora
        guardar_token(crear_token($u['cedula'], $u['rol'], $u['contrasena_hash']));
        echo json_encode(['ok' => true, 'mensaje' => 'token renovado']);
    }
    mysqli_close($con);
    exit;
}

// ===== D) salir =====
if ($accion == 'salir') {
    borrar_token();
    echo json_encode(['ok' => true, 'mensaje' => 'sesion cerrada']);
    mysqli_close($con);
    exit;
}

// ===== E) entrar (login) =====
if ($accion == 'entrar') {
    $cedula = isset($_POST['cedula']) ? trim($_POST['cedula']) : '';
    $passw  = isset($_POST['password']) ? $_POST['password'] : '';

    if ($cedula === '' || $passw === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'faltan datos']);
        mysqli_close($con);
        exit;
    }
    // la cedula son 7 u 8 numeros (tmb la valida el html, pero el server no se fia)
    if (!preg_match('/^[0-9]{7,8}$/', $cedula)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'la cedula son 7 u 8 numeros, sin puntos ni guion']);
        mysqli_close($con);
        exit;
    }

    // consulta parametrizada: el ? se rellena con la cedula, nadie mete sql x aca. DONT DELETE
    $stmt = mysqli_prepare($con, 'SELECT cedula, rol, contrasena_hash FROM usuarios WHERE cedula = ?');
    if (!$stmt) {
        error_log('login.php: no se pudo preparar la consulta');   // el error real va al log, no al cliente
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'error interno']);
        mysqli_close($con);
        exit;
    }
    mysqli_stmt_bind_param($stmt, 's', $cedula);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_bind_result($stmt, $u_cedula, $u_rol, $u_hash);
    $existe = mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($con);

    // no decimos si fallo la cedula o la clave: el mismo mensaje pa los 2 casos
    if (!$existe || !password_verify($passw, $u_hash)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'cedula o contraseña incorrectas']);
        exit;
    }

    // todo ok: se crea el token y se guarda en la cookie
    guardar_token(crear_token($u_cedula, $u_rol, $u_hash));
    echo json_encode(['ok' => true, 'mensaje' => 'bienvenido']);
    exit;
}

// ===== F) cualquier otra cosa =====
http_response_code(400);
echo json_encode(['ok' => false, 'mensaje' => 'accion invalida']);
mysqli_close($con);
