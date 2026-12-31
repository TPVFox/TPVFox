<?php

// @ Objetivo
// La ventana con la configuración de aplicar una relación: de cuántas entradas anteriores se resta una venta.
// Exige el permiso «Configurar» de la pantalla de aplicar relación.
// @ Parametros (de tareas.php)
//      $ClasesParametros -> la configuración del módulo.

$respuesta = array();
if ($ClasePermisos->getAccion('Configurar', array('modulo' => 'mod_reorganizacion', 'vista' => 'AplicarRelacion.php')) != 1) {
    $CReorganizar = new ClaseReorganizar();
    $respuesta['error'] = $CReorganizar->montarAdvertencia('warning', 'No tienes permiso para cambiar la configuración: pídeselo al administrador.', 'OK');
} else {
    $html = '<div id="avisoConfiguracionAplicacion"></div>';
    $html .= '<div class="form-group">';
    $html .= '<label for="entradasAnterioresAplicacion">Entradas anteriores</label>';
    $html .= '<input type="number" id="entradasAnterioresAplicacion" class="form-control" min="1" max="12" step="1" value="'
        . entradasAnterioresDeAplicar($ClasesParametros->getRoot()) . '">';
    $html .= '<p class="help-block">Lo vendido entero se resta de la última entrada y, si no cabe, de las anteriores, hasta este número. '
        . 'Al cambiarlo, los meses ya aplicados se comparan con la cuenta nueva y pueden no coincidir.</p>';
    $html .= '</div>';
    $html .= '<button type="button" class="btn btn-primary" onclick="guardarConfiguracionAplicacion()">Guardar</button>';
    $respuesta['html'] = $html;
}
