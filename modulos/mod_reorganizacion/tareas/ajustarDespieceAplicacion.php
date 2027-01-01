<?php

// @ Objetivo
// Ajustar el despiece de una entrada a lo que le toca hoy: lo vuelve a calcular, comprueba que es lo que se vio y deja
// en compras, abierto, ese mismo albarán con las cantidades nuevas. Uno guardado sigue «Guardado» hasta que compras
// guarda su temporal: si se cancela, queda como estaba. Exige el permiso «Preparar» de la pantalla de aplicar relación.

include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesAplicacion.php';
include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseComprobacionStockConsulta.php';
include_once $URLCom . '/modulos/mod_compras/clases/albaranesCompras.php';

$CAplicacion = new RelacionesAplicacion();
$respuesta = array('ok' => false, 'datos' => array(), 'avisos' => array());

// Desde tareas.php hay que nombrar la vista: sin ella, el permiso se buscaría en tareas.php.
if ($ClasePermisos->getAccion('Preparar', array('modulo' => 'mod_reorganizacion', 'vista' => 'AplicarRelacion.php')) != 1) {
    $respuesta['avisos'][] = $CAplicacion->montarAdvertencia('warning', 'No tienes permiso para ajustar un despiece: pídeselo al administrador.');
} else {
    $ClasesParametros = new ClaseParametros($URLCom . '/modulos/mod_reorganizacion/parametros.xml');
    $peticion = peticionDeAjuste($_POST, entradasAnterioresDeAplicar($ClasesParametros->getRoot()));
    $ajuste = $CAplicacion->ajusteDeLaEntrada($peticion, new ClaseComprobacionStockConsulta());
    $textos = array();
    if (isset($ajuste['datos'])) {
        $textos = $CAplicacion->textosAdmitidos($ajuste['datos']['productos']);
    }
    if (isset($ajuste['error'])) {
        $respuesta['avisos'][] = $ajuste['error'];
    } elseif ($ajuste['ok'] !== true) {
        $respuesta['avisos'][] = $CAplicacion->montarAdvertencia('warning', $ajuste['motivo']);
    } elseif (!isset($_POST['huella']) || $_POST['huella'] !== $ajuste['datos']['huella']) {
        $respuesta['avisos'][] = $CAplicacion->montarAdvertencia('warning', 'Algo cambió desde que se vio el ajuste: vuelve a calcular y míralo otra vez.');
    } elseif (isset($textos['error'])) {
        $respuesta['avisos'][] = $textos['error'];
    } else {
        $CAlbaranes = new AlbaranesCompras($BDTpv);
        $documento = $ajuste['datos']['documento'];
        $productos = $ajuste['datos']['productos'];
        $idTemporal = 0;
        if ($documento['estado'] === 'Nuevo') {
            $temporal = $CAlbaranes->buscarAlbaranTemporal($documento['idTemporal']);
            if (!isset($temporal['error'])) {
                $guardado = $CAlbaranes->modificarDatosAlbaranTemporal($Usuario['id'], $Tienda['idTienda'], $temporal['estadoAlbPro'], $temporal['Fecha'],
                    $documento['idTemporal'], $productos, array(), $temporal['Su_numero']);
                if (!isset($guardado['error'])) {
                    $idTemporal = $documento['idTemporal'];
                }
            }
        } else {
            $albaran = $CAlbaranes->datosAlbaran($documento['id']);
            $alta = $CAlbaranes->insertarDatosAlbaranTemporal($Usuario['id'], $Tienda['idTienda'], 'Sin Guardar', $albaran['Fecha'], $productos,
                $albaran['idProveedor'], array(), $albaran['Su_numero']);
            if (isset($alta['id'])) {
                $enlace = $CAlbaranes->addNumRealTemporal($alta['id'], $documento['id']);
                if (isset($enlace['error'])) {
                    // Sin su número sería otro despiece.
                    $CAlbaranes->EliminarRegistroTemporal($alta['id'], 0);
                } else {
                    $idTemporal = (int) $alta['id'];
                }
            }
        }
        if ($idTemporal > 0) {
            $respuesta['ok'] = true;
            $respuesta['datos']['idTemporal'] = $idTemporal;
        } else {
            error_log('Aplicar relación: no se pudo ajustar el despiece de la entrada ' . $peticion['entrada']);
            $respuesta['avisos'][] = $CAplicacion->montarAdvertencia('danger', 'No se pudo abrir el ajuste en compras: vuelve a intentarlo y, si se repite, avisa al administrador.');
        }
    }
}
