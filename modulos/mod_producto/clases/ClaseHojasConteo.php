<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';

// @ Objetivo
// La hoja de conteo: una lista de productos para contar, guardada como un documento en dos tablas,
// `stocksRegularizaciont` —la hoja— y `stocksRegularizacion` —sus productos—. Se crea, se rellena y
// se da por terminada. Contar no cambia el stock del programa: el stock de cada producto se copia
// al empezar el conteo, como la hoja de conteo de POSStock al generarse.
//
// Estados de la hoja: En creación, En conteo, Contada, Anulada. De cada producto: Sin contar, Contado, Borrado.
class ClaseHojasConteo extends TFModelo
{
    const HOJA_EN_CREACION = 'En creación';
    const HOJA_EN_CONTEO = 'En conteo';
    const HOJA_CONTADA = 'Contada';
    const HOJA_ANULADA = 'Anulada';
    // Los motivos de un aplicado: por qué se corrige el stock con un conteo.
    const ORIGENES_APLICADO = array('Directo', 'Validación', 'Investigación');

    public function hoja($id)
    {
        // @ Objetivo
        // Leer la hoja, con el nombre de quien la creó.
        // @ Devolvemos
        //      array con la fila de la hoja, o null si no existe.
        $filas = $this->consulta(
            'SELECT t.*, u.nombre AS creadoPor FROM stocksRegularizaciont t LEFT JOIN usuarios u ON u.id = t.idUsuario WHERE t.id = ?',
            array((int) $id)
        );
        return empty($filas['datos']) ? null : $filas['datos'][0];
    }

    public function productos($id)
    {
        // @ Objetivo
        // Los productos de la hoja que no están borrados, con su nombre y si su conteo ya se aplicó, en el orden en que
        // se pusieron.
        $filas = $this->consulta(
            'SELECT r.*, a.articulo_name, (SELECT COUNT(*) FROM stocksRegularizacion ap WHERE ap.idConteo = r.id) AS aplicado'
            . ' FROM stocksRegularizacion r'
            . ' JOIN articulos a ON a.idArticulo = r.idArticulo'
            . ' WHERE r.idstocksRegularizaciont = ? AND r.estado <> ? ORDER BY r.id',
            array((int) $id, K_STOCKREGULARIZACION_ESTADO_BORRADO)
        );
        return empty($filas['datos']) ? array() : $filas['datos'];
    }

    public function hojas($filtro = '', $filtroParams = array(), $limite = '')
    {
        // @ Objetivo
        // Las hojas, la más reciente primero, con cuántos productos tienen y cuántos están contados.
        // @ Parametros
        // $filtro, $filtroParams y $limite -> el WHERE, sus valores y el LIMIT del paginado de los listados.
        // El filtro del paginado puede traer su ORDER BY al final: va después del GROUP BY.
        $orden = ' ORDER BY t.id DESC';
        $posicion = strpos($filtro, ' ORDER BY ');
        if ($posicion !== false) {
            $orden = substr($filtro, $posicion);
            $filtro = substr($filtro, 0, $posicion);
        }
        $filas = $this->consulta(
            'SELECT t.*, SUM(r.estado <> ?) AS productos, SUM(r.estado = ?) AS contados,'
            . ' GROUP_CONCAT(CASE WHEN r.estado <> ? THEN r.idArticulo END) AS idsArticulos'
            . ' FROM stocksRegularizaciont t LEFT JOIN stocksRegularizacion r ON r.idstocksRegularizaciont = t.id '
            . $filtro . ' GROUP BY t.id' . $orden . $limite,
            array_merge(array(K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_CONTADO, K_STOCKREGULARIZACION_ESTADO_BORRADO), $filtroParams)
        );
        return empty($filas['datos']) ? array() : $filas['datos'];
    }

    public function contarHojas($filtro = '', $filtroParams = array())
    {
        // @ Objetivo
        // Cuántas hojas hay con el filtro del paginado.
        $posicion = strpos($filtro, ' ORDER BY ');
        if ($posicion !== false) {
            $filtro = substr($filtro, 0, $posicion);
        }
        $filas = $this->consulta('SELECT COUNT(*) AS total FROM stocksRegularizaciont t ' . $filtro, $filtroParams);
        return empty($filas['datos']) ? 0 : (int) $filas['datos'][0]['total'];
    }

    public function borrarAjusteAntiguo($idLinea, $texto = '', $idUsuario = 0)
    {
        // @ Objetivo
        // «Borrar ajuste antiguo» es anular el aplicado entero: deshace su efecto en el stock y guarda lo escrito.
        return $this->anularAplicado($idLinea, '', $texto, $idUsuario);
    }

