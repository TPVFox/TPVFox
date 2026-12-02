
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

$CTareasCron = new CTareasCron();

$tareaid = $_POST['tareaid'];

$tarea = $CTareasCron->leer($tareaid);

if ($tarea) {
    $clase = (string) $tarea['nombre_clase'];
    $ruta = './tareas/' . $clase . '.php';
    $ahora = date(FORMATO_FECHA_MYSQL);

    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $clase)) {
        // Un nombre con barras o puntos saldría de la carpeta de tareas: no se forma la ruta
        $respuesta = ['mensaje' => 'NO ejecutable ---> el nombre de la clase no es válido', 'error' => 1];
    } elseif (!file_exists($ruta)) {
        $CTareasCron->tareasCron()->updateEstado(MTareasCron::ESTADO_FICHERO_NO_ENCONTRADO, $tarea['id']);
        $respuesta = ['mensaje' => 'NO ejecutable --->' . $ruta, 'error' => 1];
    } elseif (!$CTareasCron->tareasCron()->reservar((int) $tarea['id'], $ahora, false)) {
        // En proceso, o corre otra de su clase: no se lanza otra vez
        $respuesta = ['mensaje' => 'NO ejecutable ---> la tarea, u otra de su clase, está en proceso', 'error' => 5];
    } else {
        // Una de baja lanzada a mano sigue de baja; las demás quedan activas si terminan bien
        $estadoFinal = (int) $tarea['estado'] === MTareasCron::ESTADO_BAJA ? MTareasCron::ESTADO_BAJA : MTareasCron::ESTADO_ACTIVO;
        $resultado = (new TareasCron($URLCom))->lanzar($CTareasCron->tareasCron(), $tarea, $ruta, $estadoFinal, $ahora);
        if ($resultado['error'] === 0) {
            $respuesta = ['mensaje' => 'ejecutado --->' . $ruta, 'error' => 0];
        } elseif ($resultado['error'] === 3) {
            $respuesta = ['mensaje' => 'NO ejecutable ---> ' . $resultado['mensaje'], 'error' => 3];
        } else {
            $respuesta = ['mensaje' => 'La tarea ha fallado: ' . $resultado['mensaje'], 'error' => 4];
        }
    }
    // Cómo acabó la ejecución manual, en el diario de la tarea
    DiarioCron::log('Ejecución manual: ' . $respuesta['mensaje'], (int) $tarea['id'], $respuesta['error'] === 0 ? 'ok' : 'error');
} else {
    $respuesta = ['data' => $tarea, 'error' => 2];
}
echo json_encode($respuesta);
// Que pasa si no se devuelve nada ??
