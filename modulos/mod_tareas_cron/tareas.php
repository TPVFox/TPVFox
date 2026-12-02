
<?php

//include_once '/var/www/tpv/tpvfox/inicial.php';
include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
// Y el permiso del módulo, antes de buscar ni lanzar nada
if ($ClasePermisos->getAccion('', array('modulo' => 'mod_tareas_cron', 'vista' => '')) != 1) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('error' => 'Sin permiso'));
    exit;
}
include_once $URLCom . '/modulos/mod_tareas_cron/clases/CTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/TareasCron.php';
include_once $URLCom . '/clases/ClaseTestigo.php';

$CTareasCron = new CTareasCron();

$tareaid = $_POST['tareaid'];

$tarea = $CTareasCron->leer($tareaid);

if ($ClasePermisos->getAccion('Ejecutar', array('modulo' => 'mod_tareas_cron', 'vista' => 'ListaTareasCron.php')) != 1) {
    // Sin la acción Ejecutar no se lanza nada
    if (!headers_sent()) {
        http_response_code(403);
    }
    $respuesta = array('error' => 'Sin permiso');
} elseif (!(new ClaseTestigo())->gastar('tareas_lista', isset($_SERVER['HTTP_X_TESTIGO']) ? (string) $_SERVER['HTTP_X_TESTIGO'] : '')) {
    // Sin el testigo de la lista, la petición no sale de ella: no se lanza nada
    if (!headers_sent()) {
        http_response_code(403);
    }
    $respuesta = array('error' => 'Petición no válida');
} elseif ($tarea) {
    $clase = (string) $tarea['nombre_clase'];
    $ruta = './tareas/' . $clase . '.php';

    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $clase)) {
        // Un nombre con barras o puntos saldría de la carpeta de tareas: no se forma la ruta
        $respuesta = ['mensaje' => 'NO ejecutable ---> el nombre de la clase no es válido', 'error' => 1];
    } elseif (!file_exists($ruta)) {
        $CTareasCron->tareasCron()->updateEstado(MTareasCron::ESTADO_FICHERO_NO_ENCONTRADO, $tarea['id']);
        $respuesta = ['mensaje' => 'NO ejecutable --->' . $ruta, 'error' => 1];
    } elseif ($CTareasCron->tareasCron()->claseEnProceso((int) $tarea['id'])) {
        // En proceso, o corre otra de su clase: no se lanza otra vez
        $respuesta = ['mensaje' => 'NO ejecutable ---> la tarea, u otra de su clase, está en proceso', 'error' => 5];
    } else {
        // Corre aparte, con el planificador de la línea de órdenes; la petición no espera
        $lanzamiento = (new TareasCron($URLCom))->lanzarAparte((int) $tarea['id']);
        if ($lanzamiento['lanzada']) {
            $respuesta = ['mensaje' => 'Lanzada: el resultado, en la lista y en el diario', 'error' => 0];
        } else {
            $respuesta = ['mensaje' => $lanzamiento['mensaje'], 'error' => 6];
        }
    }
    // La petición, en el diario de la tarea; cómo acaba lo anota el proceso aparte
    DiarioCron::log('Ejecución manual pedida: ' . $respuesta['mensaje'], (int) $tarea['id'], $respuesta['error'] === 0 ? 'ok' : 'error');
} else {
    $respuesta = ['data' => $tarea, 'error' => 2];
}
// Un testigo nuevo para la siguiente petición desde la misma lista, en su cabecera, como llega
if (!isset($respuesta['error']) || !in_array($respuesta['error'], array('Sin permiso', 'Petición no válida'), true)) {
    $testigoNuevo = (new ClaseTestigo())->crear('tareas_lista');
    if (!headers_sent()) {
        header('X-Testigo: ' . $testigoNuevo);
    }
}
echo json_encode($respuesta);
// Que pasa si no se devuelve nada ??
