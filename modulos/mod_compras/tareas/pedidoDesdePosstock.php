<?php
// Del punto de pedido de POSStock al pedido del proveedor (TQT/CC-2026-014). Corre en el ámbito de tareas.php.
//  - pedidoAbiertoProveedor: el pedido abierto del proveedor y sus productos, para marcarlos en POSStock.
//  - pedidoDesdePosstock: los productos que llegan se añaden al pedido abierto sin tocar lo que ya tiene, o a un
//    temporal nuevo. Nunca se guarda el pedido: se revisa y se guarda en su pantalla.
$idProveedor = intval($_POST['idProveedor'] ?? 0);
if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) != 1) {
    $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No tiene permiso para crear pedidos.', 'OK');
} else {
    $abierto = pedidoAbiertoDelProveedor($CPed, $idProveedor);
    if (isset($abierto['error'])) {
        // El detalle de la base, al registro; al usuario, el aviso
        error_log('mod_compras ' . $pulsado . ': ' . json_encode($abierto));
        $respuesta['error'] = $CPed->montarAdvertencia('danger', 'No se pudo consultar el pedido del proveedor.', 'OK');
    } elseif ($pulsado === 'pedidoAbiertoProveedor') {
        $respuesta['abierto'] = isset($abierto['abierto']) ? $abierto['abierto'] : false;
        if ($respuesta['abierto'] !== false) {
            $respuesta['numero'] = $abierto['numero'];
            $respuesta['idsArticulos'] = array_map('intval', array_column($abierto['productos'], 'idArticulo'));
        }
    } else {
        $lineas = array();
        $recibidas = json_decode((string) ($_POST['lineas'] ?? '[]'), true);
        foreach (is_array($recibidas) ? $recibidas : array() as $recibida) {
            if (intval($recibida['idArticulo'] ?? 0) > 0) {
                $lineas[] = array('idArticulo' => intval($recibida['idArticulo']), 'nunidades' => floatval($recibida['unidades'] ?? 0), 'estadoLinea' => 'Activo');
            }
        }
        if ($idProveedor <= 0 || count($lineas) === 0) {
            $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No hay productos para el pedido.', 'OK');
        } else {
            // Cada producto como al añadirlo a mano, con el coste vigente del proveedor; los de baja, tachados
            $nuevos = productosParaRepetirPedido($lineas, $idProveedor, $BDTpv);
            $fusion = anadirLineasNuevasAlPedido(isset($abierto['productos']) ? $abierto['productos'] : array(), $nuevos['productos']);
            $tipo = isset($abierto['abierto']) ? $abierto['abierto'] : '';
            if ($tipo === 'temporal') {
                // El temporal abierto, con sus datos tal cual y las líneas nuevas detrás
                $datos = $abierto['datos'];
                $idTemporal = $datos['id'];
                $escrito = $CPed->modificarDatosPedidoTemporal($datos['idUsuario'], $datos['idTienda'], $datos['estadoPedPro'], substr($datos['Fecha'], 0, 10), $idTemporal, $fusion['productos']);
                $url = 'pedido.php?tActual=' . $idTemporal;
            } elseif ($tipo === 'pedido') {
                // El pedido guardado hoy se abre para editarlo, como desde el listado: su temporal «Sin Guardar»
                $datos = $abierto['datos'];
                $escrito = $CPed->insertarDatosPedidoTemporal($datos['idUsuario'], $Tienda['idTienda'], 'Sin Guardar', substr($datos['Fecha'], 0, 10), $fusion['productos'], $idProveedor);
                if (!isset($escrito['error'])) {
                    $idTemporal = $escrito['id'];
                    $CPed->addNumRealTemporal($idTemporal, $datos['id']);
                    $escrito = $CPed->modEstadoPedido($datos['id'], 'Sin Guardar');
                }
                $url = 'pedido.php?id=' . $datos['id'] . '&accion=editar';
            } else {
                $escrito = $CPed->insertarDatosPedidoTemporal($Usuario['id'], $Tienda['idTienda'], 'Nuevo', date('Y-m-d'), $fusion['productos'], $idProveedor);
                if (!isset($escrito['error'])) {
                    $idTemporal = $escrito['id'];
                }
                $url = isset($idTemporal) ? 'pedido.php?tActual=' . $idTemporal : '';
            }
            if (isset($escrito['error'])) {
                error_log('mod_compras pedidoDesdePosstock: ' . json_encode($escrito));
                $respuesta['error'] = $CPed->montarAdvertencia('danger', 'No se pudo hacer el pedido.', 'OK');
            } else {
                $totales = $CPed->recalculoTotales($fusion['productos']);
                $CPed->modTotales($idTemporal, round($totales['total'], 2), $totales['subivas']);
                $respuesta['url'] = $url;
                $respuesta['anadidos'] = $fusion['anadidos'];
                $respuesta['yaEstaban'] = $fusion['yaEstaban'];
                $respuesta['bajas'] = array_values(array_intersect($nuevos['bajas'], $fusion['anadidos']));
            }
        }
    }
}
