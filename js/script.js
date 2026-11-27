// =====================================================================
// script.js (v0.1)
// El index.html solo trae un <div id="app">. Este archivo decide que se muestra adentro:
//   - si hay un token valido en la cookie -> el catalogo (lo arma componentes.php)
//   - si no                               -> el login (lo arma login.php)
// NO BORRAR las rutas de abajo: si le cambian el nombre a un php hay q tocarlas aca tmb
// =====================================================================
var LOGIN = 'backend/login.php';
var COMPONENTES = 'backend/componentes.php';

var app = document.getElementById('app');   // NO BORRAR (id del index.html)
var temporizador = null;                    // el reloj q renueva el token cada minuto


// ---------------------------------------------------------------------
// 1) TOKEN (la cookie "atlas_token")
// ---------------------------------------------------------------------

// busca la cookie atlas_token y devuelve su valor ('' si no existe)
function leerToken() {
  var cookies = document.cookie.split('; ');
  for (var i = 0; i < cookies.length; i++) {
    var par = cookies[i].split('=');
    if (par[0] === 'atlas_token') {
      return par[1];
    }
  }
  return '';
}

// revision RAPIDA (solo en el navegador). El token es una lista de 4 valores separados por punto:
//   cedula . rol . vence . firma     (vence = segundos desde 1970)
// aca solo miramos q tenga los 4 valores y q no este vencido.
// La revision de verdad (cedula, contraseña encriptada y firma) la hace login.php
function tokenParecePosible() {
  var token = leerToken();
  if (token === '') {
    return false;
  }
  var partes = token.split('.');
  if (partes.length !== 4) {
    return false;
  }
  var vence = Number(partes[2]);
  var ahora = Math.floor(Date.now() / 1000);   // la hora de ahora, en segundos
  return vence > ahora;
}


// ---------------------------------------------------------------------
// 2) PEDIR COSAS AL PHP (una sola funcion, se usa en todos lados)
// ---------------------------------------------------------------------

// devuelve { ok, estado, texto }:  ok = salio bien, estado = codigo (200, 401...), texto = lo q respondio el php
// si no hay conexion devuelve estado 0
async function pedir(url, metodo, datos) {
  var opciones = { method: metodo || 'GET' };
  if (datos) {
    opciones.body = datos;
  }
  try {
    var respuesta = await fetch(url, opciones);
    var texto = await respuesta.text();
    return { ok: respuesta.ok, estado: respuesta.status, texto: texto };
  } catch (error) {
    console.error(error);
    return { ok: false, estado: 0, texto: '' };
  }
}


// ---------------------------------------------------------------------
// 3) ARRANQUE: login o catalogo? (NO BORRAR iniciar() ni la llamada del final)
// ---------------------------------------------------------------------
async function iniciar() {
  if (tokenParecePosible()) {
    var respuesta = await pedir(LOGIN + '?accion=verificar');
    if (respuesta.ok) {
      mostrarCatalogo();
      return;
    }
  }
  mostrarLogin();
}


// ---------------------------------------------------------------------
// 4) LOGIN
// ---------------------------------------------------------------------
async function mostrarLogin() {
  detenerRenovacion();
  var respuesta = await pedir(LOGIN + '?accion=vista');
  if (!respuesta.ok) {
    app.textContent = 'No se pudo cargar el login :(';
    return;
  }
  app.innerHTML = respuesta.texto;   // el html lo arma nuestro php
  document.getElementById('form-login').addEventListener('submit', enviarLogin);
}

async function enviarLogin(evento) {
  evento.preventDefault();   // sin esto el formulario recarga la pagina
  var formulario = document.getElementById('form-login');
  var mensaje = document.getElementById('login-msg');
  mensaje.textContent = '';

  var respuesta = await pedir(LOGIN + '?accion=entrar', 'POST', new FormData(formulario));
  if (respuesta.estado === 0) {
    mensaje.textContent = 'No se pudo conectar :(';
    return;
  }
  var datos = JSON.parse(respuesta.texto);   // login.php responde { ok, mensaje }
  if (datos.ok) {
    mostrarCatalogo();   // el php ya guardo el token en la cookie
  } else {
    mensaje.textContent = datos.mensaje;
  }
}


