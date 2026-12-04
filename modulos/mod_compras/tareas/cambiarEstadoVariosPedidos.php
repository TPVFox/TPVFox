<?php
// Cambia el estado de los pedidos marcados en el listado. Si alguno tiene un temporal abierto, no cambia nada y
// devuelve cuáles, con la pregunta, para preguntar antes; si uno no se puede cambiar, no cambia ninguno. Corre en el
// ámbito de tareas.php.
$estado = isset($_POST['estado']) ? $_POST['estado'] : '';
$idsPedidos = array();
if (isset($_POST['ids']) && is_array($_POST['ids'])) {
    foreach ($_POST['ids'] as $id) {
        $idsPedidos[] = intval($id);
    }
}
if ($ClasePermisos->getAccion('CambiarEstado', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para cambiar el estado.', 'OK');
} elseif (!in_array($estado, estadosPedidoCompras(), true)) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'El estado no es válido.', 'OK');
} else {
    $comprobacion = array('temporales' => array());
    if (!isset($_POST['confirmado']) || $_POST['confirmado'] != 1) {
        $comprobacion = pedidosConTemporal($CPed, $idsPedidos);
    }
    if (isset($comprobacion['error'])) {
        $respuesta['error'] = $comprobacion['error'];
    } elseif (count($comprobacion['temporales']) > 0) {
        $respuesta['temporales'] = $comprobacion['temporales'];
        $respuesta['pregunta'] = htmlPreguntaTemporales($CPed, $comprobacion['temporales']);
    } else {
        $cambio = cambiarEstadoPedidos($CPed, $idsPedidos, $estado);
        if (isset($cambio['error'])) {
            $respuesta['error'] = $cambio['error'];
        }
    }
}
