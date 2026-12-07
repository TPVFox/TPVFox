<?php
// La hoja de los productos de peso de un pedido que han llegado a 0: contada y terminada, y aplicada si quien guarda puede
// regularizar; con la ventana que dice lo que ha pasado. Corre en el ámbito de tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para crear hojas de conteo.', 'OK');
} else {
    $puedeAplicar = $ClasePermisos->getAccion('regularizar', array('modulo' => 'mod_producto', 'vista' => 'ListaProductos.php')) == 1;
    $productos = array();
    if (isset($_POST['productos'])) {
        $productos = (array) $_POST['productos'];
    }
    $CHojas = new ClaseHojasConteo();
    $hoja = $CHojas->hojaDeCeros(intval($_POST['idPedido']), $productos, $Usuario['id'], $Tienda['idTienda'], $puedeAplicar);
    if (empty($hoja['ok'])) {
        $respuesta['error'] = $CPed->montarAdvertencia('warning', htmlspecialchars($hoja['motivo']), 'OK');
    } else {
        $respuesta = $hoja;
        $respuesta['html'] = htmlVentanaHojaDeCeros(intval($hoja['id']), intval($hoja['aplicados']));
    }
}
