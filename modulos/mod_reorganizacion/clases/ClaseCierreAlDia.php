<?php
// Poner al día un cierre de stock ya hecho: qué productos pasarían hoy con otra cantidad, corregir sus líneas y sus
// existencias, y dar esos cambios en un fichero para el año nuevo.
// Las existencias salen de la vista de stock sin los albaranes del cierre, como si no se hubiera cerrado.

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/clases/ClaseIOXML.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseArticulosStocks.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseComprobacionStockCantidad.php';

class ClaseCierreAlDia extends TFModelo
{
    // Por debajo de esto, dos cantidades son la misma
    const DIFERENCIA = 0.001;
    const ESTADOS = array('Guardado', 'Exportado');

    private $CReorganizar;
    private $modo;
    private $idProveedor;
    private $limite;
    private $serie;
    private $excluidas = array();
    private $idTienda;
    private $ano;

    public function __construct($CReorganizar, $xml)
    {
        // @ Parametros:
        // $CReorganizar -> (object) ClaseReorganizar.
        // $xml -> La configuración del cierre.
        $this->CReorganizar = $CReorganizar;
        $this->modo = modoDeTraspaso($xml);
        $this->idProveedor = (int) $xml->ajustes_globales->proveedor['id'];
        $this->limite = (int) $xml->ajustes_globales->num_productos;
        $this->serie = (string) $xml->ajustes_globales->serie_albaran->cierre;
        foreach ($xml->familias_excluidas->familia as $familia) {
            $this->excluidas[] = (int) $familia['id'];
        }
        $this->idTienda = $CReorganizar->tiendaDelCierre();
        $this->ano = $CReorganizar->anoDelCierre();
        $CReorganizar->fijarTraspaso($this->modo, $this->idProveedor);
    }

    public function calcular()
    {
        // @ Objetivo:
        // Qué productos cambian en el cierre. No escribe nada.
        // @ Devolvemos:
        // (array) 'ok', 'cambios' y 'resumen', que es otro si cambia la lista; si no se puede, 'ok' a false y 'motivo'; si falla
        // la base, 'error'.
        try {
            $respuesta = $this->mirar(array());
        } catch (\Throwable $e) {
            error_log('Cambios del cierre: ' . $e);
            $respuesta = array('error' => $this->CReorganizar->montarAdvertencia('danger', 'No se ha podido mirar el cierre: vuelve a lanzarlo.', 'OK'));
        }
        return $respuesta;
    }

    private function mirar($soloEstos)
    {
        // @ Objetivo:
        // Lo de calcular(), sin recoger el fallo.
        // @ Parametros:
        // $soloEstos -> (array) Los idArticulo que se miran. Vacío, todos.
        $albaranes = $this->CReorganizar->albaranesDelCierre();
        $lineas = $this->leerLineas(array_column($albaranes, 'id'));
        $motivo = $this->comprobar($albaranes, $lineas);
        if ($motivo !== '') {
            $respuesta = array('ok' => false, 'motivo' => $motivo);
        } else {
            $cambios = $this->comparar($albaranes, $lineas, $soloEstos);
            $respuesta = array('ok' => true, 'cambios' => $cambios, 'resumen' => md5(serialize($cambios)));
        }
        return $respuesta;
    }

    public function aplicar($resumen, $carpeta)
    {
        // @ Objetivo:
        // Escribir los cambios que se enseñaron. Si ya no son esos, no escribe nada y devuelve los de ahora.
        // @ Parametros:
        // $resumen -> (string) El de la lista que se enseñó.
        // $carpeta -> (string) Dónde se deja el fichero de los cambios.
        // @ Devolvemos:
        // (array) 'ok', 'aplicados' y 'fichero'; si no se puede, 'ok' a false y 'motivo', con 'cambios' y 'resumen' si la lista
        // es otra; si falla la base o el fichero, 'error', con todo deshecho.
        if (!$this->CReorganizar->ocuparCierre()) {
            $respuesta = array('ok' => false, 'motivo' => 'Hay otro cierre en marcha. Espera a que termine y vuelve a lanzarlo.');
        } else {
            try {
                $calculado = $this->mirar(array());
                if (!$calculado['ok']) {
                    $respuesta = $calculado;
                } elseif ($calculado['resumen'] !== $resumen) {
                    $respuesta = $this->listaDistinta($calculado);
                } elseif (count($calculado['cambios']) === 0) {
                    $respuesta = array('ok' => true, 'aplicados' => 0, 'fichero' => null);
                } else {
                    $respuesta = $this->escribir($calculado, $carpeta);
                }
            } catch (\Throwable $e) {
                error_log('Poner al día el cierre, deshecho: ' . $e);
                $respuesta = array('error' => $this->CReorganizar->montarAdvertencia('danger', 'No se ha podido poner al día el cierre y no ha cambiado nada: vuelve a lanzarlo.', 'OK'));
            }
            $this->CReorganizar->soltarCierre();
        }
        return $respuesta;
    }