// ---------------------------------------------------------------------
// 5) CATALOGO
// ---------------------------------------------------------------------
async function mostrarCatalogo() {
  var respuesta = await pedir(COMPONENTES + '?accion=vista');
  if (respuesta.estado === 401) {   // el token no sirvio: al login
    mostrarLogin();
    return;
  }
  if (!respuesta.ok) {
    app.textContent = 'No se pudo cargar el catalogo :(';
    return;
  }
  app.innerHTML = respuesta.texto;   // ya trae el nombre y el rol de la persona

  // botones del header
  document.getElementById('btn-logo').addEventListener('click', alternarLista);
  document.getElementById('btn-salir').addEventListener('click', salir);

  // en el celu la lista arranca cerrada (se abre tocando el logo)
  if (esCelu()) {
    document.getElementById('lista').classList.add('cerrada');
  }

  await cargarLista();
  empezarRenovacion();
}

// true si la pantalla es de celu o tablet chica (mismo numero q el @media del css)
function esCelu() {
  return window.innerWidth <= 769;
}

// el logo muestra u oculta la lista
function alternarLista() {
  document.getElementById('lista').classList.toggle('cerrada');
}

// pide la lista de componentes y arma un boton por cada uno
async function cargarLista() {
  var lista = document.getElementById('lista');
  var respuesta = await pedir(COMPONENTES + '?accion=lista');
  if (respuesta.estado === 401) {
    mostrarLogin();
    return;
  }
  if (!respuesta.ok) {
    lista.textContent = 'No cargo la lista :(';
    return;
  }

  var componentes = JSON.parse(respuesta.texto);
  lista.textContent = '';
  var categoriaAnterior = '';

  for (var i = 0; i < componentes.length; i++) {
    var c = componentes[i];

    // un titulo cada vez q cambia la categoria
    if (c.categoria !== categoriaAnterior) {
      var titulo = document.createElement('span');
      titulo.className = 'grupo';
      titulo.textContent = c.categoria;
      lista.appendChild(titulo);
      categoriaAnterior = c.categoria;
    }

    var boton = document.createElement('button');
    boton.className = 'item';
    boton.textContent = c.nombre;
    boton.setAttribute('data-id', c.id);   // guardo el id en el boton
    boton.addEventListener('click', clickEnComponente);
    lista.appendChild(boton);
  }

  // muestro el primero pa q no quede vacio
  if (componentes.length > 0) {
    mostrarComponente(componentes[0].id);
  }
}

// se ejecuta al tocar un boton de la lista
function clickEnComponente(evento) {
  var id = evento.target.getAttribute('data-id');   // el id q guardamos arriba
  mostrarComponente(id);
  if (esCelu()) {
    document.getElementById('lista').classList.add('cerrada');   // en el celu la lista se cierra al elegir
  }
}

// pide el bloque html de UN componente (ya viene armado con sus flex desde la bd)
async function mostrarComponente(id) {
  var respuesta = await pedir(COMPONENTES + '?accion=componente&id=' + id);
  if (respuesta.estado === 401) {
    mostrarLogin();
    return;
  }
  var central = document.getElementById('central');
  if (!respuesta.ok) {
    central.textContent = 'No se pudo cargar el componente :(';
    return;
  }
  central.innerHTML = respuesta.texto;   // innerHTML ok: el html lo arma y escapa nuestro php

  // marco como "activo" el boton del componente q se esta viendo
  var botones = document.querySelectorAll('#lista .item');
  for (var i = 0; i < botones.length; i++) {
    if (botones[i].getAttribute('data-id') == id) {
      botones[i].classList.add('activo');
    } else {
      botones[i].classList.remove('activo');
    }
  }
}


// ---------------------------------------------------------------------
// 6) RENOVAR EL TOKEN CADA MINUTO y SALIR
// ---------------------------------------------------------------------
function empezarRenovacion() {
  detenerRenovacion();   // por las dudas, pa no tener 2 relojes
  temporizador = setInterval(renovarToken, 60000);   // 60000 milisegundos = 1 minuto
}

function detenerRenovacion() {
  if (temporizador !== null) {
    clearInterval(temporizador);
    temporizador = null;
  }
}

// le pide a login.php un token nuevo con 1 dia mas. Si el token ya no sirve, vuelve al login
async function renovarToken() {
  var respuesta = await pedir(LOGIN + '?accion=renovar', 'POST');
  if (respuesta.estado === 401) {
    mostrarLogin();
  }
}

async function salir() {
  await pedir(LOGIN + '?accion=salir', 'POST');   // el php borra la cookie
  mostrarLogin();
}

iniciar();
