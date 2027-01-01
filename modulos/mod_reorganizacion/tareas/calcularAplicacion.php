<?php

// @ Objetivo
// Calcular la aplicación de una relación a un periodo para enseñarla en la pantalla: la versión
// que regía, lo disponible, el coste de partida, el aviso de proceso duplicado, la cantidad que
// entra en la receta y el escandallo. No escribe nada. Exige el permiso «ver» de la pantalla de aplicar relación.

include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesAplicacion.php';
include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseComprobacionStockConsulta.php';

$CAplicacion = new RelacionesAplicacion();
$respuesta = array('ok' => false, 'datos' => array(), 'avisos' => array());

// Desde tareas.php hay que nombrar la vista: sin ella, el permiso se buscaría en tareas.php.
if ($ClasePermisos->getAccion('ver', array('modulo' => 'mod_reorganizacion', 'vista' => 'AplicarRelacion.php')) != 1) {
    $respuesta['avisos'][] = $CAplicacion->montarAdvertencia('warning', 'No tienes permiso para aplicar relaciones: pídeselo al administrador.');
} else {
    $peticion = array(
        'idProveedor' => '',
        'numRelacion' => '',
        'tipoPeriodo' => '',
        'periodo' => '',
        'version' => 'periodo',
        'idProveedorTraspaso' => '',
        'precios' => array(),
        // Vacío, el de la receta.
        'ajustePeso' => '',
        'ajusteValor' => '',
        'cantidad' => '',
        'hermanas' => array(),
        'porEntradas' => '',
        'cantidades' => '',
        'validar' => '',
    );
    foreach (array('idProveedor', 'numRelacion', 'tipoPeriodo', 'periodo', 'version', 'idProveedorTraspaso', 'ajustePeso', 'ajusteValor', 'cantidad', 'porEntradas', 'validar') as $campo) {
        if (isset($_POST[$campo])) {
            $peticion[$campo] = (string) $_POST[$campo];
        }
    }
    $ClasesParametros = new ClaseParametros($URLCom . '/modulos/mod_reorganizacion/parametros.xml');
    $peticion['entradasAnteriores'] = entradasAnterioresDeAplicar($ClasesParametros->getRoot());
    // Con toda la cadena, las cantidades según lo vendido. Es el único valor que se admite de fuera.
    if (isset($_POST['cantidades']) && $_POST['cantidades'] === 'vendido') {
        $peticion['cantidades'] = 'vendido';
    }
    if (isset($_POST['precios'])) {
        $precios = json_decode($_POST['precios'], true);
        if (is_array($precios)) {
            $peticion['precios'] = $precios;
        }
    }
    // Las recetas hermanas: una lista que no se puede leer no se ignora, se rechaza al calcular.
    if (isset($_POST['hermanas']) && $_POST['hermanas'] !== '') {
        $peticion['hermanas'] = json_decode($_POST['hermanas'], true);
        if (!is_array($peticion['hermanas'])) {
            $peticion['hermanas'] = false;
        }
    }

    $respuesta = $CAplicacion->calcular($peticion, new ClaseComprobacionStockConsulta());
    foreach ($respuesta['avisos'] as $indice => $aviso) {
        if (isset($aviso['opciones'])) {
            $respuesta['avisos'][$indice]['botones'] = htmlRecetasQueAlcanzan($aviso['opciones']);
        }
    }
    if (isset($respuesta['datos']['validacion'])) {
        $puedePreparar = $ClasePermisos->getAccion('Preparar', array('modulo' => 'mod_reorganizacion', 'vista' => 'AplicarRelacion.php')) == 1;
        foreach ($respuesta['datos']['validacion']['porEntrada'] as $indice => $fila) {
            $respuesta['datos']['validacion']['porEntrada'][$indice]['ajuste'] = htmlAjusteDeLaFila($fila, $puedePreparar);
        }
    }
}
