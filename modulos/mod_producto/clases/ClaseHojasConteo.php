<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
include_once $URLCom . '/controllers/parametros.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

// @ Objetivo
// La hoja de conteo: una lista de productos para contar, guardada como un documento en dos tablas,
// `stocksRegularizaciont` —la hoja— y `stocksRegularizacion` —sus productos—. Se crea, se rellena y
// se da por terminada. Contar no cambia el stock del programa: el stock de cada producto se copia
// al empezar el conteo, como la hoja de conteo de POSStock al generarse.
//
// Estados de la hoja: En creación, En conteo, Contada, Anulada. De cada producto: Sin contar, Contado, Borrado.
class ClaseHojasConteo extends TFModelo
{
    use MontarAdvertenciaTrait;

    const HOJA_EN_CREACION = 'En creación';
    const HOJA_EN_CONTEO = 'En conteo';
    const HOJA_CONTADA = 'Contada';
    const HOJA_ANULADA = 'Anulada';
    // Los motivos de un aplicado: por qué se corrige el stock con un conteo.
    const ORIGENES_APLICADO = array('Directo', 'Validación', 'Investigación');
    // El albarán temporal en que está un aplicado documentado: de compras o de ventas.
    const TEMPORAL_COMPRAS = 'C';
    const TEMPORAL_VENTAS = 'V';
    // La configuración de la hoja de conteo de cada local se guarda en modulos_configuracion con el usuario 0, como la de
    // las tareas programadas: así el token de la web no está en el repositorio y cada local pone el suyo.
    const CONFIGURACION_USUARIO = 0;
    const CONFIGURACION_MODULO = 'mod_producto_conteo';
    // Los días y los productos del reconteo, de 1 a su máximo
    const RANGOS_RECONTEO = array('reconteo_dias' => 90, 'reconteo_productos' => 200);
    const TIPO_DE_UN_PEDIDO = 'De un pedido';
    const MOTIVO_CEROS = 'Productos de peso a 0';
    const TIPO_RECONTEO = 'Reconteo';
    // Qué se hizo con la diferencia de un conteo, por el estado de su último aplicado; anulado entero, está sin aplicar
    const DESAJUSTE_APLICADO = 'Aplicado';
    const DESAJUSTE_DOCUMENTADO = 'Documentado';
    const DESAJUSTE_SIN_APLICAR = 'Sin aplicar';

    // El fichero de parámetros; vacío, el del módulo. Las pruebas ponen el suyo.
    public $ficheroParametros = '';
    // El de parámetros del cierre de stock anual; vacío, el de mod_reorganizacion. Las pruebas ponen el suyo.
    public $ficheroParametrosCierre = '';
    // La respuesta de la web de las imágenes; vacía, se pide de verdad. Las pruebas ponen la suya.
    public $respuestaWeb = null;
    // Una prueba la sustituye: recibe un grupo de direcciones y da la respuesta de cada una, con las mismas claves
    public $respuestaVariasWeb = null;
    // Las operaciones de la clase abiertas una dentro de otra: da el nombre del punto de guardado de la siguiente.
    private $anidadas = 0;

    private function sqlPedidoDeLaHoja($t)
    {
        // @ Objetivo
        // La columna `pedido` de una hoja: el pedido del que viene, con su Nº y su proveedor, por la incidencia que se abrió al
        // contarlo; «Pedido en preparación» si viene de un pedido sin guardar; y nada si no viene de un pedido.
        // @ Parametros
        //      $t -> el alias de la tabla de hojas en la consulta.
        // @ Devolvemos
        //      (string) la expresión SQL de la columna.
        return "COALESCE((SELECT CONCAT('Pedido', IFNULL(CONCAT(' nº ', p.Numpedpro), ''), IFNULL(CONCAT(' · ', pr.nombrecomercial), ''))"
            . ' FROM modulo_incidencia i JOIN pedprot p ON p.id = i.id_documento LEFT JOIN proveedores pr ON pr.idProveedor = p.idProveedor'
            . " WHERE i.num_incidencia = {$t}.idIncidencia AND i.dedonde = 'mod_compras' AND i.vista = 'pedido' LIMIT 1),"
            . " IF({$t}.idPedidoTemporal > 0, 'Pedido en preparación', NULL)) AS pedido";
    }

