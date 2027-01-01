<?php
class ClaseAlbaranCompraXML
{
    public static function arrayToSimpleXML(array $albaran): SimpleXMLElement
    {
        $xml = new SimpleXMLElement(
            '<?xml version="1.0" encoding="UTF-8"?><AlbaranCompra></AlbaranCompra>'
        );

        $xml->addAttribute('idOrigen', $albaran['Su_numero']);

        /* =====================
     * Meta
     * ===================== */
        $meta = $xml->addChild('Meta');
        $meta->addChild('Version', '1.0');
        $meta->addChild('Tipo', 'COMPRA');
        $meta->addChild('FechaExportacion', date('c'));

        /* =====================
     * Cabecera
     * ===================== */
        $cab = $xml->addChild('Cabecera');
        $cab->addChild('Numero', $albaran['Numalbpro']);
        $cab->addChild('SuNumero', $albaran['Su_numero']);
        $cab->addChild('Fecha', date('c', strtotime($albaran['Fecha'])));
        $cab->addChild('IdTienda', $albaran['idTienda']);
        $cab->addChild('IdProveedor', $albaran['idProveedor']);
        $cab->addChild('Estado', $albaran['estado']);

        if (!empty($albaran['FechaVencimiento']) && $albaran['FechaVencimiento'] !== '0000-00-00') {
            $cab->addChild('FechaVencimiento', $albaran['FechaVencimiento']);
        }

        /* =====================
     * Líneas
     * ===================== */
        $lineas = $xml->addChild('Lineas');

        foreach ($albaran['Productos'] as $producto) {
            $linea = $lineas->addChild('Linea');
            $linea->addAttribute('idInterno', $producto['id']);

            $linea->addChild('IdArticulo', $producto['idArticulo']);
            $linea->addChild('Descripcion', htmlspecialchars($producto['cdetalle']));
            $linea->addChild('Cantidad', $producto['ncant']);
            $linea->addChild('Unidades', $producto['nunidades']);
            $linea->addChild('PrecioUnitario', $producto['ultimoCoste']);
            $linea->addChild('IVA', number_format($producto['iva'], 2, '.', ''));
            $linea->addChild('Fila', $producto['nfila']);

            if (!empty($producto['ccodbar'])) {
                $linea->addChild('CodigoBarras', $producto['ccodbar']);
            }

            if (!empty($producto['ref_prov'])) {
                $linea->addChild('ReferenciaProveedor', $producto['ref_prov']);
            }
        }

        /* =====================
     * Totales
     * ===================== */
        $tot = $xml->addChild('Totales');

        foreach ($albaran['Datostotales']['desglose'] as $tipo => $datos) {
            $d = $tot->addChild('DesgloseIVA');
            $d->addChild('Tipo', number_format($tipo, 2, '.', ''));
            $d->addChild('Base', $datos['base']);
            $d->addChild('Cuota', $datos['iva']);
            $d->addChild('Total', $datos['BaseYiva']);
        }

        $tot->addChild('TotalIVA', $albaran['Datostotales']['subivas']);
        $tot->addChild('TotalDocumento', $albaran['Datostotales']['total']);

        return $xml;
    }

    public static function simpleXMLToArray(SimpleXMLElement $xml): array
    {
        $albaran = [];

        // Cabecera
        $cab = $xml->Cabecera;
        $albaran['Numalbpro'] = (string) $cab->Numero;
        $albaran['Su_numero'] = (string) $cab->SuNumero;
        $albaran['Fecha'] = (string) $cab->Fecha;
        $albaran['idTienda'] = (int) $cab->IdTienda;
        $albaran['idProveedor'] = (int) $cab->IdProveedor;
        $albaran['estado'] = (string) $cab->Estado;

        if (isset($cab->FechaVencimiento)) {
            $albaran['FechaVencimiento'] = (string) $cab->FechaVencimiento;
        }

        // Líneas
        $albaran['Productos'] = [];
        foreach ($xml->Lineas->Linea as $linea) {
            $producto = [];
            $producto['id'] = (int) $linea->attributes()->idInterno;
            $producto['idArticulo'] = (int) $linea->IdArticulo;
            $producto['cdetalle'] = (string) $linea->Descripcion;
            $producto['ncant'] = (float) $linea->Cantidad;
            $producto['nunidades'] = (string) $linea->Unidades;
            $producto['ultimoCoste'] = (float) $linea->PrecioUnitario;
            $producto['iva'] = (float) $linea->IVA;
            $producto['nfila'] = (int) $linea->Fila;

            if (isset($linea->CodigoBarras)) {
                $producto['ccodbar'] = (string) $linea->CodigoBarras;
            }

            if (isset($linea->ReferenciaProveedor)) {
                $producto['ref_prov'] = (string) $linea->ReferenciaProveedor;
            }

            $albaran['Productos'][] = $producto;
        }

        // Totales
        $albaran['Datostotales'] = [];
        $albaran['Datostotales']['desglose'] = [];
        foreach ($xml->Totales->DesgloseIVA as $d) {
            $tipo = (float) $d->Tipo;
            $albaran['Datostotales']['desglose'][$tipo] = [
                'base' => (float) $d->Base,
                'iva' => (float) $d->Cuota,
                'BaseYiva' => (float) $d->Total,
            ];
        }
        $albaran['Datostotales']['subivas'] = (float) $xml->Totales->TotalIVA;
        $albaran['Datostotales']['total'] = (float) $xml->Totales->TotalDocumento;
        return $albaran;
    }

