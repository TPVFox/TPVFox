<?php
// Llevar a la apertura los cambios de un cierre que se puso al día después de importarlo: qué productos cambian, cuáles no se
// pueden y por qué, y escribir los que se marquen.
// Un producto cambia si su apertura tiene todavía la cantidad que el fichero da como anterior: aplicarlo dos veces no hace nada.

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/clases/ClaseIOXML.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseArticulosStocks.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseComprobacionStockCantidad.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';

class ClaseAperturaAlDia extends TFModelo
{
    use MontarAdvertenciaTrait;

    // Por debajo de esto, dos cantidades son la misma
    const DIFERENCIA = 0.001;
    const ESTADOS = array('Guardado', 'Importado');
    // Lo que cabe en el mensaje de la incidencia, sin lo demás que dice
    const LARGO_LISTA = 1500;

    private $idTienda;
    private $xml;
    private $fichero;
    private $ano;

    public function __construct($idTienda)
    {
        $this->idTienda = (int) $idTienda;
    }

    public function abrir($subido)
    {
        // @ Objetivo:
        // Leer el fichero elegido. No se copia a ningún sitio.
        // @ Parametros:
        // $subido -> (array|null) Lo de $_FILES.
        // @ Devolvemos:
        // (array) 'ok', o 'ok' a false y 'motivo'.
        $respuesta = array('ok' => false, 'motivo' => 'Ese fichero no es de cambios de un cierre.');
        if ($subido === null || $subido['error'] === UPLOAD_ERR_NO_FILE) {
            $respuesta['motivo'] = 'Elige el fichero de los cambios.';
        } elseif ($subido['error'] === UPLOAD_ERR_OK && strtolower(pathinfo($subido['name'], PATHINFO_EXTENSION)) === 'xml') {
            try {
                $io = new ClaseIOXML($subido['tmp_name'], __DIR__ . '/../../mod_reorganizacion/cambios_cierre_v1.xsd');
                $this->xml = $io->cargar();
                $this->fichero = $subido['name'];
                $this->ano = (int) $this->xml->Cabecera->Ano + 1;
                $respuesta = array('ok' => true);
            } catch (\Throwable $e) {
                error_log('Fichero de cambios del cierre: ' . $e->getMessage());
            }
        }
        return $respuesta;
    }

    public function calcular()
    {
        // @ Objetivo:
        // Qué cambiaría el fichero en la apertura. No escribe nada.
        // @ Devolvemos:
        // (array) 'ok', 'cambios', 'sinAplicar' y 'resumen', que es otro si cambia la lista; si no se puede, 'ok' a false y
        // 'motivo'; si falla la base, 'error'.
        try {
            $respuesta = $this->mirar();
        } catch (\Throwable $e) {
            error_log('Cambios de la apertura: ' . $e);
            $respuesta = array('error' => $this->montarAdvertencia('danger', 'No se ha podido mirar la apertura: vuelve a intentarlo.', 'OK'));
        }
        return $respuesta;
    }

    public function aplicar($resumen, $marcados)
    {
        // @ Objetivo:
        // Escribir los cambios marcados, todos o ninguno.
        // @ Parametros:
        // $resumen -> (string) El de la lista que se enseñó.
        // $marcados -> (array) Los idArticulo marcados.
        // @ Devolvemos:
        // (array) 'ok', 'aplicados' y 'sinAplicar'; si no se puede, 'ok' a false y 'motivo', con la lista de ahora si la hay; si
        // falla la base, 'error', con todo deshecho.
        $BDTpv = parent::getDbo();
        try {
            $albaranes = $this->leerAlbaranes();
            $BDTpv->begin_transaction();
            $this->bloquear($albaranes, $marcados);
            $respuesta = $this->mirar();
            if ($respuesta['ok']) {
                $respuesta = $this->elegir($respuesta, $resumen, $marcados);
            }
            if ($respuesta['ok']) {
                $this->guardar($respuesta['aplicados']);
                $this->anotar($respuesta);
                $BDTpv->commit();
            } else {
                $BDTpv->rollback();
            }
        } catch (\Throwable $e) {
            $BDTpv->rollback();
            error_log('Cambios de la apertura, deshecho: ' . $e);
            $respuesta = array('error' => $this->montarAdvertencia('danger', 'No se han podido aplicar los cambios y no ha cambiado nada: vuelve a intentarlo.', 'OK'));
        }
        return $respuesta;
    }