    public function anularAplicado($idLinea, $unidades, $texto, $idUsuario)
    {
        // @ Objetivo
        // Anular un aplicado abierto, entero o en parte: se deshace la diferencia, no el valor —al stock de hoy se
        // le resta lo anulado—. Entero, el aplicado pasa a «Anulado» y su incidencia se resuelve con lo escrito;
        // en parte, sigue abierto con lo que queda y su incidencia recibe un paso.
        // @ Parametros
        //      $unidades -> unidades a anular con el signo del aplicado; vacío, todas las que quedan.
        //      $texto -> qué pasó; obligatorio.
        $texto = trim((string) $texto);
        if ($texto === '') {
            return $this->rechazo('Hay que escribir qué pasó.');
        }
        if (!is_numeric($idLinea) || (int) $idLinea <= 0) {
            return $this->rechazo('No existe ese aplicado.');
        }
        return $this->enTransaccion(function () use ($idLinea, $unidades, $texto, $idUsuario) {
            // Se bloquea la fila: dos personas a la vez no anulan dos veces
            $filas = $this->consulta(
                'SELECT id, idArticulo, idTienda, stockModif, anulado, estado, idstocksRegularizaciont, idIncidencia, resolucion FROM stocksRegularizacion WHERE id = ? FOR UPDATE',
                array((int) $idLinea)
            );
            if (empty($filas['datos'])) {
                return $this->rechazo('No existe ese aplicado.');
            }
            $aplicado = $filas['datos'][0];
            if ($aplicado['estado'] !== K_STOCKREGULARIZACION_ESTADO_ACTIVO || $aplicado['idstocksRegularizaciont'] !== null) {
                return $this->rechazo('Solo se anula un aplicado abierto.');
            }
            $resto = (float) $aplicado['stockModif'] - (float) $aplicado['anulado'];
            if (trim((string) $unidades) === '') {
                $anular = $resto;
            } elseif (!is_numeric($unidades)) {
                return $this->rechazo('Las unidades a anular no son un número.');
            } else {
                $anular = (float) $unidades;
            }
            if ($anular * $resto <= 0) {
                return $this->rechazo('Las unidades a anular tienen que ser del mismo signo que el aplicado.');
            }
            if (abs($anular) > abs($resto) + 0.0005) {
                return $this->rechazo('No se anula más de lo que queda del aplicado.');
            }
            $entero = abs($anular - $resto) < 0.0005;
            $anulado = (float) $aplicado['anulado'] + $anular;
            $resolucion = trim((string) $aplicado['resolucion'] . "\n" . $texto);
            $estado = $entero ? K_STOCKREGULARIZACION_ESTADO_ANULADO : K_STOCKREGULARIZACION_ESTADO_ACTIVO;
            $escrito = $this->consultaDML(
                'UPDATE stocksRegularizacion SET anulado = ?, estado = ?, resolucion = ?, actualizado_en = NOW() WHERE id = ?',
                array($anulado, $estado, $resolucion, (int) $idLinea)
            );
            $stock = $this->consultaDML(
                'UPDATE articulosStocks SET stockOn = stockOn - ?, fechaRegularizacion = NOW(), usuarioRegularizacion = ? WHERE idArticulo = ? AND idTienda = ?',
                array($anular, (int) $idUsuario, (int) $aplicado['idArticulo'], (int) $aplicado['idTienda'])
            );
            if ($escrito === false || $stock === false) {
                return false;
            }
            if (!empty($aplicado['idIncidencia'])) {
                $mensaje = $entero ? 'Anulado el aplicado: ' . $texto : 'Anuladas ' . $anular . ' unidades del aplicado: ' . $texto;
                $incidencias = new ClaseIncidencia(parent::getDbo());
                $paso = $incidencias->addIncidencia('mod_producto', '{}', $mensaje, $entero ? '1' : '0', (int) $aplicado['idIncidencia'], false, (int) $idUsuario);
                if (isset($paso['error'])) {
                    return false;
                }
            }
            return array('ok' => true);
        });
    }

