<?php
// Los productos de peso de un pedido guardado que se pueden dar por llegados a 0, con su stock. Corre en el ámbito de
// tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['productos'] = array();
} else {
    $CHojas = new ClaseHojasConteo();
    $respuesta['productos'] = $CHojas->productosDePesoDelPedido(intval($_POST['idPedido']), $Tienda['idTienda']);
}