    private function bloquear($albaranes, $marcados)
    {
        // @ Objetivo:
        // Que nadie cambie la apertura ni lo marcado hasta terminar. El proveedor, para que no entre otra importación.
        if (count($albaranes) > 0) {
            $ids = $this->numeros(array_column($albaranes, 'id'));
            $this->consulta('SELECT idProveedor FROM proveedores WHERE idProveedor IN (' . $this->numeros(array_column($albaranes, 'idProveedor')) . ') FOR UPDATE');
            $this->consulta('SELECT id FROM albprot WHERE id IN (' . $ids . ') FOR UPDATE');
            // Por tandas: con muchos productos la base recorrería la tabla entera, y esperaría cualquier cobro
            foreach (array_chunk($marcados, 100) as $tanda) {
                $productos = $this->numeros($tanda);
                $this->consulta('SELECT id FROM albprolinea WHERE idalbpro IN (' . $ids . ') AND idArticulo IN (' . $productos . ') FOR UPDATE');
                $this->consulta('SELECT id FROM articulosStocks WHERE idTienda = ? AND idArticulo IN (' . $productos . ') FOR UPDATE', array($this->idTienda));
            }
        }
    }

    private function mirar()
    {
        // @ Objetivo:
        // Lo de calcular(), sin recoger el fallo.
        $motivo = $this->comprobar();
        if ($motivo !== '') {
            $respuesta = array('ok' => false, 'motivo' => $motivo);
        } else {
            $respuesta = $this->comparar();
            $respuesta['resumen'] = md5(serialize($respuesta));
            $respuesta['ok'] = true;
        }
        return $respuesta;
    }

    private function comprobar()
    {
        // @ Objetivo:
        // Ver si el fichero es para esta tienda y este año.
        // @ Devolvemos:
        // (string) Por qué no, o vacío.
        $motivo = '';
        $cabecera = $this->xml->Cabecera;
        $tienda = $this->consulta('SELECT nif, ano FROM tiendas WHERE idTienda = ?', array($this->idTienda));
        if ((int) $cabecera->Tienda !== $this->idTienda || (string) $cabecera->NIF !== (string) $tienda['datos'][0]['nif']) {
            $motivo = 'El fichero es de otra tienda.';
        } elseif ($this->ano !== (int) $tienda['datos'][0]['ano']) {
            $motivo = 'El fichero es del cierre de ' . ($this->ano - 1) . ': se aplica en ' . $this->ano . '.';
        }
        return $motivo;
    }

