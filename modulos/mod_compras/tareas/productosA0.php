<?php
// Los productos de peso de un pedido guardado que se pueden dar por llegados a 0, con su stock, y la ventana que lo
// pregunta. Corre en el ámbito de tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['productos'] = array();
    $respuesta['html'] = '';
} else {
    $idPedido = intval($_POST['idPedido']);
    $CHojas = new ClaseHojasConteo();
    $respuesta['productos'] = $CHojas->productosDePesoDelPedido($idPedido, $Tienda['idTienda']);
    $respuesta['html'] = htmlVentanaProductosA0($idPedido, $respuesta['productos']);
}
