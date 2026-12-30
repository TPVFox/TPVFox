<?php
// @ Objetivo
// Poner al día un cierre ya hecho: ver qué cambia, aplicarlo, y descargar el fichero de los cambios.
// La descarga escribe su propia respuesta y termina.
$CReorganizar = new ClaseReorganizar();
$vistaCierre = array('modulo' => 'mod_reorganizacion', 'vista' => 'ListadoReorganizar.php');
if (!isset($ClasePermisos) || $ClasePermisos->getAccion('cerrar_stock_anual', $vistaCierre) != 1) {
    $respuesta = array('error' => $CReorganizar->montarAdvertencia('danger', 'No tiene permiso para cerrar el stock anual.', 'OK'));
} else {
    $ClasesParametros = new ClaseParametros('parametros.xml');
    $CAlDia = new ClaseCierreAlDia($CReorganizar, $ClasesParametros->getNodeInternBySection('configuracion', 'cierre_stock_anual'));
    $carpeta = $RutaServidor . $rutatmp . '/';
    if ($pulsado === 'descargarCambiosCierre') {
        if (in_array($_POST['fichero'], $CAlDia->ficheros($carpeta), true)) {
            header('Content-Type: application/xml');
            header('Content-Disposition: attachment; filename="' . $_POST['fichero'] . '"');
            readfile($carpeta . $_POST['fichero']);
            exit;
        }
        $respuesta = array('error' => $CReorganizar->montarAdvertencia('warning', 'Ese fichero de cambios ya no está.', 'OK'));
    } else {
        // Las existencias, por la conexión del albarán: por otra no se desharían
        $anterior = ModeloP::usarConexion($BDTpv);
        if ($pulsado === 'ponerAlDiaCierre') {
            $respuesta = $CAlDia->aplicar($_POST['resumen'], $carpeta);
        } else {
            $respuesta = $CAlDia->calcular();
        }
        ModeloP::usarConexion($anterior);
        if (isset($respuesta['motivo'])) {
            $respuesta['error'] = $CReorganizar->montarAdvertencia('warning', htmlspecialchars($respuesta['motivo'], ENT_QUOTES), 'OK');
        }
        if (isset($respuesta['cambios'])) {
            $respuesta['html'] = htmlCambiosCierre($respuesta['cambios'], $respuesta['resumen']);
            $respuesta['cambios'] = count($respuesta['cambios']);
        } elseif (isset($respuesta['aplicados'])) {
            $respuesta['html'] = htmlCierreAlDia($respuesta['aplicados'], $respuesta['fichero']);
        }
    }
}
