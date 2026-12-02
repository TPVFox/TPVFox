<?php
// Repetir un pedido: un temporal nuevo con el proveedor y los productos y las unidades del pedido, al coste vigente.
// Nunca el pedido: se revisa y se guarda en la pantalla del pedido. Corre en el ámbito de tareas.php.
$idPedido = intval($_POST['id']);
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para crear pedidos.', 'OK');
} else {
    $pedido = $CPed->datosPedido($idPedido);
    if (!isset($pedido['idProveedor'])) {
        $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No se encuentra el pedido.', 'OK');
    } else {
        $repetir = productosParaRepetirPedido($CPed->ProductosPedido($idPedido), $pedido['idProveedor'], $BDTpv);
        $temporal = $CPed->insertarDatosPedidoTemporal($Usuario['id'], $Tienda['idTienda'], 'Nuevo', date('Y-m-d'), $repetir['productos'], $pedido['idProveedor']);
        if (isset($temporal['error'])) {
            // El detalle de la base, al registro; al usuario, el aviso
            error_log('mod_compras repetirPedido: ' . json_encode($temporal['error']));
            $respuesta['error'] = $CPed->montarAdvertencia('danger', 'No se pudo crear el pedido repetido.', 'OK');
        } else {
            $totales = $CPed->recalculoTotales($repetir['productos']);
            $CPed->modTotales($temporal['id'], round($totales['total'], 2), $totales['subivas']);
            $respuesta['id'] = $temporal['id'];
            $respuesta['bajas'] = $repetir['bajas'];
            if (count($repetir['bajas']) > 0) {
                $respuesta['avisoBajas'] = htmlAvisoBajasRepetir($CPed, $repetir['bajas'], $temporal['id']);
            }
        }
    }
}
