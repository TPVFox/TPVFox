<?php
// Genera el índice de la versión que se va a publicar. Desde la línea de comandos, antes de poner la etiqueta:
//   php modulos/mod_copia_seguridad/generarIndice.php v0.4.6.0
// Después se guarda version.json en git y se etiqueta ese commit.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Sin sesión no se carga inicial.php, que es quien la pone
$URLCom = dirname(__DIR__, 2);
include_once $URLCom . '/modulos/mod_copia_seguridad/clases/ClaseVersionTPVFox.php';

$version = '';
if (isset($argv[1])) {
    $version = $argv[1];
}
$CVersion = new ClaseVersionTPVFox($URLCom);
$resultado = $CVersion->generarIndice($version);
if ($resultado['ok']) {
    echo 'Índice de la ' . $version . ' con ' . $resultado['ficheros'] . " ficheros. Falta guardarlo en git y etiquetar ese commit.\n";
} else {
    echo $resultado['motivo'] . "\n";
    exit(1);
}
