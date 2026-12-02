<?php
// La pasada de las tareas que pide la primera página tras iniciar sesión (head.php): solo con sesión y con
// el disparo al iniciar sesión activo en la configuración. Lanza todas las tareas que tocan.

include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/TareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}
if (!sesionCorrecta()) {
    if (!headers_sent()) {
        http_response_code(401);
    }
    echo json_encode(array('error' => 'No autenticado'));
} elseif ((new ConfiguracionTareas())->leer()['disparo_sesion'] !== 'Si') {
    echo json_encode(array('ok' => false));
} else {
    // Se suelta la sesión: mientras está abierta, PHP hace esperar a las demás páginas del usuario
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    // Si el usuario cambia de página, las tareas terminan igual
    ignore_user_abort(true);
    DiarioCron::log('Disparo al iniciar sesión');
    // Las tareas corren aparte; la petición no espera
    $lanzamiento = (new TareasCron($URLCom))->lanzarAparte();
    echo json_encode($lanzamiento['lanzada'] ? array('ok' => true) : array('ok' => false, 'mensaje' => $lanzamiento['mensaje']));
}