    // SimpleXMLToArray pero con cambio de año. 
    // Las referencias de albaran y su_numero se cambian de #C a #A y la fecha se pone al 1 de enero del año siguiente al del cierre.
    // Esto es para importar albaranes de cierre de año anterior y crear albaranes de apertura del año siguiente.
    public static function simpleXMLToArrayCambioAno(SimpleXMLElement $xml): array
    {
        $albaran = [];
        // Cabecera
        $cab = $xml->Cabecera;
        $albaran['Numalbpro'] = str_replace('#C', '#A', (string) $cab->Numero);
        $albaran['suNumero'] = str_replace('#C', '#A', (string) $cab->SuNumero);
        $albaran['fecha'] = ((int) substr((string) $cab->Fecha, 0, 4) + 1) . '-01-01 00:00:00';
        $albaran['idTienda'] = (int) $cab->IdTienda;
        $albaran['idProveedor'] = (int) $cab->IdProveedor;
        $albaran['estado'] = 'Importado';
        if (isset($cab->FechaVencimiento)) {
            $albaran['fechaVenci'] = (string) $cab->FechaVencimiento;
        } else {
            $albaran['fechaVenci'] = '';
        }
        $albaran['total_siniva'] = 0; // Se calculara al insertar
        $albaran['total'] = 0; // Se calculara al
        $albaran['formaPago'] = ''; 
        // Líneas
        $productos = [];
        $estimados = array();
        foreach ($xml->Lineas->Linea as $linea) {
            $producto = [];
            $producto['id'] = (int) $linea->attributes()->idInterno;
            $producto['idArticulo'] = (int) $linea->IdArticulo;
            $producto['cdetalle'] = str_replace('CIERRE', 'APERT.', (string) $linea->Descripcion);
            $producto['ncant'] = abs((float) $linea->Cantidad);
            $producto['nunidades'] = abs((string) $linea->Unidades);
            $producto['ultimoCoste'] = (float) $linea->PrecioUnitario;
            $producto['iva'] = (float) $linea->IVA;
            $producto['nfila'] = (int) $linea->Fila;
            if (isset($linea->CodigoBarras)) {
                $producto['ccodbar'] = (string) $linea->CodigoBarras;
            } else {
                $producto['ccodbar'] = '';
            }
            if (isset($linea->ReferenciaProveedor)) {
                $producto['cref'] = (string) $linea->ReferenciaProveedor;
            } else {
                $producto['cref'] = '';
            }
            $producto['estado'] = 'Activo';
            if ($producto['nunidades'] == 0 && $producto['ncant'] != 0) {
                // Un estimado del cierre: empieza el año con la cantidad, y el importe del fichero no lo lleva
                $producto['nunidades'] = $producto['ncant'];
                $tipo = (int) $producto['iva'];
                $estimados[$tipo] = (isset($estimados[$tipo]) ? $estimados[$tipo] : 0) + $producto['ncant'] * $producto['ultimoCoste'];
            }
            $productos[] = $producto;
            $albaran['total_siniva'] += $producto['ncant'] * $producto['ultimoCoste'];
            $albaran['total'] += $producto['ncant'] * $producto['ultimoCoste'] * (1 + $producto['iva'] / 100);
        }
        $albaran['productos'] = json_encode($productos);
        // Totales
        $albaran['DatosTotales'] = [];
        $albaran['DatosTotales']['desglose'] = [];
        foreach ($xml->Totales->DesgloseIVA as $d) {
            $tipo = (float) $d->Tipo;
            $albaran['DatosTotales']['desglose'][$tipo] = [
                'base' => abs((float) $d->Base),
                'iva' => abs((float) $d->Cuota),
                'BaseYiva' => abs((float) $d->Total),
            ];
        }
        $albaran['DatosTotales']['subivas'] = abs((float) $xml->Totales->TotalIVA);
        $albaran['DatosTotales']['total'] = abs((float) $xml->Totales->TotalDocumento);
        foreach ($estimados as $tipo => $base) {
            if (!isset($albaran['DatosTotales']['desglose'][$tipo])) {
                $albaran['DatosTotales']['desglose'][$tipo] = array('base' => 0, 'iva' => 0, 'BaseYiva' => 0);
            }
            $base = round($base, 2);
            $cuota = round($base * $tipo / 100, 2);
            $albaran['DatosTotales']['desglose'][$tipo]['base'] += $base;
            $albaran['DatosTotales']['desglose'][$tipo]['iva'] += $cuota;
            $albaran['DatosTotales']['desglose'][$tipo]['BaseYiva'] += $base + $cuota;
            $albaran['DatosTotales']['subivas'] += $cuota;
            $albaran['DatosTotales']['total'] += $base + $cuota;
        }
        return $albaran;
    }
}