    public function quitarDeFamiliaCerrada($productos)
    {
        // @ Objetivo:
        // Quitar los productos cuya familia, o la de arriba, ya tiene su albarán de cierre: no van con los que no tienen familia.
        // @ Parametros:
        // $productos -> (array) con idArticulo.
        // @ Devolvemos:
        // (array) los demás.
        $respuesta = array();
        $candidatas = $this->familiasDe(array_column($productos, 'idArticulo'));
        foreach ($productos as $producto) {
            $cerrada = false;
            foreach ($candidatas[(int) $producto['idArticulo']] as $familia) {
                if ($familia !== 'SINID' && $this->CReorganizar->yaEstaCerrada($familia)) {
                    $cerrada = true;
                }
            }
            if (!$cerrada) {
                $respuesta[] = $producto;
            }
        }
        return $respuesta;
    }

    public function ficheros($carpeta)
    {
        // @ Objetivo:
        // Los ficheros de cambios de este año que siguen en la carpeta, el último primero.
        // @ Devolvemos:
        // (array) sus nombres.
        $rutas = glob($carpeta . 'cambios_cierre_' . $this->ano . '_*.xml');
        return array_reverse(array_map('basename', (array) $rutas));
    }

    private function comprobar($albaranes, $lineas)
    {
        // @ Objetivo:
        // Ver si el cierre se puede poner al día.
        // @ Devolvemos:
        // (string) Por qué no, o vacío.
        $motivo = '';
        $numeros = array();
        $productos = array();
        $vista = $this->consulta('SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', array('vw_movimientos_stock'));
        if (empty($vista['datos'])) {
            $motivo = 'Falta la vista de stock: hay que aplicar la actualización de la base.';
        } elseif (count($albaranes) === 0) {
            $motivo = 'El año ' . $this->ano . ' no está cerrado.';
        } elseif ($this->limite < 1) {
            $motivo = 'El número de productos por albarán de la configuración tiene que ser mayor que cero.';
        }
        foreach ($albaranes as $albaran) {
            if ($motivo === '' && isset($numeros[$albaran['Su_numero']])) {
                $motivo = 'Hay dos albaranes de cierre con el mismo número: ' . $albaran['Su_numero'] . '.';
            } elseif ($motivo === '' && !in_array($albaran['estado'], self::ESTADOS)) {
                $motivo = 'El albarán de cierre ' . $albaran['Su_numero'] . ' está ' . $albaran['estado'] . '.';
            }
            $numeros[$albaran['Su_numero']] = true;
        }
        foreach ($lineas as $linea) {
            if ($motivo === '' && isset($productos[$linea['idArticulo']])) {
                $motivo = 'El producto ' . $linea['idArticulo'] . ' está en dos albaranes del cierre.';
            } elseif ($motivo === '' && $this->modo !== 'estimados' && $this->esEstimado($linea)) {
                $motivo = 'El cierre pasó estimados: elige «Positivos y estimados» en la configuración.';
            }
            $productos[$linea['idArticulo']] = true;
        }
        return $motivo;
    }

