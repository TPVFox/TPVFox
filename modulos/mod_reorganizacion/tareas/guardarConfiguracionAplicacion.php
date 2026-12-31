<?php

// @ Objetivo
// Guardar la configuración de aplicar una relación. Exige el permiso «Configurar» de su pantalla; un valor que
// no vale no se guarda.
// @ Parametros (de tareas.php)
//      $datos -> (array) lo escrito en la ventana.

$CReorganizar = new ClaseReorganizar();
if ($ClasePermisos->getAccion('Configurar', array('modulo' => 'mod_reorganizacion', 'vista' => 'AplicarRelacion.php')) != 1) {
    $respuesta = array('error' => $CReorganizar->montarAdvertencia('warning', 'No tienes permiso para cambiar la configuración: pídeselo al administrador.', 'OK'));
} else {
    $ClasesParametros = new ClaseParametros('parametros.xml');
    $guardado = guardarEntradasAnterioresDeAplicar($ClasesParametros->getRoot(), $datos);
    if ($guardado['ok'] !== true) {
        $respuesta = array('error' => $CReorganizar->montarAdvertencia('warning', $guardado['motivo'], 'OK'));
    } elseif ($ClasesParametros->save()) {
        $respuesta = array('guardado' => true);
    } else {
        error_log('Aplicar relación: no se pudo escribir la configuración en cache/parametros.xml');
        $respuesta = array('error' => $CReorganizar->montarAdvertencia('danger', 'No se pudo guardar la configuración: avisa al administrador.', 'OK'));
    }
}