    private function comparar()
    {
        // @ Objetivo:
        // Lo que tiene la apertura de cada producto con lo que dice el fichero.
        // @ Devolvemos:
        // (array) 'cambios', cada uno con idArticulo, nombre, albaran, idAlbaran, idLinea (0, no tenía), iva, coste, texto, antes,
        // ahora, estimado y aviso; y 'sinAplicar', con idArticulo, nombre, albaran y motivo.
        $respuesta = array('cambios' => array(), 'sinAplicar' => array());
        $albaranes = array_column($this->leerAlbaranes(), null, 'id');
        $porNumero = array_column($albaranes, 'id', 'Su_numero');
        $ids = array();
        foreach ($this->xml->Productos->Producto as $producto) {
            $ids[] = (int) $producto->IdArticulo;
        }
        $nombres = $this->leerNombres($ids);
        $lineas = $this->leerLineas(array_keys($albaranes), $ids);
        $CHojas = new ClaseHojasConteo();
        $sinHoja = $CHojas->corregidosSinHoja($this->ano . '-01-01', $this->ano . '-12-31 23:59:59', $this->idTienda);
        foreach ($this->xml->Productos->Producto as $producto) {
            $idArticulo = (int) $producto->IdArticulo;
            $cambio = array(
                'idArticulo' => $idArticulo, 'nombre' => (string) $producto->Nombre, 'albaran' => str_replace('#C', '#A', (string) $producto->Albaran),
                'idAlbaran' => 0, 'idLinea' => 0, 'iva' => (float) $producto->IVA, 'coste' => (float) $producto->Ahora->Coste,
                'texto' => str_replace('CIERRE', 'APERT.', (string) $producto->Texto), 'antes' => 0.0, 'ahora' => (float) $producto->Ahora->Cantidad,
                'estimado' => (string) $producto->Ahora->Estimado === 'true' || (string) $producto->Ahora->Estimado === '1', 'aviso' => ''
            );
            $suyas = isset($lineas[$idArticulo]) ? $lineas[$idArticulo] : array();
            $cambiaTexto = false;
            if (count($suyas) > 0) {
                $cambio['idLinea'] = (int) $suyas[0]['id'];
                $cambio['idAlbaran'] = (int) $suyas[0]['idalbpro'];
                $cambio['albaran'] = $albaranes[$cambio['idAlbaran']]['Su_numero'];
                $cambio['antes'] = (float) $suyas[0]['nunidades'];
                $cambiaTexto = $suyas[0]['cdetalle'] !== $cambio['texto'];
            } elseif (isset($porNumero[$cambio['albaran']])) {
                $cambio['idAlbaran'] = (int) $porNumero[$cambio['albaran']];
            }
            if (isset($nombres[$idArticulo])) {
                $cambio['nombre'] = $nombres[$idArticulo];
            }

            if (!isset($nombres[$idArticulo])) {
                $motivo = 'No existe en este año.';
            } elseif (count($suyas) > 1) {
                $motivo = 'Está en dos líneas de la apertura.';
            } elseif ($cambio['idAlbaran'] === 0) {
                $motivo = 'Importa antes el albarán de cierre ' . (string) $producto->Albaran . '.';
            } else {
                $motivo = $this->encaja($cambio, (float) $producto->Antes->Cantidad, $cambiaTexto, $albaranes[$cambio['idAlbaran']]['estado']);
            }
            if ($motivo !== '') {
                $respuesta['sinAplicar'][] = $this->sinAplicar($cambio, $motivo);
            } else {
                $cambio['aviso'] = $CHojas->ultimoConteoCuadrado($idArticulo, $this->ano . '-01-01', $this->ano . '-12-31 23:59:59', $this->idTienda);
                if ($cambio['aviso'] === '' && isset($sinHoja[$idArticulo])) {
                    $cambio['aviso'] = $sinHoja[$idArticulo];
                }
                $respuesta['cambios'][] = $cambio;
            }
        }
        return $respuesta;
    }

    private function encaja($cambio, $esperada, $cambiaTexto, $estado)
    {
        // @ Objetivo:
        // Si la apertura del producto está como la dejó el cierre anterior, y se puede tocar.
        // @ Parametros:
        // $esperada -> (float) La cantidad que el fichero da como anterior; $estado -> (string) El de su albarán.
        // @ Devolvemos:
        // (string) Por qué no, o vacío.
        $motivo = '';
        $cambiaCantidad = abs($cambio['ahora'] - $cambio['antes']) >= self::DIFERENCIA;
        if (abs($cambio['antes'] - $esperada) >= self::DIFERENCIA || (!$cambiaCantidad && !$cambiaTexto)) {
            $motivo = 'Ya está al día.';
            if ($cambiaCantidad) {
                $motivo = 'Su apertura tiene ' . ClaseComprobacionStockCantidad::comoTexto($cambio['antes'])
                    . ' y el fichero espera ' . ClaseComprobacionStockCantidad::comoTexto($esperada) . '.';
            }
        } elseif ($estado === 'Sin Guardar') {
            $motivo = 'Su albarán nº ' . $cambio['idAlbaran'] . ' se está editando: guárdalo antes.';
        } elseif (!in_array($estado, self::ESTADOS)) {
            $motivo = 'Su albarán nº ' . $cambio['idAlbaran'] . ' está ' . $estado . '.';
        }
        return $motivo;
    }

