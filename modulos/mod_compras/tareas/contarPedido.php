<?php
// Contar desde un pedido de compras, guardado o en preparación: crea la hoja de conteo «De un pedido», o dice cuál es la
// que ya está abierta y lo que cambiaría actualizarla, con su ventana. Corre en el ámbito de tareas.php.
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
$idPedido = intval($_POST['idPedido']);
$idTemporal = intval($_POST['idTemporal']);
// Quien se encarga de la incidencia de la hoja: 0, sin asignar
$responsable = 0;
if (isset($_POST['responsable'])) {
    $responsable = intval($_POST['responsable']);
}
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para crear hojas de conteo.', 'OK');
} else {
    $CHojas = new ClaseHojasConteo();
    $contar = $CHojas->contarPedido($idPedido, $idTemporal, $Tienda['idTienda'], $Usuario['id'], $responsable);
    if (empty($contar['ok'])) {
        $respuesta['error'] = $CPed->montarAdvertencia('warning', htmlspecialchars($contar['motivo']), 'OK');
    } else {
        $respuesta = $contar;
        if (!$contar['creada']) {
            // Ya había una hoja abierta de este pedido: lo que haría actualizarla
            $diferencia = $CHojas->diferenciaConElPedido($idPedido, $idTemporal, $Tienda['idTienda']);
            $respuesta['anadidos'] = $diferencia['anadidos'];
            $respuesta['quitados'] = $diferencia['quitados'];
            $respuesta['html'] = htmlVentanaHojaDelPedido($idPedido, $idTemporal, $contar['id'], $diferencia['anadidos'], $diferencia['quitados']);
        }
    }
}
