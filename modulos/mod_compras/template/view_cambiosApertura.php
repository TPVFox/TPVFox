<?php
// @ Objetivo
// Lo que cambia en la apertura, con su casilla y el botón para aplicarlo, y debajo lo que no se aplica.
// @ Parametros (de htmlCambiosApertura())
//      $cambios y $sinAplicar -> array, los de ClaseAperturaAlDia; $resumen -> string, el de esa lista.
// @ Devolvemos
//      string, la lista montada.
$html = '';
if (count($cambios) > 0) {
    $html .= '<p>Cambian <strong>' . count($cambios) . '</strong> productos. Quita la marca a los que no quieras tocar.</p>'
        . '<div style="max-height: 300px; overflow-y: auto;"><table id="cambiosApertura" class="table table-striped table-condensed">'
        . '<thead><tr><th></th><th>Id</th><th>Producto</th><th>Albarán</th><th class="text-right">Apertura</th><th class="text-right">Quedaría</th><th>Aviso</th></tr></thead><tbody>';
    foreach ($cambios as $cambio) {
        $html .= '<tr><td><input type="checkbox" value="' . $cambio['idArticulo'] . '"' . ($cambio['aviso'] === '' ? ' checked' : '') . '></td>'
            . '<td>' . $cambio['idArticulo'] . '</td>'
            . '<td>' . htmlspecialchars($cambio['nombre'], ENT_QUOTES) . '</td>'
            . '<td>' . htmlspecialchars($cambio['albaran'], ENT_QUOTES) . '</td>'
            . '<td class="text-right">' . ClaseComprobacionStockCantidad::comoTexto($cambio['antes']) . '</td>'
            . '<td class="text-right">' . ClaseComprobacionStockCantidad::comoTexto($cambio['ahora']) . ($cambio['estimado'] ? ' estimado' : '') . '</td>'
            . '<td>' . $cambio['aviso'] . '</td></tr>';
    }
    $html .= '</tbody></table></div>'
        . '<button type="button" id="btnAplicarCambiosApertura" class="btn btn-success" onclick="aplicarCambiosApertura(\'' . $resumen . '\')">Aplicar los marcados</button>';
}
if (count($sinAplicar) > 0) {
    $html .= '<h4>Sin aplicar</h4><div style="max-height: 200px; overflow-y: auto;"><table id="cambiosSinAplicar" class="table table-striped table-condensed">'
        . '<thead><tr><th>Id</th><th>Producto</th><th>Albarán</th><th>Motivo</th></tr></thead><tbody>';
    foreach ($sinAplicar as $producto) {
        $html .= '<tr><td>' . $producto['idArticulo'] . '</td>'
            . '<td>' . htmlspecialchars($producto['nombre'], ENT_QUOTES) . '</td>'
            . '<td>' . htmlspecialchars($producto['albaran'], ENT_QUOTES) . '</td>'
            . '<td>' . htmlspecialchars($producto['motivo'], ENT_QUOTES) . '</td></tr>';
    }
    $html .= '</tbody></table></div>';
}

return $html;
