<?php

// @ Objetivo
// La ventana con lo que cambiaría en el albarán del despiece de una entrada para dejarlo en lo que le toca hoy. No
// escribe nada. Exige el permiso «Preparar» de la pantalla de aplicar relación.

include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesAplicacion.php';
include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseComprobacionStockConsulta.php';

$CAplicacion = new RelacionesAplicacion();
$respuesta = array('ok' => false, 'datos' => array(), 'avisos' => array());

// Desde tareas.php hay que nombrar la vista: sin ella, el permiso se buscaría en tareas.php.
if ($ClasePermisos->getAccion('Preparar', array('modulo' => 'mod_reorganizacion', 'vista' => 'AplicarRelacion.php')) != 1) {
    $respuesta['avisos'][] = $CAplicacion->montarAdvertencia('warning', 'No tienes permiso para ajustar un despiece: pídeselo al administrador.');
} else {
    $ClasesParametros = new ClaseParametros($URLCom . '/modulos/mod_reorganizacion/parametros.xml');
    $peticion = peticionDeAjuste($_POST, entradasAnterioresDeAplicar($ClasesParametros->getRoot()));
    $ajuste = $CAplicacion->ajusteDeLaEntrada($peticion, new ClaseComprobacionStockConsulta());
    if (isset($ajuste['error'])) {
        $respuesta['avisos'][] = $ajuste['error'];
    } elseif ($ajuste['ok'] !== true) {
        $respuesta['avisos'][] = $CAplicacion->montarAdvertencia('warning', $ajuste['motivo']);
    } else {
        $respuesta['ok'] = true;
        $respuesta['datos'] = array('huella' => $ajuste['datos']['huella'], 'lineas' => $ajuste['datos']['lineas']);
        $respuesta['html'] = htmlAjusteDeLaEntrada($ajuste['datos']);
    }
}
