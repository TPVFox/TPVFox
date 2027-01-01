<?php

include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesModelo.php';
include_once $URLCom . '/modulos/mod_relaciones/clases/Relaciones.php';
include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesTipos.php';
include_once $URLCom . '/clases/Proveedores.php';

// @ Objetivo
// Aplicar una relación a lo que queda de su producto en un periodo, o a la parte que se elija,
// para preparar el albarán que lo registra. Cada línea lleva el signo que le dan su sentido y el
// documento: en un albarán de proveedor, las entradas restan y las salidas suman; en uno de
// cliente, al revés.
// La forma pone su regla de cantidades y de coste; hoy se aplica la de uno a varios, el
// escandallo de un despiece. No escribe en ninguna tabla: lo calculado lo usa quien prepara
// el albarán.
class RelacionesAplicacion extends RelacionesModelo
{
    const DOCUMENTO_PROVEEDOR = 'proveedor';
    const DOCUMENTO_CLIENTE = 'cliente';
    // Lo que puede bailar una cantidad ya guardada por el redondeo a gramos de sus líneas.
    const RESTO_DE_REDONDEO = 0.01;
    // Las entradas anteriores de las que se resta una venta que no cabe en la última, si no llega otro número.
    const ENTRADAS_ANTERIORES = 3;
    // Lo más que se mueve la primera de dos piezas para cuadrar el albarán, en diezmilésimas de euro por unidad.
    const CAMBIO_MAXIMO = 60;

