-- =====================================================================
-- atlas.sql (v0.1) -> ARMA la base "atlas" desde cero. Solo creacion, no actualiza nada
-- importar UNA vez, como ADMIN (root), con utf8mb4 o se rompen los acentos!!
-- si hay q rehacerla, borrar la base a mano y volver a importar
-- NO BORRAR NADA de aca, el php depende de los nombres de las columnas
-- si le cambian el nombre a la base, cambiar tmb $bd en backend/conexion.php
-- =====================================================================
CREATE DATABASE atlas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE atlas;

-- los flex_* son "grow shrink basis" de cada bloque (ej: 0 0 240px). el tecnico los puede
-- cambiar y la pagina se acomoda sola. placa_x/y/w/h son % sobre la imagen de la placa
CREATE TABLE componentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(60) NOT NULL,
  categoria ENUM('pasivo','semiconductor','integrado') NOT NULL,
  descripcion TEXT NOT NULL,
  comportamiento TEXT NOT NULL,
  simbolo VARCHAR(60) NOT NULL COMMENT 'archivo en data/simbolos',
  placa_img VARCHAR(60) NOT NULL DEFAULT 'motherboard.svg' COMMENT 'archivo en data/placas',
  placa_x DECIMAL(5,2) NOT NULL, placa_y DECIMAL(5,2) NOT NULL,
  placa_w DECIMAL(5,2) NOT NULL, placa_h DECIMAL(5,2) NOT NULL,
  placa_nota VARCHAR(200) NOT NULL,
  color CHAR(7) NOT NULL DEFAULT '#d4af37',
  flex_simbolo VARCHAR(30) NOT NULL DEFAULT '0 0 240px',
  flex_info VARCHAR(30) NOT NULL DEFAULT '1 1 300px',
  flex_placa VARCHAR(30) NOT NULL DEFAULT '2 1 420px'
) CHARACTER SET utf8mb4;

-- USUARIOS (los que entran por el login). Solo estudiantes y profesores.
-- la cedula va SIN puntos ni guion (7 u 8 digitos)
-- contrasena_hash NUNCA lleva la clave en texto: es lo q devuelve password_hash() de php
-- (mysql no sabe hacer ese hash, hay q generarlo en el server con php, ver ejemplo mas abajo)
CREATE TABLE usuarios (
  cedula VARCHAR(8) NOT NULL PRIMARY KEY,
  nombre VARCHAR(60) NOT NULL,
  apellido VARCHAR(60) NOT NULL,
  rol ENUM('estudiante','profesor') NOT NULL,
  contrasena_hash VARCHAR(255) NOT NULL COMMENT 'password_hash de php (bcrypt)',
  CONSTRAINT chk_cedula CHECK (cedula REGEXP '^[0-9]{7,8}$')
) CHARACTER SET utf8mb4;

-- CUENTAS DE MYSQL (no son los usuarios de la web, esos estan en la tabla de arriba):
--   web_lector  -> la usa el php (login.php y componentes.php). Solo lee.
--   tecnico     -> supervisores/asistentes tecnicos: CRUD de componentes y alta/baja de usuarios
--                  (estudiantes y profesores). NO crean ni cambian otros tecnicos.
--   admin_atlas -> el unico q puede crear/borrar tecnicos y cambiarles los permisos
-- cambiar las claves dsp!!
CREATE USER 'web_lector'@'localhost' IDENTIFIED BY 'CAMBIAR_lector';
GRANT SELECT ON atlas.* TO 'web_lector'@'localhost';

CREATE USER 'tecnico'@'localhost' IDENTIFIED BY 'CAMBIAR_tecnico';
GRANT SELECT, INSERT, UPDATE, DELETE ON atlas.componentes TO 'tecnico'@'localhost';
GRANT SELECT, INSERT, DELETE ON atlas.usuarios TO 'tecnico'@'localhost';   -- agregar o quitar usuarios

CREATE USER 'admin_atlas'@'localhost' IDENTIFIED BY 'CAMBIAR_admin';
GRANT ALL PRIVILEGES ON *.* TO 'admin_atlas'@'localhost' WITH GRANT OPTION;

-- EJEMPLO pa crear una cuenta de la web (lo hace un tecnico, desde el server):
--   1) generar el hash en una consola del server:
--        php -r "echo password_hash('la_clave', PASSWORD_DEFAULT);"
--   2) pegarlo en el insert:
--        INSERT INTO usuarios (cedula, nombre, apellido, rol, contrasena_hash)
--        VALUES ('12345678', 'Nombre', 'Apellido', 'profesor', '<el hash de arriba>');
--   para quitar a alguien:  DELETE FROM usuarios WHERE cedula = '12345678';
-- EJEMPLO pa sumar otro tecnico (SOLO lo puede hacer admin_atlas):
--   CREATE USER 'tecnico2'@'localhost' IDENTIFIED BY 'una_clave';
--   GRANT SELECT, INSERT, UPDATE, DELETE ON atlas.componentes TO 'tecnico2'@'localhost';
--   GRANT SELECT, INSERT, DELETE ON atlas.usuarios TO 'tecnico2'@'localhost';

-- USUARIOS DE PRUEBA, solo pa probar el login. BORRARLOS antes de usarlo en serio!!
--   cedula 10000001 / clave estudiante123  (rol estudiante)
--   cedula 10000002 / clave profesor123    (rol profesor)
INSERT INTO usuarios (cedula, nombre, apellido, rol, contrasena_hash) VALUES
('10000001','Estudiante','Prueba','estudiante','$2y$10$iYD1UzAjPovLbDzwyfSsGu/DLpMlK25bT2lT21eu50U3oHiSvtXG2'),
('10000002','Profesor','Prueba','profesor','$2y$10$UUbgdylyKSoB2DOW7Wy5GOGnBcJthbGripTNM/bzFy/myEjJK1OkW');

