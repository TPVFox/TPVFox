<?php
// Disparo de las tareas programadas desde una dirección, para un cron externo:
//   …/app/cron.php?clave=XXXX
// Solo corre con la dirección activa en la configuración de las tareas y la clave que coincide. Lanza todas las
// tareas que tocan, como el cron del sistema (executeWithCron.php).

include_once __DIR__ . '/../inicial.php';

include_once $URLCom . '/modulos/mod_tareas_cron/clases/TareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';

$configuracionTareas = (new ConfiguracionTareas())->leer();
$claveRecibida = isset($_GET['clave']) ? (string) $_GET['clave'] : '';
$claveGuardada = (string) $configuracionTareas['clave'];

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}
if ($configuracionTareas['disparo_direccion'] !== 'Si' || $claveGuardada === '' || !hash_equals($claveGuardada, $claveRecibida)) {
    // No se dice si falló el modo o la clave
    if (!headers_sent()) {
        http_response_code(403);
    }
    echo json_encode(array('error' => (new ConfiguracionTareas())->montarAdvertencia('danger', 'No autorizado', 'OK')));
} else {
    // Si quien llama corta, las tareas terminan igual
    ignore_user_abort(true);
    DiarioCron::log('Disparo por dirección');
    // Las tareas corren aparte; la petición no espera
    $lanzamiento = (new TareasCron($URLCom))->lanzarAparte();
    if ($lanzamiento['lanzada']) {
        $respuesta = array('datos' => array('lanzada' => true));
    } else {
        $respuesta = array('error' => (new ConfiguracionTareas())->montarAdvertencia('danger', $lanzamiento['mensaje'], 'OK'));
    }
    echo json_encode($respuesta);
}
