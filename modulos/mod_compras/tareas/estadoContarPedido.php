<?php
// La ventana de «Contar» del listado de pedidos de compras: si el pedido tiene una hoja abierta y lo que cambiaría
// actualizarla, y las personas que se pueden elegir para encargarse del conteo. No crea nada. Corre en el ámbito de
// tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para crear hojas de conteo.', 'OK');
} else {
    $CHojas = new ClaseHojasConteo();
    $estado = $CHojas->estadoDelPedido(intval($_POST['idPedido']), intval($_POST['idTemporal']), $Tienda['idTienda']);
    if (empty($estado['ok'])) {
        $respuesta['error'] = $CPed->montarAdvertencia('warning', htmlspecialchars($estado['motivo']), 'OK');
    } else {
        $respuesta['ok'] = true;
        $respuesta['hoja'] = $estado['hoja'];
        $respuesta['personas'] = $CHojas->personasParaContar();
    }
}
