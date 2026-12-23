<?php
/* ============================================================
   Citas: crear / reprogramar (POST), cambiar estado (PUT),
   listar (GET).

   Regla anti doble-reserva: dentro de una TRANSACCIÓN se leen
   con bloqueo (FOR UPDATE) las citas activas del barbero en esa
   fecha y se comparan los intervalos [hora, hora + duración).
   Si dos clientes intentan reservar el mismo espacio a la vez,
   solo el primero logra insertar.
   ============================================================ */
require __DIR__ . "/config.php";
$cn = db();
$metodo = $_SERVER["REQUEST_METHOD"];

/* ---------- Utilidades ---------- */
function a_min($hhmm) { [$h, $m] = explode(":", $hhmm); return (int)$h * 60 + (int)$m; }
function se_solapan($iniA, $durA, $iniB, $durB) { return $iniA < $iniB + $durB && $iniB < $iniA + $durA; }

/* Duración total (min) de un conjunto de servicios */
function duracion_total($cn, $ids) {
    if (!$ids) return 0;
    $in = implode(",", array_map("intval", $ids));
    $rs = $cn->query("SELECT COALESCE(SUM(duracion),0) AS d FROM servicios WHERE id IN ($in)");
    return (int)$rs->fetch_assoc()["d"];
}

/* Citas activas (pendiente/confirmada) de un barbero o cliente en una
   fecha, con su duración total, bloqueadas hasta el COMMIT. */
function citas_activas($cn, $campo, $valor, $fecha, $ignorarId) {
    $sql = "SELECT c.id, TIME_FORMAT(c.hora,'%H:%i') AS hora,
                   COALESCE(SUM(s.duracion),30) AS dur
            FROM citas c
            LEFT JOIN cita_servicios cs ON cs.cita_id = c.id
            LEFT JOIN servicios s ON s.id = cs.servicio_id
            WHERE c.$campo = ? AND c.fecha = ?
              AND c.estado IN ('pendiente','confirmada')
              AND c.id <> ?
            GROUP BY c.id
            FOR UPDATE";
    $st = $cn->prepare($sql);
    $st->bind_param("isi", $valor, $fecha, $ignorarId);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

function hay_conflicto($citas, $iniMin, $dur) {
    foreach ($citas as $c) {
        if (se_solapan($iniMin, $dur, a_min($c["hora"]), (int)$c["dur"])) return true;
    }
    return false;
}

/* ---------- GET: listado ---------- */
if ($metodo === "GET") {
    responder(["citas" => tabla_citas($cn)]);
}

/* ---------- PUT: cambio de estado ---------- */
if ($metodo === "PUT") {
    $b = cuerpo();
    $id = (int)($b["id"] ?? 0);
    $estado = $b["estado"] ?? "";
    $validos = ["pendiente", "confirmada", "completada", "cancelada", "no-show"];
    if (!$id || !in_array($estado, $validos)) responder(["error" => "Datos inválidos."], 400);

    $st = $cn->prepare("UPDATE citas SET estado = ? WHERE id = ?");
    $st->bind_param("si", $estado, $id);
    $st->execute();
    responder(["citas" => tabla_citas($cn)]);
}

/* ---------- POST: crear o reprogramar ---------- */
if ($metodo !== "POST") responder(["error" => "Método no permitido"], 405);

$b = cuerpo();
$clienteId = (int)($b["clienteId"] ?? 0);
$servicioIds = array_map("intval", is_array($b["servicioIds"] ?? null) ? $b["servicioIds"] : []);
$barberoId = $b["barberoId"] ?? null;   // número o "any"
$fecha = $b["fecha"] ?? "";
$hora = $b["hora"] ?? "";
$editandoId = (int)($b["editandoId"] ?? 0);

if (!$clienteId || !$servicioIds || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)
    || !preg_match('/^\d{2}:\d{2}$/', $hora)) {
    responder(["error" => "Datos de la reserva incompletos."], 400);
}

/* La expresión de arriba sólo comprueba la forma: "2026-13-45" la
   pasaría. checkdate verifica que la fecha exista de verdad. */
[$aa, $mm, $dd] = array_map("intval", explode("-", $fecha));
if (!checkdate($mm, $dd, $aa)) responder(["error" => "La fecha no es válida."], 400);
if ((int)substr($hora, 0, 2) > 23 || (int)substr($hora, 3, 2) > 59) {
    responder(["error" => "La hora no es válida."], 400);
}

/* No se puede reservar en el pasado: el asistente sólo ofrece los
   próximos días, pero la API aceptaba cualquier fecha. */
if ($fecha < date("Y-m-d")) responder(["error" => "No se puede reservar en una fecha pasada."], 409);

/* El barbero llega como número o como "any" (cualquiera disponible).
   Se valida acá: sin esto un id vacío o inexistente terminaba en un
   error de llave foránea y el cliente recibía un 500 sin explicación. */
$barberoAny = ($barberoId === "any");
if (!$barberoAny) {
    $barberoId = (int)$barberoId;
    $st = $cn->prepare("SELECT id FROM barberos WHERE id = ? AND activo = 1");
    $st->bind_param("i", $barberoId);
    $st->execute();
    if (!$st->get_result()->fetch_assoc()) {
        responder(["error" => "El barbero seleccionado no está disponible."], 400);
    }
}

/* El cliente debe existir (evita otro error de llave foránea). */
$st = $cn->prepare("SELECT id FROM usuarios WHERE id = ?");
$st->bind_param("i", $clienteId);
$st->execute();
if (!$st->get_result()->fetch_assoc()) responder(["error" => "La sesión no es válida. Volvé a iniciar sesión."], 401);

