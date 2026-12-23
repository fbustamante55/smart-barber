<?php
/* ============================================================
   SMART-BARBER — Instalador de la base de datos
   ------------------------------------------------------------
   Abrir en el navegador con XAMPP encendido (Apache + MySQL):
       http://localhost/<carpeta-del-proyecto>/api/instalar.php

   Crea la base "smartbarber", las tablas y los datos de
   demostración (usuarios, servicios, barberos, citas).

   Es idempotente: se puede volver a abrir sin duplicar datos.
   Cada tabla se llena sólo si está vacía, y si la base viene de
   una versión anterior se le agregan las columnas que falten.

   Para volver al estado demo desde cero:
       instalar.php?reset=1
   ============================================================ */

header("Content-Type: text/html; charset=utf-8");

/* La fecha del servidor debe coincidir con la del navegador del
   usuario; si no, las citas "de hoy" caerían en otro día y el
   panel de administración se vería vacío. XAMPP trae por defecto
   Europe/Berlin, así que la fijamos explícitamente. */
date_default_timezone_set("America/Costa_Rica");

const HOST = "localhost";
const USER = "root";
const PASS = "";
const BASE = "smartbarber";

$pasos  = [];
$avisos = [];
$ok     = false;
$reset  = isset($_GET["reset"]);
$confirmado = ($_GET["confirmar"] ?? "") === "si";

/* Sin la extensión mysqli no existe ni la clase: se comprueba
   antes para no terminar en un error fatal sin explicación. */
if (!class_exists("mysqli")) {
    $pasos[] = "La extensión <b>mysqli</b> de PHP está desactivada. "
             . "Abrí <code>C:\\xampp\\php\\php.ini</code>, quitá el <code>;</code> "
             . "de la línea <code>extension=mysqli</code> y reiniciá Apache.";
    render($pasos, $avisos, false, false);
}

