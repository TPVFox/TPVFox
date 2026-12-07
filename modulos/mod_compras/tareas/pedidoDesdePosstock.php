<?php
// Del punto de pedido de POSStock al pedido del proveedor: los productos que llegan se añaden al pedido abierto sin
// tocar lo que ya tiene, o a un temporal nuevo. Nunca se guarda el pedido: se revisa y se guarda en su pantalla. Corre
// en el ámbito de tareas.php.
$idProveedor = 0;
if (isset($_POST['idProveedor'])) {
    $idProveedor = intval($_POST['idProveedor']);
}
$puedeCrear = $ClasePermisos->getAccion('Crear', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) == 1;
$abierto = pedidoAbiertoParaPosstock($CPed, $puedeCrear, $idProveedor);
if (isset($abierto['error'])) {
    $respuesta['error'] = $abierto['error'];
} else {
    $lineas = array();
    $recibidas = array();
    if (isset($_POST['lineas'])) {
        $recibidas = json_decode((string) $_POST['lineas'], true);
        if (!is_array($recibidas)) {
            $recibidas = array();
        }
    }
    foreach ($recibidas as $recibida) {
        if (isset($recibida['idArticulo']) && intval($recibida['idArticulo']) > 0) {
            $unidades = 0;
            if (isset($recibida['unidades'])) {
                $unidades = floatval($recibida['unidades']);
            }
            $lineas[] = array('idArticulo' => intval($recibida['idArticulo']), 'nunidades' => $unidades, 'estadoLinea' => 'Activo');
        }
    }
    if ($idProveedor <= 0 || count($lineas) === 0) {
        $respuesta['error'] = $CPed->montarAdvertencia('warning', 'No hay productos para el pedido.', 'OK');
    } else {
        // Cada producto como al añadirlo a mano, con el coste vigente del proveedor; los de baja, tachados
        $nuevos = productosParaRepetirPedido($lineas, $idProveedor, $BDTpv);
        $productosAbiertos = array();
        $tipo = '';
        if (isset($abierto['abierto'])) {
            $productosAbiertos = $abierto['productos'];
            $tipo = $abierto['abierto'];
        }
        $fusion = anadirLineasNuevasAlPedido($productosAbiertos, $nuevos['productos']);
        if ($tipo === 'temporal') {
            // El temporal abierto, con sus datos tal cual y las líneas nuevas detrás
            $datos = $abierto['datos'];
            $idTemporal = $datos['id'];
            $escrito = $CPed->modificarDatosPedidoTemporal($datos['idUsuario'], $datos['idTienda'], $datos['estadoPedPro'], substr($datos['Fecha'], 0, 10), $idTemporal, $fusion['productos']);
            $url = 'pedido.php?tActual=' . $idTemporal;
        } elseif ($tipo === 'pedido') {
            // El pedido guardado hoy se abre para editarlo, como desde el listado: su temporal «Sin Guardar»
            $datos = $abierto['datos'];
            $escrito = abrirPedidoGuardadoEnTemporal($CPed, $datos, $Tienda['idTienda'], $fusion['productos'], $idProveedor);
            if (!isset($escrito['error'])) {
                $idTemporal = $escrito['id'];
            }
            $url = 'pedido.php?id=' . $datos['id'] . '&accion=editar';
        } else {
            $escrito = $CPed->insertarDatosPedidoTemporal($Usuario['id'], $Tienda['idTienda'], 'Nuevo', date('Y-m-d'), $fusion['productos'], $idProveedor);
            $url = '';
            if (!isset($escrito['error'])) {
                $idTemporal = $escrito['id'];
                $url = 'pedido.php?tActual=' . $idTemporal;
            }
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
