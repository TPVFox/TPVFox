<?php

include_once __DIR__ . '/../inicial.php';

include_once $URLCom . '/modulos/mod_tareas_cron/clases/TareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';

DiarioCron::log('executeWithCron');

$tareasCron = new TareasCron($URLCom);
// Con --tarea=N, solo esa tarea, como la pide Ejecutar; sin él, la pasada de las que tocan
$opciones = getopt('', array('tarea:'));
if (isset($opciones['tarea'])) {
    $tareasCron->ejecutarUna((int) $opciones['tarea']);
} else {
    $tareasCron->execute();
}