    public function calcular($peticion, $consultaDeExistencias)
    {
        // @ Objetivo
        // Todo lo que se enseña antes de preparar el albarán: el periodo, la versión que regía,
        // lo disponible según los movimientos y las aplicaciones anteriores, el coste de partida,
        // el aviso de proceso duplicado, la cantidad que entra en la receta, el escandallo, lo que
        // quedaría de cada pieza al final del periodo y las líneas del albarán.
        // @ Parametros
        //      $peticion -> (array) idProveedor, numRelacion, tipoPeriodo, periodo, version
        //                   ('periodo', la que regía en la fecha del albarán, o 'vigente'),
        //                   idProveedorTraspaso, precios (por idArticulo, como se escribieron),
        //                   ajustePeso, ajusteValor, cantidad (la que entra en la receta, como se
        //                   escribió; vacía, lo disponible menos lo de las hermanas) y hermanas (por
        //                   receta hermana, numRelacion, toma, cantidad, precios, ajustePeso y ajusteValor;
        //                   false si la lista llegó mal), y porEntradas ('1' para repartir el mes
        //                   entre sus albaranes de entrada), y cantidades ('vendido', para que cada
        //                   receta añadida sin cantidad escrita tome la que cubre lo vendido). Quien
        //                   prepara por entradas añade citaDeLaEntrada, que va tras la relación en el
        //                   detalle de cada línea, y con lo vendido manda cantidades 'escritas': cada
        //                   receta toma la suya, y vacía, nada; y loQueSobro, por producto, lo del mes
        //                   anterior que aún pueden usar sus recetas, y deAntes, por receta, lo que pasó de
        //                   las entradas de antes. validar ('1') compara el periodo con sus
        //                   despieces guardados y deja aplicar lo que falta de uno ya aplicado.
        //                   entradasAnteriores, las que se miran en cuentaPorEntrada().
        //      $consultaDeExistencias -> el objeto que lee los movimientos de un producto en un
        //                   periodo (ClaseComprobacionStockConsulta de mod_reorganizacion).
        // @ Devolvemos
        //      ['ok'] (bool), ['datos'] con lo calculado hasta donde se pudo, y ['avisos'].
        $respuesta = array('ok' => false, 'datos' => array(), 'avisos' => array());
        $proveedor = null;
        $periodo = null;
        $version = null;
        $entrada = null;
        $porEntradas = isset($peticion['porEntradas']) && $peticion['porEntradas'] === '1';
        $cita = '';
        if (isset($peticion['citaDeLaEntrada'])) {
            $cita = $peticion['citaDeLaEntrada'];
        }
        $cantidades = '';
        if (isset($peticion['cantidades'])) {
            $cantidades = $peticion['cantidades'];
        }
        $pideValidar = isset($peticion['validar']) && $peticion['validar'] === '1';
        $validar = $pideValidar && $cita === '';
        // Los despieces guardados del periodo, y si con ellos ya no queda nada del producto de partida.
        $guardados = array('despieces' => array(), 'sinRepartir' => array(), 'delProducto' => false, 'aMano' => false);
        $costesDeLoGuardado = array();
        $agotado = false;
        $restoAMano = false;
        $hayQueRevisar = false;
        $recetas = array();

        if ($porEntradas && $peticion['tipoPeriodo'] !== 'mes') {
            $respuesta['avisos'][] = $this->montarAdvertencia('warning', 'Un albarán por cada albarán de entrada solo se prepara al aplicar un mes: elige un mes o quita la opción.');
        } elseif (!ctype_digit((string) $peticion['idProveedor']) || !ctype_digit((string) $peticion['numRelacion'])
            || ($peticion['idProveedorTraspaso'] !== '' && !ctype_digit((string) $peticion['idProveedorTraspaso']))) {
            $respuesta['avisos'][] = $this->montarAdvertencia('warning', 'Falta elegir el proveedor o la relación: elígelos en la lista y vuelve a calcular.');
        } else {
            $proveedor = $this->proveedorEspecial((int) $peticion['idProveedor']);
            if (isset($proveedor['error'])) {
                $respuesta['avisos'][] = $proveedor['error'];
                $proveedor = null;
            }
        }

        if ($proveedor !== null) {
            $periodo = $this->periodo($peticion['tipoPeriodo'], $peticion['periodo']);
            if (isset($periodo['error'])) {
                $respuesta['avisos'][] = $periodo['error'];
                $periodo = null;
            } else {
                $periodo = $periodo['datos'];
                $respuesta['datos']['periodo'] = $periodo;
            }
        }

        if ($periodo !== null) {
            $cualVersion = 'periodo';
            if (isset($peticion['version'])) {
                $cualVersion = $peticion['version'];
            }
            if ($cualVersion !== 'periodo' && $cualVersion !== 'vigente') {
                $respuesta['avisos'][] = $this->montarAdvertencia('warning', 'Falta elegir qué versión del despiece se aplica: la que regía en el periodo o la vigente.');
            } else {
                // La que regía se busca en la fecha del albarán; la vigente, en la de hoy.
                $fechaDeLaVersion = $periodo['fecha'];
                if ($cualVersion === 'vigente') {
                    $fechaDeLaVersion = date('Y-m-d');
                }
                $version = $this->versionAplicable((int) $peticion['numRelacion'], $fechaDeLaVersion);
                if (isset($version['error'])) {
                    $respuesta['avisos'][] = $version['error'];
                    $version = null;
                } else {
                    $version = $version['datos'];
                    $respuesta['datos']['version'] = $version;
                    $respuesta['datos']['cualVersion'] = $cualVersion;
                    $aviso = $this->avisoDeVersion((int) $peticion['numRelacion'], $version, $periodo['fecha'], $cualVersion);
                    if ($aviso !== null) {
                        $respuesta['avisos'][] = $aviso;
                    }
                    foreach ($version['lineas'] as $linea) {
                        if ($linea['sentido'] === 'entrada') {
                            $entrada = $linea;
                        }
                    }
                }
            }
        }

        $hermanas = array();
        $arbol = array('raiz' => array(), 'derivados' => array());
        if ($version !== null) {
            $leidas = $this->hermanasDeLaPeticion($peticion, $version, $entrada, $fechaDeLaVersion);
            if (!isset($leidas['error'])) {
                $hermanas = $leidas['datos'];
                $leidas = $this->colocarRecetas($version, $entrada, $hermanas);
            }
            if (isset($leidas['error'])) {
                $respuesta['avisos'][] = $leidas['error'];
                $version = null;
            } else {
                $arbol = $leidas['datos'];
            }
        }

        $disponible = null;
        if ($version !== null) {
            $traspaso = 0;
            if ($peticion['idProveedorTraspaso'] !== '') {
                $traspaso = (int) $peticion['idProveedorTraspaso'];
            }
            $anteriores = self::ENTRADAS_ANTERIORES;
            if (isset($peticion['entradasAnteriores'])) {
                $anteriores = (int) $peticion['entradasAnteriores'];
            }
            $lectura = $this->cuentaPorEntrada((int) $entrada['idArticulo'], $periodo, $traspaso, $anteriores, $porEntradas, $consultaDeExistencias);
            if (isset($lectura['error'])) {
                $respuesta['avisos'][] = $lectura['error'];
            } else {
                if ($peticion['tipoPeriodo'] === 'lote' && count($lectura['datos']['entradas']) === 1) {
                    $cita = ' · ENT ' . $lectura['datos']['entradas'][0]['numero'];
                }
                $respuesta['datos']['cantidadADespiezar'] = $lectura['datos']['existencias'];
                $respuesta['datos']['primeraEntrada'] = $lectura['datos']['primeraEntrada'];
                $respuesta['datos']['mermaAnterior'] = $lectura['datos']['mermaAnterior'];
                $respuesta['datos']['enTemporales'] = $lectura['datos']['enTemporales'];
                $respuesta['datos']['disponible'] = $lectura['datos']['disponible'];
                $leidos = array('datos' => null);
                if ($pideValidar) {
                    $leidos = $this->despiecesDelPeriodo((int) $peticion['idProveedor'], $entrada['idArticulo'], $version['numRelacion'], $periodo, $traspaso);
                }
                if (isset($leidos['error'])) {
                    $respuesta['avisos'][] = $leidos['error'];
                    $validar = false;
                } else {
                    if ($pideValidar) {
                        // También al preparar cada entrada: el mismo coste que se enseñó al calcular.
                        $costesDeLoGuardado = $this->costesDeLasPiezas($leidos['datos']['despieces']);
                    }
                    if ($validar) {
                        $guardados = $leidos['datos'];
                        $agotado = $leidos['datos']['delProducto'] && $lectura['datos']['disponible'] <= self::RESTO_DE_REDONDEO;
                        $restoAMano = $leidos['datos']['aMano'] && !$agotado;
                        $deLoDespiezado = $this->avisosDeLoDespiezado($guardados, $entrada, $lectura['datos'], $periodo, $traspaso, $consultaDeExistencias);
                        $hayQueRevisar = $deLoDespiezado['deMas'];
                        foreach ($deLoDespiezado['avisos'] as $avisoDeLoGuardado) {
                            $respuesta['avisos'][] = $avisoDeLoGuardado;
                        }
                    }
                    if ($agotado) {
                        $disponible = 0.0;
                        if (count($hermanas) === 0) {
                            // Las recetas con que se hizo lo guardado, sin tener que añadirlas.
                            $leidas = $this->recetasDeLosDespieces($guardados['despieces'], $version['numRelacion'], $fechaDeLaVersion);
                            if (!isset($leidas['error'])) {
                                $peticion['hermanas'] = $leidas['datos'];
                                $leidas = $this->hermanasDeLaPeticion($peticion, $version, $entrada, $fechaDeLaVersion);
                            }
                            if (!isset($leidas['error'])) {
                                $hermanas = $leidas['datos'];
                                $leidas = $this->colocarRecetas($version, $entrada, $hermanas);
                            }
                            if (isset($leidas['error'])) {
                                $respuesta['avisos'][] = $leidas['error'];
                                $disponible = null;
                            } else {
                                $arbol = $leidas['datos'];
                            }
                        }
                    } elseif ($lectura['datos']['existencias'] <= 0) {
                        $respuesta['avisos'][] = $this->montarAdvertencia('warning', 'No hay nada que despiezar de «' . $entrada['articulo'] . '» del '
                            . $this->fechaLegible($periodo['desde']) . ' al ' . $this->fechaLegible($periodo['hasta'])
                            . ': no entró nada o se vendió todo entero. Elige otro periodo.');
                    } else {
                        $disponible = $lectura['datos']['disponible'];
                    }
                }
            }
        }

        $costeDePartida = null;
        if ($disponible !== null) {
            $coste = $this->costeDePartida($entrada['idArticulo']);
            if (isset($coste['error'])) {
                $respuesta['avisos'][] = $coste['error'];
            } else {
                $costeDePartida = $coste['datos'];
                $respuesta['datos']['costeDePartida'] = $costeDePartida;
            }
        }

        if ($costeDePartida !== null && $cantidades !== 'escritas' && ($cantidades === 'vendido' || in_array('vendido', array_column($hermanas, 'toma'), true))) {
            $partida = array('idArticulo' => (int) $entrada['idArticulo'], 'disponible' => $disponible, 'escrita' => $restoAMano ? 0.0 : null);
            $enLaElegida = $this->cantidadEscrita(isset($peticion['cantidad']) ? $peticion['cantidad'] : '', $entrada['unidad']);
            // La que no vale la rechaza después cantidadAplicada().
            if (isset($enLaElegida['datos'])) {
                $partida['escrita'] = $enLaElegida['datos'];
            }
            $conLoVendido = $this->conLoVendido($version, $hermanas, $arbol, $partida, $periodo, $traspaso, (int) $peticion['idProveedor'], $consultaDeExistencias);
            if (isset($conLoVendido['error'])) {
                $respuesta['avisos'][] = $conLoVendido['error'];
                $costeDePartida = null;
            } else {
                $hermanas = $conLoVendido['datos'];
                if ($guardados['delProducto']) {
                    // Lo que falta por el redondeo de lo ya guardado no se vuelve a aplicar.
                    foreach ($hermanas as $posicion => $hermana) {
                        if (isset($hermana['calculada']) && $hermana['calculada'] <= 2 * self::RESTO_DE_REDONDEO) {
                            $hermanas[$posicion]['calculada'] = 0.0;
                        }
                    }
                }
                foreach ($conLoVendido['avisos'] as $avisoDeLaUsada) {
                    $respuesta['avisos'][] = $avisoDeLaUsada;
                }
                $sinGuardar = $this->avisoDeLoPreparadoAntes($entrada, $periodo['desde']);
                if ($sinGuardar !== null) {
                    $respuesta['avisos'][] = $sinGuardar;
                }
            }
        }

        // El aviso va antes que la cantidad: sin nada disponible, dice qué documentos lo consumieron.
        $cantidad = null;
        if ($costeDePartida !== null) {
            $aviso = $this->avisoDeDuplicado(array($entrada['idArticulo']), (int) $peticion['idProveedor'], $periodo['desde'], $periodo['hasta']);
            if (isset($aviso['error'])) {
                $respuesta['avisos'][] = $aviso['error'];
            } else {
                $respuesta['datos']['aviso'] = $aviso['datos'];
                if ($validar) {
                    $avisoDeDuplicado = $this->avisoDeLosDespiecesSinGuardar((int) $entrada['idArticulo'], $periodo);
                } else {
                    $avisoDeDuplicado = $this->advertenciaDeDuplicado($aviso['datos'], $entrada['articulo'], $periodo['desde']);
                }
                if ($avisoDeDuplicado !== null) {
                    $respuesta['avisos'][] = $avisoDeDuplicado;
                }
                $escrita = '';
                if (isset($peticion['cantidad'])) {
                    $escrita = $peticion['cantidad'];
                }
                $calculada = null;
                if ($cantidades === 'escritas') {
                    $calculada = (float) $escrita;
                    $escrita = '';
                    foreach ($hermanas as $posicion => $hermana) {
                        $hermanas[$posicion]['calculada'] = (float) $hermana['escrita'];
                        $hermanas[$posicion]['escrita'] = '';
                        // Lo vendido ya se descontó al calcular el mes.
                        $hermanas[$posicion]['toma'] = 'escrita';
                    }
                }
                $deLaRaiz = array();
                foreach ($arbol['raiz'] as $indice) {
                    $deLaRaiz[] = $hermanas[$indice];
                }
                if ($restoAMano && trim($escrita) === '') {
                    // Lo que deja un despiece a mano puede ser merma: solo entra si se escribe.
                    $calculada = 0.0;
                    $respuesta['avisos'][] = $this->montarAdvertencia('info', 'Quedan ' . $this->numeroLegible($disponible) . ' ' . $entrada['unidad'] . ' de «'
                        . $entrada['articulo'] . '» sin despiezar. Si no son merma, escribe la cantidad y vuelve a calcular.');
                }
                if ($agotado && trim($escrita) === '') {
                    $elegida = array('datos' => array('principal' => 0.0, 'hermanas' => array_fill(0, count($deLaRaiz), 0.0)));
                } else {
                    $elegida = $this->cantidadAplicada($escrita, $disponible, $entrada, $periodo, $deLaRaiz, $calculada);
                }
                if (isset($elegida['error'])) {
                    $respuesta['avisos'][] = $elegida['error'];
                } else {
                    $cantidad = $elegida['datos']['principal'];
                    $respuesta['datos']['cantidad'] = $cantidad;
                }
            }
        }

        if ($cantidad !== null) {
            // De arriba abajo: primero las recetas del producto de partida —la elegida y sus hermanas,
            // en el orden en que llegan—, y después las de cada derivado, cuando ya están calculadas
            // todas las que lo generan.
            $precios = array();
            if (is_array($peticion['precios'])) {
                $precios = $peticion['precios'];
            }
            $ajuste = $this->ajusteDeLaReceta($version, $peticion['ajustePeso'], $peticion['ajusteValor']);
            $recetas = array(array('numRelacion' => (int) $version['numRelacion'], 'nombre' => $this->nombreDeLaReceta($version), 'version' => $version,
                'idEntrada' => (int) $entrada['idArticulo'], 'entrada' => $entrada['articulo'], 'unidad' => $entrada['unidad'], 'deDerivado' => null,
                'cantidad' => $cantidad, 'precios' => $precios, 'ajustePeso' => $ajuste['peso'], 'ajusteValor' => $ajuste['valor']));
            foreach ($arbol['raiz'] as $posicion => $indice) {
                $hermana = $hermanas[$indice];
                $hermana['cantidad'] = $elegida['datos']['hermanas'][$posicion];
                $hermana['deDerivado'] = null;
                $recetas[] = $hermana;
            }
            $calculadas = $this->recetasCalculadas($recetas, $costeDePartida['coste']);
            $derivados = array();
            $loQueSobro = null;
            if ($cita !== '') {
                // El mes ya contó lo que sobró: cada entrada usa lo que le mandan.
                $loQueSobro = isset($peticion['loQueSobro']) ? $peticion['loQueSobro'] : array();
                foreach ($hermanas as $posicion => $hermana) {
                    $hermanas[$posicion]['deAntes'] = isset($peticion['deAntes'][$hermana['numRelacion']]) ? $peticion['deAntes'][$hermana['numRelacion']] : 0.0;
                }
            }
            foreach ($arbol['derivados'] as $grupo) {
                if (!isset($calculadas['error'])) {
                    $delDerivado = $this->recetasDelDerivado($grupo, $hermanas, $calculadas['datos'], $costesDeLoGuardado, $loQueSobro, $periodo, $traspaso, $consultaDeExistencias);
                    if (isset($delDerivado['error'])) {
                        $calculadas = $delDerivado;
                    } else {
                        $derivados[] = $delDerivado['datos']['derivado'];
                        $calculadas['datos'] = array_merge($calculadas['datos'], $delDerivado['datos']['recetas']);
                        $calculadas['avisos'] = array_merge($calculadas['avisos'], $delDerivado['avisos']);
                    }
                }
            }
            if (isset($calculadas['error'])) {
                $respuesta['avisos'][] = $calculadas['error'];
                $recetas = array();
                if (isset($calculadas['sinPrecio'])) {
                    $respuesta['datos']['sinPrecio'] = $calculadas['sinPrecio'];
                }
            } else {
                $recetas = $calculadas['datos'];
                $idArticulos = array((int) $entrada['idArticulo']);
                foreach ($recetas as $receta) {
                    foreach ($receta['version']['lineas'] as $linea) {
                        if ($linea['sentido'] === 'salida') {
                            $idArticulos[] = (int) $linea['idArticulo'];
                        }
                    }
                }
                $articulos = $this->datosDeLineas(array_values(array_unique($idArticulos)));
                if (isset($articulos['error'])) {
                    $respuesta['avisos'][] = $articulos['error'];
                } else {
                    // Las líneas de cada receta van juntas, numeradas seguidas.
                    $lineas = array();
                    foreach ($recetas as $receta) {
                        if ($receta['escandallo'] !== null) {
                            $etiqueta = ' · REL ' . $receta['version']['numRelacion'] . ' v' . $receta['version']['version'] . $cita;
                            foreach ($this->lineasDelAlbaran($receta['escandallo'], $articulos['datos'], self::DOCUMENTO_PROVEEDOR, $etiqueta) as $linea) {
                                $linea['nfila'] = count($lineas) + 1;
                                $lineas[] = $linea;
                            }
                        }
                    }
                    $respuesta['datos']['escandallo'] = $recetas[0]['escandallo'];
                    $respuesta['datos']['lineas'] = $lineas;
                    $respuesta['datos']['proveedor'] = $proveedor['datos'];
                    foreach ($calculadas['avisos'] as $avisoDelEscandallo) {
                        $respuesta['avisos'][] = $avisoDelEscandallo;
                    }
                    $conOtroIva = $this->ivaDistinto($lineas);
                    if (count($conOtroIva) > 0) {
                        $respuesta['avisos'][] = $this->montarAdvertencia('warning', 'Otro IVA que el de «' . $entrada['articulo'] . '» en: '
                            . implode(', ', $conOtroIva) . '. El albarán queda a 0,00 € sin IVA, pero su IVA no se compensa: revísalo antes de guardarlo.');
                    }
                    $desajuste = $this->desajusteDeLasRecetas($recetas, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
                    $desajuste['datos']['minimo'] = $desajuste['datos']['minimos'][$recetas[0]['numRelacion']];
                    $respuesta['datos']['desajuste'] = $desajuste['datos'];
                    $respuesta['datos']['recetas'] = array();
                    foreach ($recetas as $receta) {
                        $respuesta['datos']['recetas'][] = array('numRelacion' => $receta['numRelacion'], 'nombre' => $receta['nombre'], 'version' => $receta['version']['version'],
                            'idEntrada' => $receta['idEntrada'], 'entrada' => $receta['entrada'], 'unidad' => $receta['unidad'], 'deDerivado' => $receta['deDerivado'],
                            'cantidad' => $receta['cantidad'], 'costeDePartida' => $receta['costeDePartida'], 'escandallo' => $receta['escandallo'],
                            'minimo' => $desajuste['datos']['minimos'][$receta['numRelacion']], 'ajustePeso' => (float) $receta['ajustePeso']);
                    }
                    $respuesta['datos']['derivados'] = $derivados;
                    $avisoDeLoQueSobro = $this->avisoDeLoQueSobro($derivados, $periodo);
                    if ($avisoDeLoQueSobro !== null) {
                        $respuesta['avisos'][] = $avisoDeLoQueSobro;
                    }
                    $avisoDeDesajuste = null;
                    if (count($guardados['despieces']) === 0) {
                        $avisoDeDesajuste = $this->advertenciaDeDesajuste($desajuste['datos'], $entrada, $recetas);
                    }
                    if ($avisoDeDesajuste !== null) {
                        if ($validar) {
                            $avisoDeDesajuste['resumen'] = 'Con estas cantidades falta de alguna pieza: está en rojo en la tabla.';
                        }
                        $respuesta['avisos'][] = $avisoDeDesajuste;
                    }
                    $respuesta['datos']['numeroDelAlbaran'] = $this->numeroDelAlbaran($version['tipo']);
                    $respuesta['datos']['destinos'] = array();
                    if ($peticion['tipoPeriodo'] === 'mes' && !$porEntradas && $cita === '') {
                        $destinos = $this->albaranesParaReunir((int) $peticion['idProveedor'], $periodo['fecha'], $respuesta['datos']['numeroDelAlbaran']);
                        if (isset($destinos['error'])) {
                            $respuesta['avisos'][] = $destinos['error'];
                        } else {
                            $respuesta['datos']['destinos'] = $destinos['datos'];
                        }
                    }
                    $respuesta['ok'] = true;
                    if ($validar) {
                        // Sin nada que entre no hay albarán, y lo que falta no se prepara dos veces.
                        $respuesta['ok'] = count($lineas) > 0;
                        $sinGuardar = null;
                        if ($respuesta['ok'] && in_array('vendido', array_column($hermanas, 'toma'), true)) {
                            $sinGuardar = $this->avisoDeLoQueEstaSinGuardar((int) $peticion['idProveedor'], $idArticulos, $periodo);
                        }
                        if ($sinGuardar !== null) {
                            $respuesta['avisos'][] = $sinGuardar;
                            $respuesta['ok'] = false;
                        }
                    }
                    if ($porEntradas && $agotado) {
                        if ($respuesta['ok']) {
                            $respuesta['avisos'][] = $this->montarAdvertencia('warning', 'Lo que falta va en un albarán del mes: quita «Un albarán por cada albarán de entrada» y vuelve a calcular.');
                        }
                        $respuesta['ok'] = false;
                    } elseif ($porEntradas) {
                        // Lo que entra del producto de partida, repartido entre las entradas que no
                        // están citadas, según lo que queda por despiezar de cada una.
                        $delProducto = 0.0;
                        foreach ($recetas as $receta) {
                            if ($receta['deDerivado'] === null) {
                                $delProducto += $receta['cantidad'];
                            }
                        }
                        $reparto = $this->entradasConSuParte($lectura['datos']['entradas'], $delProducto, $entrada['unidad']);
                        if (isset($reparto['error'])) {
                            $respuesta['avisos'][] = $reparto['error'];
                            $respuesta['ok'] = false;
                        } else {
                            $respuesta['datos']['entradas'] = $reparto['datos'];
                            $respuesta['datos']['quedan'] = array_column($lectura['datos']['entradas'], 'queda', 'numero');
                            foreach ($reparto['avisos'] as $aviso) {
                                $respuesta['avisos'][] = $aviso;
                            }
                        }
                    }
                }
            }
        }

        if ($validar && isset($respuesta['datos']['disponible'])) {
            $respuesta['datos']['validacion'] = $this->validacion($recetas, $version, $guardados, $periodo, $traspaso, $consultaDeExistencias);
            $porEntrada = $this->entradasDeLosDespieces($guardados, $entrada, $lectura['datos'], $periodo, $traspaso);
            if (isset($porEntrada['error'])) {
                $respuesta['avisos'][] = $porEntrada['error'];
                $hayQueRevisar = true;
                $porEntrada = array('datos' => array());
            }
            $porEntrada = $porEntrada['datos'];
            $respuesta['datos']['validacion']['porEntrada'] = $porEntrada;
            $respuesta['datos']['validacion']['totales'] = $this->totalesDeLasEntradas($porEntrada);
            foreach ($this->avisosDeLasEntradas($porEntrada) as $avisoDeLasEntradas) {
                $respuesta['avisos'][] = $avisoDeLasEntradas;
                $hayQueRevisar = true;
            }
            // Solo con el cálculo hecho se sabe si lo que falta se puede aplicar.
            if (count($guardados['despieces']) > 0 && isset($respuesta['datos']['recetas'])) {
                $avisoDeLaValidacion = $this->avisoDeLaValidacion($respuesta['datos']['validacion']['filas'], count($respuesta['datos']['lineas']) > 0, $hayQueRevisar, $porEntrada);
                if ($avisoDeLaValidacion !== null) {
                    $respuesta['avisos'][] = $avisoDeLaValidacion;
                }
            }
        }
        // Al final: lo que impide calcular se lee primero.
        if (isset($respuesta['datos']['disponible'])) {
            foreach ($this->avisosDeLaCuenta($lectura['datos'], $entrada, $anteriores) as $avisoDeLaCuenta) {
                $respuesta['avisos'][] = $avisoDeLaCuenta;
            }
        }

        return $respuesta;
    }

    private function despiecesDelPeriodo($idProveedor, $idProducto, $numRelacion, $periodo, $traspaso)
    {
        // @ Objetivo
        // Los despieces guardados de un proveedor en un periodo que parten de un producto o, a cualquier
        // nivel, de una pieza que sale de él. Las líneas de un albarán con la misma etiqueta « · REL » son
        // uno: la que va en negativo es lo despiezado, y las demás, sus piezas. Las que no llevan etiqueta
        // son uno hecho a mano si solo una va en negativo; con varias no se sabe de cuál sale cada pieza.
        // @ Parametros
        //      $idProducto, $numRelacion -> el producto de partida y la relación elegida.
        // @ Devolvemos
        //      ['datos'] con despieces —numero, fecha, numRelacion o null, entradaCitada o null, deOtro, si
        //      gasta una pieza del despiece de la entrada de otro producto, idEntrada, entrada, cantidad (la
        //      que entró en la receta), despiezado, aMano y piezas—; sinRepartir, los números de los albaranes
        //      con varios a mano; delProducto, si alguno saca el producto de partida; y aMano, si alguno de
        //      esos se hizo a mano; o ['error'].
        $sql = 'SELECT c.id, c.Numalbpro, DATE(c.Fecha) AS fecha, l.idArticulo, a.articulo_name, l.cdetalle, l.nunidades, l.costeSiva FROM albprolinea l'
            . ' JOIN albprot c ON c.id = l.idalbpro'
            . ' JOIN articulos a ON a.idArticulo = l.idArticulo'
            . " WHERE c.idProveedor = ? AND l.estadoLinea = 'Activo' AND l.nunidades <> 0"
            . " AND c.estado IN ('Guardado', 'Facturado', 'Exportado', 'Importado')"
            . ' AND DATE(c.Fecha) BETWEEN ? AND ? AND NOT (c.idProveedor = ? AND DATE(c.Fecha) IN (?, ?))'
            . ' ORDER BY c.Fecha, c.id, l.nfila';
        $lineas = $this->consultaPreparada($sql, array($idProveedor, $periodo['desde'], $periodo['hasta'], $traspaso, $periodo['desde'], $periodo['hasta']));
        $respuesta = $lineas;
        if (!isset($lineas['error'])) {
            $respuesta = $this->despiecesDeLasLineas($lineas['datos']);
        }
        if (!isset($respuesta['error'])) {
            $respuesta = $this->conSuReceta($this->losQueParten($respuesta['datos'], $idProducto), $numRelacion);
        }

        return $respuesta;
    }

    private function despiecesDeLasLineas($lineas)
    {
        // @ Objetivo
        // Agrupar las líneas de los albaranes en despieces, por su albarán y su etiqueta « · REL ».
        // @ Devolvemos
        //      ['datos'] con candidatos, los despieces, y mezclados, los grupos con varios a mano; o ['error'].
        $grupos = array();
        // Las piezas del despiece de cada entrada, por su albarán: la que se gasta en él no es de esa entrada.
        $loDan = array();
        foreach ($lineas as $linea) {
            $etiqueta = '';
            if (preg_match('/ · REL \d+ v\d+\.\d+( · ENT (\d+))?$/u', (string) $linea['cdetalle'], $partes)) {
                $etiqueta = $partes[0];
                if (isset($partes[2]) && $linea['nunidades'] > 0) {
                    $loDan[$linea['id'] . '-' . $partes[2]][(int) $linea['idArticulo']] = true;
                }
            }
            $grupos[$linea['id'] . $etiqueta]['etiqueta'] = $etiqueta;
            $grupos[$linea['id'] . $etiqueta][$linea['nunidades'] < 0 ? 'salen' : 'piezas'][] = $linea;
        }

        $candidatos = array();
        $mezclados = array();
        $error = null;
        foreach ($grupos as $grupo) {
            // Sin nada despiezado o sin piezas no es un despiece.
            if (!isset($grupo['salen']) || !isset($grupo['piezas'])) {
                continue;
            }
            if ($grupo['etiqueta'] === '' && count($grupo['salen']) > 1) {
                $mezclados[] = $grupo;
                continue;
            }
            $primera = $grupo['salen'][0];
            $despiece = array('numero' => (int) $primera['Numalbpro'], 'fecha' => $primera['fecha'], 'numRelacion' => null, 'entradaCitada' => null, 'deOtro' => false,
                'idEntrada' => (int) $primera['idArticulo'], 'entrada' => $primera['articulo_name'], 'cantidad' => 0.0,
                'despiezado' => -$this->sumaDeUnidades($grupo['salen']), 'aMano' => $grupo['etiqueta'] === '', 'piezas' => array());
            foreach ($grupo['piezas'] as $linea) {
                $despiece['piezas'][] = array('idArticulo' => (int) $linea['idArticulo'], 'articulo' => $linea['articulo_name'], 'cantidad' => (float) $linea['nunidades'],
                    'coste' => (float) $linea['costeSiva']);
            }
            $lectura = $this->lecturaDeLaLinea($despiece['idEntrada'], (string) $primera['cdetalle']);
            if (isset($lectura['error'])) {
                $error = $lectura;
                break;
            }
            $despiece['cantidad'] = round($despiece['despiezado'] / $lectura['datos']['rendimiento'], 3);
            if (preg_match('/REL (\d+) v\S+( · ENT (\d+))?$/u', $grupo['etiqueta'], $partes)) {
                $despiece['numRelacion'] = (int) $partes[1];
                $despiece['deOtro'] = isset($partes[3]) && isset($loDan[$primera['id'] . '-' . $partes[3]][(int) $primera['idArticulo']]);
                if (isset($partes[3]) && !$despiece['deOtro']) {
                    $despiece['entradaCitada'] = (int) $partes[3];
                }
            }
            $candidatos[] = $despiece;
        }
        $respuesta = array('datos' => array('candidatos' => $candidatos, 'mezclados' => $mezclados));
        if ($error !== null) {
            $respuesta = $error;
        }

        return $respuesta;
    }

    private function losQueParten($leidos, $idProducto)
    {
        // @ Objetivo
        // De los despieces leídos, los que parten de un producto o de lo que sale de otro que cuenta.
        // @ Parametros
        //      $leidos -> los datos de despiecesDeLasLineas().
        // @ Devolvemos
        //      (array) despieces, sinRepartir, delProducto y aMano, como en despiecesDelPeriodo().
        $productos = array((int) $idProducto => true);
        $cuentan = array();
        $hayCambio = true;
        while ($hayCambio) {
            $hayCambio = false;
            foreach ($leidos['candidatos'] as $posicion => $despiece) {
                if (!isset($cuentan[$posicion]) && isset($productos[$despiece['idEntrada']])) {
                    $cuentan[$posicion] = true;
                    $hayCambio = true;
                    foreach ($despiece['piezas'] as $pieza) {
                        $productos[$pieza['idArticulo']] = true;
                    }
                }
            }
        }
        $respuesta = array('despieces' => array(), 'sinRepartir' => array(), 'delProducto' => false, 'aMano' => false);
        foreach ($leidos['candidatos'] as $posicion => $despiece) {
            if (isset($cuentan[$posicion])) {
                $respuesta['despieces'][] = $despiece;
                if ($despiece['idEntrada'] === (int) $idProducto) {
                    $respuesta['delProducto'] = true;
                    $respuesta['aMano'] = $respuesta['aMano'] || $despiece['aMano'];
                }
            }
        }
        foreach ($leidos['mezclados'] as $grupo) {
            foreach ($grupo['salen'] as $linea) {
                if (isset($productos[(int) $linea['idArticulo']])) {
                    $respuesta['sinRepartir'][(int) $linea['Numalbpro']] = (int) $linea['Numalbpro'];
                }
                if ((int) $linea['idArticulo'] === (int) $idProducto) {
                    $respuesta['delProducto'] = true;
                    $respuesta['aMano'] = true;
                }
            }
        }
        $respuesta['sinRepartir'] = array_values($respuesta['sinRepartir']);

        return $respuesta;
    }

    private function costesDeLasPiezas($despieces)
    {
        // @ Objetivo
        // El coste que unos despieces guardados dieron a cada pieza: la media por sus unidades. Una línea
        // a 0 € no cuenta: es como no tener coste.
        // @ Devolvemos
        //      (array) el coste por unidad, a cuatro decimales, por idArticulo; sin las que no lo tienen.
        $unidades = array();
        $valor = array();
        foreach ($despieces as $despiece) {
            foreach ($despiece['piezas'] as $pieza) {
                if ($pieza['coste'] > 0) {
                    if (!isset($unidades[$pieza['idArticulo']])) {
                        $unidades[$pieza['idArticulo']] = 0.0;
                        $valor[$pieza['idArticulo']] = 0.0;
                    }
                    $unidades[$pieza['idArticulo']] += $pieza['cantidad'];
                    $valor[$pieza['idArticulo']] += $pieza['cantidad'] * $pieza['coste'];
                }
            }
        }
        $costes = array();
        foreach ($unidades as $idArticulo => $suma) {
            $costes[$idArticulo] = round($valor[$idArticulo] / $suma, 4);
        }

        return $costes;
    }

    private function conSuReceta($guardados, $numRelacion)
    {
        // @ Objetivo
        // Poner a cada despiece hecho a mano su receta: la única, de la elegida y las que se le pueden
        // añadir, que parte de su producto y da todas sus piezas. Con varias, o con ninguna, va sin receta.
        // @ Devolvemos
        //      ['datos'] con lo que llega y la receta de cada uno; o ['error'].
        $respuesta = array('datos' => $guardados);
        if (in_array(true, array_column($guardados['despieces'], 'aMano'), true)) {
            $validas = $this->hermanas($numRelacion);
            if (isset($validas['error'])) {
                $respuesta = $validas;
            } else {
                foreach ($guardados['despieces'] as $posicion => $despiece) {
                    $explican = array();
                    foreach (array_merge(array($validas['elegida']), $validas['datos']) as $receta) {
                        if ($despiece['aMano'] && $receta['idEntrada'] === $despiece['idEntrada']
                            && count(array_diff(array_column($despiece['piezas'], 'idArticulo'), $receta['salidas'])) === 0) {
                            $explican[] = $receta['numRelacion'];
                        }
                    }
                    if (count($explican) === 1) {
                        $respuesta['datos']['despieces'][$posicion]['numRelacion'] = $explican[0];
                    }
                }
            }
        }

        return $respuesta;
    }

    private function recetasDeLosDespieces($despieces, $numRelacion, $fecha)
    {
        // @ Objetivo
        // Las recetas con que se hicieron unos despieces, sin la elegida, como las manda la pantalla y para
        // que cubran lo vendido. Una que ya no se puede aplicar no se añade.
        // @ Devolvemos
        //      ['datos'] con la lista de recetas añadidas de la petición; o ['error'].
        $respuesta = array('datos' => array());
        $deOtras = array();
        foreach ($despieces as $despiece) {
            if ($despiece['numRelacion'] !== null && $despiece['numRelacion'] !== (int) $numRelacion) {
                $deOtras[$despiece['numRelacion']] = $despiece['numRelacion'];
            }
        }
        if (count($deOtras) > 0) {
            $respuesta = $this->hermanas($numRelacion);
        }
        if (!isset($respuesta['error'])) {
            $sePuedenAnadir = array_column($respuesta['datos'], 'numRelacion');
            $lista = array();
            $error = null;
            foreach ($deOtras as $numero) {
                if (in_array($numero, $sePuedenAnadir, true)) {
                    $suVersion = $this->versionAplicable($numero, $fecha);
                    if (!isset($suVersion['error'])) {
                        $lista[] = array('numRelacion' => $numero, 'toma' => 'vendido', 'cantidad' => '');
                    } elseif (isset($suVersion['consulta'])) {
                        // No es que ya no se pueda aplicar: ha fallado la base
                        $error = $suVersion;
                    }
                }
            }
            $respuesta = array('datos' => $lista);
            if ($error !== null) {
                $respuesta = $error;
            }
        }

        return $respuesta;
    }

    private function avisosDeLoDespiezado($guardados, $entrada, $cuenta, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Los avisos de los despieces guardados: los albaranes con varios a mano, que no se pueden repartir, y
        // lo despiezado de más por los que no citan su entrada: en total, frente a lo que les toca a las entradas
        // del periodo que no cita ninguno y lo que había al empezarlo. Los que la citan, en avisosDeLasEntradas().
        // @ Parametros
        //      $cuenta -> la de cuentaPorEntrada().
        // @ Devolvemos
        //      (array) avisos, y deMas, si se despiezó más de lo que toca.
        $avisos = array();
        $hayDeMas = false;
        if (count($guardados['sinRepartir']) > 0) {
            $avisos[] = $this->montarAdvertencia('warning', 'Con varios despieces a mano en un albarán no se sabe de cuál sale cada pieza: '
                . implode(', ', $guardados['sinRepartir']) . '. Sus piezas cuentan como «ya había».');
        }
        $toca = array_column($cuenta['entradas'], 'toca', 'numero');
        $citadas = array();
        $sinCita = $guardados['sinRepartir'];
        foreach ($guardados['despieces'] as $despiece) {
            if ($despiece['idEntrada'] === (int) $entrada['idArticulo']) {
                if ($despiece['entradaCitada'] === null) {
                    $sinCita[] = $despiece['numero'];
                } else {
                    $citadas[$despiece['entradaCitada']] = true;
                }
            }
        }
        if (count($sinCita) > 0 && $cuenta['disponible'] < -self::RESTO_DE_REDONDEO) {
            $movimientos = $this->movimientosDeLaPieza($entrada['idArticulo'], $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
            $deMas = -$cuenta['disponible'] - $cuenta['deMas'] - max(0.0, $movimientos['saldoInicial']);
            if ($deMas > self::RESTO_DE_REDONDEO) {
                $hayDeMas = true;
                $avisos[] = $this->montarAdvertencia('warning', 'Se despiezó de más: ' . $this->numeroLegible($deMas) . ' ' . $entrada['unidad'] . ' de «' . $entrada['articulo']
                    . '» que no entraron o se vendieron enteros. Revisa en compras los despieces ' . implode(', ', array_unique($sinCita)) . ' y las entradas '
                    . implode(', ', array_diff(array_keys($toca), array_keys($citadas))) . '.');
            }
        }

        return array('avisos' => $avisos, 'deMas' => $hayDeMas);
    }

    private function entradasDeLosDespieces($guardados, $entrada, $cuenta, $periodo, $traspaso)
    {
        // @ Objetivo
        // Si algún despiece del producto de partida cita su entrada, las entradas del periodo con lo que trajo cada
        // una, lo que le toca hoy, lo que se despiezó de ella —con su merma, guardado o sin guardar—, en qué quedó y
        // si se puede ajustar. La citada que ya no está sale también, con la fecha de su despiece.
        // @ Parametros
        //      $guardados -> los de despiecesDelPeriodo().
        //      $cuenta -> la de cuentaPorEntrada().
        // @ Devolvemos
        //      ['datos'] con, por entrada, numero, fecha, unidad, trajo, vendido, toca, despiezado, diferencia,
        //      despieces, estado, documentos, ajustable y motivo, por qué no se ajusta la que no coincide; vacío si
        //      ninguno cita la suya; o ['error'].
        $respuesta = $this->documentosDeCadaEntrada((int) $entrada['idArticulo'], $periodo, $traspaso);
        if (!isset($respuesta['error']) && count($respuesta['datos']) > 0) {
            $deLasCitadas = $respuesta['datos'];
            // Un despiece sin cita, o que no se puede repartir, no dice de qué entradas salió.
            $hayDelMes = count($guardados['sinRepartir']) > 0 || $cuenta['deOtros'] > self::RESTO_DE_REDONDEO;
            foreach ($guardados['despieces'] as $despiece) {
                if ($despiece['idEntrada'] === (int) $entrada['idArticulo'] && $despiece['entradaCitada'] === null && !$despiece['deOtro']) {
                    $hayDelMes = true;
                }
            }
            $entradas = $cuenta['entradas'];
            $lasQueEstan = array_column($entradas, 'numero');
            foreach ($deLasCitadas as $numero => $documentos) {
                if (!in_array($numero, $lasQueEstan, true)) {
                    $entradas[] = array('numero' => $numero, 'fecha' => $documentos[0]['fecha'], 'trajo' => 0.0, 'vendido' => 0.0, 'toca' => 0.0);
                }
            }
            $filas = array();
            foreach ($entradas as $una) {
                $documentos = array();
                if (isset($deLasCitadas[$una['numero']])) {
                    $documentos = $deLasCitadas[$una['numero']];
                }
                $despiezado = round(array_sum(array_column($documentos, 'cantidad')), 3);
                $fila = array('numero' => $una['numero'], 'fecha' => $una['fecha'], 'unidad' => $entrada['unidad'], 'trajo' => $una['trajo'],
                    'vendido' => $una['vendido'], 'toca' => $una['toca'], 'despiezado' => $despiezado, 'diferencia' => round($despiezado - $una['toca'], 3),
                    'despieces' => array(), 'documentos' => $documentos, 'estaLaEntrada' => in_array($una['numero'], $lasQueEstan, true));
                foreach ($documentos as $documento) {
                    if ($documento['numero'] > 0) {
                        $fila['despieces'][] = $documento['numero'];
                    }
                }
                $fila['estado'] = $this->estadoDeLaEntrada($fila, $hayDelMes);
                $fila['motivo'] = $this->porQueNoSeAjusta($fila, $hayDelMes);
                $fila['ajustable'] = $this->noCoincide($fila) && $fila['motivo'] === '';
                $filas[] = $fila;
            }
            $respuesta = array('datos' => $filas);
        }

        return $respuesta;
    }

    private function documentosDeCadaEntrada($idArticulo, $periodo, $traspaso)
    {
        // @ Objetivo
        // Los albaranes y los temporales de proveedores «Especial» del periodo que citan de qué entrada sacaron el
        // producto, si no sale también de ellos (entradaDeLaLinea()). De uno que compras tiene reabierto y «Sin
        // Guardar» cuenta su temporal; de un ajuste abierto, su albarán, que sigue guardado.
        // @ Devolvemos
        //      ['datos'] con, por número de entrada, una lista de id, idTemporal (0 si no tiene), numero (0 en un
        //      temporal nuevo), fecha, estado, conPedidos y cantidad, con su merma; o ['error'].
        $limites = array($periodo['desde'], $periodo['hasta'], $traspaso, $periodo['desde'], $periodo['hasta']);
        $sql = 'SELECT c.id, c.Numalbpro AS numero, DATE(c.Fecha) AS fecha, c.estado, l.nunidades, l.cdetalle,'
            . ' (SELECT MAX(t.id) FROM albproltemporales t WHERE t.Numalbpro = c.id) AS idTemporal,'
            . ' (SELECT COUNT(*) FROM pedproAlb pa WHERE pa.idAlbaran = c.id) AS pedidos'
            . ' FROM albprolinea l JOIN albprot c ON c.id = l.idalbpro JOIN proveedores p ON p.idProveedor = c.idProveedor'
            . " WHERE p.estado = 'Especial' AND l.idArticulo = ? AND l.estadoLinea = 'Activo' AND l.nunidades < 0 AND l.cdetalle LIKE '% · ENT %'"
            . " AND c.estado IN ('Guardado', 'Facturado', 'Exportado', 'Importado', 'Sin Guardar')"
            . ' AND DATE(c.Fecha) BETWEEN ? AND ? AND NOT (c.idProveedor = ? AND DATE(c.Fecha) IN (?, ?)) ORDER BY c.Fecha, c.id, l.nfila';
        $albaranes = $this->consultaPreparada($sql, array_merge(array($idArticulo), $limites));
        $sql = 'SELECT t.id, t.Numalbpro AS numero, DATE(t.Fecha) AS fecha, t.Productos, t.Pedidos, a.id AS idAlbaran'
            . ' FROM albproltemporales t JOIN proveedores p ON p.idProveedor = t.idProveedor LEFT JOIN albprot a ON a.id = t.Numalbpro'
            . " WHERE p.estado = 'Especial' AND (a.id IS NULL OR a.estado = 'Sin Guardar')"
            . ' AND DATE(t.Fecha) BETWEEN ? AND ? AND NOT (t.idProveedor = ? AND DATE(t.Fecha) IN (?, ?)) ORDER BY t.Fecha, t.id';
        $temporales = $this->consultaPreparada($sql, $limites);
        $loDan = $this->despiecesQueLoDan($idArticulo, $periodo['desde'], $periodo['hasta']);
        $respuesta = array('datos' => array());
        $lineas = array();
        if (isset($albaranes['error'])) {
            $respuesta = $albaranes;
        } elseif (isset($temporales['error'])) {
            $respuesta = $temporales;
        } elseif (isset($loDan['error'])) {
            $respuesta = $loDan;
        } else {
            foreach ($albaranes['datos'] as $linea) {
                if ($linea['estado'] !== 'Sin Guardar' || $linea['idTemporal'] === null) {
                    $lineas[] = array('id' => (int) $linea['id'], 'idTemporal' => (int) $linea['idTemporal'], 'numero' => (int) $linea['numero'], 'fecha' => $linea['fecha'],
                        'entrada' => $this->entradaDeLaLinea('albaran-' . $linea['id'], (string) $linea['cdetalle'], $loDan['datos']), 'estado' => $linea['estado'],
                        'conPedidos' => (int) $linea['pedidos'] > 0, 'nunidades' => (float) $linea['nunidades'], 'cdetalle' => (string) $linea['cdetalle']);
                }
            }
            foreach ($temporales['datos'] as $temporal) {
                $estado = 'Nuevo';
                if ($temporal['idAlbaran'] !== null) {
                    $estado = 'Sin Guardar';
                }
                $pedidos = json_decode((string) $temporal['Pedidos'], true);
                $conPedidos = is_array($pedidos) && count($pedidos) > 0;
                foreach ($this->lineasActivas($temporal['Productos'], $idArticulo) as $producto) {
                    if ((float) $producto['nunidades'] < 0) {
                        $lineas[] = array('id' => (int) $temporal['idAlbaran'], 'idTemporal' => (int) $temporal['id'], 'numero' => (int) $temporal['numero'], 'fecha' => $temporal['fecha'],
                            'entrada' => $this->entradaDeLaLinea('temporal-' . $temporal['id'], (string) $producto['cdetalle'], $loDan['datos']), 'estado' => $estado,
                            'conPedidos' => $conPedidos, 'nunidades' => (float) $producto['nunidades'], 'cdetalle' => (string) $producto['cdetalle']);
                    }
                }
            }
        }
        $documentos = array();
        foreach ($lineas as $linea) {
            if (!isset($respuesta['error']) && $linea['entrada'] !== null) {
                $lectura = $this->lecturaDeLaLinea($idArticulo, $linea['cdetalle']);
                if (isset($lectura['error'])) {
                    $respuesta = $lectura;
                } else {
                    // Las líneas de una entrada en un mismo albarán, una por receta, se suman.
                    $documento = $linea['id'] . '-' . $linea['idTemporal'];
                    if (!isset($documentos[$linea['entrada']][$documento])) {
                        $documentos[$linea['entrada']][$documento] = array('id' => $linea['id'], 'idTemporal' => $linea['idTemporal'], 'numero' => $linea['numero'],
                            'fecha' => $linea['fecha'], 'estado' => $linea['estado'], 'conPedidos' => $linea['conPedidos'], 'cantidad' => 0.0);
                    }
                    $documentos[$linea['entrada']][$documento]['cantidad'] += -$linea['nunidades'] / $lectura['datos']['rendimiento'];
                }
            }
        }
        if (!isset($respuesta['error'])) {
            foreach ($documentos as $numero => $suyos) {
                $respuesta['datos'][$numero] = array_values($suyos);
            }
        }

        return $respuesta;
    }

    private function noCoincide($fila)
    {
        // @ Objetivo
        // Si lo que se despiezó de una entrada no es lo que le toca hoy, fuera del redondeo.
        // @ Devolvemos
        //      (bool) false también si no se despiezó nada de ella.
        return count($fila['documentos']) > 0 && abs($fila['diferencia']) > self::RESTO_DE_REDONDEO;
    }

    private function estadoDeLaEntrada($fila, $hayDelMes)
    {
        // @ Objetivo
        // En qué quedó una entrada de un mes aplicado por entradas.
        // @ Parametros
        //      $hayDelMes -> (bool) si en el periodo hay algún despiece que no dice de qué entrada salió.
        // @ Devolvemos
        //      (string) el estado.
        $estados = array_column($fila['documentos'], 'estado');
        $estado = 'Despiezada';
        if (count($estados) === 0) {
            $estado = 'Sin despiezar';
            if ($hayDelMes) {
                $estado = 'En un despiece del mes';
            }
        } elseif (in_array('Sin Guardar', $estados, true)) {
            $estado = 'Sin guardar';
        } elseif (in_array('Nuevo', $estados, true)) {
            $estado = 'Preparada';
        } elseif (!$fila['estaLaEntrada']) {
            $estado = 'Ya no está';
        } elseif ($fila['diferencia'] > self::RESTO_DE_REDONDEO) {
            $estado = 'De más';
        } elseif ($fila['diferencia'] < -self::RESTO_DE_REDONDEO) {
            $estado = 'De menos';
        }

        return $estado;
    }

    private function porQueNoSeAjusta($fila, $hayDelMes)
    {
        // @ Objetivo
        // Por qué no se puede ajustar el despiece de una entrada que no coincide, o que compras dejó sin guardar.
        // @ Devolvemos
        //      (string) el motivo; vacío si se puede, o si no hay nada que ajustar.
        $motivo = '';
        $documentos = $fila['documentos'];
        if (count($documentos) > 0 && $documentos[0]['estado'] === 'Sin Guardar' && $documentos[0]['idTemporal'] === 0) {
            $motivo = 'Sin guardar en compras: ábrelo y guárdalo.';
        } elseif ($this->noCoincide($fila)) {
            if (count($documentos) > 1) {
                $motivo = 'Está en los albaranes ' . implode(', ', $fila['despieces']) . ': corrígelo en compras.';
                if (count($fila['despieces']) < count($documentos)) {
                    $motivo = 'Está en los albaranes de varios despieces, alguno sin guardar: corrígelo en compras.';
                }
            } elseif ($documentos[0]['estado'] !== 'Nuevo' && $documentos[0]['idTemporal'] > 0) {
                $motivo = 'Abierto en compras: guárdalo o cancélalo.';
            } elseif (!in_array($documentos[0]['estado'], array('Guardado', 'Nuevo'), true)) {
                $motivo = 'El albarán está ' . mb_strtolower($documentos[0]['estado']) . '.';
            } elseif ($documentos[0]['conPedidos']) {
                $motivo = 'El albarán lleva pedidos: corrígelo en compras.';
            } elseif (!$fila['estaLaEntrada']) {
                $motivo = 'La entrada ya no está: quítale las líneas en compras.';
            } elseif ($fila['toca'] <= self::RESTO_DE_REDONDEO) {
                $motivo = 'No le toca nada: quítale las líneas en compras.';
            } elseif ($fila['diferencia'] < 0 && $hayDelMes) {
                $motivo = 'Hay un despiece del periodo sin entrada, y lo que falta puede ser suyo.';
            }
        }

        return $motivo;
    }

    private function totalesDeLasEntradas($filas)
    {
        // @ Objetivo
        // Lo que suman las entradas de un periodo.
        // @ Devolvemos
        //      (array) trajo, vendido, toca, despiezado y diferencia.
        $totales = array();
        foreach (array('trajo', 'vendido', 'toca', 'despiezado', 'diferencia') as $campo) {
            $totales[$campo] = round(array_sum(array_column($filas, $campo)), 3);
        }

        return $totales;
    }

    private function avisosDeLasEntradas($filas)
    {
        // @ Objetivo
        // Nombrar las entradas sin despiezar a las que les toca algo; y si lo despiezado de las demás no cuadra en
        // total, decir cuánto sobra o falta y solo las entradas que lo explican.
        // @ Devolvemos
        //      (array) las advertencias; vacío si no hay ninguna.
        $pendientes = array();
        $diferencias = array();
        $nombres = array();
        foreach ($filas as $fila) {
            $nombre = $fila['numero'] . ' del ' . $this->fechaLegible($fila['fecha']);
            if ($fila['estado'] === 'Sin despiezar' && $fila['toca'] > self::RESTO_DE_REDONDEO) {
                $pendientes[] = $nombre . ' (' . $this->numeroLegible($fila['toca']) . ' ' . $fila['unidad'] . ')';
            } elseif (count($fila['documentos']) > 0) {
                $diferencias[$fila['numero']] = $fila['diferencia'];
                $nombres[$fila['numero']] = $nombre;
            }
        }
        $avisos = array();
        if (count($pendientes) > 0) {
            $avisos[] = $this->montarAdvertencia('warning', 'Hay entradas sin despiezar: ' . implode(', ', $pendientes) . '.');
        }
        $total = round(array_sum($diferencias), 3);
        if (abs($total) > self::RESTO_DE_REDONDEO * count($diferencias)) {
            $comienzo = 'Se despiezó de más, ';
            arsort($diferencias);
            if ($total < 0) {
                $comienzo = 'Se despiezó de menos, ';
                asort($diferencias);
            }
            // De la que más se aparta a la que menos, hasta explicar el total.
            $explicado = 0.0;
            $partes = array();
            foreach ($diferencias as $numero => $diferencia) {
                if (abs($total) - $explicado > self::RESTO_DE_REDONDEO) {
                    $partes[] = 'de la entrada ' . $nombres[$numero] . ', ' . $this->numeroLegible(abs($diferencia)) . ' ' . $filas[0]['unidad'];
                    $explicado += abs($diferencia);
                }
            }
            $avisos[] = $this->montarAdvertencia('warning', $comienzo . $this->numeroLegible(abs($total)) . ' ' . $filas[0]['unidad'] . ' en total: '
                . implode('; ', $partes) . '. Se ajusta en «Por albarán de entrada».');
        }

        return $avisos;
    }

    private function avisosDeLaCuenta($cuenta, $entrada, $anteriores)
    {
        // @ Objetivo
        // Avisar de las entradas a las que les queda algo y no tienen bastantes detrás para darlas por
        // vendidas, y de lo vendido en el periodo que no se ha podido restar de ninguna.
        // @ Devolvemos
        //      (array) las advertencias; vacío si no hay ninguna.
        $recientes = array();
        foreach ($cuenta['entradas'] as $una) {
            if ($una['queda'] > self::RESTO_DE_REDONDEO && $una['detras'] < $anteriores) {
                $recientes[] = $una['numero'] . ' del ' . $this->fechaLegible($una['fecha']);
            }
        }
        $avisos = array();
        if (count($recientes) > 0) {
            $otras = 'otra';
            if ($anteriores > 1) {
                $otras = 'otras ' . $anteriores;
            }
            $avisos[] = $this->montarAdvertencia('info', 'Entradas sin ' . $otras . ' detrás: ' . implode(', ', $recientes) . '. Puede quedar producto por vender.');
        }
        if ($cuenta['sinEntrada'] > self::RESTO_DE_REDONDEO) {
            $avisos[] = $this->montarAdvertencia('warning', 'Se vendieron ' . $this->numeroLegible($cuenta['sinEntrada']) . ' ' . $entrada['unidad'] . ' de «'
                . $entrada['articulo'] . '» sin entrada de la que restarlos: revisa sus compras.');
        }

        return $avisos;
    }

    private function avisoDeLoQueEstaSinGuardar($idProveedor, $idArticulos, $periodo)
    {
        // @ Objetivo
        // Avisar de los temporales del proveedor en el periodo con algún producto del reparto: hasta que se
        // guardan no cuentan en lo que salió, y lo que falta se prepararía otra vez.
        // @ Devolvemos
        //      la advertencia; o null si no hay ninguno.
        $temporales = $this->consultaPreparada('SELECT id, Productos FROM albproltemporales WHERE idProveedor = ? AND DATE(Fecha) BETWEEN ? AND ? ORDER BY id',
            array($idProveedor, $periodo['desde'], $periodo['hasta']));
        $respuesta = null;
        if (isset($temporales['error'])) {
            $respuesta = $temporales['error'];
        } else {
            $abiertos = array();
            foreach ($temporales['datos'] as $temporal) {
                $productos = json_decode((string) $temporal['Productos'], true);
                if (is_array($productos)) {
                    foreach ($productos as $producto) {
                        if (isset($producto['idArticulo']) && in_array((int) $producto['idArticulo'], $idArticulos, true)
                            && (!isset($producto['estado']) || strtolower($producto['estado']) === 'activo')) {
                            $abiertos[$temporal['id']] = true;
                        }
                    }
                }
            }
            if (count($abiertos) > 0) {
                $respuesta = $this->montarAdvertencia('warning', 'Para aplicar lo que falta, guarda o elimina antes en compras lo que está sin guardar ('
                    . count($abiertos) . ') y vuelve a calcular.');
            }
        }

        return $respuesta;
    }

    private function avisoDeLosDespiecesSinGuardar($idArticulo, $periodo)
    {
        // @ Objetivo
        // Decir cuántos despieces del producto hay sin guardar en el periodo, sin enumerarlos: los temporales de
        // proveedores «Especial» y los albaranes que compras dejó «Sin Guardar» y sin temporal.
        // @ Devolvemos
        //      la advertencia; o null si no hay ninguno.
        $sql = 'SELECT t.Productos FROM albproltemporales t JOIN proveedores p ON p.idProveedor = t.idProveedor'
            . " WHERE p.estado = 'Especial' AND DATE(t.Fecha) BETWEEN ? AND ?";
        $temporales = $this->consultaPreparada($sql, array($periodo['desde'], $periodo['hasta']));
        $sql = 'SELECT DISTINCT c.id FROM albprot c JOIN proveedores p ON p.idProveedor = c.idProveedor'
            . ' JOIN albprolinea l ON l.idalbpro = c.id'
            . " WHERE p.estado = 'Especial' AND c.estado = 'Sin Guardar' AND l.idArticulo = ? AND l.estadoLinea = 'Activo'"
            . ' AND DATE(c.Fecha) BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM albproltemporales t WHERE t.Numalbpro = c.id)';
        $sueltos = $this->consultaPreparada($sql, array($idArticulo, $periodo['desde'], $periodo['hasta']));
        $respuesta = null;
        if (isset($temporales['error'])) {
            $respuesta = $temporales['error'];
        } elseif (isset($sueltos['error'])) {
            $respuesta = $sueltos['error'];
        } else {
            $cuantos = count($sueltos['datos']);
            foreach ($temporales['datos'] as $temporal) {
                if (count($this->lineasActivas($temporal['Productos'], $idArticulo)) > 0) {
                    $cuantos++;
                }
            }
            if ($cuantos === 1) {
                $respuesta = $this->montarAdvertencia('warning', 'Hay 1 despiece de este periodo sin guardar: guárdalo o elimínalo en compras.');
            } elseif ($cuantos > 1) {
                $respuesta = $this->montarAdvertencia('warning', 'Hay ' . $cuantos . ' despieces de este periodo sin guardar: guárdalos o elimínalos en compras.');
            }
        }

        return $respuesta;
    }

    private function lineasActivas($productos, $idArticulo)
    {
        // @ Objetivo
        // Las líneas activas de un producto en las de un temporal de compras.
        // @ Parametros
        //      $productos -> (string) las líneas, en JSON.
        // @ Devolvemos
        //      (array) las líneas.
        $lineas = array();
        $leidas = json_decode((string) $productos, true);
        if (is_array($leidas)) {
            foreach ($leidas as $linea) {
                if (isset($linea['idArticulo']) && (int) $linea['idArticulo'] === (int) $idArticulo
                    && (!isset($linea['estado']) || strtolower($linea['estado']) === 'activo')) {
                    $lineas[] = $linea;
                }
            }
        }

        return $lineas;
    }

    private function validacion($recetas, $version, $guardados, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Comparar, por pieza, lo que salió con lo que hizo falta: lo que dan los despieces guardados y las
        // recetas que se van a aplicar, frente a lo vendido y lo que se usa en otra receta. Lo que tenía al
        // empezar y lo que entró por otro sitio va aparte, para que no tape lo que falta.
        // @ Parametros
        //      $recetas -> las calculadas, con su escandallo; vacío si no se llegó a calcular.
        //      $version -> la de la relación elegida.
        //      $guardados -> los de despiecesDelPeriodo().
        // @ Devolvemos
        //      (array) despieces, y filas con idArticulo, articulo, unidad, salio, hizoFalta, yaHabia y queda.
        $piezas = array();
        $versiones = array($version);
        foreach ($recetas as $receta) {
            $versiones[] = $receta['version'];
        }
        foreach ($versiones as $una) {
            foreach ($una['lineas'] as $linea) {
                if ($linea['sentido'] === 'salida') {
                    $piezas[(int) $linea['idArticulo']] = array('articulo' => $linea['articulo'], 'unidad' => $linea['unidad']);
                }
            }
        }
        $salioAntes = array();
        $usadoAntes = array();
        foreach ($guardados['despieces'] as $despiece) {
            $usadoAntes[$despiece['idEntrada']][] = $despiece['despiezado'];
            foreach ($despiece['piezas'] as $pieza) {
                $salioAntes[$pieza['idArticulo']][] = $pieza['cantidad'];
                if (!isset($piezas[$pieza['idArticulo']])) {
                    $piezas[$pieza['idArticulo']] = array('articulo' => $pieza['articulo'], 'unidad' => '');
                }
            }
        }
        $sale = array();
        $seUsa = array();
        foreach ($recetas as $receta) {
            if ($receta['escandallo'] !== null) {
                $seUsa[$receta['idEntrada']][] = $receta['escandallo']['despiezado'];
                foreach ($receta['escandallo']['piezas'] as $pieza) {
                    $sale[(int) $pieza['idArticulo']][] = $pieza['cantidad'];
                }
            }
        }
        $filas = array();
        foreach ($piezas as $idArticulo => $pieza) {
            $movimientos = $this->movimientosDeLaPieza($idArticulo, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
            $dio = array_sum($salioAntes[$idArticulo] ?? array());
            $gasto = array_sum($usadoAntes[$idArticulo] ?? array());
            $salio = $dio + array_sum($sale[$idArticulo] ?? array());
            $hizoFalta = $movimientos['salidas'] + $gasto + array_sum($seUsa[$idArticulo] ?? array());
            $yaHabia = $movimientos['saldoInicial'] + $movimientos['entradas'] - $dio + $gasto;
            $filas[] = array('idArticulo' => $idArticulo, 'articulo' => $pieza['articulo'], 'unidad' => $pieza['unidad'], 'salio' => round($salio, 3),
                'hizoFalta' => round($hizoFalta, 3), 'yaHabia' => round($yaHabia, 3), 'queda' => round($yaHabia + $salio - $hizoFalta, 3));
        }

        return array('despieces' => $guardados['despieces'], 'filas' => $filas);
    }

    private function avisoDeLaValidacion($filas, $hayLineas, $hayQueRevisar, $porEntrada)
    {
        // @ Objetivo
        // Decir en una frase si un periodo ya aplicado cuadra, o de qué falta. Con algo despiezado de más o
        // una entrada sin despiezar no se dice que cuadra: ya hay un aviso. Por entradas, dice los kilos y si
        // alguna no coincide, aunque el total sí.
        // @ Parametros
        //      $porEntrada -> las filas de entradasDeLosDespieces().
        // @ Devolvemos
        //      la advertencia; o null si no falta nada y hay algo que revisar.
        $aviso = null;
        $faltan = array();
        foreach ($filas as $fila) {
            if ($fila['queda'] < -self::RESTO_DE_REDONDEO) {
                $faltan[] = trim($this->numeroLegible(-$fila['queda']) . ' ' . $fila['unidad']) . ' de «' . $fila['articulo'] . '»';
            }
        }
        if (count($faltan) > 0) {
            $aviso = $this->montarAdvertencia('warning', 'Faltan ' . implode(', ', $faltan) . ', y no queda de dónde sacarlos con las recetas del reparto.');
        } elseif ($hayLineas) {
            $aviso = $this->montarAdvertencia('info', 'El periodo ya tiene despieces guardados: se aplica solo lo que falta.');
        } elseif (!$hayQueRevisar) {
            $texto = 'Todo cuadra: lo que salió cubre lo que hizo falta.';
            $noCoinciden = 0;
            foreach ($porEntrada as $fila) {
                if ($this->noCoincide($fila)) {
                    $noCoinciden++;
                }
            }
            if (count($porEntrada) > 0) {
                $totales = $this->totalesDeLasEntradas($porEntrada);
                $texto .= ' Se despiezaron ' . $this->numeroLegible($totales['despiezado']) . ' ' . $porEntrada[0]['unidad'] . ' y tocaban '
                    . $this->numeroLegible($totales['toca']) . '.';
            }
            if ($noCoinciden > 0) {
                $texto .= ' Alguna entrada no coincide: se ve en «Por albarán de entrada».';
            }
            $aviso = $this->montarAdvertencia('success', $texto);
        }

        return $aviso;
    }

    public function ajusteDeLaEntrada($peticion, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que cambiaría en el albarán del despiece de una entrada para dejarlo en lo que le toca hoy. No escribe.
        // @ Parametros
        //      $peticion -> la de calcular(), con entrada, el número del albarán de entrada.
        //      $consultaDeExistencias -> el de calcular().
        // @ Devolvemos
        //      ['ok'] true, con ['datos']: fila, la de la entrada; documento, su albarán o temporal; lineas, las que
        //      cambian, con idArticulo, articulo, unidad, tiene, tendria y quedaria, lo que habría de él al final del
        //      periodo; productos, todas las del albarán ya ajustadas; y huella, que cambia si cambia algo de ello.
        //      ['ok'] false con ['motivo'] si no se puede ajustar; o ['error'].
        $peticion['validar'] = '1';
        $calculo = $this->calcular($peticion, $consultaDeExistencias);
        $fila = null;
        if (isset($calculo['datos']['validacion'])) {
            foreach ($calculo['datos']['validacion']['porEntrada'] as $una) {
                if ((string) $una['numero'] === (string) $peticion['entrada']) {
                    $fila = $una;
                }
            }
        }
        if ($fila === null) {
            $respuesta = array('ok' => false, 'motivo' => 'Esa entrada ya no tiene un despiece en el periodo: vuelve a calcular.');
        } elseif ($fila['motivo'] !== '') {
            $respuesta = array('ok' => false, 'motivo' => $fila['motivo']);
        } elseif (!$fila['ajustable']) {
            $respuesta = array('ok' => false, 'motivo' => 'Esa entrada ya coincide con lo que le toca: vuelve a calcular.');
        } else {
            $documento = $fila['documentos'][0];
            $respuesta = $this->lineasDelDocumento($documento);
            if (!isset($respuesta['error'])) {
                $productos = $respuesta['datos'];
                $unidades = $this->unidadesDeLasRecetas($productos);
                $respuesta = $unidades;
            }
            if (!isset($respuesta['error'])) {
                $ajustados = $this->lineasAjustadas($productos, $fila['numero'], $fila['toca'] / $fila['despiezado'], array_keys($unidades['datos'], 'ud', true));
                $traspaso = (int) $peticion['idProveedorTraspaso'];
                $lineas = $this->lineasQueCambian($productos, $ajustados, $unidades['datos'], $documento, $calculo['datos']['periodo'], $traspaso, $consultaDeExistencias);
                $respuesta = array('ok' => true, 'datos' => array('fila' => $fila, 'documento' => $documento, 'lineas' => $lineas, 'productos' => $ajustados,
                    'huella' => md5(json_encode(array($documento, $fila['toca'], $productos)))));
            }
        }

        return $respuesta;
    }

    public function lineasAjustadas($lineas, $numEntrada, $proporcion, $porUnidades)
    {
        // @ Objetivo
        // Las líneas de un albarán con las de una entrada cambiadas en la misma proporción. Su coste por unidad no
        // cambia, salvo lo que haga falta para que cada receta que sumaba cero lo siga sumando.
        // @ Parametros
        //      $lineas -> (array) las de compras, con idArticulo, cdetalle, estado, nunidades y ultimoCoste.
        //      $numEntrada -> (int) la entrada que citan las que cambian.
        //      $proporcion -> (float) lo que le toca entre lo que se despiezó.
        //      $porUnidades -> (array) los artículos que van en unidades enteras.
        // @ Devolvemos
        //      (array) todas las líneas, en su orden.
        $recetas = array();
        foreach ($lineas as $posicion => $linea) {
            if (strtolower($linea['estado']) === 'activo' && preg_match('/ · REL \d+ v\d+\.\d+ · ENT ' . (int) $numEntrada . '$/u', $linea['cdetalle'], $partes)) {
                $recetas[$partes[0]][] = $posicion;
            }
        }
        foreach ($recetas as $posiciones) {
            $lineas = $this->recetaAjustada($lineas, $posiciones, $proporcion, $porUnidades);
        }

        return $lineas;
    }

    private function recetaAjustada($lineas, $posiciones, $proporcion, $porUnidades)
    {
        // @ Objetivo
        // Cambiar en la misma proporción las líneas de una receta. Lo que falta por el redondeo lo lleva la pieza que
        // más pesa, para que las piezas guarden con lo despiezado la relación que tenían.
        // @ Parametros
        //      $posiciones -> (array) cuáles de $lineas son de la receta.
        // @ Devolvemos
        //      (array) todas las líneas.
        $antes = 0.0;
        $pesaban = 0.0;
        $importe = 0;
        $piezas = array();
        $objetivo = 0;
        $despiezado = 0.0;
        $laMayor = null;
        foreach ($posiciones as $posicion) {
            $cantidad = (float) $lineas[$posicion]['nunidades'];
            $coste = (float) $lineas[$posicion]['ultimoCoste'];
            $enUnidades = in_array((int) $lineas[$posicion]['idArticulo'], $porUnidades, true);
            $importe += $this->centimosDeLaLinea($cantidad, $coste);
            $nueva = round($cantidad * $proporcion, 3);
            if ($enUnidades) {
                $nueva = round($cantidad * $proporcion);
            }
            if ($cantidad < 0) {
                $antes -= $cantidad;
                $despiezado -= $nueva;
                $objetivo -= $this->centimosDeLaLinea($nueva, $coste);
            } else {
                $piezas[$posicion] = array('cantidad' => $nueva, 'costeUnidad' => $coste);
                if (!$enUnidades) {
                    $pesaban += $cantidad;
                    if ($laMayor === null || $cantidad > (float) $lineas[$laMayor]['nunidades']) {
                        $laMayor = $posicion;
                    }
                }
            }
            $lineas[$posicion]['nunidades'] = $nueva;
        }
        if ($laMayor !== null && $antes > 0) {
            $pesan = 0.0;
            foreach ($piezas as $posicion => $pieza) {
                if (!in_array((int) $lineas[$posicion]['idArticulo'], $porUnidades, true)) {
                    $pesan += $pieza['cantidad'];
                }
            }
            $piezas[$laMayor]['cantidad'] = round($piezas[$laMayor]['cantidad'] + $pesaban * $despiezado / $antes - $pesan, 3);
        }
        // Una receta que no sumaba cero se corrigió a mano: se queda con sus costes.
        if ($importe === 0) {
            $cuadradas = $this->cuadrarEnCentimos($piezas, $objetivo);
            $piezas = $cuadradas['piezas'];
        }
        foreach ($piezas as $posicion => $pieza) {
            $lineas[$posicion]['nunidades'] = $pieza['cantidad'];
            $lineas[$posicion]['ultimoCoste'] = $pieza['costeUnidad'];
        }
        foreach ($posiciones as $posicion) {
            $lineas[$posicion]['ncant'] = $lineas[$posicion]['nunidades'];
            $lineas[$posicion]['importe'] = $lineas[$posicion]['nunidades'] * $lineas[$posicion]['ultimoCoste'];
        }

        return $lineas;
    }

    private function lineasDelDocumento($documento)
    {
        // @ Objetivo
        // Las líneas de un albarán guardado o de un temporal, con la forma de las de compras.
        // @ Parametros
        //      $documento -> uno de documentosDeCadaEntrada().
        // @ Devolvemos
        //      ['datos'] con las líneas; o ['error'].
        if ($documento['estado'] === 'Nuevo') {
            $respuesta = $this->consultaPreparada('SELECT Productos FROM albproltemporales WHERE id = ?', array($documento['idTemporal']));
            if (!isset($respuesta['error'])) {
                $respuesta = array('datos' => json_decode($respuesta['datos'][0]['Productos'], true));
            }
        } else {
            $sql = 'SELECT id, idalbpro, Numalbpro, idArticulo, cref, ccodbar, cdetalle, ncant, nunidades, costeSiva AS ultimoCoste, iva, nfila,'
                . ' estadoLinea AS estado, ref_prov, idpedpro, nunidades * costeSiva AS importe FROM albprolinea WHERE idalbpro = ? ORDER BY nfila';
            $respuesta = $this->consultaPreparada($sql, array($documento['id']));
        }

        return $respuesta;
    }

    private function unidadesDeLasRecetas($lineas)
    {
        // @ Objetivo
        // En qué va cada artículo de un albarán, según la receta que cita su línea.
        // @ Devolvemos
        //      ['datos'] con 'ud' o 'kg' por idArticulo; o ['error'].
        $unidades = array();
        $leidas = array();
        $respuesta = array();
        foreach ($lineas as $linea) {
            if (!isset($respuesta['error']) && preg_match('/ · REL (\d+) v(\d+\.\d+)/u', $linea['cdetalle'], $partes) && !in_array($partes[0], $leidas, true)) {
                $leidas[] = $partes[0];
                $sql = 'SELECT l.idArticulo, l.unidad FROM relaciones r JOIN relacionesLineas l ON l.idRelacion = r.id'
                    . " WHERE r.numRelacion = ? AND r.version = ? AND l.estado = 'Activo'";
                $respuesta = $this->consultaPreparada($sql, array((int) $partes[1], $partes[2]));
                if (!isset($respuesta['error'])) {
                    foreach ($respuesta['datos'] as $articulo) {
                        $unidades[(int) $articulo['idArticulo']] = $articulo['unidad'];
                    }
                }
            }
        }
        if (!isset($respuesta['error'])) {
            $respuesta = array('datos' => $unidades);
        }

        return $respuesta;
    }

    private function lineasQueCambian($antes, $despues, $unidades, $documento, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Las líneas que cambia un ajuste, con lo que tienen, lo que tendrían y lo que habría de cada producto al
        // final del periodo con el ajuste guardado.
        // @ Devolvemos
        //      (array) las líneas.
        $cambia = array();
        $lineas = array();
        foreach ($antes as $posicion => $linea) {
            $idArticulo = (int) $linea['idArticulo'];
            $tiene = (float) $linea['nunidades'];
            $tendria = (float) $despues[$posicion]['nunidades'];
            if (!isset($cambia[$idArticulo])) {
                $cambia[$idArticulo] = 0.0;
            }
            if (strtolower($linea['estado']) === 'activo') {
                $cambia[$idArticulo] += $tendria;
                // Lo que tiene un albarán guardado ya está en sus movimientos; lo de un temporal, no.
                if ($documento['estado'] !== 'Nuevo') {
                    $cambia[$idArticulo] -= $tiene;
                }
            }
            if ($tendria !== $tiene) {
                $lineas[] = array('idArticulo' => $idArticulo, 'articulo' => preg_replace('/ · REL .*$/u', '', $linea['cdetalle']), 'unidad' => $unidades[$idArticulo],
                    'tiene' => $tiene, 'tendria' => $tendria);
            }
        }
        $quedarian = array();
        foreach ($lineas as $posicion => $linea) {
            $idArticulo = $linea['idArticulo'];
            if (!isset($quedarian[$idArticulo])) {
                $movimientos = $this->movimientosDeLaPieza($idArticulo, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
                $quedarian[$idArticulo] = round($movimientos['saldoInicial'] + $movimientos['entradas'] - $movimientos['salidas'] + $cambia[$idArticulo], 3);
            }
            $lineas[$posicion]['quedaria'] = $quedarian[$idArticulo];
        }

        return $lineas;
    }

    public function numeroDelAlbaran($nombreDelTipo)
    {
        // @ Objetivo
        // El número con que se prepara el albarán: el nombre del tipo de relación, cortado a los
        // 20 caracteres de la columna del número, que no admite más.
        // @ Devolvemos
        //      (string) el número.
        return mb_substr($nombreDelTipo, 0, 20);
    }

    public function albaranesParaReunir($idProveedor, $fecha, $numero)
    {
        // @ Objetivo
        // Los albaranes de compras con los que se pueden reunir las líneas de un despiece: los
        // del mismo proveedor, de la misma fecha y con el mismo número, sean temporales abiertos o
        // guardados. Un guardado con un temporal abierto sale por su temporal; no salen los
        // facturados ni los que llevan pedidos adjuntos.
        // @ Parametros
        //      $idProveedor -> (int) proveedor elegido.
        //      $fecha -> (string) AAAA-MM-DD, la fecha del albarán.
        //      $numero -> (string) el número del albarán (numeroDelAlbaran).
        // @ Devolvemos
        //      ['datos'] con una lista de destino ('temporal:<id>' o 'albaran:<id>'), numero, fecha,
        //      proveedor y productos (los nombres de sus líneas); o ['error'].
        $destinos = array();
        $sql = "SELECT t.id, t.Fecha, t.Su_numero, t.Productos, p.nombrecomercial FROM albproltemporales t"
            . " JOIN proveedores p ON p.idProveedor = t.idProveedor"
            . " LEFT JOIN albprot a ON a.id = t.Numalbpro"
            . " WHERE t.idProveedor = ? AND DATE(t.Fecha) = ? AND t.Su_numero = ?"
            . " AND (t.Numalbpro IS NULL OR t.Numalbpro = 0 OR a.estado = 'Guardado' OR a.estado = 'Sin Guardar')"
            . " ORDER BY t.id";
        $temporales = $this->consultaPreparada($sql, array($idProveedor, $fecha, $numero));
        if (isset($temporales['error'])) {
            return $temporales;
        }
        foreach ($temporales['datos'] as $temporal) {
            $nombres = array();
            $lineas = json_decode($temporal['Productos'], true);
            if (is_array($lineas)) {
                foreach ($lineas as $linea) {
                    if (isset($linea['estado']) && strtolower($linea['estado']) === 'activo') {
                        $nombres[] = $linea['cdetalle'];
                    }
                }
            }
            $destinos[] = array('destino' => 'temporal:' . $temporal['id'], 'numero' => $temporal['Su_numero'], 'fecha' => $temporal['Fecha'],
                'proveedor' => $temporal['nombrecomercial'], 'productos' => array_values(array_unique($nombres)));
        }

        $sql = "SELECT a.id, a.Fecha, a.Su_numero, p.nombrecomercial FROM albprot a"
            . " JOIN proveedores p ON p.idProveedor = a.idProveedor"
            . " WHERE a.idProveedor = ? AND DATE(a.Fecha) = ? AND a.Su_numero = ? AND a.estado = 'Guardado'"
            . " AND NOT EXISTS (SELECT 1 FROM albproltemporales t WHERE t.Numalbpro = a.id)"
            . " AND NOT EXISTS (SELECT 1 FROM pedproAlb pa WHERE pa.idAlbaran = a.id)"
            . " ORDER BY a.id";
        $guardados = $this->consultaPreparada($sql, array($idProveedor, $fecha, $numero));
        if (isset($guardados['error'])) {
            return $guardados;
        }
        foreach ($guardados['datos'] as $guardado) {
            $lineas = $this->consultaPreparada("SELECT cdetalle FROM albprolinea WHERE idalbpro = ? AND estadoLinea = 'Activo' ORDER BY nfila", array($guardado['id']));
            if (isset($lineas['error'])) {
                return $lineas;
            }
            $destinos[] = array('destino' => 'albaran:' . $guardado['id'], 'numero' => $guardado['Su_numero'], 'fecha' => $guardado['Fecha'],
                'proveedor' => $guardado['nombrecomercial'], 'productos' => array_values(array_unique(array_column($lineas['datos'], 'cdetalle'))));
        }

        return array('datos' => $destinos);
    }

    public function esAplicable($forma, $llevaCantidad, $lineas)
    {
        // @ Objetivo
        // Decir si una relación se puede aplicar: hoy, un despiece —forma de uno a varios— con
        // cantidad y todas sus líneas en la misma unidad.
        // @ Devolvemos
        //      ['aplicable'] (bool) y ['motivo'], que dice por qué no.
        $respuesta = array('aplicable' => true, 'motivo' => '');
        if ($forma !== '1:N') {
            $respuesta = array('aplicable' => false, 'motivo' => 'Por ahora solo se aplican despieces: relaciones de un producto que entra y varios que salen.');
        } elseif ((int) $llevaCantidad !== 1) {
            $respuesta = array('aplicable' => false, 'motivo' => 'Sus líneas no llevan cantidad, y sin cantidades no hay escandallo.');
        } elseif ($this->unidadComun($lineas) === '') {
            $respuesta = array('aplicable' => false, 'motivo' => 'Tiene líneas en kg y en ud: solo se aplica si todas están en la misma unidad.');
        }

        return $respuesta;
    }

    public function signo($sentido, $documento)
    {
        // @ Objetivo
        // El signo de una línea en el albarán, según su sentido y el documento. Es la única
        // regla de signo: no depende de la forma ni del nombre del tipo.
        // @ Devolvemos
        //      (int) -1 o 1; 0 si el sentido o el documento no se conocen.
        $signo = 0;
        if ($documento === self::DOCUMENTO_PROVEEDOR) {
            if ($sentido === 'entrada') {
                $signo = -1;
            } elseif ($sentido === 'salida') {
                $signo = 1;
            }
        } elseif ($documento === self::DOCUMENTO_CLIENTE) {
            if ($sentido === 'entrada') {
                $signo = 1;
            } elseif ($sentido === 'salida') {
                $signo = -1;
            }
        }

        return $signo;
    }

    public function periodo($tipo, $valor)
    {
        // @ Objetivo
        // Los días que abarca un periodo y la fecha de su albarán: un mes va del día 1 a su
        // último día, que es la fecha del albarán; un lote es un día.
        // @ Parametros
        //      $tipo -> 'mes' o 'lote'.
        //      $valor -> 'AAAA-MM' para un mes, 'AAAA-MM-DD' para un lote.
        // @ Devolvemos
        //      ['datos'] con desde, hasta y fecha, en 'AAAA-MM-DD'; o ['error'].
        $respuesta = array('error' => $this->montarAdvertencia('warning', 'El periodo no es válido: elige un mes, o el día del lote.'));
        $partes = array();
        if ($tipo === 'mes' && preg_match('/^(\d{4})-(\d{2})$/', (string) $valor, $partes) === 1 && (int) $partes[2] >= 1 && (int) $partes[2] <= 12) {
            $desde = $valor . '-01';
            $hasta = date('Y-m-t', strtotime($desde));
            $respuesta = array('datos' => array('desde' => $desde, 'hasta' => $hasta, 'fecha' => $hasta));
        } elseif ($tipo === 'lote' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $valor, $partes) === 1
            && checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
            $respuesta = array('datos' => array('desde' => $valor, 'hasta' => $valor, 'fecha' => $valor));
        }

        return $respuesta;
    }

    public function periodosConEntradas($numRelacion, $tipo, $consultaDeExistencias)
    {
        // @ Objetivo
        // Los meses o los días en que entró el producto de la relación, para elegir el periodo.
        // Lee las entradas con la misma consulta que el cálculo, sin proveedor de traspaso: la
        // apertura del ejercicio cuenta como entrada, porque aún no se sabe cuál se elegirá.
        // @ Parametros
        //      $numRelacion -> número de la relación; se toma la versión que rige hoy.
        //      $tipo -> 'mes' o 'lote'.
        //      $consultaDeExistencias -> ClaseComprobacionStockConsulta de mod_reorganizacion.
        // @ Devolvemos
        //      ['datos'] con valor ('AAAA-MM' o 'AAAA-MM-DD'), cantidad y unidad, del más
        //      reciente al más antiguo; o ['error'].
        $respuesta = array('error' => $this->montarAdvertencia('warning', 'Falta elegir la relación o el tipo de periodo: elígelos en la lista.'));
        if (ctype_digit((string) $numRelacion) && ($tipo === 'mes' || $tipo === 'lote')) {
            $version = $this->versionAplicable((int) $numRelacion, date('Y-m-d'));
            if (isset($version['error'])) {
                $respuesta = $version;
            } else {
                $entrada = null;
                foreach ($version['datos']['lineas'] as $linea) {
                    if ($linea['sentido'] === 'entrada') {
                        $entrada = $linea;
                    }
                }
                $largo = 7;
                if ($tipo === 'lote') {
                    $largo = 10;
                }
                $cantidades = array();
                foreach ($consultaDeExistencias->lineasDeAlbaranDeProveedor($entrada['idArticulo'], '1900-01-01', '2999-12-31', 0) as $linea) {
                    if ($linea['nunidades'] > 0) {
                        $valor = substr($linea['fecha'], 0, $largo);
                        if (!isset($cantidades[$valor])) {
                            $cantidades[$valor] = 0;
                        }
                        $cantidades[$valor] += $linea['nunidades'];
                    }
                }
                krsort($cantidades);
                $periodos = array();
                foreach ($cantidades as $valor => $cantidad) {
                    $periodos[] = array('valor' => (string) $valor, 'cantidad' => round($cantidad, 3), 'unidad' => $entrada['unidad']);
                }
                $respuesta = array('datos' => $periodos);
            }
        }

        return $respuesta;
    }

    public function cantidadADespiezar($lineasDeProveedor, $lineasDeTicket, $lineasDeCliente)
    {
        // @ Objetivo
        // Lo que hay que despiezar en el periodo: lo que entra desde la primera entrada, menos
        // lo que sale desde ese día. Las líneas son las que da la comprobación de existencias,
        // con las unidades con su signo: una devolución al proveedor resta.
        // @ Devolvemos
        //      ['cantidad'] (float) y ['primeraEntrada'], la fecha, o null si no hubo entradas.
        $primera = null;
        foreach ($lineasDeProveedor as $linea) {
            if ($linea['nunidades'] > 0 && ($primera === null || $linea['fecha'] < $primera)) {
                $primera = $linea['fecha'];
            }
        }

        $cantidad = 0.0;
        if ($primera !== null) {
            foreach ($lineasDeProveedor as $linea) {
                if ($linea['fecha'] >= $primera) {
                    $cantidad += $linea['nunidades'];
                }
            }
            foreach (array($lineasDeTicket, $lineasDeCliente) as $salidas) {
                foreach ($salidas as $linea) {
                    if ($linea['fecha'] >= $primera) {
                        $cantidad -= $linea['nunidades'];
                    }
                }
            }
        }

        return array('cantidad' => round($cantidad, 3), 'primeraEntrada' => $primera);
    }

    public function loQueTocaACadaEntrada($entradas, $salidas, $anteriores)
    {
        // @ Objetivo
        // Lo vendido que se resta de cada entrada y lo que toca despiezar de ella. Cada salida se resta de la
        // última entrada de su fecha o de antes y, lo que no cabe, de las anteriores. Lo que devuelve un cliente
        // vuelve a la entrada de la que se restó lo último. No consulta la base.
        // @ Parametros
        //      $entradas -> por fecha, con numero, fecha y trajo.
        //      $salidas -> por fecha, con fecha y cantidad, en negativo si es una devolución.
        //      $anteriores -> (int) cuántas entradas se miran antes de la última.
        // @ Devolvemos
        //      (array) entradas, con vendido y toca, y sinEntrada, con la fecha y la cantidad de lo que no cabe.
        $restado = array();
        $sinEntrada = array();
        foreach ($entradas as $posicion => $entrada) {
            $entradas[$posicion]['vendido'] = 0.0;
        }
        foreach ($salidas as $salida) {
            $porRestar = $salida['cantidad'];
            $porDevolver = -$salida['cantidad'];
            while ($porDevolver > 0 && count($restado) > 0) {
                $ultimo = array_pop($restado);
                $vuelve = min($porDevolver, $ultimo['cantidad']);
                $entradas[$ultimo['posicion']]['vendido'] = round($entradas[$ultimo['posicion']]['vendido'] - $vuelve, 3);
                $porDevolver = round($porDevolver - $vuelve, 3);
                $ultimo['cantidad'] = round($ultimo['cantidad'] - $vuelve, 3);
                if ($ultimo['cantidad'] > 0) {
                    $restado[] = $ultimo;
                }
            }
            $ultima = -1;
            foreach ($entradas as $posicion => $entrada) {
                if ($entrada['fecha'] <= $salida['fecha']) {
                    $ultima = $posicion;
                }
            }
            for ($posicion = $ultima; $porRestar > 0 && $posicion >= max(0, $ultima - $anteriores); $posicion--) {
                $resta = min($porRestar, round($entradas[$posicion]['trajo'] - $entradas[$posicion]['vendido'], 3));
                if ($resta > 0) {
                    $entradas[$posicion]['vendido'] = round($entradas[$posicion]['vendido'] + $resta, 3);
                    $restado[] = array('posicion' => $posicion, 'cantidad' => $resta);
                    $porRestar = round($porRestar - $resta, 3);
                }
            }
            if ($porRestar > 0) {
                $sinEntrada[] = array('fecha' => $salida['fecha'], 'cantidad' => $porRestar);
            }
        }
        foreach ($entradas as $posicion => $entrada) {
            $entradas[$posicion]['toca'] = round($entrada['trajo'] - $entrada['vendido'], 3);
        }

        return array('entradas' => $entradas, 'sinEntrada' => $sinEntrada);
    }

    private function cuentaPorEntrada($idArticulo, $periodo, $traspaso, $anteriores, $soloSinCitar, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que queda por despiezar del producto de partida en un periodo, entrada por entrada: lo que le toca
        // a cada una (loQueTocaACadaEntrada()) con las ventas de todo el ejercicio, menos lo que ya sacaron los
        // despieces que la citan. Lo que sacaron los que no citan ninguna se resta de las más antiguas.
        // @ Parametros
        //      $anteriores -> las entradas que se miran antes de la última.
        //      $soloSinCitar -> (bool) si lo disponible es solo el de las entradas que no cita ningún despiece.
        // @ Devolvemos
        //      ['datos'] con entradas —las del periodo, con numero, fecha, trajo, vendido, toca, citada, queda y
        //      detras, las que entraron después—, sinEntrada, lo vendido en el periodo que no cabe en ninguna, y
        //      existencias, primeraEntrada, mermaAnterior, enTemporales, disponible y deMas, lo que se sacó de
        //      más de las entradas citadas, y deOtros, lo que gastaron de él los despieces de otros productos
        //      además de lo que dieron; o ['error'].
        $inicio = substr($periodo['desde'], 0, 4) . '-01-01';
        $cierre = substr($periodo['desde'], 0, 4) . '-12-31';
        $fin = '2999-12-31';
        $todas = $this->entradasDelPeriodo($idArticulo, $inicio, $fin, 0);
        $delPeriodo = $this->entradasDelPeriodo($idArticulo, $periodo['desde'], $periodo['hasta'], $traspaso);
        $citadas = $this->entradasCitadas($idArticulo, $periodo['desde'], $periodo['hasta']);
        // Lo devuelto al proveedor. Lo del 31 de diciembre puede ser el cierre: solo cuenta en un periodo que
        // llegue a ese día, donde se elige el proveedor de traspaso.
        $sql = 'SELECT DATE(c.Fecha) AS fecha, -l.nunidades AS nunidades FROM albprolinea l'
            . ' JOIN albprot c ON c.id = l.idalbpro'
            . ' JOIN proveedores p ON p.idProveedor = c.idProveedor'
            . " WHERE p.estado <> 'Especial' AND l.idArticulo = ? AND l.estadoLinea = 'Activo' AND l.nunidades < 0"
            . " AND c.estado IN ('Guardado', 'Facturado', 'Exportado', 'Importado') AND DATE(c.Fecha) >= ?"
            . ' AND NOT (DATE(c.Fecha) = ? AND (c.idProveedor = ? OR ? < ?))';
        $devueltas = $this->consultaPreparada($sql, array($idArticulo, $inicio, $cierre, $traspaso, $periodo['hasta'], $cierre));
        $sacado = array('datos' => array());
        $primera = null;
        if (isset($delPeriodo['datos'][0])) {
            $primera = $delPeriodo['datos'][0]['fecha'];
            $sacado = $this->loQueSacaronLosDespieces($idArticulo, $primera, $periodo['desde'], $periodo['hasta'], $traspaso);
        }
        $respuesta = array();
        foreach (array($todas, $delPeriodo, $citadas, $devueltas, $sacado) as $leida) {
            if (isset($leida['error'])) {
                $respuesta = $leida;
            }
        }

        if (!isset($respuesta['error'])) {
            $susNumeros = array_column($delPeriodo['datos'], 'numero');
            $entradas = array();
            foreach ($todas['datos'] as $una) {
                $esDelCierre = $una['fecha'] === $cierre && $periodo['hasta'] === $cierre && !in_array($una['numero'], $susNumeros, true);
                if (!$esDelCierre) {
                    $entradas[] = $una;
                }
            }
            $porFecha = array();
            $lineas = array_merge($consultaDeExistencias->lineasDeTicket($idArticulo, $inicio, $fin),
                $consultaDeExistencias->lineasDeAlbaranDeCliente($idArticulo, $inicio, $fin), $devueltas['datos']);
            foreach ($lineas as $linea) {
                if (!isset($porFecha[$linea['fecha']])) {
                    $porFecha[$linea['fecha']] = 0.0;
                }
                $porFecha[$linea['fecha']] += (float) $linea['nunidades'];
            }
            ksort($porFecha);
            $salidas = array();
            foreach ($porFecha as $fecha => $cantidad) {
                $salidas[] = array('fecha' => $fecha, 'cantidad' => round($cantidad, 3));
            }
            $cuenta = $this->loQueTocaACadaEntrada($entradas, $salidas, $anteriores);

            $merma = 0.0;
            $enTemporales = 0.0;
            $sinCita = 0.0;
            $porCita = array_fill_keys($susNumeros, 0.0);
            $deOtros = 0.0;
            $enSuDespiece = array();
            foreach ($sacado['datos'] as $uno) {
                if ($uno['enTemporal']) {
                    $enTemporales += $uno['cantidad'];
                } else {
                    $merma += $uno['merma'];
                }
                if ($uno['deSuDespiece'] !== null) {
                    $deOtros += $uno['cantidad'];
                    if (!isset($enSuDespiece[$uno['deSuDespiece']])) {
                        $enSuDespiece[$uno['deSuDespiece']] = 0.0;
                    }
                    $enSuDespiece[$uno['deSuDespiece']] += $uno['cantidad'];
                } elseif ($uno['entradaCitada'] === null) {
                    $sinCita += $uno['cantidad'];
                } elseif (isset($porCita[$uno['entradaCitada']])) {
                    $porCita[$uno['entradaCitada']] += $uno['cantidad'];
                }
            }
            // Lo que gastó el despiece de otro producto sale de lo que dio él; solo lo demás, de las otras entradas.
            foreach ($cuenta['entradas'] as $posicion => $una) {
                if (isset($enSuDespiece[$una['numero']])) {
                    $suyo = min($una['toca'], $enSuDespiece[$una['numero']]);
                    $cuenta['entradas'][$posicion]['toca'] = round($una['toca'] - $suyo, 3);
                    $deOtros -= $suyo;
                }
            }
            $sinCita += $deOtros;
            // Lo que se sacó de más de una entrada falta en las otras. Por entradas no: cada una va con lo suyo.
            $deMas = 0.0;
            foreach ($cuenta['entradas'] as $una) {
                if (!$soloSinCitar && isset($porCita[$una['numero']])) {
                    $deMas += max(0.0, $porCita[$una['numero']] - $una['toca']);
                }
            }
            $sinCita += $deMas;
            $disponible = -$sinCita;
            $suyas = array();
            foreach ($cuenta['entradas'] as $posicion => $una) {
                if (in_array($una['numero'], $susNumeros, true)) {
                    $una['citada'] = isset($citadas['datos'][$una['numero']]);
                    $una['detras'] = count($cuenta['entradas']) - 1 - $posicion;
                    $una['queda'] = max(0.0, round($una['toca'] - $porCita[$una['numero']], 3));
                    if ($soloSinCitar && $una['citada']) {
                        $una['queda'] = 0.0;
                    }
                    $disponible += $una['queda'];
                    $resta = min($una['queda'], $sinCita);
                    $una['queda'] = round($una['queda'] - $resta, 3);
                    $sinCita -= $resta;
                    $suyas[] = $una;
                }
            }
            $sinEntrada = 0.0;
            foreach ($cuenta['sinEntrada'] as $una) {
                if ($una['fecha'] >= $periodo['desde'] && $una['fecha'] <= $periodo['hasta']) {
                    $sinEntrada += $una['cantidad'];
                }
            }
            $disponible = round($disponible, 3);
            $merma = round($merma, 3);
            $enTemporales = round($enTemporales, 3);
            $respuesta['datos'] = array('entradas' => $suyas, 'sinEntrada' => round($sinEntrada, 3), 'existencias' => round($disponible + $merma + $enTemporales, 3),
                'primeraEntrada' => $primera, 'mermaAnterior' => $merma, 'enTemporales' => $enTemporales, 'disponible' => $disponible,
                'deMas' => $deMas, 'deOtros' => round($deOtros, 3));
        }

        return $respuesta;
    }

    public function loDisponible($idArticulo, $desde, $hasta, $idProveedorTraspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que queda del producto en el periodo para aplicarlo: los movimientos desde la primera
        // entrada, con las entradas de un albarán guardado que compras ha reabierto —mientras se
        // edita, la comprobación de existencias no lo cuenta—; menos la merma que dejó en las
        // existencias cada aplicación guardada; y menos lo que sacan los temporales sin guardar de
        // proveedores «Especial» y el de un albarán reabierto. Lo guardado y los temporales cuentan
        // con los mismos días y el mismo proveedor de traspaso que los movimientos: así, guardar o
        // reabrir un albarán no cambia lo disponible.
        // @ Parametros
        //      $idArticulo -> el producto de entrada de la relación.
        //      $desde, $hasta -> 'AAAA-MM-DD', el primer y el último día del periodo.
        //      $idProveedorTraspaso -> (int) el proveedor de traspaso elegido, o 0.
        //      $consultaDeExistencias -> ClaseComprobacionStockConsulta de mod_reorganizacion.
        // @ Devolvemos
        //      ['datos'] con existencias, primeraEntrada, mermaAnterior, enTemporales y
        //      disponible; o ['error'].
        $idArticulo = (int) $idArticulo;
        $traspaso = (int) $idProveedorTraspaso;
        $sql = 'SELECT DATE(c.Fecha) AS fecha, l.nunidades FROM albprolinea l'
            . ' JOIN albprot c ON c.id = l.idalbpro'
            . " WHERE l.idArticulo = ? AND l.estadoLinea = 'Activo' AND l.nunidades > 0 AND c.estado = 'Sin Guardar'"
            . ' AND DATE(c.Fecha) BETWEEN ? AND ? AND NOT (c.idProveedor = ? AND DATE(c.Fecha) IN (?, ?))'
            . ' AND EXISTS (SELECT 1 FROM albproltemporales t WHERE t.Numalbpro = c.id)';
        $reabiertas = $this->consultaPreparada($sql, array($idArticulo, $desde, $hasta, $traspaso, $desde, $hasta));
        if (isset($reabiertas['error'])) {
            return $reabiertas;
        }
        $deProveedor = $consultaDeExistencias->lineasDeAlbaranDeProveedor($idArticulo, $desde, $hasta, $traspaso);
        foreach ($reabiertas['datos'] as $linea) {
            $deProveedor[] = array('fecha' => $linea['fecha'], 'nunidades' => (float) $linea['nunidades']);
        }
        $movimientos = $this->cantidadADespiezar(
            $deProveedor,
            $consultaDeExistencias->lineasDeTicket($idArticulo, $desde, $hasta),
            $consultaDeExistencias->lineasDeAlbaranDeCliente($idArticulo, $desde, $hasta)
        );

        $merma = 0.0;
        $enTemporales = 0.0;
        if ($movimientos['primeraEntrada'] !== null) {
            $sacado = $this->loQueSacaronLosDespieces($idArticulo, $movimientos['primeraEntrada'], $desde, $hasta, $traspaso);
            if (isset($sacado['error'])) {
                return $sacado;
            }
            foreach ($sacado['datos'] as $uno) {
                if ($uno['enTemporal']) {
                    $enTemporales += $uno['cantidad'];
                } else {
                    $merma += $uno['merma'];
                }
            }
        }
        $merma = round($merma, 3);
        $enTemporales = round($enTemporales, 3);

        return array('datos' => array(
            'existencias' => $movimientos['cantidad'],
            'primeraEntrada' => $movimientos['primeraEntrada'],
            'mermaAnterior' => $merma,
            'enTemporales' => $enTemporales,
            'disponible' => round($movimientos['cantidad'] - $merma - $enTemporales, 3),
        ));
    }

    private function loQueSacaronLosDespieces($idArticulo, $primera, $desde, $hasta, $traspaso)
    {
        // @ Objetivo
        // Lo que sacaron de un producto, con su merma, los albaranes guardados de proveedores «Especial» y los
        // temporales sin guardar, desde un día del periodo; sin los del proveedor de traspaso de los dos bordes. De un
        // ajuste abierto cuenta su albarán, que sigue guardado, y no el temporal.
        // @ Devolvemos
        //      ['datos'] con, por línea, cantidad, la merma que va en ella, enTemporal, entradaCitada, la de
        //      entradaDeLaLinea(), o null, y deSuDespiece, el albarán del despiece del que sale también el producto
        //      —0 si está en un temporal—, o null; o ['error'].
        $sql = 'SELECT c.id, c.Numalbpro, l.nunidades, l.cdetalle FROM albprolinea l'
            . ' JOIN albprot c ON c.id = l.idalbpro'
            . ' JOIN proveedores p ON p.idProveedor = c.idProveedor'
            . " WHERE p.estado = 'Especial' AND l.idArticulo = ? AND l.estadoLinea = 'Activo' AND l.nunidades < 0"
            . " AND c.estado IN ('Guardado', 'Facturado', 'Exportado', 'Importado')"
            . ' AND DATE(c.Fecha) BETWEEN ? AND ? AND NOT (c.idProveedor = ? AND DATE(c.Fecha) IN (?, ?))';
        $guardadas = $this->consultaPreparada($sql, array($idArticulo, $primera, $hasta, $traspaso, $desde, $hasta));
        $sql = 'SELECT t.id, t.Productos FROM albproltemporales t'
            . ' JOIN proveedores p ON p.idProveedor = t.idProveedor'
            . ' LEFT JOIN albprot a ON a.id = t.Numalbpro'
            . " WHERE (p.estado = 'Especial' OR a.estado = 'Sin Guardar')"
            . " AND (a.id IS NULL OR a.estado = 'Sin Guardar')"
            . ' AND DATE(t.Fecha) BETWEEN ? AND ? AND NOT (t.idProveedor = ? AND DATE(t.Fecha) IN (?, ?))';
        $temporales = $this->consultaPreparada($sql, array($primera, $hasta, $traspaso, $desde, $hasta));
        $loDan = $this->despiecesQueLoDan($idArticulo, $primera, $hasta);
        $respuesta = array('datos' => array());
        $lineas = array();
        if (isset($guardadas['error'])) {
            $respuesta = $guardadas;
        } elseif (isset($temporales['error'])) {
            $respuesta = $temporales;
        } elseif (isset($loDan['error'])) {
            $respuesta = $loDan;
        } else {
            foreach ($guardadas['datos'] as $linea) {
                $lineas[] = array('nunidades' => (float) $linea['nunidades'], 'cdetalle' => (string) $linea['cdetalle'], 'enTemporal' => false,
                    'documento' => 'albaran-' . $linea['id'], 'numero' => (int) $linea['Numalbpro']);
            }
            foreach ($temporales['datos'] as $temporal) {
                $productos = json_decode((string) $temporal['Productos'], true);
                if (is_array($productos)) {
                    foreach ($productos as $producto) {
                        // Solo saca lo que va en negativo: una entrada no cuenta hasta que se guarda.
                        if (isset($producto['idArticulo']) && isset($producto['nunidades']) && (int) $producto['idArticulo'] === $idArticulo
                            && (!isset($producto['estado']) || strtolower($producto['estado']) === 'activo') && (float) $producto['nunidades'] < 0) {
                            $lineas[] = array('nunidades' => (float) $producto['nunidades'], 'cdetalle' => (string) ($producto['cdetalle'] ?? ''), 'enTemporal' => true,
                                'documento' => 'temporal-' . $temporal['id'], 'numero' => 0);
                        }
                    }
                }
            }
        }
        foreach ($lineas as $linea) {
            $lectura = $this->lecturaDeLaLinea($idArticulo, $linea['cdetalle']);
            if (isset($lectura['error'])) {
                $respuesta = $lectura;
                break;
            }
            $cantidad = -$linea['nunidades'] / $lectura['datos']['rendimiento'];
            $entradaCitada = $this->entradaDeLaLinea($linea['documento'], $linea['cdetalle'], $loDan['datos']);
            $deSuDespiece = null;
            if ($entradaCitada === null && preg_match('/ · ENT \d+$/u', $linea['cdetalle'])) {
                $deSuDespiece = $linea['numero'];
            }
            // Los movimientos ya restan lo despiezado de un albarán guardado: lo que falta es la merma.
            $respuesta['datos'][] = array('cantidad' => $cantidad, 'merma' => $cantidad + $linea['nunidades'], 'enTemporal' => $linea['enTemporal'],
                'entradaCitada' => $entradaCitada, 'deSuDespiece' => $deSuDespiece);
        }

        return $respuesta;
    }

    private function despiecesQueLoDan($idArticulo, $desde, $hasta)
    {
        // @ Objetivo
        // Los despieces de una entrada de los que sale el producto como pieza, en los albaranes y los temporales de
        // unos días.
        // @ Devolvemos
        //      ['datos'] con una clave por despiece, «albaran-<id>-<entrada>» o «temporal-<id>-<entrada>»; o ['error'].
        $sql = 'SELECT l.idalbpro, l.cdetalle FROM albprolinea l JOIN albprot c ON c.id = l.idalbpro'
            . " WHERE l.idArticulo = ? AND l.estadoLinea = 'Activo' AND l.nunidades > 0 AND l.cdetalle LIKE '% · ENT %'"
            . ' AND DATE(c.Fecha) BETWEEN ? AND ?';
        $albaranes = $this->consultaPreparada($sql, array((int) $idArticulo, $desde, $hasta));
        $temporales = $this->consultaPreparada('SELECT id, Productos FROM albproltemporales WHERE DATE(Fecha) BETWEEN ? AND ?', array($desde, $hasta));
        $respuesta = array('datos' => array());
        if (isset($albaranes['error'])) {
            $respuesta = $albaranes;
        } elseif (isset($temporales['error'])) {
            $respuesta = $temporales;
        } else {
            $detalles = array();
            foreach ($albaranes['datos'] as $linea) {
                $detalles[] = array('documento' => 'albaran-' . $linea['idalbpro'], 'cdetalle' => (string) $linea['cdetalle']);
            }
            foreach ($temporales['datos'] as $temporal) {
                foreach ($this->lineasActivas($temporal['Productos'], $idArticulo) as $producto) {
                    if ((float) $producto['nunidades'] > 0) {
                        $detalles[] = array('documento' => 'temporal-' . $temporal['id'], 'cdetalle' => (string) ($producto['cdetalle'] ?? ''));
                    }
                }
            }
            foreach ($detalles as $detalle) {
                if (preg_match('/ · ENT (\d+)$/u', $detalle['cdetalle'], $partes)) {
                    $respuesta['datos'][$detalle['documento'] . '-' . $partes[1]] = true;
                }
            }
        }

        return $respuesta;
    }

    private function entradaDeLaLinea($documento, $detalle, $loDan)
    {
        // @ Objetivo
        // La entrada que cita una línea de un producto. Si el producto sale de ese mismo despiece, no es el de una
        // entrada suya sino el de otro producto, y es como si no citara ninguna.
        // @ Parametros
        //      $documento -> 'albaran-<id>' o 'temporal-<id>'.
        //      $loDan -> los datos de despiecesQueLoDan().
        // @ Devolvemos
        //      (int) el número de la entrada, o null.
        $entrada = null;
        if (preg_match('/ · ENT (\d+)$/u', $detalle, $partes) && !isset($loDan[$documento . '-' . $partes[1]])) {
            $entrada = (int) $partes[1];
        }

        return $entrada;
    }

    public function rendimiento($lineas)
    {
        // @ Objetivo
        // Lo que sale de cada unidad que entra en una versión: la suma de las cantidades de sus
        // salidas entre la de su entrada, con las líneas activas. Sin entrada o sin salidas es 1, y
        // la línea saca su cantidad.
        // @ Devolvemos
        //      (float) el rendimiento.
        $entra = 0.0;
        $sale = 0.0;
        foreach ($lineas as $linea) {
            if (!isset($linea['estado']) || $linea['estado'] === 'Activo') {
                if ($linea['sentido'] === 'entrada') {
                    $entra += (float) $linea['cantidad'];
                } elseif ($linea['sentido'] === 'salida') {
                    $sale += (float) $linea['cantidad'];
                }
            }
        }
        $rendimiento = 1.0;
        if ($entra > 0 && $sale > 0) {
            $rendimiento = $sale / $entra;
        }

        return $rendimiento;
    }

    public function desajusteDeLasPiezas($version, $escandallo, $desde, $hasta, $idProveedorTraspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que quedaría de cada pieza de una sola receta al final del periodo, con el mínimo de cada
        // pieza: desajusteDeLasRecetas() con una receta.
        // @ Devolvemos
        //      ['datos'] con lo que devuelve desajuste().
        $respuesta = $this->desajusteDeLasRecetas(array(array('numRelacion' => 0, 'version' => $version, 'escandallo' => $escandallo)), $desde, $hasta, $idProveedorTraspaso, $consultaDeExistencias);
        foreach ($respuesta['datos']['piezas'] as $posicion => $pieza) {
            $respuesta['datos']['piezas'][$posicion]['minimo'] = $pieza['minimos'][0];
        }
        $respuesta['datos']['minimo'] = $respuesta['datos']['minimos'][0];

        return $respuesta;
    }

    public function desajusteDeLasRecetas($recetas, $desde, $hasta, $idProveedorTraspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que quedaría al final del periodo de cada pieza de las recetas de una operación, con lo
        // que le dan todas: su saldo al empezar el periodo, más sus líneas de proveedor del periodo,
        // menos sus tickets y sus albaranes de cliente del periodo, más lo que genera cada receta.
        // @ Parametros
        //      $recetas -> por receta: numRelacion, version, con sus líneas, y escandallo, el de
        //                  escandallo(), o null si no entra.
        //      $desde, $hasta -> 'AAAA-MM-DD', el primer y el último día del periodo.
        //      $idProveedorTraspaso -> (int) el proveedor de traspaso elegido, o 0.
        //      $consultaDeExistencias -> ClaseComprobacionStockConsulta de mod_reorganizacion.
        // @ Devolvemos
        //      ['datos'] con lo que devuelve desajusteDeLaOperacion().
        $piezas = array();
        $numeros = array();
        foreach ($recetas as $receta) {
            $numero = $receta['numRelacion'];
            $numeros[] = $numero;
            // Lo que se despieza de un derivado del árbol sale de él: resta de lo que genera, y no
            // cuenta para el mínimo de su receta.
            if (isset($receta['deDerivado']) && $receta['deDerivado'] !== null) {
                $id = (int) $receta['deDerivado'];
                if (!isset($piezas[$id])) {
                    $movimientos = $this->movimientosDeLaPieza($id, $desde, $hasta, $idProveedorTraspaso, $consultaDeExistencias);
                    $piezas[$id] = array('idArticulo' => $id, 'articulo' => $receta['entrada'], 'unidad' => $receta['unidad'], 'saldoInicial' => $movimientos['saldoInicial'],
                        'entradas' => $movimientos['entradas'], 'salidas' => $movimientos['salidas'], 'generaPorReceta' => array(), 'porUnidadPorReceta' => array());
                }
                $piezas[$id]['generaPorReceta'][$numero] = 0.0;
                if ($receta['escandallo'] !== null) {
                    $piezas[$id]['generaPorReceta'][$numero] = -$receta['escandallo']['despiezado'];
                }
                $piezas[$id]['porUnidadPorReceta'][$numero] = 0.0;
            }
            $entra = 0.0;
            foreach ($receta['version']['lineas'] as $linea) {
                if ($linea['sentido'] === 'entrada' && (!isset($linea['estado']) || $linea['estado'] === 'Activo')) {
                    $entra = (float) $linea['cantidad'];
                }
            }
            $genera = array();
            if ($receta['escandallo'] !== null) {
                foreach ($receta['escandallo']['piezas'] as $pieza) {
                    $genera[(int) $pieza['idArticulo']] = (float) $pieza['cantidad'];
                }
            }
            foreach ($receta['version']['lineas'] as $linea) {
                if ($linea['sentido'] === 'salida' && (!isset($linea['estado']) || $linea['estado'] === 'Activo')) {
                    $id = (int) $linea['idArticulo'];
                    if (!isset($piezas[$id])) {
                        $movimientos = $this->movimientosDeLaPieza($id, $desde, $hasta, $idProveedorTraspaso, $consultaDeExistencias);
                        $piezas[$id] = array(
                            'idArticulo' => $id,
                            'articulo' => $linea['articulo'],
                            'unidad' => $linea['unidad'],
                            'saldoInicial' => $movimientos['saldoInicial'],
                            'entradas' => $movimientos['entradas'],
                            'salidas' => $movimientos['salidas'],
                            'generaPorReceta' => array(),
                            'porUnidadPorReceta' => array(),
                        );
                    }
                    $piezas[$id]['generaPorReceta'][$numero] = 0.0;
                    if (isset($genera[$id])) {
                        $piezas[$id]['generaPorReceta'][$numero] = $genera[$id];
                    }
                    $piezas[$id]['porUnidadPorReceta'][$numero] = 0.0;
                    if ($entra > 0) {
                        $piezas[$id]['porUnidadPorReceta'][$numero] = (float) $linea['cantidad'] / $entra;
                    }
                }
            }
        }

        return array('datos' => $this->desajusteDeLaOperacion(array_values($piezas), $numeros));
    }

    public function desajuste($piezas)
    {
        // @ Objetivo
        // Lo que queda de cada pieza de una sola receta al final del periodo y su mínimo:
        // desajusteDeLaOperacion() con una receta. No consulta la base.
        // @ Parametros
        //      $piezas -> por pieza: idArticulo, articulo, unidad, porUnidad, saldoInicial, entradas,
        //                 salidas y genera.
        // @ Devolvemos
        //      (array) piezas, cada una con queda y minimo, y minimo, el de la receta.
        foreach ($piezas as $posicion => $pieza) {
            $piezas[$posicion]['generaPorReceta'] = array(0 => $pieza['genera']);
            $piezas[$posicion]['porUnidadPorReceta'] = array(0 => $pieza['porUnidad']);
        }
        $desajuste = $this->desajusteDeLaOperacion($piezas, array(0));
        foreach ($desajuste['piezas'] as $posicion => $pieza) {
            $desajuste['piezas'][$posicion]['minimo'] = $pieza['minimos'][0];
        }

        return array('piezas' => $desajuste['piezas'], 'minimo' => $desajuste['minimos'][0]);
    }

    public function desajusteDeLaOperacion($piezas, $recetas)
    {
        // @ Objetivo
        // Lo que queda de cada pieza al final del periodo —su saldo inicial, más lo que entró, menos
        // lo que salió, más lo que generan todas las recetas— y el mínimo de cada receta para que
        // ninguna quede en negativo, con las demás como están: el mayor, entre sus piezas, de lo que
        // les falta sin lo que da esa receta, entre lo que da por unidad de la entrada, hacia arriba
        // al gramo, o a la unidad si va por unidades. No consulta la base.
        // @ Parametros
        //      $piezas -> por pieza: idArticulo, articulo, unidad, saldoInicial, entradas, salidas y,
        //                 por receta, lo que genera (generaPorReceta) y lo que da por unidad
        //                 (porUnidadPorReceta).
        //      $recetas -> los números de las recetas de la operación.
        // @ Devolvemos
        //      (array) piezas, cada una con genera, queda y su mínimo por receta, y minimos, el de
        //      cada receta.
        $minimos = array();
        foreach ($recetas as $numero) {
            $minimos[$numero] = 0.0;
        }
        foreach ($piezas as $posicion => $pieza) {
            $genera = array_sum($pieza['generaPorReceta']);
            $piezas[$posicion]['genera'] = round($genera, 3);
            $piezas[$posicion]['queda'] = round($pieza['saldoInicial'] + $pieza['entradas'] - $pieza['salidas'] + $genera, 3);
            $piezas[$posicion]['minimos'] = array();
            foreach ($pieza['porUnidadPorReceta'] as $numero => $porUnidad) {
                $deLasDemas = $genera - $pieza['generaPorReceta'][$numero];
                $suyo = $this->minimoRedondeado($pieza['salidas'] - $pieza['saldoInicial'] - $pieza['entradas'] - $deLasDemas, $porUnidad, $pieza['unidad']);
                $piezas[$posicion]['minimos'][$numero] = $suyo;
                if ($suyo > $minimos[$numero]) {
                    $minimos[$numero] = $suyo;
                }
            }
        }

        return array('piezas' => $piezas, 'minimos' => $minimos);
    }

    public function repartoDeLaCantidad($principal, $hermanas, $disponible, $entrada)
    {
        // @ Objetivo
        // Lo que entra en cada receta: en las hermanas, lo escrito, y vacía, nada; en la elegida, lo
        // escrito, y vacía, lo disponible menos lo de las hermanas. La suma no pasa de lo disponible.
        // No consulta la base.
        // @ Parametros
        //      $principal -> la cantidad escrita de la elegida, o null.
        //      $hermanas -> la de cada hermana, o null.
        //      $disponible -> lo disponible del producto de partida.
        //      $entrada -> la línea de entrada de la elegida, con su artículo y su unidad.
        // @ Devolvemos
        //      ['datos'] con principal y hermanas; o ['error'].
        $suma = 0.0;
        $cantidades = array();
        foreach ($hermanas as $cantidad) {
            $valor = 0.0;
            if ($cantidad !== null) {
                $valor = (float) $cantidad;
            }
            $cantidades[] = $valor;
            $suma += $valor;
        }
        $total = $suma;
        if ($principal !== null) {
            $total += $principal;
        }
        if ($total > $disponible + 0.0000001) {
            $mensaje = 'La cantidad (' . $this->numeroLegible($total) . ' ' . $entrada['unidad'] . ') pasa de lo disponible (' . $this->numeroLegible($disponible) . ' '
                . $entrada['unidad'] . '): escribe una menor, o deja el campo vacío para aplicar todo lo disponible.';
            if (count($hermanas) > 0) {
                $mensaje = 'Lo que entra en las recetas (' . $this->numeroLegible($total) . ' ' . $entrada['unidad'] . ') pasa de lo disponible ('
                    . $this->numeroLegible($disponible) . ' ' . $entrada['unidad'] . '): baja la cantidad de alguna, o deja vacía la de la elegida para que tome lo que sobra.';
            }
            return array('error' => $this->montarAdvertencia('warning', $mensaje));
        }
        if ($principal === null) {
            $principal = round($disponible - $suma, 3);
        }

        return array('datos' => array('principal' => (float) $principal, 'hermanas' => $cantidades));
    }

    public function hermanas($numRelacion)
    {
        // @ Objetivo
        // Las recetas que se pueden aplicar a la vez que una relación: sus hermanas —las demás del
        // mismo tipo con el mismo producto de entrada— y las del mismo tipo que parten de un producto
        // que sale de ella o de otra receta de la lista, a cualquier nivel. Los productos se recorren
        // en anchura y uno ya visto no se vuelve a recorrer, así que un ciclo no repite la lectura.
        // @ Devolvemos
        //      ['datos'] con numRelacion, nombre, el producto que entra (entrada e idEntrada), los que
        //      salen (salidas, y con su nombre en piezas) y su origen: 'hermana', 'elegida' si parte de
        //      un producto de la elegida, o 'derivado'; ['elegida'], lo mismo de la elegida, con la que
        //      la pantalla empieza el árbol; o ['error'].
        $aplicables = $this->relacionesAplicables();
        if (isset($aplicables['error'])) {
            return $aplicables;
        }
        $elegida = null;
        foreach ($aplicables['datos'] as $relacion) {
            if ((string) $relacion['numRelacion'] === (string) $numRelacion) {
                $elegida = $relacion;
            }
        }
        if ($elegida === null) {
            return array('error' => $this->montarAdvertencia('warning', 'La relación elegida no se puede aplicar: elige una de la lista.'));
        }
        $porEntrada = array();
        foreach ($aplicables['datos'] as $relacion) {
            if ($relacion['numRelacion'] !== $elegida['numRelacion'] && $relacion['idTipo'] === $elegida['idTipo']) {
                $porEntrada[$relacion['idEntrada']][] = $relacion;
            }
        }
        $respuesta = array('datos' => array(), 'elegida' => $this->recetaDeLaLista($elegida, 'principal'));
        $cola = array();
        foreach ($elegida['idSalidas'] as $idSalida) {
            $cola[] = array($idSalida, 'elegida');
        }
        if (isset($porEntrada[$elegida['idEntrada']])) {
            foreach ($porEntrada[$elegida['idEntrada']] as $relacion) {
                $respuesta['datos'][] = $this->recetaDeLaLista($relacion, 'hermana');
                foreach ($relacion['idSalidas'] as $idSalida) {
                    $cola[] = array($idSalida, 'derivado');
                }
            }
        }
        $vistos = array($elegida['idEntrada'] => true);
        $posicion = 0;
        while ($posicion < count($cola)) {
            $idProducto = $cola[$posicion][0];
            $origen = $cola[$posicion][1];
            $posicion++;
            if (!isset($vistos[$idProducto])) {
                $vistos[$idProducto] = true;
                if (isset($porEntrada[$idProducto])) {
                    foreach ($porEntrada[$idProducto] as $relacion) {
                        $respuesta['datos'][] = $this->recetaDeLaLista($relacion, $origen);
                        foreach ($relacion['idSalidas'] as $idSalida) {
                            $cola[] = array($idSalida, 'derivado');
                        }
                    }
                }
            }
        }

        return $respuesta;
    }

    public function costeDelDerivado($generado, $costeGenerado, $cantidad, $costeProveedor)
    {
        // @ Objetivo
        // El coste de partida de un derivado que entra en sus recetas: el que le dio el escandallo
        // mientras no entra más de lo generado; con más, la media ponderada entre lo generado, a ese
        // coste, y lo de más, al coste de proveedor de su ficha. No consulta la base.
        // @ Devolvemos
        //      (float) el coste por unidad, a cuatro decimales; null si hace falta el de proveedor y
        //      no se tiene.
        if ($cantidad <= $generado + 0.0000001) {
            return round($costeGenerado, 4);
        }
        if ($costeProveedor === null) {
            return null;
        }

        return round(($generado * $costeGenerado + ($cantidad - $generado) * $costeProveedor) / $cantidad, 4);
    }

    public function repartoDelDerivado($escritas, $generado, $disponible, $derivado)
    {
        // @ Objetivo
        // Lo que entra en cada receta de un derivado: lo escrito; la primera vacía toma lo generado
        // menos lo escrito en las demás, y las otras vacías no entran. La suma no pasa de lo
        // disponible: lo generado más lo del periodo. No consulta la base.
        // @ Parametros
        //      $escritas -> la cantidad escrita de cada receta, o null.
        //      $generado, $disponible -> del derivado.
        //      $derivado -> su nombre (articulo) y su unidad.
        // @ Devolvemos
        //      ['datos'] con la cantidad de cada receta; o ['error'].
        $suma = 0.0;
        foreach ($escritas as $escrita) {
            if ($escrita !== null) {
                $suma += $escrita;
            }
        }
        $cantidades = array();
        $primeraVacia = true;
        foreach ($escritas as $escrita) {
            if ($escrita !== null) {
                $cantidades[] = (float) $escrita;
            } elseif ($primeraVacia) {
                $cantidades[] = max(0.0, round($generado - $suma, 3));
                $primeraVacia = false;
            } else {
                $cantidades[] = 0.0;
            }
        }
        $total = array_sum($cantidades);
        if ($total > $disponible + 0.0000001) {
            return array('error' => $this->montarAdvertencia('warning', 'Lo que entra en las recetas de «' . $derivado['articulo'] . '» (' . $this->numeroLegible($total) . ' '
                . $derivado['unidad'] . ') pasa de lo disponible (' . $this->numeroLegible($disponible) . ' ' . $derivado['unidad']
                . ': lo que genera el árbol más lo del periodo): baja la cantidad de alguna, o déjala vacía para que tome lo generado.'));
        }

        return array('datos' => $cantidades);
    }

    public function repartoEntreEntradas($cantidad, $quedan, $unidad)
    {
        // @ Objetivo
        // Lo que le toca a cada entrada de una cantidad del mes: en proporción a lo que queda por despiezar
        // de ella, a tres decimales o, en unidades, hacia abajo; la última de la que queda algo lleva lo que
        // falta para sumar la cantidad. A la que no le queda más que el resto del redondeo no le toca nada.
        // No consulta la base.
        // @ Devolvemos
        //      (array) la parte de cada entrada, en el orden en que llegan.
        foreach ($quedan as $posicion => $queda) {
            if ($queda <= self::RESTO_DE_REDONDEO) {
                $quedan[$posicion] = 0.0;
            }
        }
        $total = array_sum($quedan);
        $ultima = count($quedan) - 1;
        foreach ($quedan as $posicion => $queda) {
            if ($queda > 0) {
                $ultima = $posicion;
            }
        }
        $partes = array();
        $repartido = 0.0;
        foreach ($quedan as $posicion => $queda) {
            if ($posicion === $ultima) {
                $parte = round($cantidad - $repartido, 3);
            } elseif ($total <= 0) {
                $parte = 0.0;
            } elseif ($unidad === 'ud') {
                $parte = floor($cantidad * $queda / $total + 0.000001);
            } else {
                $parte = round($cantidad * $queda / $total, 3);
            }
            $partes[] = (float) $parte;
            $repartido += $parte;
        }

        return $partes;
    }

    public function entradasDelPeriodo($idArticulo, $desde, $hasta, $idProveedorTraspaso)
    {
        // @ Objetivo
        // Los albaranes de entrada de un producto en el periodo: los de proveedor con alguna línea
        // activa suya en positivo, en los estados que cuentan para lo disponible —también uno que
        // compras ha reabierto, con su temporal—, sin los del proveedor de traspaso del primer y el
        // último día.
        // @ Devolvemos
        //      ['datos'] con, por albarán, numero, fecha y lo que trajo, por fecha; o ['error'].
        $sql = 'SELECT c.Numalbpro AS numero, DATE(c.Fecha) AS fecha, SUM(l.nunidades) AS trajo FROM albprolinea l'
            . ' JOIN albprot c ON c.id = l.idalbpro'
            . " WHERE l.idArticulo = ? AND l.estadoLinea = 'Activo' AND l.nunidades > 0"
            . " AND (c.estado IN ('Guardado', 'Facturado', 'Exportado', 'Importado')"
            . " OR (c.estado = 'Sin Guardar' AND EXISTS (SELECT 1 FROM albproltemporales t WHERE t.Numalbpro = c.id)))"
            . ' AND DATE(c.Fecha) BETWEEN ? AND ? AND NOT (c.idProveedor = ? AND DATE(c.Fecha) IN (?, ?))'
            . ' GROUP BY c.id, c.Numalbpro, c.Fecha ORDER BY c.Fecha, c.id';
        $leidas = $this->consultaPreparada($sql, array((int) $idArticulo, $desde, $hasta, (int) $idProveedorTraspaso, $desde, $hasta));
        if (isset($leidas['error'])) {
            return $leidas;
        }
        $entradas = array();
        foreach ($leidas['datos'] as $fila) {
            $entradas[] = array('numero' => (int) $fila['numero'], 'fecha' => $fila['fecha'], 'trajo' => round((float) $fila['trajo'], 3));
        }

        return array('datos' => $entradas);
    }

    public function albaranesPorEntradas($peticion, $consultaDeExistencias)
    {
        // @ Objetivo
        // Las líneas de un albarán por cada entrada del mes que no está citada: lo que entra en cada
        // receta del mes se reparte entre ellas con repartoEntreEntradas(), y cada entrada se calcula
        // como un mes con esas cantidades, con su cita en el detalle de cada línea. Si alguna receta toma lo
        // vendido o todo lo disponible, que ya son del mes entero, cada entrada lleva su parte escrita y no se
        // vuelven a calcular; lo que no cabe en una, o no pasa del resto del redondeo, pasa a la siguiente.
        // Se calculan todas antes de devolver nada: si una no se puede, no se devuelve ninguna.
        // @ Devolvemos
        //      la respuesta de calcular() del mes, con ['datos']['porEntrada']: por entrada, numero,
        //      fecha y lineas.
        $mes = $this->calcular($peticion, $consultaDeExistencias);
        if ($mes['ok'] !== true) {
            return $mes;
        }
        $restantes = array();
        foreach ($mes['datos']['entradas'] as $entrada) {
            if (!$entrada['citada']) {
                $restantes[] = $entrada;
            }
        }
        $quedan = array();
        foreach ($restantes as $entrada) {
            $quedan[] = $mes['datos']['quedan'][$entrada['numero']];
        }
        $delMes = isset($peticion['cantidades']) && $peticion['cantidades'] === 'vendido';
        $elegida = $mes['datos']['recetas'][0]['numRelacion'];
        // Las partes de cada receta: la elegida y cada añadida, por su número.
        $partes = array();
        $pendiente = array();
        $vacias = array();
        foreach ($mes['datos']['recetas'] as $receta) {
            $partes[$receta['numRelacion']] = $this->repartoEntreEntradas($receta['cantidad'], $quedan, $receta['unidad']);
            $pendiente[$receta['numRelacion']] = 0.0;
        }
        $anadidas = array();
        if (is_array($peticion['hermanas'])) {
            $anadidas = $peticion['hermanas'];
        }
        foreach ($anadidas as $anadida) {
            if (isset($anadida['toma']) && in_array($anadida['toma'], array('disponible', 'vendido'), true)) {
                $delMes = true;
            }
        }
        foreach ($mes['datos']['recetas'] as $receta) {
            foreach ($anadidas as $anadida) {
                // Una receta de un derivado que iba vacía sigue vacía: toma lo que genera cada entrada.
                if (!$delMes && (string) $anadida['numRelacion'] === (string) $receta['numRelacion'] && $receta['deDerivado'] !== null
                    && (!isset($anadida['cantidad']) || trim((string) $anadida['cantidad']) === '')) {
                    $vacias[$receta['numRelacion']] = true;
                }
            }
        }
        // Lo que el mes usa de lo que sobró del anterior, que se gasta entre todas las entradas.
        $loQueSobro = array_column($mes['datos']['derivados'], 'deLoQueSobro', 'idArticulo');
        $porEntrada = array();
        foreach ($restantes as $posicion => $entrada) {
            $suya = $peticion;
            $suya['porEntradas'] = '';
            $suya['loQueSobro'] = $loQueSobro;
            $suya['citaDeLaEntrada'] = ' · ENT ' . $entrada['numero'];
            // De una entrada que se vendió entera no hay nada que preparar.
            if (array_sum(array_column($partes, $posicion)) <= 0) {
                continue;
            }
            $suyas = array();
            $deAntes = array();
            foreach ($partes as $numero => $parte) {
                $suyas[$numero] = round($parte[$posicion] + $pendiente[$numero], 3);
                $deAntes[$numero] = $pendiente[$numero];
                $pendiente[$numero] = 0.0;
            }
            // Si una espera, esperan también las casi iguales: la de encima daría una pieza que nadie gasta.
            $hasta = self::RESTO_DE_REDONDEO;
            foreach ($suyas as $cantidad) {
                if ($cantidad > 0 && $cantidad <= self::RESTO_DE_REDONDEO && $posicion < count($restantes) - 1) {
                    $hasta = 2 * self::RESTO_DE_REDONDEO;
                }
            }
            foreach ($partes as $numero => $parte) {
                // La elegida, sin lo vendido, no puede ir a cero.
                if ($suyas[$numero] <= $hasta && ($delMes || $numero !== $elegida)) {
                    $pendiente[$numero] = $suyas[$numero];
                    $suyas[$numero] = 0.0;
                }
            }
            // Si todo espera a la siguiente, de esta no se prepara nada.
            if (array_sum($suyas) <= 0) {
                continue;
            }
            if ($delMes) {
                $suya['cantidades'] = 'escritas';
            }
            $suya['deAntes'] = $deAntes;
            $suya['cantidad'] = (string) $suyas[$elegida];
            $suya['hermanas'] = array();
            foreach ($anadidas as $anadida) {
                $numero = $anadida['numRelacion'];
                $anadida['cantidad'] = '';
                if (!isset($vacias[$numero]) && isset($suyas[$numero]) && $suyas[$numero] > 0) {
                    $anadida['cantidad'] = (string) $suyas[$numero];
                }
                $suya['hermanas'][] = $anadida;
            }
            $calculo = $this->calcular($suya, $consultaDeExistencias);
            if ($calculo['ok'] !== true) {
                $avisos = array($this->montarAdvertencia('warning', 'No se puede preparar el albarán de la entrada ' . $entrada['numero'] . ' del '
                    . $this->fechaLegible($entrada['fecha']) . ': no se prepara ninguno.'));
                return array('ok' => false, 'datos' => $mes['datos'], 'avisos' => array_merge($avisos, $calculo['avisos']));
            }
            foreach ($calculo['datos']['recetas'] as $receta) {
                $numero = $receta['numRelacion'];
                if (!isset($vacias[$numero]) && $suyas[$numero] > 0) {
                    $pendiente[$numero] = max(0.0, round($suyas[$numero] - $receta['cantidad'], 3));
                }
            }
            foreach ($calculo['datos']['derivados'] as $derivado) {
                $loQueSobro[$derivado['idArticulo']] = round($loQueSobro[$derivado['idArticulo']] - $derivado['deLoQueSobro'], 3);
            }
            $porEntrada[] = array('numero' => $entrada['numero'], 'fecha' => $entrada['fecha'], 'lineas' => $calculo['datos']['lineas']);
        }
        $mes['datos']['porEntrada'] = $porEntrada;

        return $mes;
    }

    public function precioEscrito($texto)
    {
        // @ Objetivo
        // Leer un precio de mercado escrito a mano, con coma o con punto decimal.
        // @ Devolvemos
        //      ['datos'] con el precio, o null si no se escribió; o ['error'].
        $limpio = str_replace(',', '.', trim((string) $texto));
        $respuesta = array('datos' => null);
        if ($limpio !== '') {
            if (preg_match('/^[0-9]+(\.[0-9]+)?$/', $limpio) === 1) {
                $respuesta = array('datos' => (float) $limpio);
            } else {
                $respuesta = array('error' => $this->montarAdvertencia('warning', 'El precio de mercado «' . $texto
                    . '» no es un número: escríbelo con cifras, 0 o mayor, con coma decimal.'));
            }
        }

        return $respuesta;
    }

    public function cantidadEscrita($texto, $unidad)
    {
        // @ Objetivo
        // Leer la cantidad que entra en la receta, escrita a mano con coma o con punto decimal: un
        // número mayor que 0 con hasta tres decimales, o entero si el despiece va por unidades.
        // @ Devolvemos
        //      ['datos'] con la cantidad, o null si no se escribió; o ['error'].
        $limpio = str_replace(',', '.', trim((string) $texto));
        $respuesta = array('datos' => null);
        if ($limpio !== '') {
            $patron = '/^[0-9]+(\.[0-9]{1,3})?$/';
            $como = 'con hasta tres decimales';
            if ($unidad === 'ud') {
                $patron = '/^[0-9]+$/';
                $como = 'sin decimales, porque el despiece va por unidades';
            }
            if (preg_match($patron, $limpio) === 1 && (float) $limpio > 0) {
                $respuesta = array('datos' => (float) $limpio);
            } else {
                $respuesta = array('error' => $this->montarAdvertencia('warning', 'La cantidad «' . $texto
                    . '» no vale: escríbela con cifras, mayor que 0 y ' . $como . '.'));
            }
        }

        return $respuesta;
    }

    public function escandallo($version, $cantidad, $costeDePartida, $escritos, $medias, $ajustePeso, $ajusteValor, $paraElAlbaran = true)
    {
        // @ Objetivo
        // La regla de la forma 1:N: cuánto sale de cada pieza y a qué coste. Se reparte el coste
        // de lo despiezado por valor de mercado, por precio y escasez, por kilos o entre dos de
        // ellos, según el ajuste; la diferencia entre lo que entra y lo que sale queda como merma del
        // producto despiezado y no se carga a las piezas. No consulta la base.
        // @ Parametros
        //      $version -> la versión que regía, con sus líneas.
        //      $cantidad -> lo que hay que despiezar.
        //      $costeDePartida -> el coste por unidad del producto despiezado.
        //      $escritos -> precios de mercado escritos a mano, por idArticulo.
        //      $medias -> la media de los proveedores de cada pieza, por idArticulo, o null.
        //      $ajustePeso, $ajusteValor -> entre 0 y 2, y suman 2. Con 0 y 2 se reparte por valor de
        //                   mercado; con 1 y 1, por precio y escasez; con 2 y 0, por kilos.
        //      $paraElAlbaran -> si los costes se cuadran para que el albarán quede en 0,00 €; false
        //                   para ver una receta, que no tiene albarán.
        // @ Devolvemos
        //      ['datos'] con la entrada, las piezas, lo despiezado, la merma y el coste
        //      repartido, y ['avisos']; o ['error'].
        $respuesta = array();
        $entrada = null;
        $salidas = array();
        foreach ($version['lineas'] as $linea) {
            if (!isset($linea['estado']) || $linea['estado'] === 'Activo') {
                if ($linea['sentido'] === 'entrada') {
                    $entrada = $linea;
                } else {
                    $salidas[] = $linea;
                }
            }
        }

        $sumaDeSalidas = 0.0;
        foreach ($salidas as $salida) {
            $sumaDeSalidas += (float) $salida['cantidad'];
        }

        if (!is_numeric($ajustePeso) || !is_numeric($ajusteValor)
            || $ajustePeso < self::AJUSTE_MINIMO || $ajustePeso > self::AJUSTE_MAXIMO
            || $ajusteValor < self::AJUSTE_MINIMO || $ajusteValor > self::AJUSTE_MAXIMO
            || abs($ajustePeso + $ajusteValor - 2) > 0.000001) {
            $respuesta['error'] = $this->montarAdvertencia('warning', 'El ajuste del reparto va de 0 a 2 en cada parte, y las dos suman 2: corrige el ajuste.');
        } elseif ($entrada === null || count($salidas) === 0) {
            $respuesta['error'] = $this->montarAdvertencia('warning', 'La relación no tiene un producto que entra y piezas que salen: revísala en «Productos relacionados».');
        } elseif ($this->unidadComun($version['lineas']) === '') {
            $respuesta['error'] = $this->montarAdvertencia('warning', 'Tiene líneas en kg y en ud: solo se aplica si todas están en la misma unidad.');
        } elseif ($sumaDeSalidas > (float) $entrada['cantidad'] + 0.000001) {
            $respuesta['error'] = $this->montarAdvertencia('warning', 'La salida pesa más que la entrada (' . $this->numeroLegible($sumaDeSalidas)
                . ' frente a ' . $this->numeroLegible((float) $entrada['cantidad']) . '): revisa las cantidades del despiece en «Productos relacionados».');
        }

        $piezas = array();
        $faltan = array();
        if (!isset($respuesta['error'])) {
            foreach ($salidas as $salida) {
                $sale = $cantidad * (float) $salida['cantidad'] / (float) $entrada['cantidad'];
                if ($salida['unidad'] === 'ud') {
                    $sale = floor($sale + 0.000001);
                } else {
                    $sale = round($sale, 3);
                }
                $idArticulo = (int) $salida['idArticulo'];
                $precio = $this->precioEscrito('');
                if (isset($escritos[$idArticulo])) {
                    $precio = $this->precioEscrito($escritos[$idArticulo]);
                }
                if (isset($precio['error'])) {
                    $respuesta['error'] = $precio['error'];
                } elseif ($precio['datos'] !== null) {
                    $piezas[] = array('idArticulo' => $idArticulo, 'articulo' => $salida['articulo'], 'cantidad' => (float) $sale, 'unidad' => $salida['unidad'], 'precio' => $precio['datos'], 'origenPrecio' => 'escrito');
                } elseif (isset($medias[$idArticulo]) && $medias[$idArticulo] !== null) {
                    $piezas[] = array('idArticulo' => $idArticulo, 'articulo' => $salida['articulo'], 'cantidad' => (float) $sale, 'unidad' => $salida['unidad'], 'precio' => (float) $medias[$idArticulo], 'origenPrecio' => 'media');
                } elseif ($ajusteValor == 0) {
                    // Todo por peso: el precio de mercado no se usa y no hace falta escribirlo.
                    $piezas[] = array('idArticulo' => $idArticulo, 'articulo' => $salida['articulo'], 'cantidad' => (float) $sale, 'unidad' => $salida['unidad'], 'precio' => 0.0, 'origenPrecio' => 'sinUso');
                } else {
                    // Sin precio: la pieza sigue en el escandallo, con el precio vacío, para escribirlo.
                    $piezas[] = array('idArticulo' => $idArticulo, 'articulo' => $salida['articulo'], 'cantidad' => (float) $sale, 'unidad' => $salida['unidad'], 'precio' => null, 'origenPrecio' => 'falta');
                    $faltan[] = '«' . $salida['articulo'] . '»';
                }
            }
            if (!isset($respuesta['error']) && count($faltan) > 0) {
                $respuesta['error'] = $this->montarAdvertencia('warning', 'Falta el precio de mercado de ' . implode(', ', $faltan)
                    . ': no tiene proveedores con coste. Escríbelo en su línea y vuelve a calcular.');
                $respuesta['piezasSinPrecio'] = $piezas;
            }
        }

        if (!isset($respuesta['error'])) {
            $despiezado = 0.0;
            $valor = 0.0;
            foreach ($piezas as $pieza) {
                $despiezado += $pieza['cantidad'];
                $valor += $pieza['cantidad'] * $pieza['precio'];
            }
            $despiezado = round($despiezado, 3);
            if ($despiezado <= 0) {
                $respuesta['error'] = $this->montarAdvertencia('warning', 'No sale ninguna pieza entera de lo que hay que despiezar: elige un periodo más largo.');
            }
        }

        if (!isset($respuesta['error'])) {
            $costeUnidadDePartida = round((float) $costeDePartida, 4);
            $coste = $despiezado * $costeUnidadDePartida;
            // Con todo por kilos el valor no cuenta; si no hay ningún precio mayor que 0, tampoco.
            $soloPeso = $ajusteValor > 0 && $valor <= 0;
            $cuotas = $this->cuotasPorKilos($piezas);
            if ($ajusteValor > 0 && !$soloPeso) {
                $cuotas = $this->cuotasDelAjuste($piezas, $cuotas, $coste, $ajustePeso);
            }
            foreach ($piezas as $posicion => $pieza) {
                $piezas[$posicion]['costeUnidad'] = 0.0;
                if ($pieza['cantidad'] > 0) {
                    $piezas[$posicion]['costeUnidad'] = round($coste * $cuotas[$posicion] / $pieza['cantidad'], 4);
                }
            }
            $quedan = 0;
            if ($paraElAlbaran) {
                $cuadre = $this->cuadrarEnCentimos($piezas, $this->centimosDeLaLinea($despiezado, $costeUnidadDePartida));
                $piezas = $cuadre['piezas'];
                $quedan = $cuadre['quedan'];
            }
            foreach ($piezas as $posicion => $pieza) {
                $piezas[$posicion]['coste'] = round($pieza['cantidad'] * $pieza['costeUnidad'], 4);
            }

            $avisos = array();
            $sinCoste = array();
            foreach ($piezas as $pieza) {
                if ($pieza['costeUnidad'] == 0 && $pieza['cantidad'] > 0) {
                    $sinCoste[] = '«' . $pieza['articulo'] . '»';
                }
            }
            if (count($sinCoste) > 0) {
                $avisos[] = $this->montarAdvertencia('info', 'Con este ajuste no reciben coste y salen a 0 €: ' . implode(', ', $sinCoste)
                    . '. Su precio de mercado es 0, y solo reciben coste más cerca de «Por kilos».');
            }
            if ($soloPeso) {
                $avisos[] = $this->montarAdvertencia('info', 'Ninguna pieza tiene precio de mercado mayor que 0: el coste se reparte solo por peso.');
            }
            if ($quedan !== 0) {
                $avisos[] = $this->montarAdvertencia('warning', 'Con esta cantidad el albarán no queda en 0,00 €: quedan ' . number_format(abs($quedan) / 100, 2, ',', '')
                    . ' €. Aplícala en dos veces.');
            }
            $respuesta = array(
                'datos' => array(
                    'entrada' => array('idArticulo' => (int) $entrada['idArticulo'], 'articulo' => $entrada['articulo'], 'cantidad' => $despiezado, 'unidad' => $entrada['unidad'], 'costeUnidad' => $costeUnidadDePartida),
                    'piezas' => $piezas,
                    'cantidadADespiezar' => round((float) $cantidad, 3),
                    'despiezado' => $despiezado,
                    'merma' => round($cantidad - $despiezado, 3),
                    'coste' => round($coste, 4),
                    'soloPeso' => $soloPeso,
                ),
                'avisos' => $avisos,
            );
        }

        return $respuesta;
    }

    private function cuotasPorKilos($piezas)
    {
        // @ Objetivo
        // La parte del coste de cada pieza repartiendo por kilos: el mismo coste por unidad para todas.
        // @ Devolvemos
        //      (array) las partes, que suman 1.
        $cuotas = array();
        $suma = array_sum(array_column($piezas, 'cantidad'));
        foreach ($piezas as $posicion => $pieza) {
            $cuotas[$posicion] = $pieza['cantidad'] / $suma;
        }

        return $cuotas;
    }

    private function cuotasPorPrecio($piezas, $exponente)
    {
        // @ Objetivo
        // La parte del coste de cada pieza según su precio de mercado y sus kilos, elevados al exponente.
        // Con 1 es el reparto por valor de mercado; cuanto menor, más carga la pieza de la que sale menos.
        // @ Parametros
        //      $piezas -> alguna con precio y cantidad mayores que 0.
        //      $exponente -> entre 0 y 1.
        // @ Devolvemos
        //      (array) las partes, que suman 1.
        $cuotas = array();
        foreach ($piezas as $posicion => $pieza) {
            $cuotas[$posicion] = 0.0;
            if ($pieza['cantidad'] > 0) {
                $cuotas[$posicion] = pow($pieza['cantidad'], $exponente) * $pieza['precio'];
            }
        }
        $suma = array_sum($cuotas);
        foreach ($cuotas as $posicion => $cuota) {
            $cuotas[$posicion] = $cuota / $suma;
        }

        return $cuotas;
    }

    private function exponenteDeEscasez($piezas, $coste)
    {
        // @ Objetivo
        // Cuánta escasez cabe en este despiece: el menor exponente con el que ninguna pieza cuesta más que
        // su precio de mercado. Basta mirar la que tiene menos cantidad, que es la primera que llega.
        // @ Devolvemos
        //      (float) entre 0 y 1; 1, el reparto por valor, si con él ya cuestan más que su precio.
        $ligera = null;
        foreach ($piezas as $posicion => $pieza) {
            if ($pieza['cantidad'] > 0 && $pieza['precio'] > 0 && ($ligera === null || $pieza['cantidad'] < $piezas[$ligera]['cantidad'])) {
                $ligera = $posicion;
            }
        }
        $tope = $piezas[$ligera]['cantidad'] * $piezas[$ligera]['precio'];
        $exponente = 1.0;
        if ($coste * $this->cuotasPorPrecio($piezas, 1)[$ligera] < $tope) {
            $exponente = 0.0;
            if ($coste * $this->cuotasPorPrecio($piezas, 0)[$ligera] > $tope) {
                // Con $pasa la pieza supera su precio y con $exponente no: se parte el intervalo por la mitad.
                $pasa = 0.0;
                $exponente = 1.0;
                for ($vuelta = 0; $vuelta < 30; $vuelta++) {
                    $medio = ($pasa + $exponente) / 2;
                    if ($coste * $this->cuotasPorPrecio($piezas, $medio)[$ligera] > $tope) {
                        $pasa = $medio;
                    } else {
                        $exponente = $medio;
                    }
                }
            }
        }

        return $exponente;
    }

    private function cuotasDelAjuste($piezas, $porKilos, $coste, $ajustePeso)
    {
        // @ Objetivo
        // La parte del coste de cada pieza según el punto del ajuste: 0, por valor de mercado; 1, precio y
        // escasez, a mitad de camino entre el valor y la escasez que cabe; 2, por kilos. Entre dos puntos, su mezcla.
        // @ Parametros
        //      $porKilos -> las partes de cuotasPorKilos().
        //      $coste -> el de todo lo despiezado.
        // @ Devolvemos
        //      (array) las partes, que suman 1.
        $cuotas = array();
        $porValor = $this->cuotasPorPrecio($piezas, 1);
        $porEscasez = $this->cuotasPorPrecio($piezas, $this->exponenteDeEscasez($piezas, $coste));
        foreach ($porValor as $posicion => $valor) {
            $centro = ($valor + $porEscasez[$posicion]) / 2;
            if ($ajustePeso <= 1) {
                $cuotas[$posicion] = (1 - $ajustePeso) * $valor + $ajustePeso * $centro;
            } else {
                $cuotas[$posicion] = (2 - $ajustePeso) * $centro + ($ajustePeso - 1) * $porKilos[$posicion];
            }
        }

        return $cuotas;
    }

    private function centimosDeLaLinea($cantidad, $coste)
    {
        // @ Objetivo
        // El importe de una línea en céntimos, redondeado como lo hace ClaseCompras::recalculoTotales().
        return (int) round(round(round($cantidad * $coste, 8), 2) * 100);
    }

    private function cuadrarEnCentimos($piezas, $objetivo)
    {
        // @ Objetivo
        // Que los importes de las piezas, redondeados línea a línea como en compras, sumen el de la entrada:
        // se cambia el coste de una pieza o, si ninguna puede sola, el de dos. Una pieza a 0 € no se mueve.
        // @ Parametros
        //      $objetivo -> (int) el importe de la entrada, en céntimos.
        // @ Devolvemos
        //      (array) piezas, y quedan: los céntimos que no se han podido cuadrar.
        $quedan = $objetivo;
        $candidatas = array();
        foreach ($piezas as $posicion => $pieza) {
            $quedan -= $this->centimosDeLaLinea($pieza['cantidad'], $pieza['costeUnidad']);
            if ($pieza['costeUnidad'] > 0) {
                $candidatas[] = $posicion;
            }
        }
        if ($quedan !== 0) {
            $una = $this->piezaQueAbsorbe($piezas, $candidatas, $quedan);
            $cambios = array();
            if ($una !== null) {
                $cambios[$una['posicion']] = $una['coste'];
            } else {
                $cambios = $this->dosQueAbsorben($piezas, $candidatas, $quedan);
            }
            foreach ($cambios as $posicion => $costeUnidad) {
                $piezas[$posicion]['costeUnidad'] = $costeUnidad;
                $quedan = 0;
            }
        }

        return array('piezas' => $piezas, 'quedan' => $quedan);
    }

    private function piezaQueAbsorbe($piezas, $candidatas, $centimos)
    {
        // @ Objetivo
        // La pieza que, sola, puede cambiar su importe en esos céntimos cambiando menos su coste por unidad.
        // @ Parametros
        //      $candidatas -> (array) las posiciones que se pueden mover.
        // @ Devolvemos
        //      (array) posicion, coste, el nuevo, y cambio, en diezmilésimas; null si ninguna puede.
        $respuesta = null;
        foreach ($candidatas as $posicion) {
            $pieza = $piezas[$posicion];
            $importe = $this->centimosDeLaLinea($pieza['cantidad'], $pieza['costeUnidad']) + $centimos;
            $coste = round($importe / 100 / $pieza['cantidad'], 4);
            $cambio = (int) round(abs($coste - $pieza['costeUnidad']) * 10000);
            // Con muchos kilos, el coste a 4 decimales puede no dar ese importe.
            if ($coste > 0 && $this->centimosDeLaLinea($pieza['cantidad'], $coste) === $importe
                && ($respuesta === null || $cambio < $respuesta['cambio'])) {
                $respuesta = array('posicion' => $posicion, 'coste' => $coste, 'cambio' => $cambio);
            }
        }

        return $respuesta;
    }

    private function dosQueAbsorben($piezas, $candidatas, $centimos)
    {
        // @ Objetivo
        // Las dos piezas que, juntas, cambian su importe en esos céntimos cambiando menos su coste: se mueve
        // una poco a poco, hasta CAMBIO_MAXIMO, y se busca otra que absorba lo que falta.
        // @ Devolvemos
        //      (array) los dos costes nuevos, por posición; vacío si no hay ninguna pareja.
        $respuesta = array();
        $menor = null;
        for ($paso = 1; $paso <= self::CAMBIO_MAXIMO && ($menor === null || $paso < $menor); $paso++) {
            foreach ($candidatas as $posicion) {
                $pieza = $piezas[$posicion];
                foreach (array($paso, -$paso) as $diezmilesimas) {
                    $coste = round($pieza['costeUnidad'] + $diezmilesimas / 10000, 4);
                    if ($coste > 0) {
                        $absorbe = $this->centimosDeLaLinea($pieza['cantidad'], $coste) - $this->centimosDeLaLinea($pieza['cantidad'], $pieza['costeUnidad']);
                        $otra = $this->piezaQueAbsorbe($piezas, array_diff($candidatas, array($posicion)), $centimos - $absorbe);
                        if ($otra !== null && ($menor === null || max($paso, $otra['cambio']) < $menor)) {
                            $menor = max($paso, $otra['cambio']);
                            $respuesta = array($posicion => $coste, $otra['posicion'] => $otra['coste']);
                        }
                    }
                }
            }
        }

        return $respuesta;
    }

    private function conPvpYFecha($escandallo, $fechas)
    {
        // @ Objetivo
        // Añadir a cada pieza, ya repartido el coste, su PVP y la fecha de su precio de mercado, con lo que
        // la pantalla señala. No cambian ningún coste.
        // @ Parametros
        //      $escandallo -> lo que devuelve escandallo().
        //      $fechas -> las de preciosDeMercado().
        // @ Devolvemos
        //      lo mismo que recibe, con pvp, pvpBajo, fechaPrecio y precioAntiguo en cada pieza; o ['error'].
        $respuesta = $escandallo;
        $piezas = array();
        if (isset($escandallo['datos'])) {
            $piezas = $escandallo['datos']['piezas'];
        } elseif (isset($escandallo['piezasSinPrecio'])) {
            $piezas = $escandallo['piezasSinPrecio'];
        }
        if (count($piezas) > 0) {
            $pvps = $this->pvpSinIva(array_column($piezas, 'idArticulo'));
            if (isset($pvps['error'])) {
                $respuesta = $pvps;
            } else {
                foreach ($piezas as $posicion => $pieza) {
                    $pvp = $pvps['datos'][$pieza['idArticulo']];
                    $fecha = null;
                    // Un precio escrito a mano no tiene fecha.
                    if ($pieza['origenPrecio'] === 'media') {
                        $fecha = $fechas[$pieza['idArticulo']];
                    }
                    $piezas[$posicion]['pvp'] = $pvp;
                    $piezas[$posicion]['pvpBajo'] = $pvp !== null && isset($pieza['costeUnidad']) && $pvp < $pieza['costeUnidad'];
                    $piezas[$posicion]['fechaPrecio'] = $fecha === null ? null : $fecha['texto'];
                    $piezas[$posicion]['precioAntiguo'] = $fecha !== null && $fecha['antiguo'];
                }
                if (isset($escandallo['datos'])) {
                    $respuesta['datos']['piezas'] = $piezas;
                } else {
                    $respuesta['piezasSinPrecio'] = $piezas;
                }
            }
        }

        return $respuesta;
    }

    public function escandalloDeLaReceta($lineas, $ajustePeso, $prueba = null)
    {
        // @ Objetivo
        // Lo que da el ajuste de una relación con los precios de hoy, para verlo mientras se elige:
        // las mismas reglas que al aplicarla, sin periodo. No escribe nada.
        // @ Parametros
        //      $lineas -> (array) las líneas de la relación, con el nombre de cada artículo.
        //      $ajustePeso -> el ajuste de peso, entre 0 y 2; vacío, 1.
        //      $prueba -> (array) para probar otros: precios (por idArticulo) y coste del producto que entra,
        //                   como se escribieron; vacíos, los de hoy. Null, sin probar.
        // @ Devolvemos
        //      lo que devuelve escandallo(), o ['error'] con lo que falta para calcularlo; y, con las
        //      líneas completas, ['reales'] con el coste y los precios de hoy, null el que falta.
        $entrada = null;
        $salidas = array();
        $completas = true;
        foreach ($lineas as $linea) {
            if (!is_numeric($linea['cantidad']) || $linea['cantidad'] <= 0) {
                $completas = false;
            }
            if ($linea['sentido'] === 'entrada') {
                $entrada = $linea;
            } else {
                $salidas[] = (int) $linea['idArticulo'];
            }
        }
        if ($entrada === null || count($salidas) === 0 || !$completas) {
            $respuesta = array('error' => $this->montarAdvertencia('info', 'El coste de cada pieza sale con un producto que entra, las piezas que salen y todas sus cantidades.'));
        } else {
            $respuesta = $this->preciosDeMercado($salidas);
            if (!isset($respuesta['error'])) {
                $respuesta = $this->escandalloConEsosPrecios($lineas, $entrada, $respuesta, $ajustePeso, $prueba);
            }
        }

        return $respuesta;
    }

    private function escandalloConEsosPrecios($lineas, $entrada, $precios, $ajustePeso, $prueba)
    {
        // @ Objetivo
        // El escandallo de una relación completa, con los precios de hoy o con los que se prueban.
        // @ Parametros
        //      $entrada -> la línea del producto que entra.
        //      $precios -> los de hoy, con sus fechas, de preciosDeMercado().
        //      $lineas, $ajustePeso y $prueba -> como en escandalloDeLaReceta().
        // @ Devolvemos
        //      lo mismo que escandalloDeLaReceta(), siempre con ['reales'].
        $partida = $this->costeDePartida($entrada['idArticulo']);
        $coste = isset($partida['error']) ? null : $partida['datos']['coste'];
        $reales = array('coste' => $coste, 'precios' => $precios['datos']);
        $escritos = array();
        $aviso = null;
        if ($prueba !== null) {
            $escritos = $prueba['precios'];
            $costeEscrito = $this->precioEscrito($prueba['coste']);
            if (isset($costeEscrito['error']) || $costeEscrito['datos'] === 0.0) {
                $aviso = $this->montarAdvertencia('warning', 'El coste «' . $prueba['coste'] . '» no es un número mayor que 0: escríbelo con cifras, con coma decimal.');
            } elseif ($costeEscrito['datos'] !== null) {
                $coste = $costeEscrito['datos'];
            }
        }
        if ($aviso === null && $coste === null) {
            $aviso = $partida['error'];
        }
        if ($aviso !== null) {
            $respuesta = array('error' => $aviso);
        } else {
            if (trim((string) $ajustePeso) === '') {
                $ajustePeso = 1;
            }
            $ajusteValor = is_numeric($ajustePeso) ? 2 - $ajustePeso : '';
            // Mil veces la cantidad que entra: así el redondeo a gramos o a unidades enteras no mueve el coste.
            $respuesta = $this->escandallo(array('lineas' => $lineas), 1000 * (float) $entrada['cantidad'], $coste, $escritos, $precios['datos'], $ajustePeso, $ajusteValor, false);
            $respuesta = $this->conPvpYFecha($respuesta, $precios['fechas']);
            if (isset($respuesta['piezasSinPrecio'])) {
                $faltan = array();
                foreach ($respuesta['piezasSinPrecio'] as $pieza) {
                    if ($pieza['precio'] === null) {
                        $faltan[] = '«' . $pieza['articulo'] . '»';
                    }
                }
                $respuesta = array('error' => $this->montarAdvertencia('warning', 'Falta el precio de mercado de ' . implode(', ', $faltan)
                    . ': ponle un proveedor con su coste en la ficha del producto.'));
            }
        }
        $respuesta['reales'] = $reales;

        return $respuesta;
    }

    public function lineasDelAlbaran($escandallo, $articulos, $documento, $etiqueta = '')
    {
        // @ Objetivo
        // Las líneas del albarán con la forma de las de compras: la entrada por lo despiezado a
        // su coste de partida, y cada pieza a su coste, con el signo de su sentido en el
        // documento. Sin coste anterior: el guardado de compras no reescribe así el coste de
        // ningún proveedor.
        // @ Parametros
        //      $escandallo -> los datos de escandallo().
        //      $articulos -> nombre, referencia, código de barras e IVA, por idArticulo.
        //      $documento -> DOCUMENTO_PROVEEDOR o DOCUMENTO_CLIENTE.
        //      $etiqueta -> texto que se añade al detalle de cada línea, con la relación y la
        //                   versión aplicadas; el nombre se recorta para que todo quepa en 100.
        // @ Devolvemos
        //      (array) las líneas, numeradas desde 1.
        $lineas = array();
        $entrada = $escandallo['entrada'];
        $lineas[] = $this->lineaDeCompras($entrada['idArticulo'], $this->signo('entrada', $documento) * $entrada['cantidad'], $entrada['costeUnidad'], $articulos, 1, $etiqueta);
        foreach ($escandallo['piezas'] as $pieza) {
            $lineas[] = $this->lineaDeCompras($pieza['idArticulo'], $this->signo('salida', $documento) * $pieza['cantidad'], $pieza['costeUnidad'], $articulos, count($lineas) + 1, $etiqueta);
        }

        return $lineas;
    }

    public function textosAdmitidos($lineas)
    {
        // @ Objetivo
        // Comprobar que compras puede guardar los textos de las líneas: su guardado compone las
        // sentencias con el nombre, la referencia y el código de barras sin escaparlos, y con
        // comillas o barra invertida deja el albarán sin líneas y las existencias movidas.
        // @ Devolvemos
        //      ['datos'] true; o ['error'] con el primer artículo que no se puede guardar.
        $respuesta = array('datos' => true);
        foreach ($lineas as $linea) {
            if (!isset($respuesta['error'])) {
                foreach (array($linea['cdetalle'], $linea['cref'], $linea['ccodbar']) as $texto) {
                    if (strpbrk((string) $texto, "\"'\\") !== false && !isset($respuesta['error'])) {
                        $respuesta = array('error' => $this->montarAdvertencia('warning', 'El artículo «' . $linea['cdetalle']
                            . '» lleva comillas o barra invertida en su nombre, su referencia o su código de barras, y compras no puede guardar así el albarán: quítalas en la ficha del producto y vuelve a calcular.'));
                    }
                }
            }
        }

        return $respuesta;
    }

    public function ivaDistinto($lineas)
    {
        // @ Objetivo
        // Los artículos que tienen otro IVA que el de la primera línea, la del producto
        // despiezado: con ellos, el albarán queda a 0 sin IVA pero con IVA.
        // @ Devolvemos
        //      (array) sus nombres.
        $nombres = array();
        if (count($lineas) > 0) {
            $iva = (float) $lineas[0]['iva'];
            foreach ($lineas as $linea) {
                if ((float) $linea['iva'] !== $iva) {
                    $nombres[] = $linea['cdetalle'];
                }
            }
        }

        return $nombres;
    }

    public function relacionesAplicables()
    {
        // @ Objetivo
        // Las relaciones que rigen y se pueden aplicar, para elegirlas en la pantalla.
        // @ Devolvemos
        //      ['datos'] con numRelacion, nombre, tipo y el producto que entra, y los id del tipo, del
        //      producto que entra y de los que salen, con los que se buscan las recetas que se pueden
        //      aplicar a la vez, y los que salen con su nombre (piezas); o ['error'].
        $CRelaciones = new Relaciones();
        $CTipos = new RelacionesTipos();
        $vigentes = $CRelaciones->vigentes();
        $tipos = $CTipos->listarTipos(false);
        $respuesta = array('datos' => array());
        if (isset($vigentes['error'])) {
            $respuesta = $vigentes;
        } elseif (isset($tipos['error'])) {
            $respuesta = $tipos;
        } else {
            $llevaCantidad = array();
            foreach ($tipos['datos'] as $tipo) {
                $llevaCantidad[(int) $tipo['id']] = (int) $tipo['llevaCantidad'];
            }
            foreach ($vigentes['datos'] as $relacion) {
                $idTipo = (int) $relacion['idTipo'];
                if (isset($llevaCantidad[$idTipo]) && $this->esAplicable($relacion['forma'], $llevaCantidad[$idTipo], $relacion['lineas'])['aplicable']) {
                    $entra = '';
                    $idEntra = 0;
                    $idSalidas = array();
                    $piezas = array();
                    foreach ($relacion['lineas'] as $linea) {
                        if ($linea['sentido'] === 'entrada') {
                            $entra = $linea['articulo'];
                            $idEntra = (int) $linea['idArticulo'];
                        } else {
                            $idSalidas[] = (int) $linea['idArticulo'];
                            $piezas[] = array('idArticulo' => (int) $linea['idArticulo'], 'articulo' => $linea['articulo']);
                        }
                    }
                    $respuesta['datos'][] = array('numRelacion' => (int) $relacion['numRelacion'], 'nombre' => $relacion['nombre'], 'tipo' => $relacion['tipo'], 'entrada' => $entra,
                        'idTipo' => $idTipo, 'idEntrada' => $idEntra, 'idSalidas' => $idSalidas, 'piezas' => $piezas,
                        'ajustePeso' => (float) $relacion['ajustePeso']);
                }
            }
        }

        return $respuesta;
    }

    public function costeDePartida($idArticulo)
    {
        // @ Objetivo
        // El coste del producto despiezado: el de su proveedor principal, el que enseña su
        // ficha, con la fecha en que se actualizó.
        // @ Devolvemos
        //      ['datos'] con coste y fecha; o ['error'] que dice qué producto y dónde corregirlo.
        $sql = 'SELECT a.articulo_name, ap.coste, ap.fechaActualizacion FROM articulos a'
            . ' LEFT JOIN articulosProveedores ap ON ap.idArticulo = a.idArticulo AND ap.idProveedor = a.idProveedor'
            . ' WHERE a.idArticulo = ?';
        $respuesta = $this->consultaPreparada($sql, array((int) $idArticulo));
        if (!isset($respuesta['error'])) {
            if (count($respuesta['datos']) === 0) {
                $respuesta = array('error' => $this->montarAdvertencia('warning', 'El producto que se despieza ya no existe en el catálogo.'));
            } elseif ((float) $respuesta['datos'][0]['coste'] <= 0) {
                $respuesta = array('error' => $this->montarAdvertencia('warning', 'El producto «' . $respuesta['datos'][0]['articulo_name']
                    . '» no tiene coste de su proveedor principal: escríbelo en su ficha y vuelve a calcular.'));
            } else {
                $respuesta = array('datos' => array('coste' => (float) $respuesta['datos'][0]['coste'], 'fecha' => (string) $respuesta['datos'][0]['fechaActualizacion']));
            }
        }

        return $respuesta;
    }

    public function preciosDeMercado($idArticulos)
    {
        // @ Objetivo
        // El precio de mercado de cada pieza: la media del coste de sus proveedores, sin contar
        // los «Especial» —el del despiece deja allí sus filas al guardar— ni las filas marcadas
        // «inactivo» o con el coste a 0 €, que es un coste que no se conoce. Las demás cuentan, sea
        // cual sea su estado: la ficha del producto escribe «Tarifa» y compras «activo». Con ella, la
        // fecha más antigua de esas filas: es antigua si pasa de tres meses.
        // @ Devolvemos
        //      ['datos'] con la media y ['fechas'] con texto y antiguo, por idArticulo, o null si no
        //      tiene; o ['error'].
        $ids = array();
        foreach ($idArticulos as $idArticulo) {
            $ids[] = (int) $idArticulo;
        }
        $respuesta = array('datos' => array(), 'fechas' => array());
        if (count($ids) > 0) {
            $sql = 'SELECT ap.idArticulo, AVG(ap.coste) AS media, MIN(ap.fechaActualizacion) AS fecha,'
                . ' MIN(ap.fechaActualizacion) < CURDATE() - INTERVAL 3 MONTH AS antiguo FROM articulosProveedores ap'
                . ' JOIN proveedores p ON p.idProveedor = ap.idProveedor'
                . ' WHERE ap.idArticulo IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')'
                . " AND LOWER(ap.estado) <> 'inactivo' AND p.estado <> 'Especial' AND ap.coste > 0"
                . ' GROUP BY ap.idArticulo';
            $respuesta = $this->consultaPreparada($sql, $ids);
            if (!isset($respuesta['error'])) {
                $medias = array();
                $fechas = array();
                foreach ($ids as $id) {
                    $medias[$id] = null;
                    $fechas[$id] = null;
                }
                foreach ($respuesta['datos'] as $fila) {
                    $texto = 'sin fecha';
                    if ($fila['fecha'] !== '0000-00-00') {
                        $texto = date('d-m-Y', strtotime($fila['fecha']));
                    }
                    $medias[(int) $fila['idArticulo']] = (float) $fila['media'];
                    $fechas[(int) $fila['idArticulo']] = array('texto' => $texto, 'antiguo' => $fila['antiguo'] == 1);
                }
                $respuesta = array('datos' => $medias, 'fechas' => $fechas);
            }
        }

        return $respuesta;
    }

    private function pvpSinIva($idArticulos)
    {
        // @ Objetivo
        // El PVP sin IVA de cada pieza en la tienda principal, para compararlo con su coste.
        // @ Parametros
        //      $idArticulos -> (array) uno o más.
        // @ Devolvemos
        //      ['datos'] con el PVP por idArticulo, o null si no tiene o es 0; o ['error'].
        $sql = 'SELECT idArticulo, pvpSiva FROM articulosPrecios'
            . " WHERE idTienda = (SELECT idTienda FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1)"
            . ' AND idArticulo IN (' . implode(', ', array_fill(0, count($idArticulos), '?')) . ')';
        $respuesta = $this->consultaPreparada($sql, $idArticulos);
        if (!isset($respuesta['error'])) {
            $pvps = array_fill_keys($idArticulos, null);
            foreach ($respuesta['datos'] as $fila) {
                if ($fila['pvpSiva'] > 0) {
                    $pvps[(int) $fila['idArticulo']] = (float) $fila['pvpSiva'];
                }
            }
            $respuesta = array('datos' => $pvps);
        }

        return $respuesta;
    }

    public function avisoDeDuplicado($idArticulos, $idProveedor, $desde, $hasta)
    {
        // @ Objetivo
        // Avisar de los albaranes y los temporales de compras de proveedores «Especial» con alguno
        // de los productos de entrada, desde el primer día del periodo, y de si lo llevan aplicado
        // o como derivado de otra aplicación —una pieza que salió de otra relación—. Todos salen
        // en amarillo, y sin ninguno, verde. El aviso no impide aplicar: lo que se aplica no pasa
        // de lo disponible.
        // @ Parametros
        //      $idArticulos -> los productos de entrada.
        //      $idProveedor, $hasta -> el proveedor elegido y el último día del periodo; no cambian
        //                   el aviso.
        //      $desde -> el primer día del periodo.
        // @ Devolvemos
        //      ['datos'] con color y documentos —albarán o temporal, número, proveedor, fecha y
        //      color, y 'derivado' en los que solo lo llevan así—; o ['error'].
        $ids = array();
        foreach ($idArticulos as $idArticulo) {
            $ids[] = (int) $idArticulo;
        }
        $documentos = array();
        $sql = 'SELECT c.id, c.Numalbpro, DATE(c.Fecha) AS fecha, c.idProveedor, p.nombrecomercial, l.idArticulo, l.cdetalle FROM albprot c'
            . ' JOIN proveedores p ON p.idProveedor = c.idProveedor'
            . ' JOIN albprolinea l ON l.idalbpro = c.id'
            . " WHERE p.estado = 'Especial' AND DATE(c.Fecha) >= ? AND l.estadoLinea = 'Activo' AND l.idArticulo IN ("
            . implode(', ', array_fill(0, count($ids), '?')) . ')'
            . ' ORDER BY c.Fecha, c.id';
        $respuesta = $this->consultaPreparada($sql, array_merge(array($desde), $ids));
        if (!isset($respuesta['error'])) {
            // Las líneas llegan una por fila: se juntan por albarán, que es derivado solo si todas
            // sus líneas del producto lo son.
            $albaranes = array();
            foreach ($respuesta['datos'] as $fila) {
                if (!isset($albaranes[$fila['id']])) {
                    $albaranes[$fila['id']] = array('fila' => $fila, 'derivado' => true);
                }
                $lectura = $this->lecturaDeLaLinea((int) $fila['idArticulo'], (string) $fila['cdetalle']);
                if (isset($lectura['error'])) {
                    $respuesta = $lectura;
                    break;
                }
                if (!$lectura['datos']['derivado']) {
                    $albaranes[$fila['id']]['derivado'] = false;
                }
            }
            if (!isset($respuesta['error'])) {
                foreach ($albaranes as $albaran) {
                    $documentos[] = $this->documentoDelAviso('albarán', (int) $albaran['fila']['Numalbpro'], $albaran['fila'], $albaran['derivado']);
                }
                $sql = 'SELECT t.id, DATE(t.Fecha) AS fecha, t.idProveedor, p.nombrecomercial, t.Productos FROM albproltemporales t'
                    . ' JOIN proveedores p ON p.idProveedor = t.idProveedor'
                    . " WHERE p.estado = 'Especial' AND DATE(t.Fecha) >= ?"
                    . ' ORDER BY t.Fecha, t.id';
                $respuesta = $this->consultaPreparada($sql, array($desde));
            }
        }
        if (!isset($respuesta['error'])) {
            foreach ($respuesta['datos'] as $fila) {
                $productos = json_decode((string) $fila['Productos'], true);
                $loLleva = false;
                $derivado = true;
                if (is_array($productos)) {
                    foreach ($productos as $producto) {
                        if (isset($producto['idArticulo']) && in_array((int) $producto['idArticulo'], $ids, true)
                            && (!isset($producto['estado']) || strtolower($producto['estado']) === 'activo')) {
                            $loLleva = true;
                            $lectura = $this->lecturaDeLaLinea((int) $producto['idArticulo'], (string) ($producto['cdetalle'] ?? ''));
                            if (isset($lectura['error'])) {
                                return $lectura;
                            }
                            if (!$lectura['datos']['derivado']) {
                                $derivado = false;
                            }
                        }
                    }
                }
                if ($loLleva) {
                    $documentos[] = $this->documentoDelAviso('temporal', (int) $fila['id'], $fila, $derivado);
                }
            }
            $color = 'verde';
            if (count($documentos) > 0) {
                $color = 'amarillo';
            }
            $respuesta = array('datos' => array('color' => $color, 'documentos' => $documentos));
        }

        return $respuesta;
    }

    public function datosDeLineas($idArticulos)
    {
        // @ Objetivo
        // Lo que lleva cada línea del albarán de cada artículo: nombre, referencia de la tienda
        // principal, código de barras e IVA.
        // @ Devolvemos
        //      ['datos'] por idArticulo; o ['error'].
        $CRelaciones = new Relaciones();
        $respuesta = $CRelaciones->datosDeArticulos($idArticulos);
        if (!isset($respuesta['error']) && count($respuesta['datos']) > 0) {
            $articulos = $respuesta['datos'];
            $ids = array_keys($articulos);
            $sql = 'SELECT idArticulo, iva FROM articulos WHERE idArticulo IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
            $respuesta = $this->consultaPreparada($sql, $ids);
            if (!isset($respuesta['error'])) {
                foreach ($respuesta['datos'] as $fila) {
                    $articulos[$fila['idArticulo']]['iva'] = (float) $fila['iva'];
                }
                $respuesta = array('datos' => $articulos);
            }
        }

        return $respuesta;
    }

    private function proveedorEspecial($idProveedor)
    {
        // @ Objetivo
        // El proveedor elegido, si es de estado «Especial».
        // @ Devolvemos
        //      ['datos'] con su id y su nombre; o ['error'].
        $CProveedores = new Proveedores();
        $respuesta = array('error' => $this->montarAdvertencia('warning', 'El proveedor elegido no es «Especial»: elige uno de la lista.'));
        foreach ($CProveedores->todosProveedores() as $proveedor) {
            if (is_array($proveedor) && (int) $proveedor['idProveedor'] === $idProveedor && $proveedor['estado'] === 'Especial') {
                $respuesta = array('datos' => array('idProveedor' => $idProveedor, 'nombre' => $proveedor['nombrecomercial']));
            }
        }

        return $respuesta;
    }

    private function avisoDeVersion($numRelacion, $version, $fechaDelPeriodo, $cualVersion)
    {
        // @ Objetivo
        // Si se aplica la versión vigente, dice cuál es y qué regía en el periodo, para que quien
        // aplica sepa con qué proporciones se prepara el albarán.
        // @ Devolvemos
        //      un aviso, o null si se aplica la que regía o la vigente es la que regía.
        $aviso = null;
        if ($cualVersion === 'vigente') {
            $CRelaciones = new Relaciones();
            $estado = $CRelaciones->estadoEnFecha($numRelacion, $fechaDelPeriodo);
            $vigente = 'la versión ' . $version['version'] . ', vigente desde el ' . $this->fechaLegible($version['fechaCreacion']);
            if (isset($estado['error'])) {
                $aviso = $this->montarAdvertencia('info', 'Se aplica ' . $vigente . '.');
            } elseif ($estado['datos']['situacion'] !== 'regia') {
                $aviso = $this->montarAdvertencia('info', 'Se aplica ' . $vigente . ': la relación no existía el ' . $this->fechaLegible($fechaDelPeriodo) . '.');
            } elseif ((int) $estado['datos']['version']['id'] !== (int) $version['id']) {
                $aviso = $this->montarAdvertencia('info', 'Se aplica ' . $vigente . ', no la versión ' . $estado['datos']['version']['version']
                    . ' que regía el ' . $this->fechaLegible($fechaDelPeriodo) . '.');
            }
        }

        return $aviso;
    }

    private function versionAplicable($numRelacion, $fecha)
    {
        // @ Objetivo
        // La versión de la relación que regía en la fecha del albarán, si se puede aplicar.
        // Una relación que hoy está de baja no se aplica, con la versión que fuera.
        // @ Devolvemos
        //      ['datos'] con la versión y sus líneas; o ['error'].
        $CRelaciones = new Relaciones();
        $CTipos = new RelacionesTipos();
        $hoy = $CRelaciones->estadoEnFecha($numRelacion, date('Y-m-d'));
        $estado = $hoy;
        if (!isset($hoy['error']) && $hoy['datos']['situacion'] === 'regia' && $hoy['datos']['version']['estado'] === 'Baja') {
            $estado = array('error' => $this->montarAdvertencia('warning', 'La relación está de baja: reactívala desde el listado de relaciones para poder aplicarla.'));
        } elseif (!isset($hoy['error'])) {
            $estado = $CRelaciones->estadoEnFecha($numRelacion, $fecha);
        }
        $respuesta = $estado;
        if (!isset($estado['error'])) {
            if ($estado['datos']['situacion'] !== 'regia') {
                $respuesta = array('error' => $this->montarAdvertencia('warning', 'La relación no regía el ' . $this->fechaLegible($fecha)
                    . ': elige un periodo en que ya existiera, o aplica la versión vigente.'));
            } else {
                $version = $estado['datos']['version'];
                $tipo = $CTipos->leerTipo($version['idTipo']);
                if (isset($tipo['error'])) {
                    $respuesta = $tipo;
                } else {
                    $aplicable = $this->esAplicable($version['forma'], $tipo['datos']['llevaCantidad'], $version['lineas']);
                    $respuesta = array('datos' => $version);
                    if (!$aplicable['aplicable']) {
                        $respuesta = array('error' => $this->montarAdvertencia('warning', 'La relación no se puede aplicar. ' . $aplicable['motivo']));
                    }
                }
            }
        }

        return $respuesta;
    }

    private function advertenciaDeDuplicado($aviso, $producto, $desde)
    {
        // @ Objetivo
        // El aviso de proceso duplicado: cada albarán o temporal, con cómo lleva el producto.
        $partes = array();
        foreach ($aviso['documentos'] as $documento) {
            $parte = $documento['documento'] . ' ' . $documento['numero'] . ' de ' . $documento['proveedor']
                . ', del ' . $this->fechaLegible($documento['fecha']);
            if (isset($documento['derivado'])) {
                $parte .= ', que lo lleva como derivado de otra aplicación';
            } else {
                $parte .= ', que lo lleva aplicado';
            }
            $partes[] = $parte;
        }
        if ($aviso['color'] === 'amarillo') {
            $advertencia = $this->montarAdvertencia('warning', 'Hay albaranes de proveedores especiales con «' . $producto . '» en el periodo o después: '
                . implode('; ', $partes) . '. Lo disponible ya descuenta lo que sacan los del periodo: compruébalos antes de preparar.');
        } else {
            $advertencia = $this->montarAdvertencia('success', 'Ningún albarán de un proveedor especial lleva «' . $producto . '» desde el '
                . $this->fechaLegible($desde) . ': se puede preparar.');
        }

        return $advertencia;
    }

    private function advertenciaDeDesajuste($desajuste, $entrada, $recetas)
    {
        // @ Objetivo
        // El aviso de las piezas que quedarían en negativo al final del periodo, con el mínimo de cada
        // receta. No impide preparar.
        // @ Devolvemos
        //      el aviso, o null si ninguna queda en negativo.
        $partes = array();
        foreach ($desajuste['piezas'] as $pieza) {
            if ($pieza['queda'] < 0) {
                $partes[] = '«' . $pieza['articulo'] . '», ' . $this->numeroLegible($pieza['queda']) . ' ' . $pieza['unidad'];
            }
        }
        $aviso = null;
        if (count($partes) > 0) {
            $cantidad = 0.0;
            $minimos = array();
            foreach ($recetas as $receta) {
                $unidad = $entrada['unidad'];
                if (isset($receta['deDerivado']) && $receta['deDerivado'] !== null) {
                    $unidad = $receta['unidad'];
                } else {
                    $cantidad += $receta['cantidad'];
                }
                $minimos[] = $this->numeroLegible($desajuste['minimos'][$receta['numRelacion']]) . ' ' . $unidad . ' en «' . $receta['nombre'] . '»';
            }
            $minimo = $this->numeroLegible($desajuste['minimo']) . ' ' . $entrada['unidad'];
            if (count($recetas) > 1) {
                $minimo = implode(' o ', $minimos) . ', cada una con las demás como están';
            }
            $aviso = $this->montarAdvertencia('warning', 'Con ' . $this->numeroLegible($cantidad) . ' ' . $entrada['unidad'] . ' de «' . $entrada['articulo']
                . '» quedan en negativo al final del periodo: ' . implode('; ', $partes) . '. Para que ninguna quede en negativo tendrían que entrar al menos '
                . $minimo . '. No impide preparar: puede faltar una entrada sin registrar, '
                . 'haber producto de un periodo anterior o no responder el reparto a lo que se hizo.');
        }

        return $aviso;
    }

    private function documentoDelAviso($documento, $numero, $fila, $derivado)
    {
        // @ Objetivo
        // Un albarán o un temporal del aviso, en amarillo, con la marca de los que solo llevan el
        // producto como derivado.
        $respuesta = array('documento' => $documento, 'numero' => $numero, 'proveedor' => $fila['nombrecomercial'], 'fecha' => $fila['fecha'], 'color' => 'amarillo');
        // Solo los derivados llevan la marca: los demás documentos quedan como estaban.
        if ($derivado) {
            $respuesta['derivado'] = true;
        }

        return $respuesta;
    }

    private function cantidadAplicada($escrita, $disponible, $entrada, $periodo, $hermanas, $calculada = null)
    {
        // @ Objetivo
        // Lo que entra en la receta elegida y en cada hermana: lo escrito, con su suma dentro de lo
        // disponible; la elegida sin escribir toma lo que sobra, o $calculada si llega. Una hermana
        // con la cantidad calculada toma esa, sin pasar de lo disponible. Sin nada disponible no se
        // aplica nada.
        // @ Devolvemos
        //      ['datos'] con principal y hermanas; o ['error'], que dice por qué no.
        if ($disponible <= 0) {
            return array('error' => $this->montarAdvertencia('danger', 'No queda nada disponible de «' . $entrada['articulo'] . '» del '
                . $this->fechaLegible($periodo['desde']) . ' al ' . $this->fechaLegible($periodo['hasta'])
                . ': lo que entró ya está aplicado, en albaranes guardados o en temporales sin guardar. Revísalos en compras o elige otro periodo.'));
        }
        $principal = $this->cantidadEscrita($escrita, $entrada['unidad']);
        if (isset($principal['error'])) {
            return $principal;
        }
        if ($principal['datos'] === null) {
            $principal['datos'] = $calculada;
        }
        $deLasHermanas = array();
        foreach ($hermanas as $hermana) {
            $suya = $this->cantidadEscrita($hermana['escrita'], $entrada['unidad']);
            if (isset($suya['error'])) {
                return $suya;
            }
            $deLasHermanas[] = $suya['datos'];
        }
        $deLasHermanas = $this->conLasCalculadas($deLasHermanas, $hermanas, $disponible - (float) $principal['datos']);

        return $this->repartoDeLaCantidad($principal['datos'], $deLasHermanas, $disponible, $entrada);
    }

    private function conLasCalculadas($escritas, $recetas, $disponible)
    {
        // @ Objetivo
        // Las cantidades de las recetas de un producto: la escrita o, si no hay, la calculada, sin
        // pasar de lo que queda disponible; si no alcanza, se queda corta la última. Lo que no pasa del resto
        // del redondeo no entra. Una receta sin cantidad calculada sigue como está.
        $queda = $disponible - array_sum($escritas);
        foreach ($escritas as $posicion => $escrita) {
            if ($escrita === null && isset($recetas[$posicion]['calculada'])) {
                $escritas[$posicion] = min($recetas[$posicion]['calculada'], round($queda, 3));
                if ($escritas[$posicion] <= self::RESTO_DE_REDONDEO) {
                    $escritas[$posicion] = 0.0;
                }
                $queda -= $escritas[$posicion];
            }
        }

        return $escritas;
    }

    private function sinElResto($escritas, $disponible, $margen)
    {
        // @ Objetivo
        // Las cantidades escritas de las recetas de un producto en una entrada: si entre todas pasan de lo
        // disponible solo por el redondeo, se recorta desde la última.
        // @ Parametros
        //      $margen -> hasta cuánto es redondeo: el resto de esta entrada y lo que pasó de las de antes.
        // @ Devolvemos
        //      (array) las cantidades, en el orden en que llegan; null en la que no la lleva escrita.
        $deMas = round(array_sum($escritas) - $disponible, 3);
        if ($deMas > 0 && $deMas <= round($margen, 3)) {
            foreach (array_reverse(array_keys($escritas)) as $posicion) {
                $quita = min($deMas, (float) $escritas[$posicion]);
                if ($quita > 0) {
                    $escritas[$posicion] = round($escritas[$posicion] - $quita, 3);
                    $deMas = round($deMas - $quita, 3);
                }
            }
        }

        return $escritas;
    }

    private function loQueNoAlcanza($escritas, $recetas, $disponible)
    {
        // @ Objetivo
        // Lo que le falta a lo disponible para las recetas calculadas de un producto. Lo escrito a mano no
        // cuenta: lo que pasa de lo disponible se rechaza.
        $queda = max(0.0, $disponible - array_sum($escritas));
        $calculadas = 0.0;
        foreach ($escritas as $posicion => $escrita) {
            if ($escrita === null && isset($recetas[$posicion]['calculada'])) {
                $calculadas += $recetas[$posicion]['calculada'];
            }
        }

        return max(0.0, round($calculadas - $queda, 3));
    }

    private function conLoVendido($version, $hermanas, $arbol, $partida, $periodo, $traspaso, $idProveedor, $consultaDeExistencias)
    {
        // @ Objetivo
        // La cantidad que cubre lo vendido, en cada receta añadida que lo toma y no la lleva escrita. Un producto
        // que dan varias cuenta con lo que ellas sacan al cubrir los demás; si no alcanza, lo completa la que
        // dice laQueSeUsa() o, si no se sabe, laQueAlcanza(), y se vuelve a calcular, porque pide más a las de encima.
        // Si no alcanza ninguna, entra lo que hay en todas, de una en una; después, lo que sobró del mes
        // anterior, igual; y se dice lo que falta.
        // @ Parametros
        //      $version -> la de la relación elegida.
        //      $hermanas -> las recetas añadidas, de hermanasDeLaPeticion().
        //      $arbol -> dónde cuelga cada una, de colocarRecetas().
        //      $partida -> del producto de partida, idArticulo, lo disponible y la cantidad escrita en la elegida, o null.
        // @ Devolvemos
        //      ['datos'] con las recetas añadidas y su cantidad en calculada, y ['avisos'] con la que
        //      completa un producto; o ['error'], también si falta de alguno y no se sabe cuál: entonces lleva
        //      opciones, las recetas en las que cabe, con la cantidad que lo cubre.
        $deAbajoArriba = array();
        foreach (array_reverse($arbol['derivados']) as $grupo) {
            $deAbajoArriba = array_merge($deAbajoArriba, $grupo['posiciones']);
        }
        $deAbajoArriba = array_merge($deAbajoArriba, $arbol['raiz']);
        $cubre = $this->deArribaAbajo($this->recetasQueCubren($version, $hermanas), array_reverse($deAbajoArriba), $hermanas);

        $cantidades = array();
        // Por producto, la receta que lo completa.
        $completa = array();
        // Por producto que ninguna alcanza a completar, las recetas que ya han dado todo lo que pueden.
        $agotadas = array();
        // Por producto al que ya no le basta lo del mes, lo mismo que $partida, contando lo que sobró del anterior.
        $conLoQueSobro = array();
        $avisos = array();
        $dudas = array();
        $opciones = array();
        $error = null;
        $otraVez = true;
        while ($otraVez && $error === null) {
            $otraVez = false;
            $dudas = array();
            $opciones = array();
            $vuelta = $this->cantidadesDeLoVendido($deAbajoArriba, $hermanas, $cubre, $completa, $cantidades, $periodo, $traspaso, $consultaDeExistencias);
            if (isset($vuelta['error'])) {
                $error = $vuelta;
                break;
            }
            $cantidades = $vuelta['datos'];
            foreach ($cubre as $id => $posiciones) {
                if (count($posiciones) > 1 && !isset($completa[$id])) {
                    $falta = $this->loQueFalta($id, isset($vuelta['pedido'][$id]) ? $vuelta['pedido'][$id] : 0.0, $periodo, $traspaso, $consultaDeExistencias);
                    if (isset($falta['error'])) {
                        $error = $falta;
                        break;
                    }
                    $linea = $this->lineaDeLaPieza($hermanas[$posiciones[0]], $id);
                    if (round($falta['datos'] - $this->loQueDanDe($id, $posiciones, $hermanas, $cantidades), 3) > self::RESTO_DE_REDONDEO) {
                        $usada = array('datos' => null, 'opciones' => array());
                        if (!isset($agotadas[$id])) {
                            $usada = $this->laQueSeUsa($linea, $posiciones, $hermanas, $periodo['hasta'], $idProveedor);
                        }
                        if (!isset($usada['error']) && $usada['datos'] === null && !isset($agotadas[$id])) {
                            $usada = $this->laQueAlcanza($linea, $posiciones, $falta['datos'], $version, $hermanas, $cantidades, $partida, $periodo, $traspaso, $consultaDeExistencias);
                        }
                        if (isset($usada['error'])) {
                            $error = $usada;
                            break;
                        }
                        if ($usada['datos'] === null && count($usada['opciones']) === 0) {
                            if (!isset($agotadas[$id])) {
                                $agotadas[$id] = array();
                            }
                            // Con otro producto ya completado en esta vuelta, lo que cabe ha cambiado: en la siguiente.
                            if (!$otraVez) {
                                $deDonde = isset($conLoQueSobro[$id]) ? $conLoQueSobro[$id] : $partida;
                                $siguiente = $this->laQueMasDa($linea, $posiciones, $agotadas[$id], $falta['datos'], $version, $hermanas, $cantidades, $deDonde, $periodo, $traspaso, $consultaDeExistencias);
                                if (isset($siguiente['error'])) {
                                    $error = $siguiente;
                                    break;
                                }
                                if ($siguiente['datos'] !== null) {
                                    $cantidades[$siguiente['datos']['posicion']] = $siguiente['datos']['cantidad'];
                                    if ($siguiente['datos']['seAgota']) {
                                        $agotadas[$id][] = $siguiente['datos']['posicion'];
                                    }
                                    $otraVez = true;
                                    break;
                                }
                                if (!isset($conLoQueSobro[$id])) {
                                    $conLoQueSobro[$id] = array_merge($partida, array('conLoQueSobro' => true));
                                    $agotadas[$id] = array();
                                    $otraVez = true;
                                    break;
                                }
                            }
                        } elseif ($usada['datos'] === null) {
                            $dudas[] = $usada['duda'];
                            foreach ($usada['opciones'] as $posicion => $cantidad) {
                                // La que sirve para varios productos, con la cantidad que los cubre todos.
                                $opciones[$posicion] = isset($opciones[$posicion]) ? max($opciones[$posicion], $cantidad) : $cantidad;
                            }
                        } else {
                            $completa[$id] = $usada['datos'];
                            $avisos[] = $usada['aviso'];
                            $otraVez = true;
                        }
                    }
                }
            }
        }
        foreach ($hermanas as $posicion => $hermana) {
            if ($hermana['toma'] === 'vendido' && trim($hermana['escrita']) === '' && isset($cantidades[$posicion])) {
                $hermanas[$posicion]['calculada'] = $cantidades[$posicion];
            }
        }
        foreach (array_keys($agotadas) as $id) {
            $aviso = $this->avisoDeQueNoAlcanza($id, $cubre[$id], $hermanas, $cantidades, $periodo, $traspaso, $consultaDeExistencias);
            if ($aviso !== null) {
                $avisos[] = $aviso;
            }
        }
        $respuesta = array('datos' => $hermanas, 'avisos' => $avisos);
        if ($error !== null) {
            $respuesta = $error;
        } elseif (count($dudas) > 0) {
            $respuesta = array('error' => $this->montarAdvertencia('warning', implode(' ', $dudas)));
            foreach ($opciones as $posicion => $cantidad) {
                $respuesta['error']['opciones'][] = array('numRelacion' => $hermanas[$posicion]['numRelacion'], 'nombre' => $hermanas[$posicion]['nombre'],
                    'cantidad' => $this->numeroLegible($cantidad), 'unidad' => $hermanas[$posicion]['unidad']);
            }
        }

        return $respuesta;
    }

    private function recetasQueCubren($version, $hermanas)
    {
        // @ Objetivo
        // Por producto, las recetas que toman lo vendido y lo dan. Si sale de la elegida, solo ella, con la
        // marca -1. Si alguna de las que lo dan lleva una cantidad escrita o toma lo generado o lo disponible,
        // lo cubre esa, y no hay ninguna que calcular.
        // @ Devolvemos
        //      (array) por idArticulo, las posiciones en $hermanas.
        $cubre = array();
        $yaCubiertos = array();
        foreach ($version['lineas'] as $linea) {
            if ($linea['sentido'] === 'salida') {
                $cubre[(int) $linea['idArticulo']] = array(-1);
            }
        }
        foreach ($hermanas as $posicion => $hermana) {
            $calculada = $hermana['toma'] === 'vendido' && trim($hermana['escrita']) === '';
            $daAlgo = $hermana['toma'] !== 'escrita' || trim($hermana['escrita']) !== '';
            foreach ($hermana['version']['lineas'] as $linea) {
                $id = (int) $linea['idArticulo'];
                if ($daAlgo && $linea['sentido'] === 'salida' && (!isset($cubre[$id]) || $cubre[$id] !== array(-1))) {
                    $cubre[$id][] = $posicion;
                    if (!$calculada) {
                        $yaCubiertos[] = $id;
                    }
                }
            }
        }
        foreach ($yaCubiertos as $id) {
            $cubre[$id] = array();
        }

        return $cubre;
    }

    private function deArribaAbajo($cubre, $recetas, $hermanas)
    {
        // @ Objetivo
        // Los productos de recetasQueCubren() en el orden en que se resuelven: primero los que salen más arriba
        // del árbol y, en un mismo nivel, por su número, para que no dependa de cómo se añadieron las recetas.
        // @ Parametros
        //      $recetas -> las posiciones en $hermanas, de la que parte del producto de partida a la última.
        $nivel = array();
        foreach ($cubre as $id => $posiciones) {
            $nivel[$id] = 1;
        }
        foreach ($recetas as $posicion) {
            $deSuEntrada = 0;
            if (isset($nivel[$hermanas[$posicion]['idEntrada']])) {
                $deSuEntrada = $nivel[$hermanas[$posicion]['idEntrada']];
            }
            foreach ($hermanas[$posicion]['version']['lineas'] as $linea) {
                if ($linea['sentido'] === 'salida' && isset($nivel[(int) $linea['idArticulo']])) {
                    $nivel[(int) $linea['idArticulo']] = max($nivel[(int) $linea['idArticulo']], $deSuEntrada + 1);
                }
            }
        }
        $porNivel = array();
        foreach ($nivel as $id => $suyo) {
            $porNivel[$suyo][$id] = $cubre[$id];
        }
        ksort($porNivel);
        $ordenados = array();
        foreach ($porNivel as $productos) {
            ksort($productos);
            foreach ($productos as $id => $posiciones) {
                $ordenados[$id] = $posiciones;
            }
        }

        return $ordenados;
    }

    private function cantidadesDeLoVendido($deAbajoArriba, $hermanas, $cubre, $completa, $anteriores, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Una vuelta de conLoVendido(): lo que entra en cada receta, de la última hacia el producto de partida,
        // para sumar a lo que falta de cada producto lo que piden las recetas que parten de él. Una receta sin
        // nada que cubrir queda a 0. La que toma lo generado o lo disponible no pide nada a la de encima: se
        // sirve de lo que haya.
        // @ Parametros
        //      $cubre -> por producto, las recetas que lo cubren, de recetasQueCubren().
        //      $completa -> por producto que dan varias, la que pone lo que las demás no dan.
        //      $anteriores -> las cantidades de la vuelta anterior. Ninguna baja, para que lo completado siga cubierto.
        // @ Devolvemos
        //      ['datos'] con la cantidad de cada receta y ['pedido'] con lo que piden de cada producto; o ['error'].
        $cantidades = array();
        $pedido = array();
        $error = null;
        foreach ($deAbajoArriba as $posicion) {
            $receta = $hermanas[$posicion];
            $escrita = $this->cantidadEscrita($receta['escrita'], $receta['unidad']);
            if (isset($escrita['error'])) {
                $error = $escrita;
                break;
            }
            $cantidad = $escrita['datos'];
            if ($cantidad === null) {
                $cantidad = isset($anteriores[$posicion]) ? $anteriores[$posicion] : 0.0;
                foreach ($receta['version']['lineas'] as $linea) {
                    $id = (int) $linea['idArticulo'];
                    $laCubre = $receta['toma'] === 'vendido' && $linea['sentido'] === 'salida'
                        && ($cubre[$id] === array($posicion) || (isset($completa[$id]) && $completa[$id] === $posicion));
                    if ($laCubre) {
                        $falta = $this->loQueFalta($id, isset($pedido[$id]) ? $pedido[$id] : 0.0, $periodo, $traspaso, $consultaDeExistencias);
                        if (isset($falta['error'])) {
                            $error = $falta;
                            break 2;
                        }
                        $laPieza = $this->lineaDeLaPieza($receta, $id);
                        $deLasOtras = $this->loQueDanDe($id, array_diff($cubre[$id], array($posicion)), $hermanas, $anteriores);
                        $cantidad = max($cantidad, $this->minimoRedondeado(round($falta['datos'] - $deLasOtras, 3), $laPieza['porUnidad'], $linea['unidad']));
                    }
                }
            }
            $cantidades[$posicion] = $cantidad;
            if (!isset($pedido[$receta['idEntrada']])) {
                $pedido[$receta['idEntrada']] = 0.0;
            }
            $pedido[$receta['idEntrada']] += $cantidad;
        }
        $respuesta = array('datos' => $cantidades, 'pedido' => $pedido);
        if ($error !== null) {
            $respuesta = $error;
        }

        return $respuesta;
    }

    private function lineaDeLaPieza($receta, $idArticulo)
    {
        // @ Objetivo
        // La línea de una receta por la que sale un producto, con lo que da por cada unidad que entra.
        // @ Devolvemos
        //      (array) la línea y su porUnidad, o null si no sale de ella.
        $encontrada = null;
        $entra = 1.0;
        foreach ($receta['version']['lineas'] as $linea) {
            if ($linea['sentido'] === 'entrada') {
                $entra = (float) $linea['cantidad'];
            } elseif ((int) $linea['idArticulo'] === (int) $idArticulo) {
                $encontrada = $linea;
            }
        }
        if ($encontrada !== null) {
            $encontrada['porUnidad'] = (float) $encontrada['cantidad'] / $entra;
        }

        return $encontrada;
    }

    private function loQueDanDe($idArticulo, $posiciones, $hermanas, $cantidades)
    {
        // @ Objetivo
        // Lo que dan de un producto entre varias recetas, con la cantidad que entra en cada una.
        $suma = 0.0;
        foreach ($posiciones as $posicion) {
            if (isset($cantidades[$posicion])) {
                $linea = $this->lineaDeLaPieza($hermanas[$posicion], $idArticulo);
                $suma += $cantidades[$posicion] * $linea['porUnidad'];
            }
        }

        return $suma;
    }

    private function loQueTomanDe($idArticulo, $hermanas, $cantidades)
    {
        // @ Objetivo
        // Lo que entra de un producto entre todas las recetas añadidas que parten de él.
        $suma = 0.0;
        foreach ($hermanas as $posicion => $hermana) {
            if ($hermana['idEntrada'] === $idArticulo) {
                $suma += $cantidades[$posicion];
            }
        }

        return $suma;
    }

    private function loQueCabe($posicion, $version, $hermanas, $cantidades, $partida, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo más que puede entrar en una receta añadida: lo disponible de su producto en el periodo y lo que pueden
        // dar de él las recetas que lo generan, menos lo que ya toman las otras y, si toma lo vendido, menos lo
        // que se vendió de él tal cual.
        // @ Parametros
        //      $cantidades -> lo que entra ahora en cada una.
        //      $partida -> la de conLoVendido(); con conLoQueSobro, cuenta también lo que sobró del mes anterior.
        // @ Devolvemos
        //      ['datos'] con la cantidad; o ['error'].
        $idEntrada = $hermanas[$posicion]['idEntrada'];
        $cabe = $cantidades[$posicion] - $this->loQueTomanDe($idEntrada, $hermanas, $cantidades);
        $error = null;
        if ($idEntrada === $partida['idArticulo']) {
            $cabe += $partida['disponible'] - (float) $partida['escrita'];
        } else {
            $lectura = $this->loDisponible($idEntrada, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
            $delPeriodo = 0.0;
            if (isset($lectura['error'])) {
                $error = $lectura;
            } elseif ($lectura['datos']['existencias'] > 0 && $lectura['datos']['disponible'] > 0) {
                $delPeriodo = $lectura['datos']['disponible'];
            }
            if ($hermanas[$posicion]['toma'] === 'vendido') {
                $delPeriodo = $this->sinLoVendido($idEntrada, $delPeriodo, $periodo, $traspaso, $consultaDeExistencias);
                if (isset($partida['conLoQueSobro']) && $error === null) {
                    $sobro = $this->loQueSobro($idEntrada, $periodo, $traspaso, $consultaDeExistencias);
                    if (isset($sobro['error'])) {
                        $error = $sobro;
                    } else {
                        $delPeriodo += $sobro['datos'];
                    }
                }
            }
            $cabe += $delPeriodo;
            $enLaElegida = $partida['escrita'];
            if ($enLaElegida === null) {
                $enLaElegida = $partida['disponible'] - $this->loQueTomanDe($partida['idArticulo'], $hermanas, $cantidades);
            }
            $laPieza = $this->lineaDeLaPieza(array('version' => $version), $idEntrada);
            if ($laPieza !== null) {
                $cabe += $enLaElegida * $laPieza['porUnidad'];
            }
            foreach ($hermanas as $otra => $hermana) {
                $laPieza = $this->lineaDeLaPieza($hermana, $idEntrada);
                if ($laPieza !== null && $error === null) {
                    $entra = array('datos' => $cantidades[$otra]);
                    if (trim($hermana['escrita']) === '' && $hermana['toma'] !== 'escrita') {
                        $entra = $this->loQueCabe($otra, $version, $hermanas, $cantidades, $partida, $periodo, $traspaso, $consultaDeExistencias);
                    }
                    if (isset($entra['error'])) {
                        $error = $entra;
                    } else {
                        $cabe += $entra['datos'] * $laPieza['porUnidad'];
                    }
                }
            }
        }
        $respuesta = array('datos' => round(max(0.0, $cabe), 3));
        if ($error !== null) {
            $respuesta = $error;
        }

        return $respuesta;
    }

    private function sinLoVendido($idArticulo, $delPeriodo, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que hay de una pieza en el periodo para otra receta, sin contar lo que saldrá de su despiece:
        // no más que lo que tenía y entró menos lo que se vendió de ella, que es negativo si falta.
        // @ Devolvemos
        //      (float) la cantidad, que se suma a lo que sale del despiece.
        $movimientos = $this->movimientosDeLaPieza($idArticulo, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);

        return min($delPeriodo, round($movimientos['saldoInicial'] + $movimientos['entradas'] - $movimientos['salidas'], 3));
    }

    private function loQueSobro($idArticulo, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que sobró de un producto el mes anterior y aún no se ha usado en este: sin la merma de los despieces, que
        // está en las existencias y no se puede usar, y nunca más que el saldo con que empieza el mes. Solo al
        // aplicar un mes; en enero, nada: lo anterior está en otro ejercicio.
        // @ Devolvemos
        //      ['datos'] con la cantidad; o ['error'].
        $respuesta = array('datos' => 0.0);
        if ($periodo['desde'] !== $periodo['hasta'] && substr($periodo['desde'], 5, 2) !== '01') {
            $desde = date('Y-m-d', strtotime($periodo['desde'] . ' -1 month'));
            $hasta = date('Y-m-d', strtotime($periodo['desde'] . ' -1 day'));
            if (substr($desde, 5, 2) === '01') {
                // El día 1 entra la apertura del ejercicio, que no es de enero.
                $desde = substr($desde, 0, 8) . '02';
            }
            $delAnterior = $this->sinSuMerma($idArticulo, $desde, $hasta, 0, $consultaDeExistencias);
            $delMes = $this->sinSuMerma($idArticulo, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
            if (isset($delAnterior['error'])) {
                $respuesta = $delAnterior;
            } elseif (isset($delMes['error'])) {
                $respuesta = $delMes;
            } else {
                // Si en el mes se gastó más de lo que entró, salió de lo que había sobrado.
                $sobro = min($delAnterior['datos'], $delMes['saldoInicial']) + min(0.0, $delMes['datos']);
                $respuesta['datos'] = round(max(0.0, $sobro), 3);
            }
        }

        return $respuesta;
    }

    private function sinSuMerma($idArticulo, $desde, $hasta, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que entró de un producto en unos días menos lo que salió, sin la merma que dejaron en las existencias sus
        // despieces guardados y sin lo que sacan los que están sin guardar.
        // @ Devolvemos
        //      ['datos'] con la cantidad, negativa si salió más, y ['saldoInicial']; o ['error'].
        $movimientos = $this->movimientosDeLaPieza($idArticulo, $desde, $hasta, $traspaso, $consultaDeExistencias);
        $respuesta = $this->loQueSacaronLosDespieces($idArticulo, $desde, $desde, $hasta, $traspaso);
        if (!isset($respuesta['error'])) {
            $queda = $movimientos['entradas'] - $movimientos['salidas'];
            foreach ($respuesta['datos'] as $despiece) {
                $queda -= $despiece['enTemporal'] ? $despiece['cantidad'] : $despiece['merma'];
            }
            $respuesta = array('datos' => round($queda, 3), 'saldoInicial' => $movimientos['saldoInicial']);
        }

        return $respuesta;
    }

    private function avisoDeLoQueSobro($derivados, $periodo)
    {
        // @ Objetivo
        // Decir de qué productos, y cuánto, se usa de lo que sobró del mes anterior.
        // @ Parametros
        //      $derivados -> los de recetasDelDerivado().
        // @ Devolvemos
        //      la advertencia; o null si no se usa nada.
        $meses = array('enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre');
        $usados = array();
        foreach ($derivados as $derivado) {
            if ($derivado['deLoQueSobro'] > 0) {
                $usados[] = $this->numeroLegible($derivado['deLoQueSobro']) . ' ' . $derivado['unidad'] . ' de «' . trim($derivado['articulo']) . '»';
            }
        }
        $aviso = null;
        if (count($usados) > 0) {
            $mes = $meses[(int) date('n', strtotime($periodo['desde'] . ' -1 month')) - 1];
            $aviso = $this->montarAdvertencia('info', 'De ' . $mes . ' se usan ' . implode(' y ', $usados) . ' que sobraron.');
        }

        return $aviso;
    }

    private function laQueMasDa($linea, $posiciones, $agotadas, $falta, $version, $hermanas, $cantidades, $partida, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // De varias recetas que dan un producto que ninguna alcanza a cubrir, la que más puede dar de las que
        // no se han agotado; a igualdad, la de número más bajo.
        // @ Parametros
        //      $linea, $falta -> los de laQueAlcanza().
        //      $agotadas -> las posiciones de las que ya no cuentan.
        // @ Devolvemos
        //      ['datos'] con posicion, la cantidad que entra en ella y seAgota, o null si no queda ninguna; o ['error'].
        $dan = $this->loQueDanDe($linea['idArticulo'], $posiciones, $hermanas, $cantidades);
        $respuesta = array('datos' => null);
        foreach (array_diff($posiciones, $agotadas) as $posicion) {
            $cabe = $this->loQueCabe($posicion, $version, $hermanas, $cantidades, $partida, $periodo, $traspaso, $consultaDeExistencias);
            if (isset($cabe['error'])) {
                $respuesta = $cabe;
                break;
            }
            $laPieza = $this->lineaDeLaPieza($hermanas[$posicion], $linea['idArticulo']);
            $da = round($cabe['datos'] * $laPieza['porUnidad'], 3);
            $numRelacion = $hermanas[$posicion]['numRelacion'];
            $mejor = $respuesta['datos'];
            if ($mejor === null || $da > $mejor['da'] || ($da === $mejor['da'] && $numRelacion < $mejor['numRelacion'])) {
                $deLasOtras = $dan - $cantidades[$posicion] * $laPieza['porUnidad'];
                $necesaria = $this->minimoRedondeado(round($falta - $deLasOtras, 3), $laPieza['porUnidad'], $linea['unidad']);
                $respuesta['datos'] = array('posicion' => $posicion, 'numRelacion' => $numRelacion, 'da' => $da,
                    'cantidad' => max($cantidades[$posicion], min($necesaria, $cabe['datos'])), 'seAgota' => $necesaria >= $cabe['datos']);
            }
        }

        return $respuesta;
    }

    private function avisoDeQueNoAlcanza($idArticulo, $posiciones, $hermanas, $cantidades, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Decir cuánto sale de cada receta de un producto vendido que no cubren entre todas, y cuánto falta. Lo
        // que piden de él otras recetas no cuenta: eso falta en el producto que sale de ellas.
        // @ Devolvemos
        //      la advertencia; o null si no falta nada.
        $falta = $this->loQueFalta($idArticulo, 0.0, $periodo, $traspaso, $consultaDeExistencias);
        $sinCubrir = round($falta['datos'] - $this->loQueDanDe($idArticulo, $posiciones, $hermanas, $cantidades), 3);
        $aviso = null;
        if ($sinCubrir > self::RESTO_DE_REDONDEO) {
            $linea = $this->lineaDeLaPieza($hermanas[$posiciones[0]], $idArticulo);
            $salen = array();
            foreach ($posiciones as $posicion) {
                $da = $this->loQueDanDe($idArticulo, array($posicion), $hermanas, $cantidades);
                if ($da > 0) {
                    $salen[] = $this->numeroLegible($da) . ' ' . $linea['unidad'] . ' de «' . $hermanas[$posicion]['nombre'] . '»';
                }
            }
            $texto = 'No sale nada de sus recetas';
            if (count($salen) > 0) {
                $texto = 'Salen ' . implode(' y ', $salen);
            }
            $aviso = $this->montarAdvertencia('warning', '«' . $linea['articulo'] . '»: no alcanza. ' . $texto . ', y faltan '
                . $this->numeroLegible($sinCubrir) . ' ' . $linea['unidad'] . '.');
        }

        return $aviso;
    }

    private function laQueAlcanza($linea, $posiciones, $falta, $version, $hermanas, $cantidades, $partida, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // De varias recetas que dan un producto que no alcanza, sin saber cuál se usa: la única en la que cabe la
        // cantidad que lo cubre. Si cabe en varias, lo que se dice para que elija la persona.
        // @ Parametros
        //      $linea -> la línea del producto en una de las recetas.
        //      $falta -> lo que hay que sacar de él entre todas, de loQueFalta().
        // @ Devolvemos
        //      ['datos'] con la posición de la única, y ['aviso']; ['datos'] a null, ['duda'] (texto) y
        //      ['opciones'], por posición, la cantidad en las que cabe, vacío si en ninguna; o ['error'].
        $dan = $this->loQueDanDe($linea['idArticulo'], $posiciones, $hermanas, $cantidades);
        $queFalta = $this->numeroLegible(round($falta - $dan, 3)) . ' ' . $linea['unidad'];
        $alcanzan = array();
        $necesarias = array();
        $opciones = array();
        $error = null;
        foreach ($posiciones as $posicion) {
            $nombre = '«' . $hermanas[$posicion]['nombre'] . '»';
            $laPieza = $this->lineaDeLaPieza($hermanas[$posicion], $linea['idArticulo']);
            $deLasOtras = $dan - $cantidades[$posicion] * $laPieza['porUnidad'];
            $necesaria = $this->minimoRedondeado(round($falta - $deLasOtras, 3), $laPieza['porUnidad'], $linea['unidad']);
            $cabe = $this->loQueCabe($posicion, $version, $hermanas, $cantidades, $partida, $periodo, $traspaso, $consultaDeExistencias);
            if (isset($cabe['error'])) {
                $error = $cabe;
                break;
            }
            if ($necesaria <= $cabe['datos']) {
                $alcanzan[$posicion] = $nombre;
                $necesarias[$posicion] = $necesaria;
                $opciones[] = $this->numeroLegible($necesaria) . ' ' . $linea['unidad'] . ' en ' . $nombre;
            }
        }
        $respuesta = array('datos' => null, 'opciones' => $necesarias);
        if ($error !== null) {
            $respuesta = $error;
        } elseif (count($alcanzan) === 1) {
            $respuesta = array('datos' => key($alcanzan), 'aviso' => $this->montarAdvertencia('info', '«' . $linea['articulo'] . '»: con la receta ' . reset($alcanzan)
                . ', la única con producto para los ' . $queFalta . ' que faltan.'));
        } elseif (count($alcanzan) > 1) {
            $ultima = array_pop($alcanzan);
            $respuesta['duda'] = '«' . $linea['articulo'] . '» sale de ' . implode(', ', $alcanzan) . ' y ' . $ultima . ', y faltan ' . $queFalta
                . '. Escribe ' . implode(' o ', $opciones) . ', o quita la que no uses, y vuelve a calcular.';
        }

        return $respuesta;
    }

    private function laQueSeUsa($linea, $posiciones, $hermanas, $hasta, $idProveedor)
    {
        // @ Objetivo
        // De varias recetas que dan un mismo producto, la última que se aplicó. Se lee en el último albarán guardado
        // de ese proveedor, hasta el final del periodo, con el producto y una de ellas en su detalle.
        // @ Parametros
        //      $linea -> la línea del producto en una de las recetas.
        //      $posiciones -> las de esas recetas en $hermanas.
        // @ Devolvemos
        //      ['datos'] con la posición de la que se usa, o null si no se sabe, y ['aviso'] con el
        //      albarán del que se tomó; o ['error'].
        $posicionDe = array();
        foreach ($posiciones as $posicion) {
            $posicionDe[$hermanas[$posicion]['numRelacion']] = $posicion;
        }
        $sql = 'SELECT c.id, c.Numalbpro, DATE(c.Fecha) AS fecha, l.cdetalle FROM albprot c JOIN albprolinea l ON l.idalbpro = c.id'
            . " WHERE c.idProveedor = ? AND DATE(c.Fecha) <= ? AND l.idArticulo = ? AND l.estadoLinea = 'Activo' ORDER BY c.Fecha DESC, c.id DESC";
        $respuesta = $this->consultaPreparada($sql, array($idProveedor, $hasta, $linea['idArticulo']));
        if (!isset($respuesta['error'])) {
            $ultimo = null;
            $usadas = array();
            foreach ($respuesta['datos'] as $fila) {
                if (preg_match('/ · REL (\d+) v\d+\.\d+( · ENT \d+)?$/u', (string) $fila['cdetalle'], $partes) && isset($posicionDe[(int) $partes[1]])
                    && ($ultimo === null || $ultimo['id'] === $fila['id'])) {
                    $ultimo = $fila;
                    $usadas[(int) $partes[1]] = $posicionDe[(int) $partes[1]];
                }
            }
            $respuesta = array('datos' => null);
            if (count($usadas) === 1) {
                $usada = reset($usadas);
                $respuesta = array('datos' => $usada, 'aviso' => $this->montarAdvertencia('info', '«' . $linea['articulo'] . '»: con la receta «' . $hermanas[$usada]['nombre']
                    . '», como en el albarán ' . $ultimo['Numalbpro'] . ' del ' . $this->fechaLegible($ultimo['fecha']) . '.'));
            }
        }

        return $respuesta;
    }

    private function loQueFalta($idArticulo, $pedido, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que hay que sacar de un producto en el periodo: lo que salió de él más lo que piden las
        // recetas que parten de él, menos lo que tenía y lo que entró. Nunca menos de lo que piden
        // esas recetas sin lo disponible del periodo, que es de lo que se sirven: en lo que tenía
        // está la merma de las aplicaciones anteriores, que no se puede volver a usar.
        // @ Devolvemos
        //      ['datos'] con la cantidad, que puede ser negativa si sobra; o ['error'].
        $movimientos = $this->movimientosDeLaPieza($idArticulo, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
        $falta = $movimientos['salidas'] - $movimientos['saldoInicial'] - $movimientos['entradas'] + $pedido;
        $respuesta = array('datos' => round($falta, 3));
        if ($pedido > 0) {
            $lectura = $this->loDisponible($idArticulo, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
            if (isset($lectura['error'])) {
                $respuesta = $lectura;
            } else {
                $delPeriodo = 0.0;
                if ($lectura['datos']['existencias'] > 0 && $lectura['datos']['disponible'] > 0) {
                    $delPeriodo = $lectura['datos']['disponible'];
                }
                $respuesta['datos'] = round(max($falta, $pedido - $delPeriodo), 3);
            }
        }

        return $respuesta;
    }

    private function avisoDeLoPreparadoAntes($entrada, $desde)
    {
        // @ Objetivo
        // Avisar de los temporales de proveedores «Especial» con el producto de partida, del mismo
        // ejercicio y de antes del periodo: hasta que se guardan, lo que aplican no está en el saldo
        // de las piezas, y se pediría otra vez.
        // @ Devolvemos
        //      la advertencia; o null si no hay ninguno.
        $sql = 'SELECT DATE(t.Fecha) AS fecha, t.Productos FROM albproltemporales t'
            . ' JOIN proveedores p ON p.idProveedor = t.idProveedor'
            . " WHERE p.estado = 'Especial' AND DATE(t.Fecha) >= ? AND DATE(t.Fecha) < ? ORDER BY t.Fecha, t.id";
        $temporales = $this->consultaPreparada($sql, array(substr($desde, 0, 4) . '-01-01', $desde));
        $respuesta = null;
        if (isset($temporales['error'])) {
            $respuesta = $temporales['error'];
        } else {
            $fechas = array();
            foreach ($temporales['datos'] as $temporal) {
                $productos = json_decode((string) $temporal['Productos'], true);
                if (is_array($productos)) {
                    foreach ($productos as $producto) {
                        if (isset($producto['idArticulo']) && (int) $producto['idArticulo'] === (int) $entrada['idArticulo']
                            && (!isset($producto['estado']) || strtolower($producto['estado']) === 'activo')) {
                            $fechas[$temporal['fecha']] = $this->fechaLegible($temporal['fecha']);
                        }
                    }
                }
            }
            if (count($fechas) > 0) {
                $respuesta = $this->montarAdvertencia('warning', 'Hay despieces de «' . $entrada['articulo'] . '» sin guardar de antes del periodo ('
                    . implode(', ', $fechas) . '): guárdalos primero en compras y vuelve a calcular.');
            }
        }

        return $respuesta;
    }

    private function hermanasDeLaPeticion($peticion, $version, $entrada, $fechaDeLaVersion)
    {
        // @ Objetivo
        // Las recetas añadidas que llegan en la petición, cada una con la versión que se aplica, si de
        // verdad se pueden añadir: se vuelven a buscar las de la elegida (hermanas()), y no se admite
        // una que no está entre ellas, repetida o la propia elegida. Dónde cuelga cada una lo decide
        // colocarRecetas().
        // @ Devolvemos
        //      ['datos'] con, por receta, numRelacion, nombre, version, el producto que entra (idEntrada,
        //      entrada y unidad), lo que toma ('generado', 'disponible', 'vendido' o 'escrita'; vacío, la
        //      primera del producto toma lo generado), la cantidad como se escribió (escrita), precios, ajustePeso y
        //      ajusteValor; o ['error'].
        $pedidas = array();
        if (isset($peticion['hermanas'])) {
            $pedidas = $peticion['hermanas'];
        }
        $noVale = array('error' => $this->montarAdvertencia('warning', 'Alguna receta añadida no es hermana de «' . $this->nombreDeLaReceta($version)
            . '» ni parte de uno de sus derivados, está repetida o no es válida: quítala del árbol y vuelve a calcular.'));
        if (!is_array($pedidas)) {
            return $noVale;
        }
        $respuesta = array('datos' => array());
        if (count($pedidas) > 0) {
            $validas = $this->hermanas($version['numRelacion']);
            if (isset($validas['error'])) {
                return $validas;
            }
            $nombres = array();
            foreach ($validas['datos'] as $hermana) {
                $nombres[$hermana['numRelacion']] = $hermana['nombre'];
            }
            foreach ($pedidas as $pedida) {
                $numero = '';
                if (is_array($pedida) && isset($pedida['numRelacion'])) {
                    $numero = (string) $pedida['numRelacion'];
                }
                if (!ctype_digit($numero) || !isset($nombres[(int) $numero])) {
                    return $noVale;
                }
                foreach ($respuesta['datos'] as $yaLeida) {
                    if ($yaLeida['numRelacion'] === (int) $numero) {
                        return $noVale;
                    }
                }
                $suVersion = $this->versionAplicable((int) $numero, $fechaDeLaVersion);
                if (isset($suVersion['error'])) {
                    return $suVersion;
                }
                $leida = array('numRelacion' => (int) $numero, 'nombre' => $nombres[(int) $numero], 'version' => $suVersion['datos'],
                    'idEntrada' => 0, 'entrada' => '', 'unidad' => '', 'toma' => '', 'escrita' => '', 'precios' => array(), 'ajustePeso' => '', 'ajusteValor' => '');
                foreach ($suVersion['datos']['lineas'] as $linea) {
                    if ($linea['sentido'] === 'entrada') {
                        $leida['idEntrada'] = (int) $linea['idArticulo'];
                        $leida['entrada'] = $linea['articulo'];
                        $leida['unidad'] = $linea['unidad'];
                    }
                }
                if (isset($pedida['toma']) && in_array($pedida['toma'], array('generado', 'disponible', 'vendido', 'escrita'), true)) {
                    $leida['toma'] = $pedida['toma'];
                } elseif (isset($peticion['cantidades']) && $peticion['cantidades'] === 'vendido') {
                    $leida['toma'] = 'vendido';
                }
                // Otra receta del producto de partida solo toma lo vendido o lo escrito.
                if ($leida['idEntrada'] === (int) $entrada['idArticulo'] && $leida['toma'] !== 'vendido') {
                    $leida['toma'] = 'escrita';
                }
                foreach (array('cantidad' => 'escrita', 'ajustePeso' => 'ajustePeso', 'ajusteValor' => 'ajusteValor') as $campo => $clave) {
                    if (isset($pedida[$campo]) && !is_array($pedida[$campo])) {
                        $leida[$clave] = (string) $pedida[$campo];
                    }
                }
                if (isset($pedida['precios']) && is_array($pedida['precios'])) {
                    $leida['precios'] = $pedida['precios'];
                }
                $ajuste = $this->ajusteDeLaReceta($suVersion['datos'], $leida['ajustePeso'], $leida['ajusteValor']);
                $leida['ajustePeso'] = $ajuste['peso'];
                $leida['ajusteValor'] = $ajuste['valor'];
                $respuesta['datos'][] = $leida;
            }
        }

        return $respuesta;
    }

    private function ajusteDeLaReceta($version, $peso, $valor)
    {
        // @ Objetivo
        // El ajuste con que se reparte una receta: el escrito en la pantalla, que vale solo para esa vez,
        // o, si no llega ninguno, el de la versión que se aplica.
        // @ Devolvemos
        //      (array) peso y valor, que suman 2; el escrito lo comprueba escandallo().
        if ((string) $peso === '' && (string) $valor === '') {
            $peso = (float) $version['ajustePeso'];
            $valor = 2 - $peso;
        }

        return array('peso' => $peso, 'valor' => $valor);
    }

    private function recetasCalculadas($recetas, $costeDePartida)
    {
        // @ Objetivo
        // El escandallo de cada receta que entra, con sus precios escritos y su ajuste; la que no
        // entra queda con el escandallo vacío. Si a alguna le falta un precio de mercado, se
        // calculan antes todas, para devolver a la vez las piezas de cada una con el que falta.
        // @ Devolvemos
        //      ['datos'] con las recetas y su escandallo, y ['avisos'] de los escandallos; o ['error'],
        //      con ['sinPrecio'] —por receta, su nombre y sus piezas— si faltan precios.
        $avisos = array();
        $sinPrecio = array();
        $error = null;
        foreach ($recetas as $posicion => $receta) {
            $recetas[$posicion]['escandallo'] = null;
            $recetas[$posicion]['costeDePartida'] = round((float) $costeDePartida, 4);
            if ($receta['cantidad'] > 0) {
                $salidas = array();
                foreach ($receta['version']['lineas'] as $linea) {
                    if ($linea['sentido'] === 'salida') {
                        $salidas[] = (int) $linea['idArticulo'];
                    }
                }
                $medias = $this->preciosDeMercado($salidas);
                if (isset($medias['error'])) {
                    return $medias;
                }
                $escandallo = $this->escandallo($receta['version'], $receta['cantidad'], $costeDePartida, $receta['precios'], $medias['datos'], $receta['ajustePeso'], $receta['ajusteValor']);
                $escandallo = $this->conPvpYFecha($escandallo, $medias['fechas']);
                if (isset($escandallo['error'])) {
                    if ($posicion > 0 || $receta['deDerivado'] !== null) {
                        $escandallo['error']['mensaje'] = '«' . $receta['nombre'] . '»: ' . $escandallo['error']['mensaje'];
                    }
                    if (!isset($escandallo['piezasSinPrecio'])) {
                        return $escandallo;
                    }
                    if ($error === null) {
                        $error = $escandallo['error'];
                    } else {
                        $error['mensaje'] .= ' ' . $escandallo['error']['mensaje'];
                    }
                    $sinPrecio[$receta['numRelacion']] = array('nombre' => $receta['nombre'], 'piezas' => $escandallo['piezasSinPrecio']);
                    continue;
                }
                $recetas[$posicion]['escandallo'] = $escandallo['datos'];
                foreach ($escandallo['avisos'] as $aviso) {
                    if ($posicion > 0 || $receta['deDerivado'] !== null) {
                        $aviso['mensaje'] = '«' . $receta['nombre'] . '»: ' . $aviso['mensaje'];
                    }
                    $avisos[] = $aviso;
                }
            }
        }

        if ($error !== null) {
            return array('error' => $error, 'sinPrecio' => $sinPrecio);
        }

        return array('datos' => $recetas, 'avisos' => $avisos);
    }

    private function recetaDeLaLista($relacion, $origen)
    {
        // @ Objetivo
        // Una receta de la lista de las que se pueden añadir, con lo que necesita la pantalla.
        $nombre = $relacion['entrada'];
        if ($relacion['nombre'] !== null && $relacion['nombre'] !== '') {
            $nombre = $relacion['nombre'];
        }

        return array('numRelacion' => $relacion['numRelacion'], 'nombre' => $nombre, 'entrada' => $relacion['entrada'],
            'idEntrada' => $relacion['idEntrada'], 'salidas' => $relacion['idSalidas'], 'piezas' => $relacion['piezas'], 'origen' => $origen,
            'ajustePeso' => $relacion['ajustePeso']);
    }

    private function colocarRecetas($version, $entrada, $anadidas)
    {
        // @ Objetivo
        // Dónde cuelga cada receta añadida y en qué orden se calcula. Un producto está en el árbol si
        // es el de partida o sale de la elegida o de una receta ya colocada; una receta se coloca si su
        // producto de entrada está en el árbol con su misma unidad. La que no se puede colocar, o un
        // producto que vuelve a ser origen de sí mismo, rechazan la petición. Cada derivado va
        // después de todas las recetas que lo generan.
        // @ Devolvemos
        //      ['datos'] con raiz —las posiciones de las recetas del producto de partida— y derivados
        //      —por derivado, en el orden del cálculo, idArticulo y las posiciones de sus recetas—; o
        //      ['error'].
        $idRaiz = (int) $entrada['idArticulo'];
        $enElArbol = array();
        $aristas = array();
        foreach ($version['lineas'] as $linea) {
            $enElArbol[(int) $linea['idArticulo']] = $linea['unidad'];
            if ($linea['sentido'] === 'salida') {
                $aristas[$idRaiz][] = (int) $linea['idArticulo'];
            }
        }
        $colocadas = array();
        $hayCambio = true;
        while ($hayCambio) {
            $hayCambio = false;
            foreach ($anadidas as $posicion => $anadida) {
                if (!isset($colocadas[$posicion]) && isset($enElArbol[$anadida['idEntrada']]) && $enElArbol[$anadida['idEntrada']] === $anadida['unidad']) {
                    $colocadas[$posicion] = true;
                    $hayCambio = true;
                    foreach ($anadida['version']['lineas'] as $linea) {
                        if ($linea['sentido'] === 'salida') {
                            $aristas[$anadida['idEntrada']][] = (int) $linea['idArticulo'];
                            if (!isset($enElArbol[(int) $linea['idArticulo']])) {
                                $enElArbol[(int) $linea['idArticulo']] = $linea['unidad'];
                            }
                        }
                    }
                }
            }
        }
        foreach ($anadidas as $posicion => $anadida) {
            if (!isset($colocadas[$posicion])) {
                return array('error' => $this->montarAdvertencia('warning', '«' . $anadida['nombre'] . '» no parte de ningún producto del árbol, o lo hace en otra unidad: '
                    . 'añade antes la receta de la que sale su producto, o quítala, y vuelve a calcular.'));
            }
        }
        $estado = array();
        if ($this->hayCiclo($aristas, $idRaiz, $estado)) {
            return array('error' => $this->montarAdvertencia('warning', 'Las recetas añadidas forman un ciclo: un producto vuelve a salir de lo que se hace con él. '
                . 'Quita la receta que lo cierra y vuelve a calcular.'));
        }

        $raiz = array();
        $pendientes = array();
        foreach ($anadidas as $posicion => $anadida) {
            if ($anadida['idEntrada'] === $idRaiz) {
                $raiz[] = $posicion;
            } else {
                $pendientes[$anadida['idEntrada']][] = $posicion;
            }
        }
        // Las recetas que generan cada producto: la elegida, con la marca -1, y las añadidas.
        $generan = array();
        foreach ($version['lineas'] as $linea) {
            if ($linea['sentido'] === 'salida') {
                $generan[(int) $linea['idArticulo']][] = -1;
            }
        }
        foreach ($anadidas as $posicion => $anadida) {
            foreach ($anadida['version']['lineas'] as $linea) {
                if ($linea['sentido'] === 'salida') {
                    $generan[(int) $linea['idArticulo']][] = $posicion;
                }
            }
        }
        $calculadas = array(-1 => true);
        foreach ($raiz as $posicion) {
            $calculadas[$posicion] = true;
        }
        $derivados = array();
        $hayCambio = true;
        while (count($pendientes) > 0 && $hayCambio) {
            $hayCambio = false;
            foreach ($pendientes as $idDerivado => $posiciones) {
                $listo = true;
                foreach ($generan[$idDerivado] as $generadora) {
                    if (!isset($calculadas[$generadora])) {
                        $listo = false;
                    }
                }
                if ($listo) {
                    $derivados[] = array('idArticulo' => $idDerivado, 'posiciones' => $posiciones);
                    foreach ($posiciones as $posicion) {
                        $calculadas[$posicion] = true;
                    }
                    unset($pendientes[$idDerivado]);
                    $hayCambio = true;
                }
            }
        }

        return array('datos' => array('raiz' => $raiz, 'derivados' => $derivados));
    }

    private function hayCiclo($aristas, $producto, &$estado)
    {
        // @ Objetivo
        // Si desde un producto se vuelve a él por las recetas del árbol. $estado marca cada producto
        // como en camino (1) o ya recorrido (2).
        $estado[$producto] = 1;
        if (isset($aristas[$producto])) {
            foreach ($aristas[$producto] as $siguiente) {
                if (isset($estado[$siguiente]) && $estado[$siguiente] === 1) {
                    return true;
                }
                if (!isset($estado[$siguiente]) && $this->hayCiclo($aristas, $siguiente, $estado)) {
                    return true;
                }
            }
        }
        $estado[$producto] = 2;

        return false;
    }

    private function recetasDelDerivado($grupo, $anadidas, $calculadas, $costesDeLoGuardado, $loQueSobro, $periodo, $traspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Las recetas de un derivado, calculadas: lo generado de él en las recetas ya calculadas, a
        // la media de sus costes; lo disponible, lo generado más lo del periodo y, si para lo vendido no
        // alcanza, lo que sobró del mes anterior; el reparto entre sus recetas y su coste de partida.
        // @ Parametros
        //      $costesDeLoGuardado -> los de costesDeLasPiezas(): el coste de lo que entra por encima de
        //                   lo generado; el de la ficha, si el derivado no está.
        //      $loQueSobro -> por producto, lo del mes anterior que se puede usar; null para contarlo.
        // @ Devolvemos
        //      ['datos'] con recetas —las del derivado, calculadas— y derivado —idArticulo, articulo,
        //      unidad, generado, delPeriodo, deLoQueSobro, disponible, aplicado, costeDelEscandallo, costeDePartida y
        //      origenDelCoste: escandallo, despieces o ficha—, y ['avisos']; o ['error'].
        $idDerivado = $grupo['idArticulo'];
        $primera = $anadidas[$grupo['posiciones'][0]];
        $derivado = array('articulo' => $primera['entrada'], 'unidad' => $primera['unidad']);
        $generado = 0.0;
        $valor = 0.0;
        foreach ($calculadas as $receta) {
            if ($receta['escandallo'] !== null) {
                foreach ($receta['escandallo']['piezas'] as $pieza) {
                    if ($pieza['idArticulo'] === $idDerivado) {
                        $generado += $pieza['cantidad'];
                        $valor += $pieza['cantidad'] * $pieza['costeUnidad'];
                        $derivado['articulo'] = $pieza['articulo'];
                    }
                }
            }
        }
        $generado = round($generado, 3);
        $lectura = $this->loDisponible($idDerivado, $periodo['desde'], $periodo['hasta'], $traspaso, $consultaDeExistencias);
        if (isset($lectura['error'])) {
            return $lectura;
        }
        $delPeriodo = 0.0;
        if ($lectura['datos']['existencias'] > 0 && $lectura['datos']['disponible'] > 0) {
            $delPeriodo = $lectura['datos']['disponible'];
        }
        $disponible = round($generado + $delPeriodo, 3);
        $escritas = array();
        $suyas = array();
        foreach ($grupo['posiciones'] as $posicion) {
            $escrita = $this->cantidadEscrita($anadidas[$posicion]['escrita'], $derivado['unidad']);
            if (isset($escrita['error'])) {
                return $escrita;
            }
            $escritas[] = $escrita['datos'];
            $suyas[] = $anadidas[$posicion];
        }
        $aMano = $escritas;
        // Lo que se vendió del derivado tal cual no entra en las recetas que toman lo vendido.
        $libre = $disponible;
        if (in_array('vendido', array_column($suyas, 'toma'), true)) {
            $libre = round($generado + $this->sinLoVendido($idDerivado, $delPeriodo, $periodo, $traspaso, $consultaDeExistencias), 3);
        }
        $sinAlcanzar = $this->loQueNoAlcanza($escritas, $suyas, $libre);
        $sobro = array('datos' => 0.0);
        if (isset($loQueSobro[$idDerivado])) {
            $sobro['datos'] = $loQueSobro[$idDerivado];
        } elseif ($loQueSobro === null && $sinAlcanzar > self::RESTO_DE_REDONDEO) {
            $sobro = $this->loQueSobro($idDerivado, $periodo, $traspaso, $consultaDeExistencias);
        }
        if (isset($sobro['error'])) {
            return $sobro;
        }
        $deLoQueSobro = min($sobro['datos'], $sinAlcanzar);
        $libre = round($libre + $deLoQueSobro, 3);
        $disponible = round($disponible + $deLoQueSobro, 3);
        $escritas = $this->conLasCalculadas($escritas, $suyas, $libre);
        // Las que quedan se sirven en su orden: cada una, de lo que dejan las demás.
        foreach ($suyas as $orden => $suya) {
            if ($escritas[$orden] === null && $suya['toma'] === 'generado') {
                $escritas[$orden] = max(0.0, round($generado - array_sum($escritas), 3));
            } elseif ($escritas[$orden] === null && $suya['toma'] === 'disponible') {
                $escritas[$orden] = max(0.0, round($disponible - array_sum($escritas), 3));
            } elseif ($escritas[$orden] === null && $suya['toma'] === 'escrita') {
                $escritas[$orden] = 0.0;
            }
        }
        if ($loQueSobro !== null) {
            $escritas = $this->sinElResto($escritas, $disponible, array_sum(array_column($suyas, 'deAntes')) + self::RESTO_DE_REDONDEO);
        }
        $reparto = $this->repartoDelDerivado($escritas, $generado, $disponible, $derivado);
        if (isset($reparto['error'])) {
            return $reparto;
        }
        foreach ($reparto['datos'] as $orden => $cantidad) {
            if ($aMano[$orden] === null && $cantidad <= self::RESTO_DE_REDONDEO) {
                $reparto['datos'][$orden] = 0.0;
            }
        }
        $aplicado = round(array_sum($reparto['datos']), 3);
        $costeDelEscandallo = 0.0;
        if ($generado > 0) {
            $costeDelEscandallo = $valor / $generado;
        }
        $costeDeLoDeMas = null;
        $origenDelCoste = 'escandallo';
        if ($aplicado > $generado + 0.0000001) {
            if (isset($costesDeLoGuardado[$idDerivado])) {
                $costeDeLoDeMas = $costesDeLoGuardado[$idDerivado];
                $origenDelCoste = 'despieces';
            } else {
                $coste = $this->costeDePartida($idDerivado);
                if (isset($coste['error'])) {
                    return $coste;
                }
                $costeDeLoDeMas = $coste['datos']['coste'];
                $origenDelCoste = 'ficha';
            }
        }
        $costeDePartida = $this->costeDelDerivado($generado, $costeDelEscandallo, $aplicado, $costeDeLoDeMas);
        $recetas = array();
        foreach ($grupo['posiciones'] as $orden => $posicion) {
            $receta = $anadidas[$posicion];
            $receta['cantidad'] = $reparto['datos'][$orden];
            $receta['deDerivado'] = $idDerivado;
            $recetas[] = $receta;
        }
        $calculo = $this->recetasCalculadas($recetas, (float) $costeDePartida);
        if (isset($calculo['error'])) {
            return $calculo;
        }

        return array('datos' => array('recetas' => $calculo['datos'], 'derivado' => array('idArticulo' => $idDerivado, 'articulo' => $derivado['articulo'],
            'unidad' => $derivado['unidad'], 'generado' => $generado, 'delPeriodo' => round($delPeriodo, 3), 'deLoQueSobro' => $deLoQueSobro, 'disponible' => $disponible, 'aplicado' => $aplicado,
            'costeDelEscandallo' => round($costeDelEscandallo, 4), 'costeDePartida' => $costeDePartida, 'origenDelCoste' => $origenDelCoste)), 'avisos' => $calculo['avisos']);
    }

    private function entradasConSuParte($entradas, $cantidad, $unidad)
    {
        // @ Objetivo
        // Las entradas del mes con lo que trajo cada una, si está citada por un albarán preparado por
        // entradas, y la parte de la cantidad que le toca a cada una que no lo está.
        // @ Parametros
        //      $entradas -> las del periodo, de cuentaPorEntrada().
        // @ Devolvemos
        //      ['datos'] con numero, fecha, trajo, citada y parte, y ['avisos']; o ['error'].
        $quedan = array();
        $yaCitadas = array();
        $conParte = array();
        foreach ($entradas as $posicion => $una) {
            if ($una['citada']) {
                $yaCitadas[] = $una['numero'];
            } else {
                $quedan[$posicion] = $una['queda'];
            }
            $conParte[$posicion] = array('numero' => $una['numero'], 'fecha' => $una['fecha'], 'trajo' => $una['trajo'], 'citada' => $una['citada'], 'parte' => 0.0);
        }
        if (count($quedan) === 0) {
            $respuesta = array('error' => $this->montarAdvertencia('danger', 'No hay albaranes de entrada que repartir en el mes: ninguno o todos ya aplicados por entradas. '
                . 'Quita la opción para aplicar el mes en un albarán.'));
        } else {
            $partes = $this->repartoEntreEntradas($cantidad, array_values($quedan), $unidad);
            foreach (array_keys($quedan) as $orden => $posicion) {
                $conParte[$posicion]['parte'] = $partes[$orden];
            }
            $respuesta = array('datos' => $conParte, 'avisos' => array());
            if (count($yaCitadas) > 0) {
                $respuesta['avisos'][] = $this->montarAdvertencia('warning', 'Las entradas ' . implode(', ', $yaCitadas)
                    . ' ya están aplicadas por entradas: no se reparten de nuevo, y lo que se aplica se reparte entre las demás.');
            }
        }

        return $respuesta;
    }

    private function entradasCitadas($idArticulo, $desde, $hasta)
    {
        // @ Objetivo
        // Las entradas que cita alguna línea del producto, en un albarán de proveedor que cuenta para lo
        // disponible o en un temporal, del periodo, si el producto no sale de ese despiece (entradaDeLaLinea()).
        // @ Devolvemos
        //      ['datos'] con los números citados como claves; o ['error'].
        $citadas = array();
        $sql = 'SELECT l.idalbpro, l.cdetalle FROM albprolinea l JOIN albprot c ON c.id = l.idalbpro'
            . " WHERE l.idArticulo = ? AND l.estadoLinea = 'Activo' AND l.cdetalle LIKE ?"
            . " AND c.estado IN ('Guardado', 'Facturado', 'Exportado', 'Importado', 'Sin Guardar') AND DATE(c.Fecha) BETWEEN ? AND ?";
        $lineas = $this->consultaPreparada($sql, array((int) $idArticulo, '% · ENT %', $desde, $hasta));
        if (isset($lineas['error'])) {
            return $lineas;
        }
        $temporales = $this->consultaPreparada('SELECT id, Productos FROM albproltemporales WHERE DATE(Fecha) BETWEEN ? AND ?', array($desde, $hasta));
        if (isset($temporales['error'])) {
            return $temporales;
        }
        $loDan = $this->despiecesQueLoDan($idArticulo, $desde, $hasta);
        if (isset($loDan['error'])) {
            return $loDan;
        }
        $entradas = array();
        foreach ($lineas['datos'] as $linea) {
            $entradas[] = $this->entradaDeLaLinea('albaran-' . $linea['idalbpro'], (string) $linea['cdetalle'], $loDan['datos']);
        }
        foreach ($temporales['datos'] as $temporal) {
            $productos = json_decode((string) $temporal['Productos'], true);
            if (is_array($productos)) {
                foreach ($productos as $producto) {
                    if (isset($producto['idArticulo']) && (int) $producto['idArticulo'] === (int) $idArticulo
                        && (!isset($producto['estado']) || strtolower($producto['estado']) === 'activo') && isset($producto['cdetalle'])) {
                        $entradas[] = $this->entradaDeLaLinea('temporal-' . $temporal['id'], (string) $producto['cdetalle'], $loDan['datos']);
                    }
                }
            }
        }
        foreach ($entradas as $entrada) {
            if ($entrada !== null) {
                $citadas[$entrada] = true;
            }
        }

        return array('datos' => $citadas);
    }

    private function nombreDeLaReceta($version)
    {
        // @ Objetivo
        // El nombre con que se enseña una receta: el de la relación o, sin él, el del producto que
        // entra.
        $nombre = '';
        foreach ($version['lineas'] as $linea) {
            if ($linea['sentido'] === 'entrada') {
                $nombre = $linea['articulo'];
            }
        }
        if (isset($version['nombre']) && $version['nombre'] !== null && $version['nombre'] !== '') {
            $nombre = $version['nombre'];
        }

        return $nombre;
    }

    private function lecturaDeLaLinea($idArticulo, $detalle)
    {
        // @ Objetivo
        // Leer en el detalle de una línea la aplicación que la dejó. El de las líneas que deja la
        // aplicación termina en « · REL <número> v<versión>»: si el producto sale en esa versión de
        // la relación, es un derivado; si entra, se aplicó con ella y sacó lo despiezado entre el
        // rendimiento de esa versión. Una línea sin esa etiqueta, o con una relación que no lleva el
        // producto, cuenta como aplicada y saca su cantidad.
        // @ Devolvemos
        //      ['datos'] con derivado (bool) y rendimiento; o ['error'].
        $respuesta = array('datos' => array('derivado' => false, 'rendimiento' => 1.0));
        // Tras la versión puede ir la entrada de la que sale la línea (« · ENT <número>»).
        if (preg_match('/ · REL (\d+) v(\d+\.\d+)( · ENT \d+)?$/u', $detalle, $partes)) {
            $sql = 'SELECT l.idArticulo, l.sentido, l.cantidad FROM relaciones r JOIN relacionesLineas l ON l.idRelacion = r.id'
                . " WHERE r.numRelacion = ? AND r.version = ? AND l.estado = 'Activo'";
            $leido = $this->consultaPreparada($sql, array((int) $partes[1], $partes[2]));
            if (isset($leido['error'])) {
                $respuesta = $leido;
            } else {
                $sentido = '';
                foreach ($leido['datos'] as $linea) {
                    if ((int) $linea['idArticulo'] === (int) $idArticulo) {
                        $sentido = $linea['sentido'];
                    }
                }
                if ($sentido === 'salida') {
                    $respuesta['datos']['derivado'] = true;
                } elseif ($sentido === 'entrada') {
                    $respuesta['datos']['rendimiento'] = $this->rendimiento($leido['datos']);
                }
            }
        }

        return $respuesta;
    }

    private function lineaDeCompras($idArticulo, $unidades, $coste, $articulos, $fila, $etiqueta = '')
    {
        // @ Objetivo
        // Una línea con los campos con que compras guarda las suyas.
        $nombre = '';
        $referencia = '';
        $codigo = '';
        $iva = 0.0;
        if (isset($articulos[$idArticulo])) {
            $nombre = (string) $articulos[$idArticulo]['articulo_name'];
            $referencia = (string) $articulos[$idArticulo]['crefTienda'];
            $codigo = (string) $articulos[$idArticulo]['codBarras'];
            $iva = (float) $articulos[$idArticulo]['iva'];
        }

        return array(
            'ccodbar' => $codigo,
            'cdetalle' => mb_substr($nombre, 0, 100 - mb_strlen($etiqueta)) . $etiqueta,
            'cref' => $referencia,
            'ref_prov' => '',
            'estado' => 'Activo',
            'idArticulo' => (int) $idArticulo,
            'importe' => $unidades * $coste,
            'iva' => $iva,
            'ncant' => $unidades,
            'nfila' => $fila,
            'nunidades' => $unidades,
            'ultimoCoste' => $coste,
        );
    }

    private function unidadComun($lineas)
    {
        // @ Objetivo
        // La unidad de todas las líneas activas, o cadena vacía si no es la misma en todas.
        $unidad = null;
        foreach ($lineas as $linea) {
            if (!isset($linea['estado']) || $linea['estado'] === 'Activo') {
                if ($unidad === null) {
                    $unidad = (string) $linea['unidad'];
                } elseif ($unidad !== (string) $linea['unidad']) {
                    $unidad = '';
                }
            }
        }

        return (string) $unidad;
    }

    private function movimientosDeLaPieza($idArticulo, $desde, $hasta, $idProveedorTraspaso, $consultaDeExistencias)
    {
        // @ Objetivo
        // Lo que tenía una pieza al empezar el periodo y lo que entró y salió de ella en él. El saldo
        // inicial son sus movimientos desde el 1 de enero hasta la víspera, sin proveedor de traspaso;
        // si el periodo empieza el 1 de enero con proveedor de traspaso, la apertura, que el periodo
        // deja fuera.
        // @ Devolvemos
        //      (array) saldoInicial, entradas y salidas.
        $traspaso = (int) $idProveedorTraspaso;
        $inicio = substr($desde, 0, 4) . '-01-01';
        $vispera = date('Y-m-d', strtotime($desde . ' -1 day'));
        $saldoInicial = 0.0;
        if ($desde > $inicio) {
            $saldoInicial = $this->sumaDeUnidades($consultaDeExistencias->lineasDeAlbaranDeProveedor($idArticulo, $inicio, $vispera, 0))
                - $this->sumaDeUnidades($consultaDeExistencias->lineasDeTicket($idArticulo, $inicio, $vispera))
                - $this->sumaDeUnidades($consultaDeExistencias->lineasDeAlbaranDeCliente($idArticulo, $inicio, $vispera));
        } elseif ($traspaso > 0) {
            // La apertura del ejercicio: lo que el periodo deja fuera de su primer día.
            $saldoInicial = $this->sumaDeUnidades($consultaDeExistencias->lineasDeAlbaranDeProveedor($idArticulo, $desde, $desde, 0))
                - $this->sumaDeUnidades($consultaDeExistencias->lineasDeAlbaranDeProveedor($idArticulo, $desde, $desde, $traspaso));
        }

        return array(
            'saldoInicial' => round($saldoInicial, 3),
            'entradas' => round($this->sumaDeUnidades($consultaDeExistencias->lineasDeAlbaranDeProveedor($idArticulo, $desde, $hasta, $traspaso)), 3),
            'salidas' => round($this->sumaDeUnidades($consultaDeExistencias->lineasDeTicket($idArticulo, $desde, $hasta))
                + $this->sumaDeUnidades($consultaDeExistencias->lineasDeAlbaranDeCliente($idArticulo, $desde, $hasta)), 3),
        );
    }

    private function minimoRedondeado($falta, $porUnidad, $unidad)
    {
        // @ Objetivo
        // Lo que tendría que entrar en una receta para cubrir lo que le falta a una pieza: hacia
        // arriba, al gramo, o a la unidad si va por unidades; 0 si no le falta nada.
        $minimo = 0.0;
        if ($falta > 0 && $porUnidad > 0) {
            if ($unidad === 'ud') {
                $minimo = ceil($falta / $porUnidad - 0.000001);
            } else {
                $minimo = ceil($falta / $porUnidad * 1000 - 0.000001) / 1000;
            }
        }

        return (float) $minimo;
    }

    private function sumaDeUnidades($lineas)
    {
        // @ Objetivo
        // La suma con signo de las unidades de unas líneas de la comprobación de existencias.
        $suma = 0.0;
        foreach ($lineas as $linea) {
            $suma += (float) $linea['nunidades'];
        }

        return $suma;
    }

    private function fechaLegible($fecha)
    {
        return date('d-m-Y', strtotime($fecha));
    }

    private function numeroLegible($numero)
    {
        return str_replace('.', ',', (string) round($numero, 3));
    }
}
