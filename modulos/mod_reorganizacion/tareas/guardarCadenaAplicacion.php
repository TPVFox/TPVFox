<?php

// @ Objetivo
// Guardar la cadena de una relación —el proveedor, la versión, si va un albarán por entrada y las
// recetas añadidas con su proporción de peso y valor—, para que la pantalla de aplicar relación la
// ponga al elegirla. Exige el permiso «Preparar» de esa pantalla.

include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesCadenas.php';

$CCadenas = new RelacionesCadenas();
$respuesta = array('ok' => false, 'cadena' => null, 'avisos' => array());

// Desde tareas.php hay que nombrar la vista: sin ella, el permiso se buscaría en tareas.php.
if ($ClasePermisos->getAccion('Preparar', array('modulo' => 'mod_reorganizacion', 'vista' => 'AplicarRelacion.php')) != 1) {
    $respuesta['avisos'][] = $CCadenas->montarAdvertencia('warning', 'No tienes permiso para guardar la cadena: pídeselo al administrador.');
} else {
    $cadena = array('numRelacion' => '', 'idProveedor' => '', 'version' => 'periodo', 'porEntradas' => '', 'ajustePeso' => '1');
    foreach (array_keys($cadena) as $campo) {
        if (isset($_POST[$campo])) {
            $cadena[$campo] = (string) $_POST[$campo];
        }
    }
    $cadena['recetas'] = false;
    if (isset($_POST['recetas'])) {
        $cadena['recetas'] = json_decode($_POST['recetas'], true);
    }
    $guardada = $CCadenas->guardar($cadena, $Usuario['id']);
    if (isset($guardada['error'])) {
        $respuesta['avisos'][] = $guardada['error'];
    } else {
        $respuesta['ok'] = true;
        $respuesta['cadena'] = $guardada['datos'];
        $respuesta['avisos'][] = $CCadenas->montarAdvertencia('success', 'Cadena guardada: al elegir la relación saldrá puesta.');
    }
}