    private function comparar($albaranes, $lineas, $soloEstos)
    {
        // @ Objetivo:
        // Lo que pasó cada producto con lo que pasaría hoy.
        // @ Devolvemos:
        // (array) Los que cambian, por albarán y nombre: idArticulo, nombre, albaran, idAlbaran (0, hay que crearlo), idLinea (0,
        // es nuevo), iva, stock (el de los documentos), antes, antesEstimado, costeAntes, ahora, ahoraEstimado y costeAhora.
        $productos = array();
        $porNumero = array();
        $numeros = array();
        foreach ($albaranes as $albaran) {
            $porNumero[$albaran['Su_numero']] = array('id' => (int) $albaran['id'], 'productos' => 0);
            $numeros[$albaran['id']] = $albaran['Su_numero'];
        }
        $pedidos = array_flip($soloEstos);
        foreach ($lineas as $linea) {
            $porNumero[$numeros[$linea['idalbpro']]]['productos']++;
            if (count($pedidos) === 0 || isset($pedidos[$linea['idArticulo']])) {
                $productos[(int) $linea['idArticulo']] = $linea;
            }
        }
        $stocks = $this->leerStocks(array_column($albaranes, 'id'), $soloEstos);
        $excluidos = $this->leerExcluidos();
        foreach ($stocks as $idArticulo => $stock) {
            $pasaria = $stock['stock'] > 0 || ($this->modo === 'estimados' && $stock['compradas'] > 0);
            if (!isset($productos[$idArticulo]) && !isset($excluidos[$idArticulo]) && $pasaria) {
                $productos[$idArticulo] = null;
            }
        }
        ksort($productos);

        $sinStock = array();
        foreach ($productos as $idArticulo => $linea) {
            if ($this->modo === 'estimados' && (!isset($stocks[$idArticulo]) || $stocks[$idArticulo]['stock'] <= 0)) {
                $sinStock[] = array('idArticulo' => $idArticulo, 'stockOn' => isset($stocks[$idArticulo]) ? $stocks[$idArticulo]['stock'] : 0);
            }
        }
        $estimados = array_column($this->CReorganizar->conEstimado($sinStock), 'estimado', 'idArticulo');

        $cambios = array();
        foreach ($productos as $idArticulo => $linea) {
            $cambio = array('idArticulo' => $idArticulo, 'stock' => 0, 'antes' => 0, 'antesEstimado' => false, 'ahora' => 0, 'ahoraEstimado' => false);
            if (isset($stocks[$idArticulo])) {
                $cambio['stock'] = $stocks[$idArticulo]['stock'];
            }
            if ($linea !== null) {
                $cambio['antesEstimado'] = $this->esEstimado($linea);
                $cambio['antes'] = 0 - ($cambio['antesEstimado'] ? $linea['ncant'] : $linea['nunidades']);
            }
            if ($cambio['stock'] > 0) {
                $cambio['ahora'] = $cambio['stock'];
            } elseif (isset($estimados[$idArticulo])) {
                $cambio['ahora'] = $estimados[$idArticulo];
                $cambio['ahoraEstimado'] = true;
            }
            if (abs($cambio['ahora'] - $cambio['antes']) >= self::DIFERENCIA || $cambio['antesEstimado'] !== $cambio['ahoraEstimado']) {
                $cambios[$idArticulo] = $cambio;
            }
        }
        return $this->completar($cambios, $productos, $porNumero, $numeros);
    }

    private function completar($cambios, $lineas, $albaranes, $numeros)
    {
        // @ Objetivo:
        // Añadir a cada cambio su nombre, sus costes, su IVA y el albarán donde está o donde entra.
        // @ Parametros:
        // $cambios y $lineas -> (array) por idArticulo; la línea de uno nuevo es null.
        // $albaranes -> (array) por número, con 'id' y 'productos'; $numeros -> (array) id => número.
        $respuesta = array();
        $nuevos = array();
        foreach ($cambios as $idArticulo => $cambio) {
            if ($lineas[$idArticulo] === null) {
                $nuevos[] = $idArticulo;
            }
        }
        $articulos = $this->leerArticulos(array_keys($cambios));
        $familias = $this->familiasDe($nuevos);
        foreach ($cambios as $idArticulo => $cambio) {
            $linea = $lineas[$idArticulo];
            $cambio['nombre'] = $articulos[$idArticulo]['articulo_name'];
            $cambio['costeAhora'] = (float) $articulos[$idArticulo]['ultimoCoste'];
            if ($linea !== null) {
                $cambio += array('albaran' => $numeros[$linea['idalbpro']], 'idAlbaran' => (int) $linea['idalbpro'], 'idLinea' => (int) $linea['id'],
                    'iva' => (float) $linea['iva'], 'costeAntes' => (float) $linea['costeSiva']);
            } else {
                $numero = $this->albaranParaNuevo($familias[$idArticulo], $albaranes);
                if (!isset($albaranes[$numero])) {
                    $albaranes[$numero] = array('id' => 0, 'productos' => 0);
                }
                $albaranes[$numero]['productos']++;
                $cambio += array('albaran' => $numero, 'idAlbaran' => $albaranes[$numero]['id'], 'idLinea' => 0,
                    'iva' => (float) $articulos[$idArticulo]['iva'], 'costeAntes' => 0);
            }
            $respuesta[$cambio['albaran'] . '|' . $cambio['nombre'] . '|' . $idArticulo] = $cambio;
        }
        ksort($respuesta);
        return array_values($respuesta);
    }

