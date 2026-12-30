<?php
include_once $URLCom . '/clases/ClaseIOXML.php';
include_once $URLCom . '/modulos/mod_compras/clases/ClaseAlbaranCompraXML.php';

$input = 'inputAlbaranCierreAno';
$ficheroSubido = '';
try {
    if (isset($_FILES[$input]['name'])) {
        if (strtolower(pathinfo($_FILES[$input]['name'], PATHINFO_EXTENSION)) !== 'xml') {
            throw new Exception('El fichero a importar tiene que ser un XML.');
        }
        $ficheroSubido = $RutaServidor . $rutatmp . '/' . basename($_FILES[$input]['name']);
    }
    $io = ClaseIOXML::desdeSubida(
        $input,
        $URLCom . '/modulos/mod_compras/albaran_compra_v1.xsd',
        $RutaServidor . $rutatmp . '/'
    );
    try {
        $xml = $io->cargar();
    } catch (\Throwable $e) {
        // El detalle lleva la ruta del esquema: queda en el registro de errores
        error_log('Importar el cierre del año anterior: ' . $e->getMessage());
        throw new Exception('Ese fichero no es de un cierre.');
    }
    $albaranXML = new ClaseAlbaranCompraXML();
    $albaran = $albaranXML->simpleXMLToArrayCambioAno($xml);
    $albaran['idUsuario'] = $_SESSION['usuarioTpv']['id'];
    $albaran['idTienda'] = $_SESSION['tiendaTpv']['idTienda'];

    $importado = $CAlb->importarApertura($albaran);
    if ($importado['ok']) {
        $respuesta['html'] = $CAlb->montarAdvertencia('success', 'Albarán importado correctamente', 'OK');
    } elseif (isset($importado['motivo'])) {
        $respuesta['error'] = $CAlb->montarAdvertencia('warning', $importado['motivo'], 'OK');
    } else {
        $respuesta['error'] = $importado['error'];
    }
} catch (\Throwable $e) {
    error_log('Importar el cierre del año anterior: ' . $e->getMessage());
    $respuesta['error'] = $CAlb->montarAdvertencia('danger', htmlspecialchars($e->getMessage()), 'OK');
}
// Lo subido se borra, se importe o no
if ($ficheroSubido !== '' && is_file($ficheroSubido)) {
    unlink($ficheroSubido);
}