INSERT INTO componentes (nombre,categoria,descripcion,comportamiento,simbolo,placa_x,placa_y,placa_w,placa_h,placa_nota,color) VALUES
('Resistor','pasivo',
 'El resistor es un componente pasivo de dos terminales que se opone al paso de la corriente eléctrica. Su valor se mide en ohmios (Ω) y se identifica por un código de colores o, en placas modernas, por un número impreso.',
 'Cumple la ley de Ohm: la tensión entre sus extremos es igual a la corriente que lo atraviesa multiplicada por su resistencia (V = I·R). La energía que no deja pasar se disipa como calor, por eso cada resistor tiene una potencia máxima.',
 'resistor.svg',36.25,82.67,16.25,6.67,
 'Los resistores SMD son los rectángulos diminutos alineados cerca del borde inferior; hay cientos repartidos por toda la placa.','#d97706'),
('Capacitor','pasivo',
 'El capacitor (o condensador) guarda energía en un campo eléctrico entre dos placas conductoras separadas por un aislante. Su capacidad se mide en faradios (F), casi siempre en µF o pF.',
 'Se carga cuando la tensión sube y se descarga cuando baja, por lo que filtra el ruido y suaviza las variaciones de la alimentación. En corriente continua bloquea el paso una vez cargado; en alterna deja pasar más corriente cuanto mayor es la frecuencia.',
 'capacitor.svg',31.75,9.67,25.00,7.33,
 'Los capacitores cilíndricos azules junto al procesador filtran la alimentación del CPU.','#3b82f6'),
('Inductor','pasivo',
 'El inductor, también llamado bobina, es un cable arrollado que genera un campo magnético cuando circula corriente. Su inductancia se mide en henrios (H), normalmente en µH o mH.',
 'Se opone a los cambios bruscos de corriente: tarda en dejar que suba y la mantiene un instante cuando se corta. Junto con un capacitor forma filtros y es la base de los convertidores de tensión conmutados.',
 'inductor.svg',23.75,30.00,5.50,26.00,
 'Los bloques cuadrados grises a la izquierda del CPU son bobinas (chokes) de la etapa de alimentación.','#9ca3af'),
('Diodo','semiconductor',
 'El diodo es un semiconductor de dos terminales, ánodo y cátodo, formado por una unión P-N. La franja marcada en el cuerpo indica el lado del cátodo.',
 'En polarización directa (ánodo más positivo que cátodo, unos 0,7 V en silicio) conduce; en inversa bloquea casi toda la corriente. Se usa para rectificar, proteger contra polaridad invertida y evitar retornos de corriente.',
 'diodo.svg',6.25,8.00,6.00,6.00,
 'Cerca del conector de alimentación hay diodos que protegen la placa de corrientes en sentido inverso.','#38bdf8'),
('LED','semiconductor',
 'El LED (diodo emisor de luz) es un diodo que convierte energía eléctrica en luz visible. El color depende del material semiconductor con que está fabricado.',
 'Solo ilumina si se polariza en directa y necesita un resistor en serie que limite la corriente, normalmente entre 5 y 20 mA. Con polaridad inversa no conduce ni emite luz.',
 'led.svg',85.00,81.67,5.00,6.67,
 'El punto rojo en la esquina inferior derecha es un LED indicador de estado.','#ef4444'),
('Transistor BJT','semiconductor',
 'El transistor bipolar de unión (BJT) tiene tres terminales: base, colector y emisor. Existen dos tipos, NPN y PNP, según cómo se dopan sus capas; el símbolo mostrado es un NPN.',
 'Una pequeña corriente en la base controla una corriente mucho mayor entre colector y emisor. Trabaja como amplificador en su zona activa y como interruptor cuando alterna entre corte y saturación.',
 'bjt.svg',10.50,72.33,7.00,8.67,
 'Los BJT pequeños aparecen en circuitos auxiliares, como el control de encendido, en la zona inferior izquierda.','#22c55e'),
('MOSFET','semiconductor',
 'El MOSFET es un transistor de efecto de campo con tres terminales: compuerta (gate), drenaje (drain) y fuente (source). Se controla con tensión y casi no consume corriente por la compuerta.',
 'Al superar la tensión umbral en la compuerta se forma un canal que permite la corriente entre drenaje y fuente; por debajo queda en corte. Conmuta millones de veces por segundo con muy poca pérdida, por eso domina las fuentes de alimentación y los procesadores.',
 'mosfet.svg',15.50,29.33,5.50,25.33,
 'Los MOSFET de la etapa de alimentación (VRM) son los pequeños rectángulos negros alineados junto a las bobinas.','#06b6d4'),
('Circuito integrado (chip)','integrado',
 'Un circuito integrado reúne transistores, resistores y capacitores fabricados sobre una misma pastilla de silicio. Se encapsula con pines o contactos que lo conectan a la placa.',
 'Realiza una función completa, como procesar datos, controlar una memoria o gestionar puertos. Su comportamiento depende del diseño interno, pero siempre necesita alimentación, masa y señales en sus pines.',
 'chip.svg',32.50,26.67,22.50,30.00,
 'El procesador (CPU) en el centro y el chipset abajo a la derecha son los circuitos integrados más grandes de la placa.','#a78bfa');
