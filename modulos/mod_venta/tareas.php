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
// El permiso de cambiar el estado y la vista de cada listado, para las órdenes de los listados
$permisosEstado = array('pedido' => 'CambiarEstadoPedido', 'albaran' => 'CambiarEstadoAlbaran', 'factura' => 'CambiarEstadoFactura');
$vistasListado = array('pedido' => 'pedidosListado.php', 'albaran' => 'albaranesListado.php', 'factura' => 'facturasListado.php');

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
		$respuesta = array('error' => $Cpedido->montarAdvertencia('warning', 'La operación ya no existe.', 'OK'));
		break;

	case 'repetirPedido':
		include $URLCom . '/modulos/mod_venta/tareas/repetirPedido.php';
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
		$respuesta = array('error' => $Cpedido->montarAdvertencia('warning', 'La operación ya no existe.', 'OK'));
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
		if (!isset($vistasListado[$dedonde]) || $ClasePermisos->getAccion($permisosEstado[$dedonde], array('modulo' => 'mod_venta', 'vista' => $vistasListado[$dedonde])) != 1) {
			$respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'No tiene permiso para cambiar el estado.', 'OK');
		} else {
			$respuesta['html'] = htmlCambioEstado($dedonde);
		}
		break;

	case 'cambiarEstadoDocumentos':
		include $URLCom . '/modulos/mod_venta/tareas/cambiarEstadoDocumentos.php';
		break;

	case 'obtenerFormularioEmail':
		// La ventana para enviar por correo al cliente su pedido, albarán o factura
		$respuesta = array();
		$dedonde = isset($_POST['dedonde']) ? $_POST['dedonde'] : '';
		$destinatario = '';
		if (!isset($vistasListado[$dedonde]) || $ClasePermisos->getAccion('EnviarEmail', array('modulo' => 'mod_venta', 'vista' => $vistasListado[$dedonde])) != 1) {
			$respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'No tiene permiso para enviar documentos por correo.', 'OK');
		} else {
			$destinatario = correoClienteDocumento($dedonde, $_POST['id'], $BDTpv);
			if ($destinatario === '') {
				$respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'El cliente no tiene correo en su ficha.', 'OK');
			}
		}
		if (!isset($respuesta['error'])) {
			include_once $URLCom . '/controllers/parametros.php';
			$ClasesParametros = new ClaseParametros($URLCom . '/modulos/mod_venta/parametros.xml');
			$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
			$conf_email = textosCorreoDocumento($conf_defecto, $dedonde, numeroDocumentoVenta($dedonde, $_POST['id'], $BDTpv));
			$respuesta['html'] = htmlFormularioEmail($destinatario, $conf_email, $_POST['id'], $dedonde);
		}
		break;

	case 'enviarEmail':
		include $URLCom . '/modulos/mod_venta/tareas/enviarEmail.php';
		break;

	case 'abrirImprimirTicket':
		// La ventana para elegir cómo se imprime el albarán por la impresora de tickets
		$respuesta = array();
		if ($ClasePermisos->getAccion('ImprimirTicket', array('modulo' => 'mod_venta', 'vista' => 'albaranesListado.php')) != 1) {
			$respuesta['error'] = $CalbAl->montarAdvertencia('warning', 'No tiene permiso para imprimir el albarán por ticket.', 'OK');
		} else {
			$respuesta['html'] = htmlElegirTicketAlbaran($_POST['id']);
		}
		break;

	case 'imprimirTicketAlbaran':
		include $URLCom . '/modulos/mod_venta/tareas/imprimirTicketAlbaran.php';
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
