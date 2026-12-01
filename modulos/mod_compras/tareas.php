<?php

include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
include_once $URLCom . '/configuracion.php';
include_once $URLCom . '/modulos/mod_compras/tareas.php';
include_once $URLCom . '/modulos/mod_compras/funciones.php';
include_once $URLCom . '/modulos/mod_compras/clases/pedidosCompras.php';
include_once $URLCom . '/modulos/mod_compras/clases/albaranesCompras.php';
include_once $URLCom . '/modulos/mod_compras/clases/facturasCompras.php';
include_once $URLCom . '/clases/Proveedores.php';
include_once $URLCom . '/clases/articulos.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
include_once $URLCom . '/controllers/parametros.php';
include_once $URLCom . '/controllers/Controladores.php';

$pulsado = $_POST['pulsado'];


$CIncidencia = new ClaseIncidencia($BDTpv);
$CProveedores = new Proveedores($BDTpv);
$CPed = new PedidosCompras($BDTpv);
$CAlb = new AlbaranesCompras($BDTpv);
$CFac = new FacturasCompras($BDTpv);
$CArticulos = new Articulos($BDTpv);
$respuesta = array();
switch ($pulsado) {
    case 'abririncidencia':
        // La ventana de incidencia, con el origen de este módulo
        $respuesta = $CIncidencia->abrirDesde('mod_compras', $_POST, $ClasePermisos);
        break;

    case 'abrirIncidenciasAdjuntas':
        $idReal = $_POST['id'];
        $modulo = $_POST['modulo'];
        $dedonde = $_POST['dedonde'];
        $datosIncidencia = $CIncidencia->incidenciasDelDocumento($idReal, $modulo,  $dedonde);
        if (isset($datosIncidencia['error'])) {
            $respuesta['error'] = $datosIncidencia['error'];
            $respuesta['consulta'] = $datosIncidencia['consulta'];
        } else {
            $html = modalIncidenciasAdjuntas($datosIncidencia);
            $respuesta['html'] = $html;
        }
        break;

    case 'addPedidoTemporal';
        include_once  $URLCom . '/modulos/mod_compras/tareas/addPedidoTemporal.php';
        break;

    case 'repetirPedido':
        // Un temporal nuevo con el proveedor y los productos y las unidades de un pedido, al coste vigente.
        // Nunca el pedido: se revisa y se guarda en la pantalla del pedido.
        if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) != 1) {
            $respuesta['error'] = 'No tiene permiso para crear pedidos.';
            break;
        }
        $idPedido = intval($_POST['id']);
        $pedido = $CPed->datosPedido($idPedido);
        if (!isset($pedido['idProveedor'])) {
            $respuesta['error'] = 'No se encuentra el pedido.';
            break;
        }
        $repetir = productosParaRepetirPedido($CPed->ProductosPedido($idPedido), $pedido['idProveedor'], $BDTpv);
        $temporal = $CPed->insertarDatosPedidoTemporal($Usuario['id'], $Tienda['idTienda'], 'Nuevo', date('Y-m-d'), $repetir['productos'], $pedido['idProveedor']);
        if (isset($temporal['error'])) {
            $respuesta['error'] = $temporal['error'];
            break;
        }
        $totales = $CPed->recalculoTotales($repetir['productos']);
        $CPed->modTotales($temporal['id'], round($totales['total'], 2), $totales['subivas']);
        $respuesta['id'] = $temporal['id'];
        $respuesta['bajas'] = $repetir['bajas'];
        break;

    case 'addAlbaranTemporal':
        include_once  $URLCom . '/modulos/mod_compras/tareas/addAlbaranTemporal.php';
        break;

    case 'addFacturaTemporal':
        include_once  $URLCom . '/modulos/mod_compras/tareas/addFacturaTemporal.php';
        break;

    case 'addProveedorArticulo':
        include_once  $URLCom . '/modulos/mod_compras/tareas/addProveedorArticulo.php';
        break;

    case 'buscarAdjunto':
        include_once  $URLCom . '/modulos/mod_compras/tareas/buscarAdjunto.php';
        break;

    case 'buscarProveedor':
        include_once  $URLCom . '/modulos/mod_compras/tareas/buscarProveedor.php';
        break;

    case 'buscarProductos':
        include_once  $URLCom . '/modulos/mod_compras/tareas/buscarProducto.php';
        break;

    case 'cancelarTemporal':
        // @Objetivo: cancelar el archivo temporal , cuando cancelamos un temporal muestra de primeros una alert
        //donde aceptamos en caso de querrer eliminar, a  continuación dependiendo de del archivo donde estemos
        //situados ejecuta su función
        // @Retorno: en principio devuelve un array vacio a no ser que se tenga un error en la función ejecutada
        $idTemporal = $_POST['idTemporal'];
        $dedonde = $_POST['dedonde'];
        $respuesta = array();
        switch ($dedonde) {
            case 'pedido':
                $cancelar = cancelarPedido($idTemporal, $BDTpv);
                $respuesta = $cancelar;
                break;
            case 'albaran':
                $cancelar = cancelarAlbaran($idTemporal, $BDTpv);
                $respuesta = $cancelar;
                break;
            case 'factura':
                $cancelar = cancelarFactura($idTemporal, $BDTpv);
                $respuesta = $cancelar;
                break;
        }

        break;

    case 'cambiarEstadoVariosAlbaranes':
        $idsAlbaranes = $_POST['ids'];
        $estado = $_POST['estado'];
        if (is_array($idsAlbaranes) && $estado !== '0') {
            foreach ($idsAlbaranes as $id) {
                $respuesta[] = $CAlb->modEstadoAlbaran($id, $estado);
            }
        }

        break;

    case 'comprobarAdjunto':
        include_once  $URLCom . '/modulos/mod_compras/tareas/comprobarAdjunto.php';
        break;

    case 'datosImprimir':
        include_once $URLCom . '/modulos/mod_compras/tareas/imprimirDocumento.php';
        $margen_top_caja_texto = 56;
        include_once $URLCom . '/controllers/planImprimir.php';
        $respuesta = $rutatmp . '/' . $nombreTmp;
        break;
    case 'obtenerFormularioEmail':
        $id = $_POST['id'];
        $dedonde = $_POST['dedonde'];
        $idTienda = $_POST['idTienda'];
        $destinatario = $_POST['destinatario'];
        // ===========    Configuracion =================== //
        $ClasesParametros = new ClaseParametros('parametros.xml');
        $parametros = $ClasesParametros->getRoot();
        $conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
        $conf_email = array(
            'asunto' => $conf_defecto['email']['0']->valor,
            'body'   => $conf_defecto['email']['1']->valor
        );
        $conf_email['asunto'] = str_replace('%', $id, $conf_email['asunto']);
        // === FIN CARGA CONFIGURACION === //

        $htmlFormulario = array();

        $htmlFormulario['html'] = htmlFormularioEmail($destinatario, $conf_email, $id, $dedonde, $idTienda);
        $respuesta = $htmlFormulario;

        break;

    case 'enviarEmail':
        // Enviar un pedido por correo pide su permiso, el mismo con el que el listado ofrece el sobre
        if ($ClasePermisos->getAccion('EnviarPedidoEmail', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) != 1) {
            $respuesta = array('error' => 'No tiene permiso para enviar pedidos por correo.');
            break;
        }
        include_once  $URLCom . '/modulos/mod_compras/tareas/enviarEmail.php';

        break;

    case 'eliminarTemporal':
        // @Objetivo:
        // Cuando pulsamos en icono eliminar pedido temporal en listado de pedidos,albaranes y facturas..
        $id = $_POST['id_temporal'];
        $dedonde = $_POST['dedonde'];
        if ($dedonde === 'ListadoPedidos') {
            $respuesta = $CPed->eliminarTemporal($id);
        } else {
            if ($dedonde === 'ListadoAlbaranes') {
                $respuesta = $CAlb->eliminarTemporal($id);
            } else {
                // Si no entro en ninguna de la opciones.
                $respuesta['error'] = 'No se ejecuto.';
            }
        }
        break;
    case 'modalImportarAlbaranes':
        //@ Objetivo:
        // Mostrar el modal para importar albaranes de proveedor
        include_once  $URLCom . '/modulos/mod_compras/importarAlbaranes.php';
        $html = modalImportarAlbaranes();
        $respuesta['html'] = $html;
        break;

    case 'modalCambioAno':
        include_once  $URLCom . '/modulos/mod_compras/importarAlbaranes.php';
        $html = modalCambioAno();
        $respuesta['html'] = $html;;
        break;
    
    case 'importarAlbaranCierreAno':
        // Importar un albarán pide su permiso, el mismo con el que el listado ofrece importar
        if ($ClasePermisos->getAccion('Importar', array('modulo' => 'mod_compras', 'vista' => 'albaranesListado.php')) != 1) {
            $respuesta = array('ok' => false, 'message' => 'No tiene permiso para importar albaranes.', 'error' => 'No tiene permiso para importar albaranes.');
            break;
        }
        include_once  $URLCom . '/modulos/mod_compras/tareas/importarAlbaranCierreAno.php';
        break;

    case 'htmlAgregarFilaAdjunto':
        //@ Objetivo:
        // Agregar la fila con los datos del albaran o pedido adjunto
        // en caja superior, donde se añade adjuntos.
        $res = lineaAdjunto($_POST['datos'], $_POST['dedonde']);
        $respuesta['html'] = $res['html'];
        break;

    case 'htmlAgregarFilasProductos':
        //@ Objetivo:
        //Agrega las filas de productos , para insertar en vista productos.
        //@ Parametros:
        // $_POST[Productos] -> Es un strign ( json con array de los productos)
        $productos = json_decode($_POST['productos'], true);
        $dedonde = $_POST['dedonde'];
        $respuesta = array('html' => "");
        if ($_POST['cabecera'] !== 'NO') {
            // Controlo si hay viene de un adjunto.
            // Mira que el adjunto puedo tener solo un producto, por ello no podemos controlar numero productos.
            //OBjetivo: agregar la fila con los datos del albaran o pedido adjunto
            $html = htmlDatosAdjuntoProductos($_POST['cabecera'], $dedonde);
            $respuesta['html'] .= $html;
        }
        foreach ($productos as $producto) {
            // $producto puede ser un array con todos datos del producto o simplemente el primer campo de un producto.
            // por lo que si $producto no es array , quiere decir que $productos ( es solo un producto).
            if (!is_array($producto)) {
                $res = htmlLineaProducto($productos, $dedonde);
                $respuesta['html'] .= $res['html'];
                break;
            } else {
                $res = htmlLineaProducto($producto, $dedonde);
                $respuesta['html'] .= $res['html'];
            }
        }
        break;

    case 'insertarImporte':
        // Añadir un importe a una factura es modificarla: pide ese permiso
        if ($ClasePermisos->getAccion('Modificar', array('modulo' => 'mod_compras', 'vista' => 'facturasListado.php')) != 1) {
            $respuesta = array('error' => 'No tiene permiso para modificar facturas.');
            break;
        }
        include_once  $URLCom . '/modulos/mod_compras/tareas/insertarImporte.php';
        break;

    case 'modalAlbaranesCambioEstado':
        $respuesta['html'] = modalSelectEstadoAlbaranes();
        break;

    case 'modalPedidosCambioEstado':
        // La ventana de «Cambiar estado» del listado de pedidos
        if ($ClasePermisos->getAccion('CambiarEstado', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) != 1) {
            $respuesta['error'] = 'No tiene permiso para cambiar el estado.';
            break;
        }
        $respuesta['html'] = modalSelectEstadoPedidos();
        break;

    case 'cambiarEstadoVariosPedidos':
        // Cambia el estado de los pedidos marcados en el listado.
        // Si alguno tiene un temporal abierto, no cambia nada y devuelve cuáles, para preguntar antes.
        if ($ClasePermisos->getAccion('CambiarEstado', array('modulo' => 'mod_compras', 'vista' => 'pedidosListado.php')) != 1) {
            $respuesta['error'] = 'No tiene permiso para cambiar el estado.';
            break;
        }
        $estado = isset($_POST['estado']) ? $_POST['estado'] : '';
        if (!in_array($estado, array('Guardado', 'Sin Guardar', 'Facturado'), true)) {
            $respuesta['error'] = 'El estado no es válido.';
            break;
        }
        $idsPedidos = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : array();
        if (!isset($_POST['confirmado']) || $_POST['confirmado'] != 1) {
            $temporales = array();
            foreach ($idsPedidos as $id) {
                if (count($CPed->TodosTemporal($id)) > 0) {
                    $temporales[] = $id;
                }
            }
            if (count($temporales) > 0) {
                $respuesta['temporales'] = $temporales;
                break;
            }
        }
        foreach ($idsPedidos as $id) {
            $modEstado = $CPed->modEstadoPedido($id, $estado);
            if (isset($modEstado['error'])) {
                $respuesta['error'] = $modEstado['error'];
                break;
            }
        }
        break;

    case 'modificarEstado':
        //@Objetivo:
        //Modificar el estado adjunto dependiento de donde venga
        //@Parámetros que recibe:
        //id -> id que recibimos , puede ser id de pedido o id de albaran
        //dedonde->Para poder filtrar que función tenemos que ejecutar
        $estado = $_POST['estado'];
        if ($_POST['dedonde'] == "albaran") {
            $modEstado = $CPed->modEstadoPedido($_POST['id'], $estado);
            if (isset($mosEstado['error'])) {
                $respuesta['error'] = $mosEstado['error'];
                $respuesta['consulta'] = $modEstado['consulta'];
            }
        }
        if ($_POST['dedonde'] == "factura") {
            $modEstado = $CAlb->modEstadoAlbaran($_POST['id'], $estado);
            if (isset($mosEstado['error'])) {
                $respuesta['error'] = $mosEstado['error'];
                $respuesta['consulta'] = $modEstado['consulta'];
            }
        }
        break;

    case 'nuevaIncidencia':
        $respuesta = $CIncidencia->guardarDesde('mod_compras', $_POST, $ClasePermisos);
        break;
    case 'datosExportarXML':
        include_once  $URLCom . '/modulos/mod_compras/tareas/exportarAlbaran.php';
        break;

    default:
        // @ Objetivo:
        // marcar posible error.
        error_log('Tarea compras case no encontrado:' . $pulsado);
}
echo json_encode($respuesta);
return $respuesta;