/* Se atrapa Throwable (no sólo Exception) para que cualquier
   error de PHP 8 también muestre un mensaje entendible. */
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $cn = new mysqli(HOST, USER, PASS);
    $cn->set_charset("utf8mb4");

    $cn->query("CREATE DATABASE IF NOT EXISTS " . BASE . " CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci");
    $cn->select_db(BASE);

    /* ---------------- Reinstalación limpia (opcional) ---------------- */
    if ($reset && $confirmado) {
        // Orden inverso a las dependencias para no chocar con las FK.
        foreach (["cita_servicios", "citas", "servicios", "barberos", "usuarios", "configuracion"] as $t) {
            $cn->query("DROP TABLE IF EXISTS `$t`");
        }
        $pasos[] = "Tablas anteriores eliminadas: se reinstala desde cero.";
    } elseif ($reset) {
        // Pedir confirmación antes de borrar: es una acción destructiva.
        render([], [], false, false, true);
    }

    $pasos[] = "Base de datos <b>" . BASE . "</b> lista.";

    /* ---------------- Tablas ---------------- */
    $cn->query("CREATE TABLE IF NOT EXISTS usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL UNIQUE,
        telefono VARCHAR(30) NOT NULL DEFAULT '',
        password_hash VARCHAR(255) NOT NULL,
        rol ENUM('cliente','admin') NOT NULL DEFAULT 'cliente'
    ) ENGINE=InnoDB");

    $cn->query("CREATE TABLE IF NOT EXISTS servicios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(120) NOT NULL,
        descripcion VARCHAR(255) NOT NULL DEFAULT '',
        precio INT NOT NULL,
        duracion INT NOT NULL COMMENT 'minutos',
        activo TINYINT(1) NOT NULL DEFAULT 1,
        grupos VARCHAR(255) NOT NULL DEFAULT '[]' COMMENT 'JSON: servicios que comparten grupo no se combinan'
    ) ENGINE=InnoDB");

    $cn->query("CREATE TABLE IF NOT EXISTS barberos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(120) NOT NULL,
        especialidad VARCHAR(160) NOT NULL DEFAULT '',
        activo TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB");

    $cn->query("CREATE TABLE IF NOT EXISTS citas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cliente_id INT NOT NULL,
        barbero_id INT NOT NULL,
        fecha DATE NOT NULL,
        hora TIME NOT NULL,
        estado ENUM('pendiente','confirmada','completada','cancelada','no-show') NOT NULL DEFAULT 'pendiente',
        creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_agenda (barbero_id, fecha, estado),
        INDEX idx_cliente (cliente_id, fecha),
        FOREIGN KEY (cliente_id) REFERENCES usuarios(id),
        FOREIGN KEY (barbero_id) REFERENCES barberos(id)
    ) ENGINE=InnoDB");

    $cn->query("CREATE TABLE IF NOT EXISTS cita_servicios (
        cita_id INT NOT NULL,
        servicio_id INT NOT NULL,
        orden INT NOT NULL DEFAULT 0,
        PRIMARY KEY (cita_id, servicio_id),
        FOREIGN KEY (cita_id) REFERENCES citas(id) ON DELETE CASCADE,
        FOREIGN KEY (servicio_id) REFERENCES servicios(id)
    ) ENGINE=InnoDB");

    $cn->query("CREATE TABLE IF NOT EXISTS configuracion (
        clave VARCHAR(60) PRIMARY KEY,
        valor TEXT NOT NULL
    ) ENGINE=InnoDB");
    $pasos[] = "Tablas verificadas (usuarios, servicios, barberos, citas, cita_servicios, configuracion).";

    /* ---------------- Reparación de esquemas viejos ----------------
       CREATE TABLE IF NOT EXISTS no toca una tabla que ya existe, así
       que una base creada con una versión anterior podría no tener
       todas las columnas. Se agregan las que falten. */
    $asegurarColumna = function ($tabla, $columna, $definicion) use ($cn, &$pasos) {
        $rs = $cn->query("SHOW COLUMNS FROM `$tabla` LIKE '" . $cn->real_escape_string($columna) . "'");
        if ($rs->num_rows === 0) {
            $cn->query("ALTER TABLE `$tabla` ADD COLUMN `$columna` $definicion");
            $pasos[] = "Columna faltante <b>$tabla.$columna</b> agregada (la base venía de una versión anterior).";
        }
    };
    $asegurarColumna("servicios", "grupos",    "VARCHAR(255) NOT NULL DEFAULT '[]'");
    $asegurarColumna("servicios", "activo",    "TINYINT(1) NOT NULL DEFAULT 1");
    $asegurarColumna("usuarios",  "telefono",  "VARCHAR(30) NOT NULL DEFAULT ''");
    $asegurarColumna("barberos",  "activo",    "TINYINT(1) NOT NULL DEFAULT 1");
    $asegurarColumna("cita_servicios", "orden", "INT NOT NULL DEFAULT 0");

    /* ---------------- Datos semilla ----------------
       Cada bloque se ejecuta sólo si su tabla está vacía, de modo
       que volver a abrir el instalador nunca duplica información
       ni pisa los cambios hechos desde el panel de administración. */
    $contar = fn($tabla) => (int)$cn->query("SELECT COUNT(*) n FROM `$tabla`")->fetch_assoc()["n"];

    $cn->begin_transaction();

    /* --- Usuarios (contraseñas cifradas con bcrypt) --- */
    if ($contar("usuarios") === 0) {
        $usuarios = [
            ["Administrador",   "admin@smartbarber.cr", "8888-0000", "admin123",   "admin"],
            ["Cliente Demo",    "cliente@demo.com",     "8811-2233", "cliente123", "cliente"],
            ["María Fernández", "maria@correo.com",     "8700-1122", "cliente123", "cliente"],
            ["Diego Solano",    "diego@correo.com",     "8600-3344", "cliente123", "cliente"],
            ["Laura Jiménez",   "laura@correo.com",     "8500-5566", "cliente123", "cliente"],
            ["Kevin Rodríguez", "kevin@correo.com",     "8400-7788", "cliente123", "cliente"],
        ];
        $st = $cn->prepare("INSERT INTO usuarios (nombre, email, telefono, password_hash, rol) VALUES (?,?,?,?,?)");
        foreach ($usuarios as $u) {
            $hash = password_hash($u[3], PASSWORD_DEFAULT);
            $st->bind_param("sssss", $u[0], $u[1], $u[2], $hash, $u[4]);
            $st->execute();
        }
        $pasos[] = count($usuarios) . " usuarios creados (1 administrador y 5 clientes).";
    } else {
        $avisos[] = "La tabla <b>usuarios</b> ya tenía datos: no se tocó.";
    }

    /* --- Servicios (grupos: los que comparten grupo no se combinan) --- */
    if ($contar("servicios") === 0) {
        $servicios = [
            ["Corte de cabello", "Corte clásico o moderno con acabado a máquina y tijera.", 6500, 45, '["cabello"]'],
            ["Corte + Barba",    "Combo completo: corte de cabello y perfilado de barba.",   9000, 60, '["cabello","barba"]'],
            ["Arreglo de barba", "Perfilado, afeitado con toalla caliente y aceites.",       4500, 30, '["barba"]'],
            ["Cejas",            "Perfilado y limpieza de cejas con navaja.",                2000, 15, '["cejas"]'],
            ["Tinte / Color",    "Aplicación de color o mechas con productos profesionales.",15000, 90, '["color"]'],
            ["Limpieza facial",  "Limpieza profunda, exfoliación y mascarilla.",             8000, 45, '["facial"]'],
            ["Corte niño",       "Corte para menores de 12 años.",                           5000, 30, '["cabello"]'],
        ];
        $st = $cn->prepare("INSERT INTO servicios (nombre, descripcion, precio, duracion, grupos) VALUES (?,?,?,?,?)");
        foreach ($servicios as $s) {
            $st->bind_param("ssiis", $s[0], $s[1], $s[2], $s[3], $s[4]);
            $st->execute();
        }
        $pasos[] = count($servicios) . " servicios cargados en el catálogo.";
    } else {
        $avisos[] = "La tabla <b>servicios</b> ya tenía datos: no se tocó.";
    }

    /* --- Barberos --- */
    if ($contar("barberos") === 0) {
        $barberos = [
            ["Carlos Mora",   "Cortes clásicos y navaja"],
            ["Andrés Vargas", "Fades y diseño freestyle"],
            ["José Ramírez",  "Barba y colorimetría"],
        ];
        $st = $cn->prepare("INSERT INTO barberos (nombre, especialidad) VALUES (?,?)");
        foreach ($barberos as $b) { $st->bind_param("ss", $b[0], $b[1]); $st->execute(); }
        $pasos[] = count($barberos) . " barberos registrados.";
    } else {
        $avisos[] = "La tabla <b>barberos</b> ya tenía datos: no se tocó.";
    }

    /* --- Configuración: lunes a sábado, 10:00 a 20:00 ---
       INSERT IGNORE agrega sólo las claves que falten, así que si el
       administrador ya cambió el horario, su valor se respeta. */
    $config = [
        ["nombre_negocio", "Smart-Barber Studio"],
        ["apertura",       "10:00"],
        ["cierre",         "20:00"],
        ["intervalo",      "30"],
        ["dias_laborales", "[1,2,3,4,5,6]"],
        ["bloqueos",       "[]"],
    ];
    $st = $cn->prepare("INSERT IGNORE INTO configuracion (clave, valor) VALUES (?,?)");
    $nuevas = 0;
    foreach ($config as $c) {
        $st->bind_param("ss", $c[0], $c[1]);
        $st->execute();
        $nuevas += $st->affected_rows;
    }
    $pasos[] = $nuevas > 0
        ? "Configuración del negocio inicializada ($nuevas valores)."
        : "Configuración del negocio ya existía: se conservó la actual.";

    /* --- Citas demo: 3 semanas de historial + agenda de hoy ---
       Los IDs se leen de la base (no se asumen 1..7) para que las
       llaves foráneas sean válidas aunque el catálogo ya existiera. */
    if ($contar("citas") === 0) {
        $cfg = [];
        $rs = $cn->query("SELECT clave, valor FROM configuracion");
        while ($f = $rs->fetch_assoc()) $cfg[$f["clave"]] = $f["valor"];
        $apertura = a_min($cfg["apertura"] ?? "10:00");
        $cierre   = a_min($cfg["cierre"]   ?? "20:00");
        $diasLab  = json_decode($cfg["dias_laborales"] ?? "[1,2,3,4,5,6]", true) ?: [1,2,3,4,5,6];

        $servicios = $cn->query("SELECT id, duracion, grupos FROM servicios WHERE activo = 1 ORDER BY id")
                        ->fetch_all(MYSQLI_ASSOC);
        $barberoIds = array_column($cn->query("SELECT id FROM barberos WHERE activo = 1 ORDER BY id")
                        ->fetch_all(MYSQLI_ASSOC), "id");
        $clienteIds = array_column($cn->query("SELECT id FROM usuarios WHERE rol = 'cliente' ORDER BY id")
                        ->fetch_all(MYSQLI_ASSOC), "id");

        if (!$servicios || !$barberoIds || !$clienteIds) {
            $avisos[] = "No se generaron citas demo: falta catálogo de servicios, barberos o clientes.";
        } else {
            $porId = [];
            foreach ($servicios as $s) {
                $porId[(int)$s["id"]] = [
                    "dur"    => (int)$s["duracion"],
                    "grupos" => json_decode($s["grupos"] ?? "[]", true) ?: [],
                ];
            }

            /* Arma una combinación válida: el servicio base y, a veces,
               un segundo servicio que no comparta grupo con él. */
            $combo = function ($baseId, $conExtra) use ($porId) {
                if (!$conExtra) return [$baseId];
                foreach ($porId as $otroId => $otro) {
                    if ($otroId === $baseId) continue;
                    if (!array_intersect($porId[$baseId]["grupos"], $otro["grupos"])) return [$baseId, $otroId];
                }
                return [$baseId];
            };
            $duracion = fn($ids) => array_sum(array_map(fn($i) => $porId[$i]["dur"], $ids));

            /* Elige una hora del catálogo en la que la cita quepa completa
               dentro del horario de atención (evita citas que "cierran tarde"). */
            $horas = ["10:00","11:00","12:00","13:30","15:00","16:00","17:30","19:00"];
            $horaQueQuepa = function ($idx, $dur) use ($horas, $apertura, $cierre) {
                $n = count($horas);
                for ($k = 0; $k < $n; $k++) {
                    $h = $horas[($idx + $k) % $n];
                    if (a_min($h) >= $apertura && a_min($h) + $dur <= $cierre) return $h;
                }
                return null; // ningún horario admite esa duración
            };

            $stC = $cn->prepare("INSERT INTO citas (cliente_id, barbero_id, fecha, hora, estado, creada_en) VALUES (?,?,?,?,?,NOW())");
            $stS = $cn->prepare("INSERT INTO cita_servicios (cita_id, servicio_id, orden) VALUES (?,?,?)");

            $insertar = function ($clienteId, $barberoId, $fecha, $hora, $estado, $servicioIds)
                        use ($cn, $stC, $stS) {
                $stC->bind_param("iisss", $clienteId, $barberoId, $fecha, $hora, $estado);
                $stC->execute();
                $citaId = $cn->insert_id;
                foreach (array_values($servicioIds) as $orden => $sid) {
                    $stS->bind_param("iii", $citaId, $sid, $orden);
                    $stS->execute();
                }
                return $citaId;
            };

            $ids = array_keys($porId);
            $nCitas = 0;

            /* Historial: 3 semanas hacia atrás, sólo en días laborales. */
            for ($atras = 21; $atras >= 1; $atras--) {
                $ts = strtotime("-$atras days");
                if (!in_array((int)date("w", $ts), $diasLab)) continue;
                $fecha = date("Y-m-d", $ts);
                $cant = 3 + (($atras * 7) % 4);
                for ($i = 0; $i < $cant; $i++) {
                    $r = ($atras * 13 + $i * 31) % 100;
                    $estado = $r < 12 ? "no-show" : ($r < 20 ? "cancelada" : "completada");
                    $base = $ids[($atras * 3 + $i) % count($ids)];
                    $servs = $combo($base, $r % 5 === 0);
                    $hora = $horaQueQuepa($atras + $i * 2, $duracion($servs));
                    if ($hora === null) continue;
                    $insertar(
                        $clienteIds[($atras + $i) % count($clienteIds)],
                        $barberoIds[$i % count($barberoIds)],
                        $fecha, $hora, $estado, $servs
                    );
                    $nCitas++;
                }
            }

            /* Agenda de hoy: mezcla de estados para que el panel de
               administración tenga algo que mostrar y confirmar. */
            $hoy = date("Y-m-d");
            $agendaHoy = [
                [0, 0, "10:00", "completada"],
                [1, 1, "11:00", "completada"],
                [2, 2, "12:30", "confirmada"],
                [3, 0, "15:00", "confirmada"],
                [4, 2, "16:30", "pendiente"],
                [1, 1, "18:00", "pendiente"],
            ];
            if (in_array((int)date("w", strtotime($hoy)), $diasLab)) {
                foreach ($agendaHoy as $k => [$ci, $bi, $hora, $estado]) {
                    $servs = $combo($ids[$k % count($ids)], $k % 3 === 1);
                    $dur = $duracion($servs);
                    if (a_min($hora) < $apertura || a_min($hora) + $dur > $cierre) continue;
                    $insertar(
                        $clienteIds[$ci % count($clienteIds)],
                        $barberoIds[$bi % count($barberoIds)],
                        $hoy, $hora, $estado, $servs
                    );
                    $nCitas++;
                }
            } else {
                $avisos[] = "Hoy (" . date("d/m/Y") . ") el negocio no atiende: la agenda del día queda vacía.";
            }

            $pasos[] = "$nCitas citas de demostración generadas (historial de 3 semanas + agenda de hoy).";
        }
    } else {
        $avisos[] = "La tabla <b>citas</b> ya tenía datos: no se generó historial nuevo.";
    }

    $cn->commit();
    $ok = true;

} catch (Throwable $e) {
    if (isset($cn) && $cn instanceof mysqli) {
        // Si la transacción quedó abierta, se deshace todo para no
        // dejar la base a medio llenar.
        try { $cn->rollback(); } catch (Throwable $ignorado) {}
    }
    $ok = false;
    $pasos[] = "ERROR: " . htmlspecialchars($e->getMessage());
}

