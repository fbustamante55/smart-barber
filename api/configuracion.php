<?php
/* Configuración del negocio: horario, intervalo, días laborales
   y fechas bloqueadas. Se guarda como pares clave/valor. */
require __DIR__ . "/config.php";
$cn = db();
$metodo = $_SERVER["REQUEST_METHOD"];

if ($metodo === "GET") responder(["config" => tabla_config($cn)]);
if ($metodo !== "POST") responder(["error" => "Método no permitido"], 405);

$b = cuerpo();

/* Validación: sin esto un valor inválido queda guardado y rompe el
   front end. El caso más grave es intervalo = 0, que deja el cálculo
   de horarios (DB.slotsDisponibles) en un bucle infinito y congela el
   navegador del cliente. */
$esHora = fn($v) => is_string($v) && preg_match('/^\d{2}:\d{2}$/', $v)
                    && (int)substr($v, 0, 2) < 24 && (int)substr($v, 3, 2) < 60;

if (isset($b["apertura"]) && !$esHora($b["apertura"])) responder(["error" => "Hora de apertura inválida."], 400);
if (isset($b["cierre"])   && !$esHora($b["cierre"]))   responder(["error" => "Hora de cierre inválida."], 400);

if (isset($b["apertura"], $b["cierre"])) {
    $aMin = fn($h) => (int)substr($h, 0, 2) * 60 + (int)substr($h, 3, 2);
    if ($aMin($b["cierre"]) <= $aMin($b["apertura"])) {
        responder(["error" => "La hora de cierre debe ser posterior a la apertura."], 400);
    }
}

if (isset($b["intervalo"])) {
    $intervalo = (int)$b["intervalo"];
    if ($intervalo < 5 || $intervalo > 240) {
        responder(["error" => "El intervalo debe estar entre 5 y 240 minutos."], 400);
    }
}

if (isset($b["diasLaborales"])) {
    if (!is_array($b["diasLaborales"])) responder(["error" => "Días laborales inválidos."], 400);
    $dias = array_values(array_unique(array_map("intval", $b["diasLaborales"])));
    foreach ($dias as $d) if ($d < 0 || $d > 6) responder(["error" => "Días laborales inválidos."], 400);
    if (!$dias) responder(["error" => "Elegí al menos un día laboral."], 400);
    sort($dias);
}

if (isset($b["bloqueos"])) {
    if (!is_array($b["bloqueos"])) responder(["error" => "Fechas bloqueadas inválidas."], 400);
    $bloqueos = array_values(array_unique($b["bloqueos"]));
    foreach ($bloqueos as $f) {
        if (!is_string($f) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            responder(["error" => "Fecha bloqueada inválida: debe tener el formato AAAA-MM-DD."], 400);
        }
    }
    sort($bloqueos);
}

$mapa = [
    "apertura"      => $b["apertura"] ?? null,
    "cierre"        => $b["cierre"] ?? null,
    "intervalo"     => isset($intervalo) ? (string)$intervalo : null,
    "dias_laborales"=> isset($dias) ? json_encode($dias) : null,
    "bloqueos"      => isset($bloqueos) ? json_encode(array_values($bloqueos)) : null,
    "nombre_negocio"=> isset($b["nombreNegocio"]) ? trim((string)$b["nombreNegocio"]) : null,
];

$st = $cn->prepare("INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
foreach ($mapa as $clave => $valor) {
    if ($valor === null) continue;
    $st->bind_param("ss", $clave, $valor);
    $st->execute();
}
responder(["config" => tabla_config($cn)]);
