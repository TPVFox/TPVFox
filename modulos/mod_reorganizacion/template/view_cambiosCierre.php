<?php
// @ Objetivo
// La lista de lo que cambia en el cierre, con el botón para aplicarlo.
// @ Parametros (de htmlCambiosCierre())
//      $cambios -> array, los de ClaseCierreAlDia::calcular(); $resumen -> string, el de esa lista.
// @ Devolvemos
//      string, la lista montada.
$html = '<p>Cambian <strong>' . count($cambios) . '</strong> productos. Revísalos antes de aplicar.</p>'
    . '<div style="max-height: 300px; overflow-y: auto;"><table class="table table-striped table-condensed">'
    . '<thead><tr><th>Id</th><th>Producto</th><th>Albarán</th><th class="text-right">Traspasado</th><th class="text-right">Ahora</th></tr></thead><tbody>';
foreach ($cambios as $cambio) {
    $html .= '<tr><td>' . $cambio['idArticulo'] . '</td>'
        . '<td>' . htmlspecialchars($cambio['nombre'], ENT_QUOTES) . '</td>'
        . '<td>' . htmlspecialchars($cambio['albaran'], ENT_QUOTES) . '</td>'
        . '<td class="text-right">' . ClaseComprobacionStockCantidad::comoTexto($cambio['antes']) . ($cambio['antesEstimado'] ? ' estimado' : '') . '</td>'
        . '<td class="text-right">' . ClaseComprobacionStockCantidad::comoTexto($cambio['ahora']) . ($cambio['ahoraEstimado'] ? ' estimado' : '') . '</td></tr>';
}
$html .= '</tbody></table></div>'
    . '<button type="button" id="btnAplicarCambios" class="btn btn-success" onclick="aplicarCambiosCierre(\'' . $resumen . '\')">Aplicar los cambios</button>';

return $html;