    public function hoja($id)
    {
        // @ Objetivo
        // Leer la hoja, con el nombre de quien la creó.
        // @ Parametros
        //      $id -> la hoja.
        // @ Devolvemos
        //      array con la fila de la hoja, o null si no existe.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $respuesta = $this->leerHoja($id);
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    private function leerHoja($id)
    {
        // @ Objetivo
        // Lo de hoja(), para las operaciones de la clase: un fallo de la base sube como excepción
        // y deshace la operación.
        // @ Parametros
        //      $id -> la hoja.
        // @ Devolvemos
        //      array con la fila de la hoja, o null si no existe.
        $filas = $this->consulta(
            'SELECT t.*, u.nombre AS creadoPor, ' . $this->sqlPedidoDeLaHoja('t') . ' FROM stocksRegularizaciont t LEFT JOIN usuarios u ON u.id = t.idUsuario WHERE t.id = ?',
            array((int) $id)
        );
        $respuesta = null;
        if (!empty($filas['datos'])) {
            $respuesta = $filas['datos'][0];
        }
        return $respuesta;
    }

    public function productos($id)
    {
        // @ Objetivo
        // Los productos de la hoja que no están borrados, con su nombre y si su conteo ya se aplicó, en el orden en que
        // se pusieron.
        // @ Parametros
        //      $id -> la hoja.
        // @ Devolvemos
        //      (array) las filas de los productos; vacío si no tiene.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $respuesta = $this->leerProductos($id);
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    private function leerProductos($id)
    {
        // @ Objetivo
        // Lo de productos(), para las operaciones de la clase: un fallo de la base sube como excepción
        // y deshace la operación.
        // @ Parametros
        //      $id -> la hoja.
        // @ Devolvemos
        //      (array) las filas de los productos; vacío si no tiene.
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
        $respuesta = array();
        if (!empty($filas['datos'])) {
            $respuesta = $filas['datos'];
        }
        return $respuesta;
    }

    public function hojas($filtro = '', $filtroParams = array(), $limite = '')
    {
        // @ Objetivo
        // Las hojas, la más reciente primero, con cuántos productos tienen y cuántos tienen ya valor contado: guardado o terminado,
        // como cuenta la pantalla de la hoja.
        // @ Parametros
        // $filtro, $filtroParams y $limite -> el WHERE, sus valores y el LIMIT del paginado de los listados.
        // El filtro del paginado puede traer su ORDER BY al final: va después del GROUP BY.
        // @ Devolvemos
        //      (array) las filas de las hojas.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $orden = ' ORDER BY t.id DESC';
            $posicion = strpos($filtro, ' ORDER BY ');
            if ($posicion !== false) {
                $orden = substr($filtro, $posicion);
                $filtro = substr($filtro, 0, $posicion);
            }
            $filas = $this->consulta(
                'SELECT t.*, ' . $this->sqlPedidoDeLaHoja('t') . ', SUM(r.estado <> ?) AS productos, SUM(r.estado NOT IN (?, ?) AND r.stockFinal IS NOT NULL) AS contados,'
                . ' GROUP_CONCAT(CASE WHEN r.estado <> ? THEN r.idArticulo END) AS idsArticulos'
                . ' FROM stocksRegularizaciont t LEFT JOIN stocksRegularizacion r ON r.idstocksRegularizaciont = t.id '
                . $filtro . ' GROUP BY t.id' . $orden . $limite,
                array_merge(array(K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_ANULADO,
                    K_STOCKREGULARIZACION_ESTADO_BORRADO), $filtroParams)
            );
            $respuesta = array();
            if (!empty($filas['datos'])) {
                $respuesta = $filas['datos'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function hojasAbiertas()
    {
        // @ Objetivo
        // Las hojas abiertas de la lista: las que están en creación o en conteo, para seguir con ellas.
        // @ Devolvemos
        //      (array) las filas de las hojas, como hojas().
        //      O el aviso fijo en ['error'], si la base falla.
        return $this->hojas('WHERE t.estado IN (?, ?)', array(self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO));
    }

    public function horaServidor()
    {
        // @ Objetivo
        // La hora del servidor de la base: la que comprueba que la hora de fin de una hoja no sea posterior a este momento.
        // @ Devolvemos
        //      (string) la fecha y la hora, 'AAAA-MM-DD HH:MM:SS'.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $filas = $this->consulta('SELECT NOW() AS ahora');
            $respuesta = (string) $filas['datos'][0]['ahora'];
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function contarHojas($filtro = '', $filtroParams = array())
    {
        // @ Objetivo
        // Cuántas hojas hay con el filtro del paginado.
        // @ Parametros
        //      $filtro y $filtroParams -> el WHERE del paginado y sus valores.
        // @ Devolvemos
        //      (int) el número de hojas.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $posicion = strpos($filtro, ' ORDER BY ');
            if ($posicion !== false) {
                $filtro = substr($filtro, 0, $posicion);
            }
            $filas = $this->consulta('SELECT COUNT(*) AS total FROM stocksRegularizaciont t ' . $filtro, $filtroParams);
            $respuesta = 0;
            if (!empty($filas['datos'])) {
                $respuesta = (int) $filas['datos'][0]['total'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function aplicadosDeLaLista($filtro = '', $filtroParams = array(), $limite = '', $idHoja = 0, $idAplicado = 0)
    {
        // @ Objetivo
        // Los aplicados de la lista, en una consulta: cada uno con su producto, la hoja de su conteo y la cabecera de su
        // incidencia con el nombre de su responsable. Sin un aplicado pedido, solo los abiertos.
        // @ Parametros
        // $filtro, $filtroParams y $limite -> el WHERE, sus valores y el LIMIT del paginado de los listados.
        // $idHoja -> solo los de esa hoja, exacta. $idAplicado -> solo ese aplicado, en cualquier estado.
        // @ Devolvemos
        //      (array) las filas de los aplicados.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $donde = $this->dondeAplicados($filtro, $filtroParams, $idHoja, $idAplicado);
            $filas = $this->consulta(
                'SELECT regu.*, arts.articulo_name, TIMESTAMPDIFF(DAY, regu.fechaRegularizacion, NOW()) AS dias,'
                . ' t.id AS idHoja, t.estado AS estadoHoja, t.tipoConteo AS tipoHoja, l.stockFinal AS contado, COALESCE(l.fechaConteo, t.fechaInicio) AS horaConteo,'
                . ' c.id AS numIncidencia, c.estado AS estadoIncidencia, r.nombre AS responsable'
                . ' FROM stocksRegularizacion regu JOIN articulos arts ON arts.idArticulo = regu.idArticulo'
                . ' LEFT JOIN stocksRegularizacion l ON l.id = regu.idConteo LEFT JOIN stocksRegularizaciont t ON t.id = l.idstocksRegularizaciont'
                . ' LEFT JOIN modulo_incidenciat c ON c.id = regu.idIncidencia LEFT JOIN usuarios r ON r.id = c.id_responsable'
                . $donde['sql'] . ' ORDER BY regu.id' . $limite,
                $donde['params']
            );
            $respuesta = array();
            if (!empty($filas['datos'])) {
                $respuesta = $filas['datos'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function contarAplicadosDeLaLista($filtro = '', $filtroParams = array(), $idHoja = 0, $idAplicado = 0)
    {
        // @ Objetivo
        // Cuántos aplicados da aplicadosDeLaLista() con las mismas condiciones, para el paginado y el enlace de la hoja.
        // @ Parametros
        //      Los de aplicadosDeLaLista(), sin el LIMIT.
        // @ Devolvemos
        //      (int) el número de aplicados.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $donde = $this->dondeAplicados($filtro, $filtroParams, $idHoja, $idAplicado);
            $filas = $this->consulta(
                'SELECT COUNT(*) AS total FROM stocksRegularizacion regu JOIN articulos arts ON arts.idArticulo = regu.idArticulo'
                . ' LEFT JOIN stocksRegularizacion l ON l.id = regu.idConteo' . $donde['sql'],
                $donde['params']
            );
            $respuesta = 0;
            if (!empty($filas['datos'])) {
                $respuesta = (int) $filas['datos'][0]['total'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function desajustes($idTienda, $filtro = '', $filtroParams = array(), $limite = '')
    {
        // @ Objetivo
        // Los conteos con diferencia de todos los productos de una tienda, aplicados o no; sin otro orden, el más
        // reciente primero.
        // @ Parametros
        //      $idTienda -> la tienda.
        // $filtro, $filtroParams y $limite -> el WHERE, sus valores y el LIMIT del paginado de los listados, sobre las
        // columnas de `d`. El filtro puede traer su ORDER BY al final.
        // @ Devolvemos
        //      array de filas: id, idArticulo, articulo_name, idHoja, fecha, stockActual, stockFinal, diferencia y estado.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $consulta = $this->sqlDesajustes($idTienda);
            if (strpos($filtro, ' ORDER BY ') === false) {
                $filtro .= ' ORDER BY d.fecha DESC';
            }
            // A igualdad, la línea más reciente primero: si no, una misma fila podría salir en dos páginas
            $filas = $this->consulta(
                'SELECT d.* FROM (' . $consulta['sql'] . ') d ' . $filtro . ', d.id DESC' . $limite,
                array_merge($consulta['params'], $filtroParams)
            );
            $respuesta = array();
            if (!empty($filas['datos'])) {
                $respuesta = $filas['datos'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function contarDesajustes($idTienda, $filtro = '', $filtroParams = array())
    {
        // @ Objetivo
        // Cuántos conteos da desajustes() con el mismo filtro, para el paginado.
        // @ Parametros
        //      Los de desajustes(), sin el LIMIT.
        // @ Devolvemos
        //      (int) el número de conteos.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $posicion = strpos($filtro, ' ORDER BY ');
            if ($posicion !== false) {
                $filtro = substr($filtro, 0, $posicion);
            }
            $consulta = $this->sqlDesajustes($idTienda);
            $filas = $this->consulta(
                'SELECT COUNT(*) AS total FROM (' . $consulta['sql'] . ') d ' . $filtro,
                array_merge($consulta['params'], $filtroParams)
            );
            $respuesta = 0;
            if (!empty($filas['datos'])) {
                $respuesta = (int) $filas['datos'][0]['total'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    private function sqlDesajustes($idTienda)
    {
        // @ Objetivo
        // La consulta común de desajustes() y contarDesajustes(): los productos contados de las hojas contadas de la
        // tienda que no coinciden, con el límite de textoDiferencia(), y qué se hizo con su diferencia.
        // @ Parametros
        //      $idTienda -> la tienda.
        // @ Devolvemos
        //      array ['sql' => la consulta, 'params' => sus valores].
        return array(
            'sql' => 'SELECT r.id, r.idArticulo, arts.articulo_name, h.id AS idHoja, h.fechaFinal AS fecha, r.stockActual, r.stockFinal,'
                . ' r.stockFinal - r.stockActual AS diferencia,'
                . ' CASE (SELECT ap.estado FROM stocksRegularizacion ap WHERE ap.idConteo = r.id ORDER BY ap.id DESC LIMIT 1)'
                . ' WHEN ? THEN ? WHEN ? THEN ? ELSE ? END AS estado'
                . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
                . ' JOIN articulos arts ON arts.idArticulo = r.idArticulo'
                . ' WHERE h.idTienda = ? AND h.estado = ? AND r.estado = ? AND ABS(r.stockFinal - r.stockActual) >= 0.0005',
            'params' => array(K_STOCKREGULARIZACION_ESTADO_ACTIVO, self::DESAJUSTE_APLICADO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO, self::DESAJUSTE_DOCUMENTADO,
                self::DESAJUSTE_SIN_APLICAR, (int) $idTienda, self::HOJA_CONTADA, K_STOCKREGULARIZACION_ESTADO_CONTADO),
        );
    }

    private function dondeAplicados($filtro, $filtroParams, $idHoja, $idAplicado)
    {
        // @ Objetivo
        // Las condiciones de la lista de aplicados: sin hoja propia —los aplicados no son líneas de una hoja—; abiertos,
        // o el pedido; la hoja exacta de su conteo; y la búsqueda del paginado, sin su orden.
        // @ Parametros
        //      Los de aplicadosDeLaLista(), sin el LIMIT.
        // @ Devolvemos
        //      array ['sql' => el WHERE, 'params' => sus valores].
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
        // @ Parametros
        //      $idHoja -> la hoja.
        // @ Devolvemos
        //      (bool) true si tiene alguno.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $respuesta = $this->contarAplicadosDeLaHoja($idHoja);
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    private function contarAplicadosDeLaHoja($idHoja)
    {
        // @ Objetivo
        // Lo de tieneAplicados(), para las operaciones de la clase: un fallo de la base sube como excepción
        // y deshace la operación.
        // @ Parametros
        //      $idHoja -> la hoja.
        // @ Devolvemos
        //      (bool) true si tiene alguno.
        $filas = $this->consulta(
            'SELECT COUNT(*) AS total FROM stocksRegularizacion ap JOIN stocksRegularizacion l ON l.id = ap.idConteo'
            . ' WHERE l.idstocksRegularizaciont = ? AND ap.estado IN (?, ?)',
            array((int) $idHoja, K_STOCKREGULARIZACION_ESTADO_ACTIVO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO)
        );
        return !empty($filas['datos']) && (int) $filas['datos'][0]['total'] > 0;
    }

    public function anularAplicado($idLinea, $texto, $idUsuario, $porCaducidad = false)
    {
        // @ Objetivo
        // Anular entero un aplicado abierto: se deshace la diferencia, no el valor —al stock de hoy se le resta lo que
        // queda—, pasa a «Anulado» y su incidencia se resuelve con lo escrito. Antes se pone al día con los movimientos de ahora.
        // Por caducidad (la tarea «Caducar aplicados»), el texto es el paso tal cual y la
        // incidencia sigue abierta, para que su responsable se entere.
        // @ Parametros
        //      $idLinea -> el aplicado; $idUsuario -> quien lo anula.
        //      $texto -> qué pasó; obligatorio.
        //      $porCaducidad -> true solo desde la tarea.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $texto = trim((string) $texto);
        if ($texto === '') {
            $respuesta = $this->rechazo('Hay que escribir qué pasó.');
        } elseif (!is_numeric($idLinea) || (int) $idLinea <= 0) {
            $respuesta = $this->rechazo('No existe ese aplicado.');
        } else {
            $respuesta = $this->ponerAlDiaAplicados($idLinea, $idUsuario);
            $quedaACero = false;
            if ($respuesta['ok'] && isset($respuesta['cambios'][(int) $idLinea])) {
                $quedaACero = abs($respuesta['cambios'][(int) $idLinea]['ahora']) < 0.0005;
            }
            // A cero ya está anulado: solo falta guardar lo escrito, que al caducar no hace falta
            if ($respuesta['ok'] && !($quedaACero && $porCaducidad)) {
                $transaccion = $this->empezarTransaccion();
                $detalle = '';
                try {
                    if ($quedaACero) {
                        $trabajo = $this->escribirTextoDelAnulado($idLinea, $texto, $idUsuario);
                    } else {
                        $trabajo = $this->escribirAnularAplicado($idLinea, $texto, $idUsuario, $porCaducidad);
                    }
                } catch (Throwable $e) {
                    $trabajo = false;
                    $detalle = $e->getMessage();
                }
                $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
            }
        }
        return $respuesta;
    }

    private function escribirAnularAplicado($idLinea, $texto, $idUsuario, $porCaducidad)
    {
        // @ Objetivo
        // Las escrituras de anularAplicado(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de anularAplicado().
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        // Se bloquea la fila: dos personas a la vez no anulan dos veces
        $filas = $this->consulta(
            'SELECT id, idArticulo, idTienda, stockModif, anulado, estado, idstocksRegularizaciont, idIncidencia, resolucion, idTemporal, tipoTemporal FROM stocksRegularizacion WHERE id = ? FOR UPDATE',
            array((int) $idLinea)
        );
        $respuesta = $this->rechazo('No existe ese aplicado.');
        if (!empty($filas['datos'])) {
            $aplicado = $filas['datos'][0];
            $resto = (float) $aplicado['stockModif'] - (float) $aplicado['anulado'];
            if ($aplicado['estado'] !== K_STOCKREGULARIZACION_ESTADO_ACTIVO || $aplicado['idstocksRegularizaciont'] !== null) {
                $respuesta = $this->rechazo('Solo se anula un aplicado abierto.');
            } elseif ($this->enTemporal($aplicado['idTemporal'], $aplicado['tipoTemporal'], $aplicado['idArticulo'])) {
                $respuesta = $this->rechazo('El aplicado está en un albarán temporal: se documenta o se quita de él antes de anularlo.');
            } else {
                $resolucion = trim((string) $aplicado['resolucion'] . "\n" . $texto);
                $escrito = $this->consultaDML(
                    'UPDATE stocksRegularizacion SET anulado = ?, estado = ?, resolucion = ?, actualizado_en = NOW() WHERE id = ?',
                    array((float) $aplicado['stockModif'], K_STOCKREGULARIZACION_ESTADO_ANULADO, $resolucion, (int) $idLinea)
                );
                $stock = $this->consultaDML(
                    'UPDATE articulosStocks SET stockOn = stockOn - ?, fechaRegularizacion = NOW(), usuarioRegularizacion = ? WHERE idArticulo = ? AND idTienda = ?',
                    array($resto, (int) $idUsuario, (int) $aplicado['idArticulo'], (int) $aplicado['idTienda'])
                );
                $respuesta = array('ok' => true);
                if ($escrito === false || $stock === false) {
                    $respuesta = false;
                } elseif (!empty($aplicado['idIncidencia'])) {
                    $mensaje = 'Anulado el aplicado: ' . $texto;
                    $resuelta = '1';
                    if ($porCaducidad) {
                        $mensaje = $texto;
                        $resuelta = '0';
                    }
                    $incidencias = new ClaseIncidencia(parent::getDbo());
                    $paso = $incidencias->addIncidencia('mod_producto', '{}', $mensaje, $resuelta, (int) $aplicado['idIncidencia'], false, (int) $idUsuario);
                    if (isset($paso['error'])) {
                        $respuesta = false;
                    }
                }
                if ($respuesta !== false) {
                    // Otro aplicado de un conteo posterior contaba con este
                    $this->corregirAplicados($aplicado['idArticulo'], $aplicado['idTienda'], $idUsuario);
                }
            }
        }
        return $respuesta;
    }

    public function editarAplicado($idLinea, $cantidad, $idUsuario)
    {
        // @ Objetivo
        // Corregir lo que se contó: cambian a la vez el conteo, el aplicado y el stock. Antes se pone al día.
        // @ Parametros
        //      $idLinea -> el aplicado; $cantidad -> la que había a la hora del conteo; $idUsuario -> quien lo edita.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $cantidad = str_replace(',', '.', trim((string) $cantidad));
        if (!is_numeric($cantidad) || (float) $cantidad < 0) {
            $respuesta = $this->rechazo('Escribe cuánto había: un número, cero o más.');
        } else {
            $respuesta = $this->ponerAlDiaAplicados($idLinea, $idUsuario);
            if ($respuesta['ok'] && isset($respuesta['cambios'][(int) $idLinea]) && abs($respuesta['cambios'][(int) $idLinea]['ahora']) < 0.0005) {
                $respuesta = $this->rechazo('Ya no hay diferencia: el aplicado ha quedado anulado.');
            } elseif ($respuesta['ok']) {
                $transaccion = $this->empezarTransaccion();
                $detalle = '';
                try {
                    $trabajo = $this->escribirEditarAplicado($idLinea, (float) $cantidad, $idUsuario);
                } catch (Throwable $e) {
                    $trabajo = false;
                    $detalle = $e->getMessage();
                }
                $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
            }
        }
        return $respuesta;
    }

    private function escribirEditarAplicado($idLinea, $cantidad, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de editarAplicado(), dentro de la transacción que abre: un fallo, como excepción.
        // @ Parametros
        //      Los de editarAplicado().
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo.
        $filas = $this->consulta(
            'SELECT c.id, c.stockActual, c.stockFinal, c.conteoAnterior, r.id AS idAplicado, r.idArticulo, r.idTienda, r.estado, r.idConteo,'
            . ' r.idstocksRegularizaciont AS hoja, r.stockModif - r.anulado AS resto, r.idIncidencia, r.idTemporal, r.tipoTemporal'
            . ' FROM stocksRegularizacion r LEFT JOIN stocksRegularizacion c ON c.id = r.idConteo WHERE r.id = ? FOR UPDATE',
            array((int) $idLinea)
        );
        $respuesta = $this->rechazo('No existe ese aplicado.');
        if (!empty($filas['datos'])) {
            $aplicado = $filas['datos'][0];
            $configuracion = $this->configuracionConteo();
            $maximo = $configuracion['max_ediciones_conteo'];
            if ($aplicado['estado'] !== K_STOCKREGULARIZACION_ESTADO_ACTIVO || $aplicado['hoja'] !== null) {
                $respuesta = $this->rechazo('Solo se edita un aplicado abierto.');
            } elseif ($aplicado['idConteo'] === null) {
                $respuesta = $this->rechazo('Un ajuste antiguo no sale de un conteo: no se edita.');
            } elseif ($this->enTemporal($aplicado['idTemporal'], $aplicado['tipoTemporal'], $aplicado['idArticulo'])) {
                $respuesta = $this->rechazo('El aplicado está en un albarán temporal: se documenta o se quita de él antes de editarlo.');
            } elseif ($maximo === 0) {
                $respuesta = $this->rechazo('Los aplicados no se editan: elimina el aplicado y cuéntalo en otra hoja.');
            } elseif (substr_count((string) $aplicado['conteoAnterior'], ' | editado | ') >= $maximo) {
                $respuesta = $this->rechazo('Este conteo ya se editó: elimina el aplicado y cuéntalo en otra hoja.');
            } elseif (abs($cantidad - (float) $aplicado['stockFinal']) < 0.0005) {
                $respuesta = $this->rechazo('Es lo mismo que ya está contado.');
            } else {
                $que = 'Editado el conteo: había ' . $cantidad . ', no ' . (float) $aplicado['stockFinal'] . '. La diferencia';
                $this->guardarConteoAlDia($aplicado, (float) $aplicado['stockActual'], $cantidad, 'editado');
                $this->escribirAplicadoAlDia($aplicado, (float) $aplicado['stockActual'], $cantidad, $que, $idUsuario);
                // Otro aplicado de un conteo posterior contaba con la cantidad de antes
                $this->corregirAplicados($aplicado['idArticulo'], $aplicado['idTienda'], $idUsuario);
                $respuesta = array('ok' => true);
            }
        }
        return $respuesta;
    }

    public function aplicadosCaducados($dias)
    {
        // @ Objetivo
        // Los aplicados abiertos con incidencia que se aplicaron hace más de $dias días —uno vuelto a aplicar empieza su plazo
        // de nuevo—, para la tarea «Caducar aplicados», con lo que dice su paso: el producto, lo que queda por anular
        // con palabras, y la hoja y la fecha del conteo del que salen.
        // @ Parametros
        //      $dias -> el plazo, en días.
        // @ Devolvemos
        //      (array) una fila por aplicado caducado, con el texto de su diferencia y la fecha del conteo.
        $filas = $this->consulta(
            'SELECT ap.id, a.articulo_name AS producto, ap.stockModif - ap.anulado AS resto, c.idstocksRegularizaciont AS hoja, c.fechaRegularizacion AS fechaConteo'
            . ' FROM stocksRegularizacion ap JOIN modulo_incidenciat i ON i.id = ap.idIncidencia'
            . ' JOIN articulos a ON a.idArticulo = ap.idArticulo LEFT JOIN stocksRegularizacion c ON c.id = ap.idConteo'
            . ' WHERE ap.idstocksRegularizaciont IS NULL AND ap.estado = ? AND ap.fechaRegularizacion < NOW() - INTERVAL ? DAY ORDER BY ap.id',
            array(K_STOCKREGULARIZACION_ESTADO_ACTIVO, (int) $dias)
        );
        $caducados = array();
        foreach ((array) $filas['datos'] as $fila) {
            $fila['diferencia'] = self::textoDiferencia($fila['resto']);
            $fila['fecha'] = '';
            if (!empty($fila['fechaConteo'])) {
                $fila['fecha'] = date('d/m/Y', strtotime($fila['fechaConteo']));
            }
            $caducados[] = $fila;
        }
        return $caducados;
    }

    private function parametrosConteo()
    {
        // @ Objetivo
        // Los parámetros de la hoja de conteo: la sección <conteo> del parametros.xml del módulo —o de su copia en cache/,
        // como el resto de parámetros del producto— o del fichero que pongan las pruebas.
        // @ Devolvemos
        //      (array) nombre => valor; vacío si no hay fichero o no tiene la sección.
        $fichero = $this->ficheroParametros !== '' ? $this->ficheroParametros : dirname(__DIR__) . '/parametros.xml';
        $parametros = array();
        if (is_file($fichero)) {
            $lector = new ClaseParametros($fichero);
            $leidos = $lector->ArrayElementos('conteo');
            foreach ($leidos as $nombre => $valor) {
                if (is_string($valor)) {
                    $parametros[$nombre] = trim($valor);
                }
            }
        }
        return $parametros;
    }

    public function configuracionConteo()
    {
        // @ Objetivo
        // La configuración de la hoja de conteo del local: los valores por defecto de parametros.xml y, encima, lo
        // guardado del local. El token no tiene valor por defecto: solo se guarda en el local.
        // @ Devolvemos
        //      (array) nombre => valor, con todos los parámetros del conteo.
        // Los de respaldo, si el fichero no tiene la sección <conteo>
        $configuracion = array(
            'consumo_interno' => 0,
            'reserva_conteo_minutos' => 10,
            'imagenes_url' => '',
            'imagenes_token' => '',
            'max_aplicados_abiertos' => 1,
            'max_ediciones_conteo' => 1,
            'que_paso' => array(),
            'preguntar_ceros_pedido' => 1,
            'reconteo_dias' => 7,
            'reconteo_productos' => 30,
        );
        $parametros = $this->parametrosConteo();
        foreach (array('consumo_interno', 'reserva_conteo_minutos', 'max_aplicados_abiertos', 'max_ediciones_conteo', 'reconteo_dias', 'reconteo_productos') as $clave) {
            if (isset($parametros[$clave])) {
                $configuracion[$clave] = (int) $parametros[$clave];
            }
        }
        if (isset($parametros['imagenes_url'])) {
            $configuracion['imagenes_url'] = $parametros['imagenes_url'];
        }
        if (isset($parametros['preguntar_ceros_pedido']) && in_array($parametros['preguntar_ceros_pedido'], array('0', '1'), true)) {
            $configuracion['preguntar_ceros_pedido'] = (int) $parametros['preguntar_ceros_pedido'];
        }
        $guardada = $this->consulta(
            'SELECT configuracion FROM modulos_configuracion WHERE idusuario = ? AND nombre_modulo = ?',
            array(self::CONFIGURACION_USUARIO, self::CONFIGURACION_MODULO)
        );
        $local = null;
        if (!empty($guardada['datos'])) {
            $local = json_decode($guardada['datos'][0]['configuracion'], true);
        }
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
            // Un máximo ilegible o fuera de su rango no se interpreta: rige el de por defecto
            if (isset($local['max_aplicados_abiertos']) && ctype_digit((string) $local['max_aplicados_abiertos']) && (int) $local['max_aplicados_abiertos'] <= 50) {
                $configuracion['max_aplicados_abiertos'] = (int) $local['max_aplicados_abiertos'];
            }
            if (isset($local['max_ediciones_conteo']) && ctype_digit((string) $local['max_ediciones_conteo']) && (int) $local['max_ediciones_conteo'] <= 10) {
                $configuracion['max_ediciones_conteo'] = (int) $local['max_ediciones_conteo'];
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
                        $causaOpcion = '';
                        if (isset($opcion['causa'])) {
                            $causaOpcion = (string) $opcion['causa'];
                        }
                        $configuracion['que_paso'][] = array('id' => (int) $opcion['id'], 'texto' => (string) $opcion['texto'], 'causa' => $causaOpcion);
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
        // @ Parametros
        //      $datos -> los campos del formulario de la configuración.
        // @ Devolvemos
        // array('ok' => true) o array('ok' => false, 'error' => texto)
        $error = '';
        $actual = $this->configuracionConteo();
        $url = '';
        if (isset($datos['imagenes_url'])) {
            $url = trim((string) $datos['imagenes_url']);
        }
        if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
            $error = 'La web de las imágenes tiene que empezar por http:// o https://, o quedar vacía.';
        }
        $minutos = '';
        if (isset($datos['reserva_conteo_minutos'])) {
            $minutos = trim((string) $datos['reserva_conteo_minutos']);
        }
        if ($error === '' && (!ctype_digit($minutos) || (int) $minutos < 1 || (int) $minutos > 240)) {
            $error = 'Los minutos de la reserva tienen que ser un número entero de 1 a 240.';
        }
        $consumo = '0';
        if (isset($datos['consumo_interno'])) {
            $consumo = trim((string) $datos['consumo_interno']);
        }
        if ($error === '' && !ctype_digit($consumo)) {
            $error = 'El cliente del consumo interno tiene que ser su número, o 0 para ninguno.';
        }
        if ($error === '' && (int) $consumo > 0) {
            $cliente = $this->consulta('SELECT estado FROM clientes WHERE idClientes = ?', array((int) $consumo));
            if (empty($cliente['datos'])) {
                $error = 'El cliente del consumo interno no existe.';
            } elseif ($cliente['datos'][0]['estado'] === 'Especial') {
                $error = 'El cliente del consumo interno no puede ser un cliente Especial.';
            }
        }
        // Sin el campo en el formulario se conserva el guardado; con él, tiene que ser un entero de 0 a 50
        $maximo = $actual['max_aplicados_abiertos'];
        if ($error === '' && array_key_exists('max_aplicados_abiertos', $datos)) {
            $texto = trim((string) $datos['max_aplicados_abiertos']);
            if (!ctype_digit($texto) || (int) $texto > 50) {
                $error = 'El máximo de aplicados abiertos por producto tiene que ser un número entero de 0 a 50.';
            } else {
                $maximo = (int) $texto;
            }
        }
        // Las ediciones por conteo: igual, con un entero de 0 a 10
        $ediciones = $actual['max_ediciones_conteo'];
        if ($error === '' && array_key_exists('max_ediciones_conteo', $datos)) {
            $texto = trim((string) $datos['max_ediciones_conteo']);
            if (!ctype_digit($texto) || (int) $texto > 10) {
                $error = 'El máximo de ediciones por conteo tiene que ser un número entero de 0 a 10.';
            } else {
                $ediciones = (int) $texto;
            }
        }
        // La pregunta de los productos de peso a 0: sin el campo se conserva lo guardado; con él, 0 o 1
        $preguntarCeros = $actual['preguntar_ceros_pedido'];
        if ($error === '' && array_key_exists('preguntar_ceros_pedido', $datos)) {
            $texto = trim((string) $datos['preguntar_ceros_pedido']);
            if ($texto !== '0' && $texto !== '1') {
                $error = 'La pregunta de los productos de peso a 0 tiene que ser sí o no.';
            } else {
                $preguntarCeros = (int) $texto;
            }
        }
        // Los días y los productos del reconteo: sin el campo se conserva lo guardado; con él, un entero en su rango
        $reconteo = array();
        foreach (self::RANGOS_RECONTEO as $clave => $tope) {
            $reconteo[$clave] = $actual[$clave];
            if ($error === '' && array_key_exists($clave, $datos)) {
                $texto = trim((string) $datos[$clave]);
                if (!ctype_digit($texto) || (int) $texto < 1 || (int) $texto > $tope) {
                    $que = 'Los productos';
                    if ($clave === 'reconteo_dias') {
                        $que = 'Los días';
                    }
                    $error = $que . ' del reconteo tienen que ser un número entero de 1 a ' . $tope . '.';
                } else {
                    $reconteo[$clave] = (int) $texto;
                }
            }
        }
        // Los «qué pasó» predefinidos: sin el campo se conserva la lista; con él, cada fila vacía se descarta
        $quePaso = $actual['que_paso'];
        if ($error === '' && array_key_exists('que_paso', $datos)) {
            $quePaso = $this->quePasoParaGuardar($datos['que_paso'], (int) $consumo > 0);
            if (is_string($quePaso)) {
                $error = $quePaso;
            }
        }
        if ($error === '') {
            $token = '';
            if (isset($datos['imagenes_token'])) {
                $token = trim((string) $datos['imagenes_token']);
            }
            if (!empty($datos['quitar_token'])) {
                $token = '';
            } elseif ($token === '') {
                $token = $actual['imagenes_token'];
            }
            $nueva = json_encode(array(
                'imagenes_url' => $url,
                'imagenes_token' => $token,
                'reserva_conteo_minutos' => (int) $minutos,
                'consumo_interno' => (int) $consumo,
                'max_aplicados_abiertos' => $maximo,
                'max_ediciones_conteo' => $ediciones,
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
                $descripcion = '';
                if (isset($fallo['descripcion'])) {
                    $descripcion = $fallo['descripcion'];
                }
                error_log('ClaseHojasConteo: no se pudo guardar la configuración del conteo: ' . $descripcion);
                $error = 'No se pudo guardar la configuración.';
            }
        }
        $respuesta = array('ok' => true);
        if ($error !== '') {
            $respuesta = array('ok' => false, 'error' => $error);
        }
        return $respuesta;
    }

    private function quePasoParaGuardar($filas, $hayConsumo)
    {
        // @ Objetivo
        // Comprobar los «qué pasó» predefinidos que llegan del formulario: hasta 20, cada uno con un texto de 1 a 100
        // caracteres y, si se quiere, una causa válida. Una fila vacía se descarta; una fila con identificador conocido
        // lo conserva, y las demás reciben el siguiente.
        // @ Parametros
        //      $filas -> las filas del formulario; $hayConsumo -> si el consumo interno está definido.
        // @ Devolvemos
        //      la lista lista para guardar, o el texto del error.
        if (!is_array($filas)) {
            $respuesta = 'Los «qué pasó» predefinidos no tienen el formato esperado.';
        } else {
            $conocidos = array();
            $vigente = $this->configuracionConteo();
            foreach ($vigente['que_paso'] as $opcion) {
                $conocidos[$opcion['id']] = true;
            }
            $siguiente = $conocidos ? max(array_keys($conocidos)) + 1 : 1;
            $lista = array();
            $usados = array();
            $error = '';
            foreach ($filas as $fila) {
                $texto = '';
                if (is_array($fila) && isset($fila['texto'])) {
                    $texto = trim((string) $fila['texto']);
                }
                $causa = '';
                if (is_array($fila) && isset($fila['causa'])) {
                    $causa = trim((string) $fila['causa']);
                }
                if ($error !== '' || ($texto === '' && $causa === '')) {
                    continue;
                }
                if ($texto === '' || mb_strlen($texto) > 100) {
                    $error = 'Cada «qué pasó» predefinido tiene que llevar un texto de 1 a 100 caracteres.';
                } elseif (!$this->causaDeOpcionValida($causa, $hayConsumo)) {
                    $error = 'La causa de «' . $texto . '» no existe o no es un proveedor o cliente Especial.';
                } else {
                    $id = 0;
                    if (is_array($fila) && isset($fila['id']) && ctype_digit((string) $fila['id'])) {
                        $id = (int) $fila['id'];
                    }
                    if ($id <= 0 || !isset($conocidos[$id]) || isset($usados[$id])) {
                        $id = $siguiente++;
                    }
                    $usados[$id] = true;
                    $lista[] = array('id' => $id, 'texto' => $texto, 'causa' => $causa);
                }
            }
            if ($error === '' && count($lista) > 20) {
                $error = 'Los «qué pasó» predefinidos son 20 como máximo.';
            }
            $respuesta = $lista;
            if ($error !== '') {
                $respuesta = $error;
            }
        }
        return $respuesta;
    }

    private function causaDeOpcionValida($causa, $hayConsumo)
    {
        // @ Objetivo
        // La causa de un «qué pasó» predefinido: vacía, el consumo interno si está definido, o un proveedor o un cliente
        // que existe y está en estado Especial.
        // @ Parametros
        //      $causa -> '', 'consumo:0', 'proveedor:id' o 'cliente:id'; $hayConsumo -> si el consumo interno está definido.
        // @ Devolvemos
        //      (bool) true si vale.
        $respuesta = false;
        if ($causa === '') {
            $respuesta = true;
        } elseif ($causa === 'consumo:0') {
            $respuesta = (bool) $hayConsumo;
        } elseif (preg_match('/^(proveedor|cliente):([0-9]+)$/', $causa, $partes)) {
            if ($partes[1] === 'proveedor') {
                $fila = $this->consulta('SELECT estado FROM proveedores WHERE idProveedor = ?', array((int) $partes[2]));
            } else {
                $fila = $this->consulta('SELECT estado FROM clientes WHERE idClientes = ?', array((int) $partes[2]));
            }
            $respuesta = !empty($fila['datos']) && $fila['datos'][0]['estado'] === 'Especial';
        }
        return $respuesta;
    }

    public function configuracionParaPantalla()
    {
        // @ Objetivo
        // Lo que enseña la pantalla de la configuración: si hay token, nunca su valor, y el nombre del cliente del
        // consumo interno.
        // @ Devolvemos
        //      (array) nombre => valor, sin el token: hay_token y el nombre del consumo interno.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $configuracion = $this->configuracionConteo();
            $nombre = '';
            if ($configuracion['consumo_interno'] > 0) {
                $cliente = $this->consulta('SELECT Nombre FROM clientes WHERE idClientes = ?', array($configuracion['consumo_interno']));
                $nombre = '';
                if (!empty($cliente['datos'])) {
                    $nombre = $cliente['datos'][0]['Nombre'];
                }
            }
            $respuesta = array(
                'imagenes_url' => $configuracion['imagenes_url'],
                'hay_token' => $configuracion['imagenes_token'] !== '',
                'reserva_conteo_minutos' => $configuracion['reserva_conteo_minutos'],
                'consumo_interno' => $configuracion['consumo_interno'],
                'nombre_consumo_interno' => $nombre,
                'max_aplicados_abiertos' => $configuracion['max_aplicados_abiertos'],
                'max_ediciones_conteo' => $configuracion['max_ediciones_conteo'],
                'preguntar_ceros_pedido' => $configuracion['preguntar_ceros_pedido'],
                'reconteo_dias' => $configuracion['reconteo_dias'],
                'reconteo_productos' => $configuracion['reconteo_productos'],
                'que_paso' => $this->quePasoParaPantalla($configuracion),
            );
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    private function quePasoParaPantalla($configuracion)
    {
        // @ Objetivo
        // Los «qué pasó» predefinidos con lo que la pantalla necesita: si su causa todavía vale y cómo se llama.
        // @ Parametros
        //      $configuracion -> la de configuracionConteo().
        // @ Devolvemos
        //      (array) los «qué pasó», cada uno con si su causa vale y su nombre.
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
        // @ Devolvemos
        //      (int) el cliente, o 0.
        $vigente = $this->configuracionConteo();
        return $vigente['consumo_interno'];
    }

    public function causasParaDocumentar()
    {
        // @ Objetivo
        // Las causas con las que se documenta: los proveedores y clientes en estado Especial, y el consumo interno si
        // su cliente está definido.
        // @ Devolvemos
        //      (array) cada causa como ['valor' => 'proveedor:id', 'cliente:id' o 'consumo:0', 'texto' => ..].
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $causas = array();
            $proveedores = $this->consulta('SELECT idProveedor, nombrecomercial FROM proveedores WHERE estado = ? ORDER BY nombrecomercial', array('Especial'));
            foreach ((array) $proveedores['datos'] as $fila) {
                $causas[] = array('valor' => 'proveedor:' . $fila['idProveedor'], 'texto' => 'Proveedor ' . $fila['nombrecomercial']);
            }
            $clientes = $this->consulta('SELECT idClientes, Nombre FROM clientes WHERE estado = ? ORDER BY Nombre', array('Especial'));
            foreach ((array) $clientes['datos'] as $fila) {
                $causas[] = array('valor' => 'cliente:' . $fila['idClientes'], 'texto' => 'Cliente ' . $fila['Nombre']);
            }
            if ($this->consumoInterno() > 0) {
                $causas[] = array('valor' => 'consumo:0', 'texto' => 'Consumo interno');
            }
            $respuesta = $causas;
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function temporalDelAplicado($id)
    {
        // @ Objetivo
        // El albarán temporal sin guardar en el que está un aplicado documentado, para que la lista lo diga y lo enlace.
        // null si no está en ninguno: no se documentó, o se quitó su línea o el temporal.
        // @ Parametros
        //      $id -> el aplicado.
        // @ Devolvemos
        //      array ['tipo', 'id', 'enlace'], o null.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $respuesta = null;
            $filas = $this->consulta('SELECT idArticulo, idTemporal, tipoTemporal FROM stocksRegularizacion WHERE id = ?', array((int) $id));
            if (!empty($filas['datos'])) {
                $fila = $filas['datos'][0];
                if ($this->enTemporal($fila['idTemporal'], $fila['tipoTemporal'], $fila['idArticulo'])) {
                    $modulo = 'ventas';
                    $carpeta = 'mod_venta';
                    if ($fila['tipoTemporal'] === self::TEMPORAL_COMPRAS) {
                        $modulo = 'compras';
                        $carpeta = 'mod_compras';
                    }
                    $respuesta = array(
                        'tipo' => $modulo,
                        'id' => (int) $fila['idTemporal'],
                        'enlace' => '../' . $carpeta . '/albaran.php?tActual=' . (int) $fila['idTemporal'],
                    );
                }
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    private function enTemporal($idTemporal, $tipo, $idArticulo)
    {
        // @ Objetivo
        // Si un aplicado sigue en su albarán temporal: el temporal existe y todavía lleva la línea del producto.
        // Quitar la línea o eliminar el temporal lo deja abierto, como estaba.
        // @ Parametros
        //      $idTemporal y $tipo -> el temporal y si es de compras o de ventas (TEMPORAL_*); $idArticulo -> el producto.
        // @ Devolvemos
        //      (bool) true si sigue en él.
        $respuesta = false;
        if (!empty($idTemporal) && ($tipo === self::TEMPORAL_COMPRAS || $tipo === self::TEMPORAL_VENTAS)) {
            $tabla = $tipo === self::TEMPORAL_COMPRAS ? 'albproltemporales' : 'albcliltemporales';
            $filas = $this->consulta('SELECT Productos FROM ' . $tabla . ' WHERE id = ?', array((int) $idTemporal));
            if (!empty($filas['datos'])) {
                foreach ((array) json_decode((string) $filas['datos'][0]['Productos'], true) as $linea) {
                    $activa = 'Activo';
                    if (isset($linea['estado'])) {
                        $activa = $linea['estado'];
                    } elseif (isset($linea['estadoLinea'])) {
                        $activa = $linea['estadoLinea'];
                    }
                    if ((int) $linea['idArticulo'] === (int) $idArticulo && strtolower($activa) === 'activo' && !empty($linea['deConteo'])) {
                        $respuesta = true;
                    }
                }
            }
        }
        return $respuesta;
    }

    private function fechaDelConteo($aplicado)
    {
        // @ Objetivo
        // La fecha del conteo de un aplicado: el día en que se dio por terminada su hoja; un ajuste antiguo, el día en
        // que se hizo.
        // @ Parametros
        //      $aplicado -> la fila del aplicado.
        // @ Devolvemos
        //      (string) 'AAAA-MM-DD'.
        $respuesta = date('Y-m-d', strtotime($aplicado['fechaRegularizacion']));
        if (!empty($aplicado['idConteo'])) {
            $fila = $this->consulta(
                'SELECT DATE(COALESCE(h.fechaFinal, h.Fecha)) AS dia FROM stocksRegularizacion l JOIN stocksRegularizaciont h ON h.id = l.idstocksRegularizaciont WHERE l.id = ?',
                array((int) $aplicado['idConteo'])
            );
            if (!empty($fila['datos']) && $fila['datos'][0]['dia'] !== null) {
                $respuesta = $fila['datos'][0]['dia'];
            }
        }
        return $respuesta;
    }

    private function costeAnteriorA($idArticulo, $dia)
    {
        // @ Objetivo
        // El coste de la última entrada del producto anterior a la fecha del conteo; sin entradas, su último coste.
        // @ Parametros
        //      $idArticulo -> el producto; $dia -> la fecha del conteo, 'AAAA-MM-DD'.
        // @ Devolvemos
        //      (float) el coste sin IVA; 0 si no hay.
        $fila = $this->consulta(
            'SELECT l.costeSiva FROM albprolinea l JOIN albprot t ON t.id = l.idalbpro WHERE l.idArticulo = ? AND t.Fecha < ? AND l.estadoLinea = ? ORDER BY t.Fecha DESC, t.id DESC LIMIT 1',
            array((int) $idArticulo, $dia . ' 00:00:00', 'Activo')
        );
        $respuesta = 0.0;
        if (!empty($fila['datos'])) {
            $respuesta = (float) $fila['datos'][0]['costeSiva'];
        } else {
            $fila = $this->consulta('SELECT ultimoCoste FROM articulos WHERE idArticulo = ?', array((int) $idArticulo));
            if (!empty($fila['datos'])) {
                $respuesta = (float) $fila['datos'][0]['ultimoCoste'];
            }
        }
        return $respuesta;
    }

    private function lineaDeAplicado($aplicado, $tipo, $dia, $consumo)
    {
        // @ Objetivo
        // La línea de un aplicado en su albarán: lo que queda del aplicado, con el signo que le toca en ese albarán
        // —en uno de proveedor, lo que sobra suma; en uno de cliente, lo que sobra resta—, al coste anterior al
        // conteo, o a 0 en el consumo interno.
        // @ Parametros
        //      $aplicado -> la fila del aplicado; $tipo -> TEMPORAL_*; $dia -> la fecha del conteo;
        //      $consumo -> si es el consumo interno.
        // @ Devolvemos
        //      (array) la línea del temporal, o false si el producto no existe.
        $articulo = $this->consulta(
            'SELECT a.articulo_name, a.iva, t.crefTienda FROM articulos a LEFT JOIN articulosTiendas t ON t.idArticulo = a.idArticulo WHERE a.idArticulo = ? LIMIT 1',
            array((int) $aplicado['idArticulo'])
        );
        $respuesta = false;
        if (!empty($articulo['datos'])) {
            $datos = $articulo['datos'][0];
            $resto = (float) $aplicado['stockModif'] - (float) $aplicado['anulado'];
            $coste = $consumo ? 0.0 : $this->costeAnteriorA($aplicado['idArticulo'], $dia);
            $comun = array('idArticulo' => (int) $aplicado['idArticulo'], 'cref' => (string) $datos['crefTienda'], 'ccodbar' => '',
                'cdetalle' => mb_substr((string) $datos['articulo_name'], 0, 100), 'iva' => (float) $datos['iva'], 'deConteo' => (int) $aplicado['id']);
            if ($tipo === self::TEMPORAL_COMPRAS) {
                $respuesta = $comun + array('ncant' => $resto, 'nunidades' => $resto, 'ultimoCoste' => $coste, 'importe' => round($resto * $coste, 2),
                    'estado' => 'Activo', 'ref_prov' => '');
            } else {
                $cantidad = -$resto;
                $respuesta = $comun + array('ncant' => $cantidad, 'nunidades' => $cantidad, 'pvpSiva' => $coste,
                    'precioCiva' => round($coste * (1 + (float) $datos['iva'] / 100), 2), 'importe' => round($cantidad * $coste, 2),
                    'estadoLinea' => 'Activo', 'estado' => 'Activo', 'NumpedCli' => 0);
            }
        }
        return $respuesta;
    }

    public function documentar($idsAplicados, $causa, $idCausa, $texto, $idUsuario, $idTienda, $idOpcion = 0, $confirmado = '', $vistos = array())
    {
        // @ Objetivo
        // Llevar aplicados abiertos al albarán temporal de su causa: una causa —un proveedor o un cliente en estado
        // Especial, o el consumo interno— y un albarán por causa y día de conteo. Si ya existe el albarán de ese día,
        // se abre su temporal y se le añaden las líneas; si no, se crea uno nuevo. El stock no cambia: lo que documenta
        // es guardar el albarán (`documentarPorTemporal`). Con el proveedor del cierre de stock anual se corrige la apertura,
        // sin temporal (`corregirApertura`): antes hay que confirmarlo. Antes de nada se ponen al día con los movimientos de ahora.
        // @ Parametros
        //      $idsAplicados -> los aplicados; $texto -> qué pasó; $idUsuario y $idTienda -> quien documenta y su tienda.
        //      $causa -> 'proveedor', 'cliente' o 'consumo'; $idCausa el proveedor o el cliente (el consumo, el de parametros.xml).
        //      $idOpcion -> un «qué pasó» predefinido de la configuración del local: su texto va primero, el comentario
        //      ($texto) detrás, y su causa, si la tiene, sustituye a la recibida. 0 es «Otro»: el texto escrito.
        //      $confirmado -> la pregunta que se aceptó, al corregir la apertura; '' si todavía no se preguntó.
        //      $vistos -> lo que enseñaba la lista de cada aplicado, por su id.
        // @ Devolvemos
        //      array ['ok' => true], con 'pregunta' si hay que confirmar, o 'cambiado' si ya no queda lo que se veía, y no se hizo nada; o un rechazo ['ok' => false, 'motivo' => ..].
        $texto = trim((string) $texto);
        $elegida = null;
        if ((int) $idOpcion > 0) {
            $vigente = $this->configuracionConteo();
            foreach ($vigente['que_paso'] as $opcion) {
                if ($opcion['id'] === (int) $idOpcion) {
                    $elegida = $opcion;
                }
            }
            if ($elegida !== null) {
                if ($texto !== '') {
                    $texto = ' — ' . $texto;
                }
                $texto = $elegida['texto'] . $texto;
                if ($elegida['causa'] !== '') {
                    $partes = explode(':', $elegida['causa']);
                    $causa = $partes[0];
                    $idCausa = (int) $partes[1];
                }
            }
        }
        $ids = $this->identificadores($idsAplicados);
        $consumo = $causa === 'consumo';
        if ($consumo) {
            $idCausa = $this->consumoInterno();
        }
        $tipo = $causa === 'proveedor' ? self::TEMPORAL_COMPRAS : self::TEMPORAL_VENTAS;
        if ($tipo === self::TEMPORAL_COMPRAS) {
            $fila = $this->consulta('SELECT estado FROM proveedores WHERE idProveedor = ?', array((int) $idCausa));
            $especial = !empty($fila['datos']) && $fila['datos'][0]['estado'] === 'Especial';
        } else {
            $fila = $this->consulta('SELECT estado FROM clientes WHERE idClientes = ?', array((int) $idCausa));
            // El consumo interno es un cliente que no es Especial; el resto de clientes, solo un Especial
            $especial = false;
            if (!empty($fila['datos'])) {
                $especial = $fila['datos'][0]['estado'] === 'Especial';
                if ($consumo) {
                    $especial = $fila['datos'][0]['estado'] !== 'Especial';
                }
            }
        }
        if ((int) $idOpcion > 0 && $elegida === null) {
            $respuesta = $this->rechazo('Esa opción de qué pasó ya no está en la configuración.');
        } elseif ($texto === '') {
            $respuesta = $this->rechazo('Hay que escribir qué pasó.');
        } elseif (count($ids) === 0) {
            $respuesta = $this->rechazo('No hay aplicados que documentar.');
        } elseif ($consumo && $idCausa <= 0) {
            $respuesta = $this->rechazo('El consumo interno no está definido: falta su cliente en la configuración.');
        } elseif (!in_array($causa, array('proveedor', 'cliente', 'consumo'), true) || (int) $idCausa <= 0) {
            $respuesta = $this->rechazo('Falta la causa.');
        } elseif (!$especial) {
            $motivoCausa = 'La causa tiene que ser un proveedor o un cliente en estado Especial.';
            if ($consumo) {
                $motivoCausa = 'El cliente del consumo interno no existe o es Especial.';
            }
            $respuesta = $this->rechazo($motivoCausa);
        } else {
            $respuesta = $this->ponerAlDiaAplicados($ids, $idUsuario);
            if ($respuesta['ok']) {
                // Los que quedaron a cero ya están anulados: no hay nada que documentar
                $quedan = array();
                foreach ($ids as $id) {
                    if (!isset($respuesta['cambios'][$id]) || abs($respuesta['cambios'][$id]['ahora']) >= 0.0005) {
                        $quedan[] = $id;
                    }
                }
                $cambiado = $this->loQueYaNoSeVe($ids, $vistos);
                if (count($quedan) === 0) {
                    $respuesta = $this->rechazo('No hace falta documentar: ya no hay diferencia y el aplicado se ha anulado.');
                } elseif ($cambiado !== '') {
                    $respuesta = array('ok' => true, 'cambiado' => $cambiado . ' Revísalo y vuelve a documentar.');
                } else {
                    $transaccion = $this->empezarTransaccion();
                    $detalle = '';
                    try {
                        $trabajo = $this->escribirDocumentar($quedan, $tipo, $idCausa, $texto, $idUsuario, $idTienda, $consumo, (string) $confirmado);
                    } catch (Throwable $e) {
                        $trabajo = false;
                        $detalle = $e->getMessage();
                    }
                    $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
                }
            }
        }
        return $respuesta;
    }

    private function loQueYaNoSeVe($ids, $vistos)
    {
        // @ Objetivo
        // Decir de qué aplicados ya no queda lo que enseñaba la lista, con lo de antes y lo de ahora.
        // @ Parametros
        //      $ids -> los marcados; $vistos -> lo que se veía de cada uno, por su id. Del que no llega, no se compara.
        // @ Devolvemos
        //      (string) una frase por aplicado, o '' si es lo que se veía. Un fallo de la base, como excepción.
        $frases = array();
        foreach ($ids as $id) {
            if (isset($vistos[$id])) {
                $filas = $this->consulta(
                    'SELECT r.estado, r.stockModif, r.stockModif - r.anulado AS queda, a.articulo_name FROM stocksRegularizacion r'
                    . ' JOIN articulos a ON a.idArticulo = r.idArticulo WHERE r.id = ?',
                    array((int) $id)
                );
                if (!empty($filas['datos'])) {
                    $aplicado = $filas['datos'][0];
                    if ($aplicado['estado'] === K_STOCKREGULARIZACION_ESTADO_ANULADO && abs($aplicado['stockModif']) < 0.0005) {
                        $frases[] = $aplicado['articulo_name'] . ': ya no hay diferencia y se ha anulado.';
                    } elseif ($aplicado['estado'] === K_STOCKREGULARIZACION_ESTADO_ACTIVO && abs($aplicado['queda'] - $vistos[$id]) >= 0.0005) {
                        $frases[] = $aplicado['articulo_name'] . ': la diferencia era ' . (float) $vistos[$id] . ' y ahora es ' . (float) $aplicado['queda'] . '.';
                    }
                }
            }
        }
        return implode(' ', $frases);
    }

    private function escribirDocumentar($ids, $tipo, $idCausa, $texto, $idUsuario, $idTienda, $consumo, $confirmado)
    {
        // @ Objetivo
        // Las escrituras de documentar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de documentar(), ya comprobados: $ids los aplicados, $tipo TEMPORAL_* y $consumo si es el consumo interno.
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        $apertura = null;
        if ($tipo === self::TEMPORAL_COMPRAS) {
            $apertura = $this->aperturaDeLaCausa($idCausa, $idTienda);
        }
        // Se comprueban todos antes de escribir: el primero que no vale da el rechazo
        $respuesta = array('ok' => true);
        $porDia = array();
        foreach ($ids as $id) {
            if (empty($respuesta['ok'])) {
                continue;
            }
            $filas = $this->consulta('SELECT * FROM stocksRegularizacion WHERE id = ? FOR UPDATE', array($id));
            if (empty($filas['datos'])) {
                $respuesta = $this->rechazo('No existe ese aplicado.');
            } else {
                $aplicado = $filas['datos'][0];
                if ($aplicado['estado'] !== K_STOCKREGULARIZACION_ESTADO_ACTIVO || $aplicado['idstocksRegularizaciont'] !== null) {
                    $respuesta = $this->rechazo('Solo se documenta un aplicado abierto.');
                } elseif ($this->enTemporal($aplicado['idTemporal'], $aplicado['tipoTemporal'], $aplicado['idArticulo'])) {
                    $respuesta = $this->rechazo('Ese aplicado ya está en un albarán temporal.');
                } elseif (abs((float) $aplicado['stockModif'] - (float) $aplicado['anulado']) < 0.0005) {
                    $respuesta = $this->rechazo('No queda nada del aplicado que documentar.');
                } else {
                    $porDia[$this->fechaDelConteo($aplicado)][] = $aplicado;
                }
            }
        }
        if (empty($respuesta['ok'])) {
            $porDia = array();
        }
        if ($apertura !== null && count($porDia) > 0) {
            // La apertura solo explica los conteos de su año
            $todos = array();
            $delAno = true;
            foreach ($porDia as $dia => $aplicados) {
                $todos = array_merge($todos, $aplicados);
                if (substr($dia, 0, 4) !== $apertura['ano']) {
                    $delAno = false;
                }
            }
            if ($delAno) {
                $respuesta = $this->corregirApertura($todos, $apertura, $idCausa, $texto, $idUsuario, $idTienda, $confirmado);
                $porDia = array();
            }
        }
        foreach ($porDia as $dia => $aplicados) {
            if ($respuesta === false || empty($respuesta['ok'])) {
                continue;
            }
            $lineas = array();
            foreach ($aplicados as $aplicado) {
                $linea = $this->lineaDeAplicado($aplicado, $tipo, $dia, $consumo);
                if ($linea === false) {
                    $respuesta = $this->rechazo('No existe el producto de un aplicado.');
                } else {
                    $lineas[] = $linea;
                }
            }
            $idTemporal = false;
            if (!empty($respuesta['ok'])) {
                $idTemporal = $this->temporalDeLaCausa($tipo, $idCausa, $dia, $lineas, $idUsuario, $idTienda);
                if ($idTemporal === false) {
                    $respuesta = false;
                }
            }
            if ($idTemporal !== false) {
                foreach ($aplicados as $aplicado) {
                    if ($respuesta === false) {
                        continue;
                    }
                    $marcado = $this->consultaDML(
                        'UPDATE stocksRegularizacion SET idTemporal = ?, tipoTemporal = ?, resolucion = ?, actualizado_en = NOW() WHERE id = ?',
                        array($idTemporal, $tipo, trim((string) $aplicado['resolucion'] . "\n" . $texto), (int) $aplicado['id'])
                    );
                    // Su incidencia lo cuenta, sin cambiar de estado ni de responsable
                    $modulo = 'ventas';
                    if ($tipo === self::TEMPORAL_COMPRAS) {
                        $modulo = 'compras';
                    }
                    $mensaje = 'Preparado el albarán temporal nº ' . (int) $idTemporal . ' de ' . $modulo
                        . ', sin guardar: «' . $texto . '». El aplicado sigue abierto hasta que se guarde el albarán.';
                    if ($marcado === false) {
                        $respuesta = false;
                    } else {
                        $anotado = $this->anotarEnIncidencia($aplicado['idIncidencia'], $mensaje, $idUsuario);
                        if (!$anotado) {
                            $respuesta = false;
                        }
                    }
                }
            }
        }
        return $respuesta;
    }

    public function soltarTemporalesPerdidos($idUsuario)
    {
        // @ Objetivo
        // Para la tarea «Caducar aplicados»: un aplicado abierto que apunta a un temporal que ya no lo
        // tiene —se borró el temporal o se quitó su línea, desde compras o ventas— deja de apuntarle, y su incidencia lo
        // cuenta. Así vuelve a poder anularse y caducar.
        // @ Parametros
        //      $idUsuario -> quien firma el paso.
        // @ Devolvemos
        //      los aplicados soltados, o false si falla uno (los anteriores quedan hechos).
        $filas = $this->consulta(
            'SELECT id, idArticulo, idTemporal, tipoTemporal, idIncidencia FROM stocksRegularizacion'
            . ' WHERE idstocksRegularizaciont IS NULL AND estado = ? AND idTemporal IS NOT NULL ORDER BY id',
            array(K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        $soltados = array();
        $fallo = false;
        foreach ((array) $filas['datos'] as $fila) {
            if ($fallo || $this->enTemporal($fila['idTemporal'], $fila['tipoTemporal'], $fila['idArticulo'])) {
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
                $fallo = true;
            } else {
                $soltados[] = (int) $fila['id'];
            }
        }
        $respuesta = $soltados;
        if ($fallo) {
            $respuesta = false;
        }
        return $respuesta;
    }

    private function escribirSoltarTemporalesPerdidos($fila, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de soltarTemporalesPerdidos(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      $fila -> el aplicado; $idUsuario -> quien firma el paso.
        // @ Devolvemos
        //      array ['ok' => true], o false si falla.
        $suelto = $this->consultaDML('UPDATE stocksRegularizacion SET idTemporal = NULL, tipoTemporal = NULL, actualizado_en = NOW() WHERE id = ?', array((int) $fila['id']));
        $mensaje = 'El albarán temporal nº ' . (int) $fila['idTemporal'] . ' ya no lo tiene: el aplicado vuelve a estar sin explicar.';
        $respuesta = false;
        if ($suelto !== false) {
            $anotado = $this->anotarEnIncidencia($fila['idIncidencia'], $mensaje, $idUsuario);
            if ($anotado) {
                $respuesta = array('ok' => true);
            }
        }
        return $respuesta;
    }

    public function avisarTemporalOlvidado($idLinea, $idUsuario)
    {
        // @ Objetivo
        // Para la tarea «Caducar aplicados»: un aplicado que pasó el plazo pero sigue en su temporal no se
        // anula; su incidencia lo dice una sola vez.
        // @ Parametros
        //      $idLinea -> el aplicado; $idUsuario -> quien firma el paso.
        // @ Devolvemos
        //      (bool) false si falla el paso.
        $respuesta = true;
        $filas = $this->consulta('SELECT idArticulo, idTemporal, tipoTemporal, idIncidencia FROM stocksRegularizacion WHERE id = ?', array((int) $idLinea));
        if (!empty($filas['datos']) && !empty($filas['datos'][0]['idIncidencia'])) {
            $fila = $filas['datos'][0];
            if ($this->enTemporal($fila['idTemporal'], $fila['tipoTemporal'], $fila['idArticulo'])) {
                $modulo = 'ventas';
                if ($fila['tipoTemporal'] === self::TEMPORAL_COMPRAS) {
                    $modulo = 'compras';
                }
                $mensaje = 'No se anuló: está en el albarán temporal nº ' . (int) $fila['idTemporal'] . ' de ' . $modulo . ', sin guardar.';
                $dicho = $this->consulta('SELECT id FROM modulo_incidencia WHERE num_incidencia = ? AND mensaje = ? LIMIT 1', array((int) $fila['idIncidencia'], $mensaje));
                if (empty($dicho['datos'])) {
                    $respuesta = $this->anotarEnIncidencia($fila['idIncidencia'], $mensaje, $idUsuario);
                }
            }
        }
        return $respuesta;
    }

    private function aperturaDeLaCausa($idProveedor, $idTienda)
    {
        // @ Objetivo
        // La apertura que corrige documentar con ese proveedor: la del año de la tienda, si el proveedor es el del cierre de
        // stock anual de los parámetros y el año no está cerrado. El proveedor queda bloqueado hasta terminar: dos
        // correcciones a la vez van una detrás de la otra.
        // @ Parametros
        //      $idProveedor -> el proveedor de la causa; $idTienda -> la tienda.
        // @ Devolvemos
        //      array ['ano', 'serie'], o null si se documenta con un albarán del día del conteo.
        $fichero = $this->ficheroParametrosCierre !== '' ? $this->ficheroParametrosCierre : dirname(__DIR__, 2) . '/mod_reorganizacion/parametros.xml';
        $ajustes = null;
        if (is_file($fichero)) {
            $lector = new ClaseParametros($fichero);
            $ajustes = $lector->getNode('configuracion/cierre_stock_anual/ajustes_globales');
        }
        $respuesta = null;
        if ($ajustes !== null && (int) $ajustes->proveedor['id'] === (int) $idProveedor) {
            $this->consulta('SELECT idProveedor FROM proveedores WHERE idProveedor = ? FOR UPDATE', array((int) $idProveedor));
            $tienda = $this->consulta('SELECT ano FROM tiendas WHERE idTienda = ?', array((int) $idTienda));
            if (!empty($tienda['datos']) && (int) $tienda['datos'][0]['ano'] > 0) {
                $ano = (string) $tienda['datos'][0]['ano'];
                $cierre = $this->consulta(
                    'SELECT id FROM albprot WHERE idProveedor = ? AND idTienda = ? AND DATE(Fecha) = ? AND Su_numero LIKE ? LIMIT 1',
                    array((int) $idProveedor, (int) $idTienda, $ano . '-12-31', '%#' . (string) $ajustes->serie_albaran->cierre)
                );
                if (empty($cierre['datos'])) {
                    $respuesta = array('ano' => $ano, 'serie' => (string) $ajustes->serie_albaran->apertura);
                }
            }
        }
        return $respuesta;
    }

    private function corregirApertura($aplicados, $apertura, $idProveedor, $texto, $idUsuario, $idTienda, $confirmado)
    {
        // @ Objetivo
        // Documentar aplicados corrigiendo la línea de su producto en la apertura, dentro de la transacción de documentar().
        // El stock no se toca: la línea cambia lo mismo que deja de contar el aplicado. Tampoco la fecha de modificación del
        // albarán: el programa vería un movimiento de todos sus productos. Primero pregunta; solo escribe si lo confirmado
        // es lo que se va a hacer.
        // @ Parametros
        //      $aplicados -> sus filas, ya comprobadas; $apertura -> lo de aperturaDeLaCausa(); el resto, los de documentar().
        // @ Devolvemos
        //      array ['ok' => true, 'pregunta' => ..] si falta confirmar, ['ok' => true] si se corrigió, un rechazo, o false si
        //      falla una escritura.
        $cambios = $this->cambiosEnLaApertura($aplicados, $apertura, $idProveedor, $idTienda);
        if (isset($cambios['motivo'])) {
            $respuesta = $cambios;
        } else {
            $frases = array();
            foreach ($cambios as $idArticulo => $cambio) {
                $cambios[$idArticulo]['frase'] = $cambio['nombre'] . ': de ' . self::cantidad($cambio['antes']) . ' a ' . self::cantidad($cambio['antes'] + $cambio['resto']) . '.'
                    . $this->conteoQueYaCuadraba($idArticulo, $aplicados, $apertura['ano'], $idTienda);
                $frases[] = $cambios[$idArticulo]['frase'];
            }
            $pregunta = implode("\n", $frases);
            if ($pregunta !== $confirmado) {
                $respuesta = array('ok' => true, 'pregunta' => $pregunta);
            } else {
                $respuesta = $this->escribirApertura($cambios, $aplicados, $apertura, $idProveedor, $texto, $idUsuario, $idTienda);
            }
        }
        return $respuesta;
    }

    private function conteoQueYaCuadraba($idArticulo, $aplicados, $ano, $idTienda)
    {
        // @ Objetivo
        // Lo que se añade a la pregunta si un conteo anterior del año dejó cuadrado el producto, porque coincidía o porque se
        // ajustó: ese día no venía mal desde enero. Solo se dice, no impide corregir. Se mira el último; una diferencia que
        // no se aplicó no cuenta.
        // @ Parametros
        //      $aplicados -> los que se documentan; el resto, los de corregirApertura().
        // @ Devolvemos
        //      (string) La frase, con un espacio delante, o vacío.
        $hasta = '';
        $suyos = array(0);
        foreach ($aplicados as $aplicado) {
            if ((int) $aplicado['idArticulo'] === (int) $idArticulo) {
                $hasta = max($hasta, $aplicado['fechaRegularizacion']);
                $suyos[] = (int) $aplicado['idConteo'];
            }
        }
        $conteo = $this->ultimoConteoCuadrado($idArticulo, $ano . '-01-01', $hasta, $idTienda, $suyos);
        $respuesta = '';
        if ($conteo !== '') {
            $respuesta = ' ' . $conteo;
        }
        return $respuesta;
    }

    public function ultimoConteoCuadrado($idArticulo, $desde, $hasta, $idTienda, $excluidos = array(0))
    {
        // @ Objetivo
        // El último conteo de esas fechas que dejó cuadrado el producto, porque coincidía o porque se ajustó.
        // @ Parametros
        //      $excluidos -> los id de los conteos que no se miran.
        // @ Devolvemos
        //      (string) «El 04-01-2026 se contaron 8 y se ajustó.», o vacío.
        $filas = $this->consulta(
            'SELECT h.fechaFinal, r.stockActual, r.stockFinal FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' WHERE r.idArticulo = ? AND h.idTienda = ? AND h.estado = ? AND r.estado = ? AND h.fechaFinal >= ? AND h.fechaFinal <= ?'
            . ' AND r.id NOT IN (' . implode(',', $excluidos) . ')'
            . ' AND (ABS(r.stockFinal - r.stockActual) < 0.0005 OR EXISTS (SELECT 1 FROM stocksRegularizacion a WHERE a.idConteo = r.id AND a.estado IN (?, ?)))'
            . ' ORDER BY h.fechaFinal DESC, r.id DESC LIMIT 1',
            array((int) $idArticulo, (int) $idTienda, self::HOJA_CONTADA, K_STOCKREGULARIZACION_ESTADO_CONTADO, $desde, $hasta,
                K_STOCKREGULARIZACION_ESTADO_ACTIVO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO)
        );
        $respuesta = '';
        if (!empty($filas['datos'])) {
            $conteo = $filas['datos'][0];
            $final = 'se ajustó.';
            if (abs((float) $conteo['stockFinal'] - (float) $conteo['stockActual']) < 0.0005) {
                $final = 'coincidía.';
            }
            $respuesta = 'El ' . date('d-m-Y', strtotime($conteo['fechaFinal'])) . ' se contaron ' . self::cantidad($conteo['stockFinal']) . ' y ' . $final;
        }
        return $respuesta;
    }

    public function corregidosSinHoja($desde, $hasta, $idTienda)
    {
        // @ Objetivo
        // Los productos con el stock corregido a mano en esas fechas, sin hoja de conteo, como se hacía antes de las hojas.
        // @ Devolvemos
        //      array idArticulo => «El 13-03-2026 se corrigió a mano y quedó en 12.», de la última.
        $filas = $this->consulta(
            'SELECT idArticulo, fechaRegularizacion, stockFinal FROM stocksRegularizacion'
            . ' WHERE idTienda = ? AND idstocksRegularizaciont IS NULL AND idConteo IS NULL AND estado IN (?, ?)'
            . ' AND fechaRegularizacion >= ? AND fechaRegularizacion <= ? ORDER BY fechaRegularizacion, id',
            array((int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO, $desde, $hasta)
        );
        $respuesta = array();
        foreach ((array) $filas['datos'] as $fila) {
            $respuesta[(int) $fila['idArticulo']] = 'El ' . date('d-m-Y', strtotime($fila['fechaRegularizacion']))
                . ' se corrigió a mano y quedó en ' . self::cantidad($fila['stockFinal']) . '.';
        }
        return $respuesta;
    }

    private function cambiosEnLaApertura($aplicados, $apertura, $idProveedor, $idTienda)
    {
        // @ Objetivo
        // Qué línea de la apertura cambia por cada producto, sin escribir nada: la primera que lo admita, o una nueva en la
        // apertura de su familia si el producto no está y sobra. Las líneas y sus albaranes quedan bloqueados.
        // @ Parametros
        //      Los de corregirApertura().
        // @ Devolvemos
        //      array idArticulo => nombre, antes, resto, idLinea (0, nueva), idAlbaran (0, se crea), numero, familia, coste e
        //      iva; o un rechazo.
        $porProducto = array();
        foreach ($aplicados as $aplicado) {
            $idArticulo = (int) $aplicado['idArticulo'];
            if (!isset($porProducto[$idArticulo])) {
                $porProducto[$idArticulo] = array('resto' => 0.0, 'dia' => $this->fechaDelConteo($aplicado));
            }
            $porProducto[$idArticulo]['resto'] += (float) $aplicado['stockModif'] - (float) $aplicado['anulado'];
        }
        $filas = $this->consulta(
            'SELECT STRAIGHT_JOIN l.id, l.idalbpro, l.idArticulo, l.nunidades, l.costeSiva, l.iva, t.estado FROM albprolinea l JOIN albprot t ON t.id = l.idalbpro'
            . ' WHERE l.idArticulo IN (' . implode(',', array_fill(0, count($porProducto), '?')) . ') AND l.estadoLinea = ? AND t.idProveedor = ? AND t.idTienda = ? AND DATE(t.Fecha) = ?'
            . ' ORDER BY t.id, l.id FOR UPDATE',
            array_merge(array_keys($porProducto), array('Activo', (int) $idProveedor, (int) $idTienda, $apertura['ano'] . '-01-01'))
        );
        $lineas = array();
        foreach ((array) $filas['datos'] as $fila) {
            $lineas[(int) $fila['idArticulo']][] = $fila;
        }
        $respuesta = array();
        foreach ($porProducto as $idArticulo => $producto) {
            if (isset($respuesta['motivo'])) {
                continue;
            }
            $articulo = $this->consulta('SELECT articulo_name, iva FROM articulos WHERE idArticulo = ?', array($idArticulo));
            $articulo = $articulo['datos'][0];
            $cambio = null;
            $estado = '';
            if (isset($lineas[$idArticulo])) {
                foreach ($lineas[$idArticulo] as $linea) {
                    if ($cambio === null && ($producto['resto'] >= 0 || (float) $linea['nunidades'] + $producto['resto'] > -0.0005)) {
                        $cambio = array('antes' => (float) $linea['nunidades'], 'idLinea' => (int) $linea['id'], 'idAlbaran' => (int) $linea['idalbpro'],
                            'numero' => '', 'familia' => '', 'coste' => (float) $linea['costeSiva'], 'iva' => (float) $linea['iva']);
                        $estado = $linea['estado'];
                    }
                }
            } elseif ($producto['resto'] > 0) {
                $destino = $this->aperturaDeLaFamilia($idArticulo, $apertura, $idProveedor, $idTienda);
                $cambio = array('antes' => 0.0, 'idLinea' => 0, 'idAlbaran' => $destino['id'], 'numero' => $destino['numero'], 'familia' => $destino['familia'],
                    'coste' => $this->costeAnteriorA($idArticulo, $producto['dia']), 'iva' => (float) $articulo['iva']);
                $estado = $destino['estado'];
            }
            if ($cambio === null) {
                $respuesta = $this->rechazo('Falta más de lo que se abrió de ' . $articulo['articulo_name'] . ': elige otra causa.');
            } elseif ($estado === 'Sin Guardar') {
                $respuesta = $this->rechazo('La apertura se está editando: guarda antes el albarán nº ' . $cambio['idAlbaran'] . '.');
            } elseif ($estado !== 'Guardado' && $estado !== 'Importado') {
                $respuesta = $this->rechazo('La apertura no se puede corregir: el albarán nº ' . $cambio['idAlbaran'] . ' está ' . $estado . '.');
            } else {
                $respuesta[$idArticulo] = $cambio + array('nombre' => $articulo['articulo_name'], 'resto' => $producto['resto']);
            }
        }
        return $respuesta;
    }

    private function aperturaDeLaFamilia($idArticulo, $apertura, $idProveedor, $idTienda)
    {
        // @ Objetivo
        // La apertura donde va un producto que no está en ninguna: la de su familia o, si no la hay, la de la familia de
        // arriba, hasta la principal. Repartida en varios albaranes (P1, P2), el último. Es como reparte el cierre.
        // @ Parametros
        //      $idArticulo -> el producto; el resto, los de corregirApertura().
        // @ Devolvemos
        //      array ['id', 'estado', 'numero', 'familia']; con id 0, hay que crearla: la de la familia principal, o SINID si el
        //      producto no tiene familia.
        $familias = $this->consulta('SELECT idFamilia, familiaNombre, familiaPadre FROM familias');
        $arbol = self::arbolFamilias((array) $familias['datos']);
        $padres = array();
        foreach ((array) $familias['datos'] as $fila) {
            $padres[(int) $fila['idFamilia']] = (int) $fila['familiaPadre'];
        }
        $suyas = $this->consulta('SELECT idFamilia FROM articulosFamilias WHERE idArticulo = ?', array((int) $idArticulo));
        $familia = self::familiaDelProducto(array_column((array) $suyas['datos'], 'idFamilia'), $arbol);
        $candidatas = array();
        while ($familia !== null) {
            $candidatas[] = $familia;
            $padre = $padres[$familia];
            $familia = isset($arbol[$padre]) ? $padre : null;
        }
        if (count($candidatas) === 0) {
            $candidatas[] = 'SINID';
        }
        $albaranes = $this->consulta(
            'SELECT id, estado, Su_numero FROM albprot WHERE idProveedor = ? AND idTienda = ? AND DATE(Fecha) = ? ORDER BY id',
            array((int) $idProveedor, (int) $idTienda, $apertura['ano'] . '-01-01')
        );
        $respuesta = null;
        foreach ($candidatas as $candidata) {
            if ($respuesta !== null) {
                continue;
            }
            foreach ((array) $albaranes['datos'] as $albaran) {
                if (preg_match('/^ID-' . $candidata . '(-P\d+)?#' . preg_quote($apertura['serie'], '/') . '$/', (string) $albaran['Su_numero']) === 1) {
                    $respuesta = array('id' => (int) $albaran['id'], 'estado' => $albaran['estado'], 'numero' => '', 'familia' => $candidata);
                }
            }
        }
        if ($respuesta === null) {
            $principal = end($candidatas);
            $respuesta = array('id' => 0, 'estado' => 'Guardado', 'numero' => 'ID-' . $principal . '#' . $apertura['serie'], 'familia' => $principal);
        } else {
            // Bloqueado, con el estado de este momento: pueden haberlo abierto para editar
            $actual = $this->consulta('SELECT estado FROM albprot WHERE id = ? FOR UPDATE', array($respuesta['id']));
            $respuesta['estado'] = $actual['datos'][0]['estado'];
        }
        return $respuesta;
    }

    private function escribirApertura($cambios, $aplicados, $apertura, $idProveedor, $texto, $idUsuario, $idTienda)
    {
        // @ Objetivo
        // Las escrituras de corregirApertura(): las líneas y los totales de cada albarán, los aplicados a «Documentado» y su
        // incidencia, resuelta con el albarán, lo que había y lo que queda.
        // @ Parametros
        //      $cambios -> los de cambiosEnLaApertura(), con su frase; el resto, los de corregirApertura().
        // @ Devolvemos
        //      array ['ok' => true], o false si falla una escritura.
        $respuesta = array('ok' => true);
        $creados = array();
        foreach ($cambios as $idArticulo => $cambio) {
            if ($respuesta === false) {
                continue;
            }
            if ($cambio['idAlbaran'] === 0) {
                // Dos productos de la misma familia van a la misma apertura nueva
                if (!isset($creados[$cambio['numero']])) {
                    $creados[$cambio['numero']] = $this->crearApertura($cambio['numero'], $apertura, $idProveedor, $idUsuario, $idTienda);
                }
                $cambio['idAlbaran'] = $creados[$cambio['numero']];
                $cambios[$idArticulo]['idAlbaran'] = $cambio['idAlbaran'];
            }
            if ($cambio['idAlbaran'] === false || !$this->cambiarLineaDeApertura($idArticulo, $cambio)) {
                $respuesta = false;
            }
        }
        foreach ($aplicados as $aplicado) {
            if ($respuesta === false) {
                continue;
            }
            $cambio = $cambios[(int) $aplicado['idArticulo']];
            $resolucion = trim((string) $aplicado['resolucion'] . "\n" . $texto);
            $estado = $this->consultaDML(
                'UPDATE stocksRegularizacion SET estado = ?, idTemporal = NULL, tipoTemporal = NULL, resolucion = ?, actualizado_en = NOW() WHERE id = ?',
                array(K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO, $resolucion, (int) $aplicado['id'])
            );
            if ($estado === false) {
                $respuesta = false;
            } elseif (!empty($aplicado['idIncidencia'])) {
                $incidencias = new ClaseIncidencia(parent::getDbo());
                $datos = json_encode(array('vista' => 'albaran', 'idReal' => (string) $cambio['idAlbaran']));
                $mensaje = 'Corregida la apertura en el albarán nº ' . $cambio['idAlbaran'] . '. ' . $cambio['frase'] . ' ' . $resolucion;
                $anotada = $incidencias->addIncidencia('mod_compras', $datos, $mensaje, '1', (int) $aplicado['idIncidencia'], false, (int) $idUsuario);
                if (isset($anotada['error'])) {
                    $respuesta = false;
                }
            }
        }
        return $respuesta;
    }

    private function crearApertura($numero, $apertura, $idProveedor, $idUsuario, $idTienda)
    {
        // @ Objetivo
        // Una apertura nueva, sin líneas y a 0, con fecha 1 de enero. No se usa el guardado de compras porque suma al stock.
        // @ Parametros
        //      $numero -> su número, como los del cierre («ID-6#A»); el resto, los de corregirApertura().
        // @ Devolvemos
        //      (int) el albarán, o false si falla.
        $escrito = $this->consultaDML(
            'INSERT INTO albprot (Su_numero, Fecha, idTienda, idUsuario, idProveedor, estado, formaPago, total_siniva, total) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0)',
            array($numero, $apertura['ano'] . '-01-01 00:00:00', (int) $idTienda, (int) $idUsuario, (int) $idProveedor, 'Guardado', '')
        );
        $respuesta = false;
        if ($escrito !== false) {
            $id = (int) $escrito['insert_id'];
            $numerado = $this->consultaDML('UPDATE albprot SET Numalbpro = ? WHERE id = ?', array($id, $id));
            if ($numerado !== false) {
                $respuesta = $id;
            }
        }
        return $respuesta;
    }

    private function cambiarLineaDeApertura($idArticulo, $cambio)
    {
        // @ Objetivo
        // Sumar a la línea del producto lo que falta o sobra —o añadirla, si es nueva— y llevar su importe a los totales del
        // albarán y a los de su IVA. Las demás líneas no se tocan.
        // @ Parametros
        //      $idArticulo -> el producto; $cambio -> el suyo, de cambiosEnLaApertura(), ya con su albarán.
        // @ Devolvemos
        //      (bool) false si falla una escritura.
        $idAlbaran = $cambio['idAlbaran'];
        if ($cambio['idLinea'] > 0) {
            $linea = $this->consultaDML('UPDATE albprolinea SET ncant = ncant + ?, nunidades = nunidades + ? WHERE id = ?', array($cambio['resto'], $cambio['resto'], $cambio['idLinea']));
        } else {
            $ultima = $this->consulta('SELECT COALESCE(MAX(nfila), 0) AS fila FROM albprolinea WHERE idalbpro = ?', array($idAlbaran));
            $detalle = mb_substr($cambio['nombre'], 0, 80, 'UTF-8') . ' APERT. ID: ' . $cambio['familia'];
            $linea = $this->consultaDML(
                'INSERT INTO albprolinea (idalbpro, Numalbpro, idArticulo, cref, ccodbar, cdetalle, ncant, nunidades, costeSiva, iva, nfila, estadoLinea, ref_prov, idpedpro)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)',
                array($idAlbaran, $idAlbaran, (int) $idArticulo, '', '', $detalle, $cambio['resto'], $cambio['resto'], $cambio['coste'], $cambio['iva'],
                    (int) $ultima['datos'][0]['fila'] + 1, 'Activo', '')
            );
        }
        $base = $cambio['resto'] * $cambio['coste'];
        $cuota = $base * $cambio['iva'] / 100;
        $totales = $this->consultaDML('UPDATE albprot SET total_siniva = total_siniva + ?, total = COALESCE(total, 0) + ? WHERE id = ?', array($base, $base + $cuota, $idAlbaran));
        $tipoIva = (int) round($cambio['iva']);
        $delIva = $this->consulta('SELECT id FROM albproIva WHERE idalbpro = ? AND iva = ? LIMIT 1', array($idAlbaran, $tipoIva));
        if (!empty($delIva['datos'])) {
            $iva = $this->consultaDML('UPDATE albproIva SET importeIva = importeIva + ?, totalbase = totalbase + ? WHERE id = ?', array($cuota, $base, (int) $delIva['datos'][0]['id']));
        } else {
            $iva = $this->consultaDML('INSERT INTO albproIva (idalbpro, Numalbpro, iva, importeIva, totalbase) VALUES (?, ?, ?, ?, ?)', array($idAlbaran, $idAlbaran, $tipoIva, $cuota, $base));
        }
        return $linea !== false && $totales !== false && $iva !== false;
    }

    private function temporalDeLaCausa($tipo, $idCausa, $dia, $lineas, $idUsuario, $idTienda)
    {
        // @ Objetivo
        // El temporal donde van las líneas: el del albarán guardado de esa causa y ese día, o el de uno nuevo.
        // Se reutiliza el temporal que ya tiene aplicados de esa causa y día. Un albarán guardado y facturado no se
        // toca: se crea otro del mismo día.
        // @ Parametros
        //      $tipo -> TEMPORAL_*; $idCausa -> el proveedor o el cliente; $dia -> la fecha del conteo;
        //      $lineas -> las líneas que se añaden; $idUsuario y $idTienda -> quien documenta y su tienda.
        // @ Devolvemos
        //      el id del temporal, o false si falla.
        $compras = $tipo === self::TEMPORAL_COMPRAS;
        $temporales = $compras ? 'albproltemporales' : 'albcliltemporales';
        $columnaCausa = $compras ? 'idProveedor' : 'idCliente';
        $columnaNumero = $compras ? 'Numalbpro' : 'Numalbcli';
        // El temporal que ya está abierto para esa causa y día con líneas de conteo: el primero
        $abierto = $this->consulta(
            'SELECT t.id, t.Productos FROM ' . $temporales . ' t WHERE t.' . $columnaCausa . ' = ? AND DATE(t.Fecha) = ? ORDER BY t.id',
            array((int) $idCausa, $dia)
        );
        $elegido = null;
        $fallo = false;
        foreach ((array) $abierto['datos'] as $temporal) {
            foreach ((array) json_decode((string) $temporal['Productos'], true) as $linea) {
                if ($elegido === null && !empty($linea['deConteo'])) {
                    $elegido = $temporal;
                }
            }
        }
        // Si no, el albarán guardado de ese día, con su temporal si ya lo abrieron. Como al modificarlo desde su pantalla:
        // primero, que no esté facturado (solo se busca el «Guardado»); después, pasarlo a «Sin guardar», y al final, su
        // temporal. Si no, la pantalla del albarán avisa de que el temporal y su albarán no cuadran.
        if ($elegido === null) {
            if ($compras) {
                $guardado = $this->consulta('SELECT id FROM albprot WHERE idProveedor = ? AND DATE(Fecha) = ? AND estado = ? ORDER BY id LIMIT 1 FOR UPDATE', array((int) $idCausa, $dia, 'Guardado'));
            } else {
                $guardado = $this->consulta('SELECT id FROM albclit WHERE idCliente = ? AND DATE(Fecha) = ? AND estado = ? ORDER BY id LIMIT 1 FOR UPDATE', array((int) $idCausa, $dia, 'Guardado'));
            }
            if (!empty($guardado['datos'])) {
                $idAlbaran = (int) $guardado['datos'][0]['id'];
                // Compras escribe «Sin Guardar» y ventas «Sin guardar»: cada pantalla compara con el suyo
                if ($compras) {
                    $sinGuardar = $this->consultaDML('UPDATE albprot SET estado = ? WHERE id = ?', array('Sin Guardar', $idAlbaran));
                } else {
                    $sinGuardar = $this->consultaDML('UPDATE albclit SET estado = ? WHERE id = ?', array('Sin guardar', $idAlbaran));
                }
                if ($sinGuardar === false) {
                    $fallo = true;
                } else {
                    $existente = $this->consulta('SELECT id, Productos FROM ' . $temporales . ' WHERE ' . $columnaNumero . ' = ? LIMIT 1', array($idAlbaran));
                    if (!empty($existente['datos'])) {
                        $elegido = $existente['datos'][0];
                    } else {
                        $propias = $this->lineasDeUnAlbaran($tipo, $idAlbaran);
                        $nuevo = $this->crearTemporal($tipo, $idCausa, $dia, $propias, $idUsuario, $idTienda, $idAlbaran);
                        if ($nuevo === false) {
                            $fallo = true;
                        } else {
                            $elegido = array('id' => $nuevo, 'Productos' => json_encode($propias));
                        }
                    }
                }
            }
        }
        $respuesta = false;
        if (!$fallo && $elegido === null) {
            $respuesta = $this->crearTemporal($tipo, $idCausa, $dia, $lineas, $idUsuario, $idTienda, 0);
        } elseif (!$fallo) {
            $todas = array_merge((array) json_decode((string) $elegido['Productos'], true), $lineas);
            $escrito = $this->consultaDML('UPDATE ' . $temporales . ' SET Productos = ? WHERE id = ?', array(json_encode($this->numerarLineas($todas)), (int) $elegido['id']));
            if ($escrito !== false) {
                $respuesta = (int) $elegido['id'];
            }
        }
        return $respuesta;
    }

    private function lineasDeUnAlbaran($tipo, $idAlbaran)
    {
        // @ Objetivo
        // Las líneas activas de un albarán guardado, con la forma que tienen en su temporal.
        // @ Parametros
        //      $tipo -> TEMPORAL_*; $idAlbaran -> el albarán guardado.
        // @ Devolvemos
        //      (array) las líneas.
        if ($tipo === self::TEMPORAL_COMPRAS) {
            $filas = $this->consulta('SELECT * FROM albprolinea WHERE idalbpro = ? AND estadoLinea = ? ORDER BY nfila', array((int) $idAlbaran, 'Activo'));
        } else {
            $filas = $this->consulta('SELECT * FROM albclilinea WHERE idalbcli = ? AND estadoLinea = ? ORDER BY nfila', array((int) $idAlbaran, 'Activo'));
        }
        $lineas = array();
        foreach ((array) $filas['datos'] as $fila) {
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
        // @ Parametros
        //      $lineas -> las líneas del temporal.
        // @ Devolvemos
        //      (array) las mismas líneas, con su número de fila.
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
        // @ Parametros
        //      Los de temporalDeLaCausa(); $idAlbaran -> el albarán guardado que se modifica, o 0.
        // @ Devolvemos
        //      (int) el temporal, o false si falla.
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

    public function productosConAplicadosAbiertos($productos, $idTienda)
    {
        // @ Objetivo
        // Al guardar un albarán de compras o de ventas: los productos que tienen un aplicado abierto, para avisar de
        // que se anule a la vez; entre que se guarda el documento y se anula el aplicado, la diferencia cuenta dos veces.
        // @ Parametros
        //      $idTienda -> la tienda del albarán.
        //      $productos -> las líneas del albarán, ya decodificadas (arrays u objetos).
        // @ Devolvemos
        //      (string) Los nombres de esos productos separados por comas, o vacío si no hay ninguno.
        $nombres = '';
        $ids = array();
        foreach ((array) $productos as $linea) {
            $linea = (array) $linea;
            $activa = 'Activo';
            if (isset($linea['estado'])) {
                $activa = $linea['estado'];
            } elseif (isset($linea['estadoLinea'])) {
                $activa = $linea['estadoLinea'];
            }
            if (isset($linea['idArticulo']) && strtolower($activa) === 'activo') {
                $ids[(int) $linea['idArticulo']] = true;
            }
        }
        if (count($ids) > 0) {
            $parametros = array_keys($ids);
            $parametros[] = (int) $idTienda;
            $parametros[] = K_STOCKREGULARIZACION_ESTADO_ACTIVO;
            $filas = $this->consulta(
                'SELECT DISTINCT a.articulo_name FROM stocksRegularizacion r JOIN articulos a ON a.idArticulo = r.idArticulo'
                . ' WHERE r.idArticulo IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND r.idTienda = ? AND r.estado = ?'
                . ' AND r.idstocksRegularizaciont IS NULL ORDER BY a.articulo_name',
                $parametros
            );
            if (!empty($filas['datos'])) {
                $nombres = implode(', ', array_column($filas['datos'], 'articulo_name'));
            }
        }
        return $nombres;
    }

    public function hayAplicadosEnTemporal($tipo, $idTemporal)
    {
        // @ Objetivo
        // Si el temporal lleva líneas de aplicados de conteo: entonces su guardado es todo o nada.
        // @ Parametros
        //      $tipo -> TEMPORAL_*; $idTemporal -> el temporal.
        // @ Devolvemos
        //      (bool) true si los lleva.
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
        // @ Parametros
        //      $tipo -> TEMPORAL_*; $idTemporal -> el temporal que se guarda; $idAlbaran -> el albarán guardado;
        //      $idUsuario -> quien lo guarda.
        // @ Devolvemos
        //      true, o false si algo falla y hay que deshacer el guardado.
        $filas = $this->consulta(
            'SELECT * FROM stocksRegularizacion WHERE idTemporal = ? AND tipoTemporal = ? AND estado = ? AND idstocksRegularizaciont IS NULL FOR UPDATE',
            array((int) $idTemporal, $tipo, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        $respuesta = true;
        foreach ((array) $filas['datos'] as $aplicado) {
            if ($respuesta === false) {
                continue;
            }
            if (!$this->enTemporal($aplicado['idTemporal'], $tipo, $aplicado['idArticulo'])) {
                // Quitaron su línea del temporal: sigue abierto, sin marca
                $suelto = $this->consultaDML('UPDATE stocksRegularizacion SET idTemporal = NULL, tipoTemporal = NULL WHERE id = ?', array((int) $aplicado['id']));
                if ($suelto === false) {
                    $respuesta = false;
                }
            } else {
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
                    $respuesta = false;
                } elseif (!empty($aplicado['idIncidencia'])) {
                    $incidencias = new ClaseIncidencia(parent::getDbo());
                    $origen = $tipo === self::TEMPORAL_COMPRAS ? 'mod_compras' : 'mod_ventas';
                    $vista = 'albaran';
                    $datos = json_encode(array('vista' => $vista, 'idReal' => (string) (int) $idAlbaran));
                    $texto = 'Documentado en el albarán nº ' . (int) $idAlbaran . ': ' . trim((string) $aplicado['resolucion']);
                    $anotada = $incidencias->addIncidencia($origen, $datos, $texto, '1', (int) $aplicado['idIncidencia'], false, (int) $idUsuario);
                    if (isset($anotada['error'])) {
                        $respuesta = false;
                    }
                }
            }
        }
        return $respuesta;
    }

    public function crear($idTienda, $idUsuario, $idsProductos, $vacia = false, $tipo = 'A mano', $porQue = array(), $responsable = 0)
    {
        // @ Objetivo
        // Crear una hoja en creación, con cada producto una vez y sin contar. Vacía, como un albarán nuevo, si
        // se pide así: los productos se añaden después. Desde un informe, con su tipo y el porqué de cada
        // producto ($porQue, por su identificador). La incidencia de la hoja queda sin asignar o, con $responsable, a su
        // nombre; quien llama ya ha comprobado que puede contar.
        // @ Parametros
        //      $idTienda y $idUsuario -> la tienda y quien crea la hoja; $idsProductos -> los productos; $vacia -> sin productos;
        //      $tipo -> el tipo de la hoja; $porQue -> idArticulo => por qué; $responsable -> el de su incidencia, o 0.
        // @ Devolvemos
        //      array ['ok' => true, 'id' => ..] o ['ok' => false, 'motivo' => ..].
        $ids = $this->identificadores($idsProductos);
        if (count($ids) === 0 && !$vacia) {
            $respuesta = $this->rechazo('No hay productos seleccionados para la hoja de conteo.');
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirCrear($idTienda, $idUsuario, $ids, $tipo, $porQue, $responsable);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirCrear($idTienda, $idUsuario, $ids, $tipo, $porQue, $responsable)
    {
        // @ Objetivo
        // Las escrituras de crear(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de crear(), ya comprobados: $ids los productos.
        // @ Devolvemos
        //      array ['ok' => true, 'id' => ..], o false si falla.
        $hoja = $this->consultaDML(
            'INSERT INTO stocksRegularizaciont (Fecha, idTienda, idUsuario, tipoConteo, estado) VALUES (NOW(), ?, ?, ?, ?)',
            array((int) $idTienda, (int) $idUsuario, $tipo, self::HOJA_EN_CREACION)
        );
        $respuesta = false;
        if ($hoja !== false) {
            $fallo = false;
            foreach ($ids as $idArticulo) {
                if ($fallo) {
                    continue;
                }
                // El porqué, recortado a su columna; sin él, vacío.
                $motivo = null;
                if (isset($porQue[$idArticulo])) {
                    $motivo = mb_substr(trim((string) $porQue[$idArticulo]), 0, 60);
                }
                $linea = $this->consultaDML(
                    'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, stockOperacion, estado, porQue) VALUES (?, ?, ?, ?, ?, ?)',
                    array($hoja['insert_id'], $idArticulo, (int) $idTienda, K_STOCKARTICULO_SUMA, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR, $motivo)
                );
                if ($linea === false) {
                    $fallo = true;
                }
            }
            if (!$fallo) {
                // Su incidencia: contar la hoja, sin asignar o a quien se haya elegido, con la hoja como documento
                $incidencia = $this->abrirIncidencia('Contar la hoja nº ' . $hoja['insert_id'], 'hoja', $hoja['insert_id'], (int) $responsable, $idUsuario);
                if ($incidencia !== false) {
                    $guardada = $this->consultaDML('UPDATE stocksRegularizaciont SET idIncidencia = ? WHERE id = ?', array($incidencia, $hoja['insert_id']));
                    if ($guardada !== false) {
                        $respuesta = array('ok' => true, 'id' => $hoja['insert_id']);
                    }
                }
            }
        }
        return $respuesta;
    }

    public function anadir($id, $idsProductos, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Añadir productos a una hoja en creación: los que no están ya, cada uno una vez, sin contar.
        // @ Parametros
        //      $id -> la hoja; $idsProductos -> los productos; $idTienda y $idUsuario -> la tienda y quien los añade.
        // @ Devolvemos
        //      array ['ok' => true, 'anadidos' => n] o ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            $respuesta = $this->rechazo('Solo se añaden productos a una hoja en creación.');
        } else {
            $yaEstan = $this->identificadores(array_column($this->leerProductos($id), 'idArticulo'));
            $nuevos = array();
            foreach ($this->identificadores($idsProductos) as $idArticulo) {
                if (!in_array($idArticulo, $yaEstan, true)) {
                    $nuevos[] = $idArticulo;
                }
            }
            $respuesta = array('ok' => true, 'anadidos' => 0);
            if (count($nuevos) > 0) {
                $transaccion = $this->empezarTransaccion();
                $detalle = '';
                try {
                    $trabajo = $this->escribirAnadir($id, $nuevos, $idTienda, $idUsuario);
                } catch (Throwable $e) {
                    $trabajo = false;
                    $detalle = $e->getMessage();
                }
                $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
            }
        }
        return $respuesta;
    }

    private function escribirAnadir($id, $nuevos, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de anadir(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de anadir(): $nuevos, los que no estaban.
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        $respuesta = $this->rechazo('Solo se añaden productos a una hoja en creación.');
        if ($this->hojaSigueEn($id, array(self::HOJA_EN_CREACION))) {
            $fallo = false;
            foreach ($nuevos as $idArticulo) {
                if ($fallo) {
                    continue;
                }
                $linea = $this->consultaDML(
                    'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, stockOperacion, estado) VALUES (?, ?, ?, ?, ?)',
                    array((int) $id, $idArticulo, (int) $idTienda, K_STOCKARTICULO_SUMA, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
                );
                if ($linea === false) {
                    $fallo = true;
                }
            }
            $respuesta = false;
            if (!$fallo) {
                $apuntada = $this->modificada($id, $idUsuario);
                if ($apuntada !== false) {
                    $respuesta = array('ok' => true, 'anadidos' => count($nuevos));
                }
            }
        }
        return $respuesta;
    }

    public function quitar($id, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Quitar un producto de una hoja en creación: queda borrado, la fila no se borra.
        // @ Parametros
        //      $id -> la hoja; $idLinea -> el producto en la hoja; $idUsuario -> quien lo quita.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            $respuesta = $this->rechazo('Solo se quitan productos de una hoja en creación.');
        } elseif ($this->reservadaPorOtro($idLinea, $idUsuario)) {
            $respuesta = $this->rechazo('Otra persona está contando ese producto.');
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirQuitar($id, $idLinea, $idUsuario);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirQuitar($id, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de quitar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de quitar().
        // @ Devolvemos
        //      array ['ok' => true], o false si falla.
        $linea = $this->consultaDML(
            'UPDATE stocksRegularizacion SET estado = ?, actualizado_en = NOW() WHERE id = ? AND idstocksRegularizaciont = ?',
            array(K_STOCKREGULARIZACION_ESTADO_BORRADO, (int) $idLinea, (int) $id)
        );
        $respuesta = false;
        if ($linea !== false && $linea['affected_rows'] === 1) {
            $apuntada = $this->modificada($id, $idUsuario);
            if ($apuntada !== false) {
                $respuesta = array('ok' => true);
            }
        }
        return $respuesta;
    }

    public function empezar($id, $idTienda, $idUsuario, $desde = '')
    {
        // @ Objetivo
        // Empezar el conteo: guardar la hora y el stock que tiene el programa de cada producto en
        // este momento, y pasar la hoja a conteo. Lo llaman «Iniciar conteo» de la hoja ($desde 'hoja') e imprimir
        // una hoja en creación desde la lista, y su incidencia lo anota.
        // @ Parametros
        //      $id -> la hoja; $idTienda y $idUsuario -> la tienda y quien empieza; $desde -> 'hoja', o '' al imprimir.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            $respuesta = $this->rechazo('Solo se empieza a contar una hoja en creación.');
        } elseif (count($this->leerProductos($id)) === 0) {
            $respuesta = $this->rechazo('La hoja no tiene productos que contar.');
        } else {
            $paso = $desde === 'hoja' ? 'Conteo iniciado desde la hoja.' : 'Conteo empezado al imprimir la hoja.';
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirEmpezar($id, $idTienda, $idUsuario, $hoja, $paso);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirEmpezar($id, $idTienda, $idUsuario, $hoja, $paso)
    {
        // @ Objetivo
        // Las escrituras de empezar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de empezar(); $hoja la fila leída y $paso el texto para su incidencia.
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        $respuesta = $this->rechazo('Solo se empieza a contar una hoja en creación.');
        if ($this->hojaSigueEn($id, array(self::HOJA_EN_CREACION))) {
            $estado = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                array(self::HOJA_EN_CONTEO, (int) $idUsuario, (int) $id)
            );
            $respuesta = false;
            if ($estado !== false) {
                $tomado = $this->tomarInicio($id, $idTienda);
                if ($tomado) {
                    $anotado = $this->anotarEnLaIncidenciaDeLaHoja($hoja, $paso, $idUsuario);
                    if ($anotado) {
                        $respuesta = array('ok' => true);
                    }
                }
            }
        }
        return $respuesta;
    }

    public function reimprimir($id, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Al imprimir una hoja en conteo sin nada contado, volver a tomar la hora de inicio y el stock de cada producto:
        // el papel nuevo se cuenta desde ahora. Con algo contado no se toca: la hora de inicio vigila los movimientos de
        // lo ya contado (aplicable()).
        // @ Parametros
        //      $id -> la hoja; $idTienda y $idUsuario -> la tienda y quien imprime.
        // @ Devolvemos
        //      array ['ok' => true, 'tomado' => bool] o ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CONTEO) {
            $respuesta = $this->rechazo('Solo se vuelve a tomar el inicio de una hoja en conteo.');
        } else {
            $hayContado = false;
            foreach ($this->leerProductos($id) as $producto) {
                if ($producto['stockFinal'] !== null) {
                    $hayContado = true;
                }
            }
            $respuesta = array('ok' => true, 'tomado' => false);
            if (!$hayContado) {
                $transaccion = $this->empezarTransaccion();
                $detalle = '';
                try {
                    $trabajo = $this->escribirReimprimir($id, $idTienda, $idUsuario, $hoja);
                } catch (Throwable $e) {
                    $trabajo = false;
                    $detalle = $e->getMessage();
                }
                $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
            }
        }
        return $respuesta;
    }

    private function escribirReimprimir($id, $idTienda, $idUsuario, $hoja)
    {
        // @ Objetivo
        // Las escrituras de reimprimir(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de reimprimir(); $hoja, la fila leída.
        // @ Devolvemos
        //      array ['ok' => true, 'tomado' => true], o false si falla.
        $respuesta = false;
        $tomado = $this->tomarInicio($id, $idTienda);
        if ($tomado) {
            $anotado = $this->anotarEnLaIncidenciaDeLaHoja($hoja, 'Hoja impresa de nuevo: hora y stock de inicio tomados otra vez.', $idUsuario);
            if ($anotado) {
                $respuesta = array('ok' => true, 'tomado' => true);
            }
        }
        return $respuesta;
    }

    private function tomarInicio($id, $idTienda)
    {
        // @ Objetivo
        // Guardar como inicio del conteo la hora de ahora y el stock que tiene el programa de cada producto sin contar.
        // @ Parametros
        //      $id -> la hoja; $idTienda -> su tienda.
        // @ Devolvemos
        //      (bool) false si falla una escritura.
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
        //      $id -> la hoja; $idUsuario -> quien guarda.
        //      $fechaFinal -> string 'AAAA-MM-DD HH:MM', o vacía.
        //      $contados -> array [idLinea => valor tecleado].
        // @ Devolvemos
        //      array ['ok' => true], con 'reservadas' (las líneas que no guardó porque otra persona las cuenta), o un rechazo.
        $hoja = $this->leerHoja($id);
        $fin = null;
        $fecha = null;
        if (trim((string) $fechaFinal) !== '') {
            $fecha = DateTime::createFromFormat('Y-m-d H:i', trim((string) $fechaFinal));
            if ($fecha !== false) {
                $fin = $fecha->format('Y-m-d H:i:00');
            }
        }
        $valores = array();
        $valido = true;
        foreach ((array) $contados as $idLinea => $valor) {
            $valor = str_replace(',', '.', trim((string) $valor));
            if ($valor === '') {
                $valores[(int) $idLinea] = null;
            } elseif (is_numeric($valor) && (float) $valor >= 0) {
                $valores[(int) $idLinea] = (float) $valor;
            } else {
                $valido = false;
            }
        }
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CONTEO) {
            $respuesta = $this->rechazo('Solo se guarda lo contado de una hoja en conteo.');
        } elseif ($fecha === false) {
            $respuesta = $this->rechazo('La hora de fin del conteo no es una fecha y hora válida.');
        } elseif (!$valido) {
            $respuesta = $this->rechazo('Lo contado tiene que ser un número, cero o más.');
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirGuardar($id, $fin, $valores, $idUsuario, (int) $hoja['idTienda']);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirGuardar($id, $fin, $valores, $idUsuario, $idTiendaHoja)
    {
        // @ Objetivo
        // Las escrituras de guardar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de guardar(), ya comprobados: $fin la hora de fin, $valores idLinea => cantidad y $idTiendaHoja la tienda de la hoja.
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        $respuesta = $this->rechazo('Solo se guarda lo contado de una hoja en conteo.');
        if ($this->hojaSigueEn($id, array(self::HOJA_EN_CONTEO))) {
            // El ayudante de la base envía un null como texto vacío: el vacío va escrito en la sentencia.
            $reservadas = array();
            $fallo = false;
            foreach ($valores as $idLinea => $valor) {
                if ($fallo) {
                    continue;
                }
                // Un producto que otra persona está contando desde el móvil no se pisa: se dice cuál. Si la línea no tiene el
                // stock del inicio (la hoja se empezó con tarjetas), toma el de este momento.
                if ($this->reservadaPorOtro($idLinea, $idUsuario)) {
                    $reservadas[] = (int) $idLinea;
                }
                $parametros = array($idLinea, (int) $id, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR, (int) $idUsuario, $this->minutosDeReserva());
                $stockFinal = 'stockFinal = NULL';
                if ($valor !== null) {
                    // Lo contado con tarjeta y cambiado aquí deja de ser de tarjeta: sin su hora, al aplicar se mira toda
                    // la hoja. Va antes que stockFinal, que aún tiene lo de la tarjeta.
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
                    $fallo = true;
                }
            }
            $respuesta = false;
            if (!$fallo) {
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
                if ($hoja !== false) {
                    $respuesta = array('ok' => true);
                    if (count($reservadas) > 0) {
                        $respuesta['reservadas'] = $reservadas;
                    }
                }
            }
        }
        return $respuesta;
    }

    public function terminar($id, $idUsuario)
    {
        // @ Objetivo
        // Dar la hoja por terminada: la diferencia de cada producto contado con el stock guardado al
        // empezar, quién y la hora de fin. La hoja queda contada y ya no se edita.
        // @ Parametros
        //      $id -> la hoja; $idUsuario -> quien la termina.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($id);
        // Con la hora de la base, la misma que escribe la de inicio: la de PHP puede ir en otra zona.
        $ahora = $this->consulta('SELECT NOW() AS ahora');
        $productos = $this->leerProductos($id);
        $contados = 0;
        foreach ($productos as $producto) {
            if ($producto['stockFinal'] !== null) {
                $contados++;
            }
        }
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CONTEO) {
            $respuesta = $this->rechazo('Solo se da por terminada una hoja en conteo.');
        } elseif (empty($hoja['fechaFinal'])) {
            $respuesta = $this->rechazo('Falta la hora en que acabó el conteo.');
        } elseif (substr($hoja['fechaFinal'], 0, 16) < substr($hoja['fechaInicio'], 0, 16)) {
            // La hora de fin se da al minuto y la de inicio lleva segundos: se comparan al minuto
            $respuesta = $this->rechazo('La hora de fin del conteo es anterior a la de inicio.');
        } elseif ($hoja['fechaFinal'] > $ahora['datos'][0]['ahora']) {
            $respuesta = $this->rechazo('La hora de fin del conteo es posterior a este momento.');
        } elseif ($contados === 0) {
            $respuesta = $this->rechazo('No hay ningún producto contado. Una hoja sin datos se anula.');
        } else {
            $resultado = $this->resultadoDelConteo($productos);
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirTerminar($id, $idUsuario, $hoja, $resultado);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirTerminar($id, $idUsuario, $hoja, $resultado)
    {
        // @ Objetivo
        // Las escrituras de terminar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de terminar(); $hoja la fila leída y $resultado el texto para su incidencia.
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        $respuesta = $this->rechazo('Solo se da por terminada una hoja en conteo.');
        if ($this->hojaSigueEn($id, array(self::HOJA_EN_CONTEO))) {
            $lineas = $this->consultaDML(
                'UPDATE stocksRegularizacion SET stockModif = stockFinal - stockActual, fechaRegularizacion = IFNULL(fechaConteo, ?), idUsuario = ?, estado = ?, actualizado_en = NOW()'
                . ' WHERE idstocksRegularizaciont = ? AND estado = ? AND stockFinal IS NOT NULL',
                array($hoja['fechaFinal'], (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_CONTADO, (int) $id, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
            );
            $estado = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                array(self::HOJA_CONTADA, (int) $idUsuario, (int) $id)
            );
            $respuesta = false;
            if ($lineas !== false && $estado !== false
                && $this->resolverIncidenciaDeLaHoja($hoja, 'La hoja se dio por terminada: ' . $resultado . '.', $idUsuario)) {
                $respuesta = array('ok' => true);
            }
        }
        return $respuesta;
    }

    private function resultadoDelConteo($productos)
    {
        // @ Objetivo
        // El resultado de la hoja para su incidencia, con las cuentas del «Resumen» de la pantalla: productos, contados,
        // cuántos con diferencia y lo que falta y sobra.
        // @ Parametros
        //      $productos -> los productos de la hoja.
        // @ Devolvemos
        //      (string) el texto.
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
        $productosTexto = ' productos, ';
        if ($total === 1) {
            $productosTexto = ' producto, ';
        }
        $contadosTexto = ' contados, ';
        if ($contados === 1) {
            $contadosTexto = ' contado, ';
        }
        $texto = $total . $productosTexto . $contados . $contadosTexto;
        if ($conDiferencia === 0) {
            $texto .= 'ninguno con diferencia';
        } else {
            $partes = array();
            if ($faltan >= 0.0005) {
                $partes[] = 'faltan ' . self::cantidad($faltan);
            }
            if ($sobran >= 0.0005) {
                $partes[] = 'sobran ' . self::cantidad($sobran);
            }
            $texto .= $conDiferencia . ' con diferencia (' . implode(', ', $partes) . ')';
        }
        return $texto;
    }

    public function aplicadosAbiertos($idArticulo, $idTienda, $bloquear = false)
    {
        // @ Objetivo
        // Los aplicados abiertos de un producto en una tienda: las regularizaciones activas sin hoja, que
        // corrigieron el stock y todavía no se han resuelto. También los ajustes de antes, sin motivo.
        // Con $bloquear, las filas quedan bloqueadas hasta el final de la transacción de quien llama.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda; $bloquear -> si se bloquean las filas.
        // @ Devolvemos
        //      (array) las filas, la más antigua primero; fecha, la del conteo o, sin él, la del aplicado.
        $bloqueo = '';
        if ($bloquear) {
            $bloqueo = ' FOR UPDATE';
        }
        $filas = $this->consulta(
            'SELECT id, fechaRegularizacion, stockModif - anulado AS stockModif, origen, idConteo, IFNULL((SELECT h.fechaFinal FROM stocksRegularizacion c'
            . ' JOIN stocksRegularizaciont h ON h.id = c.idstocksRegularizaciont WHERE c.id = stocksRegularizacion.idConteo), fechaRegularizacion) AS fecha'
            . ' FROM stocksRegularizacion'
            . ' WHERE idArticulo = ? AND idTienda = ? AND estado = ? AND idstocksRegularizaciont IS NULL ORDER BY fechaRegularizacion' . $bloqueo,
            array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        $respuesta = array();
        if (!empty($filas['datos'])) {
            $respuesta = $filas['datos'];
        }
        return $respuesta;
    }

    public function sumaAplicadosAbiertos($idArticulo, $idTienda)
    {
        // @ Objetivo
        // Lo que suman los aplicados abiertos de un producto en una tienda: la regeneración del stock lo añade a
        // lo que dan los documentos, para no perderlos.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda.
        // @ Devolvemos
        //      (float) la suma; 0 sin aplicados.
        $filas = $this->consulta(
            'SELECT COALESCE(SUM(stockModif - anulado), 0) AS suma FROM stocksRegularizacion'
            . ' WHERE idArticulo = ? AND idTienda = ? AND estado = ? AND idstocksRegularizaciont IS NULL',
            array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        $respuesta = 0.0;
        if (!empty($filas['datos'])) {
            $respuesta = (float) $filas['datos'][0]['suma'];
        }
        return $respuesta;
    }

    public function aplicar($idLinea, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Aplicar al stock un producto contado de una hoja contada: se suma la diferencia del conteo —contado
        // menos el stock al empezar— al stock de hoy, y queda un aplicado abierto con su motivo y su conteo.
        // Un producto tiene como mucho un aplicado abierto, y un conteo se aplica una vez.
        // @ Parametros
        //      $idLinea -> el producto contado; $origen -> el motivo del aplicado; $idTienda y $idUsuario -> la tienda y quien aplica.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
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
        // @ Parametros
        //      Los de aplicar().
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        $this->ponerAlDia('r.id', $idLinea);
        $comprobado = $this->aplicable($idLinea, $origen, $idTienda);
        $respuesta = false;
        if (isset($comprobado['motivo'])) {
            $respuesta = $this->rechazo($comprobado['motivo']);
        } else {
            $escrito = $this->escribirAplicado($comprobado, $origen, $idTienda, $idUsuario);
            if ($escrito) {
                $respuesta = array('ok' => true);
            }
        }
        return $respuesta;
    }

    public function aplicarHoja($id, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Aplicar de una vez los productos de una hoja contada: cada uno como un aplicado propio, como si se
        // aplicaran uno a uno. Los que no se pueden —sin diferencia, ya aplicados o con un aplicado abierto— se
        // saltan, y se dice cuántos y por qué: cada motivo, con los productos a los que les pasa.
        // @ Parametros
        //      $id -> la hoja; $origen -> el motivo de los aplicados; $idTienda y $idUsuario -> la tienda y quien aplica.
        // @ Devolvemos
        //      array ['ok' => true, 'aplicados', 'saltados', 'saltadosPorMotivo'] o un rechazo.
        $hoja = $this->leerHoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_CONTADA) {
            $respuesta = $this->rechazo('Solo se aplica una hoja contada.');
        } elseif (!in_array($origen, self::ORIGENES_APLICADO, true)) {
            $respuesta = $this->rechazo('Falta el motivo del aplicado.');
        } else {
            $productos = $this->leerProductos($id);
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $this->ponerAlDia('r.idstocksRegularizaciont', $id);
                $trabajo = $this->escribirAplicarHoja($productos, $origen, $idTienda, $idUsuario);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirAplicarHoja($productos, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de aplicarHoja(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de aplicarHoja(); $productos, los de la hoja.
        // @ Devolvemos
        //      array ['ok' => true, 'aplicados', 'saltados', 'saltadosPorMotivo'], o false si falla.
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
        $respuesta = array('ok' => true, 'aplicados' => count($aplicables), 'saltados' => $saltados, 'saltadosPorMotivo' => $saltadosPorMotivo);
        foreach ($aplicables as $comprobado) {
            if ($respuesta === false) {
                continue;
            }
            $escrito = $this->escribirAplicado($comprobado, $origen, $idTienda, $idUsuario);
            if (!$escrito) {
                $respuesta = false;
            }
        }
        return $respuesta;
    }

    public function regularizarDesdeFicha($idArticulo, $stockReal, $idTienda, $idUsuario, $aplicar)
    {
        // @ Objetivo
        // El modal de regularizar de la ficha: registra siempre el conteo, como una hoja de un producto ya
        // contada —el stock de hoy y lo tecleado—; y, si se pide aplicar —quien tiene el permiso de regularizar—,
        // lo aplica, como Directo. Sin sesión no se registra nada.
        // @ Parametros
        //      $idArticulo -> el producto; $stockReal -> lo tecleado; $idTienda y $idUsuario -> la tienda y quien regulariza;
        //      $aplicar -> si se aplica.
        // @ Devolvemos
        //      array ['ok' => true, 'idHoja', 'idLinea', 'aplicado' => bool] (con 'motivo' si no se aplicó) o un rechazo.
        if ((int) $idUsuario <= 0) {
            $respuesta = $this->rechazo('Sin sesión no se regulariza.');
        } elseif (!is_numeric($stockReal)) {
            $respuesta = $this->rechazo('El stock real tiene que ser un número.');
        } else {
            $stocks = $this->consulta('SELECT stockOn FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?', array((int) $idArticulo, (int) $idTienda));
            $stockHoy = 0.0;
            if (!empty($stocks['datos'])) {
                $stockHoy = (float) $stocks['datos'][0]['stockOn'];
            }
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirRegularizarDesdeFicha($idArticulo, $stockReal, $idTienda, $idUsuario, $stockHoy);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
            if (empty($respuesta['ok']) || !$aplicar) {
                $respuesta += array('aplicado' => false);
            } else {
                $aplicado = $this->aplicar($respuesta['idLinea'], 'Directo', $idTienda, $idUsuario);
                $respuesta['aplicado'] = !empty($aplicado['ok']);
                if (empty($aplicado['ok'])) {
                    $respuesta['motivo'] = $aplicado['motivo'];
                }
            }
        }
        return $respuesta;
    }

    private function escribirRegularizarDesdeFicha($idArticulo, $stockReal, $idTienda, $idUsuario, $stockHoy)
    {
        // @ Objetivo
        // Las escrituras de regularizarDesdeFicha(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de regularizarDesdeFicha(); $stockHoy, el stock del programa.
        // @ Devolvemos
        //      array ['ok' => true, 'idHoja', 'idLinea'], o false si falla.
        $hoja = $this->consultaDML(
            'INSERT INTO stocksRegularizaciont (Fecha, idTienda, idUsuario, tipoConteo, estado, fechaInicio, fechaFinal) VALUES (NOW(), ?, ?, ?, ?, NOW(), NOW())',
            array((int) $idTienda, (int) $idUsuario, 'Ficha', self::HOJA_CONTADA)
        );
        $respuesta = false;
        if ($hoja !== false) {
            $linea = $this->consultaDML(
                'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, fechaRegularizacion, stockActual, stockFinal, stockModif, stockOperacion, idUsuario, estado)'
                . ' VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?)',
                array($hoja['insert_id'], (int) $idArticulo, (int) $idTienda, $stockHoy, (float) $stockReal, (float) $stockReal - $stockHoy,
                    K_STOCKARTICULO_SUMA, (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_CONTADO)
            );
            if ($linea !== false) {
                $respuesta = array('ok' => true, 'idHoja' => $hoja['insert_id'], 'idLinea' => $linea['insert_id']);
            }
        }
        return $respuesta;
    }

    public function ponerAlDiaHoja($id, $idUsuario)
    {
        // @ Objetivo
        // Al abrir una hoja contada: poner al día los aplicados abiertos de sus productos y, después, sus conteos sin
        // aplicar, que se comparan con el stock que dejan los primeros. Con los movimientos como están ahora.
        // @ Parametros
        //      $id -> la hoja; $idUsuario -> quien la abre.
        // @ Devolvemos
        //      array vacío, o el aviso en ['error'] si no se pudo: si falla un aplicado, los conteos quedan como estaban.
        $terminado = array('ok' => false);
        try {
            $terminado = $this->ponerAlDiaAplicados($this->aplicadosDeSusProductos($id), $idUsuario);
        } catch (Throwable $e) {
            error_log('ClaseHojasConteo: no se pudieron leer los aplicados de la hoja: ' . $e->getMessage());
        }
        if ($terminado['ok']) {
            $terminado = $this->ponerAlDiaConteos('r.idstocksRegularizaciont', $id);
        }
        $respuesta = array();
        if (!$terminado['ok']) {
            $respuesta['error'] = $this->montarAdvertencia('danger', 'No se pudo poner al día el stock de esta hoja: avisa al administrador.', 'OK');
        }
        return $respuesta;
    }

    public function ponerAlDiaLista($filtro, $filtroParams, $pagina, $porPagina, $idHoja, $idAplicado, $idUsuario)
    {
        // @ Objetivo
        // Al entrar en la lista de aplicados: poner al día los de la página. Si alguno se anula, suben otros, que también se
        // ponen al día. Cada producto, en su transacción; si uno falla, se sigue.
        // @ Parametros
        //      $filtro, $filtroParams, $idHoja y $idAplicado -> los de aplicadosDeLaLista().
        //      $pagina y $porPagina -> la página pedida y cuántos lleva; $idUsuario -> quien entra.
        // @ Devolvemos
        //      array ['pagina' => la pedida, o la última que haya, 'anulados' => las filas de los que se han anulado].
        //      Con el aviso en ['error'] si alguno no se pudo.
        $anulados = array();
        $mirados = array();
        $falla = false;
        $seguir = true;
        while ($seguir) {
            $seguir = false;
            $cuantos = $this->contarAplicadosDeLaLista($filtro, $filtroParams, $idHoja, $idAplicado);
            if (isset($cuantos['error'])) {
                $cuantos = 0;
                $falla = true;
            }
            $pagina = max(1, min((int) $pagina, (int) ceil($cuantos / $porPagina)));
            $limite = ' LIMIT ' . (int) $porPagina . ' OFFSET ' . (($pagina - 1) * (int) $porPagina);
            $filas = $this->aplicadosDeLaLista($filtro, $filtroParams, $limite, $idHoja, $idAplicado);
            $productos = array();
            if (isset($filas['error'])) {
                $falla = true;
            } else {
                $ids = array_diff(array_column($filas, 'id'), $mirados);
                $mirados = array_merge($mirados, $ids);
                try {
                    $productos = $this->productosQueCambian($ids);
                } catch (Throwable $e) {
                    error_log('ClaseHojasConteo: no se pudieron leer los movimientos de la lista: ' . $e->getMessage());
                    $falla = true;
                }
            }
            foreach ($productos as $producto) {
                $hecho = $this->ponerAlDiaProducto($producto['idArticulo'], $producto['idTienda'], $idUsuario);
                if ($hecho['ok']) {
                    foreach ($hecho['cambios'] as $id => $cambio) {
                        if (abs($cambio['ahora']) < 0.0005) {
                            $anulados[] = $id;
                            $seguir = true;
                        }
                    }
                } else {
                    $falla = true;
                }
            }
        }
        $respuesta = array('pagina' => $pagina, 'anulados' => array());
        foreach ($anulados as $id) {
            $fila = $this->aplicadosDeLaLista('', array(), '', 0, $id);
            if (isset($fila['error'])) {
                $falla = true;
            } elseif (!empty($fila[0])) {
                $respuesta['anulados'][] = $fila[0];
            }
        }
        if ($falla) {
            $respuesta['error'] = $this->montarAdvertencia('danger', 'No se pudieron poner al día todos los aplicados: avisa al administrador.', 'OK');
        }
        return $respuesta;
    }

    public function productosConConteos()
    {
        // @ Objetivo
        // Los productos de cada tienda con algún conteo que se pueda poner al día, primero los que tienen más conteos con
        // diferencia. Todo aplicado abierto sale de uno de esos conteos.
        // @ Devolvemos
        //      (array) ['idArticulo', 'idTienda', 'desajustes'] de cada uno.
        //      O el aviso fijo en ['error'], si la base falla.
        $respuesta = array();
        try {
            $filas = $this->consulta(
                'SELECT r.idArticulo, r.idTienda, SUM(ABS(r.stockModif) >= 0.0005) AS desajustes'
                . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
                . ' WHERE r.estado = ? AND h.estado = ? AND COALESCE(r.fechaConteo, h.fechaInicio) IS NOT NULL'
                . ' GROUP BY r.idTienda, r.idArticulo ORDER BY r.idTienda, desajustes DESC, r.idArticulo',
                array(K_STOCKREGULARIZACION_ESTADO_CONTADO, self::HOJA_CONTADA)
            );
            if (!empty($filas['datos'])) {
                $respuesta = $filas['datos'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function ponerAlDiaLote($productos, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Poner al día los conteos de unos productos: primero sus aplicados abiertos y después los que están sin aplicar, que
        // se comparan con el stock que dejan los primeros. Cada producto, en su transacción; si uno falla, se sigue.
        // @ Parametros
        //      $productos y $idTienda -> los productos y su tienda; $idUsuario -> quien lo firma.
        // @ Devolvemos
        //      array ['ok' => true, 'corregidos' => cuántos productos, 'fallos' => los que no se pudieron], o un rechazo si no
        //      se pudieron leer.
        $corregidos = array();
        $fallos = array();
        try {
            $aplicados = $this->aplicadosConSuConteo($productos, $idTienda);
            foreach ($this->productosQueCambian(array_column($aplicados, 'idAplicado')) as $producto) {
                $idArticulo = (int) $producto['idArticulo'];
                $hecho = $this->ponerAlDiaProducto($idArticulo, $idTienda, $idUsuario);
                if ($hecho['ok']) {
                    $corregidos[$idArticulo] = true;
                } else {
                    $fallos[$idArticulo] = true;
                }
            }
            foreach ($this->conteosQueCambian($productos, $idTienda) as $idArticulo => $idsConteos) {
                // Si su aplicado no se pudo corregir, el stock con el que se compararía no es el bueno
                if (!isset($fallos[$idArticulo])) {
                    $hecho = $this->ponerAlDiaConteos('r.id', $idsConteos);
                    if ($hecho['ok']) {
                        $corregidos[$idArticulo] = true;
                    } else {
                        $fallos[$idArticulo] = true;
                    }
                }
            }
            $respuesta = array('ok' => true, 'corregidos' => count($corregidos), 'fallos' => array_keys($fallos));
        } catch (Throwable $e) {
            error_log('ClaseHojasConteo: no se pudieron leer los movimientos del lote: ' . $e->getMessage());
            $respuesta = $this->rechazo('No se pudieron leer los movimientos de los conteos.');
        }
        return $respuesta;
    }

    private function aplicadosDeSusProductos($id)
    {
        // @ Objetivo
        // Los aplicados abiertos de los productos de una hoja contada, salgan de esa hoja o de otra.
        // @ Parametros
        //      $id -> la hoja.
        // @ Devolvemos
        //      (array) sus ids. Un fallo de la base, como excepción.
        $filas = $this->consulta(
            'SELECT r.id FROM stocksRegularizacion l JOIN stocksRegularizaciont h ON h.id = l.idstocksRegularizaciont'
            . ' JOIN stocksRegularizacion r ON r.idArticulo = l.idArticulo AND r.idTienda = l.idTienda'
            . ' WHERE h.id = ? AND h.estado = ? AND l.estado <> ? AND r.estado = ? AND r.idstocksRegularizaciont IS NULL',
            array((int) $id, self::HOJA_CONTADA, K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        $respuesta = array();
        if (!empty($filas['datos'])) {
            $respuesta = array_column($filas['datos'], 'id');
        }
        return $respuesta;
    }

    private function ponerAlDiaConteos($columna, $ids)
    {
        // @ Objetivo
        // Poner al día unos conteos sin aplicar en su propia transacción.
        // @ Parametros
        //      Los de ponerAlDia().
        // @ Devolvemos
        //      array ['ok' => true], o un rechazo si falla.
        $transaccion = $this->empezarTransaccion();
        $trabajo = false;
        $detalle = '';
        try {
            $this->ponerAlDia($columna, $ids);
            $trabajo = array('ok' => true);
        } catch (Throwable $e) {
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function ponerAlDia($columna, $ids)
    {
        // @ Objetivo
        // Comparar los conteos sin aplicar con el stock que había a su hora según los movimientos de ahora, y guardar el
        // stock de inicio y la diferencia de los que cambian. Dentro de la transacción de quien llama; un fallo, como excepción.
        // @ Parametros
        //      $columna -> 'r.id', unos conteos, o 'r.idstocksRegularizaciont', los de una hoja; $ids -> cuáles, uno o una lista,
        //      de la misma tienda.
        $lineas = $this->conteosSinAplicar($columna, $ids);
        if (count($lineas) > 0) {
            $stocks = $this->stocksALaHoraDelConteo($lineas);
            foreach ($lineas as $linea) {
                $stock = $stocks[$linea['id']];
                if ($this->cambiaElConteo($linea, $stock)) {
                    $this->guardarConteoAlDia($linea, $stock['stock'], (float) $linea['stockFinal'], 'puesto al día');
                }
            }
        }
    }

    private function conteosQueCambian($productos, $idTienda)
    {
        // @ Objetivo
        // De los conteos sin aplicar de unos productos en una tienda, los que hay que poner al día. Los movimientos se leen de
        // una vez y sin bloquear nada.
        // @ Parametros
        //      $productos y $idTienda -> los productos y la tienda.
        // @ Devolvemos
        //      (array) los ids de los conteos, por producto. Un fallo de la base, como excepción.
        $lineas = array();
        foreach ($this->conteosSinAplicar('r.idArticulo', $productos, false) as $linea) {
            if ((int) $linea['idTienda'] === (int) $idTienda) {
                $lineas[] = $linea;
            }
        }
        $respuesta = array();
        if (count($lineas) > 0) {
            $stocks = $this->stocksALaHoraDelConteo($lineas);
            foreach ($lineas as $linea) {
                if ($this->cambiaElConteo($linea, $stocks[$linea['id']])) {
                    $respuesta[(int) $linea['idArticulo']][] = $linea['id'];
                }
            }
        }
        return $respuesta;
    }

    private function cambiaElConteo($linea, $stock)
    {
        // @ Objetivo
        // Si el stock de inicio de un conteo ya no es el que había a su hora. Con un albarán de ese día no se sabe si el género
        // estaba entre lo contado: se deja como se guardó.
        // @ Parametros
        //      $linea -> una fila de conteosSinAplicar(); $stock -> la suya de stocksALaHoraDelConteo().
        // @ Devolvemos
        //      (bool) true si hay que ponerlo al día.
        return !$stock['albaranDelDia'] && abs($stock['stock'] - (float) $linea['stockActual']) >= 0.0005;
    }

    private function conteosSinAplicar($columna, $ids, $bloquear = true)
    {
        // @ Objetivo
        // Los conteos de una hoja contada que se pueden poner al día: contados, con su hora y sin un aplicado abierto ni
        // documentado. Si se bloquean y otro los está aplicando, se espera a que termine.
        // @ Parametros
        //      $columna y $ids -> los de ponerAlDia(), o 'r.idArticulo' y unos productos; $bloquear -> si se bloquean las filas.
        // @ Devolvemos
        //      (array) las filas, con su hora: la de su tarjeta o la de inicio de la hoja.
        $bloqueo = '';
        if ($bloquear) {
            $bloqueo = ' FOR UPDATE';
        }
        $filas = array();
        $buscados = $this->identificadores($ids);
        if (count($buscados) > 0) {
            $filas = $this->consulta(
                'SELECT r.id, r.idArticulo, r.idTienda, r.stockActual, r.stockFinal, COALESCE(r.fechaConteo, h.fechaInicio) AS hora'
                . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
                . ' WHERE ' . $columna . ' IN (' . implode(',', $buscados) . ') AND r.estado = ? AND h.estado = ? AND COALESCE(r.fechaConteo, h.fechaInicio) IS NOT NULL' . $bloqueo,
                array(K_STOCKREGULARIZACION_ESTADO_CONTADO, self::HOJA_CONTADA)
            );
        }
        $respuesta = array();
        if (!empty($filas['datos'])) {
            // Si se bloquea, se lee después: así se ve lo que otro acaba de aplicar
            $aplicados = $this->consulta(
                'SELECT idConteo FROM stocksRegularizacion WHERE idConteo IN (' . implode(',', $this->identificadores(array_column($filas['datos'], 'id'))) . ')'
                . ' AND estado <> ?' . $bloqueo,
                array(K_STOCKREGULARIZACION_ESTADO_ANULADO)
            );
            $conAplicado = array();
            if (!empty($aplicados['datos'])) {
                $conAplicado = array_column($aplicados['datos'], 'idConteo');
            }
            foreach ($filas['datos'] as $fila) {
                if (!in_array($fila['id'], $conAplicado)) {
                    $respuesta[] = $fila;
                }
            }
        }
        return $respuesta;
    }

    private function ponerAlDiaAplicados($idsAplicados, $idUsuario)
    {
        // @ Objetivo
        // Antes de anular o documentar, y al abrir una hoja: corregir la diferencia de los aplicados abiertos de esos
        // productos, y el stock a la vez, con los movimientos como están ahora.
        // @ Parametros
        //      $idsAplicados -> los que se van a anular o documentar, o los de la hoja; $idUsuario -> quien lo pide.
        // @ Devolvemos
        //      array ['ok' => true, 'cambios'], con ['antes', 'ahora'] de cada aplicado que cambió, por su id; o un rechazo.
        $respuesta = array('ok' => true, 'cambios' => array());
        try {
            $productos = $this->productosQueCambian($idsAplicados);
        } catch (Throwable $e) {
            error_log('ClaseHojasConteo: no se pudieron leer los movimientos de los aplicados: ' . $e->getMessage());
            $productos = array();
            $respuesta['ok'] = false;
        }
        foreach ($productos as $producto) {
            if ($respuesta['ok']) {
                $corregido = $this->ponerAlDiaProducto($producto['idArticulo'], $producto['idTienda'], $idUsuario);
                if ($corregido['ok']) {
                    $respuesta['cambios'] += $corregido['cambios'];
                } else {
                    $respuesta['ok'] = false;
                }
            }
        }
        if (!$respuesta['ok']) {
            $respuesta = $this->rechazo('No se pudo poner al día el aplicado: avisa al administrador.');
        }
        return $respuesta;
    }

    private function ponerAlDiaProducto($idArticulo, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Corregir los aplicados abiertos de un producto en su propia transacción, para no retener el stock de los demás.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda; $idUsuario -> quien lo pide.
        // @ Devolvemos
        //      array ['ok' => true, 'cambios'], o un rechazo si falla.
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = array('ok' => true, 'cambios' => $this->corregirAplicados($idArticulo, $idTienda, $idUsuario));
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function productosQueCambian($idsAplicados)
    {
        // @ Objetivo
        // De los productos de unos aplicados abiertos, los que tienen alguno por corregir. Los movimientos se leen de una vez.
        // @ Parametros
        //      $idsAplicados -> los aplicados.
        // @ Devolvemos
        //      (array) ['idArticulo', 'idTienda'] de cada producto.
        $respuesta = array();
        $porTienda = array();
        $ids = $this->identificadores($idsAplicados);
        if (count($ids) > 0) {
            $filas = $this->consulta(
                'SELECT DISTINCT idArticulo, idTienda FROM stocksRegularizacion WHERE id IN (' . implode(',', $ids) . ') AND estado = ? AND idstocksRegularizaciont IS NULL',
                array(K_STOCKREGULARIZACION_ESTADO_ACTIVO)
            );
            foreach ((array) $filas['datos'] as $fila) {
                $porTienda[$fila['idTienda']][] = $fila['idArticulo'];
            }
        }
        foreach ($porTienda as $idTienda => $productos) {
            $aplicados = $this->aplicadosConSuConteo($productos, $idTienda);
            if (count($aplicados) > 0) {
                $stocks = $this->stocksALaHoraDelConteo($aplicados);
                foreach ($aplicados as $aplicado) {
                    if ($this->cambiaElAplicado($aplicado, $stocks[$aplicado['id']])) {
                        $respuesta[$aplicado['idArticulo'] . '-' . $idTienda] = array('idArticulo' => $aplicado['idArticulo'], 'idTienda' => $idTienda);
                    }
                }
            }
        }
        return $respuesta;
    }

    private function aplicadosConSuConteo($productos, $idTienda, $bloquear = false)
    {
        // @ Objetivo
        // Los aplicados abiertos de unos productos que salen de un conteo con su hora, del conteo más antiguo al más nuevo.
        // Los ajustes antiguos, sin conteo, no salen: no hay nada contado con qué compararlos.
        // @ Parametros
        //      $productos y $idTienda -> los productos y la tienda; $bloquear -> si se bloquean las filas.
        // @ Devolvemos
        //      (array) las filas: las columnas del conteo, como en conteosSinAplicar(), y las del aplicado.
        $bloqueo = '';
        if ($bloquear) {
            $bloqueo = ' FOR UPDATE';
        }
        $filas = $this->consulta(
            'SELECT c.id, c.idArticulo, c.idTienda, c.stockActual, c.stockFinal, COALESCE(c.fechaConteo, h.fechaInicio) AS hora,'
            . ' r.id AS idAplicado, r.stockModif - r.anulado AS resto, r.anulado, r.idIncidencia, r.idTemporal, r.tipoTemporal'
            . ' FROM stocksRegularizacion r JOIN stocksRegularizacion c ON c.id = r.idConteo JOIN stocksRegularizaciont h ON h.id = c.idstocksRegularizaciont'
            . ' WHERE r.idArticulo IN (' . implode(',', $this->identificadores($productos)) . ') AND r.idTienda = ? AND r.estado = ? AND r.idstocksRegularizaciont IS NULL'
            . ' AND COALESCE(c.fechaConteo, h.fechaInicio) IS NOT NULL ORDER BY hora, r.id' . $bloqueo,
            array((int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO)
        );
        $respuesta = array();
        if (!empty($filas['datos'])) {
            $respuesta = $filas['datos'];
        }
        return $respuesta;
    }

    private function cambiaElAplicado($aplicado, $stock)
    {
        // @ Objetivo
        // Si la diferencia de un aplicado ya no es la que sale con los movimientos de ahora. Con un albarán de ese día, en un
        // albarán temporal o con una parte ya anulada, se deja como está.
        // @ Parametros
        //      $aplicado -> una fila de aplicadosConSuConteo(); $stock -> la suya de stocksALaHoraDelConteo().
        // @ Devolvemos
        //      (bool) true si hay que corregirlo.
        $nueva = (float) $aplicado['stockFinal'] - ($stock['stock'] - (float) $aplicado['resto']);
        return !$stock['albaranDelDia'] && (float) $aplicado['anulado'] === 0.0 && abs($nueva - (float) $aplicado['resto']) >= 0.0005
            && !$this->enTemporal($aplicado['idTemporal'], $aplicado['tipoTemporal'], $aplicado['idArticulo']);
    }

    private function corregirAplicados($idArticulo, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Corregir los aplicados abiertos de un producto, uno a uno y del más antiguo al más nuevo: la cuenta de cada uno
        // depende de los anteriores. Dentro de la transacción de quien llama; un fallo, como excepción.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda; $idUsuario -> quien lo pide.
        // @ Devolvemos
        //      (array) ['antes', 'ahora'] de cada aplicado que cambió, por su id.
        $respuesta = array();
        foreach ($this->aplicadosConSuConteo(array($idArticulo), $idTienda, true) as $aplicado) {
            $stocks = $this->stocksALaHoraDelConteo(array($aplicado));
            $stock = $stocks[$aplicado['id']];
            if ($this->cambiaElAplicado($aplicado, $stock)) {
                // El stock guardado lleva este aplicado: a la hora del conteo todavía no estaba
                $inicio = round($stock['stock'] - (float) $aplicado['resto'], 6);
                $que = 'Al ponerlo al día con los movimientos de ahora, la diferencia';
                $this->guardarConteoAlDia($aplicado, $inicio, (float) $aplicado['stockFinal'], 'puesto al día');
                $this->escribirAplicadoAlDia($aplicado, $inicio, (float) $aplicado['stockFinal'], $que, $idUsuario);
                $respuesta[$aplicado['idAplicado']] = array('antes' => (float) $aplicado['resto'], 'ahora' => round((float) $aplicado['stockFinal'] - $inicio, 6));
            }
        }
        return $respuesta;
    }

    private function escribirAplicadoAlDia($aplicado, $inicio, $contado, $que, $idUsuario)
    {
        // @ Objetivo
        // Guardar la diferencia nueva de un aplicado en él y en el stock, con un paso en su incidencia. A cero, el
        // aplicado queda anulado y su incidencia, resuelta. Dentro de la transacción de quien llama; un fallo, como excepción.
        // @ Parametros
        //      $aplicado -> una fila de aplicadosConSuConteo(); $inicio -> el stock que había a la hora de su conteo;
        //      $contado -> lo contado; $que -> cómo empieza el paso; $idUsuario -> quien lo pide.
        $antes = (float) $aplicado['resto'];
        $ahora = round($contado - $inicio, 6);
        $mensaje = $que . ' pasa de ' . $antes . ' a ' . $ahora . '.';
        $estado = K_STOCKREGULARIZACION_ESTADO_ACTIVO;
        if (abs($ahora) < 0.0005) {
            $estado = K_STOCKREGULARIZACION_ESTADO_ANULADO;
            $mensaje .= ' Ya no hay diferencia: el aplicado queda anulado.';
        }
        $escrito = $this->consultaDML(
            'UPDATE stocksRegularizacion SET stockActual = ?, stockFinal = ?, stockModif = ?, anulado = 0, estado = ?, actualizado_en = NOW() WHERE id = ?',
            array($inicio, $contado, $ahora, $estado, (int) $aplicado['idAplicado'])
        );
        $stock = false;
        if ($escrito !== false) {
            $stock = $this->consultaDML(
                'UPDATE articulosStocks SET stockOn = stockOn + ?, fechaRegularizacion = NOW(), usuarioRegularizacion = ? WHERE idArticulo = ? AND idTienda = ?',
                array($ahora - $antes, (int) $idUsuario, (int) $aplicado['idArticulo'], (int) $aplicado['idTienda'])
            );
        }
        if ($stock === false) {
            throw new Exception($this->getFallo()['descripcion']);
        }
        if ($estado === K_STOCKREGULARIZACION_ESTADO_ANULADO && !empty($aplicado['idIncidencia'])) {
            $anotado = $this->resolverIncidencia($aplicado['idIncidencia'], $mensaje, $idUsuario);
        } else {
            $anotado = $this->anotarEnIncidencia($aplicado['idIncidencia'], $mensaje, $idUsuario);
        }
        if (!$anotado) {
            throw new Exception('no se anotó en la incidencia nº ' . $aplicado['idIncidencia']);
        }
    }

    private function guardarConteoAlDia($linea, $stock, $contado, $que)
    {
        // @ Objetivo
        // Cambiar el stock de inicio, lo contado y la diferencia de un conteo. Lo que tenía hasta ahora queda en el
        // historial, como al volver a contar. Dentro de la transacción de quien llama; un fallo, como excepción.
        // @ Parametros
        //      $linea -> el conteo; $stock -> el stock que había a su hora; $contado -> lo contado;
        //      $que -> «puesto al día» o «editado», para el historial.
        $cambiada = $this->consultaDML(
            "UPDATE stocksRegularizacion SET conteoAnterior = TRIM(LEADING '\n' FROM CONCAT(IFNULL(conteoAnterior, ''), '\n', NOW(), ?)),"
            . ' stockActual = ?, stockFinal = ?, stockModif = ?, actualizado_en = NOW() WHERE id = ?',
            array(' | ' . $que . ' | contado ' . (float) $linea['stockFinal'] . ' | stock ' . (float) $linea['stockActual'],
                $stock, $contado, $contado - $stock, (int) $linea['id'])
        );
        if ($cambiada === false) {
            throw new Exception($this->getFallo()['descripcion']);
        }
    }

    private function escribirTextoDelAnulado($idLinea, $texto, $idUsuario)
    {
        // @ Objetivo
        // Guardar lo escrito al anular un aplicado que al ponerlo al día ya quedó anulado, en él y en su incidencia, que sigue
        // resuelta. Dentro de la transacción de quien llama.
        // @ Parametros
        //      $idLinea -> el aplicado; $texto -> qué pasó; $idUsuario -> quien lo anula.
        // @ Devolvemos
        //      array ['ok' => true], o false si falla una escritura.
        $respuesta = false;
        $filas = $this->consulta('SELECT idIncidencia, resolucion FROM stocksRegularizacion WHERE id = ?', array((int) $idLinea));
        $aplicado = $filas['datos'][0];
        $escrito = $this->consultaDML(
            'UPDATE stocksRegularizacion SET resolucion = ? WHERE id = ?',
            array(trim((string) $aplicado['resolucion'] . "\n" . $texto), (int) $idLinea)
        );
        if ($escrito !== false && $this->anotarEnIncidencia($aplicado['idIncidencia'], $texto, $idUsuario)) {
            $respuesta = array('ok' => true);
        }
        return $respuesta;
    }

    private function stocksALaHoraDelConteo($lineas)
    {
        // @ Objetivo
        // El stock que había a la hora de cada conteo, contando hacia atrás: al guardado ahora se le quita lo que entró
        // después, se le suma lo que salió y se le quitan los aplicados abiertos de conteos posteriores.
        // @ Parametros
        //      $lineas -> las de conteosSinAplicar(), todas de la misma tienda.
        // @ Devolvemos
        //      (array) de cada línea, por su id: 'stock' y 'albaranDelDia', si ese día hay uno de compra o de cliente.
        $productos = implode(',', $this->identificadores(array_column($lineas, 'idArticulo')));
        $conteos = implode(',', $this->identificadores(array_column($lineas, 'id')));
        $idTienda = (int) $lineas[0]['idTienda'];
        $desde = date('Y-m-d', strtotime(min(array_column($lineas, 'hora'))));
        $ano = $this->consulta("SELECT ano FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1");

        $guardados = array();
        $filas = $this->consulta('SELECT idArticulo, stockOn FROM articulosStocks WHERE idTienda = ? AND idArticulo IN (' . $productos . ')', array($idTienda));
        if (!empty($filas['datos'])) {
            $guardados = array_column($filas['datos'], 'stockOn', 'idArticulo');
        }
        // Las condiciones sobre la vista van en el WHERE: así solo lee esos productos desde ese día
        $movidos = array();
        $filas = $this->consulta(
            'SELECT r.id, SUM(IF(v.fecha > COALESCE(r.fechaConteo, h.fechaInicio), v.entradas - v.salidas + v.conteos, 0)) AS despues,'
            . " SUM(v.tipo IN ('Compra', 'Albarán de cliente') AND DATE(v.fecha) = DATE(COALESCE(r.fechaConteo, h.fechaInicio))) AS albaranes"
            . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' JOIN vw_movimientos_stock v ON v.idArticulo = r.idArticulo'
            . ' WHERE r.id IN (' . $conteos . ') AND v.idArticulo IN (' . $productos . ') AND v.idTienda = ? AND v.ejercicio = ? AND v.fecha >= ? GROUP BY r.id',
            array($idTienda, (int) $ano['datos'][0]['ano'], $desde)
        );
        if (!empty($filas['datos'])) {
            $movidos = array_column($filas['datos'], null, 'id');
        }
        $respuesta = array();
        foreach ($lineas as $linea) {
            $stock = 0.0;
            if (isset($guardados[$linea['idArticulo']])) {
                $stock = (float) $guardados[$linea['idArticulo']];
            }
            $albaranDelDia = false;
            if (isset($movidos[$linea['id']])) {
                $stock = round($stock - (float) $movidos[$linea['id']]['despues'], 6);
                $albaranDelDia = $movidos[$linea['id']]['albaranes'] > 0;
            }
            $respuesta[$linea['id']] = array('stock' => $stock, 'albaranDelDia' => $albaranDelDia);
        }
        return $respuesta;
    }

    private function aplicable($idLinea, $origen, $idTienda)
    {
        // @ Objetivo
        // Comprobar que un producto de una hoja se puede aplicar: contado, de una hoja contada, con diferencia,
        // sin aplicar ya, y sin otro aplicado abierto del producto en la tienda.
        // @ Parametros
        //      Los de aplicar(), sin $idUsuario.
        // @ Devolvemos
        //      array con la línea y su diferencia, o con el motivo por el que no se puede.
        // Cada comprobación, en orden, solo si las anteriores pasaron: las que bloquean filas no las bloquean de más
        $motivo = '';
        $linea = null;
        $diferencia = 0.0;
        if (!in_array($origen, self::ORIGENES_APLICADO, true)) {
            $motivo = 'Falta el motivo del aplicado.';
        }
        if ($motivo === '') {
            $filas = $this->consulta(
                'SELECT r.*, h.estado AS estadoHoja, h.fechaInicio AS inicioHoja, h.fechaFinal AS finHoja, a.articulo_name FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
                . ' JOIN articulos a ON a.idArticulo = r.idArticulo WHERE r.id = ? FOR UPDATE',
                array((int) $idLinea)
            );
            if (empty($filas['datos'])) {
                $motivo = 'No existe ese producto de una hoja de conteo.';
            } else {
                $linea = $filas['datos'][0];
                $diferencia = (float) $linea['stockFinal'] - (float) $linea['stockActual'];
                if ((int) $linea['idTienda'] !== (int) $idTienda) {
                    $motivo = 'Ese producto es de una hoja de otra tienda.';
                } elseif ($linea['estado'] === K_STOCKREGULARIZACION_ESTADO_ANULADO) {
                    $motivo = 'El conteo está anulado.';
                } elseif ($linea['estadoHoja'] !== self::HOJA_CONTADA || $linea['estado'] !== K_STOCKREGULARIZACION_ESTADO_CONTADO) {
                    $motivo = 'Solo se aplica un producto contado de una hoja contada.';
                } elseif (abs($diferencia) < 0.0005) {
                    $motivo = 'El producto no tiene diferencia que aplicar.';
                }
            }
        }
        if ($motivo === '') {
            // Un aplicado anulado entero ya no cuenta: el conteo se puede volver a aplicar
            $yaAplicado = $this->consulta('SELECT id FROM stocksRegularizacion WHERE idConteo = ? AND estado <> ? FOR UPDATE', array((int) $idLinea, K_STOCKREGULARIZACION_ESTADO_ANULADO));
            if (!empty($yaAplicado['datos'])) {
                $motivo = 'Ese conteo ya se aplicó.';
            }
        }
        if ($motivo === '') {
            $vigente = $this->configuracionConteo();
            $maximo = $vigente['max_aplicados_abiertos'];
            $abiertos = count($this->aplicadosAbiertos($linea['idArticulo'], $idTienda, true));
            if ($maximo === 1 && $abiertos > 0) {
                $motivo = 'El producto tiene un aplicado abierto: hay que resolverlo antes de aplicar otro.';
            } elseif ($maximo !== 1 && $maximo > 0 && $abiertos >= $maximo) {
                $motivo = 'El producto ya tiene ' . $abiertos . ' aplicados abiertos, el máximo del local: hay que resolver alguno antes de aplicar otro.';
            } elseif ($this->aplicadoDesdeElInicio($linea['idArticulo'], $idTienda, $linea['inicioHoja'])) {
                $motivo = 'Otro aplicado de este producto se hizo desde que empezó la hoja: cuéntalo otra vez.';
            }
        }
        if ($motivo === '') {
            // Contado con tarjeta, se comparó con el stock del momento de guardarlo: solo cuenta el rato en que su tarjeta
            // estuvo abierta. Si no, toda la hoja.
            $desde = $linea['inicioHoja'];
            $hasta = $linea['finHoja'];
            if (!empty($linea['cuentaDesde']) && !empty($linea['fechaConteo'])) {
                $desde = $linea['cuentaDesde'];
                $hasta = $linea['fechaConteo'];
            }
            if ($this->movimientoDuranteElConteo($linea['idArticulo'], $idTienda, $desde, $hasta)) {
                $motivo = 'Durante el conteo hubo un movimiento de este producto: cuéntalo otro día.';
            }
        }
        $respuesta = array('linea' => $linea, 'diferencia' => $diferencia);
        if ($motivo !== '') {
            $respuesta = array('motivo' => $motivo);
        }
        return $respuesta;
    }

    private function aplicadoDesdeElInicio($idArticulo, $idTienda, $inicio)
    {
        // @ Objetivo
        // Saber si el producto tiene un aplicado —abierto o ya documentado, sin
        // hoja, y no anulado entero— hecho desde la hora de inicio de la hoja. Esa corrección ya cuenta la misma diferencia
        // y el conteo la corregiría dos veces. Sin hora de inicio no hay desde cuándo comprobar.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda; $inicio -> la hora de inicio de la hoja.
        // @ Devolvemos
        //      true si lo hay.
        $respuesta = false;
        if (!empty($inicio)) {
            $filas = $this->consulta(
                'SELECT id FROM stocksRegularizacion WHERE idArticulo = ? AND idTienda = ? AND idstocksRegularizaciont IS NULL'
                . ' AND estado IN (?, ?) AND stockModif - anulado <> 0 AND fechaRegularizacion >= ? LIMIT 1',
                array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO, $inicio)
            );
            $respuesta = !empty($filas['datos']);
        }
        return $respuesta;
    }

    private function movimientoDuranteElConteo($idArticulo, $idTienda, $inicio, $fin)
    {
        // @ Objetivo
        // Saber si el producto se vendió en un ticket entre la hora de inicio y la de fin: la diferencia contaría esa venta
        // dos veces. Los albaranes no se miran: su fecha no dice cuándo se movió el género. Sin una de las horas no se comprueba.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda; $inicio y $fin -> las horas de la hoja.
        // @ Devolvemos
        //      true si lo hubo.
        $respuesta = false;
        if (!empty($inicio) && !empty($fin)) {
            $filas = $this->consulta(
                'SELECT 1 FROM ticketst t JOIN ticketslinea l ON l.idticketst = t.id'
                . " WHERE l.idArticulo = ? AND l.estadoLinea = 'Activo' AND t.idTienda = ? AND t.Fecha BETWEEN ? AND ? LIMIT 1",
                array((int) $idArticulo, (int) $idTienda, $inicio, $fin)
            );
            $respuesta = !empty($filas['datos']);
        }
        return $respuesta;
    }

    private function escribirAplicado($comprobado, $origen, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Escribir un aplicado ya comprobado: la regularización activa, sin hoja, y el stock de hoy más la
        // diferencia, con quién y cuándo. Dentro de la transacción de quien llama.
        // @ Parametros
        //      $comprobado -> lo que dio aplicable(); $origen, $idTienda y $idUsuario -> los de aplicar().
        // @ Devolvemos
        //      (bool) false si falla una escritura.
        $linea = $comprobado['linea'];
        $aplicado = $this->consultaDML(
            'INSERT INTO stocksRegularizacion (idArticulo, idTienda, fechaRegularizacion, stockActual, stockModif, stockFinal, stockOperacion, idUsuario, estado, origen, idConteo)'
            . ' VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)',
            array((int) $linea['idArticulo'], (int) $idTienda, (float) $linea['stockActual'], $comprobado['diferencia'], (float) $linea['stockFinal'],
                K_STOCKARTICULO_SUMA, (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_ACTIVO, $origen, (int) $linea['id'])
        );
        $respuesta = false;
        $incidencia = false;
        if ($aplicado !== false) {
            // Vuelto a aplicar, el conteo sigue en la incidencia de su último aplicado anulado: la reabre, con un paso que
            // lleva el aplicado nuevo, y pasa a quien aplica
            $anterior = $this->consulta(
                'SELECT idIncidencia FROM stocksRegularizacion WHERE idConteo = ? AND id <> ? AND estado = ? AND idIncidencia IS NOT NULL ORDER BY id DESC LIMIT 1',
                array((int) $linea['id'], (int) $aplicado['insert_id'], K_STOCKREGULARIZACION_ESTADO_ANULADO)
            );
            if (!empty($anterior['datos'])) {
                $incidencia = (int) $anterior['datos'][0]['idIncidencia'];
                $datos = json_encode(array('vista' => 'aplicado', 'idReal' => (string) (int) $aplicado['insert_id'], 'usuarioSelec' => (string) (int) $idUsuario));
                $mensaje = 'Se volvió a aplicar el conteo de la hoja nº ' . $linea['idstocksRegularizaciont'] . ': aplicado nº ' . $aplicado['insert_id'] . ' (' . $comprobado['diferencia'] . ')';
                $incidencias = new ClaseIncidencia(parent::getDbo());
                $paso = $incidencias->addIncidencia('mod_producto', $datos, $mensaje, '0', $incidencia, false, (int) $idUsuario);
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
        }
        $enlazada = false;
        if ($incidencia !== false) {
            $enlazada = $this->consultaDML('UPDATE stocksRegularizacion SET idIncidencia = ? WHERE id = ?', array($incidencia, $aplicado['insert_id']));
        }
        if ($enlazada !== false) {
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
            $respuesta = $stock !== false;
        }
        return $respuesta;
    }

    private function abrirIncidencia($mensaje, $vista, $idDocumento, $responsable, $idUsuario, $tambien = array())
    {
        // @ Objetivo
        // Abrir una incidencia por el punto único de alta, con su primer documento y los demás como anotaciones
        // suyas. Sin responsable (0), sin asignar. Dentro de la transacción de quien llama.
        // @ Parametros
        //      $mensaje -> su primer paso; $vista y $idDocumento -> el documento; $responsable -> quien se encarga, o 0;
        //      $idUsuario -> quien la abre; $tambien -> otros documentos, cada uno array(vista, id).
        // @ Devolvemos
        //      el número de la incidencia, o false si no se abre.
        $incidencias = new ClaseIncidencia(parent::getDbo());
        $datos = json_encode(array('vista' => $vista, 'idReal' => (string) (int) $idDocumento, 'usuarioSelec' => (string) (int) $responsable));
        $alta = $incidencias->addIncidencia('mod_producto', $datos, $mensaje, '0', 0, false, (int) $idUsuario);
        $respuesta = false;
        if (!isset($alta['error']) && !empty($alta['id'])) {
            $fila = $this->consulta('SELECT num_incidencia FROM modulo_incidencia WHERE id = ?', array((int) $alta['id']));
            if (!empty($fila['datos'])) {
                $numero = (int) $fila['datos'][0]['num_incidencia'];
                $respuesta = $numero;
                foreach ($tambien as $documento) {
                    if ($respuesta === false) {
                        continue;
                    }
                    $datosDocumento = json_encode(array('vista' => $documento[0], 'idReal' => (string) (int) $documento[1]));
                    $anotada = $incidencias->addIncidencia('mod_producto', $datosDocumento, $mensaje, '0', $numero, false, (int) $idUsuario);
                    if (isset($anotada['error'])) {
                        $respuesta = false;
                    }
                }
            }
        }
        return $respuesta;
    }

    private function resolverIncidencia($numero, $mensaje, $idUsuario)
    {
        // @ Objetivo
        // Resolver una incidencia con una anotación suya, por el punto único de alta.
        // @ Parametros
        //      $numero -> la incidencia; $mensaje -> el paso; $idUsuario -> quien la resuelve.
        // @ Devolvemos
        //      (bool) false si falla.
        $incidencias = new ClaseIncidencia(parent::getDbo());
        $respuesta = $incidencias->addIncidencia('mod_producto', '{}', $mensaje, '1', (int) $numero, false, (int) $idUsuario);
        return !isset($respuesta['error']);
    }

    private function anotarEnLaIncidenciaDeLaHoja($hoja, $mensaje, $idUsuario)
    {
        // @ Objetivo
        // Un paso en la incidencia de la hoja, si la tiene, que conserva su estado y su responsable.
        // @ Parametros
        //      $hoja -> la fila de la hoja; $mensaje -> el paso; $idUsuario -> quien lo firma.
        // @ Devolvemos
        //      (bool) false si falla; true si la hoja no tiene incidencia.
        $idIncidencia = null;
        if (isset($hoja['idIncidencia'])) {
            $idIncidencia = $hoja['idIncidencia'];
        }
        return $this->anotarEnIncidencia($idIncidencia, $mensaje, $idUsuario);
    }

    private function anotarEnIncidencia($numero, $mensaje, $idUsuario, $origen = 'mod_producto', $datos = '{}')
    {
        // @ Objetivo
        // Un paso en una incidencia, si la hay, que conserva su estado y su responsable: cuenta un hecho, no la mueve.
        // $origen y $datos, los de un documento que el paso lleva (sin usuarioSelec, para no cambiar el responsable).
        // @ Parametros
        //      $numero -> la incidencia, o vacío si no hay; $mensaje -> el paso; $idUsuario -> quien lo firma.
        // @ Devolvemos
        //      (bool) false si falla; true si no hay incidencia.
        $respuesta = true;
        if (!empty($numero)) {
            $fila = $this->consulta('SELECT estado FROM modulo_incidenciat WHERE id = ?', array((int) $numero));
            $estado = false;
            if (!empty($fila['datos'])) {
                $estado = array_search($fila['datos'][0]['estado'], ClaseIncidencia::ESTADOS, true);
            }
            $incidencias = new ClaseIncidencia(parent::getDbo());
            $paso = $incidencias->addIncidencia($origen, $datos, $mensaje, $estado === false ? '0' : (string) $estado, (int) $numero, false, (int) $idUsuario);
            $respuesta = !isset($paso['error']);
        }
        return $respuesta;
    }

    private function resolverIncidenciaDeLaHoja($hoja, $mensaje, $idUsuario)
    {
        // @ Objetivo
        // Resolver la incidencia del conteo de la hoja, si la tiene: las hojas de antes no la tienen.
        // @ Parametros
        //      $hoja -> la fila de la hoja; $mensaje -> el paso; $idUsuario -> quien la resuelve.
        // @ Devolvemos
        //      (bool) false si falla; true si la hoja no tiene incidencia.
        $respuesta = true;
        if (!empty($hoja['idIncidencia'])) {
            $respuesta = $this->resolverIncidencia($hoja['idIncidencia'], $mensaje, $idUsuario);
        }
        return $respuesta;
    }

    public function contarPedido($idPedido, $idTemporal, $idTienda, $idUsuario, $responsable = 0)
    {
        // @ Objetivo
        // Contar desde un pedido de compras, guardado o en preparación: una hoja «De un pedido» con todos sus productos
        // y su incidencia del conteo con el pedido como documento. Con una hoja abierta de ese pedido no se crea otra.
        // Si el pedido está en preparación, aún no tiene número: la hoja queda marcada con su temporal hasta que se
        // guarde (enlazarConPedido).
        // @ Parametros
        //      $idPedido -> el pedido guardado, o 0; $idTemporal -> su temporal si está en preparación;
        //      $idTienda y $idUsuario -> la tienda y quien cuenta.
        //      $responsable -> quien se encarga de la incidencia de la hoja, o 0 (sin asignar): una de las personas que
        //      pueden contar (personasParaContar). Con una hoja ya abierta no se crea otra ni se cambia su responsable.
        // @ Devolvemos
        //      array ['ok' => true, 'id' => hoja, 'creada' => true/false] o ['ok' => false, 'motivo' => ..].
        $ids = $this->productosDelPedido($idPedido, $idTemporal);
        $responsable = (int) $responsable;
        if ($ids === false) {
            $respuesta = $this->rechazo('No existe el pedido.');
        } elseif (count($ids) === 0) {
            $respuesta = $this->rechazo('El pedido no tiene productos que contar.');
        } elseif ($responsable !== 0 && !in_array($responsable, array_column($this->personasParaContar(), 'id'), true)) {
            $respuesta = $this->rechazo('Esa persona no puede encargarse del conteo.');
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirContarPedido($idPedido, $idTemporal, $idTienda, $idUsuario, $ids, $responsable);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirContarPedido($idPedido, $idTemporal, $idTienda, $idUsuario, $ids, $responsable)
    {
        // @ Objetivo
        // Las escrituras de contarPedido(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de contarPedido(); $ids, los productos del pedido.
        // @ Devolvemos
        //      array ['ok' => true, 'id', 'creada'], o false si falla.
        // El pedido se bloquea: dos pulsaciones a la vez esperan y la segunda encuentra la hoja ya creada
        $this->bloquearPedido($idPedido, $idTemporal);
        $abierta = $this->hojaAbierta($idPedido, $idTemporal);
        if ($abierta !== null) {
            $respuesta = array('ok' => true, 'id' => (int) $abierta['id'], 'creada' => false);
        } else {
            $respuesta = false;
            $hoja = $this->crear($idTienda, $idUsuario, $ids, false, self::TIPO_DE_UN_PEDIDO, array(), $responsable);
            if (!empty($hoja['ok'])) {
                $hojaCreada = $this->leerHoja($hoja['id']);
                if ((int) $idPedido > 0) {
                    $enlazada = $this->anadirPedidoALaIncidencia($hojaCreada['idIncidencia'], $idPedido, $idUsuario);
                } else {
                    $enlazada = $this->consultaDML('UPDATE stocksRegularizaciont SET idPedidoTemporal = ? WHERE id = ?', array((int) $idTemporal, (int) $hoja['id'])) !== false;
                }
                if ($enlazada) {
                    $respuesta = array('ok' => true, 'id' => (int) $hoja['id'], 'creada' => true);
                }
            }
        }
        return $respuesta;
    }

    public function estadoDelPedido($idPedido, $idTemporal, $idTienda)
    {
        // @ Objetivo
        // La ventana de «Contar» del listado de pedidos: si el pedido tiene una hoja abierta y, con ella, lo que haría
        // actualizarla. No crea nada.
        // @ Parametros
        //      $idPedido y $idTemporal -> el pedido, o su temporal si está en preparación; $idTienda -> la tienda.
        // @ Devolvemos
        //      array ['ok' => true, 'hoja' => null o ['id', 'anadidos', 'quitados']] o ['ok' => false, 'motivo' => ..].
        $ids = $this->productosDelPedido($idPedido, $idTemporal);
        if ($ids === false) {
            $respuesta = $this->rechazo('No existe el pedido.');
        } elseif (count($ids) === 0) {
            $respuesta = $this->rechazo('El pedido no tiene productos que contar.');
        } else {
            $respuesta = array('ok' => true, 'hoja' => null);
            $abierta = $this->hojaAbierta($idPedido, $idTemporal);
            if ($abierta !== null) {
                $diferencia = $this->diferenciaConElPedido($idPedido, $idTemporal, $idTienda);
                if (empty($diferencia['ok'])) {
                    $respuesta = $diferencia;
                } else {
                    $respuesta['hoja'] = array('id' => (int) $abierta['id'], 'anadidos' => $diferencia['anadidos'], 'quitados' => $diferencia['quitados']);
                }
            }
        }
        return $respuesta;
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
        foreach ((array) $filas['datos'] as $fila) {
            $personas[] = array('id' => (int) $fila['id'], 'nombre' => (string) $fila['nombre']);
        }
        return $personas;
    }

    public function diferenciaConElPedido($idPedido, $idTemporal, $idTienda)
    {
        // @ Objetivo
        // Lo que haría «Actualizar conteo», sin hacerlo: cuántos productos añade y cuántos quita.
        // @ Parametros
        //      $idPedido y $idTemporal -> el pedido, o su temporal si está en preparación; $idTienda -> la tienda.
        // @ Devolvemos
        //      array ['ok' => true, 'idHoja', 'anadidos', 'quitados', ..] o un rechazo.
        $hoja = $this->hojaAbierta($idPedido, $idTemporal);
        $ids = $this->productosDelPedido($idPedido, $idTemporal);
        if ($hoja === null || $ids === false) {
            $respuesta = $this->rechazo('No hay una hoja abierta de este pedido.');
        } else {
            $enLaHoja = array();
            $sinContar = array();
            foreach ($this->leerProductos($hoja['id']) as $linea) {
                $enLaHoja[] = (int) $linea['idArticulo'];
                if ($linea['stockFinal'] === null && $linea['estado'] === K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR) {
                    $sinContar[(int) $linea['idArticulo']] = (int) $linea['id'];
                }
            }
            $quitar = array_diff(array_keys($sinContar), $ids);
            $respuesta = array('ok' => true, 'idHoja' => (int) $hoja['id'], 'anadidos' => count(array_diff($ids, $enLaHoja)), 'quitados' => count($quitar),
                'productosAnadir' => array_values(array_diff($ids, $enLaHoja)), 'lineasQuitar' => array_values(array_intersect_key($sinContar, array_flip($quitar))));
        }
        return $respuesta;
    }

    public function actualizarConteoPedido($idPedido, $idTemporal, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // A mano, con la hoja abierta del pedido: añadir los productos que el pedido tiene de más y quitar los que ya
        // no tiene si todavía no se han contado. Lo contado no se toca.
        // @ Parametros
        //      Los de diferenciaConElPedido(); $idUsuario -> quien actualiza.
        // @ Devolvemos
        //      array ['ok' => true, 'anadidos', 'quitados'] o un rechazo.
        $respuesta = $this->diferenciaConElPedido($idPedido, $idTemporal, $idTienda);
        if (!empty($respuesta['ok'])) {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirActualizarConteoPedido($respuesta, $idPedido, $idTemporal, $idTienda, $idUsuario);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirActualizarConteoPedido($diferencia, $idPedido, $idTemporal, $idTienda, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de actualizarConteoPedido(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      $diferencia -> lo que dio diferenciaConElPedido(); los demás, los de actualizarConteoPedido().
        // @ Devolvemos
        //      array ['ok' => true, 'anadidos', 'quitados'], o false si falla.
        $this->bloquearPedido($idPedido, $idTemporal);
        $hoja = $this->leerHoja($diferencia['idHoja']);
        $fallo = false;
        foreach ($diferencia['productosAnadir'] as $idArticulo) {
            if ($fallo) {
                continue;
            }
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
                $fallo = true;
            }
        }
        foreach ($diferencia['lineasQuitar'] as $idLinea) {
            if ($fallo) {
                continue;
            }
            $linea = $this->consultaDML(
                'UPDATE stocksRegularizacion SET estado = ?, actualizado_en = NOW() WHERE id = ? AND idstocksRegularizaciont = ?',
                array(K_STOCKREGULARIZACION_ESTADO_BORRADO, (int) $idLinea, (int) $diferencia['idHoja'])
            );
            if ($linea === false) {
                $fallo = true;
            }
        }
        $respuesta = false;
        if (!$fallo) {
            $apuntada = $this->modificada($diferencia['idHoja'], $idUsuario);
            if ($apuntada !== false) {
                $respuesta = array('ok' => true, 'anadidos' => $diferencia['anadidos'], 'quitados' => $diferencia['quitados']);
            }
        }
        return $respuesta;
    }

    public function enlazarConPedido($idTemporal, $idPedido, $idUsuario)
    {
        // @ Objetivo
        // Al guardar un pedido que estaba en preparación: la incidencia de su hoja pasa a llevar el pedido guardado y
        // la hoja deja de estar marcada con su temporal. Sin hoja marcada, no hay nada que hacer.
        // @ Parametros
        //      $idTemporal -> el temporal del pedido en preparación; $idPedido -> el pedido guardado; $idUsuario -> quien lo guarda.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $respuesta = array('ok' => true);
        $hojas = $this->consulta('SELECT id, idIncidencia FROM stocksRegularizaciont WHERE idPedidoTemporal = ?', array((int) $idTemporal));
        if (!empty($hojas['datos'])) {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirEnlazarConPedido($hojas, $idPedido, $idUsuario);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirEnlazarConPedido($hojas, $idPedido, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de enlazarConPedido(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      $hojas -> las hojas marcadas con el temporal; $idPedido y $idUsuario -> los de enlazarConPedido().
        // @ Devolvemos
        //      array ['ok' => true], o false si falla.
        $respuesta = array('ok' => true);
        foreach ($hojas['datos'] as $hoja) {
            if ($respuesta === false) {
                continue;
            }
            $enlazada = true;
            if (!empty($hoja['idIncidencia'])) {
                $enlazada = $this->anadirPedidoALaIncidencia($hoja['idIncidencia'], $idPedido, $idUsuario);
            }
            if (!$enlazada) {
                $respuesta = false;
            } else {
                $desmarcada = $this->consultaDML('UPDATE stocksRegularizaciont SET idPedidoTemporal = NULL WHERE id = ?', array((int) $hoja['id']));
                if ($desmarcada === false) {
                    $respuesta = false;
                }
            }
        }
        return $respuesta;
    }

    public function productosDePesoDelPedido($idPedido, $idTienda)
    {
        // @ Objetivo
        // Los productos de peso de un pedido guardado que se pueden dar por llegados a 0: con su stock del programa, sin los
        // que ya tienen una hoja de 0 de ese pedido ni los que tienen un aplicado abierto.
        // @ Parametros
        //      $idPedido -> el pedido guardado; $idTienda -> la tienda.
        // @ Devolvemos
        //      (array) las filas de los productos.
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
        $respuesta = array();
        if (!empty($filas['datos'])) {
            $respuesta = $filas['datos'];
        }
        return $respuesta;
    }

    public function hojaDeCeros($idPedido, $idsProductos, $idUsuario, $idTienda, $aplicar)
    {
        // @ Objetivo
        // Los productos de peso de un pedido guardado que han llegado a 0: una hoja «De un pedido» ya contada y terminada,
        // con 0 en cada uno, con su incidencia del conteo resuelta y, si quien guarda puede regularizar ($aplicar),
        // aplicada al stock, que abre su incidencia de la diferencia por producto. Todo en una transacción.
        // @ Parametros
        //      $idPedido -> el pedido guardado; $idsProductos -> los productos a 0; $idUsuario y $idTienda -> quien guarda y su tienda;
        //      $aplicar -> si se aplica al stock.
        // @ Devolvemos
        //      array ['ok' => true, 'id' => hoja, 'aplicados' => n] o ['ok' => false, 'motivo' => ..].
        $ids = $this->identificadores($idsProductos);
        $existen = true;
        foreach ($ids as $idArticulo) {
            $existe = $this->consulta('SELECT idArticulo FROM articulos WHERE idArticulo = ?', array($idArticulo));
            if (empty($existe['datos'])) {
                $existen = false;
            }
        }
        if ((int) $idPedido <= 0 || count($ids) === 0) {
            $respuesta = $this->rechazo('Faltan el pedido o los productos.');
        } elseif (!$existen) {
            $respuesta = $this->rechazo('No existe un producto marcado.');
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirHojaDeCeros($idPedido, $ids, $idUsuario, $idTienda, $aplicar);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirHojaDeCeros($idPedido, $ids, $idUsuario, $idTienda, $aplicar)
    {
        // @ Objetivo
        // Las escrituras de hojaDeCeros(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de hojaDeCeros(); $ids, los productos comprobados.
        // @ Devolvemos
        //      array ['ok' => true, 'id', 'aplicados'], o false si falla.
        $this->bloquearPedido($idPedido, 0);
        // Solo los que se ofrecen: sin hoja de 0 de este pedido ni aplicado abierto
        $ofrecidos = $this->identificadores(array_column($this->productosDePesoDelPedido($idPedido, $idTienda), 'idArticulo'));
        $ids = array_values(array_intersect($ids, $ofrecidos));
        $respuesta = array('ok' => true, 'id' => 0, 'aplicados' => 0);
        if (count($ids) > 0) {
            $respuesta = false;
            $fallo = false;
            $hoja = $this->consultaDML(
                'INSERT INTO stocksRegularizaciont (Fecha, idTienda, idUsuario, tipoConteo, estado, motivo, fechaInicio, fechaFinal) VALUES (NOW(), ?, ?, ?, ?, ?, NOW(), NOW())',
                array((int) $idTienda, (int) $idUsuario, self::TIPO_DE_UN_PEDIDO, self::HOJA_CONTADA, self::MOTIVO_CEROS)
            );
            if ($hoja === false) {
                $fallo = true;
            }
            $lineas = array();
            foreach ($fallo ? array() : $ids as $idArticulo) {
                if ($fallo) {
                    continue;
                }
                $stock = $this->consulta('SELECT stockOn FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?', array($idArticulo, (int) $idTienda));
                $stockHoy = 0.0;
                if (!empty($stock['datos'])) {
                    $stockHoy = (float) $stock['datos'][0]['stockOn'];
                }
                $linea = $this->consultaDML(
                    'INSERT INTO stocksRegularizacion (idstocksRegularizaciont, idArticulo, idTienda, fechaRegularizacion, stockActual, stockFinal, stockModif, stockOperacion, idUsuario, estado, porQue)'
                    . ' VALUES (?, ?, ?, NOW(), ?, 0, ?, ?, ?, ?, ?)',
                    array($hoja['insert_id'], $idArticulo, (int) $idTienda, $stockHoy, 0 - $stockHoy, K_STOCKARTICULO_SUMA, (int) $idUsuario, K_STOCKREGULARIZACION_ESTADO_CONTADO,
                        'Llegó a 0 al hacer el pedido nº ' . (int) $idPedido)
                );
                if ($linea === false) {
                    $fallo = true;
                } else {
                    $lineas[] = $linea['insert_id'];
                }
            }
            if (!$fallo) {
                // Su incidencia del conteo: con el pedido como documento y ya resuelta
                $incidencia = $this->abrirIncidencia('Contar la hoja nº ' . $hoja['insert_id'], 'hoja', $hoja['insert_id'], 0, $idUsuario);
                $fallo = $incidencia === false || !$this->anadirPedidoALaIncidencia($incidencia, $idPedido, $idUsuario);
                if (!$fallo) {
                    $enlazada = $this->consultaDML('UPDATE stocksRegularizaciont SET idIncidencia = ? WHERE id = ?', array($incidencia, $hoja['insert_id']));
                    $fallo = $enlazada === false
                        || !$this->resolverIncidencia($incidencia, 'Productos de peso del pedido nº ' . (int) $idPedido . ' que han llegado a 0.', $idUsuario);
                }
            }
            $aplicados = 0;
            foreach (($aplicar && !$fallo) ? $lineas : array() as $idLinea) {
                if ($fallo) {
                    continue;
                }
                $comprobado = $this->aplicable($idLinea, 'Directo', $idTienda);
                if (!isset($comprobado['motivo'])) {
                    $escrito = $this->escribirAplicado($comprobado, 'Directo', $idTienda, $idUsuario);
                    if ($escrito) {
                        $aplicados++;
                    } else {
                        $fallo = true;
                    }
                }
            }
            if (!$fallo) {
                $respuesta = array('ok' => true, 'id' => (int) $hoja['insert_id'], 'aplicados' => $aplicados);
            }
        }
        return $respuesta;
    }

    private function productosDelPedido($idPedido, $idTemporal)
    {
        // @ Objetivo
        // Los productos activos de un pedido de compras, una vez cada uno: los de su temporal si se pide uno, y si no,
        // los del pedido guardado.
        // @ Parametros
        //      $idPedido -> el pedido guardado; $idTemporal -> su temporal, o 0.
        // @ Devolvemos
        //      array de identificadores, o false si el pedido o el temporal no existen.
        $respuesta = false;
        if ((int) $idTemporal > 0) {
            $filas = $this->consulta('SELECT Productos FROM pedprotemporales WHERE id = ?', array((int) $idTemporal));
            if (!empty($filas['datos'])) {
                $ids = array();
                foreach ((array) json_decode((string) $filas['datos'][0]['Productos'], true) as $linea) {
                    if (isset($linea['estado']) && $linea['estado'] === 'Activo') {
                        $ids[] = (int) $linea['idArticulo'];
                    }
                }
                $respuesta = array_values(array_unique($ids));
            }
        } else {
            $pedido = $this->consulta('SELECT id FROM pedprot WHERE id = ?', array((int) $idPedido));
            if (!empty($pedido['datos'])) {
                $filas = $this->consulta('SELECT DISTINCT idArticulo FROM pedprolinea WHERE idpedpro = ? AND estadoLinea = ?', array((int) $idPedido, 'Activo'));
                $respuesta = $this->identificadores(array_column((array) $filas['datos'], 'idArticulo'));
            }
        }
        return $respuesta;
    }

    private function bloquearPedido($idPedido, $idTemporal)
    {
        // @ Objetivo
        // Bloquear la fila del pedido, o la de su temporal, hasta el final de la transacción.
        // @ Parametros
        //      $idPedido -> el pedido; $idTemporal -> su temporal, o 0.
        // @ Devolvemos
        //      Nada.
        if ((int) $idTemporal > 0) {
            $this->consulta('SELECT id FROM pedprotemporales WHERE id = ? FOR UPDATE', array((int) $idTemporal));
        } else {
            $this->consulta('SELECT id FROM pedprot WHERE id = ? FOR UPDATE', array((int) $idPedido));
        }
    }

    public function hojaAbierta($idPedido, $idTemporal)
    {
        // @ Objetivo
        // La hoja en creación o en conteo de un pedido: por su incidencia, si el pedido está guardado, o por la marca de su
        // temporal, si está en preparación. La pantalla del pedido la usa para ofrecer contar o actualizar el conteo.
        // @ Parametros
        //      $idPedido -> el pedido; $idTemporal -> su temporal, o 0.
        // @ Devolvemos
        //      (array) la fila de la hoja, o null si no tiene.
        $filas = $this->consulta(
            'SELECT h.* FROM stocksRegularizaciont h WHERE h.tipoConteo = ? AND h.estado IN (?, ?) AND (h.idPedidoTemporal = ? OR h.id IN'
            . ' (SELECT h2.id FROM stocksRegularizaciont h2 JOIN modulo_incidencia i ON i.num_incidencia = h2.idIncidencia'
            . ' WHERE i.dedonde = ? AND i.vista = ? AND i.id_documento = ?)) ORDER BY h.id DESC LIMIT 1',
            array(self::TIPO_DE_UN_PEDIDO, self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO, (int) $idTemporal, 'mod_compras', 'pedido', (int) $idPedido)
        );
        $respuesta = null;
        if (!empty($filas['datos'])) {
            $respuesta = $filas['datos'][0];
        }
        return $respuesta;
    }

    private function anadirPedidoALaIncidencia($numero, $idPedido, $idUsuario)
    {
        // @ Objetivo
        // Añadir el pedido, como documento, a una incidencia que ya existe, por el punto único de alta. Sin cambiar su
        // estado ni su responsable.
        // @ Parametros
        //      $numero -> la incidencia; $idPedido -> el pedido; $idUsuario -> quien firma el paso.
        // @ Devolvemos
        //      (bool) false si falla.
        $datos = json_encode(array('vista' => 'pedido', 'idReal' => (string) (int) $idPedido));
        return $this->anotarEnIncidencia($numero, 'Pedido nº ' . (int) $idPedido, $idUsuario, 'mod_compras', $datos);
    }

    public function guardarMotivo($id, $motivo, $idUsuario)
    {
        // @ Objetivo
        // Guardar por qué se crea la hoja. Solo en creación: después, el motivo ya no cambia.
        // @ Parametros
        //      $id -> la hoja; $motivo -> el texto, hasta 120 caracteres; $idUsuario -> quien lo guarda.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($id);
        if ($hoja === null || $hoja['estado'] !== self::HOJA_EN_CREACION) {
            $respuesta = $this->rechazo('El motivo solo se cambia con la hoja en creación.');
        } else {
            $guardado = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET motivo = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                array(mb_substr(trim((string) $motivo), 0, 120), (int) $idUsuario, (int) $id)
            );
            $respuesta = $guardado === false ? $this->rechazo('No se pudo guardar el motivo.') : array('ok' => true);
        }
        return $respuesta;
    }

    public function anular($id, $idUsuario)
    {
        // @ Objetivo
        // Anular la hoja: se abandona sin rellenar, o se quita una contada mal contada. Solo cambia la cabecera,
        // que pasa a Anulada: sus productos quedan como estaban, para poder deshacer la anulación.
        // @ Parametros
        //      $id -> la hoja; $idUsuario -> quien la anula.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($id);
        $anulables = array(self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO, self::HOJA_CONTADA);
        if ($hoja === null || !in_array($hoja['estado'], $anulables, true)) {
            $respuesta = $this->rechazo('Solo se anula una hoja en creación, en conteo o contada.');
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirAnular($id, $idUsuario, $hoja);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirAnular($id, $idUsuario, $hoja)
    {
        // @ Objetivo
        // Las escrituras de anular(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de anular(); $hoja, la fila leída.
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        if (!$this->hojaSigueEn($id, array(self::HOJA_EN_CREACION, self::HOJA_EN_CONTEO, self::HOJA_CONTADA))) {
            $respuesta = $this->rechazo('Solo se anula una hoja en creación, en conteo o contada.');
        } elseif ($this->contarAplicadosDeLaHoja($id)) {
            $respuesta = $this->rechazo('La hoja nº ' . (int) $id . ' tiene aplicados: anúlalos antes desde Aplicados abiertos.');
        } else {
            $estado = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
                array(self::HOJA_ANULADA, (int) $idUsuario, (int) $id)
            );
            $respuesta = false;
            if ($estado !== false) {
                $resuelta = $this->resolverIncidenciaDeLaHoja($hoja, 'La hoja se anuló.', $idUsuario);
                if ($resuelta) {
                    $respuesta = array('ok' => true);
                }
            }
        }
        return $respuesta;
    }

    public function anularConteo($id, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Anular el conteo de un producto de una hoja contada: deja de contar en el mayor, en el reconteo y al aplicar.
        // No cambia el stock ni lo contado, para poder reactivarlo.
        // @ Parametros
        //      $id -> la hoja; $idLinea -> el producto en la hoja; $idUsuario -> quien lo anula.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        return $this->cambiarConteo($id, $idLinea, $idUsuario, K_STOCKREGULARIZACION_ESTADO_CONTADO, K_STOCKREGULARIZACION_ESTADO_ANULADO, 'Se anuló el conteo de ');
    }

    public function reactivarConteo($id, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Reactivar un conteo anulado: vuelve a Contado, con lo que se contó.
        // @ Parametros
        //      Los de anularConteo().
        // @ Devolvemos
        //      Lo de anularConteo().
        return $this->cambiarConteo($id, $idLinea, $idUsuario, K_STOCKREGULARIZACION_ESTADO_ANULADO, K_STOCKREGULARIZACION_ESTADO_CONTADO, 'Se reactivó el conteo de ');
    }

    private function cambiarConteo($id, $idLinea, $idUsuario, $de, $a, $mensaje)
    {
        // @ Objetivo
        // Lo de anularConteo() y reactivarConteo(): la transacción.
        // @ Parametros
        //      Los de anularConteo(); $de y $a -> el estado en que tiene que estar y al que pasa; $mensaje -> el paso de la
        //      incidencia, al que se añade el producto.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $transaccion = $this->empezarTransaccion();
        $detalle = '';
        try {
            $trabajo = $this->escribirCambiarConteo($id, $idLinea, $idUsuario, $de, $a, $mensaje);
        } catch (Throwable $e) {
            $trabajo = false;
            $detalle = $e->getMessage();
        }
        return $this->terminarTransaccion($transaccion, $trabajo, $detalle);
    }

    private function escribirCambiarConteo($id, $idLinea, $idUsuario, $de, $a, $mensaje)
    {
        // @ Objetivo
        // Las escrituras de cambiarConteo(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de cambiarConteo().
        // @ Devolvemos
        //      array ['ok' => true], un rechazo, o false si falla una escritura.
        // Se bloquean la línea y su hoja, como al aplicar: las dos cosas a la vez no se cruzan
        $filas = $this->consulta(
            'SELECT r.estado, h.estado AS estadoHoja, h.idIncidencia, a.articulo_name FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
            . ' JOIN articulos a ON a.idArticulo = r.idArticulo WHERE r.id = ? AND h.id = ? FOR UPDATE',
            array((int) $idLinea, (int) $id)
        );
        $aplicado = $this->consulta(
            'SELECT id FROM stocksRegularizacion WHERE idConteo = ? AND estado IN (?, ?) FOR UPDATE',
            array((int) $idLinea, K_STOCKREGULARIZACION_ESTADO_ACTIVO, K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO)
        );
        if (empty($filas['datos']) || $filas['datos'][0]['estadoHoja'] !== self::HOJA_CONTADA || $filas['datos'][0]['estado'] !== $de) {
            $respuesta = $this->rechazo('La hoja cambió: ábrela otra vez.');
        } elseif (!empty($aplicado['datos'])) {
            $respuesta = $this->rechazo('Ese conteo está aplicado al stock: no se puede anular.');
        } else {
            $linea = $filas['datos'][0];
            $cambiada = $this->consultaDML('UPDATE stocksRegularizacion SET estado = ?, actualizado_en = NOW() WHERE id = ?', array($a, (int) $idLinea));
            $respuesta = false;
            if ($cambiada !== false && $this->modificada($id, $idUsuario)
                && $this->anotarEnLaIncidenciaDeLaHoja($linea, $mensaje . $linea['articulo_name'] . '.', $idUsuario)) {
                $respuesta = array('ok' => true);
            }
        }
        return $respuesta;
    }

    public function deshacerAnulacion($id, $razon, $idUsuario)
    {
        // @ Objetivo
        // Deshacer la anulación de una hoja: vuelve al estado en que estaba, que dicen sus propios datos
        // —con un producto contado, o con su conteo anulado, Contada (no se termina una hoja sin contar nada); con hora de inicio, En conteo; si no,
        // En creación—, y la razón, obligatoria, reabre su incidencia. Solo cambia la cabecera.
        // No se deshace la de una hoja con todos sus productos en Borrado, que ya no guardan cómo estaban, ni la que
        // volvería a estar abierta junto a otra hoja abierta del mismo pedido.
        // @ Parametros
        //      $id -> la hoja; $razon -> por qué, obligatoria; $idUsuario -> quien la deshace.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $razon = trim((string) $razon);
        $hoja = $this->leerHoja($id);
        $motivo = '';
        if ($razon === '') {
            $motivo = 'Escribe por qué se deshace la anulación.';
        } elseif ($hoja === null || $hoja['estado'] !== self::HOJA_ANULADA) {
            $motivo = 'Solo se deshace la anulación de una hoja anulada.';
        }
        $estado = self::HOJA_EN_CREACION;
        if ($motivo === '') {
            $lineas = $this->consulta(
                'SELECT COUNT(*) AS todas, SUM(estado <> ?) AS vivas, SUM(estado IN (?, ?)) AS contadas FROM stocksRegularizacion WHERE idstocksRegularizaciont = ?',
                array(K_STOCKREGULARIZACION_ESTADO_BORRADO, K_STOCKREGULARIZACION_ESTADO_CONTADO, K_STOCKREGULARIZACION_ESTADO_ANULADO, (int) $id)
            );
            $lineas = $lineas['datos'][0];
            if ((int) $lineas['contadas'] > 0) {
                $estado = self::HOJA_CONTADA;
            } elseif (!empty($hoja['fechaInicio'])) {
                $estado = self::HOJA_EN_CONTEO;
            }
            if ((int) $lineas['todas'] > 0 && (int) $lineas['vivas'] === 0) {
                $motivo = 'Esta hoja se anuló antes de que se pudiera deshacer: sus productos ya no guardan cómo estaban.';
            }
        }
        if ($motivo === '' && $estado !== self::HOJA_CONTADA && $hoja['tipoConteo'] === self::TIPO_DE_UN_PEDIDO) {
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
                $motivo = 'El pedido ya tiene otra hoja abierta, la nº ' . (int) $otra['datos'][0]['id'] . ': anúlala antes o cuenta con ella.';
            }
        }
        if ($motivo !== '') {
            $respuesta = $this->rechazo($motivo);
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirDeshacerAnulacion($id, $idUsuario, $hoja, $estado, $razon);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirDeshacerAnulacion($id, $idUsuario, $hoja, $estado, $razon)
    {
        // @ Objetivo
        // Las escrituras de deshacerAnulacion(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de deshacerAnulacion(); $hoja la fila leída y $estado el estado al que vuelve.
        // @ Devolvemos
        //      array ['ok' => true, ..], un rechazo, o false si falla una escritura.
        $respuesta = $this->rechazo('Solo se deshace la anulación de una hoja anulada.');
        if ($this->hojaSigueEn($id, array(self::HOJA_ANULADA))) {
            $cambiada = $this->consultaDML(
                'UPDATE stocksRegularizaciont SET estado = ?, fechaModificacion = NOW(), modify_by = ? WHERE id = ? AND estado = ?',
                array($estado, (int) $idUsuario, (int) $id, self::HOJA_ANULADA)
            );
            $respuesta = false;
            if ($cambiada !== false) {
                $respuesta = array('ok' => true);
                if (!empty($hoja['idIncidencia'])) {
                    // La razón reabre la incidencia de la hoja, por el punto único de alta
                    $incidencias = new ClaseIncidencia(parent::getDbo());
                    $paso = $incidencias->addIncidencia('mod_producto', '{}', 'Se deshizo la anulación: ' . $razon, '0', (int) $hoja['idIncidencia'], false, (int) $idUsuario);
                    if (isset($paso['error'])) {
                        $respuesta = false;
                    }
                }
            }
        }
        return $respuesta;
    }

    public function reconteo($idTienda, $idUsuario, $idsHojas, $modo, $dias, $productos)
    {
        // @ Objetivo
        // Crear una hoja de reconteo, en creación, con cada producto una vez:
        //  - sin hojas, los productos cuyo último conteo de los últimos $dias días no coincide, sin los contados hoy:
        //    primero los menos contados y, a igualdad, los que llevan más tiempo sin contarse, hasta $productos;
        //  - con hojas, todas contadas: en modo 'diferencias', sus productos cuyo último conteo en ellas no coincide;
        //    en modo 'completo', todos sus productos. Sin límite: las hojas las ha elegido quien cuenta.
        // El porqué de cada producto dice su diferencia y su hoja, o que es un reconteo completo de su hoja. Las
        // incidencias de la hoja nueva y de cada hoja de origen se enlazan entre sí.
        // @ Parametros
        //      $idTienda y $idUsuario -> la tienda y quien lo crea; $idsHojas -> las hojas de origen, o ninguna;
        //      $modo -> 'diferencias' o 'completo'; $dias y $productos -> el plazo y el tope sin hojas.
        // @ Devolvemos
        //      array ['ok' => true, 'id' => ..] o ['ok' => false, 'motivo' => ..].
        $ids = $this->identificadores($idsHojas);
        $motivo = '';
        if (!in_array($modo, array('diferencias', 'completo'), true) || ($modo === 'completo' && count($ids) === 0)) {
            $motivo = 'No se sabe qué recontar: elige las diferencias o las hojas enteras.';
        }
        foreach ($ids as $idHoja) {
            $hoja = $this->leerHoja($idHoja);
            if ($motivo === '' && ($hoja === null || $hoja['estado'] !== self::HOJA_CONTADA)) {
                $como = ' no existe.';
                if ($hoja !== null) {
                    $como = ' está ' . $hoja['estado'] . '.';
                }
                $motivo = 'Solo se recuentan hojas contadas: la nº ' . $idHoja . $como;
            }
        }
        if (count($ids) === 0) {
            foreach (array('reconteo_dias' => $dias, 'reconteo_productos' => $productos) as $clave => $valor) {
                if ($motivo === '' && (!ctype_digit((string) $valor) || (int) $valor < 1 || (int) $valor > self::RANGOS_RECONTEO[$clave])) {
                    $que = 'Los productos';
                    if ($clave === 'reconteo_dias') {
                        $que = 'Los días';
                    }
                    $motivo = $que . ' del reconteo tienen que ser un número entero de 1 a ' . self::RANGOS_RECONTEO[$clave] . '.';
                }
            }
        }
        // Con un rechazo no se busca nada
        $limite = 0;
        $filas = array('datos' => array());
        if ($motivo === '' && count($ids) === 0) {
            $limite = (int) $productos;
            // Los conteos de las hojas contadas de esos días, sin los productos contados hoy: primero los menos contados y,
            // a igualdad, los que llevan más tiempo sin contarse. Los de cada producto, del más reciente al más antiguo
            $conteos = ' FROM stocksRegularizacion r JOIN stocksRegularizaciont t ON t.id = r.idstocksRegularizaciont'
                . ' WHERE r.idTienda = ? AND r.estado = ? AND t.estado = ? AND r.fechaRegularizacion >= NOW() - INTERVAL ? DAY';
            $parametros = array((int) $idTienda, K_STOCKREGULARIZACION_ESTADO_CONTADO, self::HOJA_CONTADA, (int) $dias);
            $filas = $this->consulta(
                'SELECT c.idArticulo, c.stockModif, c.idHoja FROM'
                . ' (SELECT r.id, r.idArticulo, r.stockModif, r.fechaRegularizacion, r.idstocksRegularizaciont AS idHoja' . $conteos . ') c'
                . ' JOIN (SELECT r.idArticulo, COUNT(*) AS veces, MAX(r.fechaRegularizacion) AS ultimo' . $conteos
                . ' GROUP BY r.idArticulo HAVING MAX(r.fechaRegularizacion) < CURDATE()) p ON p.idArticulo = c.idArticulo'
                . ' ORDER BY p.veces, p.ultimo, c.idArticulo, c.fechaRegularizacion DESC, c.id DESC',
                array_merge($parametros, $parametros)
            );
        } elseif ($motivo === '' && $modo === 'diferencias') {
            // Los conteos de las hojas marcadas, del más reciente al más antiguo
            $parametros = $ids;
            $parametros[] = K_STOCKREGULARIZACION_ESTADO_CONTADO;
            $filas = $this->consulta(
                'SELECT r.idArticulo, r.stockModif, r.idstocksRegularizaciont AS idHoja FROM stocksRegularizacion r'
                . ' WHERE r.idstocksRegularizaciont IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND r.estado = ?'
                . ' ORDER BY r.fechaRegularizacion DESC, r.id DESC',
                $parametros
            );
        } elseif ($motivo === '') {
            // Todos los productos de las hojas marcadas, menos los de conteo anulado, en el orden en que se marcaron y se pusieron
            foreach ($ids as $idHoja) {
                foreach ($this->leerProductos($idHoja) as $linea) {
                    if ($linea['estado'] !== K_STOCKREGULARIZACION_ESTADO_ANULADO) {
                        $filas['datos'][] = array('idArticulo' => $linea['idArticulo'], 'stockModif' => null, 'idHoja' => $idHoja);
                    }
                }
            }
        }
        $elegidos = array();
        $porQue = array();
        $vistos = array();
        $origenes = array();
        foreach ((array) $filas['datos'] as $fila) {
            $idArticulo = (int) $fila['idArticulo'];
            if (isset($vistos[$idArticulo])) {
                continue;
            }
            // De cada producto vale su primera fila: su último conteo, o su primera hoja en el reconteo completo
            $vistos[$idArticulo] = true;
            if ($modo === 'diferencias') {
                $texto = self::textoDiferencia($fila['stockModif']);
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
        if ($motivo === '' && count($elegidos) === 0) {
            $motivo = count($ids) === 0
                ? 'No hay nada que recontar. Lo contado hoy no entra: para recontarlo, marca su hoja.'
                : 'No hay nada que recontar: ningún producto de las hojas marcadas tiene diferencia.';
        }
        if ($motivo !== '') {
            $respuesta = $this->rechazo($motivo);
        } else {
            ksort($origenes);
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirReconteo($idTienda, $idUsuario, $elegidos, $porQue, $origenes, $modo);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirReconteo($idTienda, $idUsuario, $elegidos, $porQue, $origenes, $modo)
    {
        // @ Objetivo
        // Las escrituras de reconteo(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de reconteo(); $elegidos los productos, $porQue idArticulo => por qué y $origenes las hojas de origen.
        // @ Devolvemos
        //      Lo que da crear(), o false si falla.
        $respuesta = false;
        $creada = $this->crear($idTienda, $idUsuario, $elegidos, false, self::TIPO_RECONTEO, $porQue);
        if (!empty($creada['ok'])) {
            $anotado = $this->anotarElReconteo($this->leerHoja($creada['id']), $origenes, $modo, $idUsuario);
            if ($anotado) {
                $respuesta = $creada;
            }
        }
        return $respuesta;
    }

    private function anotarElReconteo($hoja, $origenes, $modo, $idUsuario)
    {
        // @ Objetivo
        // Unir en las incidencias la hoja de reconteo con cada hoja de la que viene, un paso por hoja que
        // conserva el estado y el responsable:
        //  - en la del reconteo, la hoja de origen como documento;
        //  - en la de la hoja de origen, si la tiene, el reconteo como documento; en el de desajustados, con sus productos.
        // @ Parametros
        //      $hoja -> la hoja de reconteo; $origenes -> las hojas de origen, con sus productos; $modo -> el de reconteo();
        //      $idUsuario -> quien firma los pasos.
        // @ Devolvemos
        //      (bool) false si falla un paso.
        $respuesta = true;
        $documentoReconteo = json_encode(array('vista' => 'hoja', 'idReal' => (string) (int) $hoja['id']));
        $completo = $modo === 'completo';
        foreach ($origenes as $idOrigen => $idsArticulos) {
            if (!$respuesta) {
                continue;
            }
            $documentoOrigen = json_encode(array('vista' => 'hoja', 'idReal' => (string) (int) $idOrigen));
            $enElReconteo = 'Reconteo de productos desajustados de la hoja nº ' . $idOrigen . '.';
            if ($completo) {
                $enElReconteo = 'Reconteo completo de la hoja nº ' . $idOrigen . '.';
            }
            $respuesta = $this->anotarEnIncidencia($hoja['idIncidencia'], $enElReconteo, $idUsuario, 'mod_producto', $documentoOrigen);
            $origen = $this->leerHoja($idOrigen);
            if ($completo) {
                $enElOrigen = 'Se recuenta entera en la hoja nº ' . $hoja['id'] . '.';
            } else {
                $marcas = implode(',', array_fill(0, count($idsArticulos), '?'));
                $nombres = $this->consulta(
                    'SELECT articulo_name FROM articulos WHERE idArticulo IN (' . $marcas . ') ORDER BY FIELD(idArticulo, ' . $marcas . ')',
                    array_merge($idsArticulos, $idsArticulos)
                );
                $nombres = array_column((array) $nombres['datos'], 'articulo_name');
                $ultimo = array_pop($nombres);
                $lista = $ultimo;
                if (count($nombres) > 0) {
                    $lista = implode(', ', $nombres) . ' y ' . $ultimo;
                }
                $enElOrigen = 'Se recuentan en la hoja nº ' . $hoja['id'] . ' por desajustados: ' . $lista . '.';
                if (count($idsArticulos) === 1) {
                    $enElOrigen = 'Se recuenta en la hoja nº ' . $hoja['id'] . ' por desajustado: ' . $lista . '.';
                }
            }
            if ($respuesta) {
                $idIncidencia = null;
                if (isset($origen['idIncidencia'])) {
                    $idIncidencia = $origen['idIncidencia'];
                }
                $respuesta = $this->anotarEnIncidencia($idIncidencia, $enElOrigen, $idUsuario, 'mod_producto', $documentoReconteo);
            }
        }
        return $respuesta;
    }

    public function conteosDelProducto($idArticulo, $idTienda, $fechaInicial, $fechaFinal)
    {
        // @ Objetivo
        // Los conteos de un producto para su mayor, entre las dos fechas y por su hora: los productos contados
        // de las hojas contadas de la tienda, en la hora de fin del conteo. Solo se enseñan: no entran en las cuentas.
        // Los aplicados, que sí mueven el stock, los da aplicadosDelProducto.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda; $fechaInicial y $fechaFinal -> el periodo del mayor.
        // @ Devolvemos
        //      array de filas: idHoja, tipo, fecha, contado, stockHoja —el del programa al contar—, diferencia y estado,
        //      Contado o Anulado.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $filas = $this->consulta(
                'SELECT h.id AS idHoja, h.tipoConteo AS tipo, h.fechaFinal AS fecha, r.stockFinal AS contado, r.stockActual AS stockHoja,'
                . ' r.stockFinal - r.stockActual AS diferencia, r.estado'
                . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
                . ' WHERE r.idArticulo = ? AND h.idTienda = ? AND h.estado = ? AND r.estado IN (?, ?)'
                . ' AND DATE(h.fechaFinal) >= ? AND DATE(h.fechaFinal) <= ?'
                . ' ORDER BY h.fechaFinal, r.id',
                array((int) $idArticulo, (int) $idTienda, self::HOJA_CONTADA, K_STOCKREGULARIZACION_ESTADO_CONTADO, K_STOCKREGULARIZACION_ESTADO_ANULADO,
                    (string) $fechaInicial, (string) $fechaFinal)
            );
            $respuesta = array();
            if (!empty($filas['datos'])) {
                $respuesta = $filas['datos'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function ultimosConteos($idArticulo, $idTienda)
    {
        // @ Objetivo
        // Los 15 últimos conteos de un producto para su ficha, el más reciente primero: los de conteosDelProducto(),
        // sin los anulados.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda.
        // @ Devolvemos
        //      array de filas: idHoja, fecha, contado, diferencia y estadoAplicado, el de su último aplicado o null.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $filas = $this->consulta(
                'SELECT h.id AS idHoja, h.fechaFinal AS fecha, r.stockFinal AS contado, r.stockFinal - r.stockActual AS diferencia,'
                . ' (SELECT ap.estado FROM stocksRegularizacion ap WHERE ap.idConteo = r.id ORDER BY ap.id DESC LIMIT 1) AS estadoAplicado'
                . ' FROM stocksRegularizacion r JOIN stocksRegularizaciont h ON h.id = r.idstocksRegularizaciont'
                . ' WHERE r.idArticulo = ? AND h.idTienda = ? AND h.estado = ? AND r.estado = ?'
                . ' ORDER BY h.fechaFinal DESC, r.id DESC LIMIT 15',
                array((int) $idArticulo, (int) $idTienda, self::HOJA_CONTADA, K_STOCKREGULARIZACION_ESTADO_CONTADO)
            );
            $respuesta = array();
            if (!empty($filas['datos'])) {
                $respuesta = $filas['datos'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    public function aplicadosDelProducto($idArticulo, $idTienda, $fechaInicial, $fechaFinal)
    {
        // @ Objetivo
        // Los aplicados abiertos de un producto para su mayor, entre las dos fechas y por su fecha: los mismos que
        // suma la regeneración del stock (sumaAplicadosAbiertos), con lo que queda de cada uno. Un ajuste antiguo de
        // la ficha también lo es, sin motivo. El documentado ya está en su albarán y el anulado del todo no mueve nada.
        // La fecha es la del conteo, la de fin de su hoja, y no la de aplicarlo; sin conteo, la del aplicado.
        // @ Parametros
        //      $idArticulo y $idTienda -> el producto y la tienda; $fechaInicial y $fechaFinal -> el periodo del mayor.
        // @ Devolvemos
        //      array de filas: id, fecha, cantidad —lo que queda, con su signo— y origen.
        //      O el aviso fijo en ['error'], si la base falla.
        try {
            $filas = $this->consulta(
                'SELECT ap.id, IFNULL(h.fechaFinal, ap.fechaRegularizacion) AS fecha, ap.stockModif - ap.anulado AS cantidad, ap.origen'
                . ' FROM stocksRegularizacion ap LEFT JOIN stocksRegularizacion c ON c.id = ap.idConteo'
                . ' LEFT JOIN stocksRegularizaciont h ON h.id = c.idstocksRegularizaciont'
                . ' WHERE ap.idArticulo = ? AND ap.idTienda = ? AND ap.estado = ? AND ap.idstocksRegularizaciont IS NULL'
                . ' AND DATE(IFNULL(h.fechaFinal, ap.fechaRegularizacion)) >= ? AND DATE(IFNULL(h.fechaFinal, ap.fechaRegularizacion)) <= ?'
                . ' ORDER BY fecha, ap.id',
                array((int) $idArticulo, (int) $idTienda, K_STOCKREGULARIZACION_ESTADO_ACTIVO, (string) $fechaInicial, (string) $fechaFinal)
            );
            $respuesta = array();
            if (!empty($filas['datos'])) {
                $respuesta = $filas['datos'];
            }
        } catch (Throwable $e) {
            $respuesta = $this->falloDeLectura($e);
        }
        return $respuesta;
    }

    private function modificada($id, $idUsuario)
    {
        // @ Objetivo
        // Apuntar en la hoja el último cambio y quién lo hizo, como en los albaranes.
        // @ Parametros
        //      $id -> la hoja; $idUsuario -> quien la cambió.
        // @ Devolvemos
        //      Lo que da consultaDML(): false si falla.
        return $this->consultaDML(
            'UPDATE stocksRegularizaciont SET fechaModificacion = NOW(), modify_by = ? WHERE id = ?',
            array((int) $idUsuario, (int) $id)
        ) !== false;
    }

    private function minutosDeReserva()
    {
        // @ Objetivo
        // Los minutos que un producto queda reservado a quien lo cuenta: los de la configuración del local, 10 si no hay.
        // @ Devolvemos
        //      (int) los minutos.
        $vigente = $this->configuracionConteo();
        $minutos = 10;
        if ($vigente['reserva_conteo_minutos'] > 0) {
            $minutos = $vigente['reserva_conteo_minutos'];
        }
        return $minutos;
    }

    private function condicionLibrePara()
    {
        // @ Objetivo
        // La condición de una línea que una persona puede tocar: nadie la cuenta, la cuenta ella o la reserva de otra caducó.
        // Solo vale para productos sin conteo: lo contado no está reservado. Lleva dos parámetros, que van los últimos: la
        // persona y los minutos de la reserva (minutosDeReserva()).
        // @ Devolvemos
        //      (string) la condición SQL, con sus dos `?`.
        return '(stockFinal IS NOT NULL OR idUsuarioCuenta IS NULL OR idUsuarioCuenta = ? OR cuentaDesde IS NULL'
            . ' OR cuentaDesde < DATE_SUB(NOW(), INTERVAL ? MINUTE))';
    }

    private function reservadaPorOtro($idLinea, $idUsuario)
    {
        // @ Objetivo
        // Si otra persona está contando ese producto desde el móvil, con su reserva sin caducar.
        // @ Parametros
        //      $idLinea -> el producto en la hoja; $idUsuario -> quien pregunta.
        // @ Devolvemos
        //      (bool) true si la tiene otra persona.
        $fila = $this->consulta(
            'SELECT id FROM stocksRegularizacion WHERE id = ? AND NOT ' . $this->condicionLibrePara(),
            array((int) $idLinea, (int) $idUsuario, $this->minutosDeReserva())
        );
        return !empty($fila['datos']);
    }

    private function productosEnElOrdenDeLaHoja($idHoja)
    {
        // @ Objetivo
        // Los productos sin contar de la hoja en el orden de la hoja impresa: por familia, la más concreta de cada
        // producto, y por nombre dentro de ella; los sin familia, al final.
        // @ Parametros
        //      $idHoja -> la hoja.
        // @ Devolvemos
        //      (array) las filas de los productos, en ese orden.
        $sinContar = array();
        foreach ($this->leerProductos($idHoja) as $producto) {
            if ($producto['stockFinal'] === null) {
                $sinContar[(int) $producto['idArticulo']] = $producto;
            }
        }
        $orden = array();
        if (count($sinContar) > 0) {
            $familias = $this->consulta('SELECT idFamilia, familiaNombre, familiaPadre FROM familias');
            $arbol = self::arbolFamilias((array) $familias['datos']);
            $ids = array_keys($sinContar);
            $deCada = $this->consulta(
                'SELECT idArticulo, idFamilia FROM articulosFamilias WHERE idArticulo IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                $ids
            );
            $familiasDe = array();
            foreach ((array) $deCada['datos'] as $fila) {
                $familiasDe[(int) $fila['idArticulo']][] = (int) $fila['idFamilia'];
            }
            $articulos = array();
            foreach ($sinContar as $idArticulo => $producto) {
                $suyas = array();
                if (isset($familiasDe[$idArticulo])) {
                    $suyas = $familiasDe[$idArticulo];
                }
                $articulos[] = array('idArticulo' => $idArticulo, 'articulo_name' => $producto['articulo_name'], 'familias' => $suyas);
            }
            foreach (self::agruparProductos($articulos, $arbol) as $grupo) {
                foreach ($grupo['productos'] as $articulo) {
                    $orden[] = $sinContar[$articulo['idArticulo']];
                }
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
        // @ Parametros
        //      $idHoja -> la hoja; $idUsuario -> quien cuenta; $despuesDe -> la línea de la que se viene, o 0.
        // @ Devolvemos
        //      array ok, y linea: la fila del producto con su nombre y su código de barras, o null si no queda ninguno libre.
        $hoja = $this->leerHoja($idHoja);
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            $respuesta = $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        } else {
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
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirSiguienteParaContar($candidatos, $idUsuario)
    {
        // @ Objetivo
        // Las escrituras de siguienteParaContar(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      $candidatos -> los productos libres, en orden; $idUsuario -> quien cuenta.
        // @ Devolvemos
        //      array ['ok' => true, 'linea' => ..], o false si falla.
        // El primero libre se reserva; los demás ya no se miran
        $respuesta = array('ok' => true, 'linea' => null);
        foreach ($candidatos as $candidato) {
            if ($respuesta === false || $respuesta['linea'] !== null) {
                continue;
            }
            // Con la fila bloqueada: si otro móvil la cogió entre medias, la lee ya reservada y pasa a la siguiente.
            $libre = $this->consulta(
                'SELECT id FROM stocksRegularizacion WHERE id = ? AND estado = ? AND stockFinal IS NULL AND ' . $this->condicionLibrePara() . ' FOR UPDATE',
                array((int) $candidato['id'], K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR, (int) $idUsuario, $this->minutosDeReserva())
            );
            if (!empty($libre['datos'])) {
                $reservada = $this->consultaDML(
                    'UPDATE stocksRegularizacion SET idUsuarioCuenta = ?, cuentaDesde = NOW() WHERE id = ?',
                    array((int) $idUsuario, (int) $candidato['id'])
                );
                if ($reservada === false) {
                    $respuesta = false;
                } else {
                    $codigo = $this->consulta('SELECT codBarras FROM articulosCodigoBarras WHERE idArticulo = ? ORDER BY idArticulo LIMIT 1', array((int) $candidato['idArticulo']));
                    $candidato['codBarras'] = '';
                    if (!empty($codigo['datos'])) {
                        $candidato['codBarras'] = $codigo['datos'][0]['codBarras'];
                    }
                    $respuesta['linea'] = $candidato;
                }
            }
        }
        return $respuesta;
    }

    public function saltarConteo($idHoja, $idLinea, $idUsuario)
    {
        // @ Objetivo
        // Saltar un producto: se libera su reserva y queda sin contar. Lo que otra persona está contando no se toca.
        // @ Parametros
        //      $idHoja -> la hoja; $idLinea -> el producto; $idUsuario -> quien cuenta.
        // @ Devolvemos
        //      array ['ok' => true] o un rechazo ['ok' => false, 'motivo' => ..].
        $hoja = $this->leerHoja($idHoja);
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            $respuesta = $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        } else {
            $liberada = $this->consultaDML(
                'UPDATE stocksRegularizacion SET idUsuarioCuenta = NULL, cuentaDesde = NULL WHERE id = ? AND idstocksRegularizaciont = ? AND stockFinal IS NULL AND ' . $this->condicionLibrePara(),
                array((int) $idLinea, (int) $idHoja, (int) $idUsuario, $this->minutosDeReserva())
            );
            $respuesta = $liberada === false ? $this->rechazo('No se pudo saltar el producto.') : array('ok' => true);
        }
        return $respuesta;
    }

    public function guardarConteo($idHoja, $idLinea, $cantidad, $idUsuario, $idTienda, $confirmado)
    {
        // @ Objetivo
        // Guardar lo contado de un producto desde el móvil, en el momento: la cantidad que la persona anotó, el stock que lee
        // el servidor ahora y la hora. Sin cantidad no se guarda nada: un campo vacío no es un 0. Si el producto ya tenía
        // conteo no se pisa: se avisa, y si se confirma se guarda el nuevo y se conserva el anterior.
        // @ Parametros
        //      $idHoja -> la hoja; $idLinea -> el producto; $cantidad -> lo anotado; $idUsuario y $idTienda -> quien cuenta y su tienda;
        //      $confirmado -> si se guarda encima de un conteo que ya constaba.
        // @ Devolvemos
        //      array ok; si ya constaba, ok false con yaConstaba: quien, cuando y cantidad.
        $hoja = $this->leerHoja($idHoja);
        $valor = str_replace(',', '.', trim((string) $cantidad));
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            $respuesta = $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        } elseif ($valor === '' || !is_numeric($valor) || (float) $valor < 0) {
            $respuesta = $this->rechazo('Anota lo contado: un número, cero o más.');
        } else {
            $transaccion = $this->empezarTransaccion();
            $detalle = '';
            try {
                $trabajo = $this->escribirGuardarConteo($hoja, $idHoja, $idLinea, $valor, $idUsuario, $idTienda, $confirmado);
            } catch (Throwable $e) {
                $trabajo = false;
                $detalle = $e->getMessage();
            }
            $respuesta = $this->terminarTransaccion($transaccion, $trabajo, $detalle);
        }
        return $respuesta;
    }

    private function escribirGuardarConteo($hoja, $idHoja, $idLinea, $valor, $idUsuario, $idTienda, $confirmado)
    {
        // @ Objetivo
        // Las escrituras de guardarConteo(), dentro de la transacción que abre: un false o un rechazo la deshacen.
        // @ Parametros
        //      Los de guardarConteo(); $hoja la fila leída y $valor la cantidad comprobada.
        // @ Devolvemos
        //      array ['ok' => true], la respuesta con yaConstaba, un rechazo, o false si falla.
        $filas = $this->consulta(
            'SELECT r.*, u.nombre AS quien FROM stocksRegularizacion r LEFT JOIN usuarios u ON u.id = r.idUsuarioCuenta'
            . ' WHERE r.id = ? AND r.idstocksRegularizaciont = ? AND r.estado = ? FOR UPDATE',
            array((int) $idLinea, (int) $idHoja, K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR)
        );
        $linea = null;
        $quien = 'otra persona';
        if (!empty($filas['datos'])) {
            $linea = $filas['datos'][0];
            if ($linea['quien'] !== null) {
                $quien = $linea['quien'];
            }
        }
        if ($linea === null) {
            $respuesta = $this->rechazo('Ese producto no está entre los que se cuentan en la hoja.');
        } elseif ($linea['stockFinal'] === null && $this->reservadaPorOtro($idLinea, $idUsuario)) {
            $respuesta = $this->rechazo('Otra persona está contando ese producto.');
        } elseif ($linea['stockFinal'] !== null && !$confirmado) {
            $respuesta = array(
                'ok' => false,
                'motivo' => 'Ese producto ya estaba contado.',
                'yaConstaba' => array(
                    'quien' => $quien,
                    'cuando' => $linea['fechaConteo'],
                    'cantidad' => (float) $linea['stockFinal'],
                ),
            );
        } else {
            $anterior = $linea['conteoAnterior'];
            if ($linea['stockFinal'] !== null) {
                $anterior = trim((string) $linea['conteoAnterior'] . "\n" . $linea['fechaConteo'] . ' | ' . $quien
                    . ' | contado ' . (float) $linea['stockFinal'] . ' | stock ' . (float) $linea['stockActual']);
            }
            $stock = $this->consulta('SELECT stockOn FROM articulosStocks WHERE idArticulo = ? AND idTienda = ?', array((int) $linea['idArticulo'], (int) $idTienda));
            $stockAhora = 0;
            if (!empty($stock['datos'])) {
                $stockAhora = (float) $stock['datos'][0]['stockOn'];
            }
            $guardada = $this->consultaDML(
                // La hora en que se abrió la tarjeta se queda: con la de ahora, da el rato en que se contó
                'UPDATE stocksRegularizacion SET stockActual = ?, stockFinal = ?, fechaConteo = NOW(), idUsuarioCuenta = ?,'
                . ' conteoAnterior = ?, actualizado_en = NOW() WHERE id = ?',
                array($stockAhora, (float) $valor, (int) $idUsuario, (string) $anterior, (int) $idLinea)
            );
            $respuesta = false;
            if ($guardada !== false) {
                // El primer conteo pasa la hoja a «En conteo», y su incidencia lo anota; la hora de fin es la
                // del último conteo.
                if ($hoja['estado'] === self::HOJA_EN_CREACION) {
                    $estado = $this->consultaDML('UPDATE stocksRegularizaciont SET estado = ?, fechaInicio = NOW(), fechaFinal = NOW(), fechaModificacion = NOW(), modify_by = ? WHERE id = ?', array(self::HOJA_EN_CONTEO, (int) $idUsuario, (int) $idHoja));
                    if ($estado !== false) {
                        $anotado = $this->anotarEnLaIncidenciaDeLaHoja($hoja, 'Conteo empezado con tarjetas.', $idUsuario);
                        if (!$anotado) {
                            $estado = false;
                        }
                    }
                } else {
                    $estado = $this->consultaDML('UPDATE stocksRegularizaciont SET fechaFinal = NOW(), fechaModificacion = NOW(), modify_by = ? WHERE id = ?', array((int) $idUsuario, (int) $idHoja));
                }
                if ($estado !== false) {
                    $respuesta = array('ok' => true);
                }
            }
        }
        return $respuesta;
    }

    public function imagenDelProducto($idArticulo)
    {
        // @ Objetivo
        // La imagen del producto, que pide el servidor a la web de la tienda por su código de barras: es una ayuda y puede
        // faltar. Solo vale si la búsqueda da un único producto. Sin configuración, sin imagen o ante cualquier fallo, vacía.
        // El token no sale de aquí.
        // @ Parametros
        //      $idArticulo -> el producto.
        // @ Devolvemos
        //      (string) la dirección de la imagen, o ''.
        $imagen = '';
        $url = $this->urlDeLaImagen($idArticulo);
        if ($url !== '') {
            $imagen = $this->imagenDeLaRespuesta($this->pedirALaWeb($url));
        }
        return $imagen;
    }

    private function urlDeLaImagen($idArticulo)
    {
        // @ Objetivo
        // La dirección que se pide a la web por la imagen de un producto, con su EAN y el token del local. Vacía sin
        // dirección o sin token, o si el producto no tiene código de barras.
        // @ Parametros
        //      $idArticulo -> el producto.
        // @ Devolvemos
        //      (string) la dirección, o ''.
        $configuracion = $this->configuracionConteo();
        $url = trim($configuracion['imagenes_url']);
        $token = trim($configuracion['imagenes_token']);
        $direccion = '';
        if ($url !== '' && $token !== '') {
            $codigo = $this->consulta('SELECT codBarras FROM articulosCodigoBarras WHERE idArticulo = ? ORDER BY idArticulo LIMIT 1', array((int) $idArticulo));
            if (!empty($codigo['datos'])) {
                $ean = $codigo['datos'][0]['codBarras'];
                $parametros = array(substr(md5(date('Y-m-d')), 0, 16) => $token, 'section' => $ean, 'keyword' => $ean);
                $direccion = rtrim($url, '/') . '/results,1-4?' . http_build_query($parametros);
            }
        }
        return $direccion;
    }

    private function imagenDeLaRespuesta($respuesta)
    {
        // @ Objetivo
        // La imagen que trae la respuesta de la web: solo si da un único producto; vacía ante cualquier otra cosa.
        // @ Parametros
        //      $respuesta -> lo que dio la web, o false.
        // @ Devolvemos
        //      (string) la dirección de la imagen, o ''.
        $imagen = '';
        $datos = is_string($respuesta) ? json_decode($respuesta, true) : null;
        if (is_array($datos) && isset($datos['products']) && is_array($datos['products']) && count($datos['products']) === 1
            && isset($datos['products'][0]['image']) && is_string($datos['products'][0]['image'])) {
            $imagen = $datos['products'][0]['image'];
        }
        return $imagen;
    }

    public function imagenesDeLaHoja($idHoja, $ids = null, $idTienda = null)
    {
        // @ Objetivo
        // La precarga de las imágenes al contar con tarjetas. Sin $ids, los productos sin contar de la hoja en el orden
        // de las tarjetas, sin tocar la web. Con $ids —hasta 10, y solo los que son productos de la hoja—, la imagen de
        // cada uno, pedida a la web de 4 en 4; la que falla va vacía y no impide las demás. Solo lee: no reserva ni
        // cambia nada. $idTienda, si llega, tiene que ser la de la hoja.
        // @ Parametros
        //      $idHoja -> la hoja; $ids -> los productos cuya imagen se pide; $idTienda -> la tienda de quien pide.
        // @ Devolvemos
        //      array ok y productos (los identificadores) o imagenes (identificador => dirección), o el motivo.
        $hoja = $this->leerHoja($idHoja);
        if ($hoja === null || ($hoja['estado'] !== self::HOJA_EN_CREACION && $hoja['estado'] !== self::HOJA_EN_CONTEO)) {
            $respuesta = $this->rechazo('Solo se cuenta una hoja en creación o en conteo.');
        } elseif ($idTienda !== null && (int) $hoja['idTienda'] !== (int) $idTienda) {
            $respuesta = $this->rechazo('Esa hoja es de otra tienda.');
        } elseif ($ids === null) {
            $orden = array();
            foreach ($this->productosEnElOrdenDeLaHoja($idHoja) as $producto) {
                $orden[] = (int) $producto['idArticulo'];
            }
            // Si el local tiene imágenes configuradas, para que el navegador sepa si hay algo que esperar; sin dar la
            // dirección ni el token
            $configuracion = $this->configuracionConteo();
            $conImagenes = trim($configuracion['imagenes_url']) !== '' && trim($configuracion['imagenes_token']) !== '';
            $respuesta = array('ok' => true, 'productos' => $orden, 'conImagenes' => $conImagenes);
        } else {
            $deLaHoja = array();
            foreach ($this->leerProductos($idHoja) as $producto) {
                $deLaHoja[(int) $producto['idArticulo']] = true;
            }
            $pedidos = array();
            foreach (array_slice($this->identificadores($ids), 0, 10) as $idArticulo) {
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
            foreach ($this->pedirVariasALaWeb($direcciones) as $idArticulo => $respuestaWeb) {
                $imagenes[$idArticulo] = $this->imagenDeLaRespuesta($respuestaWeb);
            }
            $respuesta = array('ok' => true, 'imagenes' => $imagenes);
        }
        return $respuesta;
    }

    private function pedirVariasALaWeb($urls)
    {
        // @ Objetivo
        // Pedir varias direcciones a la web, de 4 en 4 para no saturarla: cada grupo, a la vez. Da la respuesta de cada
        // una con su clave, o false si no respondió.
        // @ Parametros
        //      $urls -> clave => dirección.
        // @ Devolvemos
        //      (array) clave => respuesta, o false.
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
                $respuestas[$clave] = false;
                if (isset($hechas[$clave])) {
                    $respuestas[$clave] = $hechas[$clave];
                }
            }
        }
        return $respuestas;
    }

    private function pedirGrupoALaWeb($grupo)
    {
        // @ Objetivo
        // Pedir a la vez un grupo de direcciones, con tres segundos de tiempo máximo cada una.
        // @ Parametros
        //      $grupo -> clave => dirección, hasta 4.
        // @ Devolvemos
        //      (array) clave => respuesta, o false.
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
        // @ Parametros
        //      $url -> la dirección.
        // @ Devolvemos
        //      (string) la respuesta, o false.
        if (is_callable($this->respuestaWeb)) {
            $respuesta = call_user_func($this->respuestaWeb, $url);
        } else {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_setopt($ch, CURLOPT_USERAGENT, 'TPVFox');
            $respuesta = curl_exec($ch);
            $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($codigo !== 200) {
                $respuesta = false;
            }
        }
        return $respuesta;
    }

    public static function cantidad($cantidad)
    {
        // @ Objetivo
        // Una cantidad de un conteo sin ceros de más: 7, 2,5 o 0,125.
        // @ Parametros
        //      $cantidad -> el número.
        // @ Devolvemos
        //      (string) con coma y hasta tres decimales.
        return rtrim(rtrim(number_format((float) $cantidad, 3, ',', ''), '0'), ',');
    }

    public static function textoDiferencia($diferencia)
    {
        // @ Objetivo
        // La diferencia de un conteo, con palabras: «Faltan 2», «Sobran 1» o «Coincide».
        // @ Parametros
        //      $diferencia -> contado menos stock, o null si no se contó.
        // @ Devolvemos
        //      (string) el texto; vacío con null.
        $respuesta = '';
        if ($diferencia !== null) {
            $diferencia = (float) $diferencia;
            $respuesta = 'Coincide';
            if ($diferencia <= -0.0005) {
                $respuesta = 'Faltan ' . self::cantidad(abs($diferencia));
            } elseif ($diferencia >= 0.0005) {
                $respuesta = 'Sobran ' . self::cantidad($diferencia);
            }
        }
        return $respuesta;
    }

    public static function arbolFamilias($familias)
    {
        // @ Objetivo
        // El árbol de las familias en el orden en que se recorre: cada familia antes que sus subfamilias, y las
        // hermanas por nombre. Una familia cuyo padre no existe cuelga de arriba.
        // @ Parametros
        //      $familias -> array de filas con idFamilia, familiaNombre y familiaPadre.
        // @ Devolvemos
        //      array idFamilia => nombre, ruta (de la de arriba a ella, «Verdura › Hoja»), nivel (0 la de arriba) y orden
        //      (su puesto al recorrer el árbol).
        $existe = array();
        foreach ($familias as $familia) {
            $existe[(int) $familia['idFamilia']] = true;
        }
        $hijos = array();
        foreach ($familias as $familia) {
            $padre = 0;
            if (isset($existe[(int) $familia['familiaPadre']])) {
                $padre = (int) $familia['familiaPadre'];
            }
            $hijos[$padre][] = $familia;
        }
        return self::ramaDelArbol($hijos, 0, 0, '', array());
    }

    private static function ramaDelArbol($hijos, $padre, $nivel, $rutaPadre, $arbol)
    {
        // @ Objetivo
        // Añadir al árbol las hijas de una familia, por nombre, cada una seguida de las suyas.
        // @ Parametros
        //      $hijos -> idFamilia del padre => sus filas; $padre, $nivel y $rutaPadre -> la familia de la que cuelgan;
        //      $arbol -> el árbol hasta ahora.
        // @ Devolvemos
        //      (array) el árbol con la rama añadida.
        if (isset($hijos[$padre])) {
            $nombres = array();
            foreach ($hijos[$padre] as $posicion => $familia) {
                $nombres[$posicion] = mb_strtolower($familia['familiaNombre']);
            }
            asort($nombres, SORT_STRING);
            foreach (array_keys($nombres) as $posicion) {
                $familia = $hijos[$padre][$posicion];
                $id = (int) $familia['idFamilia'];
                $ruta = $familia['familiaNombre'];
                if ($rutaPadre !== '') {
                    $ruta = $rutaPadre . ' › ' . $familia['familiaNombre'];
                }
                $arbol[$id] = array('nombre' => $familia['familiaNombre'], 'ruta' => $ruta, 'nivel' => $nivel, 'orden' => count($arbol));
                $arbol = self::ramaDelArbol($hijos, $id, $nivel + 1, $ruta, $arbol);
            }
        }
        return $arbol;
    }

    public static function familiaDelProducto($idsFamilias, $arbol)
    {
        // @ Objetivo
        // La familia en la que sale un producto en la hoja: la más concreta de las suyas —la de más nivel— y, entre
        // varias del mismo nivel, la primera del árbol.
        // @ Parametros
        //      $idsFamilias -> las familias del producto; $arbol -> el de arbolFamilias().
        // @ Devolvemos
        //      (int) la familia, o null sin ninguna que exista.
        $elegida = null;
        foreach ($idsFamilias as $id) {
            $id = (int) $id;
            if (!isset($arbol[$id])) {
                continue;
            }
            if ($elegida === null
                || $arbol[$id]['nivel'] > $arbol[$elegida]['nivel']
                || ($arbol[$id]['nivel'] === $arbol[$elegida]['nivel'] && $arbol[$id]['orden'] < $arbol[$elegida]['orden'])) {
                $elegida = $id;
            }
        }
        return $elegida;
    }

    public static function agruparProductos($productos, $arbol)
    {
        // @ Objetivo
        // Los productos de la hoja, en grupos por familia: cada producto una vez, en su familia más concreta; los
        // grupos en el orden del árbol, los productos por nombre, y los que no tienen familia al final.
        // @ Parametros
        //      $productos -> array de filas con idArticulo, articulo_name y familias (sus idFamilia);
        //      $arbol -> el de arbolFamilias().
        // @ Devolvemos
        //      array de grupos: familia (su ruta, «Verdura › Hoja», o «Sin familia») y productos.
        $porFamilia = array();
        $sinFamilia = array();
        foreach ($productos as $producto) {
            $id = self::familiaDelProducto($producto['familias'], $arbol);
            if ($id === null) {
                $sinFamilia[] = $producto;
            } else {
                $porFamilia[$id][] = $producto;
            }
        }
        $ordenes = array();
        foreach (array_keys($porFamilia) as $id) {
            $ordenes[$id] = $arbol[$id]['orden'];
        }
        asort($ordenes);
        $grupos = array();
        foreach (array_keys($ordenes) as $id) {
            $grupos[] = array('familia' => $arbol[$id]['ruta'], 'productos' => self::porNombre($porFamilia[$id]));
        }
        if (count($sinFamilia) > 0) {
            $grupos[] = array('familia' => 'Sin familia', 'productos' => self::porNombre($sinFamilia));
        }
        return $grupos;
    }

    private static function porNombre($productos)
    {
        // @ Objetivo
        // Los productos ordenados por su nombre, sin distinguir mayúsculas.
        // @ Parametros
        //      $productos -> array de filas con articulo_name.
        // @ Devolvemos
        //      (array) las mismas filas, en ese orden.
        $nombres = array();
        foreach ($productos as $posicion => $producto) {
            $nombres[$posicion] = mb_strtolower($producto['articulo_name']);
        }
        asort($nombres, SORT_STRING);
        $ordenados = array();
        foreach (array_keys($nombres) as $posicion) {
            $ordenados[] = $productos[$posicion];
        }
        return $ordenados;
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
        // @ Parametros
        //      $id -> la hoja; $estados -> los estados que valen.
        // @ Devolvemos
        //      (bool) true si sigue.
        $fila = $this->consulta('SELECT estado FROM stocksRegularizaciont WHERE id = ? FOR UPDATE', array((int) $id));
        return !empty($fila['datos']) && in_array($fila['datos'][0]['estado'], $estados, true);
    }

    private function identificadores($valores)
    {
        // @ Objetivo
        // Los identificadores de una lista que llega de fuera: cada uno como entero, sin los 0 y sin repetidos, en su orden.
        // @ Parametros
        //      $valores -> un identificador o una lista de ellos.
        // @ Devolvemos
        //      (array) los enteros.
        $ids = array();
        foreach ((array) $valores as $valor) {
            $id = (int) $valor;
            if ($id !== 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    private function falloDeLectura($fallo)
    {
        // @ Objetivo
        // Una lectura de las pantallas que no pudo leer la base: el aviso fijo para la pantalla, y el detalle, al registro.
        // @ Parametros
        //      $fallo -> la excepción de la consulta.
        // @ Devolvemos
        //      array ['error' => el aviso, ya compuesto].
        error_log('ClaseHojasConteo: no se pudo leer: ' . $fallo->getMessage());
        return array('error' => $this->montarAdvertencia('danger', 'No se pudieron leer las hojas de conteo.', 'OK'));
    }

    private function rechazo($motivo)
    {
        // @ Objetivo
        // Una operación que no se hace, con la razón para quien la pidió.
        // @ Parametros
        //      $motivo -> el texto para quien pidió la operación.
        // @ Devolvemos
        //      array ['ok' => false, 'motivo' => ..].
        return array('ok' => false, 'motivo' => $motivo);
    }
}
