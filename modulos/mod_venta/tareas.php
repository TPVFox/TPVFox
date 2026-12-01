<?php
/* Fichero de tareas a realizar.
 *
 *
 * Con el switch al final y variable $pulsado
 *
 *  */
/* ===============  REALIZAMOS CONEXIONES  ===============*/
$pulsado = $_POST['pulsado'];
include_once("./../../inicial.php");
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
include_once $URLCom . '/configuracion.php';
include_once $URLCom . '/modulos/mod_venta/funciones.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
include_once $URLCom . '/modulos/mod_venta/clases/pedidosVentas.php';
include_once $URLCom . '/modulos/mod_venta/clases/albaranesVentas.php';
include_once $URLCom . '/modulos/mod_venta/clases/facturasVentas.php';
include_once $URLCom . '/clases/cliente.php';

$CIncidencia = new ClaseIncidencia($BDTpv);
$Cpedido = new PedidosVentas($BDTpv);
$CalbAl = new AlbaranesVentas($BDTpv);
$Ccliente = new Cliente($BDTpv);
$CFac = new FacturasVentas($BDTpv);
switch ($pulsado) {
	case 'abririncidencia':
		// La ventana de incidencia, con el origen de este módulo
		$respuesta = $CIncidencia->abrirDesde('mod_ventas', $_POST, $ClasePermisos);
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

	case 'anhadirPedidoTemp':
		// Su fichero se borró y nadie la llama: se dice
		$respuesta = array('error' => 'La operación ya no existe.');
		break;

	case 'repetirPedido':
		// Un temporal nuevo con el cliente y los productos y las unidades de un pedido, al precio vigente.
		// Nunca el pedido: se revisa y se guarda en la pantalla del pedido.
		$respuesta = array();
		if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_venta', 'vista' => 'pedidosListado.php')) != 1) {
			$respuesta['error'] = 'No tiene permiso para crear pedidos.';
			break;
		}
		$idPedido = intval($_POST['id']);
		$pedido = $Cpedido->datosPedido($idPedido);
		if (!isset($pedido['idCliente'])) {
			$respuesta['error'] = 'No se encuentra el pedido.';
			break;
		}
		$repetir = productosParaRepetirPedido($Cpedido->ProductosPedido($idPedido), $pedido['idCliente'], $BDTpv);
		$temporal = $Cpedido->insertarDatosTemporal($_SESSION['usuarioTpv']['id'], $_SESSION['tiendaTpv']['idTienda'], date('Y-m-d'), array(), $repetir['productos'], $pedido['idCliente']);
		if (isset($temporal['error'])) {
			$respuesta['error'] = $temporal['error'];
			break;
		}
		$totales = recalculoTotales(json_decode(json_encode($repetir['productos'])));
		$Cpedido->modTotales($temporal['id'], round($totales['total'], 2), $totales['subivas']);
		$respuesta['id'] = $temporal['id'];
		$respuesta['bajas'] = $repetir['bajas'];
		break;

	case 'anhadirTemporal':
		include_once $URLCom . '/modulos/mod_venta/tareas/AddTemporal.php';
		break;

	case 'buscarProductos':
		include_once $URLCom . '/modulos/mod_venta/tareas/BuscarProductos.php';
		break;

	case 'buscarClientes':
		include_once $URLCom . '/modulos/mod_venta/tareas/BuscarClientes.php';
		break;

	case 'buscarPedido':
		// Su fichero se borró y nadie la llama: se dice
		$respuesta = array('error' => 'La operación ya no existe.');
		break;

	case 'buscarAdjunto':
		include_once $URLCom . '/modulos/mod_venta/tareas/BuscarAdjunto.php';
		break;

	case 'cancelarTemporal':
		$idTemporal = $_POST['idTemporal'];
		$dedonde = $_POST['dedonde'];
		$respuesta = array();
		switch ($dedonde) {
			case 'pedido':
				$cancelar = cancelarPedido($idTemporal, $BDTpv);
				break;
			case 'albaran':
				$cancelar = cancelarAlbaran($idTemporal, $BDTpv);
				break;
			case 'factura':
				$cancelar = cancelarFactura($idTemporal, $BDTpv);
				break;
		}
		$respuesta = $cancelar;
		break;

	case 'comprobarAlbaran':
		include_once $URLCom . '/modulos/mod_venta/tareas/comprobarAdjunto.php';
		break;

	case 'htmlAgregarFilaAdjunto':
		// @ Objetivo:
		// Devuelve el html de la fila del pedido y permitimos borrar fila,
		// ya que si permitimos añadir, tambien permitimos eliminar.
		$html = htmlLineaAdjunto($_POST['datos'], $_POST['dedonde'], 'editar');
		$respuesta['html'] = $html;
		break;

	case 'htmlAgregarFilasProductos':
		// @ Objetivo:
		//HTML mostrar las lineas de productos
		$productos = $_POST['productos']; // (array) Un array de varios productos, o un array de un producto..
		$dedonde = $_POST['dedonde'];
		$respuesta = array('html' => '');
		foreach ($productos as $producto) {
			if (!is_array($producto)) {
				// Si no es un array, es un producto, por lo que se hace linea productos ( que es uno solo )
				// por lo que permitimos editarlo, ya que desde tarea, solo es cuando estamos editando.
				$res = htmlLineaProductos($productos, $dedonde, 'editar');
				$respuesta['html'] = $res;
				break;
			} else {
				//Como es un array de productos ejecutamos foreach
				$res = htmlLineaProductos($producto, $dedonde);
				$respuesta['html'] .= $res;
			}
			$respuesta['productos'] = $productos;
		}
		break;

	case 'modificarEstadoDocumento':
		// @ Objetivo:
		//Modificar el estado de un pedido, albaran o factura.
		$dedonde        = $_POST['dedonde'];
		$idDocumento    = $_POST['idModificar'];
		$estado         = $_POST['estado'];
		$respuesta      = array();
		if ($dedonde == 'pedido') {
			$modEstado = $Cpedido->ModificarEstadoPedido($idDocumento, $estado);
		}
		if ($dedonde == 'factura') {
			$modEstado = $CFac->modificarEstado($idDocumento, $estado);
		}
		if ($dedonde == 'albaran') {
			$modEstado = $CalbAl->ModificarEstadoAlbaran($idDocumento, $estado);
		}
		if (isset($modEstado['error'])) {
			$respuesta['error'] = $modEstado['error'];
			$respuesta['consulta'] = $modEstado['consulta'];
		}
		break;

	case 'modalCambioEstado':
		// La ventana de «Cambiar estado» de los listados
		$respuesta = array();
		$dedonde = isset($_POST['dedonde']) ? $_POST['dedonde'] : '';
		$permisos = array('pedido' => 'CambiarEstadoPedido', 'albaran' => 'CambiarEstadoAlbaran', 'factura' => 'CambiarEstadoFactura');
		$vistas = array('pedido' => 'pedidosListado.php', 'albaran' => 'albaranesListado.php', 'factura' => 'facturasListado.php');
		if (!isset($vistas[$dedonde]) || $ClasePermisos->getAccion($permisos[$dedonde], array('modulo' => 'mod_venta', 'vista' => $vistas[$dedonde])) != 1) {
			$respuesta['error'] = 'No tiene permiso para cambiar el estado.';
			break;
		}
		$respuesta['html'] = htmlCambioEstado($dedonde);
		break;

	case 'cambiarEstadoDocumentos':
		// Cambia el estado de los documentos marcados en el listado.
		// Si alguno tiene un temporal abierto, no cambia nada y devuelve cuáles, para preguntar antes.
		$respuesta = array();
		$dedonde = isset($_POST['dedonde']) ? $_POST['dedonde'] : '';
		$permisos = array('pedido' => 'CambiarEstadoPedido', 'albaran' => 'CambiarEstadoAlbaran', 'factura' => 'CambiarEstadoFactura');
		$vistas = array('pedido' => 'pedidosListado.php', 'albaran' => 'albaranesListado.php', 'factura' => 'facturasListado.php');
		if (!isset($vistas[$dedonde]) || $ClasePermisos->getAccion($permisos[$dedonde], array('modulo' => 'mod_venta', 'vista' => $vistas[$dedonde])) != 1) {
			$respuesta['error'] = 'No tiene permiso para cambiar el estado.';
			break;
		}
		$estado = isset($_POST['estado']) ? $_POST['estado'] : '';
		if (!in_array($estado, array('Guardado', 'Sin guardar', 'Procesado'), true)) {
			$respuesta['error'] = 'El estado no es válido.';
			break;
		}
		$ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : array();
		if ($dedonde == 'pedido') {
			$Cdocumento = $Cpedido;
		}
		if ($dedonde == 'albaran') {
			$Cdocumento = $CalbAl;
		}
		if ($dedonde == 'factura') {
			$Cdocumento = $CFac;
		}
		if (!isset($_POST['confirmado']) || $_POST['confirmado'] != 1) {
			$temporales = array();
			foreach ($ids as $id) {
				if (count($Cdocumento->TodosTemporal($id)) > 0) {
					$temporales[] = $id;
				}
			}
			if (count($temporales) > 0) {
				$respuesta['temporales'] = $temporales;
				break;
			}
		}
		foreach ($ids as $id) {
			if ($dedonde == 'pedido') {
				$modEstado = $Cpedido->ModificarEstadoPedido($id, $estado);
			}
			if ($dedonde == 'albaran') {
				$modEstado = $CalbAl->ModificarEstadoAlbaran($id, $estado);
			}
			if ($dedonde == 'factura') {
				$modEstado = $CFac->modificarEstado($id, $estado);
			}
			if (isset($modEstado['error'])) {
				$respuesta['error'] = $modEstado['error'];
				break;
			}
		}
		break;

	case 'obtenerFormularioEmail':
		// La ventana para enviar por correo al cliente su pedido, albarán o factura
		$respuesta = array();
		$dedonde = isset($_POST['dedonde']) ? $_POST['dedonde'] : '';
		$vistas = array('pedido' => 'pedidosListado.php', 'albaran' => 'albaranesListado.php', 'factura' => 'facturasListado.php');
		if (!isset($vistas[$dedonde]) || $ClasePermisos->getAccion('EnviarEmail', array('modulo' => 'mod_venta', 'vista' => $vistas[$dedonde])) != 1) {
			$respuesta['error'] = 'No tiene permiso para enviar documentos por correo.';
			break;
		}
		$destinatario = correoClienteDocumento($dedonde, $_POST['id'], $BDTpv);
		if ($destinatario === '') {
			$respuesta['error'] = 'El cliente no tiene correo en su ficha.';
			break;
		}
		include_once $URLCom . '/controllers/parametros.php';
		$ClasesParametros = new ClaseParametros($URLCom . '/modulos/mod_venta/parametros.xml');
		$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
		$conf_email = textosCorreoDocumento($conf_defecto, $dedonde, numeroDocumentoVenta($dedonde, $_POST['id'], $BDTpv));
		$respuesta['html'] = htmlFormularioEmail($destinatario, $conf_email, $_POST['id'], $dedonde);
		break;

	case 'enviarEmail':
		// Envía el documento al correo de la ficha del cliente, con el PDF de imprimir
		$respuesta = array();
		$dedonde = isset($_POST['dedonde']) ? $_POST['dedonde'] : '';
		$vistas = array('pedido' => 'pedidosListado.php', 'albaran' => 'albaranesListado.php', 'factura' => 'facturasListado.php');
		if (!isset($vistas[$dedonde]) || $ClasePermisos->getAccion('EnviarEmail', array('modulo' => 'mod_venta', 'vista' => $vistas[$dedonde])) != 1) {
			$respuesta['error'] = 'No tiene permiso para enviar documentos por correo.';
			break;
		}
		$id = intval($_POST['id']);
		$destinatario = correoClienteDocumento($dedonde, $id, $BDTpv);
		if ($destinatario === '') {
			$respuesta['error'] = 'El cliente no tiene correo en su ficha.';
			break;
		}
		// El PDF, como el de imprimir
		$nombreTmp = $dedonde . "ventas.pdf";
		$htmlImprimir = montarHTMLimprimir($id, $BDTpv, $dedonde, $_SESSION['tiendaTpv']);
		$cabecera = $htmlImprimir['cabecera'];
		$html = $htmlImprimir['html'];
		include_once $URLCom . '/clases/imprimir.php';
		$margen_top_caja_texto = margenCuerpoImpreso($cabecera);
		include_once $URLCom . '/controllers/planImprimir.php';
		include_once $URLCom . '/clases/CorreoElectronico.php';
		$respuesta = CorreoElectronico::enviar($destinatario, $_POST['message'], $_POST['asunto'], $RutaServidor . $rutatmp . '/' . $nombreTmp);
		break;

	case 'abrirImprimirTicket':
		// La ventana para elegir cómo se imprime el albarán por la impresora de tickets
		$respuesta = array();
		if ($ClasePermisos->getAccion('ImprimirTicket', array('modulo' => 'mod_venta', 'vista' => 'albaranesListado.php')) != 1) {
			$respuesta['error'] = 'No tiene permiso para imprimir el albarán por ticket.';
		} else {
			$respuesta['html'] = htmlElegirTicketAlbaran($_POST['id']);
		}
		break;

	case 'imprimirTicketAlbaran':
		// El albarán por la impresora de tickets del TPV del usuario, como ticket o como hoja de entrega
		$respuesta = array();
		$modelo = (isset($_POST['modelo']) && $_POST['modelo'] === 'entrega') ? 'entrega' : 'ticket';
		if ($ClasePermisos->getAccion('ImprimirTicket', array('modulo' => 'mod_venta', 'vista' => 'albaranesListado.php')) != 1) {
			$respuesta['error'] = 'No tiene permiso para imprimir el albarán por ticket.';
			break;
		}
		$configuracion = impresoraTicketDelUsuario($BDTpv, $_SESSION['usuarioTpv']['id']);
		$ruta_impresora = $configuracion['impresora_ticket'];
		// Una impresora de fichero, como /dev/usb/lp0, tiene que existir: si no, se crearía un fichero
		if (preg_match('/^\//', $ruta_impresora) && !file_exists($ruta_impresora)) {
			$respuesta['error'] = 'No se encuentra la impresora de tickets.';
			break;
		}
		$datosImpresion = prepararAlbaranParaTicket($_POST['id'], $BDTpv, $_SESSION['tiendaTpv'], $modelo);
		if (isset($datosImpresion['error'])) {
			$respuesta['error'] = $datosImpresion['error'];
			break;
		}
		try {
			include $URLCom . '/modulos/mod_tpv/tareas/impresoraTicket.php';
		} catch (Exception $e) {
			error_log('mod_venta imprimirTicketAlbaran: ' . $e->getMessage());
			$respuesta['error'] = 'No se encuentra la impresora de tickets.';
		}
		break;

	case 'datosImprimir':
		//@Objetivo:
		//enviar los datos para imprimir el pdf
		$id = $_POST['id'];
		$dedonde = $_POST['dedonde'];
		$tienda = $_POST['tienda'];
		$nombreTmp = $dedonde . "ventas.pdf";
		$htmlImprimir = montarHTMLimprimir($id, $BDTpv, $dedonde, $tienda);
		$cabecera = $htmlImprimir['cabecera'];
		$html = $htmlImprimir['html'];
		//~ include_once $URLCom.'/lib/tcpdf/tcpdf.php';
		include_once $URLCom . '/clases/imprimir.php';
		// El cuerpo empieza debajo de la cabecera, ocupe lo que ocupe
		$margen_top_caja_texto = margenCuerpoImpreso($cabecera);
		include_once $URLCom . '/controllers/planImprimir.php';
		$respuesta = $rutatmp . '/' . $nombreTmp;
		break;

	case 'nuevaIncidencia':
		$respuesta = $CIncidencia->guardarDesde('mod_ventas', $_POST, $ClasePermisos);
		break;
}
echo json_encode($respuesta);
return $respuesta;