    private function albaranParaNuevo($familias, $albaranes)
    {
        // @ Objetivo:
        // Dónde entra un producto que no estaba: el albarán de su familia o el de la de arriba; con partes, la última; si está
        // lleno, la parte siguiente. Sin ninguno, uno nuevo de la familia principal.
        // @ Parametros:
        // $familias -> (array) la suya y las de arriba, o SINID; $albaranes -> (array) por número, con 'productos'.
        // @ Devolvemos:
        // (string) el número del albarán.
        $respuesta = '';
        foreach ($familias as $familia) {
            $ultima = 0;
            $numeroUltima = '';
            foreach ($albaranes as $numero => $albaran) {
                if (preg_match('/^ID-' . $familia . '(-P(\d+))?#/', $numero, $trozos) === 1) {
                    $parte = isset($trozos[2]) ? (int) $trozos[2] : 1;
                    if ($parte > $ultima) {
                        $ultima = $parte;
                        $numeroUltima = $numero;
                    }
                }
            }
            if ($respuesta === '' && $ultima > 0) {
                $respuesta = $numeroUltima;
                if ($albaranes[$numeroUltima]['productos'] >= $this->limite) {
                    $respuesta = 'ID-' . $familia . '-P' . ($ultima + 1) . '#' . $this->serie;
                }
            }
        }
        if ($respuesta === '') {
            $respuesta = 'ID-' . end($familias) . '#' . $this->serie;
        }
        return $respuesta;
    }

    private function familiasDe($ids)
    {
        // @ Objetivo:
        // Las familias de cada producto donde se busca su albarán: la suya, la más concreta, y las de arriba.
        // @ Devolvemos:
        // (array) idArticulo => sus familias, o SINID si no tiene.
        $respuesta = array();
        if (count($ids) > 0) {
            $familias = $this->consulta('SELECT idFamilia, familiaNombre, familiaPadre FROM familias');
            $arbol = ClaseHojasConteo::arbolFamilias((array) $familias['datos']);
            $padres = array_column((array) $familias['datos'], 'familiaPadre', 'idFamilia');
            $suyas = array();
            $deProductos = $this->consulta('SELECT idArticulo, idFamilia FROM articulosFamilias WHERE idArticulo IN (' . $this->numeros($ids) . ')');
            foreach ((array) $deProductos['datos'] as $fila) {
                $suyas[$fila['idArticulo']][] = $fila['idFamilia'];
            }
            foreach ($ids as $id) {
                $cadena = array();
                $familia = isset($suyas[$id]) ? ClaseHojasConteo::familiaDelProducto($suyas[$id], $arbol) : null;
                while ($familia !== null) {
                    $cadena[] = $familia;
                    $padre = (int) $padres[$familia];
                    $familia = isset($arbol[$padre]) ? $padre : null;
                }
                $respuesta[(int) $id] = count($cadena) > 0 ? $cadena : array('SINID');
            }
        }
        return $respuesta;
    }

