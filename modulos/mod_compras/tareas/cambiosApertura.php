<?php
// @ Objetivo
// Los cambios de un cierre ya importado: ver qué cambian en la apertura y aplicar los marcados. El fichero llega en las dos órdenes.
include_once $URLCom . '/modulos/mod_compras/clases/ClaseAperturaAlDia.php';

if ($ClasePermisos->getAccion('Importar', array('modulo' => 'mod_compras', 'vista' => 'albaranesListado.php')) != 1) {
    $respuesta['error'] = $CAlb->montarAdvertencia('danger', 'No tiene permiso para importar albaranes.', 'OK');
} else {
    $CApertura = new ClaseAperturaAlDia($_SESSION['tiendaTpv']['idTienda']);
    $resultado = $CApertura->abrir(isset($_FILES['inputCambiosApertura']) ? $_FILES['inputCambiosApertura'] : null);
    if ($resultado['ok'] && $pulsado === 'aplicarCambiosApertura') {
        $resultado = $CApertura->aplicar($_POST['resumen'], (array) json_decode($_POST['marcados'], true));
    } elseif ($resultado['ok']) {
        $resultado = $CApertura->calcular();
    }

    if (isset($resultado['motivo'])) {
        $respuesta['error'] = $CAlb->montarAdvertencia('warning', htmlspecialchars($resultado['motivo'], ENT_QUOTES), 'OK');
    } elseif (isset($resultado['error'])) {
        $respuesta['error'] = $resultado['error'];
    }
    if (isset($resultado['cambios'])) {
        $respuesta['html'] = htmlCambiosApertura($resultado['cambios'], $resultado['sinAplicar'], $resultado['resumen']);
        $respuesta['resumen'] = $resultado['resumen'];
    } elseif (isset($resultado['aplicados'])) {
        $respuesta['aplicados'] = count($resultado['aplicados']);
        $respuesta['sinAplicar'] = count($resultado['sinAplicar']);
        $respuesta['html'] = $CAlb->montarAdvertencia('success', 'Productos cambiados: ' . $respuesta['aplicados'] . '.', 'OK')
            . htmlCambiosApertura(array(), $resultado['sinAplicar'], '');
    }
}
