<?php
// La ventana de «Contar» del listado de pedidos de compras: sin un pedido, que se elija uno; con él, si tiene una hoja
// abierta y lo que cambiaría actualizarla, o las personas que se pueden elegir para encargarse del conteo. No crea
// nada. Corre en el ámbito de tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para crear hojas de conteo.', 'OK');
} elseif (intval($_POST['idPedido']) <= 0) {
    // Sin un solo pedido marcado: la lista de hojas, solo a quien puede abrirla
    $permisoLista = $ClasePermisos->comprobarPermisos($ClasePermisos->permisos, 'mod_producto', 'ListaArticulosRegularizacion.php');
    $respuesta['html'] = htmlVentanaElegirPedido($permisoLista['permiso'] == 'Ok');
} else {
    $idPedido = intval($_POST['idPedido']);
    $CHojas = new ClaseHojasConteo();
    $estado = $CHojas->estadoDelPedido($idPedido, intval($_POST['idTemporal']), $Tienda['idTienda']);
    if (empty($estado['ok'])) {
        $respuesta['error'] = $CPed->montarAdvertencia('warning', htmlspecialchars($estado['motivo']), 'OK');
    } else {
        $respuesta['ok'] = true;
        $respuesta['hoja'] = $estado['hoja'];
        $respuesta['personas'] = $CHojas->personasParaContar();
        if ($estado['hoja'] === null) {
            $respuesta['html'] = htmlVentanaResponsableConteo($idPedido, $respuesta['personas']);
        } else {
            $hoja = $estado['hoja'];
            $respuesta['html'] = htmlVentanaHojaDelPedido($idPedido, 0, $hoja['id'], $hoja['anadidos'], $hoja['quitados']);
        }
    }
}
