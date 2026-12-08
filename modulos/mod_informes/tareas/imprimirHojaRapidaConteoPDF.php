<?php
// @ Objetivo: generar la hoja de conteo impresa con TCPDF, una línea por producto, en sus dos modelos:
//   «Con el stock»  (mostrar_stock = 1) — con el stock del programa, para el encargado.
//   «Para contar»   (mostrar_stock = 0) — sin el stock ni nada que lo deje ver, para quien cuenta.
// Arriba de la primera página, el protocolo para contar; los productos, en grupos por familia, cada uno en su
// familia más concreta. La composición está en funciones.php.
//
// Parámetros POST:
//   ids_articulos  — string, IDs separados por comas (opcional)
//   id_familia     — int, la familia y todas sus subfamilias (opcional)
//   id_subfamilia  — int, ídem, para una subfamilia (opcional)
//   solo_activos   — '1'|'0', default '1'
//   titulo         — string, título personalizado (opcional)
//   mostrar_stock  — '1'|'0', default '1'
//   id_hoja        — int, la hoja de conteo de la que sale: su número, tipo y motivo en la cabecera (opcional)

require_once $RutaServidor . $HostNombre . '/clases/claseimprimir.php';
include_once $URLCom . '/modulos/mod_informes/funciones.php';
include_once $URLCom . '/modulos/mod_informes/clases/ClaseInformes.php';

// ── Parámetros ────────────────────────────────────────────────────────────────

$campos = array('ids_articulos' => '', 'id_familia' => 0, 'id_subfamilia' => 0, 'solo_activos' => '1', 'titulo' => '', 'mostrar_stock' => '1', 'id_hoja' => 0);
foreach ($campos as $campo => $defecto) {
    if (isset($_POST[$campo])) {
        $campos[$campo] = $_POST[$campo];
    }
}
$titulo_custom = trim((string) $campos['titulo']);
$mostrar_stock = $campos['mostrar_stock'] !== '0';
// Una subfamilia es también una familia: se toma con lo que cuelga de ella
$id_rama = (int) $campos['id_familia'];
if ((int) $campos['id_subfamilia'] > 0) {
    $id_rama = (int) $campos['id_subfamilia'];
}

// ── Los productos, con el stock y la referencia de la tienda, y las familias ──

$CInformes = new ClaseInformes();
$lectura = $CInformes->productosHojaImpresa(trim((string) $campos['ids_articulos']), $id_rama, $campos['solo_activos'] !== '0', (int) $Tienda['idTienda']);
if (isset($lectura['error'])) {
    $respuesta['error'] = $lectura['error'];
    return;
}
$articulos = $lectura['productos'];
$grupos = agruparProductosConteo($articulos, arbolFamiliasConteo($lectura['familias']));

// ── La cabecera: de la hoja de conteo, si sale de una ─────────────────────────

$titulo = 'Hoja de conteo';
if ($titulo_custom !== '') {
    $titulo = $titulo_custom;
}
$cabecera = array('titulo' => $titulo, 'total' => count($articulos));
// La fecha y la hora de inicio, ya puestas: las de la hoja si ya está en conteo; si no, las de ahora
$inicioHoja = $CInformes->inicioHojaImpresa((int) $campos['id_hoja']);
if (count($inicioHoja['hoja']) > 0) {
    $cabecera['numero'] = (int) $inicioHoja['hoja']['id'];
    $cabecera['tipo'] = $inicioHoja['hoja']['tipoConteo'];
    $cabecera['motivo'] = $inicioHoja['hoja']['motivo'];
    if ($titulo_custom === '') {
        $cabecera['titulo'] = 'Hoja de conteo nº ' . $cabecera['numero'];
    }
}
$cabecera['fecha'] = date('d/m/Y', strtotime($inicioHoja['inicio']));
$cabecera['horaInicio'] = date('H:i', strtotime($inicioHoja['inicio']));

// ── Generar PDF ───────────────────────────────────────────────────────────────

$modelo = $mostrar_stock ? 'Con el stock' : 'Para contar';
$pdf = new imprimirPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('TPVFox');
$pdf->SetAuthor('Hoja de conteo');
$pdf->SetTitle($cabecera['titulo']);
$pdf->SetFont(PDF_FONT_NAME_MAIN, '', 9);
// Márgenes de 15 mm, que ninguna impresora corta, también para la cabecera de cada página.
$pdf->SetHeaderMargin(15);
$pdf->SetMargins(15, 28, 15);
$pdf->SetAutoPageBreak(true, 18);
$pdf->setCabecera('<table border="0" cellpadding="0" cellspacing="0" width="100%"><tr>'
    . '<td width="70%"><font size="9"><b>' . htmlspecialchars($cabecera['titulo']) . '</b></font></td>'
    . '<td width="30%" align="right"><font size="9">' . $modelo . '</font></td></tr></table>');
$pdf->AddPage();
$pdf->writeHTML(htmlHojaConteoImpresa($grupos, $mostrar_stock, $cabecera), true, false, true, false, '');

$fichero  = 'conteo_rapido_' . date('Ymd_His') . '.pdf';
$filename = $RutaServidor . $rutatmp . '/' . $fichero;
$pdf->Output($filename, 'F');

$productosRespuesta = array();
foreach ($grupos as $grupo) {
    foreach ($grupo['productos'] as $producto) {
        $productosRespuesta[] = array('idArticulo' => (int) $producto['idArticulo'], 'familia' => $grupo['familia'], 'stock' => (float) $producto['stock']);
    }
}
$respuesta['url']       = $rutatmp . '/' . $fichero;
$respuesta['total']     = count($articulos);
$respuesta['productos'] = $productosRespuesta;
$respuesta['inicio']    = $cabecera['fecha'] . ' ' . $cabecera['horaInicio'];
if (isset($cabecera['numero'])) {
    $respuesta['hoja'] = $cabecera['numero'];
}
