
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
    $respuesta = array('error' => 7, 'mensaje' => 'Sin permiso para ejecutar tareas.');
} elseif (!(new ClaseTestigo())->gastar('tareas_lista', isset($_SERVER['HTTP_X_TESTIGO']) ? (string) $_SERVER['HTTP_X_TESTIGO'] : '')) {
    // Sin el testigo de la lista, la petición no sale de ella: no se lanza nada
    if (!headers_sent()) {
        http_response_code(403);
    }
    $respuesta = array('error' => 8, 'mensaje' => 'La petición no es válida: recargue la lista y vuelva a intentarlo.');
} elseif ($tarea) {
    $clase = (string) $tarea['nombre_clase'];
    $ruta = './tareas/' . $clase . '.php';
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $clase)) {
        // Un nombre con barras o puntos saldría de la carpeta de tareas: no se forma la ruta
        $respuesta = array('error' => 1, 'mensaje' => 'NO ejecutable ---> el nombre de la clase no es válido');
    } elseif (!file_exists($ruta)) {
        $CTareasCron->tareasCron()->updateEstado(MTareasCron::ESTADO_FICHERO_NO_ENCONTRADO, $tarea['id']);
        $respuesta = array('error' => 1, 'mensaje' => 'NO ejecutable --->' . $ruta);
    } elseif ($CTareasCron->tareasCron()->claseEnProceso((int) $tarea['id'])) {
        // En proceso, o corre otra de su clase: no se lanza otra vez
        $respuesta = array('error' => 5, 'mensaje' => 'NO ejecutable ---> la tarea, u otra de su clase, está en proceso');
    } else {
        // Corre aparte, con el planificador de la línea de órdenes; la petición no espera
        $lanzamiento = (new TareasCron($URLCom))->lanzarAparte((int) $tarea['id']);
        if ($lanzamiento['lanzada']) {
            $respuesta = array('error' => 0, 'mensaje' => 'Lanzada: el resultado, en la lista y en el diario');
        } else {
            $respuesta = array('error' => 6, 'mensaje' => $lanzamiento['mensaje']);
        }
    }
    // La petición, en el diario de la tarea; cómo acaba lo anota el proceso aparte
    DiarioCron::log('Ejecución manual pedida: ' . $respuesta['mensaje'], (int) $tarea['id'], $respuesta['error'] === 0 ? 'ok' : 'error');
} else {
    $respuesta = array('error' => 2, 'mensaje' => 'No se encontró la tarea.');
}
// El aviso para la lista, montado aquí
$respuesta['aviso'] = $CTareasCron->montarAdvertencia($respuesta['error'] === 0 ? 'success' : 'danger', $respuesta['mensaje'], 'OK');
// Un testigo nuevo para la siguiente petición desde la misma lista, en su cabecera, como llega
if ($respuesta['error'] !== 7 && $respuesta['error'] !== 8) {
    $testigoNuevo = (new ClaseTestigo())->crear('tareas_lista');
    if (!headers_sent()) {
        header('X-Testigo: ' . $testigoNuevo);
    }
}
echo json_encode($respuesta);
