<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseSinMovimientos extends TFModelo
{
    use MontarAdvertenciaTrait;

    // De cada tipo: su tabla, su clave, su nombre, su estado de baja y las tablas que dicen que se ha usado,
    // con la columna que lo enlaza. En los productos son las líneas; en los demás, los documentos.
    const TIPOS = array(
        'productos' => array(
            'tabla' => 'articulos', 'clave' => 'idArticulo', 'nombre' => 'articulo_name', 'baja' => 'Baja',
            'documentos' => array('ticketslinea' => 'idArticulo', 'pedclilinea' => 'idArticulo', 'albclilinea' => 'idArticulo',
                'facclilinea' => 'idArticulo', 'pedprolinea' => 'idArticulo', 'albprolinea' => 'idArticulo', 'facprolinea' => 'idArticulo')
        ),
        'clientes' => array(
            'tabla' => 'clientes', 'clave' => 'idClientes', 'nombre' => 'Nombre', 'baja' => 'inactivo',
            'documentos' => array('ticketst' => 'idCliente', 'ticketstemporales' => 'idClientes', 'pedclit' => 'idCliente',
                'pedcliltemporales' => 'idCliente', 'albclit' => 'idCliente', 'albcliltemporales' => 'idCliente',
                'facclit' => 'idCliente', 'faccliltemporales' => 'idCliente')
        ),
        'proveedores' => array(
            'tabla' => 'proveedores', 'clave' => 'idProveedor', 'nombre' => 'nombrecomercial', 'baja' => 'inactivo',
            'documentos' => array('pedprot' => 'idProveedor', 'pedprotemporales' => 'idProveedor', 'albprot' => 'idProveedor',
                'albproltemporales' => 'idProveedor', 'facprot' => 'idProveedor', 'facproltemporales' => 'idProveedor')
        ),
    );

    // Lo que se puede responder para cada grupo, como sale en la pantalla
    const RESPUESTAS = array(
        'sinIndicativo' => array('nada' => 'Nada', 'poner' => 'Poner un indicativo', 'baja' => 'Dar de baja', 'eliminar' => 'Eliminar'),
        'conIndicativo' => array('nada' => 'Nada', 'cambiar' => 'Cambiarlo por otro', 'baja' => 'Dar de baja', 'eliminar' => 'Eliminar'),
        'conMovimientos' => array('dejar' => 'Dejarlo', 'quitar' => 'Quitarlo'),
    );

    const LARGO_NOMBRE = 100;
    const BYTES_ANOTACION = 9500; // Los datos de una anotación admiten 10.000

    public function comprobarRespuestas($respuestas, $puedeEliminar)
    {
        // @ Objetivo:
        // Comprobar que lo que se respondió vale para ese tipo y que no falta ningún indicativo.
        // @ Parametros:
        // $respuestas -> (array) Las de respuestasSinMovimientos().
        // $puedeEliminar -> (bool) Si el usuario puede limpiar proveedores.
        // @ Devolvemos:
        // (array) 'ok' y, si no vale, 'motivo'.
        $motivo = '';
        $formato = '/^[\p{L}0-9*#.\-]{1,10}$/u';
        $pone = $respuestas['sinIndicativo'] === 'poner' || $respuestas['conIndicativo'] === 'cambiar';
        $elimina = $respuestas['sinIndicativo'] === 'eliminar' || $respuestas['conIndicativo'] === 'eliminar';
        $buscaIndicativo = $respuestas['conIndicativo'] !== 'nada' || $respuestas['conMovimientos'] === 'quitar';

        if (!isset(self::TIPOS[$respuestas['tipo']])) {
            $motivo = 'Elige productos, clientes o proveedores.';
        }
        foreach (self::RESPUESTAS as $grupo => $opciones) {
            if (!isset($opciones[$respuestas[$grupo]])) {
                $motivo = 'Elige qué se hace con cada grupo.';
            }
        }
        if ($motivo === '' && $elimina && ($respuestas['tipo'] !== 'proveedores' || !$puedeEliminar)) {
            $motivo = 'Solo se pueden eliminar proveedores, y solo el administrador.';
        } elseif ($motivo === '' && $buscaIndicativo && $respuestas['indicativo'] === '') {
            $motivo = 'Escribe el indicativo que ya llevan.';
        } elseif ($motivo === '' && $pone && $respuestas['nuevoIndicativo'] === '') {
            $motivo = 'Escribe el indicativo que se pone.';
        }
        foreach (array('indicativo', 'nuevoIndicativo') as $campo) {
            if ($motivo === '' && $respuestas[$campo] !== '' && preg_match($formato, $respuestas[$campo]) !== 1) {
                $motivo = 'El indicativo lleva de 1 a 10 letras, números o * - # . sin espacios.';
            }
        }

        return array('ok' => $motivo === '', 'motivo' => $motivo);
    }

    public function buscar($respuestas, $tienda, $idProveedorCierre)
    {
        // @ Objetivo:
        // Buscar los que no tienen movimientos en el año, y los que llevan el indicativo y sí los tienen si se
        // va a quitar, y decidir qué se hace a cada uno. No cambia nada.
        // @ Parametros:
        // $respuestas -> (array) Las de respuestasSinMovimientos(), ya comprobadas.
        // $tienda -> (array) La de la sesión: su idTienda, para el stock, y su ano.
        // $idProveedorCierre -> (int) El del cierre de stock: sus albaranes no son un movimiento, y él no sale.
        // @ Devolvemos:
        // (array) 'datos' con una fila por cada uno, como la deja decidir(), o 'error'.
        $respuesta = array('datos' => array());
        try {
            foreach ($this->leer($respuestas, $tienda, $idProveedorCierre) as $fila) {
                // La base no distingue mayúsculas ni acentos: con movimientos, solo el que lleva justo el indicativo
                if ($fila['conMovimientos'] == 0 || $this->llevaIndicativo($fila['nombre'], $respuestas['indicativo'])) {
                    $respuesta['datos'][] = $this->decidir($fila, $respuestas, $tienda['ano']);
                }
            }
        } catch (\Throwable $e) {
            error_log('Sin movimientos: ' . $e->getMessage());
            $respuesta = array('error' => $this->montarAdvertencia('danger', 'No se pudieron buscar los que no tienen movimientos: avisa al administrador.', 'OK'));
        }

        return $respuesta;
    }

    private function leer($respuestas, $tienda, $idProveedorCierre)
    {
        // @ Objetivo:
        // Leer de la base los que no tienen movimientos y, si se va a quitar el indicativo, los que lo llevan.
        // @ Devolvemos:
        // (array) Las filas. Un fallo de la base lo recoge buscar().
        $tipo = self::TIPOS[$respuestas['tipo']];
        $clave = 't.' . $tipo['clave'];
        $columnas = $clave . ' AS id, t.' . $tipo['nombre'] . ' AS nombre, t.estado, t.fecha_creado';
        $excluidos = '';
        $paramsColumnas = array();
        $paramsExcluidos = array();

        if ($respuestas['tipo'] === 'productos') {
            $columnas .= ', IFNULL((SELECT SUM(s.stockOn) FROM articulosStocks s WHERE s.idArticulo = t.idArticulo AND s.idTienda = ?), 0) AS stock';
            $paramsColumnas[] = intval($tienda['idTienda']);
            // Una instalación puede no tener las tablas de productos relacionados
            if (!isset($this->InfoTabla('relacionesLineas', 'no')['error'])) {
                $columnas .= ", EXISTS (SELECT 1 FROM relacionesLineas r WHERE r.idArticulo = t.idArticulo AND r.estado = 'Activo') AS enRelacion";
            }
        } elseif ($respuestas['tipo'] === 'clientes') {
            // El 1 es el cliente de contado: lo usa el TPV
            $excluidos = ' WHERE t.idClientes <> 1';
        } else {
            $excluidos = " WHERE t.idProveedor <> ? AND t.razonsocial <> 'Hueco disponible'";
            $paramsExcluidos[] = intval($idProveedorCierre);
        }

        $conDocumento = array();
        foreach ($tipo['documentos'] as $tabla => $columna) {
            $condicion = 'd.' . $columna . ' = ' . $clave;
            if ($respuestas['tipo'] === 'productos') {
                $condicion .= " AND (d.estadoLinea IS NULL OR d.estadoLinea <> 'Eliminado')";
            }
            if ($tabla === 'albprolinea') {
                $condicion .= ' AND NOT EXISTS (SELECT 1 FROM albprot c WHERE c.id = d.idalbpro AND c.idProveedor = ?)';
                $paramsColumnas[] = intval($idProveedorCierre);
            }
            $conDocumento[] = 'EXISTS (SELECT 1 FROM ' . $tabla . ' d WHERE ' . $condicion . ')';
        }

        $sql = 'SELECT * FROM (SELECT ' . $columnas . ', (' . implode(' OR ', $conDocumento) . ') AS conMovimientos'
            . ' FROM ' . $tipo['tabla'] . ' t' . $excluidos . ') lista WHERE conMovimientos = 0';
        $params = array_merge($paramsColumnas, $paramsExcluidos);
        if ($respuestas['conMovimientos'] === 'quitar') {
            $sql .= ' OR nombre LIKE ?';
            $params[] = $respuestas['indicativo'] . ' %';
        }

        return (array) $this->consulta($sql . ' ORDER BY id', $params)['datos'];
    }

    private function decidir($fila, $respuestas, $ano)
    {
        // @ Objetivo:
        // Decir qué se hace a uno, según su grupo y lo respondido, y cómo queda.
        // @ Devolvemos:
        // (array) La fila con 'accion' ('nada' si no se le hace nada), 'nombreNuevo', 'estadoNuevo', 'queda',
        // 'avisos' y 'marcado'.
        $nombre = (string) $fila['nombre'];
        $avisos = array();
        $nombreNuevo = $nombre;
        $estadoNuevo = $fila['estado'];
        $queda = 'Igual';
        $lleva = $this->llevaIndicativo($nombre, $respuestas['indicativo']);
        $conStock = isset($fila['stock']) && $fila['stock'] != 0;

        if ($fila['conMovimientos'] == 1) {
            $accion = $respuestas['conMovimientos'];
        } elseif ($lleva) {
            $accion = $respuestas['conIndicativo'];
        } else {
            $accion = $respuestas['sinIndicativo'];
        }

        if ($accion === 'quitar' || $accion === 'cambiar') {
            $nombreNuevo = mb_substr($nombre, mb_strlen($respuestas['indicativo']) + 1);
        }
        if ($accion === 'poner' || $accion === 'cambiar') {
            if (!$this->llevaIndicativo($nombreNuevo, $respuestas['nuevoIndicativo'])) {
                $nombreNuevo = $respuestas['nuevoIndicativo'] . ' ' . $nombreNuevo;
            }
            if ($nombreNuevo === $nombre) {
                $accion = 'nada';
                $avisos[] = 'Ya lo lleva.';
            } elseif (mb_strlen($nombreNuevo) > self::LARGO_NOMBRE) {
                $accion = 'nada';
                $avisos[] = 'El indicativo no cabe en el nombre: no se cambia.';
            }
        } elseif ($accion === 'baja') {
            $estadoNuevo = self::TIPOS[$respuestas['tipo']]['baja'];
            if ($estadoNuevo === $fila['estado']) {
                $accion = 'nada';
                $avisos[] = 'Ya está de baja.';
            } elseif ($conStock) {
                $accion = 'nada';
                $avisos[] = 'No se da de baja.';
            }
        }

        if ($accion === 'nada') {
            $nombreNuevo = $nombre;
            $estadoNuevo = $fila['estado'];
        } elseif ($accion === 'baja') {
            $queda = 'De baja';
        } elseif ($accion === 'eliminar') {
            $queda = 'Eliminado: hueco disponible';
        } else {
            $queda = $nombreNuevo;
        }

        $marcado = $accion !== 'nada';
        if ($fila['conMovimientos'] == 0) {
            if ($conStock) {
                $avisos[] = 'Tiene stock sin ningún documento: revísalo.';
            }
            if (isset($fila['enRelacion']) && $fila['enRelacion'] == 1) {
                $avisos[] = 'Está en una relación.';
            }
            if (substr($fila['fecha_creado'], 0, 4) >= $ano) {
                $marcado = false;
                $avisos[] = 'Es de este año.';
            }
            if ($fila['estado'] === 'Especial') {
                $marcado = false;
                $avisos[] = 'Es «Especial».';
            }
        }

        $fila['accion'] = $accion;
        $fila['nombreNuevo'] = $nombreNuevo;
        $fila['estadoNuevo'] = $estadoNuevo;
        $fila['queda'] = $queda;
        $fila['avisos'] = $avisos;
        $fila['marcado'] = $marcado;

        return $fila;
    }

    private function llevaIndicativo($nombre, $indicativo)
    {
        // @ Objetivo:
        // Saber si un nombre empieza por el indicativo y un espacio.
        return $indicativo !== '' && strpos((string) $nombre, $indicativo . ' ') === 0;
    }

    public function aplicar($respuestas, $filas, $conexion, $CIncidencia)
    {
        // @ Objetivo:
        // Cambiar el nombre y el estado de unos cuantos, con su incidencia: todos o ninguno.
        // @ Parametros:
        // $respuestas -> (array) Las de respuestasSinMovimientos().
        // $filas -> (array) Las de buscar() que se cambian.
        // $conexion -> La conexión de la petición, la misma de $CIncidencia.
        // @ Devolvemos:
        // (array) 'datos' con el número de la incidencia, o 'error'.
        $tipo = self::TIPOS[$respuestas['tipo']];
        $sql = 'UPDATE ' . $tipo['tabla'] . ' SET ' . $tipo['nombre'] . ' = ?, estado = ?';
        if ($respuestas['tipo'] === 'productos') {
            $sql .= ', fecha_modificado = NOW()';
        }
        $sql .= ' WHERE ' . $tipo['clave'] . ' = ?';

        $respuesta = array();
        $anterior = ModeloP::usarConexion($conexion);
        $conexion->begin_transaction();
        try {
            foreach ($filas as $fila) {
                if ($this->consultaDML($sql, array($fila['nombreNuevo'], $fila['estadoNuevo'], intval($fila['id']))) === false) {
                    throw new Exception($this->getFallo()['descripcion']);
                }
            }
            $respuesta['datos'] = $this->guardarIncidencia($respuestas, $filas, $CIncidencia);
            $conexion->commit();
        } catch (\Throwable $e) {
            $conexion->rollback();
            error_log('Sin movimientos: ' . $e->getMessage());
            $respuesta = array('error' => $this->montarAdvertencia('danger', 'No se ha cambiado ninguno. Vuelve a buscar e inténtalo otra vez.', 'OK'));
        }
        ModeloP::usarConexion($anterior);

        return $respuesta;
    }

    private function guardarIncidencia($respuestas, $filas, $CIncidencia)
    {
        // @ Objetivo:
        // Dejar en una incidencia resuelta lo que se hizo y el nombre y el estado que tenía cada uno, en las
        // anotaciones que hagan falta. Si una no se guarda, lanza una excepción: la recoge aplicar().
        // @ Devolvemos:
        // (int) El número de la incidencia.
        $anotaciones = array(array());
        $bytes = 0;
        foreach ($filas as $fila) {
            $anterior = array('id' => intval($fila['id']), 'nombre' => $fila['nombre'], 'estado' => $fila['estado'], 'accion' => $fila['accion']);
            $largo = strlen(json_encode($anterior)) + 1;
            if ($bytes + $largo > self::BYTES_ANOTACION) {
                $anotaciones[] = array();
                $bytes = 0;
            }
            $anotaciones[count($anotaciones) - 1][] = $anterior;
            $bytes += $largo;
        }

        $numIncidencia = 0;
        foreach ($anotaciones as $indice => $anteriores) {
            $mensaje = 'Sin movimientos en el año, ' . $respuestas['tipo'] . ': ' . count($filas) . ' cambiados ('
                . ($indice + 1) . ' de ' . count($anotaciones) . ').';
            $datos = json_encode(array('respuestas' => $respuestas, 'anteriores' => $anteriores));
            $anotacion = $CIncidencia->addIncidencia('reorganizacion', $datos, $mensaje, '1', $numIncidencia);
            if (isset($anotacion['error'])) {
                throw new Exception('No se pudo guardar la incidencia.');
            }
            if ($numIncidencia === 0) {
                $leida = $this->consulta('SELECT num_incidencia FROM modulo_incidencia WHERE id = ?', array(intval($anotacion['id'])));
                $numIncidencia = intval($leida['datos'][0]['num_incidencia']);
            }
        }

        return $numIncidencia;
    }
}
