
<?php
/* Fichero de tareas a realizar.
 *
 *
 * Con el switch al final y variable $pulsado
 *
 *  */
/* ===============  REALIZAMOS CONEXIONES  ===============*/


$pulsado = $_POST['pulsado'];
//~ use Mike42\Escpos\Printer;
include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
include_once $URLCom . '/configuracion.php';
include_once $URLCom . '/modulos/mod_tpv/funciones.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once $URLCom . '/modulos/mod_familia/clases/ClaseFamilias.php';

// Incluimos controlador.
$Controler = new ControladorComun;
$Controler->loadDbtpv($BDTpv); // Añado la conexion a controlador.

// Creamos clases de parametros
include_once($RutaServidor . $HostNombre . '/controllers/parametros.php');
$ClasesParametros = new ClaseParametros('parametros.xml');
$parametros = $ClasesParametros->getRoot();
// Cargamos configuracion modulo tanto de parametros (por defecto) como si existen en tabla modulo_configuracion
$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
$configuracion = $Controler->obtenerConfiguracion($conf_defecto, 'mod_tpv', $Usuario['id']);
include_once $URLCom . '/modulos/mod_tpv/clases/ClaseTickets.php';
// Creamos clase de ticket

$CTickets = new ClaseTickets();
switch ($pulsado) {

    case 'buscarProductos':
        include_once $URLCom . '/modulos/mod_tpv/tareas/buscarProducto.php';
        break;

    case 'cobrar':
        $totalJS = $_POST['total'];
        $productos = json_decode($_POST['productos']);
        $configuracion = $_POST['configuracion'];
        // Recalcular totales.
        $totales = recalculoTotales($productos);
        $respuesta = htmlCobrar($totalJS, $configuracion);
        $respuesta['recalculo'] = $totales;
        // El aviso por si después el cobro no responde
        $respuesta['aviso_fallo'] = $CTickets->montarAdvertencia('danger', 'Antes de repetir el cobro, mire si el ticket ya está en Tickets Cobrados.', 'OK');
        // El aviso por si en la entrega se lee un código de barras
        $respuesta['aviso_codigo'] = $CTickets->montarAdvertencia('warning', 'Para añadir un producto, cierre antes esta ventana.', 'OK');
        break;

    case 'grabarTickes';
        // @ Objetivo :
        // Grabar tickets temporales.
        include('tareas/grabarTicketTemporal.php');
        break;

    case 'HtmlLineaTicket';
        $respuesta = array();
        $product                    = $_POST['producto'];
        $num_item                   = $_POST['num_item'];
        $CONF_campoPeso     = $_POST['CONF_campoPeso'];
        $res    = htmlLineaTicket($product, $num_item, $CONF_campoPeso);
        $respuesta['html'] = $res;
        $respuesta['conf_peso'] = $CONF_campoPeso;
        break;

    case 'CerrarTicket';
        include_once $URLCom . '/modulos/mod_tpv/tareas/CerrarTicket.php';

        break;

    case 'ImprimirTicketCerrados';
        // Ahora debería imprimir el ticket cerrado.
        // Con el permiso de imprimir de la lista o del ticket cobrado, las dos pantallas que lo piden
        if ($ClasePermisos->getAccion('imprimir', array('modulo' => 'mod_tpv', 'vista' => 'ListaTickets.php')) != 1
            && $ClasePermisos->getAccion('imprimir', array('modulo' => 'mod_tpv', 'vista' => 'ticketCobrado.php')) != 1) {
            $respuesta = array('error' => $CTickets->montarAdvertencia('warning', 'No tiene permiso para imprimir tickets.', 'OK'));
        } else {
            $id                 = $_POST['idTicketst'];
            $ticket = $CTickets->obtenerUnTicket($id);

            $datosImpresion = $CTickets->prepararParaImprimirTicket($ticket);
            $ruta_impresora = $configuracion['impresora_ticket'];
            if (ComprobarImpresoraTickets($ruta_impresora) === true) {;
                include 'tareas/impresoraTicket.php';
            } else {
                $respuesta['error_impresora'] = ' no existe la impresora asignada, hay un error';
                // El aviso para la ventana de avisos de la pantalla
                $respuesta['aviso'] = $CTickets->montarAdvertencia('danger', 'No existe la impresora asignada.', 'OK');
            }
            // Pendiente de realizar.
            $respuesta['idTicketST'] = $id;
            $respuesta['datosImpresion'] = $datosImpresion;
        }
        break;

    case 'pdfTicketCerrado':
        // El ticket cobrado en PDF, con la forma del ticket de papel, con el permiso de imprimir de su pantalla
        $respuesta = array();
        $vista = isset($_POST['vista']) ? $_POST['vista'] : '';
        $id = isset($_POST['idTicketst']) ? intval($_POST['idTicketst']) : 0;
        if (!in_array($vista, array('ListaTickets.php', 'ticketCobrado.php'), true)
            || $ClasePermisos->getAccion('imprimir', array('modulo' => 'mod_tpv', 'vista' => $vista)) != 1) {
            $respuesta['error'] = $CTickets->montarAdvertencia('warning', 'No tiene permiso para imprimir tickets.', 'OK');
        } else {
            $ticket = $CTickets->obtenerUnTicket($id);
            if (isset($ticket['error']) || !isset($ticket['cabecera'])) {
                $respuesta['error'] = $CTickets->montarAdvertencia('warning', motivoTicketNoLeido($ticket), 'OK');
            } else {
                $datosImpresion = $CTickets->prepararParaImprimirTicket($ticket);
                include_once $URLCom . '/lib/tcpdf/tcpdf.php';
                $nombre = 'ticket' . $id . '.pdf';
                pdfTicket($datosImpresion, $RutaServidor . $rutatmp . '/' . $nombre);
                $respuesta['ruta'] = $rutatmp . '/' . $nombre;
            }
        }
        break;

    case 'ObtenerRefTiendaWeb';
        include('tareas/PrepararEnviarStockWeb.php');
        break;

    case 'RegistrarRestaStock':
        $respuesta = array();
        $id_ticketst    = $_POST['id_ticketst'];
        $estado         = $_POST['estado'];
        $datos = $_POST['datos'];
        $respuesta = RegistrarRestaStock($BDTpv, $id_ticketst, $estado, $datos);
        break;

    case 'buscarClientes':
        // Abrimos modal de clientes
        $busqueda = $_POST['busqueda'];
        $dedonde = $_POST['dedonde'];
        $tabla = 'clientes';
        //funcion de buscar clientes
        //luego html mostrar modal
        if ($busqueda != '') {
            $res = BusquedaClientes($busqueda, $BDTpv, $tabla, $dedonde);
        }
        if (!isset($res['datos'])) {
            $res = array('datos' => array());
        }
        $respuesta['Nitems'] = count($res['datos']);

        if ($respuesta['Nitems'] == 1 and $res['datos']['0']['estado'] == 'Activo') {
            $respuesta['id'] = $res['datos']['0']['idClientes'];
            $respuesta['nombre'] = $res['datos']['0']['nombre'] . '-' . $res['datos']['0']['razonsocial'];
        } else {
            $respuesta['html'] = htmlClientes($busqueda, $dedonde, $res['datos']);
        }

        $respuesta['datos'] = $res;
        $respuesta['donde'] = $dedonde;
        break;

    case 'Grabar_configuracion':
        // Grabamos configuracion nueva configuracion
        $configuracion = $_POST['configuracion'];
        // Ahora obtenemos nombre_modulo y usuario , lo ponermos en variable y quitamos array configuracion.
        $nombre_modulo = $configuracion['nombre_modulo'];
        $idUsuario = $configuracion['idUsuario'];
        unset($configuracion['nombre_modulo'], $configuracion['idUsuario']);

        $respuesta = $Controler->GrabarConfiguracionModulo($nombre_modulo, $idUsuario, $configuracion);
        $respuesta['configuracion'] = $configuracion;
        break;

    case 'abririncidencia':
        include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
        $CIncidencia = new ClaseIncidencia($BDTpv);
        // La ventana de incidencia, con el origen de este módulo
        $respuesta = $CIncidencia->abrirDesde('mod_tpv', $_POST, $ClasePermisos);
        break;

    case 'nuevaIncidencia':
        include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
        $CIncidencia = new ClaseIncidencia($BDTpv);
        $respuesta = $CIncidencia->guardarDesde('mod_tpv', $_POST, $ClasePermisos);
        break;
    case 'cambiarClienteTicketGuardado':
        $modCliente = $CTickets->modificarClienteTicket($_POST['id_ticketst'], $_POST['idCliente']);
        if (isset($modCliente['error'])) {
            $mensaje = "Error al modificar el cliente";
        } else {
            $mensaje = "Cliente Modificado con Éxito";
        }
        $respuesta['mensaje'] = $mensaje;
        break;

    case 'cambiarFormaPagoTicketGuardado':
        $cambiarFormaPago = $CTickets->cambiarFormaPagoTicket($_POST['id_ticketst'], $_POST['formaPago']);
        if (isset($cambiarFormaPago['error'])) {
            $mensaje = "Error al modificar la forma pago";
        } else {
            $mensaje = "Forma pago modificada con éxito";
        }
        $respuesta['mensaje'] = $mensaje;
        break;

    case 'htmlFechaNueva':
        $htmlFechaNueva = htmlFechaNueva($_POST['Tickets']);
        $respuesta = $htmlFechaNueva;
        break;

    case 'cambiarFechaTicketsSeleccionados':
        $cambiarFechaTickets = $CTickets->cambiarFechaTickets($_POST['Tickets'], $_POST['FechaNueva']);
        $c = 0; // Contador de correctos
        foreach ($cambiarFechaTickets as $res) {
            if ($res === true) {
                $c++;
            }
        }
        if (count($_POST['Tickets']) !== $c) {
            $respuesta['error'] == 'Se envio ' . count($_POST['Tickets']) . 'ticket(s) , pero solo hubo ' . $c . ' cambios correctos.';
        } else {
            $respuesta['mensaje'] = 'Ok, todo';
        }
        break;

    case 'listadoFamilia':
        $productos = array();
        $familias = array();
        $idFamilia = $_POST['idFamilia'];
        $CTArticulos = new ClaseProductos($BDTpv);
        $CFamilias = new ClaseFamilias($BDTpv);
        $fam = $CFamilias->buscarFamilisMostrarTpv($idFamilia);
        $pro = $CFamilias->buscarProductosFamilias($idFamilia, 20);
        if (isset($pro['datos'])) {
            foreach ($pro['datos'] as $p) {
                $productos[] = $CTArticulos->GetProducto($p['idArticulo']);
            }
        }
        $respuesta['sql'] = json_encode($pro);
        if (isset($fam['datos'])) {
            $familias = $fam['datos'];
        }
        $htmlModal = htmlModalListadoPorFamilias($familias, $productos, $configuracion['input_pordefecto']);
        $respuesta['familias'] = $familias;
        $respuesta['productos'] = $productos;
        $respuesta['html'] = $htmlModal;
        break;
    case 'configuracionBase':
        $CParametros = new ClaseParametros('parametros.xml');
        $xml = $CParametros->getNodeIntern('configuracion');
        $html = htmlConfiguracionBase($xml);
        $respuesta['html'] = $html;
        break;
    case 'guardarXML':
        $CParametros = new ClaseParametros('parametros.xml');
        $xml = $CParametros->getNodeIntern('configuracion');
        $datos = $_POST['datos'];
        $guardar = validarXML($xml, $datos);
        $CParametros->save();
        $respuesta['guardar'] = $guardar;
        $respuesta['mensaje'] = 'Guardado con éxito';
        break;
}
echo json_encode($respuesta);
/* ===============  CERRAMOS CONEXIONES  ===============*/
mysqli_close($BDTpv);



?>
