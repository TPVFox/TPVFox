<?php
// La hoja de los productos de peso de un pedido que han llegado a 0: contada y terminada, y aplicada si quien guarda puede
// regularizar. Corre en el ámbito de tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['error'] = 'No tiene permiso para crear hojas de conteo.';
} else {
    $puedeAplicar = $ClasePermisos->getAccion('regularizar', array('modulo' => 'mod_producto', 'vista' => 'ListaProductos.php')) == 1;
    $productos = isset($_POST['productos']) ? (array) $_POST['productos'] : array();
    $hoja = (new ClaseHojasConteo())->hojaDeCeros(intval($_POST['idPedido']), $productos, $Usuario['id'], $Tienda['idTienda'], $puedeAplicar);
    if (empty($hoja['ok'])) {
        $respuesta['error'] = $hoja['motivo'];
    } else {
        $respuesta = $hoja;
    }
}