    private function elegir($calculado, $resumen, $marcados)
    {
        // @ Objetivo:
        // Separar lo marcado de lo que se queda sin aplicar. Lo marcado que no es un cambio de la lista no cuenta.
        // @ Devolvemos:
        // (array) 'ok', 'aplicados' y 'sinAplicar'; si la lista ya no es la que se enseñó o no hay nada marcado, la de ahora con
        // 'ok' a false y 'motivo'.
        $aplicados = array();
        $sinAplicar = $calculado['sinAplicar'];
        foreach ($calculado['cambios'] as $cambio) {
            if (in_array($cambio['idArticulo'], $marcados)) {
                $aplicados[] = $cambio;
            } else {
                $sinAplicar[] = $this->sinAplicar($cambio, 'Sin marcar.');
            }
        }
        if ($calculado['resumen'] !== $resumen) {
            $respuesta = $calculado;
            $respuesta['ok'] = false;
            $respuesta['motivo'] = 'La lista ha cambiado mientras la mirabas y no se ha aplicado nada: revísala otra vez.';
        } elseif (count($aplicados) === 0) {
            $respuesta = $calculado;
            $respuesta['ok'] = false;
            $respuesta['motivo'] = 'Marca algún producto.';
        } else {
            $respuesta = array('ok' => true, 'aplicados' => $aplicados, 'sinAplicar' => $sinAplicar);
        }
        return $respuesta;
    }

    private function sinAplicar($cambio, $motivo)
    {
        // @ Objetivo: un cambio que no se aplica, con su motivo.
        return array('idArticulo' => $cambio['idArticulo'], 'nombre' => $cambio['nombre'], 'albaran' => $cambio['albaran'], 'motivo' => $motivo);
    }

    private function guardar($cambios)
    {
        // @ Objetivo:
        // La línea de cada producto, sus existencias y los totales de los albaranes tocados.
        $tocados = array();
        foreach ($cambios as $cambio) {
            // Un estimado también lleva las unidades: en la apertura es lo que hay para empezar el año
            if ($cambio['idLinea'] > 0) {
                $this->escribeSql(
                    'UPDATE albprolinea SET ncant = ?, nunidades = ?, costeSiva = ?, cdetalle = ? WHERE id = ?',
                    array($cambio['ahora'], $cambio['ahora'], $cambio['coste'], $cambio['texto'], $cambio['idLinea'])
                );
            } else {
                $this->crearLinea($cambio);
            }
            // Solo la diferencia: lo vendido y lo comprado este año se respeta
            $diferencia = round($cambio['ahora'] - $cambio['antes'], 6);
            if (alArticulosStocks::actualizarStock($cambio['idArticulo'], $this->idTienda, $diferencia, K_STOCKARTICULO_SUMA) === false) {
                throw new Exception('Sin existencias que cambiar: producto ' . $cambio['idArticulo']);
            }
            $tocados[$cambio['idAlbaran']] = true;
        }
        foreach ($tocados as $idAlbaran => $tocado) {
            $this->sumarTotales($idAlbaran);
        }
    }

    private function crearLinea($cambio)
    {
        // @ Objetivo: añadir el producto al final de su albarán.
        $codigos = $this->consulta('SELECT codBarras FROM articulosCodigoBarras WHERE idArticulo = ? LIMIT 1', array($cambio['idArticulo']));
        $codigo = isset($codigos['datos'][0]) ? $codigos['datos'][0]['codBarras'] : '';
        $ultima = $this->consulta('SELECT COALESCE(MAX(nfila), 0) AS fila FROM albprolinea WHERE idalbpro = ?', array($cambio['idAlbaran']));
        $this->escribeSql(
            'INSERT INTO albprolinea (idalbpro, Numalbpro, idArticulo, cref, ccodbar, cdetalle, ncant, nunidades, costeSiva, iva, nfila, estadoLinea, ref_prov, idpedpro)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)',
            array($cambio['idAlbaran'], $cambio['idAlbaran'], $cambio['idArticulo'], '', $codigo, $cambio['texto'], $cambio['ahora'], $cambio['ahora'],
                $cambio['coste'], $cambio['iva'], (int) $ultima['datos'][0]['fila'] + 1, 'Activo', '')
        );
    }