/* Al reprogramar, la cita debe existir y ser del mismo cliente:
   si no, cualquiera podría mover la cita de otra persona. */
if ($editandoId) {
    $st = $cn->prepare("SELECT cliente_id FROM citas WHERE id = ?");
    $st->bind_param("i", $editandoId);
    $st->execute();
    $duenio = $st->get_result()->fetch_assoc();
    if (!$duenio) responder(["error" => "La cita a modificar ya no existe."], 404);
    if ((int)$duenio["cliente_id"] !== $clienteId) {
        responder(["error" => "No podés modificar una cita de otro cliente."], 403);
    }
}

/* Servicios válidos y activos + compatibilidad de grupos */
$in = implode(",", $servicioIds);
$rs = $cn->query("SELECT id, nombre, grupos FROM servicios WHERE activo = 1 AND id IN ($in)");
$servicios = $rs->fetch_all(MYSQLI_ASSOC);
if (count($servicios) !== count($servicioIds)) responder(["error" => "Servicio no válido."], 400);

for ($i = 0; $i < count($servicios); $i++) {
    for ($j = $i + 1; $j < count($servicios); $j++) {
        $ga = json_decode($servicios[$i]["grupos"] ?? "[]", true) ?: [];
        $gb = json_decode($servicios[$j]["grupos"] ?? "[]", true) ?: [];
        if (array_intersect($ga, $gb)) {
            responder(["error" => "\"{$servicios[$i]["nombre"]}\" y \"{$servicios[$j]["nombre"]}\" no se pueden combinar en la misma cita."], 409);
        }
    }
}

/* Día laboral y horario de atención */
$cfg = tabla_config($cn);
$dow = (int)date("w", strtotime($fecha));
if (in_array($fecha, $cfg["bloqueos"]) || !in_array($dow, $cfg["diasLaborales"])) {
    responder(["error" => "El negocio no atiende ese día."], 409);
}
$dur = duracion_total($cn, $servicioIds);
$ini = a_min($hora);
if ($ini < a_min($cfg["apertura"]) || $ini + $dur > a_min($cfg["cierre"])) {
    responder(["error" => "Ese horario está fuera del horario de atención."], 409);
}

/* Si la cita es para hoy, la hora todavía no puede haber pasado:
   antes se podía reservar a las 10:00 siendo las 17:00. */
if ($fecha === date("Y-m-d") && $ini < (int)date("G") * 60 + (int)date("i")) {
    responder(["error" => "Ese horario ya pasó. Elegí uno más tarde."], 409);
}

/* --------- Transacción: validar conflicto + guardar --------- */
$cn->begin_transaction();
try {
    // Barbero final ("any" = primero disponible)
    $candidatos = [];
    if ($barberoAny) {
        $rs = $cn->query("SELECT id FROM barberos WHERE activo = 1 ORDER BY id");
        while ($f = $rs->fetch_assoc()) $candidatos[] = (int)$f["id"];
    } else {
        $candidatos = [$barberoId];
    }

    $barberoFinal = null;
    foreach ($candidatos as $cand) {
        if (!hay_conflicto(citas_activas($cn, "barbero_id", $cand, $fecha, $editandoId), $ini, $dur)) {
            $barberoFinal = $cand;
            break;
        }
    }
    if ($barberoFinal === null) {
        $cn->rollback();
        responder(["error" => "Ese horario acaba de ser reservado. Por favor elegí otro."], 409);
    }

    // El cliente no puede tener otra cita que se cruce
    if (hay_conflicto(citas_activas($cn, "cliente_id", $clienteId, $fecha, $editandoId), $ini, $dur)) {
        $cn->rollback();
        responder(["error" => "Ya tenés una cita que se cruza con ese horario."], 409);
    }

    if ($editandoId) {
        $st = $cn->prepare("UPDATE citas SET barbero_id=?, fecha=?, hora=?, estado='pendiente' WHERE id=?");
        $st->bind_param("issi", $barberoFinal, $fecha, $hora, $editandoId);
        $st->execute();
        if ($st->affected_rows === 0 && !$cn->query("SELECT id FROM citas WHERE id=$editandoId")->fetch_assoc()) {
            $cn->rollback();
            responder(["error" => "La cita a modificar ya no existe."], 404);
        }
        $cn->query("DELETE FROM cita_servicios WHERE cita_id = $editandoId");
        $citaId = $editandoId;
    } else {
        $st = $cn->prepare("INSERT INTO citas (cliente_id, barbero_id, fecha, hora, estado, creada_en) VALUES (?, ?, ?, ?, 'pendiente', NOW())");
        $st->bind_param("iiss", $clienteId, $barberoFinal, $fecha, $hora);
        $st->execute();
        $citaId = $cn->insert_id;
    }

    $st = $cn->prepare("INSERT INTO cita_servicios (cita_id, servicio_id, orden) VALUES (?, ?, ?)");
    foreach ($servicioIds as $orden => $sid) {
        $st->bind_param("iii", $citaId, $sid, $orden);
        $st->execute();
    }

    $cn->commit();
} catch (Exception $e) {
    $cn->rollback();
    // No se devuelve $e->getMessage(): expondría detalles de la base
    // de datos al navegador. Queda en el log de errores de PHP.
    error_log("Smart-Barber / citas.php: " . $e->getMessage());
    responder(["error" => "No se pudo guardar la reserva. Intentá de nuevo."], 500);
}

$todas = tabla_citas($cn);
$cita = null;
foreach ($todas as $c) if ((int)$c["id"] === (int)$citaId) { $cita = $c; break; }
responder(["cita" => $cita, "citas" => $todas]);
