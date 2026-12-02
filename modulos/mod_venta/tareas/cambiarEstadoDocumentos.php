<?php
// Cambia el estado de los documentos marcados en el listado. Si alguno tiene un temporal abierto, no cambia nada y
// devuelve cuáles, para preguntar antes. Corre en el ámbito de tareas.php, que da $permisosEstado y $vistasListado.
$respuesta = array();
$dedonde = isset($_POST['dedonde']) ? $_POST['dedonde'] : '';
$estado = isset($_POST['estado']) ? $_POST['estado'] : '';
$ids = array();
if (isset($_POST['ids']) && is_array($_POST['ids'])) {
    foreach ($_POST['ids'] as $id) {
        $ids[] = intval($id);
    }
}
$documentos = array('pedido' => $Cpedido, 'albaran' => $CalbAl, 'factura' => $CFac);
if (!isset($vistasListado[$dedonde]) || $ClasePermisos->getAccion($permisosEstado[$dedonde], array('modulo' => 'mod_venta', 'vista' => $vistasListado[$dedonde])) != 1) {
    $respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'No tiene permiso para cambiar el estado.', 'OK');
} elseif (!in_array($estado, array('Guardado', 'Sin guardar', 'Procesado'), true)) {
    $respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'El estado no es válido.', 'OK');
} else {
    $Cdocumento = $documentos[$dedonde];
    $temporales = array();
    if (!isset($_POST['confirmado']) || $_POST['confirmado'] != 1) {
        foreach ($ids as $id) {
            if (count($Cdocumento->TodosTemporal($id)) > 0) {
                $temporales[] = $id;
            }
        }
    }
    if (count($temporales) > 0) {
        $respuesta['temporales'] = $temporales;
        $respuesta['pregunta'] = htmlPreguntaTemporales($Cpedido, $dedonde, $temporales);
    } else {
        foreach ($ids as $id) {
            if (!isset($respuesta['error'])) {
                if ($dedonde == 'pedido') {
                    $modEstado = $Cpedido->ModificarEstadoPedido($id, $estado);
                } elseif ($dedonde == 'albaran') {
                    $modEstado = $CalbAl->ModificarEstadoAlbaran($id, $estado);
                } else {
                    $modEstado = $CFac->modificarEstado($id, $estado);
                }
                if (isset($modEstado['error'])) {
                    $respuesta['error'] = $modEstado['error'];
                }
            }
        }
    }
}