    private function escribir($calculado, $carpeta)
    {
        // @ Objetivo:
        // Guardar los cambios y su fichero en una transacción. Antes de escribir bloquea lo suyo y lo vuelve a comparar: si un
        // documento ha entrado mientras tanto, no escribe.
        // @ Devolvemos:
        // (array) como aplicar(). Si algo falla, lo deshace y lo recoge aplicar().
        $BDTpv = parent::getDbo();
        $fichero = '';
        $ids = array_column($calculado['cambios'], 'idArticulo');
        $idsAlbaranes = array_column($this->CReorganizar->albaranesDelCierre(), 'id');
        $BDTpv->begin_transaction();
        try {
            $this->consulta('SELECT id FROM albprot WHERE id IN (' . $this->numeros($idsAlbaranes) . ') FOR UPDATE');
            $this->consulta('SELECT id FROM albprolinea WHERE idalbpro IN (' . $this->numeros($idsAlbaranes) . ') FOR UPDATE');
            $this->consulta('SELECT id FROM articulosStocks WHERE idTienda = ? AND idArticulo IN (' . $this->numeros($ids) . ') FOR UPDATE', array($this->idTienda));
            $deAhora = $this->mirar($ids);
            if (!$deAhora['ok'] || $deAhora['resumen'] !== $calculado['resumen']) {
                $BDTpv->rollback();
                $respuesta = $this->mirar(array());
                if ($respuesta['ok']) {
                    $respuesta = $this->listaDistinta($respuesta);
                }
            } else {
                $guardados = $this->guardar($calculado['cambios']);
                $fichero = $this->nombreDeFichero($carpeta);
                $xml = new ClaseIOXML($carpeta . $fichero, __DIR__ . '/../cambios_cierre_v1.xsd');
                $xml->guardar($this->componerXML($guardados));
                $BDTpv->commit();
                $respuesta = array('ok' => true, 'aplicados' => count($ids), 'fichero' => $fichero);
            }
        } catch (\Throwable $e) {
            $BDTpv->rollback();
            if ($fichero !== '' && file_exists($carpeta . $fichero)) {
                unlink($carpeta . $fichero);
            }
            throw $e;
        }
        return $respuesta;
    }

    private function guardar($cambios)
    {
        // @ Objetivo:
        // Las líneas, las existencias y los totales de los albaranes tocados.
        // @ Devolvemos:
        // (array) los cambios, cada uno con el texto de su línea.
        $productos = array();
        foreach ($cambios as $cambio) {
            $productos[] = array('idArticulo' => $cambio['idArticulo'], 'stockOn' => $cambio['stock']);
        }
        $estimados = array_column($this->CReorganizar->conEstimado($productos), 'estimado', 'idArticulo');
        $creados = array();
        $tocados = array();
        foreach ($cambios as $i => $cambio) {
            $idArticulo = $cambio['idArticulo'];
            if ($cambio['idAlbaran'] === 0) {
                if (!isset($creados[$cambio['albaran']])) {
                    $creados[$cambio['albaran']] = $this->crearAlbaran($cambio['albaran']);
                }
                $cambio['idAlbaran'] = $creados[$cambio['albaran']];
            }
            $producto = array('stockOn' => $cambio['stock']);
            if ($this->modo !== 'positivos') {
                $producto['estimado'] = isset($estimados[$idArticulo]) ? $estimados[$idArticulo] : 0;
            }
            $unidades = $cambio['ahoraEstimado'] ? 0 : $cambio['ahora'];
            $cambios[$i]['texto'] = $this->guardarLinea($cambio, $unidades, $producto);
            // Lo que dicen los documentos menos lo que se lleva el cierre: no queda resto de un stock que no cuadraba
            alArticulosStocks::actualizarStock($idArticulo, $this->idTienda, round($cambio['stock'] - $unidades, 6), K_STOCKARTICULO_REGULARIZA);
            $tocados[$cambio['idAlbaran']] = true;
        }
        foreach ($tocados as $idAlbaran => $tocado) {
            $this->sumarTotales($idAlbaran);
        }
        return $cambios;
    }

