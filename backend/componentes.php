<?php
/* =====================================================================
   componentes.php  ->  la vista y los datos del catalogo (v0.1)

   solo responde si hay un token valido en la cookie (si no, 401 y el js muestra el login)
   hace 3 cosas segun lo q le pidan x la url (?accion=...):
     ?accion=vista               -> el html de la vista del catalogo (header con nombre y rol, lista, central y footer)
     ?accion=lista               -> un json con id, nombre y categoria de cada componente
     ?accion=componente&id=N     -> el bloque html (flexbox) del componente N

   !!!!! NO BORRAR NI CAMBIARLE EL NOMBRE !!!!!  el js lo llama asi (js/script.js)
   ===================================================================== */

// ------- 1) conexion + token (vienen del 3er archivo) -------------
require_once __DIR__ . '/conexion.php';   // NO BORRAR: de ahi salen $con, h() y usuario_del_token()

if (!$con) {
    http_response_code(500);
    echo 'no hay conx con la bd :(';   // no mostrar el error real, filtra datos
    exit;
}

// ------- 2) solo pasa quien tiene un token valido --------------------
$u = usuario_del_token($con);   // false si no hay token, esta vencido o no coincide
if (!$u) {
    http_response_code(401);    // el js ve este 401 y muestra el login
    echo 'sin sesion';
    mysqli_close($con);
    exit;
}

// ------- 3) q me piden? -----------------------------------------------
$accion = isset($_GET['accion']) ? $_GET['accion'] : '';

// ===== A) la vista del catalogo (html). El nombre y el rol salen del token ya verificado =====
if ($accion == 'vista') {
    header('Content-Type: text/html; charset=utf-8');
    $quien = h($u['nombre'] . ' ' . $u['apellido']);
    $rol   = h(ucfirst($u['rol']));   // ucfirst = primera letra en mayuscula
    ?>
<header class="cabecera">
  <!-- el logo es un boton: muestra u oculta la lista (se nota en el celu) -->
  <button id="btn-logo" class="logo" type="button" title="Mostrar u ocultar la lista">
    <img src="data/logos/logo.svg" alt="Logo temporal" width="36" height="36"> <!-- logo provisorio -->
    <span>Atlas de Componentes</span>
  </button>
  <div class="usuario">
    <span><?php echo $quien; ?> · <?php echo $rol; ?></span>
    <button id="btn-salir" type="button">Salir</button>
  </div>
</header>

<main class="contenido">
  <!-- NO BORRAR #lista ni #central: el js los busca x id y mete ahi lo q pide a este php -->
  <nav id="lista" class="lista">Cargando lista...</nav>
  <div id="central" class="central"></div>
</main>

<footer class="pie">
  <p>Atlas de Componentes v0.1 (alpha) · Lorem ipsum dolor sit amet · contacto@lorem-ipsum.example · +598 000 000 00</p>
  <p>© 2026 Lorem Ipsum</p>
</footer>
<?php
    mysqli_close($con);
    exit;   // este exit evita q siga y mande otra cosa atras del html, no sacar
}

// ===== B) la lista (pal menu de la izquierda) =====
if ($accion == 'lista') {
    header('Content-Type: application/json; charset=utf-8');
    $res = mysqli_query($con, 'SELECT id, nombre, categoria FROM componentes ORDER BY categoria, nombre');
    $filas = array();
    while ($fila = mysqli_fetch_assoc($res)) {
        $filas[] = $fila;
    }
    echo json_encode($filas);
    mysqli_close($con);
    exit;   // ojo: este exit evita q siga y mande el error de abajo, no sacar
}

// ===== C) un componente armado =====
if ($accion == 'componente') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;   // (int) = nadie me mete sql x aca. DONT DELETE
    $res = mysqli_query($con, "SELECT * FROM componentes WHERE id = $id");
    $c = mysqli_fetch_assoc($res);
    if (!$c) {
        http_response_code(404);
        echo '<p>No existe ese componente.</p>';
        exit;
    }

    // los tamaños (flex) vienen de la bd: asi el tecnico los cambia y la pagina
    // se acomoda sola sin tocar css ni php. SE VALIDAN xq van directo al style
    $patron = '/^[0-9]+ [0-9]+ ([0-9]+(px|%|rem|em)|auto)$/';   // formato: grow shrink basis
    $f_simbolo = preg_match($patron, $c['flex_simbolo']) ? $c['flex_simbolo'] : '0 0 240px';
    $f_info    = preg_match($patron, $c['flex_info'])    ? $c['flex_info']    : '1 1 300px';
    $f_placa   = preg_match($patron, $c['flex_placa'])   ? $c['flex_placa']   : '2 1 420px';
    $color     = preg_match('/^#[0-9a-fA-F]{6}$/', $c['color']) ? $c['color'] : '#d4af37';

    // basename() x si alguien pone ../ en la bd, no sacar
    $simbolo = basename($c['simbolo']);
    $placa   = basename($c['placa_img']);

    // la zona resaltada sobre la placa (en %). number_format pa q siempre use punto
    $zona = 'left:'   . number_format((float) $c['placa_x'], 2, '.', '') . '%;'
          . 'top:'    . number_format((float) $c['placa_y'], 2, '.', '') . '%;'
          . 'width:'  . number_format((float) $c['placa_w'], 2, '.', '') . '%;'
          . 'height:' . number_format((float) $c['placa_h'], 2, '.', '') . '%';

    header('Content-Type: text/html; charset=utf-8');

    // --- armo el html. 3 bloques: simbolo | info | placa --- (NO CAMBIAR las clases, el css las usa)
    echo '<article class="componente" style="border-color:' . $color . '">';

    echo '<section class="bloque b-simbolo" style="flex:' . $f_simbolo . '">';
    echo '<span class="etiqueta">' . h($c['categoria']) . '</span>';
    echo '<h2>' . h($c['nombre']) . '</h2>';
    echo '<img class="simbolo" src="data/simbolos/' . h($simbolo) . '" alt="Simbolo de ' . h($c['nombre']) . '">';
    echo '</section>';

    echo '<section class="bloque b-info" style="flex:' . $f_info . '">';
    echo '<h3>Qué es</h3><p>' . h($c['descripcion']) . '</p>';
    echo '<h3>Cómo se comporta</h3><p>' . h($c['comportamiento']) . '</p>';
    echo '</section>';

    echo '<section class="bloque b-placa" style="flex:' . $f_placa . '">';
    echo '<h3>Dónde está en la placa</h3>';
    echo '<div class="placa"><img src="data/placas/' . h($placa) . '" alt="Motherboard">';
    echo '<span class="zona" style="' . $zona . '"></span></div>';
    echo '<p>' . h($c['placa_nota']) . '</p>';
    echo '</section>';

    echo '</article>';
    mysqli_close($con);
    exit;
}

// ===== D) cualquier otra cosa =====
http_response_code(400);
echo 'accion invalida';   // si llegaste aca x el navegador, te faltó el ?accion=
mysqli_close($con);
