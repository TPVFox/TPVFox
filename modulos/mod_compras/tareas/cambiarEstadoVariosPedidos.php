<?php
// Cambia el estado de los pedidos marcados en el listado. Si alguno tiene un temporal abierto, no cambia nada y
// devuelve cuáles, con la pregunta, para preguntar antes. Corre en el ámbito de tareas.php.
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
    $temporales = array();
    if (!isset($_POST['confirmado']) || $_POST['confirmado'] != 1) {
        foreach ($idsPedidos as $id) {
            if (count($CPed->TodosTemporal($id)) > 0) {
                $temporales[] = $id;
            }
        }
    }
    if (count($temporales) > 0) {
        $respuesta['temporales'] = $temporales;
        $respuesta['pregunta'] = htmlPreguntaTemporales($CPed, $temporales);
    } else {
        foreach ($idsPedidos as $id) {
            if (!isset($respuesta['error'])) {
                $modEstado = $CPed->modEstadoPedido($id, $estado);
                if (isset($modEstado['error'])) {
                    // El detalle de la base, al registro; al usuario, el aviso
                    error_log('mod_compras cambiarEstadoVariosPedidos: ' . json_encode($modEstado['error']));
                    $respuesta['error'] = $CPed->montarAdvertencia('danger', 'No se pudo cambiar el estado del pedido ' . $id . '.', 'OK');
                }
            }
        }
    }
}
