<?php
// Actualizar a mano la hoja abierta de un pedido de compras: añade lo que el pedido tiene de más y quita lo que ya no
// tiene, si no se ha contado. Corre en el ámbito de tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para crear hojas de conteo.', 'OK');
} else {
    $CHojas = new ClaseHojasConteo();
    $actualizar = $CHojas->actualizarConteoPedido(intval($_POST['idPedido']), intval($_POST['idTemporal']), $Tienda['idTienda'], $Usuario['id']);
    if (empty($actualizar['ok'])) {
        $respuesta['error'] = $CPed->montarAdvertencia('warning', htmlspecialchars($actualizar['motivo']), 'OK');
    } else {
        $respuesta = $actualizar;
    }
}
