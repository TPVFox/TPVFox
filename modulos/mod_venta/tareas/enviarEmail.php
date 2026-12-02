<?php
// Envía el documento al correo de la ficha del cliente, con el PDF de imprimir. Corre en el ámbito de tareas.php,
// que da $vistasListado.
$respuesta = array();
$dedonde = isset($_POST['dedonde']) ? $_POST['dedonde'] : '';
$id = intval($_POST['id']);
$destinatario = '';
if (!isset($vistasListado[$dedonde]) || $ClasePermisos->getAccion('EnviarEmail', array('modulo' => 'mod_venta', 'vista' => $vistasListado[$dedonde])) != 1) {
    $respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'No tiene permiso para enviar documentos por correo.', 'OK');
} else {
    $destinatario = correoClienteDocumento($dedonde, $id, $BDTpv);
    if ($destinatario === '') {
        $respuesta['error'] = $Cpedido->montarAdvertencia('warning', 'El cliente no tiene correo en su ficha.', 'OK');
    }
}
if (!isset($respuesta['error'])) {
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
}