    private function guardarLinea($cambio, $unidades, $producto)
    {
        // @ Objetivo:
        // Corregir la línea del producto, o añadirla si es nuevo. Un estimado va en la cantidad, sin unidades.
        // @ Devolvemos:
        // (string) el texto de la línea.
        preg_match('/^ID-(.+?)(-P\d+)?#/', $cambio['albaran'], $trozos);
        $detalle = descripcionDeCierre($cambio['nombre'], $producto, $trozos[1]);
        if ($cambio['idLinea'] > 0) {
            $this->escribeSql(
                'UPDATE albprolinea SET ncant = ?, nunidades = ?, costeSiva = ?, cdetalle = ? WHERE id = ?',
                array(0 - $cambio['ahora'], 0 - $unidades, $cambio['costeAhora'], $detalle, $cambio['idLinea'])
            );
        } else {
            $articulo = $this->CReorganizar->articulosAlbaranCierre($cambio['idArticulo']);
            $ultima = $this->consulta('SELECT COALESCE(MAX(nfila), 0) AS fila FROM albprolinea WHERE idalbpro = ?', array($cambio['idAlbaran']));
            $this->escribeSql(
                'INSERT INTO albprolinea (idalbpro, Numalbpro, idArticulo, cref, ccodbar, cdetalle, ncant, nunidades, costeSiva, iva, nfila, estadoLinea, ref_prov, idpedpro)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)',
                array($cambio['idAlbaran'], $cambio['idAlbaran'], $cambio['idArticulo'], '', $articulo['ccodbar'], $detalle, 0 - $cambio['ahora'], 0 - $unidades,
                    $cambio['costeAhora'], $cambio['iva'], (int) $ultima['datos'][0]['fila'] + 1, 'Activo', '')
            );
        }
        return $detalle;
    }

    private function crearAlbaran($numero)
    {
        // @ Objetivo:
        // Un albarán de cierre sin líneas. No se usa el guardado de compras porque mueve las existencias.
        // @ Devolvemos:
        // (int) su id.
        $escrito = $this->escribeSql(
            'INSERT INTO albprot (Su_numero, Fecha, idTienda, idUsuario, idProveedor, estado, formaPago, total_siniva, total) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0)',
            array($numero, $this->ano . '-12-31 00:00:00', $this->idTienda, (int) $_SESSION['usuarioTpv']['id'], $this->idProveedor, 'Guardado', '')
        );
        $id = (int) $escrito['insert_id'];
        $this->escribeSql('UPDATE albprot SET Numalbpro = ? WHERE id = ?', array($id, $id));
        return $id;
    }

    private function sumarTotales($idAlbaran)
    {
        // @ Objetivo:
        // La base, el IVA y el total del albarán, sumando sus líneas enteras. Uno exportado vuelve a «Guardado».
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
        $this->escribeSql('UPDATE albprot SET total_siniva = ?, total = ?, estado = ? WHERE id = ?', array($base, $base + $cuota, 'Guardado', (int) $idAlbaran));
    }

    private function nombreDeFichero($carpeta)
    {
        // @ Objetivo: un nombre que no esté en la carpeta.
        $nombre = 'cambios_cierre_' . $this->ano . '_' . date('Ymd_His');
        $respuesta = $nombre . '.xml';
        $vez = 2;
        while (file_exists($carpeta . $respuesta)) {
            $respuesta = $nombre . '_' . $vez . '.xml';
            $vez++;
        }
        return $respuesta;
    }

