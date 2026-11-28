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
include_once $URLCom . '/clases/DB.php';
include_once $URLCom . '/modulos/mod_informes/funciones.php';

$db = new DB($BDTpv);

// ── Parámetros ────────────────────────────────────────────────────────────────

$ids_raw       = trim($_POST['ids_articulos'] ?? '');
$id_familia    = (int) ($_POST['id_familia'] ?? 0);
$id_subfamilia = (int) ($_POST['id_subfamilia'] ?? 0);
$solo_activos  = ($_POST['solo_activos'] ?? '1') !== '0';
$titulo_custom = trim($_POST['titulo'] ?? '');
$mostrar_stock = ($_POST['mostrar_stock'] ?? '1') !== '0';
$id_hoja       = (int) ($_POST['id_hoja'] ?? 0);
$idTiendaHoja  = (int) $_SESSION['tiendaTpv']['idTienda'];

// ── Las familias, en su árbol ─────────────────────────────────────────────────

$arbol = arbolFamiliasConteo($db->select('SELECT idFamilia, familiaNombre, familiaPadre FROM familias'));

// ── Construir WHERE: los identificadores o la familia, con sus subfamilias ────

$where_parts = array();
$params = array();

if ($ids_raw !== '') {
    $ids_limpios = array_values(array_filter(
        array_map('intval', explode(',', $ids_raw)),
        fn($id) => $id > 0
    ));
    if (empty($ids_limpios)) {
        $respuesta['error'] = 'IDs de artículos inválidos';
        return;
    }
    $where_parts[] = 'a.idArticulo IN (' . implode(',', array_fill(0, count($ids_limpios), '?')) . ')';
    $params = array_merge($params, $ids_limpios);
}

$id_rama = $id_subfamilia > 0 ? $id_subfamilia : $id_familia;
if ($id_rama > 0) {
    // La familia y todas las que cuelgan de ella.
    $rama = array($id_rama);
    $familiasRaw = $db->select('SELECT idFamilia, familiaPadre FROM familias');
    $cambio = true;
    while ($cambio) {
        $cambio = false;
        foreach ($familiasRaw as $familia) {
            if (in_array((int) $familia['familiaPadre'], $rama, true) && !in_array((int) $familia['idFamilia'], $rama, true)) {
                $rama[] = (int) $familia['idFamilia'];
                $cambio = true;
            }
        }
    }
    $where_parts[] = 'a.idArticulo IN (SELECT idArticulo FROM articulosFamilias WHERE idFamilia IN ('
        . implode(',', array_fill(0, count($rama), '?')) . '))';
    $params = array_merge($params, $rama);
}

// Sin identificadores ni familia, no hay hoja: no se imprime el catálogo entero.
if (empty($where_parts)) {
    $respuesta['error'] = 'Se requiere al menos un filtro (familia o lista de artículos).';
    return;
}

if ($solo_activos) {
    $where_parts[] = "a.estado = 'Activo'";
}

// ── Los productos, con el stock y la referencia de la tienda ──────────────────

$articulos = $db->select(
    'SELECT a.idArticulo, a.articulo_name, a.tipo, MAX(t.crefTienda) AS referencia, COALESCE(SUM(s.stockOn), 0) AS stock'
    . ' FROM articulos a'
    . ' LEFT JOIN articulosStocks s ON s.idArticulo = a.idArticulo AND s.idTienda = ?'
    . ' LEFT JOIN articulosTiendas t ON t.idArticulo = a.idArticulo AND t.idTienda = ?'
    . ' WHERE ' . implode(' AND ', $where_parts)
    . ' GROUP BY a.idArticulo, a.articulo_name, a.tipo',
    array_merge(array($idTiendaHoja, $idTiendaHoja), $params)
);

if (empty($articulos)) {
    $respuesta['error'] = 'No se encontraron artículos con los filtros indicados.';
    return;
}

// Las familias de cada producto.
$idsArticulos = array_map('intval', array_column($articulos, 'idArticulo'));
$familiasDe = array();
foreach ($db->select(
    'SELECT idArticulo, idFamilia FROM articulosFamilias WHERE idArticulo IN (' . implode(',', array_fill(0, count($idsArticulos), '?')) . ')',
    $idsArticulos
) as $fila) {
    $familiasDe[(int) $fila['idArticulo']][] = (int) $fila['idFamilia'];
}
foreach ($articulos as $n => $articulo) {
    $articulos[$n]['familias'] = $familiasDe[(int) $articulo['idArticulo']] ?? array();
}
$grupos = agruparProductosConteo($articulos, $arbol);

// ── La cabecera: de la hoja de conteo, si sale de una ─────────────────────────

$cabecera = array('titulo' => $titulo_custom !== '' ? $titulo_custom : 'Hoja de conteo', 'total' => count($articulos));
if ($id_hoja > 0) {
    $hojas = $db->select('SELECT id, tipoConteo, motivo, fechaInicio FROM stocksRegularizaciont WHERE id = ?', array($id_hoja));
    if (!empty($hojas)) {
        $cabecera['numero'] = (int) $hojas[0]['id'];
        $cabecera['tipo'] = $hojas[0]['tipoConteo'];
        $cabecera['motivo'] = $hojas[0]['motivo'];
        if ($titulo_custom === '') {
            $cabecera['titulo'] = 'Hoja de conteo nº ' . (int) $hojas[0]['id'];
        }
        $inicio = $hojas[0]['fechaInicio'];
    }
}

// La fecha y la hora de inicio, ya puestas: las de la hoja si ya está en conteo; si no, las de ahora, con la hora de
// la base —la misma que apunta «Empezar conteo»—, no la de PHP, que puede ir en otra zona horaria.
if (empty($inicio)) {
    $ahora = $db->select('SELECT NOW() AS ahora');
    $inicio = $ahora[0]['ahora'];
}
$cabecera['fecha'] = date('d/m/Y', strtotime($inicio));
$cabecera['horaInicio'] = date('H:i', strtotime($inicio));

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
