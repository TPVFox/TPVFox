<?php
// El pedido abierto de un proveedor y sus productos, para marcarlos en el punto de pedido de POSStock. Corre en el
// ámbito de tareas.php.
$idProveedor = 0;
if (isset($_POST['idProveedor'])) {
    $idProveedor = intval($_POST['idProveedor']);
}
$puedeCrear = $ClasePermisos->getAccion('Crear', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) == 1;
$abierto = pedidoAbiertoParaPosstock($CPed, $puedeCrear, $idProveedor);
if (isset($abierto['error'])) {
    $respuesta['error'] = $abierto['error'];
} elseif (isset($abierto['abierto'])) {
    $respuesta['abierto'] = $abierto['abierto'];
    $respuesta['numero'] = $abierto['numero'];
    $respuesta['idsArticulos'] = array();
    foreach ($abierto['productos'] as $producto) {
        $respuesta['idsArticulos'][] = intval($producto['idArticulo']);
    }
} else {
    $respuesta['abierto'] = false;
}
