<?php
// Repetir un pedido: un temporal nuevo con el cliente y los productos y las unidades del pedido, al precio vigente.
// Nunca el pedido: se revisa y se guarda en la pantalla del pedido. Corre en el ámbito de tareas.php.
$respuesta = array();
$idPedido = intval($_POST['id']);
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_venta', 'vista' => 'pedidosListado.php')) != 1) {
    $respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'No tiene permiso para crear pedidos.', 'OK');
} else {
    $pedido = $Cpedido->datosPedido($idPedido);
    if (!isset($pedido['idCliente'])) {
        $respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'No se encuentra el pedido.', 'OK');
    } else {
        $repetir = productosParaRepetirPedido($Cpedido->ProductosPedido($idPedido), $pedido['idCliente'], $BDTpv);
        $temporal = $Cpedido->insertarDatosTemporal($_SESSION['usuarioTpv']['id'], $_SESSION['tiendaTpv']['idTienda'], date('Y-m-d'), array(), $repetir['productos'], $pedido['idCliente']);
        if (isset($temporal['error'])) {
            $respuesta['error'] = $temporal['error'];
        } else {
            $totales = recalculoTotales(json_decode(json_encode($repetir['productos'])));
            $Cpedido->modTotales($temporal['id'], round($totales['total'], 2), $totales['subivas']);
            $respuesta['id'] = $temporal['id'];
            $respuesta['bajas'] = $repetir['bajas'];
            if (count($repetir['bajas']) > 0) {
                $respuesta['avisoBajas'] = htmlAvisoBajasRepetir($Cpedido, $repetir['bajas'], $temporal['id']);
            }
        }
    }
}
