<?php

include_once dirname(__DIR__, 3) . '/clases/ClaseTFModelo.php';
include_once dirname(__DIR__, 2) . '/mod_incidencias/clases/ClaseIncidencia.php';
include_once dirname(__DIR__, 2) . '/mod_informes/funciones.php';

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

    private function sqlPedidoDeLaHoja($t)
    {
        // @ Objetivo
        // La columna `pedido` de una hoja: el pedido del que viene, con su Nº y su proveedor, por la incidencia que se abrió al
        // contarlo; «Pedido en preparación» si viene de un pedido sin guardar; y nada si no viene de un pedido.
        return "COALESCE((SELECT CONCAT('Pedido', IFNULL(CONCAT(' nº ', p.Numpedpro), ''), IFNULL(CONCAT(' · ', pr.nombrecomercial), ''))"
            . ' FROM modulo_incidencia i JOIN pedprot p ON p.id = i.id_documento LEFT JOIN proveedores pr ON pr.idProveedor = p.idProveedor'
            . " WHERE i.num_incidencia = {$t}.idIncidencia AND i.dedonde = 'mod_compras' AND i.vista = 'pedido' LIMIT 1),"
            . " IF({$t}.idPedidoTemporal > 0, 'Pedido en preparación', NULL)) AS pedido";
    }

    public function hoja($id)
    {
        // @ Objetivo
        // Leer la hoja, con el nombre de quien la creó.
        // @ Devolvemos
        //      array con la fila de la hoja, o null si no existe.
        $filas = $this->consulta(
            'SELECT t.*, u.nombre AS creadoPor, ' . $this->sqlPedidoDeLaHoja('t') . ' FROM stocksRegularizaciont t LEFT JOIN usuarios u ON u.id = t.idUsuario WHERE t.id = ?',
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
            'SELECT r.*, a.articulo_name, (SELECT COUNT(*) FROM stocksRegularizacion ap WHERE ap.idConteo = r.id) AS aplicado,'
            . ' (SELECT ap.id FROM stocksRegularizacion ap WHERE ap.idConteo = r.id ORDER BY ap.id DESC LIMIT 1) AS idAplicado,'
            . ' (SELECT ap.estado FROM stocksRegularizacion ap WHERE ap.idConteo = r.id ORDER BY ap.id DESC LIMIT 1) AS estadoAplicado,'
            . ' (SELECT ap.idIncidencia FROM stocksRegularizacion ap WHERE ap.idConteo = r.id ORDER BY ap.id DESC LIMIT 1) AS incidenciaAplicado'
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
        // Las hojas, la más reciente primero, con cuántos productos tienen y cuántos tienen ya valor contado: guardado o terminado,
        // como cuenta la pantalla de la hoja.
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
            'SELECT t.*, ' . $this->sqlPedidoDeLaHoja('t') . ', SUM(r.estado <> ?) AS productos, SUM(r.estado <> ? AND r.stockFinal IS NOT NULL) AS contados,'
            . ' GROUP_CONCAT(CASE WHEN r.estado <> ? THEN r.idArticulo END) AS idsArticulos'
            . ' FROM stocksRegularizaciont t LEFT JOIN stocksRegularizacion r ON r.idstocksRegularizaciont = t.id '
            . $filtro . ' GROUP BY t.id' . $orden . $limite,
            array_merge(array(K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_BORRADO), $filtroParams)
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

    public function aplicadosDeLaLista($filtro = '', $filtroParams = array(), $limite = '', $idHoja = 0, $idAplicado = 0)
    {
        // @ Objetivo
        // Los aplicados de la lista, en una consulta: cada uno con su producto, la hoja de su conteo y la cabecera de su
        // incidencia con el nombre de su responsable. Sin un aplicado pedido, solo los abiertos.
        // @ Parametros
        // $filtro, $filtroParams y $limite -> el WHERE, sus valores y el LIMIT del paginado de los listados.
        // $idHoja -> solo los de esa hoja, exacta. $idAplicado -> solo ese aplicado, en cualquier estado.
        $donde = $this->dondeAplicados($filtro, $filtroParams, $idHoja, $idAplicado);
        $filas = $this->consulta(
            'SELECT regu.*, arts.articulo_name, TIMESTAMPDIFF(DAY, regu.fechaRegularizacion, NOW()) AS dias,'
            . ' t.id AS idHoja, t.estado AS estadoHoja, t.tipoConteo AS tipoHoja,'
            . ' c.id AS numIncidencia, c.estado AS estadoIncidencia, r.nombre AS responsable'
            . ' FROM stocksRegularizacion regu JOIN articulos arts ON arts.idArticulo = regu.idArticulo'
            . ' LEFT JOIN stocksRegularizacion l ON l.id = regu.idConteo LEFT JOIN stocksRegularizaciont t ON t.id = l.idstocksRegularizaciont'
            . ' LEFT JOIN modulo_incidenciat c ON c.id = regu.idIncidencia LEFT JOIN usuarios r ON r.id = c.id_responsable'
            . $donde['sql'] . ' ORDER BY regu.id' . $limite,
            $donde['params']
        );
        return empty($filas['datos']) ? array() : $filas['datos'];
    }

    public function contarAplicadosDeLaLista($filtro = '', $filtroParams = array(), $idHoja = 0, $idAplicado = 0)
    {
        // @ Objetivo
        // Cuántos aplicados da aplicadosDeLaLista() con las mismas condiciones, para el paginado y el enlace de la hoja.
        $donde = $this->dondeAplicados($filtro, $filtroParams, $idHoja, $idAplicado);
        $filas = $this->consulta(
            'SELECT COUNT(*) AS total FROM stocksRegularizacion regu JOIN articulos arts ON arts.idArticulo = regu.idArticulo'
            . ' LEFT JOIN stocksRegularizacion l ON l.id = regu.idConteo' . $donde['sql'],
            $donde['params']
        );
        return empty($filas['datos']) ? 0 : (int) $filas['datos'][0]['total'];
    }

    private function dondeAplicados($filtro, $filtroParams, $idHoja, $idAplicado)
    {
        // @ Objetivo
        // Las condiciones de la lista de aplicados: sin hoja propia —los aplicados no son líneas de una hoja—; abiertos,
        // o el pedido; la hoja exacta de su conteo; y la búsqueda del paginado, sin su orden.
        $posicion = strpos($filtro, ' ORDER BY ');
        if ($posicion !== false) {
            $filtro = substr($filtro, 0, $posicion);
        }
        $sql = ' WHERE regu.idstocksRegularizaciont IS NULL';
        $params = array();
        if ((int) $idAplicado > 0) {
            $sql .= ' AND regu.id = ?';
            $params[] = (int) $idAplicado;
        } else {
            $sql .= ' AND regu.estado = ?';
            $params[] = K_STOCKREGULARIZACION_ESTADO_ACTIVO;
        }
        if ((int) $idHoja > 0) {
            $sql .= ' AND l.idstocksRegularizaciont = ?';
            $params[] = (int) $idHoja;
        }
        $filtro = trim($filtro);
        if (strpos($filtro, 'WHERE ') === 0) {
            $sql .= ' AND ' . substr($filtro, 6);
            $params = array_merge($params, $filtroParams);
        }
        return array('sql' => $sql, 'params' => $params);
    }

    public function tieneAplicados($idHoja)
    {
        // @ Objetivo
        // Si alguna línea de la hoja tiene un aplicado abierto o documentado: esa hoja no se anula, porque su corrección
        // del stock se quedaría sin su conteo. Uno anulado ya deshizo la suya.
        $filas = $this->consulta(
            'SELECT COUNT(*) AS total FROM stocksRegularizacion ap JOIN stocksRegularizacion l ON l.id = ap.idConteo'
            . ' WHERE l.idstocksRegularizaciont = ? AND ap.estado IN (?, ?)',
            array((int) $idHoja, K_STOCKREGULARIZACION_ESTADO_ACTIVO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO)
        );
        return !empty($filas['datos']) && (int) $filas['datos'][0]['total'] > 0;
    }

    public function anularAplicado($idLinea, $unidades, $texto, $idUsuario, $porCaducidad = false)
    {
        // @ Objetivo
        // Anular un aplicado abierto, entero o en parte: se deshace la diferencia, no el valor —al stock de hoy se
        // le resta lo anulado—. Entero, el aplicado pasa a «Anulado» y su incidencia se resuelve con lo escrito;
        // en parte, sigue abierto con lo que queda y su incidencia recibe un paso.
        // Por caducidad (la tarea «Caducar aplicados», TQB/CC-2026-045), entero: el texto es el paso tal cual y la
        // incidencia sigue abierta, para que su responsable se entere.
        // @ Parametros
        //      $unidades -> unidades a anular con el signo del aplicado; vacío, todas las que quedan.
        //      $texto -> qué pasó; obligatorio.
        //      $porCaducidad -> true solo desde la tarea.
        $texto = trim((string) $texto);
        if ($texto === '') {
            return $this->rechazo('Hay que escribir qué pasó.');
        }
        if (!is_numeric($idLinea) || (int) $idLinea <= 0) {
            return $this->rechazo('No existe ese aplicado.');
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirAnularAplicado($idLinea, $unidades, $texto, $idUsuario, $porCaducidad);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirAnularAplicado($idLinea, $unidades, $texto, $idUsuario, $porCaducidad)
    {
        // @ Objetivo
        // Las escrituras de anularAplicado(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // Se bloquea la fila: dos personas a la vez no anulan dos veces
        $filas = $this->consulta(
            'SELECT id, idArticulo, idTienda, stockModif, anulado, estado, idstocksRegularizaciont, idIncidencia, resolucion, idTemporal, tipoTemporal FROM stocksRegularizacion WHERE id = ? FOR UPDATE',
            array((int) $idLinea)
        );
        if (empty($filas['datos'])) {
            return $this->rechazo('No existe ese aplicado.');
        }
        $aplicado = $filas['datos'][0];
        if ($aplicado['estado'] !== K_STOCKREGULARIZACION_ESTADO_ACTIVO || $aplicado['idstocksRegularizaciont'] !== null) {
            return $this->rechazo('Solo se anula un aplicado abierto.');
        }
        if ($this->enTemporal($aplicado['idTemporal'], $aplicado['tipoTemporal'], $aplicado['idArticulo'])) {
            return $this->rechazo('El aplicado está en un albarán temporal: se documenta o se quita de él antes de anularlo.');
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
            $resuelta = $entero ? '1' : '0';
            if ($porCaducidad) {
                $mensaje = $texto;
                $resuelta = '0';
            }
            if (!$entero && !$porCaducidad) {
                // En parte, solo se anota: si se esperaba al proveedor, se sigue esperando el resto (TQB/CC-2026-051)
                if (!$this->anotarEnIncidencia($aplicado['idIncidencia'], $mensaje, $idUsuario)) {
                    return false;
                }
            } else {
                $incidencias = new ClaseIncidencia(parent::getDbo());
                $paso = $incidencias->addIncidencia('mod_producto', '{}', $mensaje, $resuelta, (int) $aplicado['idIncidencia'], false, (int) $idUsuario);
                if (isset($paso['error'])) {
                    return false;
                }
            }
        }
        return array('ok' => true);
    }

    public function aplicadosCaducados($dias)
    {
        // @ Objetivo
        // Los aplicados abiertos con incidencia que se aplicaron hace más de $dias días —uno vuelto a aplicar empieza su plazo
        // de nuevo, TQB/CC-2026-047—, para la tarea «Caducar aplicados»
        // (TQB/CC-2026-045), con lo que dice su paso: el producto, lo que queda por anular con palabras, y la hoja y la
        // fecha del conteo del que salen.
        include_once dirname(__DIR__) . '/funciones.php';
        $filas = $this->consulta(
            'SELECT ap.id, a.articulo_name AS producto, ap.stockModif - ap.anulado AS resto, c.idstocksRegularizaciont AS hoja, c.fechaRegularizacion AS fechaConteo'
            . ' FROM stocksRegularizacion ap JOIN modulo_incidenciat i ON i.id = ap.idIncidencia'
            . ' JOIN articulos a ON a.idArticulo = ap.idArticulo LEFT JOIN stocksRegularizacion c ON c.id = ap.idConteo'
            . ' WHERE ap.idstocksRegularizaciont IS NULL AND ap.estado = ? AND ap.fechaRegularizacion < NOW() - INTERVAL ? DAY ORDER BY ap.id',
            array(K_STOCKREGULARIZACION_ESTADO_ACTIVO, (int) $dias)
        );
        $caducados = array();
        foreach (empty($filas['datos']) ? array() : $filas['datos'] as $fila) {
            $fila['diferencia'] = textoDiferenciaHojaConteo($fila['resto']);
            $fila['fecha'] = empty($fila['fechaConteo']) ? '' : date('d/m/Y', strtotime($fila['fechaConteo']));
            $caducados[] = $fila;
        }
        return $caducados;
    }

    // El fichero de parámetros; vacío, el del módulo. Las pruebas ponen el suyo.
    public $ficheroParametros = '';

    const TEMPORAL_COMPRAS = 'C';
    const TEMPORAL_VENTAS = 'V';

    // La respuesta de la web de las imágenes; vacía, se pide de verdad. Las pruebas ponen la suya.
    public $respuestaWeb = null;
    // Una prueba la sustituye: recibe un grupo de direcciones y da la respuesta de cada una, con las mismas claves
    public $respuestaVariasWeb = null;

    private function parametros()
    {
        // @ Objetivo
        // La configuración de este módulo: su parametros.xml, o el fichero que pongan las pruebas. false si no se lee.
        $fichero = $this->ficheroParametros !== '' ? $this->ficheroParametros : dirname(__DIR__) . '/parametros.xml';
        return is_file($fichero) ? simplexml_load_file($fichero) : false;
    }

    // La configuración de la hoja de conteo de cada local se guarda en modulos_configuracion con el usuario 0, como la de
    // las tareas programadas: así el token de la web no está en el repositorio y cada local pone el suyo.
    const CONFIGURACION_USUARIO = 0;
    const CONFIGURACION_MODULO = 'mod_producto_conteo';
    // Los días y los productos del reconteo, de 1 a su máximo (TQB/CC-2026-043)
    const RANGOS_RECONTEO = array('reconteo_dias' => 90, 'reconteo_productos' => 200);

    public function configuracionConteo()
    {
        // @ Objetivo
        // La configuración de la hoja de conteo del local: los valores por defecto de parametros.xml y, encima, lo
        // guardado del local. El token no tiene valor por defecto: solo se guarda en el local.
        $xml = $this->parametros();
        $configuracion = array(
            'consumo_interno' => ($xml !== false && isset($xml->configuracion->consumo_interno)) ? (int) $xml->configuracion->consumo_interno : 0,
            'reserva_conteo_minutos' => ($xml !== false && isset($xml->configuracion->reserva_conteo_minutos)) ? (int) $xml->configuracion->reserva_conteo_minutos : 10,
            'imagenes_url' => ($xml !== false && isset($xml->configuracion->imagenes_url)) ? trim((string) $xml->configuracion->imagenes_url) : '',
            'imagenes_token' => '',
            'max_aplicados_abiertos' => ($xml !== false && isset($xml->configuracion->max_aplicados_abiertos)) ? (int) $xml->configuracion->max_aplicados_abiertos : 1,
            'que_paso' => array(),
            'preguntar_ceros_pedido' => ($xml !== false && isset($xml->configuracion->preguntar_ceros_pedido) && in_array((string) $xml->configuracion->preguntar_ceros_pedido, array('0', '1'), true)) ? (int) $xml->configuracion->preguntar_ceros_pedido : 1,
            'reconteo_dias' => ($xml !== false && isset($xml->configuracion->reconteo_dias)) ? (int) $xml->configuracion->reconteo_dias : 7,
            'reconteo_productos' => ($xml !== false && isset($xml->configuracion->reconteo_productos)) ? (int) $xml->configuracion->reconteo_productos : 30,
        );
        $guardada = $this->consulta(
            'SELECT configuracion FROM modulos_configuracion WHERE idusuario = ? AND nombre_modulo = ?',
            array(self::CONFIGURACION_USUARIO, self::CONFIGURACION_MODULO)
        );
        $local = empty($guardada['datos']) ? null : json_decode($guardada['datos'][0]['configuracion'], true);
        if (is_array($local)) {
            foreach (array('consumo_interno', 'reserva_conteo_minutos') as $clave) {
                if (isset($local[$clave])) {
                    $configuracion[$clave] = (int) $local[$clave];
                }
            }
            foreach (array('imagenes_url', 'imagenes_token') as $clave) {
                if (isset($local[$clave])) {
                    $configuracion[$clave] = (string) $local[$clave];
                }
            }
            // Un máximo ilegible o fuera de 0 a 50 no se interpreta: rige el de por defecto
            if (isset($local['max_aplicados_abiertos']) && ctype_digit((string) $local['max_aplicados_abiertos']) && (int) $local['max_aplicados_abiertos'] <= 50) {
                $configuracion['max_aplicados_abiertos'] = (int) $local['max_aplicados_abiertos'];
            }
            // La pregunta de los productos de peso a 0: sin el parámetro, o con un valor que no es 0 ni 1, rige «sí»
            if (isset($local['preguntar_ceros_pedido']) && in_array((string) $local['preguntar_ceros_pedido'], array('0', '1'), true)) {
                $configuracion['preguntar_ceros_pedido'] = (int) $local['preguntar_ceros_pedido'];
            }
            // Los días y los productos del reconteo: un valor ilegible o fuera de su rango no se interpreta
            foreach (self::RANGOS_RECONTEO as $clave => $maximo) {
                if (isset($local[$clave]) && ctype_digit((string) $local[$clave]) && (int) $local[$clave] >= 1 && (int) $local[$clave] <= $maximo) {
                    $configuracion[$clave] = (int) $local[$clave];
                }
            }
            // Los «qué pasó» predefinidos: una lista ilegible, o una opción mal formada, no se interpreta
            if (isset($local['que_paso']) && is_array($local['que_paso'])) {
                foreach ($local['que_paso'] as $opcion) {
                    if (is_array($opcion) && isset($opcion['id'], $opcion['texto']) && (int) $opcion['id'] > 0 && trim((string) $opcion['texto']) !== '') {
                        $configuracion['que_paso'][] = array('id' => (int) $opcion['id'], 'texto' => (string) $opcion['texto'],
                            'causa' => isset($opcion['causa']) ? (string) $opcion['causa'] : '');
                    }
                }
            }
        }
        return $configuracion;
    }

    public function guardarConfiguracionConteo($datos)
    {
        // @ Objetivo
        // Guardar la configuración de la hoja de conteo del local. Se comprueba cada valor y, si uno no vale, no se
        // guarda nada. Un token vacío conserva el guardado; «quitar_token» lo borra.
        // @ Devolvemos
        // array('ok' => true) o array('ok' => false, 'error' => texto)
        $url = isset($datos['imagenes_url']) ? trim((string) $datos['imagenes_url']) : '';
        if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
            return array('ok' => false, 'error' => 'La web de las imágenes tiene que empezar por http:// o https://, o quedar vacía.');
        }
        $minutos = isset($datos['reserva_conteo_minutos']) ? trim((string) $datos['reserva_conteo_minutos']) : '';
        if (!ctype_digit($minutos) || (int) $minutos < 1 || (int) $minutos > 240) {
            return array('ok' => false, 'error' => 'Los minutos de la reserva tienen que ser un número entero de 1 a 240.');
        }
        $consumo = isset($datos['consumo_interno']) ? trim((string) $datos['consumo_interno']) : '0';
        if (!ctype_digit($consumo)) {
            return array('ok' => false, 'error' => 'El cliente del consumo interno tiene que ser su número, o 0 para ninguno.');
        }
        if ((int) $consumo > 0) {
            $cliente = $this->consulta('SELECT estado FROM clientes WHERE idClientes = ?', array((int) $consumo));
            if (empty($cliente['datos'])) {
                return array('ok' => false, 'error' => 'El cliente del consumo interno no existe.');
            }
            if ($cliente['datos'][0]['estado'] === 'Especial') {
                return array('ok' => false, 'error' => 'El cliente del consumo interno no puede ser un cliente Especial.');
            }
        }
        // Sin el campo en el formulario se conserva el guardado; con él, tiene que ser un entero de 0 a 50
        $maximo = $this->configuracionConteo()['max_aplicados_abiertos'];
        if (array_key_exists('max_aplicados_abiertos', $datos)) {
            $texto = trim((string) $datos['max_aplicados_abiertos']);
            if (!ctype_digit($texto) || (int) $texto > 50) {
                return array('ok' => false, 'error' => 'El máximo de aplicados abiertos por producto tiene que ser un número entero de 0 a 50.');
            }
            $maximo = (int) $texto;
        }
        // La pregunta de los productos de peso a 0: sin el campo se conserva lo guardado; con él, 0 o 1
        $preguntarCeros = $this->configuracionConteo()['preguntar_ceros_pedido'];
        if (array_key_exists('preguntar_ceros_pedido', $datos)) {
            $texto = trim((string) $datos['preguntar_ceros_pedido']);
            if ($texto !== '0' && $texto !== '1') {
                return array('ok' => false, 'error' => 'La pregunta de los productos de peso a 0 tiene que ser sí o no.');
            }
            $preguntarCeros = (int) $texto;
        }
        // Los días y los productos del reconteo: sin el campo se conserva lo guardado; con él, un entero en su rango
        $reconteo = array();
        foreach (self::RANGOS_RECONTEO as $clave => $tope) {
            $reconteo[$clave] = $this->configuracionConteo()[$clave];
            if (array_key_exists($clave, $datos)) {
                $texto = trim((string) $datos[$clave]);
                if (!ctype_digit($texto) || (int) $texto < 1 || (int) $texto > $tope) {
                    return array('ok' => false, 'error' => ($clave === 'reconteo_dias' ? 'Los días' : 'Los productos')
                        . ' del reconteo tienen que ser un número entero de 1 a ' . $tope . '.');
                }
                $reconteo[$clave] = (int) $texto;
            }
        }
        // Los «qué pasó» predefinidos: sin el campo se conserva la lista; con él, cada fila vacía se descarta
        $quePaso = $this->configuracionConteo()['que_paso'];
        if (array_key_exists('que_paso', $datos)) {
            $quePaso = $this->quePasoParaGuardar($datos['que_paso'], (int) $consumo > 0);
            if (is_string($quePaso)) {
                return array('ok' => false, 'error' => $quePaso);
            }
        }
        $token = isset($datos['imagenes_token']) ? trim((string) $datos['imagenes_token']) : '';
        if (!empty($datos['quitar_token'])) {
            $token = '';
        } elseif ($token === '') {
            $token = $this->configuracionConteo()['imagenes_token'];
        }
        $nueva = json_encode(array(
            'imagenes_url' => $url,
            'imagenes_token' => $token,
            'reserva_conteo_minutos' => (int) $minutos,
            'consumo_interno' => (int) $consumo,
            'max_aplicados_abiertos' => $maximo,
            'que_paso' => $quePaso,
            'preguntar_ceros_pedido' => $preguntarCeros,
            'reconteo_dias' => $reconteo['reconteo_dias'],
            'reconteo_productos' => $reconteo['reconteo_productos'],
        ));
        $existe = $this->consulta(
            'SELECT id FROM modulos_configuracion WHERE idusuario = ? AND nombre_modulo = ?',
            array(self::CONFIGURACION_USUARIO, self::CONFIGURACION_MODULO)
        );
        if (empty($existe['datos'])) {
            $guardado = $this->consultaDML(
                'INSERT INTO modulos_configuracion (idusuario, nombre_modulo, configuracion, fecha) VALUES (?, ?, ?, NOW())',
                array(self::CONFIGURACION_USUARIO, self::CONFIGURACION_MODULO, $nueva)
            );
        } else {
            $guardado = $this->consultaDML(
                'UPDATE modulos_configuracion SET configuracion = ?, fecha = NOW() WHERE idusuario = ? AND nombre_modulo = ?',
                array($nueva, self::CONFIGURACION_USUARIO, self::CONFIGURACION_MODULO)
            );
        }
        if ($guardado === false) {
            $fallo = $this->getFallo();
            error_log('ClaseHojasConteo: no se pudo guardar la configuración del conteo: ' . (isset($fallo['descripcion']) ? $fallo['descripcion'] : ''));
            return array('ok' => false, 'error' => 'No se pudo guardar la configuración.');
        }
        return array('ok' => true);
    }

    private function quePasoParaGuardar($filas, $hayConsumo)
    {
        // @ Objetivo
        // Comprobar los «qué pasó» predefinidos que llegan del formulario: hasta 20, cada uno con un texto de 1 a 100
        // caracteres y, si se quiere, una causa válida. Una fila vacía se descarta; una fila con identificador conocido
        // lo conserva, y las demás reciben el siguiente.
        // @ Devolvemos
        //      la lista lista para guardar, o el texto del error.
        if (!is_array($filas)) {
            return 'Los «qué pasó» predefinidos no tienen el formato esperado.';
        }
        $conocidos = array();
        foreach ($this->configuracionConteo()['que_paso'] as $opcion) {
            $conocidos[$opcion['id']] = true;
        }
        $siguiente = $conocidos ? max(array_keys($conocidos)) + 1 : 1;
        $lista = array();
        $usados = array();
        foreach ($filas as $fila) {
            $texto = is_array($fila) && isset($fila['texto']) ? trim((string) $fila['texto']) : '';
            $causa = is_array($fila) && isset($fila['causa']) ? trim((string) $fila['causa']) : '';
            if ($texto === '' && $causa === '') {
                continue;
            }
            if ($texto === '' || mb_strlen($texto) > 100) {
                return 'Cada «qué pasó» predefinido tiene que llevar un texto de 1 a 100 caracteres.';
            }
            if (!$this->causaDeOpcionValida($causa, $hayConsumo)) {
                return 'La causa de «' . $texto . '» no existe o no es un proveedor o cliente Especial.';
            }
            $id = is_array($fila) && isset($fila['id']) && ctype_digit((string) $fila['id']) ? (int) $fila['id'] : 0;
            if ($id <= 0 || !isset($conocidos[$id]) || isset($usados[$id])) {
                $id = $siguiente++;
            }
            $usados[$id] = true;
            $lista[] = array('id' => $id, 'texto' => $texto, 'causa' => $causa);
        }
        if (count($lista) > 20) {
            return 'Los «qué pasó» predefinidos son 20 como máximo.';
        }
        return $lista;
    }

    private function causaDeOpcionValida($causa, $hayConsumo)
    {
        // @ Objetivo
        // La causa de un «qué pasó» predefinido: vacía, el consumo interno si está definido, o un proveedor o un cliente
        // que existe y está en estado Especial.
        if ($causa === '') {
            return true;
        }
        if ($causa === 'consumo:0') {
            return (bool) $hayConsumo;
        }
        if (!preg_match('/^(proveedor|cliente):([0-9]+)$/', $causa, $partes)) {
            return false;
        }
        $fila = $partes[1] === 'proveedor'
            ? $this->consulta('SELECT estado FROM proveedores WHERE idProveedor = ?', array((int) $partes[2]))
            : $this->consulta('SELECT estado FROM clientes WHERE idClientes = ?', array((int) $partes[2]));
        return !empty($fila['datos']) && $fila['datos'][0]['estado'] === 'Especial';
    }

    public function configuracionParaPantalla()
    {
        // @ Objetivo
        // Lo que enseña la pantalla de la configuración: si hay token, nunca su valor, y el nombre del cliente del
        // consumo interno.
        $configuracion = $this->configuracionConteo();
        $nombre = '';
        if ($configuracion['consumo_interno'] > 0) {
            $cliente = $this->consulta('SELECT Nombre FROM clientes WHERE idClientes = ?', array($configuracion['consumo_interno']));
            $nombre = empty($cliente['datos']) ? '' : $cliente['datos'][0]['Nombre'];
        }
        return array(
            'imagenes_url' => $configuracion['imagenes_url'],
            'hay_token' => $configuracion['imagenes_token'] !== '',
            'reserva_conteo_minutos' => $configuracion['reserva_conteo_minutos'],
            'consumo_interno' => $configuracion['consumo_interno'],
            'nombre_consumo_interno' => $nombre,
            'max_aplicados_abiertos' => $configuracion['max_aplicados_abiertos'],
            'preguntar_ceros_pedido' => $configuracion['preguntar_ceros_pedido'],
            'reconteo_dias' => $configuracion['reconteo_dias'],
            'reconteo_productos' => $configuracion['reconteo_productos'],
            'que_paso' => $this->quePasoParaPantalla($configuracion),
        );
    }

    private function quePasoParaPantalla($configuracion)
    {
        // @ Objetivo
        // Los «qué pasó» predefinidos con lo que la pantalla necesita: si su causa todavía vale y cómo se llama.
        $lista = array();
        foreach ($configuracion['que_paso'] as $opcion) {
            $opcion['causa_valida'] = $this->causaDeOpcionValida($opcion['causa'], $configuracion['consumo_interno'] > 0);
            $lista[] = $opcion;
        }
        return $lista;
    }

    public function consumoInterno()
    {
        // @ Objetivo
        // El cliente del consumo interno: el de la configuración del local. 0 si no se ha definido.
        return $this->configuracionConteo()['consumo_interno'];
    }

    public function causasParaDocumentar()
    {
        // @ Objetivo
        // Las causas con las que se documenta: los proveedores y clientes en estado Especial, y el consumo interno si
        // su cliente está definido.
        $causas = array();
        $proveedores = $this->consulta('SELECT idProveedor, nombrecomercial FROM proveedores WHERE estado = ? ORDER BY nombrecomercial', array('Especial'));
        foreach (empty($proveedores['datos']) ? array() : $proveedores['datos'] as $fila) {
            $causas[] = array('valor' => 'proveedor:' . $fila['idProveedor'], 'texto' => 'Proveedor ' . $fila['nombrecomercial']);
        }
        $clientes = $this->consulta('SELECT idClientes, Nombre FROM clientes WHERE estado = ? ORDER BY Nombre', array('Especial'));
        foreach (empty($clientes['datos']) ? array() : $clientes['datos'] as $fila) {
            $causas[] = array('valor' => 'cliente:' . $fila['idClientes'], 'texto' => 'Cliente ' . $fila['Nombre']);
        }
        if ($this->consumoInterno() > 0) {
            $causas[] = array('valor' => 'consumo:0', 'texto' => 'Consumo interno');
        }
        return $causas;
    }

    public function temporalDelAplicado($id)
    {
        // @ Objetivo
        // El albarán temporal sin guardar en el que está un aplicado documentado, para que la lista lo diga y lo enlace.
        // null si no está en ninguno: no se documentó, o se quitó su línea o el temporal.
        $filas = $this->consulta('SELECT idArticulo, idTemporal, tipoTemporal FROM stocksRegularizacion WHERE id = ?', array((int) $id));
        if (empty($filas['datos'])) {
            return null;
        }
        $fila = $filas['datos'][0];
        if (!$this->enTemporal($fila['idTemporal'], $fila['tipoTemporal'], $fila['idArticulo'])) {
            return null;
        }
        $modulo = $fila['tipoTemporal'] === self::TEMPORAL_COMPRAS ? 'compras' : 'ventas';
        return array(
            'tipo' => $modulo,
            'id' => (int) $fila['idTemporal'],
            'enlace' => '../' . ($modulo === 'compras' ? 'mod_compras' : 'mod_venta') . '/albaran.php?tActual=' . (int) $fila['idTemporal'],
        );
    }

    private function enTemporal($idTemporal, $tipo, $idArticulo)
    {
        // @ Objetivo
        // Si un aplicado sigue en su albarán temporal: el temporal existe y todavía lleva la línea del producto.
        // Quitar la línea o eliminar el temporal lo deja abierto, como estaba.
        if (empty($idTemporal) || ($tipo !== self::TEMPORAL_COMPRAS && $tipo !== self::TEMPORAL_VENTAS)) {
            return false;
        }
        $tabla = $tipo === self::TEMPORAL_COMPRAS ? 'albproltemporales' : 'albcliltemporales';
        $filas = $this->consulta('SELECT Productos FROM ' . $tabla . ' WHERE id = ?', array((int) $idTemporal));
        if (empty($filas['datos'])) {
            return false;
        }
        foreach ((array) json_decode((string) $filas['datos'][0]['Productos'], true) as $linea) {
            $activa = isset($linea['estado']) ? $linea['estado'] : (isset($linea['estadoLinea']) ? $linea['estadoLinea'] : 'Activo');
            if ((int) $linea['idArticulo'] === (int) $idArticulo && strtolower($activa) === 'activo' && !empty($linea['deConteo'])) {
                return true;
            }
        }
        return false;
    }

    private function fechaDelConteo($aplicado)
    {
        // @ Objetivo
        // La fecha del conteo de un aplicado: el día en que se dio por terminada su hoja; un ajuste antiguo, el día en
        // que se hizo.
        if (!empty($aplicado['idConteo'])) {
            $fila = $this->consulta(
                'SELECT DATE(COALESCE(h.fechaFinal, h.Fecha)) AS dia FROM stocksRegularizacion l JOIN stocksRegularizaciont h ON h.id = l.idstocksRegularizaciont WHERE l.id = ?',
                array((int) $aplicado['idConteo'])
            );
            if (!empty($fila['datos']) && $fila['datos'][0]['dia'] !== null) {
                return $fila['datos'][0]['dia'];
            }
        }
        return date('Y-m-d', strtotime($aplicado['fechaRegularizacion']));
    }

    private function costeAnteriorA($idArticulo, $dia)
    {
        // @ Objetivo
        // El coste de la última entrada del producto anterior a la fecha del conteo; sin entradas, su último coste.
        $fila = $this->consulta(
            'SELECT l.costeSiva FROM albprolinea l JOIN albprot t ON t.id = l.idalbpro WHERE l.idArticulo = ? AND t.Fecha < ? AND l.estadoLinea = ? ORDER BY t.Fecha DESC, t.id DESC LIMIT 1',
            array((int) $idArticulo, $dia . ' 00:00:00', 'Activo')
        );
        if (!empty($fila['datos'])) {
            return (float) $fila['datos'][0]['costeSiva'];
        }
        $fila = $this->consulta('SELECT ultimoCoste FROM articulos WHERE idArticulo = ?', array((int) $idArticulo));
        return empty($fila['datos']) ? 0.0 : (float) $fila['datos'][0]['ultimoCoste'];
    }

    private function lineaDeAplicado($aplicado, $tipo, $dia, $consumo)
    {
        // @ Objetivo
        // La línea de un aplicado en su albarán: lo que queda del aplicado, con el signo que le toca en ese albarán
        // —en uno de proveedor, lo que sobra suma; en uno de cliente, lo que sobra resta—, al coste anterior al
        // conteo, o a 0 en el consumo interno.
        $articulo = $this->consulta(
            'SELECT a.articulo_name, a.iva, t.crefTienda FROM articulos a LEFT JOIN articulosTiendas t ON t.idArticulo = a.idArticulo WHERE a.idArticulo = ? LIMIT 1',
            array((int) $aplicado['idArticulo'])
        );
        if (empty($articulo['datos'])) {
            return false;
        }
        $datos = $articulo['datos'][0];
        $resto = (float) $aplicado['stockModif'] - (float) $aplicado['anulado'];
        $coste = $consumo ? 0.0 : $this->costeAnteriorA($aplicado['idArticulo'], $dia);
        $comun = array('idArticulo' => (int) $aplicado['idArticulo'], 'cref' => (string) $datos['crefTienda'], 'ccodbar' => '',
            'cdetalle' => mb_substr((string) $datos['articulo_name'], 0, 100), 'iva' => (float) $datos['iva'], 'deConteo' => (int) $aplicado['id']);
        if ($tipo === self::TEMPORAL_COMPRAS) {
            return $comun + array('ncant' => $resto, 'nunidades' => $resto, 'ultimoCoste' => $coste, 'importe' => round($resto * $coste, 2),
                'estado' => 'Activo', 'ref_prov' => '');
        }
        $cantidad = -$resto;
        return $comun + array('ncant' => $cantidad, 'nunidades' => $cantidad, 'pvpSiva' => $coste,
            'precioCiva' => round($coste * (1 + (float) $datos['iva'] / 100), 2), 'importe' => round($cantidad * $coste, 2),
            'estadoLinea' => 'Activo', 'estado' => 'Activo', 'NumpedCli' => 0);
    }

    public function documentar($idsAplicados, $causa, $idCausa, $texto, $idUsuario, $idTienda, $idOpcion = 0)
    {
        // @ Objetivo
        // Llevar aplicados abiertos al albarán temporal de su causa: una causa —un proveedor o un cliente en estado
        // Especial, o el consumo interno— y un albarán por causa y día de conteo. Si ya existe el albarán de ese día,
        // se abre su temporal y se le añaden las líneas; si no, se crea uno nuevo. El stock no cambia: lo que documenta
        // es guardar el albarán (`documentarPorTemporal`).
        // @ Parametros
        //      $causa -> 'proveedor', 'cliente' o 'consumo'; $idCausa el proveedor o el cliente (el consumo, el de parametros.xml).
        //      $idOpcion -> un «qué pasó» predefinido de la configuración del local: su texto va primero, el comentario
        //      ($texto) detrás, y su causa, si la tiene, sustituye a la recibida. 0 es «Otro»: el texto escrito.
        $texto = trim((string) $texto);
        if ((int) $idOpcion > 0) {
            $elegida = null;
            foreach ($this->configuracionConteo()['que_paso'] as $opcion) {
                if ($opcion['id'] === (int) $idOpcion) {
                    $elegida = $opcion;
                }
            }
            if ($elegida === null) {
                return $this->rechazo('Esa opción de qué pasó ya no está en la configuración.');
            }
            $texto = $elegida['texto'] . ($texto !== '' ? ' — ' . $texto : '');
            if ($elegida['causa'] !== '') {
                $partes = explode(':', $elegida['causa']);
                $causa = $partes[0];
                $idCausa = (int) $partes[1];
            }
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idsAplicados))));
        if ($texto === '') {
            return $this->rechazo('Hay que escribir qué pasó.');
        }
        if (count($ids) === 0) {
            return $this->rechazo('No hay aplicados que documentar.');
        }
        $consumo = $causa === 'consumo';
        if ($consumo) {
            $idCausa = $this->consumoInterno();
            if ($idCausa <= 0) {
                return $this->rechazo('El consumo interno no está definido: falta su cliente en la configuración.');
            }
        }
        $tipo = $causa === 'proveedor' ? self::TEMPORAL_COMPRAS : self::TEMPORAL_VENTAS;
        if (!in_array($causa, array('proveedor', 'cliente', 'consumo'), true) || (int) $idCausa <= 0) {
            return $this->rechazo('Falta la causa.');
        }
        if ($tipo === self::TEMPORAL_COMPRAS) {
            $fila = $this->consulta('SELECT estado FROM proveedores WHERE idProveedor = ?', array((int) $idCausa));
            $especial = !empty($fila['datos']) && $fila['datos'][0]['estado'] === 'Especial';
        } else {
            $fila = $this->consulta('SELECT estado FROM clientes WHERE idClientes = ?', array((int) $idCausa));
            // El consumo interno es un cliente que no es Especial; el resto de clientes, solo un Especial
            $especial = !empty($fila['datos']) && ($consumo ? $fila['datos'][0]['estado'] !== 'Especial' : $fila['datos'][0]['estado'] === 'Especial');
        }
        if (!$especial) {
            return $this->rechazo($consumo ? 'El cliente del consumo interno no existe o es Especial.' : 'La causa tiene que ser un proveedor o un cliente en estado Especial.');
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirDocumentar($ids, $tipo, $idCausa, $texto, $idUsuario, $idTienda, $consumo);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirDocumentar($ids, $tipo, $idCausa, $texto, $idUsuario, $idTienda, $consumo)
    {
        // @ Objetivo
        // Las escrituras de documentar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $porDia = array();
        foreach ($ids as $id) {
            $filas = $this->consulta('SELECT * FROM stocksRegularizacion WHERE id = ? FOR UPDATE', array($id));
            if (empty($filas['datos'])) {
                return $this->rechazo('No existe ese aplicado.');
            }
            $aplicado = $filas['datos'][0];
            if ($aplicado['estado'] !== K_STOCKREGULARIZACION_ESTADO_ACTIVO || $aplicado['idstocksRegularizaciont'] !== null) {
                return $this->rechazo('Solo se documenta un aplicado abierto.');
            }
            if ($this->enTemporal($aplicado['idTemporal'], $aplicado['tipoTemporal'], $aplicado['idArticulo'])) {
                return $this->rechazo('Ese aplicado ya está en un albarán temporal.');
            }
            if (abs((float) $aplicado['stockModif'] - (float) $aplicado['anulado']) < 0.0005) {
                return $this->rechazo('No queda nada del aplicado que documentar.');
            }
            $porDia[$this->fechaDelConteo($aplicado)][] = $aplicado;
        }
        foreach ($porDia as $dia => $aplicados) {
            $lineas = array();
            foreach ($aplicados as $aplicado) {
                $linea = $this->lineaDeAplicado($aplicado, $tipo, $dia, $consumo);
                if ($linea === false) {
                    return $this->rechazo('No existe el producto de un aplicado.');
                }
                $lineas[] = $linea;
            }
            $idTemporal = $this->temporalDeLaCausa($tipo, $idCausa, $dia, $lineas, $idUsuario, $idTienda);
            if ($idTemporal === false) {
                return false;
            }
            foreach ($aplicados as $aplicado) {
                $marcado = $this->consultaDML(
                    'UPDATE stocksRegularizacion SET idTemporal = ?, tipoTemporal = ?, resolucion = ?, actualizado_en = NOW() WHERE id = ?',
                    array($idTemporal, $tipo, trim((string) $aplicado['resolucion'] . "\n" . $texto), (int) $aplicado['id'])
                );
                if ($marcado === false) {
                    return false;
                }
                // Su incidencia lo cuenta, sin cambiar de estado ni de responsable (TQB/CC-2026-050)
                $mensaje = 'Preparado el albarán temporal nº ' . (int) $idTemporal . ' de ' . ($tipo === self::TEMPORAL_COMPRAS ? 'compras' : 'ventas')
                    . ', sin guardar: «' . $texto . '». El aplicado sigue abierto hasta que se guarde el albarán.';
                if (!$this->anotarEnIncidencia($aplicado['idIncidencia'], $mensaje, $idUsuario)) {
                    return false;
                }
            }
        }
        return array('ok' => true);
    }

    public function soltarTemporalesPerdidos($idUsuario)
    {
        // @ Objetivo
        // Para la tarea «Caducar aplicados» (TQB/CC-2026-050): un aplicado abierto que apunta a un temporal que ya no lo
        // tiene —se borró el temporal o se quitó su línea, desde compras o ventas— deja de apuntarle, y su incidencia lo
        // cuenta. Así vuelve a poder anularse y caducar.
        // @ Devolvemos
        //      los aplicados soltados, o false si falla uno (los anteriores quedan hechos).
        $filas = $this->consulta(
            'SELECT id, idArticulo, idTemporal, tipoTemporal, idIncidencia FROM stocksRegularizacion'
            . ' WHERE idstocksRegularizaciont IS NULL AND estado = ? AND idTemporal IS NOT NULL ORDER BY id',
            array(K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        $soltados = array();
        foreach (empty($filas['datos']) ? array() : $filas['datos'] as $fila) {
            if ($this->enTemporal($fila['idTemporal'], $fila['tipoTemporal'], $fila['idArticulo'])) {
                continue;
            }
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirSoltarTemporalesPerdidos($fila, $idUsuario);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $hecho = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
            if (empty($hecho['ok'])) {
                return false;
            }
            $soltados[] = (int) $fila['id'];
        }
        return $soltados;
    }

    private function escribirSoltarTemporalesPerdidos($fila, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de soltarTemporalesPerdidos(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $suelto = $this->consultaDML('UPDATE stocksRegularizacion SET idTemporal = NULL, tipoTemporal = NULL, actualizado_en = NOW() WHERE id = ?', array((int) $fila['id']));
        $mensaje = 'El albarán temporal nº ' . (int) $fila['idTemporal'] . ' ya no lo tiene: el aplicado vuelve a estar sin explicar.';
        return ($suelto === false || !$this->anotarEnIncidencia($fila['idIncidencia'], $mensaje, $idUsuario)) ? false : array('ok' => true);
    }

    public function avisarTemporalOlvidado($idLinea, $idUsuario)
    {
        // @ Objetivo
        // Para la tarea «Caducar aplicados» (TQB/CC-2026-050): un aplicado que pasó el plazo pero sigue en su temporal no se
        // anula; su incidencia lo dice una sola vez.
        $filas = $this->consulta('SELECT idArticulo, idTemporal, tipoTemporal, idIncidencia FROM stocksRegularizacion WHERE id = ?', array((int) $idLinea));
        if (empty($filas['datos']) || empty($filas['datos'][0]['idIncidencia'])) {
            return true;
        }
        $fila = $filas['datos'][0];
        if (!$this->enTemporal($fila['idTemporal'], $fila['tipoTemporal'], $fila['idArticulo'])) {
            return true;
        }
        $mensaje = 'No se anuló: está en el albarán temporal nº ' . (int) $fila['idTemporal'] . ' de '
            . ($fila['tipoTemporal'] === self::TEMPORAL_COMPRAS ? 'compras' : 'ventas') . ', sin guardar.';
        $dicho = $this->consulta('SELECT id FROM modulo_incidencia WHERE num_incidencia = ? AND mensaje = ? LIMIT 1', array((int) $fila['idIncidencia'], $mensaje));
        if (!empty($dicho['datos'])) {
            return true;
        }
        return $this->anotarEnIncidencia($fila['idIncidencia'], $mensaje, $idUsuario);
    }

    private function temporalDeLaCausa($tipo, $idCausa, $dia, $lineas, $idUsuario, $idTienda)
    {
        // @ Objetivo
        // El temporal donde van las líneas: el del albarán guardado de esa causa y ese día, o el de uno nuevo.
        // Se reutiliza el temporal que ya tiene aplicados de esa causa y día. Un albarán guardado y facturado no se
        // toca: se crea otro del mismo día.
        // @ Devolvemos
        //      el id del temporal, o false si falla.
        $compras = $tipo === self::TEMPORAL_COMPRAS;
        $temporales = $compras ? 'albproltemporales' : 'albcliltemporales';
        $columnaCausa = $compras ? 'idProveedor' : 'idCliente';
        $columnaNumero = $compras ? 'Numalbpro' : 'Numalbcli';
        // 1. El temporal que ya está abierto para esa causa y día con líneas de conteo
        $abierto = $this->consulta(
            'SELECT t.id, t.Productos FROM ' . $temporales . ' t WHERE t.' . $columnaCausa . ' = ? AND DATE(t.Fecha) = ? ORDER BY t.id',
            array((int) $idCausa, $dia)
        );
        $elegido = null;
        foreach (empty($abierto['datos']) ? array() : $abierto['datos'] as $temporal) {
            foreach ((array) json_decode((string) $temporal['Productos'], true) as $linea) {
                if (!empty($linea['deConteo'])) {
                    $elegido = $temporal;
                    break 2;
                }
            }
        }
        // 2. El albarán guardado de ese día, con su temporal si ya lo abrieron. Como al modificarlo desde su pantalla:
        // primero, que no esté facturado (solo se busca el «Guardado»); después, pasarlo a «Sin guardar», y al final, su
        // temporal. Si no, la pantalla del albarán avisa de que el temporal y su albarán no cuadran.
        if ($elegido === null) {
            $guardado = $compras
                ? $this->consulta('SELECT id FROM albprot WHERE idProveedor = ? AND DATE(Fecha) = ? AND estado = ? ORDER BY id LIMIT 1 FOR UPDATE', array((int) $idCausa, $dia, 'Guardado'))
                : $this->consulta('SELECT id FROM albclit WHERE idCliente = ? AND DATE(Fecha) = ? AND estado = ? ORDER BY id LIMIT 1 FOR UPDATE', array((int) $idCausa, $dia, 'Guardado'));
            if (!empty($guardado['datos'])) {
                $idAlbaran = (int) $guardado['datos'][0]['id'];
                // Compras escribe «Sin Guardar» y ventas «Sin guardar»: cada pantalla compara con el suyo
                $sinGuardar = $compras
                    ? $this->consultaDML('UPDATE albprot SET estado = ? WHERE id = ?', array('Sin Guardar', $idAlbaran))
                    : $this->consultaDML('UPDATE albclit SET estado = ? WHERE id = ?', array('Sin guardar', $idAlbaran));
                if ($sinGuardar === false) {
                    return false;
                }
                $existente = $this->consulta('SELECT id, Productos FROM ' . $temporales . ' WHERE ' . $columnaNumero . ' = ? LIMIT 1', array($idAlbaran));
                if (!empty($existente['datos'])) {
                    $elegido = $existente['datos'][0];
                } else {
                    $propias = $this->lineasDeUnAlbaran($tipo, $idAlbaran);
                    $nuevo = $this->crearTemporal($tipo, $idCausa, $dia, $propias, $idUsuario, $idTienda, $idAlbaran);
                    if ($nuevo === false) {
                        return false;
                    }
                    $elegido = array('id' => $nuevo, 'Productos' => json_encode($propias));
                }
            }
        }
        if ($elegido === null) {
            return $this->crearTemporal($tipo, $idCausa, $dia, $lineas, $idUsuario, $idTienda, 0);
        }
        $todas = array_merge((array) json_decode((string) $elegido['Productos'], true), $lineas);
        $escrito = $this->consultaDML('UPDATE ' . $temporales . ' SET Productos = ? WHERE id = ?', array(json_encode($this->numerarLineas($todas)), (int) $elegido['id']));
        return $escrito === false ? false : (int) $elegido['id'];
    }

    private function lineasDeUnAlbaran($tipo, $idAlbaran)
    {
        // @ Objetivo
        // Las líneas activas de un albarán guardado, con la forma que tienen en su temporal.
        if ($tipo === self::TEMPORAL_COMPRAS) {
            $filas = $this->consulta('SELECT * FROM albprolinea WHERE idalbpro = ? AND estadoLinea = ? ORDER BY nfila', array((int) $idAlbaran, 'Activo'));
        } else {
            $filas = $this->consulta('SELECT * FROM albclilinea WHERE idalbcli = ? AND estadoLinea = ? ORDER BY nfila', array((int) $idAlbaran, 'Activo'));
        }
        $lineas = array();
        foreach (empty($filas['datos']) ? array() : $filas['datos'] as $fila) {
            $comun = array('idArticulo' => (int) $fila['idArticulo'], 'cref' => $fila['cref'], 'ccodbar' => $fila['ccodbar'], 'cdetalle' => $fila['cdetalle'],
                'ncant' => (float) $fila['ncant'], 'nunidades' => (float) $fila['nunidades'], 'iva' => (float) $fila['iva']);
            if ($tipo === self::TEMPORAL_COMPRAS) {
                $linea = $comun + array('ultimoCoste' => (float) $fila['costeSiva'], 'importe' => round((float) $fila['ncant'] * (float) $fila['costeSiva'], 2),
                    'estado' => 'Activo', 'ref_prov' => $fila['ref_prov']);
                // Solo las que vienen de un pedido llevan su número: la pantalla del albarán busca el adjunto de cada uno
                if ((int) $fila['idpedpro'] > 0) {
                    $linea['idpedpro'] = (int) $fila['idpedpro'];
                }
                $lineas[] = $linea;
            } else {
                $lineas[] = $comun + array('pvpSiva' => (float) $fila['pvpSiva'], 'precioCiva' => (float) $fila['precioCiva'],
                    'importe' => round((float) $fila['ncant'] * (float) $fila['pvpSiva'], 2), 'estadoLinea' => 'Activo', 'estado' => 'Activo', 'NumpedCli' => (int) $fila['NumpedCli']);
            }
        }
        return $lineas;
    }

    private function numerarLineas($lineas)
    {
        // @ Objetivo
        // Las líneas de un temporal con su número de fila, 1, 2, 3… en su orden: la pantalla del albarán lo usa para
        // dibujar la línea y para borrarla.
        $numeradas = array();
        foreach (array_values((array) $lineas) as $posicion => $linea) {
            $linea['nfila'] = $posicion + 1;
            $numeradas[] = $linea;
        }
        return $numeradas;
    }

    private function crearTemporal($tipo, $idCausa, $dia, $lineas, $idUsuario, $idTienda, $idAlbaran)
    {
        // @ Objetivo
        // Un temporal nuevo, para un albarán nuevo (`$idAlbaran` 0) o para modificar uno guardado, con la fecha del conteo.
        $fecha = $dia . ' 00:00:00';
        $lineas = $this->numerarLineas($lineas);
        // Sin número de albarán, la columna se deja sin escribir: un albarán nuevo no lo tiene todavía
        if ($tipo === self::TEMPORAL_COMPRAS) {
            $columnas = 'Su_numero, estadoAlbPro, idTienda, idUsuario, Fecha, idProveedor, Productos, Pedidos';
            $valores = array('', $idAlbaran > 0 ? 'Sin Guardar' : 'Nuevo', (int) $idTienda, (int) $idUsuario, $fecha, (int) $idCausa, json_encode($lineas), '[]');
            if ($idAlbaran > 0) {
                $columnas = 'Numalbpro, ' . $columnas;
                array_unshift($valores, $idAlbaran);
            }
            $escrito = $this->consultaDML('INSERT INTO albproltemporales (' . $columnas . ') VALUES (' . implode(', ', array_fill(0, count($valores), '?')) . ')', $valores);
        } else {
            $columnas = 'idTienda, idUsuario, fechaInicio, Fecha, idCliente, Productos, Pedidos';
            $valores = array((int) $idTienda, (int) $idUsuario, date('Y-m-d H:i:s'), $fecha, (int) $idCausa, json_encode($lineas), '[]');
            if ($idAlbaran > 0) {
                $columnas = 'Numalbcli, ' . $columnas;
                array_unshift($valores, $idAlbaran);
            }
            $escrito = $this->consultaDML('INSERT INTO albcliltemporales (' . $columnas . ') VALUES (' . implode(', ', array_fill(0, count($valores), '?')) . ')', $valores);
        }
        return $escrito === false ? false : (int) $escrito['insert_id'];
    }

    public function avisarAplicadosAbiertos($productos, $idTienda)
    {
        // @ Objetivo
        // Al guardar un albarán de compras o de ventas: si lleva productos con un aplicado abierto, el aviso para que
        // se anule a la vez; entre que se guarda el documento y se anula el aplicado, la diferencia cuenta dos veces.
        // El aviso espera en la sesión hasta que lo enseña el listado de albaranes.
        // @ Parametros
        //      $productos -> las líneas del albarán, ya decodificadas (arrays u objetos).
        $ids = array();
        foreach ((array) $productos as $linea) {
            $linea = (array) $linea;
            $activa = isset($linea['estado']) ? $linea['estado'] : (isset($linea['estadoLinea']) ? $linea['estadoLinea'] : 'Activo');
            if (isset($linea['idArticulo']) && strtolower($activa) === 'activo') {
                $ids[(int) $linea['idArticulo']] = true;
            }
        }
        if (count($ids) === 0) {
            return;
        }
        $filas = $this->consulta(
            'SELECT DISTINCT a.articulo_name FROM stocksRegularizacion r JOIN articulos a ON a.idArticulo = r.idArticulo'
            . ' WHERE r.idArticulo IN (' . implode(',', array_keys($ids)) . ') AND r.idTienda = ? AND r.estado = ? AND r.idstocksRegularizaciont IS NULL ORDER BY a.articulo_name',
            array((int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        if (!empty($filas['datos'])) {
            $_SESSION['avisoAplicados'] = implode(', ', array_column($filas['datos'], 'articulo_name'));
        }
    }

    public function hayAplicadosEnTemporal($tipo, $idTemporal)
    {
        // @ Objetivo
        // Si el temporal lleva líneas de aplicados de conteo: entonces su guardado es todo o nada.
        $filas = $this->consulta(
            'SELECT COUNT(*) AS total FROM stocksRegularizacion WHERE idTemporal = ? AND tipoTemporal = ? AND estado = ?',
            array((int) $idTemporal, $tipo, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        return !empty($filas['datos']) && (int) $filas['datos'][0]['total'] > 0;
    }

    public function documentarPorTemporal($tipo, $idTemporal, $idAlbaran, $idUsuario)
    {
        // @ Objetivo
        // Al guardar un albarán, dentro de su transacción: cada aplicado que estaba en su temporal y sigue llevando su
        // línea pasa a «Documentado», su ajuste se quita del stock —el albarán ya pone la diferencia, así que el
        // stock no se mueve— y su incidencia de la diferencia se resuelve con el albarán y lo escrito.
        // @ Devolvemos
        //      true, o false si algo falla y hay que deshacer el guardado.
        $filas = $this->consulta(
            'SELECT * FROM stocksRegularizacion WHERE idTemporal = ? AND tipoTemporal = ? AND estado = ? AND idstocksRegularizaciont IS NULL FOR UPDATE',
            array((int) $idTemporal, $tipo, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        if ($filas === false || isset($filas['error'])) {
            return false;
        }
        foreach (empty($filas['datos']) ? array() : $filas['datos'] as $aplicado) {
            if (!$this->enTemporal($aplicado['idTemporal'], $tipo, $aplicado['idArticulo'])) {
                // Quitaron su línea del temporal: sigue abierto, sin marca
                if ($this->consultaDML('UPDATE stocksRegularizacion SET idTemporal = NULL, tipoTemporal = NULL WHERE id = ?', array((int) $aplicado['id'])) === false) {
                    return false;
                }
                continue;
            }
            $resto = (float) $aplicado['stockModif'] - (float) $aplicado['anulado'];
            $estado = $this->consultaDML(
                'UPDATE stocksRegularizacion SET estado = ?, idTemporal = NULL, tipoTemporal = NULL, actualizado_en = NOW() WHERE id = ?',
                array(K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO, (int) $aplicado['id'])
            );
            $stock = $this->consultaDML(
                'UPDATE articulosStocks SET stockOn = stockOn - ?, fechaRegularizacion = NOW(), usuarioRegularizacion = ? WHERE idArticulo = ? AND idTienda = ?',
                array($resto, (int) $idUsuario, (int) $aplicado['idArticulo'], (int) $aplicado['idTienda'])
            );
            if ($estado === false || $stock === false) {
                return false;
            }
            if (!empty($aplicado['idIncidencia'])) {
                $incidencias = new ClaseIncidencia(parent::getDbo());
                $origen = $tipo === self::TEMPORAL_COMPRAS ? 'mod_compras' : 'mod_ventas';
                $vista = 'albaran';
                $datos = json_encode(array('vista' => $vista, 'idReal' => (string) (int) $idAlbaran));
                $texto = 'Documentado en el albarán nº ' . (int) $idAlbaran . ': ' . trim((string) $aplicado['resolucion']);
                $anotada = $incidencias->addIncidencia($origen, $datos, $texto, '1', (int) $aplicado['idIncidencia'], false, (int) $idUsuario);
                if (isset($anotada['error'])) {
                    return false;
                }
            }
        }
        return true;
    }

    public function crear($idTienda, $idUsuario, $idsProductos, $vacia = false, $tipo = 'A mano', $porQue = array(), $responsable = 0)
    {
        // @ Objetivo
        // Crear una hoja en creación, con cada producto una vez y sin contar. Vacía, como un albarán nuevo, si
        // se pide así: los productos se añaden después. Desde un informe, con su tipo y el porqué de cada
        // producto ($porQue, por su identificador). La incidencia de la hoja queda sin asignar o, con $responsable, a su
        // nombre; quien llama ya ha comprobado que puede contar.
        // @ Devolvemos
        //      array ['ok' => true, 'id' => ..] o ['ok' => false, 'motivo' => ..].
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idsProductos))));
        if (count($ids) === 0 && !$vacia) {
            return $this->rechazo('No hay productos seleccionados para la hoja de conteo.');
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirCrear($idTienda, $idUsuario, $ids, $tipo, $porQue, $responsable);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirCrear($idTienda, $idUsuario, $ids, $tipo, $porQue, $responsable)
    {
        // @ Objetivo
        // Las escrituras de crear(), dentro de la transacción que abre: un false o un rechazo la deshacen.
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
        // Su incidencia: contar la hoja, sin asignar o a quien se haya elegido, con la hoja como documento
        $incidencia = $this->abrirIncidencia('Contar la hoja nº ' . $hoja['insert_id'], 'hoja', $hoja['insert_id'], (int) $responsable, $idUsuario);
        if ($incidencia === false) {
            return false;
        }
        $guardada = $this->consultaDML('UPDATE stocksRegularizaciont SET idIncidencia = ? WHERE id = ?', array($incidencia, $hoja['insert_id']));
        return $guardada === false ? false : array('ok' => true, 'id' => $hoja['insert_id']);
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
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirAnadir($id, $nuevos, $idTienda, $idUsuario);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirAnadir($id, $nuevos, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de anadir(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        if (!$this->hojaSigueEn($id, array(self::HOJA_EN_CREACION))) {
            return $this->rechazo('Solo se añaden productos a una hoja en creación.');
        }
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
    }

    public function quitar($id, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Quitar un producto de una hoja en creación: queda borrado, la fila no se borra.
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            return $this->rechazo('Solo se quitan productos de una hoja en creación.');
        }
        if ($this->reservadaPorOtro($idLinea, $idUsuario)) {
            return $this->rechazo('Otra persona está contando ese producto.');
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirQuitar($id, $idLinea, $idUsuario);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirQuitar($id, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de quitar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $linea = $this->consultaDML(
            'UPDATE stocksRegularizacion SET estado = ?, actualizado_en = NOW() WHERE id = ? AND idstocksRegularizaciont = ?',
            array(K_STOCKREGULARIZACION_ESTADO_BORRADO, (int) $idLinea, (int) $id)
        );
        if ($linea === false || $linea['affected_rows'] !== 1) {
            return false;
        }
        return $this->modificada($id, $idUsuario) ? array('ok' => true) : false;
    }

    public function empezar($id, $idTienda, $idUsuario, $desde = '')
    {
        // @ Objetivo
        // Empezar el conteo: guardar la hora y el stock que tiene el programa de cada producto en
        // este momento, y pasar la hoja a conteo. Lo llaman «Iniciar conteo» de la hoja ($desde 'hoja') e imprimir
        // una hoja en creación desde la lista (TQB/CC-2026-053), y su incidencia lo anota.
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            return $this->rechazo('Solo se empieza a contar una hoja en creación.');
        }
        if (count($this->productos($id)) === 0) {
            return $this->rechazo('La hoja no tiene productos que contar.');
        }
        $paso = $desde === 'hoja' ? 'Conteo iniciado desde la hoja.' : 'Conteo empezado al imprimir la hoja.';
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirEmpezar($id, $idTienda, $idUsuario, $hoja, $paso);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirEmpezar($id, $idTienda, $idUsuario, $hoja, $paso)
    {
        // @ Objetivo
        // Las escrituras de empezar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        if (!$this->hojaSigueEn($id, array(self::HOJA_EN_CREACION))) {
            return $this->rechazo('Solo se empieza a contar una hoja en creación.');
        }
        $estado = $this->consultaDML(
            'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
            array(self::HOJA_EN_CONTEO, (int) $idUsuario, (int) $id)
        );
        if ($estado === false || !$this->tomarInicio($id, $idTienda) || !$this->anotarEnLaIncidenciaDeLaHoja($hoja, $paso, $idUsuario)) {
            return false;
        }
        return array('ok' => true);
    }

    public function reimprimir($id, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Al imprimir una hoja en conteo sin nada contado, volver a tomar la hora de inicio y el stock de cada producto:
        // el papel nuevo se cuenta desde ahora. Con algo contado no se toca: la hora de inicio vigila los movimientos de
        // lo ya contado (aplicable()) (TQB/CC-2026-053).
        // @ Devolvemos
        //      array ['ok' => true, 'tomado' => bool] o ['ok' => false, 'motivo' => ..].
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CONTEO) {
            return $this->rechazo('Solo se vuelve a tomar el inicio de una hoja en conteo.');
        }
        foreach ($this->productos($id) as $producto) {
            if ($producto['stockFinal'] !== null) {
                return array('ok' => true, 'tomado' => false);
            }
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirReimprimir($id, $idTienda, $idUsuario, $hoja);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirReimprimir($id, $idTienda, $idUsuario, $hoja)
    {
        // @ Objetivo
        // Las escrituras de reimprimir(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        if (!$this->tomarInicio($id, $idTienda)
            || !$this->anotarEnLaIncidenciaDeLaHoja($hoja, 'Hoja impresa de nuevo: hora y stock de inicio tomados otra vez.', $idUsuario)) {
            return false;
        }
        return array('ok' => true, 'tomado' => true);
    }

    private function tomarInicio($id, $idTienda)
    {
        // @ Objetivo
        // Guardar como inicio del conteo la hora de ahora y el stock que tiene el programa de cada producto sin contar.
        $stock = $this->consultaDML(
            'UPDATE stocksRegularizacion r LEFT JOIN articulosStocks s ON s.idArticulo = r.idArticulo AND s.idTienda = ?'
            . ' SET r.stockActual = IFNULL(s.stockOn, 0), r.actualizado_en = NOW()'
            . ' WHERE r.idstocksRegularizaciont = ? AND r.estado = ?',
            array((int) $idTienda, (int) $id, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
        );
        $hora = $this->consultaDML('UPDATE stocksRegularizaciont SET fechaInicio = NOW() WHERE id = ?', array((int) $id));
        return $stock !== false && $hora !== false;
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
        $idTiendaHoja = (int) $hoja['idTienda'];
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
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirGuardar($id, $fin, $valores, $idUsuario, $idTiendaHoja);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirGuardar($id, $fin, $valores, $idUsuario, $idTiendaHoja)
    {
        // @ Objetivo
        // Las escrituras de guardar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        if (!$this->hojaSigueEn($id, array(self::HOJA_EN_CONTEO))) {
            return $this->rechazo('Solo se guarda lo contado de una hoja en conteo.');
        }
        // El ayudante de la base envía un null como texto vacío: el vacío va escrito en la sentencia.
        $reservadas = array();
        foreach ($valores as $idLinea => $valor) {
            // Un producto que otra persona está contando desde el móvil no se pisa: se dice cuál. Si la línea no tiene el
            // stock del inicio (la hoja se empezó con tarjetas), toma el de este momento.
            if ($this->reservadaPorOtro($idLinea, $idUsuario)) {
                $reservadas[] = (int) $idLinea;
            }
            $parametros = array($idLinea, (int) $id, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR, (int) $idUsuario);
            $stockFinal = 'stockFinal = NULL';
            if ($valor !== null) {
                // Lo contado con tarjeta y cambiado aquí deja de ser de tarjeta: sin su hora, al aplicar se mira toda
                // la hoja (TQB/CC-2026-046). Va antes que stockFinal, que aún tiene lo de la tarjeta.
                $stockFinal = 'fechaConteo = IF(stockFinal <=> ?, fechaConteo, NULL), stockFinal = ?, stockActual = IFNULL(stockActual, IFNULL((SELECT s.stockOn FROM articulosStocks s WHERE s.idArticulo = stocksRegularizacion.idArticulo AND s.idTienda = ?), 0))';
                array_unshift($parametros, (int) $idTiendaHoja);
                array_unshift($parametros, $valor);
                array_unshift($parametros, $valor);
            }
            $linea = $this->consultaDML(
                'UPDATE stocksRegularizacion SET ' . $stockFinal . ', actualizado_en = NOW() WHERE id = ? AND idstocksRegularizaciont = ? AND estado = ?'
                . ' AND ' . $this->condicionLibrePara(),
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
        $respuesta = array('ok' => true);
        if (count($reservadas) > 0) {
            $respuesta['reservadas'] = $reservadas;
        }
        return $hoja === false ? false : $respuesta;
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
        // La hora de fin se da al minuto y la de inicio lleva segundos: se comparan al minuto
        if (substr($hoja['fechaFinal'], 0, 16) < substr($hoja['fechaInicio'], 0, 16)) {
            return $this->rechazo('La hora de fin del conteo es anterior a la de inicio.');
        }
        // Con la hora de la base, la misma que escribe la de inicio: la de PHP puede ir en otra zona.
        $ahora = $this->consulta('SELECT NOW() AS ahora');
        if ($hoja['fechaFinal'] > $ahora['datos'][0]['ahora']) {
            return $this->rechazo('La hora de fin del conteo es posterior a este momento.');
        }
        $productos = $this->productos($id);
        $contados = 0;
        foreach ($productos as $producto) {
            if ($producto['stockFinal'] !== null) {
                $contados++;
            }
        }
        if ($contados === 0) {
            return $this->rechazo('No hay ningún producto contado. Una hoja sin datos se anula.');
        }
        $resultado = $this->resultadoDelConteo($productos);
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirTerminar($id, $idUsuario, $hoja, $resultado);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirTerminar($id, $idUsuario, $hoja, $resultado)
    {
        // @ Objetivo
        // Las escrituras de terminar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        if (!$this->hojaSigueEn($id, array(self::HOJA_EN_CONTEO))) {
            return $this->rechazo('Solo se da por terminada una hoja en conteo.');
        }
        $lineas = $this->consultaDML(
            'UPDATE stocksRegularizacion SET stockModif = stockFinal - stockActual, fechaRegularizacion = IFNULL(fechaConteo, ?), idUsuario = ?, estado = ?, actualizado_en = NOW()'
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
        return $this->resolverIncidenciaDeLaHoja($hoja, 'La hoja se dio por terminada: ' . $resultado . '.', $idUsuario) ? array('ok' => true) : false;
    }

    private function resultadoDelConteo($productos)
    {
        // @ Objetivo
        // El resultado de la hoja para su incidencia, con las cuentas del «Resumen» de la pantalla: productos, contados,
        // cuántos con diferencia y lo que falta y sobra (TQB/CC-2026-048).
        include_once dirname(__DIR__) . '/funciones.php';
        $contados = 0;
        $conDiferencia = 0;
        $faltan = 0.0;
        $sobran = 0.0;
        foreach ($productos as $producto) {
            if ($producto['stockFinal'] === null) {
                continue;
            }
            $contados++;
            $diferencia = $producto['stockActual'] === null ? 0.0 : (float) $producto['stockFinal'] - (float) $producto['stockActual'];
            if (abs($diferencia) >= 0.0005) {
                $conDiferencia++;
                if ($diferencia < 0) {
                    $faltan -= $diferencia;
                } else {
                    $sobran += $diferencia;
                }
            }
        }
        $total = count($productos);
        $texto = $total . ($total === 1 ? ' producto, ' : ' productos, ') . $contados . ($contados === 1 ? ' contado, ' : ' contados, ');
        if ($conDiferencia === 0) {
            return $texto . 'ninguno con diferencia';
        }
        $partes = array();
        if ($faltan >= 0.0005) {
            $partes[] = 'faltan ' . cantidadHojaConteo($faltan);
        }
        if ($sobran >= 0.0005) {
            $partes[] = 'sobran ' . cantidadHojaConteo($sobran);
        }
        return $texto . $conDiferencia . ' con diferencia (' . implode(', ', $partes) . ')';
    }

    public function aplicadosAbiertos($idArticulo, $idTienda, $bloquear = false)
    {
        // @ Objetivo
        // Los aplicados abiertos de un producto en una tienda: las regularizaciones activas sin hoja, que
        // corrigieron el stock y todavía no se han resuelto. También los ajustes de antes, sin motivo.
        // Con $bloquear, las filas quedan bloqueadas hasta el final de la transacción de quien llama.
        $filas = $this->consulta(
            'SELECT id, fechaRegularizacion, stockModif - anulado AS stockModif, origen, idConteo FROM stocksRegularizacion'
            . ' WHERE idArticulo = ? AND idTienda = ? AND estado = ? AND idstocksRegularizaciont IS NULL ORDER BY fechaRegularizacion' . ($bloquear ? ' FOR UPDATE' : ''),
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
        // Se comprueba dentro de la transacción y con las filas bloqueadas: dos órdenes a la vez no aplican dos veces
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirAplicar($idLinea, $origen, $idTienda, $idUsuario);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirAplicar($idLinea, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de aplicar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $comprobado = $this->aplicable($idLinea, $origen, $idTienda);
        if (isset($comprobado['motivo'])) {
            return $this->rechazo($comprobado['motivo']);
        }
        return $this->escribirAplicado($comprobado, $origen, $idTienda, $idUsuario) ? array('ok' => true) : false;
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
        $productos = $this->productos($id);
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirAplicarHoja($productos, $origen, $idTienda, $idUsuario);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirAplicarHoja($productos, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de aplicarHoja(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // Se comprueba cada producto dentro de la transacción y con las filas bloqueadas
        $aplicables = array();
        $saltados = 0;
        $saltadosPorMotivo = array();
        foreach ($productos as $producto) {
            $comprobado = $this->aplicable($producto['id'], $origen, $idTienda);
            if (isset($comprobado['motivo'])) {
                $saltados++;
                $saltadosPorMotivo[$comprobado['motivo']][] = $producto['articulo_name'];
            } else {
                $aplicables[] = $comprobado;
            }
        }
        foreach ($aplicables as $comprobado) {
            if (!$this->escribirAplicado($comprobado, $origen, $idTienda, $idUsuario)) {
                return false;
            }
        }
        return array('ok' => true, 'aplicados' => count($aplicables), 'saltados' => $saltados, 'saltadosPorMotivo' => $saltadosPorMotivo);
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
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirRegularizarDesdeFicha($idArticulo, $stockReal, $idTienda, $idUsuario, $stockHoy);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        $registrado = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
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

    private function escribirRegularizarDesdeFicha($idArticulo, $stockReal, $idTienda, $idUsuario, $stockHoy)
    {
        // @ Objetivo
        // Las escrituras de regularizarDesdeFicha(), dentro de la transacción que abre: un false o un rechazo la deshacen.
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
            'SELECT r.*, h.estado AS estadoHoja, h.fechaInicio AS inicioHoja, h.fechaFinal AS finHoja, a.articulo_name FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' JOIN articulos a ON a.idArticulo = r.idArticulo WHERE r.id = ? FOR UPDATE',
            array((int) $idLinea)
        );
        if (empty($filas['datos'])) {
            return array('motivo' => 'No existe ese producto de una hoja de conteo.');
        }
        $linea = $filas['datos'][0];
        if ((int) $linea['idTienda'] !== (int) $idTienda) {
            return array('motivo' => 'Ese producto es de una hoja de otra tienda.');
        }
        if ($linea['estadoHoja'] !== self::HOJA_CONTADA || $linea['estado'] !== K_STOCKREGULARIZACION_ESTADO_CONTADO) {
            return array('motivo' => 'Solo se aplica un producto contado de una hoja contada.');
        }
        $diferencia = (float) $linea['stockFinal'] - (float) $linea['stockActual'];
        if (abs($diferencia) < 0.0005) {
            return array('motivo' => 'El producto no tiene diferencia que aplicar.');
        }
        // Un aplicado anulado entero ya no cuenta: el conteo se puede volver a aplicar (TQB/CC-2026-045)
        $yaAplicado = $this->consulta('SELECT id FROM stocksRegularizacion WHERE idConteo = ? AND estado <> ? FOR UPDATE', array((int) $idLinea, K_STOCKREGULARIZACION_ESTADO_ANULADO));
        if (!empty($yaAplicado['datos'])) {
            return array('motivo' => 'Ese conteo ya se aplicó.');
        }
        $maximo = $this->configuracionConteo()['max_aplicados_abiertos'];
        $abiertos = count($this->aplicadosAbiertos($linea['idArticulo'], $idTienda, true));
        if ($maximo === 1 && $abiertos > 0) {
            return array('motivo' => 'El producto tiene un aplicado abierto: hay que resolverlo antes de aplicar otro.');
        }
        if ($maximo !== 1) {
            if ($maximo > 0 && $abiertos >= $maximo) {
                return array('motivo' => 'El producto ya tiene ' . $abiertos . ' aplicados abiertos, el máximo del local: hay que resolver alguno antes de aplicar otro.');
            }
            if ($this->aplicadoDesdeElInicio($linea['idArticulo'], $idTienda, $linea['inicioHoja'])) {
                return array('motivo' => 'Otro aplicado de este producto se hizo desde que empezó la hoja: cuéntalo otra vez.');
            }
        }
        // Contado con tarjeta, se comparó con el stock del momento de guardarlo: solo cuenta el rato en que su tarjeta
        // estuvo abierta. Si no, toda la hoja (TQB/CC-2026-046).
        $desde = $linea['inicioHoja'];
        $hasta = $linea['finHoja'];
        if (!empty($linea['cuentaDesde']) && !empty($linea['fechaConteo'])) {
            $desde = $linea['cuentaDesde'];
            $hasta = $linea['fechaConteo'];
        }
        if ($this->movimientoDuranteElConteo($linea['idArticulo'], $idTienda, $desde, $hasta)) {
            return array('motivo' => 'Durante el conteo hubo un movimiento de este producto: cuéntalo otro día.');
        }
        return array('linea' => $linea, 'diferencia' => $diferencia);
    }

    private function aplicadoDesdeElInicio($idArticulo, $idTienda, $inicio)
    {
        // @ Objetivo
        // Con más de un aplicado abierto permitido: saber si el producto tiene un aplicado —abierto o ya documentado, sin
        // hoja, y no anulado entero— hecho desde la hora de inicio de la hoja. Esa corrección ya cuenta la misma diferencia
        // y el conteo la corregiría dos veces. Sin hora de inicio no hay desde cuándo comprobar.
        // @ Devolvemos
        //      true si lo hay.
        if (empty($inicio)) {
            return false;
        }
        $filas = $this->consulta(
            'SELECT id FROM stocksRegularizacion WHERE idArticulo = ? AND idTienda = ? AND idstocksRegularizaciont IS NULL'
            . ' AND estado IN (?, ?) AND stockModif - anulado <> 0 AND fechaRegularizacion >= ? LIMIT 1',
            array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO, $inicio)
        );
        return !empty($filas['datos']);
    }

    private function movimientoDuranteElConteo($idArticulo, $idTienda, $inicio, $fin)
    {
        // @ Objetivo
        // Saber si el producto tuvo un movimiento —un ticket, un albarán de venta o uno de compra— entre la hora de
        // inicio y la de fin de la hoja: la diferencia del conteo lo contaría dos veces. Un albarán de compra cuenta
        // también si se guardó en ese rato, aunque su fecha sea otra. Sin una de las dos horas no hay nada que comprobar.
        // @ Devolvemos
        //      true si lo hubo.
        if (empty($inicio) || empty($fin)) {
            return false;
        }
        $filas = $this->consulta(
            '(SELECT 1 FROM ticketst t JOIN ticketslinea l ON l.idticketst = t.id'
            . " WHERE l.idArticulo = ? AND l.estadoLinea = 'Activo' AND t.idTienda = ? AND t.Fecha BETWEEN ? AND ?)"
            . ' UNION ALL (SELECT 1 FROM albclit c JOIN albclilinea l ON l.idalbcli = c.id'
            . ' WHERE l.idArticulo = ? AND c.idTienda = ? AND c.Fecha BETWEEN ? AND ?)'
            . ' UNION ALL (SELECT 1 FROM albprot a JOIN albprolinea l ON l.idalbpro = a.id'
            . ' WHERE l.idArticulo = ? AND a.idTienda = ? AND (a.Fecha BETWEEN ? AND ? OR a.fechaModificacion BETWEEN ? AND ?))'
            . ' LIMIT 1',
            array((int) $idArticulo, (int) $idTienda, $inicio, $fin, (int) $idArticulo, (int) $idTienda, $inicio, $fin,
                (int) $idArticulo, (int) $idTienda, $inicio, $fin, $inicio, $fin)
        );
        return !empty($filas['datos']);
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
        // Vuelto a aplicar, el conteo sigue en la incidencia de su último aplicado anulado: la reabre, con un paso que
        // lleva el aplicado nuevo, y pasa a quien aplica (TQB/CC-2026-047)
        $anterior = $this->consulta(
            'SELECT idIncidencia FROM stocksRegularizacion WHERE idConteo = ? AND id <> ? AND estado = ? AND idIncidencia IS NOT NULL ORDER BY id DESC LIMIT 1',
            array((int) $linea['id'], (int) $aplicado['insert_id'], K_STOCKREGULARIZACION_ESTADO_ANULADO)
        );
        if (!empty($anterior['datos'])) {
            $incidencia = (int) $anterior['datos'][0]['idIncidencia'];
            $datos = json_encode(array('vista' => 'aplicado', 'idReal' => (string) (int) $aplicado['insert_id'], 'usuarioSelec' => (string) (int) $idUsuario));
            $mensaje = 'Se volvió a aplicar el conteo de la hoja nº ' . $linea['idstocksRegularizaciont'] . ': aplicado nº ' . $aplicado['insert_id'] . ' (' . $comprobado['diferencia'] . ')';
            $paso = (new ClaseIncidencia(parent::getDbo()))->addIncidencia('mod_producto', $datos, $mensaje, '0', $incidencia, false, (int) $idUsuario);
            if (isset($paso['error'])) {
                $incidencia = false;
            }
        } else {
            // Su incidencia: una por producto aplicado, de quien aplica, con el producto y la hoja como documentos
            $incidencia = $this->abrirIncidencia(
                'Averiguar la diferencia de ' . $linea['articulo_name'] . ' (' . $comprobado['diferencia'] . ') de la hoja nº ' . $linea['idstocksRegularizaciont']
                . ', aplicada como ' . $origen . '.',
                'producto', $linea['idArticulo'], $idUsuario, $idUsuario, array(array('hoja', $linea['idstocksRegularizaciont']), array('aplicado', $aplicado['insert_id']))
            );
        }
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

    private function anotarEnLaIncidenciaDeLaHoja($hoja, $mensaje, $idUsuario)
    {
        // @ Objetivo
        // Un paso en la incidencia de la hoja, si la tiene, que conserva su estado y su responsable (TQB/CC-2026-049).
        return $this->anotarEnIncidencia($hoja['idIncidencia'] ?? null, $mensaje, $idUsuario);
    }

    private function anotarEnIncidencia($numero, $mensaje, $idUsuario, $origen = 'mod_producto', $datos = '{}')
    {
        // @ Objetivo
        // Un paso en una incidencia, si la hay, que conserva su estado y su responsable: cuenta un hecho, no la mueve.
        // $origen y $datos, los de un documento que el paso lleva (sin usuarioSelec, para no cambiar el responsable).
        if (empty($numero)) {
            return true;
        }
        $fila = $this->consulta('SELECT estado FROM modulo_incidenciat WHERE id = ?', array((int) $numero));
        $estado = empty($fila['datos']) ? false : array_search($fila['datos'][0]['estado'], ClaseIncidencia::ESTADOS, true);
        $incidencias = new ClaseIncidencia(parent::getDbo());
        $paso = $incidencias->addIncidencia($origen, $datos, $mensaje, $estado === false ? '0' : (string) $estado, (int) $numero, false, (int) $idUsuario);
        return !isset($paso['error']);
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

    const TIPO_DE_UN_PEDIDO = 'De un pedido';
    const MOTIVO_CEROS = 'Productos de peso a 0';

    public function contarPedido($idPedido, $idTemporal, $idTienda, $idUsuario, $responsable = 0)
    {
        // @ Objetivo
        // Contar desde un pedido de compras, guardado o en preparación: una hoja «De un pedido» con todos sus productos
        // y su incidencia del conteo con el pedido como documento. Con una hoja abierta de ese pedido no se crea otra.
        // Si el pedido está en preparación, aún no tiene número: la hoja queda marcada con su temporal hasta que se
        // guarde (enlazarConPedido).
        // @ Devolvemos
        //      array ['ok' => true, 'id' => hoja, 'creada' => true/false] o ['ok' => false, 'motivo' => ..].
        // $responsable (0, sin asignar) es quien se encarga de la incidencia de la hoja: tiene que ser una de las personas
        // que pueden contar (personasParaContar); con una hoja ya abierta no se crea otra ni se cambia su responsable.
        $ids = $this->productosDelPedido($idPedido, $idTemporal);
        if ($ids === false) {
            return $this->rechazo('No existe el pedido.');
        }
        if (count($ids) === 0) {
            return $this->rechazo('El pedido no tiene productos que contar.');
        }
        $responsable = (int) $responsable;
        if ($responsable !== 0 && !in_array($responsable, array_map('intval', array_column($this->personasParaContar(), 'id')), true)) {
            return $this->rechazo('Esa persona no puede encargarse del conteo.');
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirContarPedido($idPedido, $idTemporal, $idTienda, $idUsuario, $ids, $responsable);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirContarPedido($idPedido, $idTemporal, $idTienda, $idUsuario, $ids, $responsable)
    {
        // @ Objetivo
        // Las escrituras de contarPedido(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // El pedido se bloquea: dos pulsaciones a la vez esperan y la segunda encuentra la hoja ya creada
        $this->bloquearPedido($idPedido, $idTemporal);
        $abierta = $this->hojaAbiertaDelPedido($idPedido, $idTemporal);
        if ($abierta !== null) {
            return array('ok' => true, 'id' => (int) $abierta['id'], 'creada' => false);
        }
        $hoja = $this->crear($idTienda, $idUsuario, $ids, false, self::TIPO_DE_UN_PEDIDO, array(), $responsable);
        if (empty($hoja['ok'])) {
            return false;
        }
        $hojaCreada = $this->hoja($hoja['id']);
        if ((int) $idPedido > 0) {
            if (!$this->anadirPedidoALaIncidencia($hojaCreada['idIncidencia'], $idPedido, $idUsuario)) {
                return false;
            }
        } else {
            $marcada = $this->consultaDML('UPDATE stocksRegularizaciont SET idPedidoTemporal = ? WHERE id = ?', array((int) $idTemporal, (int) $hoja['id']));
            if ($marcada === false) {
                return false;
            }
        }
        return array('ok' => true, 'id' => (int) $hoja['id'], 'creada' => true);
    }

    public function estadoDelPedido($idPedido, $idTemporal, $idTienda)
    {
        // @ Objetivo
        // La ventana de «Contar» del listado de pedidos: si el pedido tiene una hoja abierta y, con ella, lo que haría
        // actualizarla. No crea nada.
        // @ Devolvemos
        //      array ['ok' => true, 'hoja' => null o ['id', 'anadidos', 'quitados']] o ['ok' => false, 'motivo' => ..].
        $ids = $this->productosDelPedido($idPedido, $idTemporal);
        if ($ids === false) {
            return $this->rechazo('No existe el pedido.');
        }
        if (count($ids) === 0) {
            return $this->rechazo('El pedido no tiene productos que contar.');
        }
        $abierta = $this->hojaAbiertaDelPedido($idPedido, $idTemporal);
        if ($abierta === null) {
            return array('ok' => true, 'hoja' => null);
        }
        $diferencia = $this->diferenciaConElPedido($idPedido, $idTemporal, $idTienda);
        if (empty($diferencia['ok'])) {
            return $diferencia;
        }
        return array('ok' => true, 'hoja' => array('id' => (int) $abierta['id'], 'anadidos' => $diferencia['anadidos'], 'quitados' => $diferencia['quitados']));
    }

    public function personasParaContar()
    {
        // @ Objetivo
        // Las personas que se pueden elegir como responsables de contar una hoja: las activas con la acción de contar de
        // las hojas de conteo.
        // @ Devolvemos
        //      lista de ['id', 'nombre'], por nombre.
        $filas = $this->consulta(
            'SELECT u.id, u.nombre FROM usuarios u WHERE u.estado = ? AND EXISTS (SELECT 1 FROM permisos p WHERE p.idUsuario = u.id'
            . ' AND p.modulo = ? AND p.vista = ? AND p.accion = ? AND p.permiso = 1) ORDER BY u.nombre, u.id',
            array('Activo', 'mod_producto', 'hojaConteo.php', 'Contar')
        );
        $personas = array();
        foreach (empty($filas['datos']) ? array() : $filas['datos'] as $fila) {
            $personas[] = array('id' => (int) $fila['id'], 'nombre' => (string) $fila['nombre']);
        }
        return $personas;
    }

    public function diferenciaConElPedido($idPedido, $idTemporal, $idTienda)
    {
        // @ Objetivo
        // Lo que haría «Actualizar conteo», sin hacerlo: cuántos productos añade y cuántos quita.
        $hoja = $this->hojaAbiertaDelPedido($idPedido, $idTemporal);
        $ids = $this->productosDelPedido($idPedido, $idTemporal);
        if ($hoja === null || $ids === false) {
            return $this->rechazo('No hay una hoja abierta de este pedido.');
        }
        $enLaHoja = array();
        $sinContar = array();
        foreach ($this->productos($hoja['id']) as $linea) {
            $enLaHoja[] = (int) $linea['idArticulo'];
            if ($linea['stockFinal'] === null && $linea['estado'] === K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR) {
                $sinContar[(int) $linea['idArticulo']] = (int) $linea['id'];
            }
        }
        $quitar = array_diff(array_keys($sinContar), $ids);
        return array('ok' => true, 'idHoja' => (int) $hoja['id'], 'anadidos' => count(array_diff($ids, $enLaHoja)), 'quitados' => count($quitar),
            'productosAnadir' => array_values(array_diff($ids, $enLaHoja)), 'lineasQuitar' => array_values(array_intersect_key($sinContar, array_flip($quitar))));
    }

    public function actualizarConteoPedido($idPedido, $idTemporal, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // A mano, con la hoja abierta del pedido: añadir los productos que el pedido tiene de más y quitar los que ya
        // no tiene si todavía no se han contado. Lo contado no se toca.
        $diferencia = $this->diferenciaConElPedido($idPedido, $idTemporal, $idTienda);
        if (empty($diferencia['ok'])) {
            return $diferencia;
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirActualizarConteoPedido($diferencia, $idPedido, $idTemporal, $idTienda, $idUsuario);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirActualizarConteoPedido($diferencia, $idPedido, $idTemporal, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de actualizarConteoPedido(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $this->bloquearPedido($idPedido, $idTemporal);
        $hoja = $this->hoja($diferencia['idHoja']);
        foreach ($diferencia['productosAnadir'] as $idArticulo) {
            // En conteo, el producto nuevo guarda el stock de ahora, como los demás al empezar
            $stock = $hoja['estado'] === self::HOJA_EN_CONTEO ? 'IFNULL((SELECT stockOn FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?), 0)' : 'NULL';
            $parametros = array((int) $diferencia['idHoja'], $idArticulo, (int) $idTienda, K_STOCKARTICULO_SUMA, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR);
            if ($hoja['estado'] === self::HOJA_EN_CONTEO) {
                array_push($parametros, $idArticulo, (int) $idTienda);
            }
            $linea = $this->consultaDML(
                'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, stockOperacion, estado, stockActual) VALUES (?, ?, ?, ?, ?, ' . $stock . ')',
                $parametros
            );
            if ($linea === false) {
                return false;
            }
        }
        foreach ($diferencia['lineasQuitar'] as $idLinea) {
            $linea = $this->consultaDML(
                'UPDATE stocksRegularizacion SET estado = ?, actualizado_en = NOW() WHERE id = ? AND idstocksRegularizaciont = ?',
                array(K_STOCKREGULARIZACION_ESTADO_BORRADO, (int) $idLinea, (int) $diferencia['idHoja'])
            );
            if ($linea === false) {
                return false;
            }
        }
        return $this->modificada($diferencia['idHoja'], $idUsuario) ? array('ok' => true, 'anadidos' => $diferencia['anadidos'], 'quitados' => $diferencia['quitados']) : false;
    }

    public function enlazarConPedido($idTemporal, $idPedido, $idUsuario)
    {
        // @ Objetivo
        // Al guardar un pedido que estaba en preparación: la incidencia de su hoja pasa a llevar el pedido guardado y
        // la hoja deja de estar marcada con su temporal. Sin hoja marcada, no hay nada que hacer.
        $hojas = $this->consulta('SELECT id, idIncidencia FROM stocksRegularizaciont WHERE idPedidoTemporal = ?', array((int) $idTemporal));
        if (empty($hojas['datos'])) {
            return array('ok' => true);
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirEnlazarConPedido($hojas, $idPedido, $idUsuario);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirEnlazarConPedido($hojas, $idPedido, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de enlazarConPedido(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        foreach ($hojas['datos'] as $hoja) {
            if (!empty($hoja['idIncidencia']) && !$this->anadirPedidoALaIncidencia($hoja['idIncidencia'], $idPedido, $idUsuario)) {
                return false;
            }
            if ($this->consultaDML('UPDATE stocksRegularizaciont SET idPedidoTemporal = NULL WHERE id = ?', array((int) $hoja['id'])) === false) {
                return false;
            }
        }
        return array('ok' => true);
    }

    public function productosDePesoDelPedido($idPedido, $idTienda)
    {
        // @ Objetivo
        // Los productos de peso de un pedido guardado que se pueden dar por llegados a 0: con su stock del programa, sin los
        // que ya tienen una hoja de 0 de ese pedido ni los que tienen un aplicado abierto.
        $filas = $this->consulta(
            'SELECT l.idArticulo, a.articulo_name AS nombre, IFNULL(s.stockOn, 0) AS stock FROM pedprolinea l'
            . ' JOIN articulos a ON a.idArticulo = l.idArticulo LEFT JOIN articulosStocks s ON s.idArticulo = l.idArticulo AND s.idTienda = ?'
            . ' WHERE l.idpedpro = ? AND l.estadoLinea = ? AND a.tipo = ?'
            . ' AND l.idArticulo NOT IN (SELECT r.idArticulo FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' JOIN modulo_incidencia i ON i.num_incidencia = h.idIncidencia'
            . ' WHERE h.motivo = ? AND h.estado <> ? AND r.estado <> ? AND i.dedonde = ? AND i.vista = ? AND i.id_documento = ?)'
            . ' AND l.idArticulo NOT IN (SELECT idArticulo FROM stocksRegularizacion WHERE idstocksRegularizaciont IS NULL AND estado = ? AND idTienda = ?)'
            . ' GROUP BY l.idArticulo ORDER BY a.articulo_name',
            array((int) $idTienda, (int) $idPedido, 'Activo', 'peso', self::MOTIVO_CEROS, self::HOJA_ANULADA, K_STOCKREGULARIZACION_ESTADO_BORRADO,
                'mod_compras', 'pedido', (int) $idPedido, K_STOCKREGULARIZACION_ESTADO_ACTIVO, (int) $idTienda)
        );
        return empty($filas['datos']) ? array() : $filas['datos'];
    }

    public function hojaDeCeros($idPedido, $idsProductos, $idUsuario, $idTienda, $aplicar)
    {
        // @ Objetivo
        // Los productos de peso de un pedido guardado que han llegado a 0: una hoja «De un pedido» ya contada y terminada,
        // con 0 en cada uno, con su incidencia del conteo resuelta y, si quien guarda puede regularizar ($aplicar),
        // aplicada al stock, que abre su incidencia de la diferencia por producto. Todo en una transacción.
        // @ Devolvemos
        //      array ['ok' => true, 'id' => hoja, 'aplicados' => n] o ['ok' => false, 'motivo' => ..].
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idsProductos))));
        if ((int) $idPedido <= 0 || count($ids) === 0) {
            return $this->rechazo('Faltan el pedido o los productos.');
        }
        foreach ($ids as $idArticulo) {
            $existe = $this->consulta('SELECT idArticulo FROM articulos WHERE idArticulo = ?', array($idArticulo));
            if (empty($existe['datos'])) {
                return $this->rechazo('No existe un producto marcado.');
            }
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirHojaDeCeros($idPedido, $ids, $idUsuario, $idTienda, $aplicar);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirHojaDeCeros($idPedido, $ids, $idUsuario, $idTienda, $aplicar)
    {
        // @ Objetivo
        // Las escrituras de hojaDeCeros(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $this->bloquearPedido($idPedido, 0);
        // Solo los que se ofrecen: sin hoja de 0 de este pedido ni aplicado abierto
        $ofrecidos = array_map('intval', array_column($this->productosDePesoDelPedido($idPedido, $idTienda), 'idArticulo'));
        $ids = array_values(array_intersect($ids, $ofrecidos));
        if (count($ids) === 0) {
            return array('ok' => true, 'id' => 0, 'aplicados' => 0);
        }
        $hoja = $this->consultaDML(
            'INSERT INTO stocksRegularizaciont (Fecha, idTienda, idUsuario, tipoConteo, estado, motivo, fechaInicio, fechaFinal) VALUES (NOW(), ?, ?, ?, ?, ?, NOW(), NOW())',
            array((int) $idTienda, (int) $idUsuario, self::TIPO_DE_UN_PEDIDO, self::HOJA_CONTADA, self::MOTIVO_CEROS)
        );
        if ($hoja === false) {
            return false;
        }
        $lineas = array();
        foreach ($ids as $idArticulo) {
            $stock = $this->consulta('SELECT stockOn FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?', array($idArticulo, (int) $idTienda));
            $stockHoy = empty($stock['datos']) ? 0.0 : (float) $stock['datos'][0]['stockOn'];
            $linea = $this->consultaDML(
                'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, fechaRegularizacion, stockActual, stockFinal, stockModif, stockOperacion, idUsuario, estado, porQue)'
                . ' VALUES (?, ?, ?, NOW(), ?, 0, ?, ?, ?, ?, ?)',
                array($hoja['insert_id'], $idArticulo, (int) $idTienda, $stockHoy, 0 - $stockHoy, K_STOCKARTICULO_SUMA, (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_CONTADO,
                    'Llegó a 0 al hacer el pedido nº ' . (int) $idPedido)
            );
            if ($linea === false) {
                return false;
            }
            $lineas[] = $linea['insert_id'];
        }
        // Su incidencia del conteo: con el pedido como documento y ya resuelta
        $incidencia = $this->abrirIncidencia('Contar la hoja nº ' . $hoja['insert_id'], 'hoja', $hoja['insert_id'], 0, $idUsuario);
        if ($incidencia === false || !$this->anadirPedidoALaIncidencia($incidencia, $idPedido, $idUsuario)
            || $this->consultaDML('UPDATE stocksRegularizaciont SET idIncidencia = ? WHERE id = ?', array($incidencia, $hoja['insert_id'])) === false
            || !$this->resolverIncidencia($incidencia, 'Productos de peso del pedido nº ' . (int) $idPedido . ' que han llegado a 0.', $idUsuario)) {
            return false;
        }
        $aplicados = 0;
        foreach ($aplicar ? $lineas : array() as $idLinea) {
            $comprobado = $this->aplicable($idLinea, 'Directo', $idTienda);
            if (isset($comprobado['motivo'])) {
                continue;
            }
            if (!$this->escribirAplicado($comprobado, 'Directo', $idTienda, $idUsuario)) {
                return false;
            }
            $aplicados++;
        }
        return array('ok' => true, 'id' => (int) $hoja['insert_id'], 'aplicados' => $aplicados);
    }

    private function productosDelPedido($idPedido, $idTemporal)
    {
        // @ Objetivo
        // Los productos activos de un pedido de compras, una vez cada uno: los de su temporal si se pide uno, y si no,
        // los del pedido guardado.
        // @ Devolvemos
        //      array de identificadores, o false si el pedido o el temporal no existen.
        if ((int) $idTemporal > 0) {
            $filas = $this->consulta('SELECT Productos FROM pedprotemporales WHERE id = ?', array((int) $idTemporal));
            if (empty($filas['datos'])) {
                return false;
            }
            $ids = array();
            foreach ((array) json_decode((string) $filas['datos'][0]['Productos'], true) as $linea) {
                if (isset($linea['estado']) && $linea['estado'] === 'Activo') {
                    $ids[] = (int) $linea['idArticulo'];
                }
            }
            return array_values(array_unique($ids));
        }
        $pedido = $this->consulta('SELECT id FROM pedprot WHERE id = ?', array((int) $idPedido));
        if (empty($pedido['datos'])) {
            return false;
        }
        $filas = $this->consulta('SELECT DISTINCT idArticulo FROM pedprolinea WHERE idpedpro = ? AND estadoLinea = ?', array((int) $idPedido, 'Activo'));
        return empty($filas['datos']) ? array() : array_map('intval', array_column($filas['datos'], 'idArticulo'));
    }

    private function bloquearPedido($idPedido, $idTemporal)
    {
        // @ Objetivo
        // Bloquear la fila del pedido, o la de su temporal, hasta el final de la transacción.
        if ((int) $idTemporal > 0) {
            $this->consulta('SELECT id FROM pedprotemporales WHERE id = ? FOR UPDATE', array((int) $idTemporal));
        } else {
            $this->consulta('SELECT id FROM pedprot WHERE id = ? FOR UPDATE', array((int) $idPedido));
        }
    }

    public function hojaAbierta($idPedido, $idTemporal)
    {
        // @ Objetivo
        // Si un pedido tiene una hoja abierta, para que su pantalla ofrezca contar o actualizar el conteo.
        return $this->hojaAbiertaDelPedido($idPedido, $idTemporal);
    }

    private function hojaAbiertaDelPedido($idPedido, $idTemporal)
    {
        // @ Objetivo
        // La hoja en creación o en conteo de un pedido: por su incidencia, si el pedido está guardado, o por la marca de su
        // temporal, si está en preparación.
        $filas = $this->consulta(
            'SELECT h.* FROM stocksRegularizaciont h WHERE h.tipoConteo = ? AND h.estado IN (?, ?) AND (h.idPedidoTemporal = ? OR h.id IN'
            . ' (SELECT h2.id FROM stocksRegularizaciont h2 JOIN modulo_incidencia i ON i.num_incidencia = h2.idIncidencia'
            . ' WHERE i.dedonde = ? AND i.vista = ? AND i.id_documento = ?)) ORDER BY h.id DESC LIMIT 1',
            array(self::TIPO_DE_UN_PEDIDO, self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO, (int) $idTemporal, 'mod_compras', 'pedido', (int) $idPedido)
        );
        return empty($filas['datos']) ? null : $filas['datos'][0];
    }

    private function anadirPedidoALaIncidencia($numero, $idPedido, $idUsuario)
    {
        // @ Objetivo
        // Añadir el pedido, como documento, a una incidencia que ya existe, por el punto único de alta. Sin cambiar su
        // estado ni su responsable (TQB/CC-2026-051).
        $datos = json_encode(array('vista' => 'pedido', 'idReal' => (string) (int) $idPedido));
        return $this->anotarEnIncidencia($numero, 'Pedido nº ' . (int) $idPedido, $idUsuario, 'mod_compras', $datos);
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
        // Anular la hoja: se abandona sin rellenar, o se quita una contada mal contada. Solo cambia la cabecera,
        // que pasa a Anulada: sus productos quedan como estaban, para poder deshacer la anulación (TQB/CC-2026-044).
        $hoja = $this->hoja($id);
        $anulables = array(self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO, self::HOJA_CONTADA);
        if ($hoja === null || !in_array($hoja['estado'], $anulables, true)) {
            return $this->rechazo('Solo se anula una hoja en creación, en conteo o contada.');
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirAnular($id, $idUsuario, $hoja);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirAnular($id, $idUsuario, $hoja)
    {
        // @ Objetivo
        // Las escrituras de anular(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        if (!$this->hojaSigueEn($id, array(self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO, self::HOJA_CONTADA))) {
            return $this->rechazo('Solo se anula una hoja en creación, en conteo o contada.');
        }
        if ($this->tieneAplicados($id)) {
            return $this->rechazo('La hoja nº ' . (int) $id . ' tiene aplicados: anúlalos antes desde Aplicados abiertos.');
        }
        $estado = $this->consultaDML(
            'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
            array(self::HOJA_ANULADA, (int) $idUsuario, (int) $id)
        );
        if ($estado === false) {
            return false;
        }
        return $this->resolverIncidenciaDeLaHoja($hoja, 'La hoja se anuló.', $idUsuario) ? array('ok' => true) : false;
    }

    public function deshacerAnulacion($id, $razon, $idUsuario)
    {
        // @ Objetivo
        // Deshacer la anulación de una hoja (TQB/CC-2026-044): vuelve al estado en que estaba, que dicen sus propios datos
        // —con un producto contado, Contada (no se termina una hoja sin contar nada); con hora de inicio, En conteo; si no,
        // En creación—, y la razón, obligatoria, reabre su incidencia. Solo cambia la cabecera.
        // No se deshace la de una hoja anulada antes de este cambio, cuyos productos pasaron todos a Borrado, ni la que
        // volvería a estar abierta junto a otra hoja abierta del mismo pedido.
        $razon = trim((string) $razon);
        if ($razon === '') {
            return $this->rechazo('Escribe por qué se deshace la anulación.');
        }
        $hoja = $this->hoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_ANULADA) {
            return $this->rechazo('Solo se deshace la anulación de una hoja anulada.');
        }
        $lineas = $this->consulta(
            'SELECT COUNT(*) AS todas, SUM(estado <> ?) AS vivas, SUM(estado = ?) AS contadas FROM stocksRegularizacion WHERE idstocksRegularizaciont = ?',
            array(K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_CONTADO, (int) $id)
        );
        $lineas = $lineas['datos'][0];
        if ((int) $lineas['todas'] > 0 && (int) $lineas['vivas'] === 0) {
            return $this->rechazo('Esta hoja se anuló antes de que se pudiera deshacer: sus productos ya no guardan cómo estaban.');
        }
        if ((int) $lineas['contadas'] > 0) {
            $estado = self::HOJA_CONTADA;
        } elseif (!empty($hoja['fechaInicio'])) {
            $estado = self::HOJA_EN_CONTEO;
        } else {
            $estado = self::HOJA_EN_CREACION;
        }
        if ($estado !== self::HOJA_CONTADA && $hoja['tipoConteo'] === self::TIPO_DE_UN_PEDIDO) {
            // Otra hoja abierta del mismo pedido: por su temporal, o por el pedido como documento de su incidencia
            $otra = $this->consulta(
                'SELECT h.id FROM stocksRegularizaciont h WHERE h.id <> ? AND h.tipoConteo = ? AND h.estado IN (?, ?)'
                . ' AND ((? > 0 AND h.idPedidoTemporal = ?) OR h.id IN (SELECT h2.id FROM stocksRegularizaciont h2'
                . ' JOIN modulo_incidencia i ON i.num_incidencia = h2.idIncidencia WHERE i.dedonde = ? AND i.vista = ? AND i.id_documento IN'
                . ' (SELECT i3.id_documento FROM modulo_incidencia i3 WHERE i3.num_incidencia = ? AND i3.dedonde = ? AND i3.vista = ?))) LIMIT 1',
                array((int) $id, self::TIPO_DE_UN_PEDIDO, self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO,
                    (int) $hoja['idPedidoTemporal'], (int) $hoja['idPedidoTemporal'], 'mod_compras', 'pedido',
                    (int) $hoja['idIncidencia'], 'mod_compras', 'pedido')
            );
            if (!empty($otra['datos'])) {
                return $this->rechazo('El pedido ya tiene otra hoja abierta, la nº ' . (int) $otra['datos'][0]['id'] . ': anúlala antes o cuenta con ella.');
            }
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirDeshacerAnulacion($id, $idUsuario, $hoja, $estado, $razon);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirDeshacerAnulacion($id, $idUsuario, $hoja, $estado, $razon)
    {
        // @ Objetivo
        // Las escrituras de deshacerAnulacion(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        if (!$this->hojaSigueEn($id, array(self::HOJA_ANULADA))) {
            return $this->rechazo('Solo se deshace la anulación de una hoja anulada.');
        }
        $cambiada = $this->consultaDML(
            'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ? AND estado = ?',
            array($estado, (int) $idUsuario, (int) $id, self::HOJA_ANULADA)
        );
        if ($cambiada === false) {
            return false;
        }
        if (empty($hoja['idIncidencia'])) {
            return array('ok' => true);
        }
        // La razón reabre la incidencia de la hoja, por el punto único de alta
        $incidencias = new ClaseIncidencia(parent::getDbo());
        $paso = $incidencias->addIncidencia('mod_producto', '{}', 'Se deshizo la anulación: ' . $razon, '0', (int) $hoja['idIncidencia'], false, (int) $idUsuario);
        return isset($paso['error']) ? false : array('ok' => true);
    }

    const TIPO_RECONTEO = 'Reconteo';

    public function reconteo($idTienda, $idUsuario, $idsHojas, $modo, $dias, $productos)
    {
        // @ Objetivo
        // Crear una hoja de reconteo, en creación, con cada producto una vez (TQB/CC-2026-043):
        //  - sin hojas, los productos cuyo último conteo de los últimos $dias días no coincide, los más recientes
        //    primero, hasta $productos;
        //  - con hojas, todas contadas: en modo 'diferencias', sus productos cuyo último conteo en ellas no coincide;
        //    en modo 'completo', todos sus productos. Sin límite: las hojas las ha elegido quien cuenta.
        // El porqué de cada producto dice su diferencia y su hoja, o que es un reconteo completo de su hoja. Las
        // incidencias de la hoja nueva y de cada hoja de origen se enlazan entre sí (TQB/CC-2026-052).
        // @ Devolvemos
        //      array ['ok' => true, 'id' => ..] o ['ok' => false, 'motivo' => ..].
        include_once dirname(__DIR__) . '/funciones.php';
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $idsHojas))));
        if (!in_array($modo, array('diferencias', 'completo'), true) || ($modo === 'completo' && count($ids) === 0)) {
            return $this->rechazo('No se sabe qué recontar: elige las diferencias o las hojas enteras.');
        }
        foreach ($ids as $idHoja) {
            $hoja = $this->hoja($idHoja);
            if ($hoja === null || $hoja['estado'] !== self::HOJA_CONTADA) {
                return $this->rechazo('Solo se recuentan hojas contadas: la nº ' . $idHoja
                    . ($hoja === null ? ' no existe.' : ' está ' . $hoja['estado'] . '.'));
            }
        }
        $limite = 0;
        if (count($ids) === 0) {
            foreach (array('reconteo_dias' => $dias, 'reconteo_productos' => $productos) as $clave => $valor) {
                if (!ctype_digit((string) $valor) || (int) $valor < 1 || (int) $valor > self::RANGOS_RECONTEO[$clave]) {
                    return $this->rechazo(($clave === 'reconteo_dias' ? 'Los días' : 'Los productos')
                        . ' del reconteo tienen que ser un número entero de 1 a ' . self::RANGOS_RECONTEO[$clave] . '.');
                }
            }
            $limite = (int) $productos;
            // Los conteos de las hojas contadas de esos días, del más reciente al más antiguo
            $filas = $this->consulta(
                'SELECT r.idArticulo, r.stockModif, r.idstocksRegularizaciont AS idHoja FROM stocksRegularizacion r'
                . ' JOIN stocksRegularizaciont t ON t.id = r.idstocksRegularizaciont'
                . ' WHERE r.idTienda = ? AND r.estado = ? AND t.estado = ? AND r.fechaRegularizacion >= NOW() - INTERVAL ? DAY'
                . ' ORDER BY r.fechaRegularizacion DESC, r.id DESC',
                array((int) $idTienda, K_STOCKREGULARIZACION_ESTADO_CONTADO, self::HOJA_CONTADA, (int) $dias)
            );
        } elseif ($modo === 'diferencias') {
            // Los conteos de las hojas marcadas, del más reciente al más antiguo
            $filas = $this->consulta(
                'SELECT r.idArticulo, r.stockModif, r.idstocksRegularizaciont AS idHoja FROM stocksRegularizacion r'
                . ' WHERE r.idstocksRegularizaciont IN (' . implode(',', $ids) . ') AND r.estado = ?'
                . ' ORDER BY r.fechaRegularizacion DESC, r.id DESC',
                array(K_STOCKREGULARIZACION_ESTADO_CONTADO)
            );
        } else {
            // Todos los productos de las hojas marcadas, en el orden en que se marcaron y se pusieron
            $filas = array('datos' => array());
            foreach ($ids as $idHoja) {
                foreach ($this->productos($idHoja) as $linea) {
                    $filas['datos'][] = array('idArticulo' => $linea['idArticulo'], 'stockModif' => null, 'idHoja' => $idHoja);
                }
            }
        }
        $elegidos = array();
        $porQue = array();
        $vistos = array();
        $origenes = array();
        foreach (empty($filas['datos']) ? array() : $filas['datos'] as $fila) {
            $idArticulo = (int) $fila['idArticulo'];
            if (isset($vistos[$idArticulo])) {
                continue;
            }
            // De cada producto vale su primera fila: su último conteo, o su primera hoja en el reconteo completo
            $vistos[$idArticulo] = true;
            if ($modo === 'diferencias') {
                $texto = textoDiferenciaHojaConteo($fila['stockModif']);
                if ($texto === '' || $texto === 'Coincide') {
                    continue;
                }
                $porQue[$idArticulo] = $texto . ', hoja nº ' . (int) $fila['idHoja'];
            } else {
                $porQue[$idArticulo] = 'Reconteo completo, hoja nº ' . (int) $fila['idHoja'];
            }
            $elegidos[] = $idArticulo;
            $origenes[(int) $fila['idHoja']][] = $idArticulo;
            if ($limite > 0 && count($elegidos) >= $limite) {
                break;
            }
        }
        if (count($elegidos) === 0) {
            return $this->rechazo('No hay nada que recontar: ' . (count($ids) === 0
                ? 'ningún producto tiene diferencia en su último conteo de esos días.'
                : 'ningún producto de las hojas marcadas tiene diferencia.'));
        }
        ksort($origenes);
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirReconteo($idTienda, $idUsuario, $elegidos, $porQue, $origenes, $modo);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirReconteo($idTienda, $idUsuario, $elegidos, $porQue, $origenes, $modo)
    {
        // @ Objetivo
        // Las escrituras de reconteo(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $creada = $this->crear($idTienda, $idUsuario, $elegidos, false, self::TIPO_RECONTEO, $porQue);
        if (empty($creada['ok'])) {
            return false;
        }
        return $this->anotarElReconteo($this->hoja($creada['id']), $origenes, $modo, $idUsuario) ? $creada : false;
    }

    private function anotarElReconteo($hoja, $origenes, $modo, $idUsuario)
    {
        // @ Objetivo
        // Unir en las incidencias la hoja de reconteo con cada hoja de la que viene (TQB/CC-2026-052), un paso por hoja que
        // conserva el estado y el responsable:
        //  - en la del reconteo, la hoja de origen como documento;
        //  - en la de la hoja de origen, si la tiene, el reconteo como documento; en el de desajustados, con sus productos.
        $documentoReconteo = json_encode(array('vista' => 'hoja', 'idReal' => (string) (int) $hoja['id']));
        foreach ($origenes as $idOrigen => $idsArticulos) {
            $completo = $modo === 'completo';
            $documentoOrigen = json_encode(array('vista' => 'hoja', 'idReal' => (string) (int) $idOrigen));
            $enElReconteo = ($completo ? 'Reconteo completo de la hoja nº ' : 'Reconteo de productos desajustados de la hoja nº ') . $idOrigen . '.';
            if (!$this->anotarEnIncidencia($hoja['idIncidencia'], $enElReconteo, $idUsuario, 'mod_producto', $documentoOrigen)) {
                return false;
            }
            $origen = $this->hoja($idOrigen);
            if ($completo) {
                $enElOrigen = 'Se recuenta entera en la hoja nº ' . $hoja['id'] . '.';
            } else {
                $nombres = $this->consulta(
                    'SELECT articulo_name FROM articulos WHERE idArticulo IN (' . implode(',', array_map('intval', $idsArticulos)) . ')'
                    . ' ORDER BY FIELD(idArticulo, ' . implode(',', array_map('intval', $idsArticulos)) . ')'
                );
                $nombres = array_column(empty($nombres['datos']) ? array() : $nombres['datos'], 'articulo_name');
                $ultimo = array_pop($nombres);
                $lista = count($nombres) === 0 ? $ultimo : implode(', ', $nombres) . ' y ' . $ultimo;
                $enElOrigen = (count($idsArticulos) === 1 ? 'Se recuenta en la hoja nº ' . $hoja['id'] . ' por desajustado: '
                    : 'Se recuentan en la hoja nº ' . $hoja['id'] . ' por desajustados: ') . $lista . '.';
            }
            if (!$this->anotarEnIncidencia($origen['idIncidencia'] ?? null, $enElOrigen, $idUsuario, 'mod_producto', $documentoReconteo)) {
                return false;
            }
        }
        return true;
    }

    public function conteosDelProducto($idArticulo, $idTienda, $fechaInicial, $fechaFinal)
    {
        // @ Objetivo
        // Los conteos de un producto para su mayor, entre las dos fechas y por su hora: los productos contados
        // de las hojas contadas de la tienda, en la hora de fin del conteo. Solo se enseñan: no entran en las cuentas.
        // Los aplicados, que sí mueven el stock, los da aplicadosDelProducto.
        // @ Devolvemos
        //      array de filas: idHoja, tipo, fecha, contado, stockHoja —el del programa al contar— y diferencia.
        $filas = $this->consulta(
            'SELECT h.id AS idHoja, h.tipoConteo AS tipo, h.fechaFinal AS fecha, r.stockFinal AS contado, r.stockActual AS stockHoja,'
            . ' r.stockFinal - r.stockActual AS diferencia'
            . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' WHERE r.idArticulo = ? AND h.idTienda = ? AND h.estado = ? AND r.estado = ?'
            . ' AND DATE(h.fechaFinal) >= ? AND DATE(h.fechaFinal) <= ?'
            . ' ORDER BY h.fechaFinal, r.id',
            array((int) $idArticulo, (int) $idTienda, self::HOJA_CONTADA, K_STOCKREGULARIZACION_ESTADO_CONTADO, (string) $fechaInicial, (string) $fechaFinal)
        );
        return empty($filas['datos']) ? array() : $filas['datos'];
    }

    public function aplicadosDelProducto($idArticulo, $idTienda, $fechaInicial, $fechaFinal)
    {
        // @ Objetivo
        // Los aplicados abiertos de un producto para su mayor, entre las dos fechas y por su fecha: los mismos que
        // suma la regeneración del stock (sumaAplicadosAbiertos), con lo que queda de cada uno. Un ajuste antiguo de
        // la ficha también lo es, sin motivo. El documentado ya está en su albarán y el anulado del todo no mueve nada.
        // @ Devolvemos
        //      array de filas: id, fecha, cantidad —lo que queda, con su signo— y origen.
        $filas = $this->consulta(
            'SELECT id, fechaRegularizacion AS fecha, stockModif - anulado AS cantidad, origen FROM stocksRegularizacion'
            . ' WHERE idArticulo = ? AND idTienda = ? AND estado = ? AND idstocksRegularizaciont IS NULL'
            . ' AND DATE(fechaRegularizacion) >= ? AND DATE(fechaRegularizacion) <= ?'
            . ' ORDER BY fechaRegularizacion, id',
            array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO, (string) $fechaInicial, (string) $fechaFinal)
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

    private $anidadas = 0;

    private function minutosDeReserva()
    {
        // @ Objetivo
        // Los minutos que un producto queda reservado a quien lo cuenta: los de la configuración del local, 10 si no hay.
        $minutos = $this->configuracionConteo()['reserva_conteo_minutos'];
        return $minutos > 0 ? $minutos : 10;
    }

    private function condicionLibrePara()
    {
        // @ Objetivo
        // La condición de una línea que una persona puede tocar: nadie la cuenta, la cuenta ella —el último parámetro— o la
        // reserva de otra caducó. Solo vale para productos sin conteo: lo contado no está reservado.
        return '(stockFinal IS NOT NULL OR idUsuarioCuenta IS NULL OR idUsuarioCuenta = ? OR cuentaDesde IS NULL'
            . ' OR cuentaDesde < DATE_SUB(NOW(), INTERVAL ' . (int) $this->minutosDeReserva() . ' MINUTE))';
    }

    private function reservadaPorOtro($idLinea, $idUsuario)
    {
        // @ Objetivo
        // Si otra persona está contando ese producto desde el móvil, con su reserva sin caducar.
        $fila = $this->consulta(
            'SELECT id FROM stocksRegularizacion WHERE id = ? AND NOT ' . $this->condicionLibrePara(),
            array((int) $idLinea, (int) $idUsuario)
        );
        return !empty($fila['datos']);
    }

    private function productosEnElOrdenDeLaHoja($idHoja)
    {
        // @ Objetivo
        // Los productos sin contar de la hoja en el orden de la hoja impresa: por familia, la más concreta de cada
        // producto, y por nombre dentro de ella; los sin familia, al final.
        $sinContar = array();
        foreach ($this->productos($idHoja) as $producto) {
            if ($producto['stockFinal'] === null) {
                $sinContar[(int) $producto['idArticulo']] = $producto;
            }
        }
        if (count($sinContar) === 0) {
            return array();
        }
        $familias = $this->consulta('SELECT idFamilia, familiaNombre, familiaPadre FROM familias');
        $arbol = arbolFamiliasConteo(empty($familias['datos']) ? array() : $familias['datos']);
        $ids = array_keys($sinContar);
        $deCada = $this->consulta(
            'SELECT idArticulo, idFamilia FROM articulosFamilias WHERE idArticulo IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            $ids
        );
        $familiasDe = array();
        foreach (empty($deCada['datos']) ? array() : $deCada['datos'] as $fila) {
            $familiasDe[(int) $fila['idArticulo']][] = (int) $fila['idFamilia'];
        }
        $articulos = array();
        foreach ($sinContar as $idArticulo => $producto) {
            $articulos[] = array('idArticulo' => $idArticulo, 'articulo_name' => $producto['articulo_name'], 'familias' => isset($familiasDe[$idArticulo]) ? $familiasDe[$idArticulo] : array());
        }
        $orden = array();
        foreach (agruparProductosConteo($articulos, $arbol) as $grupo) {
            foreach ($grupo['productos'] as $articulo) {
                $orden[] = $sinContar[$articulo['idArticulo']];
            }
        }
        return $orden;
    }

    public function siguienteParaContar($idHoja, $idUsuario, $despuesDe = 0)
    {
        // @ Objetivo
        // El siguiente producto que una persona cuenta desde el móvil: el primero sin contar, en el orden de la hoja
        // impresa, que nadie más esté contando. Lo reserva a su nombre, de una vez. Empieza por los que van después de
        // $despuesDe y, al acabar, vuelve a los anteriores: lo saltado se ofrece al terminar la vuelta.
        // @ Devolvemos
        //      array ok, y linea: la fila del producto con su nombre y su código de barras, o null si no queda ninguno libre.
        $hoja = $this->hoja($idHoja);
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            return $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        }
        $orden = $this->productosEnElOrdenDeLaHoja($idHoja);
        $posicion = 0;
        foreach ($orden as $n => $producto) {
            if ((int) $producto['id'] === (int) $despuesDe) {
                $posicion = $n + 1;
            }
        }
        $candidatos = array_merge(array_slice($orden, $posicion), array_slice($orden, 0, $posicion));
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirSiguienteParaContar($candidatos, $idUsuario);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirSiguienteParaContar($candidatos, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de siguienteParaContar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        foreach ($candidatos as $candidato) {
            // Con la fila bloqueada: si otro móvil la cogió entre medias, la lee ya reservada y pasa a la siguiente.
            $libre = $this->consulta(
                'SELECT id FROM stocksRegularizacion WHERE id = ? AND estado = ? AND stockFinal IS NULL AND ' . $this->condicionLibrePara() . ' FOR UPDATE',
                array((int) $candidato['id'], K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR, (int) $idUsuario)
            );
            if (empty($libre['datos'])) {
                continue;
            }
            $reservada = $this->consultaDML(
                'UPDATE stocksRegularizacion SET idUsuarioCuenta = ?, cuentaDesde = NOW() WHERE id = ?',
                array((int) $idUsuario, (int) $candidato['id'])
            );
            if ($reservada === false) {
                return false;
            }
            $codigo = $this->consulta('SELECT codBarras FROM articulosCodigoBarras WHERE idArticulo = ? ORDER BY idArticulo LIMIT 1', array((int) $candidato['idArticulo']));
            $candidato['codBarras'] = empty($codigo['datos']) ? '' : $codigo['datos'][0]['codBarras'];
            return array('ok' => true, 'linea' => $candidato);
        }
        return array('ok' => true, 'linea' => null);
    }

    public function saltarConteo($idHoja, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Saltar un producto: se libera su reserva y queda sin contar. Lo que otra persona está contando no se toca.
        $hoja = $this->hoja($idHoja);
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            return $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        }
        $liberada = $this->consultaDML(
            'UPDATE stocksRegularizacion SET idUsuarioCuenta = NULL, cuentaDesde = NULL WHERE id = ? AND idstocksRegularizaciont = ? AND stockFinal IS NULL AND ' . $this->condicionLibrePara(),
            array((int) $idLinea, (int) $idHoja, (int) $idUsuario)
        );
        return $liberada === false ? $this->rechazo('No se pudo saltar el producto.') : array('ok' => true);
    }

    public function guardarConteo($idHoja, $idLinea, $cantidad, $idUsuario, $idTienda, $confirmado)
    {
        // @ Objetivo
        // Guardar lo contado de un producto desde el móvil, en el momento: la cantidad que la persona anotó, el stock que lee
        // el servidor ahora y la hora. Sin cantidad no se guarda nada: un campo vacío no es un 0. Si el producto ya tenía
        // conteo no se pisa: se avisa, y si se confirma se guarda el nuevo y se conserva el anterior.
        // @ Devolvemos
        //      array ok; si ya constaba, ok false con yaConstaba: quien, cuando y cantidad.
        $hoja = $this->hoja($idHoja);
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            return $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        }
        $valor = str_replace(',', '.', trim((string) $cantidad));
        if ($valor === '' || !is_numeric($valor) || (float) $valor < 0) {
            return $this->rechazo('Anota lo contado: un número, cero o más.');
        }
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirGuardarConteo($hoja, $idHoja, $idLinea, $valor, $idUsuario, $idTienda, $confirmado);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirGuardarConteo($hoja, $idHoja, $idLinea, $valor, $idUsuario, $idTienda, $confirmado)
    {
        // @ Objetivo
        // Las escrituras de guardarConteo(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        $filas = $this->consulta(
            'SELECT r.*, u.nombre AS quien FROM stocksRegularizacion r LEFT JOIN usuarios u ON u.id = r.idUsuarioCuenta'
            . ' WHERE r.id = ? AND r.idstocksRegularizaciont = ? AND r.estado = ? FOR UPDATE',
            array((int) $idLinea, (int) $idHoja, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
        );
        if (empty($filas['datos'])) {
            return $this->rechazo('Ese producto no está entre los que se cuentan en la hoja.');
        }
        $linea = $filas['datos'][0];
        if ($linea['stockFinal'] === null && $this->reservadaPorOtro($idLinea, $idUsuario)) {
            return $this->rechazo('Otra persona está contando ese producto.');
        }
        $anterior = $linea['conteoAnterior'];
        if ($linea['stockFinal'] !== null) {
            if (!$confirmado) {
                return array(
                    'ok' => false,
                    'motivo' => 'Ese producto ya estaba contado.',
                    'yaConstaba' => array(
                        'quien' => $linea['quien'] !== null ? $linea['quien'] : 'otra persona',
                        'cuando' => $linea['fechaConteo'],
                        'cantidad' => (float) $linea['stockFinal'],
                    ),
                );
            }
            $anterior = trim((string) $linea['conteoAnterior'] . "\n" . $linea['fechaConteo'] . ' | ' . ($linea['quien'] !== null ? $linea['quien'] : 'otra persona')
                . ' | contado ' . (float) $linea['stockFinal'] . ' | stock ' . (float) $linea['stockActual']);
        }
        $stock = $this->consulta('SELECT stockOn FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?', array((int) $linea['idArticulo'], (int) $idTienda));
        $stockAhora = empty($stock['datos']) ? 0 : (float) $stock['datos'][0]['stockOn'];
        $guardada = $this->consultaDML(
            // La hora en que se abrió la tarjeta se queda: con la de ahora, da el rato en que se contó (TQB/CC-2026-046)
            'UPDATE stocksRegularizacion SET stockActual = ?, stockFinal = ?, fechaConteo = NOW(), idUsuarioCuenta = ?,'
            . ' conteoAnterior = ?, actualizado_en = NOW() WHERE id = ?',
            array($stockAhora, (float) $valor, (int) $idUsuario, (string) $anterior, (int) $idLinea)
        );
        if ($guardada === false) {
            return false;
        }
        // El primer conteo pasa la hoja a «En conteo», y su incidencia lo anota (TQB/CC-2026-049); la hora de fin es la
        // del último conteo.
        if ($hoja['estado'] === self::HOJA_EN_CREACION) {
            $estado = $this->consultaDML('UPDATE stocksRegularizaciont SET estado = ?, fechaInicio = NOW(), fechaFinal = NOW(), fechaModificacion = NOW(), modify_by = ? WHERE id = ?', array(self::HOJA_EN_CONTEO, (int) $idUsuario, (int) $idHoja));
            if ($estado !== false && !$this->anotarEnLaIncidenciaDeLaHoja($hoja, 'Conteo empezado con tarjetas.', $idUsuario)) {
                return false;
            }
        } else {
            $estado = $this->consultaDML('UPDATE stocksRegularizaciont SET fechaFinal = NOW(), fechaModificacion = NOW(), modify_by = ? WHERE id = ?', array((int) $idUsuario, (int) $idHoja));
        }
        return $estado === false ? false : array('ok' => true);
    }

    public function imagenDelProducto($idArticulo)
    {
        // @ Objetivo
        // La imagen del producto, que pide el servidor a la web de la tienda por su código de barras: es una ayuda y puede
        // faltar. Solo vale si la búsqueda da un único producto. Sin configuración, sin imagen o ante cualquier fallo, vacía.
        // El token no sale de aquí.
        $url = $this->urlDeLaImagen($idArticulo);
        if ($url === '') {
            return '';
        }
        return $this->imagenDeLaRespuesta($this->pedirALaWeb($url));
    }

    private function urlDeLaImagen($idArticulo)
    {
        // @ Objetivo
        // La dirección que se pide a la web por la imagen de un producto, con su EAN y el token del local. Vacía sin
        // dirección o sin token, o si el producto no tiene código de barras.
        $configuracion = $this->configuracionConteo();
        $url = trim($configuracion['imagenes_url']);
        $token = trim($configuracion['imagenes_token']);
        if ($url === '' || $token === '') {
            return '';
        }
        $codigo = $this->consulta('SELECT codBarras FROM articulosCodigoBarras WHERE idArticulo = ? ORDER BY idArticulo LIMIT 1', array((int) $idArticulo));
        if (empty($codigo['datos'])) {
            return '';
        }
        $ean = $codigo['datos'][0]['codBarras'];
        $parametros = array(substr(md5(date('Y-m-d')), 0, 16) => $token, 'section' => $ean, 'keyword' => $ean);
        return rtrim($url, '/') . '/results,1-4?' . http_build_query($parametros);
    }

    private function imagenDeLaRespuesta($respuesta)
    {
        // @ Objetivo
        // La imagen que trae la respuesta de la web: solo si da un único producto; vacía ante cualquier otra cosa.
        $datos = is_string($respuesta) ? json_decode($respuesta, true) : null;
        if (!is_array($datos) || !isset($datos['products']) || !is_array($datos['products']) || count($datos['products']) !== 1) {
            return '';
        }
        $imagen = isset($datos['products'][0]['image']) ? $datos['products'][0]['image'] : '';
        return is_string($imagen) ? $imagen : '';
    }

    public function imagenesDeLaHoja($idHoja, $ids = null, $idTienda = null)
    {
        // @ Objetivo
        // La precarga de las imágenes al contar con tarjetas. Sin $ids, los productos sin contar de la hoja en el orden
        // de las tarjetas, sin tocar la web. Con $ids —hasta 10, y solo los que son productos de la hoja—, la imagen de
        // cada uno, pedida a la web de 4 en 4; la que falla va vacía y no impide las demás. Solo lee: no reserva ni
        // cambia nada. $idTienda, si llega, tiene que ser la de la hoja.
        // @ Devolvemos
        //      array ok y productos (los identificadores) o imagenes (identificador => dirección), o el motivo.
        $hoja = $this->hoja($idHoja);
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            return $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        }
        if ($idTienda !== null && (int) $hoja['idTienda'] !== (int) $idTienda) {
            return $this->rechazo('Esa hoja es de otra tienda.');
        }
        if ($ids === null) {
            $orden = array();
            foreach ($this->productosEnElOrdenDeLaHoja($idHoja) as $producto) {
                $orden[] = (int) $producto['idArticulo'];
            }
            // Si el local tiene imágenes configuradas, para que el navegador sepa si hay algo que esperar; sin dar la
            // dirección ni el token
            $configuracion = $this->configuracionConteo();
            $conImagenes = trim($configuracion['imagenes_url']) !== '' && trim($configuracion['imagenes_token']) !== '';
            return array('ok' => true, 'productos' => $orden, 'conImagenes' => $conImagenes);
        }
        $deLaHoja = array();
        foreach ($this->productos($idHoja) as $producto) {
            $deLaHoja[(int) $producto['idArticulo']] = true;
        }
        $pedidos = array();
        foreach (array_slice(array_unique(array_map('intval', (array) $ids)), 0, 10) as $idArticulo) {
            if (isset($deLaHoja[$idArticulo])) {
                $pedidos[] = $idArticulo;
            }
        }
        $direcciones = array();
        $imagenes = array();
        foreach ($pedidos as $idArticulo) {
            $imagenes[$idArticulo] = '';
            $url = $this->urlDeLaImagen($idArticulo);
            if ($url !== '') {
                $direcciones[$idArticulo] = $url;
            }
        }
        foreach ($this->pedirVariasALaWeb($direcciones) as $idArticulo => $respuesta) {
            $imagenes[$idArticulo] = $this->imagenDeLaRespuesta($respuesta);
        }
        return array('ok' => true, 'imagenes' => $imagenes);
    }

    private function pedirVariasALaWeb($urls)
    {
        // @ Objetivo
        // Pedir varias direcciones a la web, de 4 en 4 para no saturarla: cada grupo, a la vez. Da la respuesta de cada
        // una con su clave, o false si no respondió.
        $respuestas = array();
        foreach (array_chunk($urls, 4, true) as $grupo) {
            if (is_callable($this->respuestaVariasWeb)) {
                $hechas = call_user_func($this->respuestaVariasWeb, $grupo);
            } elseif (is_callable($this->respuestaWeb)) {
                $hechas = array();
                foreach ($grupo as $clave => $url) {
                    $hechas[$clave] = call_user_func($this->respuestaWeb, $url);
                }
            } else {
                $hechas = $this->pedirGrupoALaWeb($grupo);
            }
            foreach ($grupo as $clave => $url) {
                $respuestas[$clave] = isset($hechas[$clave]) ? $hechas[$clave] : false;
            }
        }
        return $respuestas;
    }

    private function pedirGrupoALaWeb($grupo)
    {
        // @ Objetivo
        // Pedir a la vez un grupo de direcciones, con tres segundos de tiempo máximo cada una.
        $multi = curl_multi_init();
        $manejadores = array();
        foreach ($grupo as $clave => $url) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_setopt($ch, CURLOPT_USERAGENT, 'TPVFox');
            curl_multi_add_handle($multi, $ch);
            $manejadores[$clave] = $ch;
        }
        do {
            $estado = curl_multi_exec($multi, $activos);
            if ($activos > 0) {
                curl_multi_select($multi, 0.5);
            }
        } while ($activos > 0 && $estado === CURLM_OK);
        $respuestas = array();
        foreach ($manejadores as $clave => $ch) {
            $respuesta = curl_multi_getcontent($ch);
            $respuestas[$clave] = ($respuesta !== null && $respuesta !== '' && curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200) ? $respuesta : false;
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
        }
        curl_multi_close($multi);
        return $respuestas;
    }

    private function pedirALaWeb($url)
    {
        // @ Objetivo
        // Pedir la dirección a la web, con tres segundos de tiempo máximo. false si no responde.
        if (is_callable($this->respuestaWeb)) {
            return call_user_func($this->respuestaWeb, $url);
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_setopt($ch, CURLOPT_USERAGENT, 'TPVFox');
        $respuesta = curl_exec($ch);
        $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($respuesta !== false && $codigo === 200) ? $respuesta : false;
    }

    private function empezarTransaccion()
    {
        // @ Objetivo
        // Empezar una operación entera o nada. Dentro de la transacción de quien llama, con un punto de guardado propio
        // para no confirmarla; si no, con una transacción propia. Una operación dentro de otra de esta clase usa su punto.
        // @ Devolvemos
        //      (string) El punto de guardado, o '' con una transacción propia.
        $fila = $this->consulta('SELECT @@in_transaction AS dentro');
        $punto = '';
        if (!empty($fila['datos']) && (int) $fila['datos'][0]['dentro'] === 1) {
            $punto = 'hoja_conteo_' . $this->anidadas;
            parent::getDbo()->savepoint($punto);
        } else {
            parent::getDbo()->begin_transaction();
        }
        $this->anidadas++;
        return $punto;
    }

    private function terminarTransaccion($punto, $trabajo, $detalle = '')
    {
        // @ Objetivo
        // Confirmar la operación si su trabajo salió bien, o deshacerla entera: con un fallo (false) y con un rechazo. El
        // fallo da al usuario un aviso fijo y deja su detalle —el de la excepción o el de la última consulta— en el registro.
        // @ Parametros
        //      $punto -> lo que devolvió empezarTransaccion().
        //      $trabajo -> array ['ok' => true, ..], un rechazo ['ok' => false, 'motivo' => ..], o false si falló.
        //      $detalle -> el mensaje de la excepción; por defecto, ''.
        // @ Devolvemos
        //      El trabajo, o el rechazo con el aviso fijo si falló.
        $this->anidadas--;
        $respuesta = $trabajo;
        if (is_array($trabajo) && !empty($trabajo['ok'])) {
            if ($punto !== '') {
                parent::getDbo()->release_savepoint($punto);
            } else {
                parent::getDbo()->commit();
            }
        } else {
            if ($punto !== '') {
                $this->consultaDML('ROLLBACK TO SAVEPOINT ' . $punto);
            } else {
                parent::getDbo()->rollback();
            }
            if (!is_array($trabajo)) {
                if ($detalle === '') {
                    $fallo = $this->getFallo();
                    if (isset($fallo['descripcion'])) {
                        $detalle = $fallo['descripcion'];
                    }
                }
                error_log('ClaseHojasConteo: no se pudo guardar la hoja de conteo: ' . $detalle);
                $respuesta = $this->rechazo('No se pudo guardar la hoja de conteo.');
            }
        }
        return $respuesta;
    }

    private function hojaSigueEn($id, $estados)
    {
        // @ Objetivo
        // Dentro de la transacción, bloquear la hoja y decir si sigue en uno de esos estados: una petición que la cambió
        // después de que esta la leyera ya terminó, o esta espera a que termine y la ve como quedó.
        $fila = $this->consulta('SELECT estado FROM stocksRegularizaciont WHERE id = ? FOR UPDATE', array((int) $id));
        return !empty($fila['datos']) && in_array($fila['datos'][0]['estado'], $estados, true);
    }

    private function rechazo($motivo)
    {
        return array('ok' => false, 'motivo' => $motivo);
    }
}
