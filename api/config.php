<?php
/* ============================================================
   SMART-BARBER — Configuración y utilidades de la API
   Conexión MySQL (XAMPP) + helpers JSON compartidos.
   ============================================================ */

header("Content-Type: application/json; charset=utf-8");

/* La fecha del servidor debe coincidir con la del navegador: si no,
   las validaciones de "día laboral" y las citas de hoy se corren un
   día. XAMPP trae Europe/Berlin por defecto, así que la fijamos. */
date_default_timezone_set("America/Costa_Rica");

define("DB_HOST", "localhost");
define("DB_USER", "root");
define("DB_PASS", "");            // XAMPP por defecto: root sin contraseña
define("DB_NAME", "smartbarber");

/* Respuesta JSON y fin del script */
function responder($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* Cuerpo JSON de la petición */
function cuerpo() {
    $raw = file_get_contents("php://input");
    return json_decode($raw, true) ?: [];
}

/* Conexión única a la base de datos */
function db() {
    static $cn = null;
    if ($cn === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $cn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            $cn->set_charset("utf8mb4");
        } catch (Exception $e) {
            responder(["error" => "Base de datos no disponible. Encendé MySQL en XAMPP y ejecutá api/instalar.php"], 500);
        }
    }
    return $cn;
}

/* ---------- Consultas compartidas por varios endpoints ---------- */

function tabla_usuarios($cn) {
    $rs = $cn->query("SELECT id, nombre, email, telefono, rol FROM usuarios ORDER BY nombre");
    return $rs->fetch_all(MYSQLI_ASSOC);
}

function tabla_servicios($cn) {
    $rs = $cn->query("SELECT id, nombre, descripcion, precio, duracion, activo, grupos FROM servicios ORDER BY id");
    $lista = [];
    while ($f = $rs->fetch_assoc()) {
        $f["id"]       = (int)$f["id"];
        $f["precio"]   = (int)$f["precio"];
        $f["duracion"] = (int)$f["duracion"];
        $f["activo"]   = (bool)(int)$f["activo"];
        $f["grupos"]   = json_decode($f["grupos"] ?? "[]", true) ?: [];
        $lista[] = $f;
    }
    return $lista;
}

function tabla_barberos($cn) {
    $rs = $cn->query("SELECT id, nombre, especialidad, activo FROM barberos ORDER BY id");
    $lista = [];
    while ($f = $rs->fetch_assoc()) {
        $f["id"]     = (int)$f["id"];
        $f["activo"] = (bool)(int)$f["activo"];
        $lista[] = $f;
    }
    return $lista;
}

/* Citas con sus servicios (relación N:M vía cita_servicios) */
function tabla_citas($cn) {
    $sql = "SELECT c.id,
                   c.cliente_id  AS clienteId,
                   c.barbero_id  AS barberoId,
                   DATE_FORMAT(c.fecha, '%Y-%m-%d') AS fecha,
                   TIME_FORMAT(c.hora, '%H:%i')     AS hora,
                   c.estado,
                   c.creada_en   AS creadaEn,
                   GROUP_CONCAT(cs.servicio_id ORDER BY cs.orden) AS servicios
            FROM citas c
            LEFT JOIN cita_servicios cs ON cs.cita_id = c.id
            GROUP BY c.id
            ORDER BY c.fecha, c.hora";
    $rs = $cn->query($sql);
    $lista = [];
    while ($f = $rs->fetch_assoc()) {
        $f["servicioIds"] = $f["servicios"] ? explode(",", $f["servicios"]) : [];
        unset($f["servicios"]);
        $lista[] = $f;
    }
    return $lista;
}

/* Configuración clave/valor -> objeto con la forma que espera el front */
function tabla_config($cn) {
    $rs = $cn->query("SELECT clave, valor FROM configuracion");
    $cfg = [];
    while ($f = $rs->fetch_assoc()) $cfg[$f["clave"]] = $f["valor"];
    return [
        "nombreNegocio" => $cfg["nombre_negocio"] ?? "Smart-Barber Studio",
        "apertura"      => $cfg["apertura"] ?? "10:00",
        "cierre"        => $cfg["cierre"] ?? "20:00",
        "intervalo"     => (int)($cfg["intervalo"] ?? 30),
        "diasLaborales" => json_decode($cfg["dias_laborales"] ?? "[1,2,3,4,5,6]", true),
        "bloqueos"      => json_decode($cfg["bloqueos"] ?? "[]", true),
    ];
}