    public function crear($idTienda, $idUsuario, $idsProductos, $vacia = false, $tipo = 'A mano', $porQue = array())
    {
        // @ Objetivo
        // Crear una hoja en creación, con cada producto una vez y sin contar. Vacía, como un albarán nuevo, si
        // se pide así: los productos se añaden después. Desde un informe, con su tipo y el porqué de cada
        // producto ($porQue, por su identificador).
        // @ Devolvemos
        //      array ['ok' => true, 'id' => ..] o ['ok' => false, 'motivo' => ..].
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idsProductos))));
        if (count($ids) === 0 && !$vacia) {
            return $this->rechazo('No hay productos seleccionados para la hoja de conteo.');
        }
        return $this->enTransaccion(function () use ($idTienda, $idUsuario, $ids, $tipo, $porQue) {
            $hoja = $this->consultaDML(
                'INSERT INTO stocksRegularizaciont (Fecha, idTienda, idUsuario, tipoConteo, estado) VALUES (NOW(), ?, ?, ?, ?)',
                array((int) $idTienda, (int) $idUsuario, $tipo, self::HOJA_EN_CREACION)
            );
            if ($hoja === false) {
                return false;
            }
            foreach ($ids as $idArticulo) {
                // El porqué, recortado a su columna; sin él, vacío.
                $motivo = isset($porQue[$idArticulo]) ? mb_substr(trim((string) $porQue[$idArticulo]), 0, 60) : null;
                $linea = $this->consultaDML(
                    'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, stockOperacion, estado, porQue) VALUES (?, ?, ?, ?, ?, ?)',
                    array($hoja['insert_id'], $idArticulo, (int) $idTienda, K_STOCKARTICULO_SUMA, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR, $motivo)
                );
                if ($linea === false) {
                    return false;
                }
            }
            // Su incidencia: contar la hoja, sin asignar, con la hoja como documento
            $incidencia = $this->abrirIncidencia('Contar la hoja nº ' . $hoja['insert_id'], 'hoja', $hoja['insert_id'], 0, $idUsuario);
            if ($incidencia === false) {
                return false;
            }
            $guardada = $this->consultaDML('UPDATE stocksRegularizaciont SET idIncidencia = ? WHERE id = ?', array($incidencia, $hoja['insert_id']));
            return $guardada === false ? false : array('ok' => true, 'id' => $hoja['insert_id']);
        });
    }

    public function anadir($id, $idsProductos, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Añadir productos a una hoja en creación: los que no están ya, cada uno una vez, sin contar.
        // @ Devolvemos
        //      array ['ok' => true, 'anadidos' => n] o ['ok' => false, 'motivo' => ..].
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            return $this->rechazo('Solo se añaden productos a una hoja en creación.');
        }
        $yaEstan = array_map('intval', array_column($this->productos($id), 'idArticulo'));
        $nuevos = array_values(array_diff(array_unique(array_filter(array_map('intval', (array) $idsProductos))), $yaEstan));
        if (count($nuevos) === 0) {
            return array('ok' => true, 'anadidos' => 0);
        }
        return $this->enTransaccion(function () use ($id, $nuevos, $idTienda, $idUsuario) {
            foreach ($nuevos as $idArticulo) {
                $linea = $this->consultaDML(
                    'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, stockOperacion, estado) VALUES (?, ?, ?, ?, ?)',
                    array((int) $id, $idArticulo, (int) $idTienda, K_STOCKARTICULO_SUMA, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
                );
                if ($linea === false) {
                    return false;
                }
            }
            return $this->modificada($id, $idUsuario) ? array('ok' => true, 'anadidos' => count($nuevos)) : false;
        });
    }

    public function quitar($id, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Quitar un producto de una hoja en creación: queda borrado, la fila no se borra.
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            return $this->rechazo('Solo se quitan productos de una hoja en creación.');
        }
        return $this->enTransaccion(function () use ($id, $idLinea, $idUsuario) {
            $linea = $this->consultaDML(
                'UPDATE stocksRegularizacion SET estado = ?, actualizado_en = NOW() WHERE id = ? AND idstocksRegularizaciont = ?',
                array(K_STOCKREGULARIZACION_ESTADO_BORRADO, (int) $idLinea, (int) $id)
            );
            if ($linea === false || $linea['affected_rows'] !== 1) {
                return false;
            }
            return $this->modificada($id, $idUsuario) ? array('ok' => true) : false;
        });
    }

    public function empezar($id, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Empezar el conteo: guardar la hora y el stock que tiene el programa de cada producto en
        // este momento, y pasar la hoja a conteo.
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            return $this->rechazo('Solo se empieza a contar una hoja en creación.');
        }
        if (count($this->productos($id)) === 0) {
            return $this->rechazo('La hoja no tiene productos que contar.');
        }
        return $this->enTransaccion(function () use ($id, $idTienda, $idUsuario) {
            $stock = $this->consultaDML(
                'UPDATE stocksRegularizacion r LEFT JOIN articulosStocks s ON s.idArticulo = r.idArticulo AND s.idTienda = ?'
                . ' SET r.stockActual = IFNULL(s.stockOn, 0), r.actualizado_en = NOW()'
                . ' WHERE r.idstocksRegularizaciont = ? AND r.estado = ?',
                array((int) $idTienda, (int) $id, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
            );
            $hoja = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET estado = ?, fechaInicio = NOW(), fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                array(self::HOJA_EN_CONTEO, (int) $idUsuario, (int) $id)
            );
            return ($stock === false || $hoja === false) ? false : array('ok' => true);
        });
    }

    public function guardar($id, $fechaFinal, $contados, $idUsuario)
    {
        // @ Objetivo
        // Guardar lo contado de cada producto y la hora de fin, en una hoja en conteo. Lo contado es
        // un número, cero o más, o vacío si no se contó. Si algo no vale, no se guarda nada.
        // @ Parametros
        //      $fechaFinal -> string 'AAAA-MM-DD HH:MM', o vacía.
        //      $contados -> array [idLinea => valor tecleado].
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CONTEO) {
            return $this->rechazo('Solo se guarda lo contado de una hoja en conteo.');
        }
        $fin = null;
        if (trim((string) $fechaFinal) !== '') {
            $fecha = DateTime::createFromFormat('Y-m-d H:i', trim((string) $fechaFinal));
            if ($fecha === false) {
                return $this->rechazo('La hora de fin del conteo no es una fecha y hora válida.');
            }
            $fin = $fecha->format('Y-m-d H:i:00');
        }
        $valores = array();
        foreach ((array) $contados as $idLinea => $valor) {
            $valor = str_replace(',', '.', trim((string) $valor));
            if ($valor === '') {
                $valores[(int) $idLinea] = null;
            } elseif (is_numeric($valor) && (float) $valor >= 0) {
                $valores[(int) $idLinea] = (float) $valor;
            } else {
                return $this->rechazo('Lo contado tiene que ser un número, cero o más.');
            }
        }
        return $this->enTransaccion(function () use ($id, $fin, $valores, $idUsuario) {
            // El ayudante de la base envía un null como texto vacío: el vacío va escrito en la sentencia.
            foreach ($valores as $idLinea => $valor) {
                $parametros = array($idLinea, (int) $id, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR);
                $stockFinal = 'NULL';
                if ($valor !== null) {
                    $stockFinal = '?';
                    array_unshift($parametros, $valor);
                }
                $linea = $this->consultaDML(
                    'UPDATE stocksRegularizacion SET stockFinal = ' . $stockFinal . ', actualizado_en = NOW() WHERE id = ? AND idstocksRegularizaciont = ? AND estado = ?',
                    $parametros
                );
                if ($linea === false) {
                    return false;
                }
            }
            if ($fin === null) {
                $hoja = $this->consultaDML(
                    'UPDATE stocksRegularizaciont SET fechaFinal = NULL, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                    array((int) $idUsuario, (int) $id)
                );
            } else {
                $hoja = $this->consultaDML(
                    'UPDATE stocksRegularizaciont SET fechaFinal = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                    array($fin, (int) $idUsuario, (int) $id)
                );
            }
            return $hoja === false ? false : array('ok' => true);
        });
    }

    public function terminar($id, $idUsuario)
    {
        // @ Objetivo
        // Dar la hoja por terminada: la diferencia de cada producto contado con el stock guardado al
        // empezar, quién y la hora de fin. La hoja queda contada y ya no se edita.
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CONTEO) {
            return $this->rechazo('Solo se da por terminada una hoja en conteo.');
        }
        if (empty($hoja['fechaFinal'])) {
            return $this->rechazo('Falta la hora en que acabó el conteo.');
        }
        if ($hoja['fechaFinal'] < $hoja['fechaInicio']) {
            return $this->rechazo('La hora de fin del conteo es anterior a la de inicio.');
        }
        // Con la hora de la base, la misma que escribe la de inicio: la de PHP puede ir en otra zona.
        $ahora = $this->consulta('SELECT NOW() AS ahora');
        if ($hoja['fechaFinal'] > $ahora['datos'][0]['ahora']) {
            return $this->rechazo('La hora de fin del conteo es posterior a este momento.');
        }
        $contados = 0;
        foreach ($this->productos($id) as $producto) {
            if ($producto['stockFinal'] !== null) {
                $contados++;
            }
        }
        if ($contados === 0) {
            return $this->rechazo('No hay ningún producto contado. Una hoja sin datos se anula.');
        }
        return $this->enTransaccion(function () use ($id, $idUsuario, $hoja) {
            $lineas = $this->consultaDML(
                'UPDATE stocksRegularizacion SET stockModif = stockFinal - stockActual, fechaRegularizacion = ?, idUsuario = ?, estado = ?, actualizado_en = NOW()'
                . ' WHERE idstocksRegularizaciont = ? AND estado = ? AND stockFinal IS NOT NULL',
                array($hoja['fechaFinal'], (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_CONTADO, (int) $id, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
            );
            $estado = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                array(self::HOJA_CONTADA, (int) $idUsuario, (int) $id)
            );
            if ($lineas === false || $estado === false) {
                return false;
            }
            return $this->resolverIncidenciaDeLaHoja($hoja, 'La hoja se dio por terminada.', $idUsuario) ? array('ok' => true) : false;
        });
    }

    public function aplicadosAbiertos($idArticulo, $idTienda)
    {
        // @ Objetivo
        // Los aplicados abiertos de un producto en una tienda: las regularizaciones activas sin hoja, que
        // corrigieron el stock y todavía no se han resuelto. También los ajustes de antes, sin motivo.
        $filas = $this->consulta(
            'SELECT id, fechaRegularizacion, stockModif - anulado AS stockModif, origen, idConteo FROM stocksRegularizacion'
            . ' WHERE idArticulo = ? AND idTienda = ? AND estado = ? AND idstocksRegularizaciont IS NULL ORDER BY fechaRegularizacion',
            array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        return empty($filas['datos']) ? array() : $filas['datos'];
    }

    public function sumaAplicadosAbiertos($idArticulo, $idTienda)
    {
        // @ Objetivo
        // Lo que suman los aplicados abiertos de un producto en una tienda: la regeneración del stock lo añade a
        // lo que dan los documentos, para no perderlos.
        $filas = $this->consulta(
            'SELECT COALESCE(SUM(stockModif - anulado), 0) AS suma FROM stocksRegularizacion'
            . ' WHERE idArticulo = ? AND idTienda = ? AND estado = ? AND idstocksRegularizaciont IS NULL',
            array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        return empty($filas['datos']) ? 0.0 : (float) $filas['datos'][0]['suma'];
    }

    public function aplicar($idLinea, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Aplicar al stock un producto contado de una hoja contada: se suma la diferencia del conteo —contado
        // menos el stock al empezar— al stock de hoy, y queda un aplicado abierto con su motivo y su conteo.
        // Un producto tiene como mucho un aplicado abierto, y un conteo se aplica una vez.
        $comprobado = $this->aplicable($idLinea, $origen, $idTienda);
        if (isset($comprobado['motivo'])) {
            return $this->rechazo($comprobado['motivo']);
        }
        return $this->enTransaccion(function () use ($comprobado, $origen, $idTienda, $idUsuario) {
            return $this->escribirAplicado($comprobado, $origen, $idTienda, $idUsuario) ? array('ok' => true) : false;
        });
    }

    public function aplicarHoja($id, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Aplicar de una vez los productos de una hoja contada: cada uno como un aplicado propio, como si se
        // aplicaran uno a uno. Los que no se pueden —sin diferencia, ya aplicados o con un aplicado abierto— se
        // saltan, y se dice cuántos y por qué: cada motivo, con los productos a los que les pasa.
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_CONTADA) {
            return $this->rechazo('Solo se aplica una hoja contada.');
        }
        if (!in_array($origen, self::ORIGENES_APLICADO, true)) {
            return $this->rechazo('Falta el motivo del aplicado.');
        }
        $aplicables = array();
        $saltados = 0;
        $saltadosPorMotivo = array();
        foreach ($this->productos($id) as $producto) {
            $comprobado = $this->aplicable($producto['id'], $origen, $idTienda);
            if (isset($comprobado['motivo'])) {
                $saltados++;
                $saltadosPorMotivo[$comprobado['motivo']][] = $producto['articulo_name'];
            } else {
                $aplicables[] = $comprobado;
            }
        }
        return $this->enTransaccion(function () use ($aplicables, $saltados, $saltadosPorMotivo, $origen, $idTienda, $idUsuario) {
            foreach ($aplicables as $comprobado) {
                if (!$this->escribirAplicado($comprobado, $origen, $idTienda, $idUsuario)) {
                    return false;
                }
            }
            return array('ok' => true, 'aplicados' => count($aplicables), 'saltados' => $saltados, 'saltadosPorMotivo' => $saltadosPorMotivo);
        });
    }

    public function regularizarDesdeFicha($idArticulo, $stockReal, $idTienda, $idUsuario, $aplicar)
    {
        // @ Objetivo
        // El modal de regularizar de la ficha: registra siempre el conteo, como una hoja de un producto ya
        // contada —el stock de hoy y lo tecleado—; y, si se pide aplicar —quien tiene el permiso de regularizar—,
        // lo aplica, como Directo. Sin sesión no se registra nada.
        if ((int) $idUsuario <= 0) {
            return $this->rechazo('Sin sesión no se regulariza.');
        }
        if (!is_numeric($stockReal)) {
            return $this->rechazo('El stock real tiene que ser un número.');
        }
        $stocks = $this->consulta('SELECT stockOn FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?', array((int) $idArticulo, (int) $idTienda));
        $stockHoy = empty($stocks['datos']) ? 0.0 : (float) $stocks['datos'][0]['stockOn'];
        $registrado = $this->enTransaccion(function () use ($idArticulo, $stockReal, $idTienda, $idUsuario, $stockHoy) {
            $hoja = $this->consultaDML(
                'INSERT INTO stocksRegularizaciont (Fecha, idTienda, idUsuario, tipoConteo, estado, fechaInicio, fechaFinal) VALUES (NOW(), ?, ?, ?, ?, NOW(), NOW())',
                array((int) $idTienda, (int) $idUsuario, 'Ficha', self::HOJA_CONTADA)
            );
            if ($hoja === false) {
                return false;
            }
            $linea = $this->consultaDML(
                'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, fechaRegularizacion, stockActual, stockFinal, stockModif, stockOperacion, idUsuario, estado)'
                . ' VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?)',
                array($hoja['insert_id'], (int) $idArticulo, (int) $idTienda, $stockHoy, (float) $stockReal, (float) $stockReal - $stockHoy,
                    K_STOCKARTICULO_SUMA, (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_CONTADO)
            );
            return $linea === false ? false : array('ok' => true, 'idHoja' => $hoja['insert_id'], 'idLinea' => $linea['insert_id']);
        });
        if (empty($registrado['ok']) || !$aplicar) {
            return $registrado + array('aplicado' => false);
        }
        $aplicado = $this->aplicar($registrado['idLinea'], 'Directo', $idTienda, $idUsuario);
        $registrado['aplicado'] = !empty($aplicado['ok']);
        if (empty($aplicado['ok'])) {
            $registrado['motivo'] = $aplicado['motivo'];
        }
        return $registrado;
    }

    private function aplicable($idLinea, $origen, $idTienda)
    {
        // @ Objetivo
        // Comprobar que un producto de una hoja se puede aplicar: contado, de una hoja contada, con diferencia,
        // sin aplicar ya, y sin otro aplicado abierto del producto en la tienda.
        // @ Devolvemos
        //      array con la línea y su diferencia, o con el motivo por el que no se puede.
        if (!in_array($origen, self::ORIGENES_APLICADO, true)) {
            return array('motivo' => 'Falta el motivo del aplicado.');
        }
        $filas = $this->consulta(
            'SELECT r.*, h.estado AS estadoHoja, a.articulo_name FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' JOIN articulos a ON a.idArticulo = r.idArticulo WHERE r.id = ?',
            array((int) $idLinea)
        );
        if (empty($filas['datos'])) {
            return array('motivo' => 'No existe ese producto de una hoja de conteo.');
        }
        $linea = $filas['datos'][0];
        if ($linea['estadoHoja'] !== self::HOJA_CONTADA || $linea['estado'] !== K_STOCKREGULARIZACION_ESTADO_CONTADO) {
            return array('motivo' => 'Solo se aplica un producto contado de una hoja contada.');
        }
        $diferencia = (float) $linea['stockFinal'] - (float) $linea['stockActual'];
        if (abs($diferencia) < 0.0005) {
            return array('motivo' => 'El producto no tiene diferencia que aplicar.');
        }
        $yaAplicado = $this->consulta('SELECT id FROM stocksRegularizacion WHERE idConteo = ?', array((int) $idLinea));
        if (!empty($yaAplicado['datos'])) {
            return array('motivo' => 'Ese conteo ya se aplicó.');
        }
        if (count($this->aplicadosAbiertos($linea['idArticulo'], $idTienda)) > 0) {
            return array('motivo' => 'El producto tiene un aplicado abierto: hay que resolverlo antes de aplicar otro.');
        }
        return array('linea' => $linea, 'diferencia' => $diferencia);
    }

    private function escribirAplicado($comprobado, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Escribir un aplicado ya comprobado: la regularización activa, sin hoja, y el stock de hoy más la
        // diferencia, con quién y cuándo. Dentro de la transacción de quien llama.
        $linea = $comprobado['linea'];
        $aplicado = $this->consultaDML(
            'INSERT INTO stocksRegularizacion (idArticulo, idTienda, fechaRegularizacion, stockActual, stockModif, stockFinal, stockOperacion, idUsuario, estado, origen, idConteo)'
            . ' VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)',
            array((int) $linea['idArticulo'], (int) $idTienda, (float) $linea['stockActual'], $comprobado['diferencia'], (float) $linea['stockFinal'],
                K_STOCKARTICULO_SUMA, (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_ACTIVO, $origen, (int) $linea['id'])
        );
        if ($aplicado === false) {
            return false;
        }
        // Su incidencia: una por producto aplicado, de quien aplica, con el producto y la hoja como documentos
        $incidencia = $this->abrirIncidencia(
            'Averiguar la diferencia de ' . $linea['articulo_name'] . ' (' . $comprobado['diferencia'] . ') de la hoja nº ' . $linea['idstocksRegularizaciont']
            . ', aplicada como ' . $origen . '.',
            'producto', $linea['idArticulo'], $idUsuario, $idUsuario, array(array('hoja', $linea['idstocksRegularizaciont']))
        );
        if ($incidencia === false || $this->consultaDML('UPDATE stocksRegularizacion SET idIncidencia = ? WHERE id = ?', array($incidencia, $aplicado['insert_id'])) === false) {
            return false;
        }
        $existe = $this->consulta('SELECT id FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?', array((int) $linea['idArticulo'], (int) $idTienda));
        if (empty($existe['datos'])) {
            $stock = $this->consultaDML(
                'INSERT INTO articulosStocks (idArticulo, idTienda, stockOn, stockMin, stockMax, fechaRegularizacion, usuarioRegularizacion) VALUES (?, ?, ?, 0, 0, NOW(), ?)',
                array((int) $linea['idArticulo'], (int) $idTienda, $comprobado['diferencia'], (int) $idUsuario)
            );
        } else {
            $stock = $this->consultaDML(
                'UPDATE articulosStocks SET stockOn = stockOn + ?, fechaRegularizacion = NOW(), usuarioRegularizacion = ? WHERE idArticulo = ? AND idTienda = ?',
                array($comprobado['diferencia'], (int) $idUsuario, (int) $linea['idArticulo'], (int) $idTienda)
            );
        }
        return $stock !== false;
    }

    private function abrirIncidencia($mensaje, $vista, $idDocumento, $responsable, $idUsuario, $tambien = array())
    {
        // @ Objetivo
        // Abrir una incidencia por el punto único de alta, con su primer documento y los demás como anotaciones
        // suyas. Sin responsable (0), sin asignar. Dentro de la transacción de quien llama.
        // @ Devolvemos
        //      el número de la incidencia, o false si no se abre.
        $incidencias = new ClaseIncidencia(parent::getDbo());
        $datos = json_encode(array('vista' => $vista, 'idReal' => (string) (int) $idDocumento, 'usuarioSelec' => (string) (int) $responsable));
        $alta = $incidencias->addIncidencia('mod_producto', $datos, $mensaje, '0', 0, false, (int) $idUsuario);
        if (isset($alta['error']) || empty($alta['id'])) {
            return false;
        }
        $fila = $this->consulta('SELECT num_incidencia FROM modulo_incidencia WHERE id = ?', array((int) $alta['id']));
        if (empty($fila['datos'])) {
            return false;
        }
        $numero = (int) $fila['datos'][0]['num_incidencia'];
        foreach ($tambien as $documento) {
            $datosDocumento = json_encode(array('vista' => $documento[0], 'idReal' => (string) (int) $documento[1]));
            $anotada = $incidencias->addIncidencia('mod_producto', $datosDocumento, $mensaje, '0', $numero, false, (int) $idUsuario);
            if (isset($anotada['error'])) {
                return false;
            }
        }
        return $numero;
    }

    private function resolverIncidencia($numero, $mensaje, $idUsuario)
    {
        // @ Objetivo
        // Resolver una incidencia con una anotación suya, por el punto único de alta.
        $incidencias = new ClaseIncidencia(parent::getDbo());
        $respuesta = $incidencias->addIncidencia('mod_producto', '{}', $mensaje, '1', (int) $numero, false, (int) $idUsuario);
        return !isset($respuesta['error']);
    }

    private function resolverIncidenciaDeLaHoja($hoja, $mensaje, $idUsuario)
    {
        // @ Objetivo
        // Resolver la incidencia del conteo de la hoja, si la tiene: las hojas de antes no la tienen.
        if (empty($hoja['idIncidencia'])) {
            return true;
        }
        return $this->resolverIncidencia($hoja['idIncidencia'], $mensaje, $idUsuario);
    }

    public function guardarMotivo($id, $motivo, $idUsuario)
    {
        // @ Objetivo
        // Guardar por qué se crea la hoja. Solo en creación: después, el motivo ya no cambia.
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            return $this->rechazo('El motivo solo se cambia con la hoja en creación.');
        }
        $guardado = $this->consultaDML(
            'UPDATE stocksRegularizaciont SET motivo = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
            array(mb_substr(trim((string) $motivo), 0, 120), (int) $idUsuario, (int) $id)
        );
        return $guardado === false ? $this->rechazo('No se pudo guardar el motivo.') : array('ok' => true);
    }

    public function anular($id, $idUsuario)
    {
        // @ Objetivo
        // Anular la hoja: se abandona sin rellenar, o se quita una contada mal contada. La hoja pasa a
        // Anulada y sus productos a Borrado; lo contado se conserva y no se borra ninguna fila.
        $hoja = $this->hoja($id);
        $anulables = array(self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO, self::HOJA_CONTADA);
        if ($hoja === null || !in_array($hoja['estado'], $anulables, true)) {
            return $this->rechazo('Solo se anula una hoja en creación, en conteo o contada.');
        }
        return $this->enTransaccion(function () use ($id, $idUsuario, $hoja) {
            $lineas = $this->consultaDML(
                'UPDATE stocksRegularizacion SET estado = ?, actualizado_en = NOW() WHERE idstocksRegularizaciont = ? AND estado <> ?',
                array(K_STOCKREGULARIZACION_ESTADO_BORRADO, (int) $id, K_STOCKREGULARIZACION_ESTADO_BORRADO)
            );
            $estado = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                array(self::HOJA_ANULADA, (int) $idUsuario, (int) $id)
            );
            if ($lineas === false || $estado === false) {
                return false;
            }
            return $this->resolverIncidenciaDeLaHoja($hoja, 'La hoja se anuló.', $idUsuario) ? array('ok' => true) : false;
        });
    }

    public function conteosDelProducto($idArticulo, $idTienda, $fechaInicial, $fechaFinal)
    {
        // @ Objetivo
        // Los conteos de un producto para su mayor, entre las dos fechas y por su hora: los productos contados
        // de las hojas contadas de la tienda, en la hora de fin del conteo, y los ajustes antiguos activos
        // —las regularizaciones de la ficha, sin hoja—, en su fecha. Solo se enseñan: no entran en las cuentas.
        // @ Devolvemos
        //      array de filas: idHoja (vacío en un ajuste), tipo, fecha, contado, stockHoja —el del programa al
        //      contar— y diferencia.
        $filas = $this->consulta(
            'SELECT h.id AS idHoja, h.tipoConteo AS tipo, h.fechaFinal AS fecha, r.stockFinal AS contado, r.stockActual AS stockHoja,'
            . ' r.stockFinal - r.stockActual AS diferencia, r.id AS orden'
            . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' WHERE r.idArticulo = ? AND h.idTienda = ? AND h.estado = ? AND r.estado = ?'
            . ' AND DATE(h.fechaFinal) >= ? AND DATE(h.fechaFinal) <= ?'
            . ' UNION ALL'
            . ' SELECT NULL, ?, r.fechaRegularizacion, r.stockFinal, r.stockActual, r.stockFinal - r.stockActual, r.id'
            . ' FROM stocksRegularizacion r'
            . ' WHERE r.idArticulo = ? AND r.idTienda = ? AND r.idstocksRegularizaciont IS NULL AND r.estado = ?'
            . ' AND DATE(r.fechaRegularizacion) >= ? AND DATE(r.fechaRegularizacion) <= ?'
            . ' ORDER BY fecha, orden',
            array(
                (int) $idArticulo, (int) $idTienda, self::HOJA_CONTADA, K_STOCKREGULARIZACION_ESTADO_CONTADO, (string) $fechaInicial, (string) $fechaFinal,
                'Ajuste', (int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO, (string) $fechaInicial, (string) $fechaFinal,
            )
        );
        return empty($filas['datos']) ? array() : $filas['datos'];
    }

    private function modificada($id, $idUsuario)
    {
        // @ Objetivo
        // Apuntar en la hoja el último cambio y quién lo hizo, como en los albaranes.
        return $this->consultaDML(
            'UPDATE stocksRegularizaciont SET fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
            array((int) $idUsuario, (int) $id)
        ) !== false;
    }

    private function enTransaccion($trabajo)
    {
        // @ Objetivo
        // Hacer el trabajo entero o nada. Si la conexión ya está dentro de una transacción, con un
        // punto de guardado, para no confirmar la de quien llama; si no, con una propia.
        $db = parent::getDbo();
        $fila = $this->consulta('SELECT @@in_transaction AS dentro');
        $dentro = !empty($fila['datos']) && (int) $fila['datos'][0]['dentro'] === 1;
        if ($dentro) {
            $db->savepoint('hoja_conteo');
        } else {
            $db->begin_transaction();
        }
        $resultado = $trabajo();
        if ($resultado === false) {
            if ($dentro) {
                $this->consultaDML('ROLLBACK TO SAVEPOINT hoja_conteo');
            } else {
                $db->rollback();
            }
            return $this->rechazo('No se pudo guardar la hoja de conteo: ' . $this->getFallo()['descripcion']);
        }
        if ($dentro) {
            $db->release_savepoint('hoja_conteo');
        } else {
            $db->commit();
        }
        return $resultado;
    }

    private function rechazo($motivo)
    {
        return array('ok' => false, 'motivo' => $motivo);
    }
}