    private function sumarTotales($idAlbaran)
    {
        // @ Objetivo:
        // La base, el IVA y el total del albarán, sumando sus líneas enteras. No toca la fecha de modificación: el programa
        // vería un movimiento de todos sus productos.
        $sumas = $this->consulta(
            'SELECT iva, SUM(nunidades * costeSiva) AS base FROM albprolinea WHERE idalbpro = ? AND estadoLinea = "Activo" GROUP BY iva',
            array((int) $idAlbaran)
        );
        $base = 0;
        $cuota = 0;
        $this->escribeSql('DELETE FROM albproIva WHERE idalbpro = ?', array((int) $idAlbaran));
        foreach ((array) $sumas['datos'] as $suma) {
            $deTipo = $suma['base'] * $suma['iva'] / 100;
            $base += $suma['base'];
            $cuota += $deTipo;
            $this->escribeSql(
                'INSERT INTO albproIva (idalbpro, Numalbpro, iva, importeIva, totalbase) VALUES (?, ?, ?, ?, ?)',
                array((int) $idAlbaran, (int) $idAlbaran, (float) $suma['iva'], $deTipo, $suma['base'])
            );
        }
        $this->escribeSql('UPDATE albprot SET total_siniva = ?, total = ? WHERE id = ?', array($base, $base + $cuota, (int) $idAlbaran));
    }

    private function anotar($hecho)
    {
        // @ Objetivo:
        // Una incidencia resuelta con el fichero, cuántos han entrado y cuáles no.
        $cuantos = count($hecho['aplicados']);
        $mensaje = 'Cambios del cierre de ' . ($this->ano - 1) . ' en la apertura, de ' . $this->fichero . ': ' . $cuantos . ($cuantos === 1 ? ' aplicado.' : ' aplicados.');
        if (count($hecho['sinAplicar']) > 0) {
            $lista = implode(', ', array_column($hecho['sinAplicar'], 'idArticulo'));
            if (strlen($lista) > self::LARGO_LISTA) {
                $lista = substr($lista, 0, strrpos(substr($lista, 0, self::LARGO_LISTA), ','));
                $lista .= ' y ' . (count($hecho['sinAplicar']) - substr_count($lista, ',') - 1) . ' más';
            }
            $mensaje .= ' Sin aplicar: ' . $lista . '.';
        }
        $CIncidencia = new ClaseIncidencia(parent::getDbo());
        $anotada = $CIncidencia->addIncidencia('mod_compras', json_encode(array('vista' => 'albaranesListado')), $mensaje, '1', 0);
        if (isset($anotada['error'])) {
            throw new Exception('No se ha podido anotar la incidencia.');
        }
    }

    private function leerAlbaranes()
    {
        // @ Objetivo: los albaranes de la apertura, sean del proveedor que sean.
        $filas = $this->consulta(
            'SELECT id, Su_numero, idProveedor, estado FROM albprot WHERE idTienda = ? AND DATE(Fecha) = ? AND Su_numero LIKE ? ORDER BY id',
            array($this->idTienda, $this->ano . '-01-01', 'ID-%#%')
        );
        return (array) $filas['datos'];
    }

    private function leerLineas($idsAlbaranes, $ids)
    {
        // @ Objetivo: las líneas de la apertura de esos productos, por idArticulo.
        $respuesta = array();
        if (count($idsAlbaranes) > 0) {
            $filas = $this->consulta(
                'SELECT id, idalbpro, idArticulo, nunidades, cdetalle FROM albprolinea WHERE estadoLinea = "Activo"'
                . ' AND idalbpro IN (' . $this->numeros($idsAlbaranes) . ') AND idArticulo IN (' . $this->numeros($ids) . ') ORDER BY id'
            );
            foreach ((array) $filas['datos'] as $fila) {
                $respuesta[(int) $fila['idArticulo']][] = $fila;
            }
        }
        return $respuesta;
    }

    private function leerNombres($ids)
    {
        // @ Objetivo: el nombre de unos productos, por su número.
        $filas = $this->consulta('SELECT idArticulo, articulo_name FROM articulos WHERE idArticulo IN (' . $this->numeros($ids) . ')');
        return array_column((array) $filas['datos'], 'articulo_name', 'idArticulo');
    }

    private function escribeSql($sql, $valores)
    {
        // @ Objetivo: escribir, y parar la transacción si falla.
        $respuesta = $this->consultaDML($sql, $valores);
        if ($respuesta === false) {
            throw new Exception($this->getFallo()['descripcion'] . ' -> ' . $sql);
        }
        return $respuesta;
    }

    private function numeros($ids)
    {
        // @ Objetivo: una lista de números para un IN, cada uno convertido en entero.
        return implode(',', array_map('intval', $ids));
    }
}