    private function componerXML($cambios)
    {
        // @ Objetivo:
        // El fichero para el año nuevo: de cada producto, lo que llevaba el cierre y lo que lleva ahora.
        // @ Devolvemos:
        // (SimpleXMLElement)
        $tienda = $this->consulta('SELECT nif FROM tiendas WHERE idTienda = ?', array($this->idTienda));
        $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><CambiosCierre/>');
        $cabecera = $xml->addChild('Cabecera');
        $cabecera->Tienda = $this->idTienda;
        $cabecera->NIF = $tienda['datos'][0]['nif'];
        $cabecera->Ano = $this->ano;
        $cabecera->FechaHora = date('Y-m-d\TH:i:s');
        $cabecera->Modo = $this->modo;
        $productos = $xml->addChild('Productos');
        foreach ($cambios as $cambio) {
            $producto = $productos->addChild('Producto');
            $producto->IdArticulo = $cambio['idArticulo'];
            // Sin caracteres de control: el XML no los admite
            $producto->Nombre = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $cambio['nombre']);
            $producto->Albaran = $cambio['albaran'];
            $producto->IVA = ClaseComprobacionStockCantidad::comoTexto($cambio['iva']);
            $producto->Texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $cambio['texto']);
            $antes = $producto->addChild('Antes');
            $antes->Coste = ClaseComprobacionStockCantidad::comoTexto($cambio['costeAntes']);
            $antes->Cantidad = ClaseComprobacionStockCantidad::comoTexto($cambio['antes']);
            $ahora = $producto->addChild('Ahora');
            $ahora->Coste = ClaseComprobacionStockCantidad::comoTexto($cambio['costeAhora']);
            $ahora->Cantidad = ClaseComprobacionStockCantidad::comoTexto($cambio['ahora']);
            $ahora->Estimado = $cambio['ahoraEstimado'] ? 'true' : 'false';
        }
        return $xml;
    }

    private function listaDistinta($calculado)
    {
        // @ Objetivo: decir que la lista ya no es la que se enseñó, y devolver la de ahora.
        $calculado['ok'] = false;
        $calculado['motivo'] = 'La lista ha cambiado mientras la mirabas y no se ha aplicado nada: revísala otra vez.';
        return $calculado;
    }

    private function esEstimado($linea)
    {
        // @ Objetivo: si la línea pasó un estimado: cantidad sin unidades.
        return (float) $linea['nunidades'] == 0 && (float) $linea['ncant'] != 0;
    }

    private function leerLineas($idsAlbaranes)
    {
        // @ Objetivo: las líneas activas de unos albaranes.
        $lineas = array('datos' => null);
        if (count($idsAlbaranes) > 0) {
            $lineas = $this->consulta(
                'SELECT id, idalbpro, idArticulo, ncant, nunidades, costeSiva, iva FROM albprolinea'
                . ' WHERE estadoLinea = "Activo" AND idalbpro IN (' . $this->numeros($idsAlbaranes) . ') ORDER BY id'
            );
        }
        return (array) $lineas['datos'];
    }

    private function leerStocks($idsAlbaranes, $soloEstos)
    {
        // @ Objetivo:
        // Las existencias que dicen los documentos del año, sin los albaranes del cierre.
        // @ Devolvemos:
        // (array) idArticulo => 'stock' y 'compradas'.
        $filtro = '';
        if (count($soloEstos) > 0) {
            $filtro = ' AND v.idArticulo IN (' . $this->numeros($soloEstos) . ')';
        }
        $filas = $this->consulta(
            'SELECT v.idArticulo, SUM(v.entradas - v.salidas + v.conteos) AS stock, SUM(v.entradas) AS compradas FROM vw_movimientos_stock v'
            . ' WHERE v.ejercicio = ? AND v.idTienda = ? AND NOT (v.tipo = "Compra" AND v.idDocumento IN (' . $this->numeros($idsAlbaranes) . '))' . $filtro
            . ' GROUP BY v.idArticulo',
            array($this->ano, $this->idTienda)
        );
        $respuesta = array();
        foreach ((array) $filas['datos'] as $fila) {
            $respuesta[(int) $fila['idArticulo']] = array('stock' => (float) $fila['stock'], 'compradas' => (float) $fila['compradas']);
        }
        return $respuesta;
    }

    private function leerExcluidos()
    {
        // @ Objetivo: los productos de las familias excluidas en la configuración, por idArticulo.
        $filas = array('datos' => null);
        if (count($this->excluidas) > 0) {
            $filas = $this->consulta('SELECT DISTINCT idArticulo FROM articulosFamilias WHERE idFamilia IN (' . $this->numeros($this->excluidas) . ')');
        }
        return array_column((array) $filas['datos'], 'idArticulo', 'idArticulo');
    }

    private function leerArticulos($ids)
    {
        // @ Objetivo: el nombre, el último coste y el IVA de unos productos, por su número.
        $filas = array('datos' => null);
        if (count($ids) > 0) {
            $filas = $this->consulta('SELECT idArticulo, articulo_name, ultimoCoste, iva FROM articulos WHERE idArticulo IN (' . $this->numeros($ids) . ')');
        }
        return array_column((array) $filas['datos'], null, 'idArticulo');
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
