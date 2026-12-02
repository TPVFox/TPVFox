<?php
// El albarán por la impresora de tickets del TPV del usuario, como ticket o como hoja de entrega. Corre en el ámbito
// de tareas.php.
$respuesta = array();
$modelo = 'ticket';
if (isset($_POST['modelo']) && $_POST['modelo'] === 'entrega') {
    $modelo = 'entrega';
}
if ($ClasePermisos->getAccion('ImprimirTicket', array('modulo' => 'mod_venta', 'vista' => 'albaranesListado.php')) != 1) {
    $respuesta['error'] = $CalbAl->montarAdvertencia('warning', 'No tiene permiso para imprimir el albarán por ticket.', 'OK');
} else {
    $configuracion = impresoraTicketDelUsuario($BDTpv, $_SESSION['usuarioTpv']['id']);
    $ruta_impresora = $configuracion['impresora_ticket'];
    // Una impresora de fichero, como /dev/usb/lp0, tiene que existir: si no, se crearía un fichero
    if (preg_match('/^\//', $ruta_impresora) && !file_exists($ruta_impresora)) {
        $respuesta['error'] = $CalbAl->montarAdvertencia('danger', 'No se encuentra la impresora de tickets.', 'OK');
    } else {
        $datosImpresion = prepararAlbaranParaTicket($_POST['id'], $BDTpv, $_SESSION['tiendaTpv'], $modelo);
        if (isset($datosImpresion['error'])) {
            $respuesta['error'] = $datosImpresion['error'];
        } else {
            try {
                include $URLCom . '/modulos/mod_tpv/tareas/impresoraTicket.php';
            } catch (Exception $e) {
                error_log('mod_venta imprimirTicketAlbaran: ' . $e->getMessage());
                $respuesta['error'] = $CalbAl->montarAdvertencia('danger', 'No se encuentra la impresora de tickets.', 'OK');
            }
        }
    }
}