render($pasos, $avisos, $ok, true);


/* ============================================================
   Utilidades
   ============================================================ */

/* "HH:MM" -> minutos desde medianoche */
function a_min($hhmm) {
    $p = explode(":", (string)$hhmm);
    return (int)($p[0] ?? 0) * 60 + (int)($p[1] ?? 0);
}

/* Dibuja la página de resultado y termina el script. */
function render($pasos, $avisos, $ok, $huboConexion, $pedirConfirmacion = false) {
    ?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalador Smart-Barber</title>
<style>
  body{font-family:system-ui,sans-serif;background:#121214;color:#f4f4f5;display:grid;place-items:center;min-height:100vh;margin:0;padding:1.5rem}
  .caja{background:#232326;border:1px solid #2e2e33;border-radius:14px;padding:2rem 2.5rem;max-width:620px;width:100%}
  h1{color:#d4af37;font-size:1.4rem;margin-top:0} li{margin:.4rem 0;line-height:1.5} a{color:#d4af37}
  .ok{color:#34d399}.mal{color:#f87171}.aviso{color:#fbbf24}
  code{background:#18181b;padding:.15rem .4rem;border-radius:5px;font-size:.9em}
  .pie{border-top:1px solid #2e2e33;margin-top:1.5rem;padding-top:1rem;font-size:.9rem}
  .btn{display:inline-block;background:#d4af37;color:#121214;text-decoration:none;font-weight:600;padding:.55rem 1.1rem;border-radius:8px;margin-top:.5rem}
  .btn.gris{background:#3f3f46;color:#f4f4f5}
</style></head>
<body>
  <div class="caja">
    <h1>💈 Instalador Smart-Barber</h1>

<?php if ($pedirConfirmacion): ?>
    <p class="aviso">⚠ Vas a <b>borrar toda la información</b> de la base <code>smartbarber</code>
       (usuarios registrados, citas y cambios de configuración) y volver a los datos de demostración.</p>
    <p>
      <a class="btn" href="instalar.php?reset=1&confirmar=si">Sí, reinstalar desde cero</a>
      <a class="btn gris" href="instalar.php">Cancelar</a>
    </p>

<?php else: ?>
    <p class="<?= $ok ? "ok" : "mal" ?>"><?= $ok ? "✔ Instalación completada" : "✘ Hubo un problema" ?></p>

    <ul><?php foreach ($pasos as $p) echo "<li>$p</li>"; ?></ul>

    <?php if ($avisos): ?>
      <ul class="aviso"><?php foreach ($avisos as $a) echo "<li>$a</li>"; ?></ul>
    <?php endif; ?>

    <?php if ($ok): ?>
      <div class="pie">
        <p><b>Cuentas de prueba</b><br>
           Administrador: <code>admin@smartbarber.cr</code> / <code>admin123</code><br>
           Cliente: <code>cliente@demo.com</code> / <code>cliente123</code></p>
        <p><a class="btn" href="../html/index.html">→ Entrar a Smart-Barber</a></p>
        <p style="margin-top:1rem"><a href="instalar.php?reset=1">Reinstalar con datos de demostración desde cero</a></p>
      </div>
    <?php elseif ($huboConexion): ?>
      <div class="pie">
        <p>Revisá que <b>MySQL</b> esté encendido en el panel de XAMPP y recargá esta página.</p>
        <p>Si el error menciona <i>Access denied</i>, ajustá <code>USER</code> y <code>PASS</code>
           en <code>api/instalar.php</code> y en <code>api/config.php</code>.</p>
      </div>
    <?php endif; ?>
<?php endif; ?>
  </div>
</body>
</html>
    <?php
    exit;
}
