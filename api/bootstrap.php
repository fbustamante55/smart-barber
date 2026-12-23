<?php
/* Carga inicial: devuelve todas las tablas que el front end
   guarda en su caché de memoria (DB.init en modo API). */
require __DIR__ . "/config.php";
$cn = db();

responder([
    "usuarios"  => tabla_usuarios($cn),
    "servicios" => tabla_servicios($cn),
    "barberos"  => tabla_barberos($cn),
    "citas"     => tabla_citas($cn),
    "config"    => tabla_config($cn),
]);
