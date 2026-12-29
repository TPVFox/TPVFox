<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseProveedor extends TFModelo
{

    use MontarAdvertenciaTrait;


    public $adjuntos = array(
        'facturas' => array('datos' => array()),
        'albaranes' => array('datos' => array()),
        'pedidos'  => array('datos' => array())
    );  // Los ultimos 15 movimientos de ese proveedor.
    public $arrayProveedor = array(
        'nombrecomercial'   => '',
        'razonsocial'       => '',
        'nif'               => '',
        'registro_sanitario' => '',
        'direccion'         => '',
        'telefono'          => '',
        'fax'               => '',
        'movil'             => '',
        'email'             => '',
        'estado'            => ''
    );

    // Los estados que la ficha deja elegir
    public $estados = array('Activo', 'inactivo', 'Especial');

    public function obtenerProveedores($filtro = '', $params = [])
    {
        // Function para obtener proveedores y listarlos
        //tener en cuenta el  paginado con parametros:  ,$filtro
        $sql = "Select * from proveedores " . $filtro;
        $proveedores = $this->consulta($sql, $params);
        if (!isset($proveedores['datos'])) {
            $proveedores['datos'] = array(); // mandamos array vacio.
        };
        return $proveedores['datos'];
    }

    public function contarRegistros($filtro = '', $params = [])
    {
        $proveedores = $this->obtenerProveedores($filtro, $params);
        return count($proveedores);
    }


    public function getProveedor($id)
    {
        //@Objetivo: cargar todos los datos de un proveedor
        //@Parametros:
        //id: id del proveedor
        $sql = 'SELECT * from proveedores where idProveedor=?';
        return $this->consulta($sql, array(intval($id)));
    }

    public function buscarPorNumeroONombre($texto)
    {
        // @ Objetivo:
        // Los proveedores que se piden con un texto: el de ese número o, si no lo hay, los que tienen todas sus
        // palabras en el nombre comercial o en la razón social, por nombre.
        // @ Parametros:
        //      $texto -> (string) el número o el nombre.
        // @ Devolvemos:
        //      (array) las filas de los proveedores; vacío, si no hay ninguno.
        $proveedores = array();
        if (ctype_digit($texto)) {
            $proveedores = $this->obtenerProveedores('WHERE idProveedor = ?', array(intval($texto)));
        }
        if (count($proveedores) === 0 && $texto !== '') {
            $condiciones = array();
            $params = array();
            foreach (preg_split('/\s+/', $texto) as $palabra) {
                // Los comodines de LIKE se buscan como texto
                $buscada = '%' . addcslashes($palabra, '%_\\') . '%';
                $condiciones[] = '(nombrecomercial LIKE ? OR razonsocial LIKE ?)';
                $params[] = $buscada;
                $params[] = $buscada;
            }
            $proveedores = $this->obtenerProveedores('WHERE ' . implode(' AND ', $condiciones) . ' ORDER BY nombrecomercial, idProveedor', $params);
        }
        return $proveedores;
    }

    public function documentosDelEjercicio($idProveedor)
    {
        // @ Objetivo:
        // Contar los pedidos, albaranes y facturas del proveedor, también los temporales, en esta base: la
        // del ejercicio en curso.
        // @ Devolvemos:
        // (array) nombre del documento => cantidad, solo los que tiene.
        $tablas = array(
            'pedido' => 'pedprot',
            'pedido temporal' => 'pedprotemporales',
            'albarán' => 'albprot',
            'albarán temporal' => 'albproltemporales',
            'factura' => 'facprot',
            'factura temporal' => 'facproltemporales'
        );
        $documentos = array();
        foreach ($tablas as $nombre => $tabla) {
            $respuesta = $this->consulta('SELECT COUNT(*) AS cantidad FROM ' . $tabla . ' WHERE idProveedor = ?', array(intval($idProveedor)));
            $cantidad = isset($respuesta['datos'][0]['cantidad']) ? intval($respuesta['datos'][0]['cantidad']) : 0;
            if ($cantidad > 0) {
                $documentos[$nombre] = $cantidad;
            }
        }
        return $documentos;
    }

    public function productosConMovimientos($idsArticulos)
    {
        // @ Objetivo:
        // De unos productos, los que tienen algún movimiento en el ejercicio —esta base—: una línea de un
        // ticket activa, de un albarán de venta o de un albarán de compra, como los cuenta el mayor.
        // @ Devolvemos:
        // (array) los números de los productos con movimientos.
        $ids = array_values(array_unique(array_map('intval', $idsArticulos)));
        if (count($ids) === 0) {
            return array();
        }
        $marcas = implode(', ', array_fill(0, count($ids), '?'));
        $sql = 'SELECT idArticulo FROM ticketslinea WHERE estadoLinea = \'Activo\' AND idArticulo IN (' . $marcas . ')'
            . ' UNION SELECT idArticulo FROM albclilinea WHERE idArticulo IN (' . $marcas . ')'
            . ' UNION SELECT idArticulo FROM albprolinea WHERE idArticulo IN (' . $marcas . ')';
        $respuesta = $this->consulta($sql, array_merge($ids, $ids, $ids));
        return array_map('intval', array_column($respuesta['datos'] ?? array(), 'idArticulo'));
    }

    public function relacionesConProductos($idProveedor)
    {
        // @ Objetivo:
        // Los productos de los que el proveedor es el principal, y sus relaciones con productos —costes y
        // referencias—, sean o no el principal.
        // @ Devolvemos:
        // (array) 'principales' => lista de productos, 'relaciones' => lista de costes y referencias.
        $principales = $this->consulta('SELECT idArticulo, articulo_name FROM articulos WHERE idProveedor = ?', array(strval(intval($idProveedor))));
        $relaciones = $this->consulta('SELECT idArticulo, crefProveedor, coste FROM articulosProveedores WHERE idProveedor = ?', array(intval($idProveedor)));
        return array(
            'principales' => $principales['datos'] ?? array(),
            'relaciones' => $relaciones['datos'] ?? array()
        );
    }

    public function limpiarProveedor($idProveedor, $conexion, $CIncidencia)
    {
        // @ Objetivo:
        // Dejar el proveedor como un hueco disponible: sin relación con los productos, sin sus datos,
        // inactivo, «Baja», «Hueco disponible», con una incidencia de lo quitado. Todo o nada: en una
        // transacción, que vuelve a comprobar que no tiene documentos del ejercicio.
        // @ Parametros:
        // $idProveedor -> (int) el proveedor; $conexion -> la conexión de la petición; $CIncidencia -> la
        // clase de incidencias sobre esa conexión.
        // @ Devolvemos:
        // (array) 'mensaje' con lo quitado, o 'error'.
        $id = intval($idProveedor);
        $anterior = ModeloP::usarConexion($conexion);
        $conexion->begin_transaction();
        try {
            $documentos = $this->documentosDelEjercicio($id);
            if (count($documentos) > 0) {
                throw new Exception(textoDocumentosProveedor($documentos));
            }
            $proveedor = $this->consulta('SELECT nombrecomercial, razonsocial, nif FROM proveedores WHERE idProveedor = ?', array($id));
            $relaciones = $this->relacionesConProductos($id);
            $escrituras = array(
                'UPDATE articulos SET idProveedor = NULL WHERE idProveedor = ?' => array(strval($id)),
                'DELETE FROM articulosProveedores WHERE idProveedor = ?' => array($id),
                "UPDATE proveedores SET nombrecomercial = 'Baja', razonsocial = 'Hueco disponible', nif = '', direccion = '',"
                    . " telefono = NULL, fax = NULL, movil = NULL, email = NULL, registro_sanitario = NULL, estado = 'inactivo' WHERE idProveedor = ?" => array($id)
            );
            foreach ($escrituras as $sql => $params) {
                if ($this->consultaDML($sql, $params) === false) {
                    throw new Exception('No se pudo limpiar el proveedor.');
                }
            }
            // La constancia: quién era y lo que se quitó. Si no cabe en la incidencia, los números de los productos.
            $datos = array(
                'idProveedor' => $id,
                'proveedor' => $proveedor['datos'][0] ?? array(),
                'principales' => $relaciones['principales'],
                'relaciones' => $relaciones['relaciones']
            );
            $json = json_encode($datos);
            if (strlen($json) > 10000) {
                $datos['principales'] = array_column($relaciones['principales'], 'idArticulo');
                $datos['relaciones'] = array_column($relaciones['relaciones'], 'idArticulo');
                $json = json_encode($datos);
            }
            if (strlen($json) > 10000) {
                $datos['principales'] = count($relaciones['principales']);
                $datos['relaciones'] = count($relaciones['relaciones']);
                $json = json_encode($datos);
            }
            $mensaje = 'Limpieza del proveedor ' . $id . ': ' . count($relaciones['principales']) . ' productos como principal y '
                . count($relaciones['relaciones']) . ' relaciones con productos quitadas.';
            $incidencia = $CIncidencia->addIncidencia('mod_proveedores', $json, $mensaje, '1', 0);
            if (isset($incidencia['error'])) {
                throw new Exception('No se pudo guardar la incidencia de la limpieza.');
            }
            $conexion->commit();
            $respuesta = array('mensaje' => $mensaje);
        } catch (\Throwable $e) {
            $conexion->rollback();
            $respuesta = array('error' => $e->getMessage());
        }
        ModeloP::usarConexion($anterior);
        return $respuesta;
    }

    public function getProveedorCompleto($id)
    {
        // @ Objetivo:
        // Obtener los datos de un cliente completo:
        //   - Tabla Cliente.
        //   - Obtener de ese cliente los ultimos 15 movimientos, le llamo adjuntos
        //          -Tickets
        //          -Albaranes
        //          -Facturas
        //          -Pedidos.
        if ($id > 0) {
            $ProveedorUnico = $this->getProveedor($id);
            if (!isset($ProveedorUnico['error'])) {
                if (!is_array($ProveedorUnico['datos'])) {
                    // Sin filas: se trata como una lista vacía
                    $ProveedorUnico['datos'] = array();
                }
                if (count($ProveedorUnico['datos']) > 1) {
                    // Hay mas de uno por lo que hay error grabe.
                    $mensaje = 'Para este id:' . $id . ' se encontrado ' . count($ProveedorUnico['datos']) . ' registros';
                    $ProveedorUnico['error'] = $this->montarAdvertencia('danger', $mensaje);
                } else {
                    if (count($ProveedorUnico['datos']) === 1) {
                        $ProveedorUnico = $ProveedorUnico['datos'][0];
                        $ProveedorUnico['adjuntos'] = $this->adjuntosProveedor($id);
                    } else {
                        // No hay datos para ese id, por lo que debemos informar
                        error_log('Error al intentar obtener este proveedor:' . json_encode($ProveedorUnico));
                        $mensaje = 'Para este id:' . $id . ' no hay datos';
                        $ProveedorUnico['error'] = $this->montarAdvertencia('danger', $mensaje);
                    }
                }
            }
        } else {
            // Debe ser nuevo porque id es 0
            $ProveedorUnico = $this->arrayProveedor;
            // Tambien devolvemos los vacios de los adjuntos.
            $ProveedorUnico['adjuntos'] = $this->adjuntos;
        }
        return $ProveedorUnico;
    }

    public function getFacturas($id)
    {
        //@Objetivo: cargar todas las facturas de compras de un proveedor determinado
        //@Parametros:
        //id: id del proveedor
        $sql = 'SELECT Numfacpro  as num, Fecha as fecha, total, id , idProveedor FROM facprot WHERE idProveedor=' . $id . ' order by Numfacpro desc limit 0,15';
        return $this->consulta($sql);
    }

    public function getAlbaranes($id)
    {
        //@OBjetivo: cargar todos los albaranes de compras de un proveedor
        //@Prametros:
        //id : id del proveedor
        $sql = 'SELECT Numalbpro as num, Fecha as fecha, total , id , idProveedor  FROM albprot WHERE idProveedor=' . $id . ' order by Numalbpro desc limit 0,15';
        return $this->consulta($sql);
    }

    public function getPedidos($id)
    {
        //@Objetivo: cargar todos los pedidos de compras de un proveedor
        //@Parametros:
        //id: id del proveedor
        $sql = 'SELECT Numpedpro as num, Fecha as fecha , total, id, idProveedor  FROM pedprot WHERE idProveedor=' . $id . ' order by Numpedpro desc limit 0,15';
        return $this->consulta($sql);
    }
    public function adjuntosProveedor($id)
    {
        //@Objetivo:
        //Cargar todos los adjunto de un cliente , tickets, facturas, albaranes y pedidos
        //@Parametros:
        //id-> id del cliente

        // Obtenemos los adjuntos, si hay error devuelve array[error] ,si tene datos array['datos']

        $adjuntos = array();
        $adjuntos['facturas'] = $this->getFacturas($id);
        $adjuntos['albaranes'] = $this->getAlbaranes($id);
        $adjuntos['pedidos'] = $this->getPedidos($id);
        foreach ($adjuntos as $key => $adjunto) {
            if (isset($adjunto['error'])) {
                // Hubo un error en la consulta.
                $adjuntos[$key] = $this->montarAdvertencia('danger', $adjunto['error']);
            } else {
                if (!isset($adjunto['datos'])) {
                    // No obtubo datos
                    $adjuntos[$key]['datos'] = array();
                }
            }
        }

        return $adjuntos;
    }
    public function modificarDatosProveedor($datos)
    {
        //@Objetivo: modificar los datos de un proveedor determinado
        //@Paramatros:
        //datos: datos a modificar del provvedor
        // @Devolvemos: (int) 1 si el proveedor existe y quedó con esos datos, 0 si no existe;
        // o un array con ['error'] si la sentencia falló.
        $respuesta = 0;
        $existe = $this->getProveedor($datos['idProveedor']);
        if (is_array($existe['datos']) && count($existe['datos']) === 1) {
            $sql = 'UPDATE proveedores SET nombrecomercial=?, razonsocial=?, nif=?, direccion=?, telefono=?,
            registro_sanitario=?, fax=?, movil=?, email=?, estado=? WHERE idProveedor=?';
            $valores = array(
                $datos['nombrecomercial'], $datos['razonsocial'], $datos['nif'], $datos['direccion'], $datos['telefono'],
                $datos['registro_sanitario'], $datos['fax'], $datos['movil'], $datos['email'], $datos['estado'],
                intval($datos['idProveedor'])
            );
            $consulta = $this->consultaDML($sql, $valores);
            if ($consulta === false) {
                $respuesta = array('error' => $this->montarAdvertencia('danger', 'Error al modificar el proveedor: ' . $this->getFallo()['descripcion']));
            } else {
                // Con los mismos datos que tenía no cambia ninguna fila, y no es un error
                $respuesta = 1;
            }
        }
        return $respuesta;
    }
    public function addProveedorNuevo($datos)
    {
        //@Objetivo:
        //Añadir un proveedor nuevo
        //Parametros:
        //datos del proveedor
        // @Devolvemos: (int) el número del proveedor creado, o un array con ['error'] si la sentencia falló.
        $sql = 'INSERT INTO `proveedores`( `nombrecomercial`, `razonsocial`,
		`nif`, `direccion`, `telefono`, `registro_sanitario`, `fax`, `movil`, `email`, `fecha_creado`,
		`estado`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)';
        $valores = array(
            $datos['nombrecomercial'], $datos['razonsocial'], $datos['nif'], $datos['direccion'], $datos['telefono'],
            $datos['registro_sanitario'], $datos['fax'], $datos['movil'], $datos['email'], $datos['estado']
        );
        $consulta = $this->consultaDML($sql, $valores);
        if ($consulta === false) {
            $respuesta = array('error' => $this->montarAdvertencia('danger', 'Error al crear el proveedor: ' . $this->getFallo()['descripcion']));
        } else {
            $respuesta = $consulta['insert_id'];
        }
        return $respuesta;
    }


    public function albaranesProveedoresFechas($idProveedor, $fechaIni, $fechaFin)
    {
        // @ Objetivo:
        // Obtener los albaranes de un proveedor en un intervalo de tiempo.
        $respuesta = array();
        $productos = array();
        $resumenBases = array();
        // La lista lleva todos los albaranes; los «Sin Guardar» —guardados que alguien está editando— salen
        // en ella para que no pasen desapercibidos, pero no suman en los productos ni en el desglose.
        $sql = 'SELECT Numalbpro , id, estado FROM albprot WHERE  idProveedor =' . intval($idProveedor);
        $and = '';
        if (!$fechaIni == "" & !$fechaFin == "") {
            // Hasta el final del último día: la fecha del albarán lleva su hora
            $and = ' and `Fecha` >= "' . $fechaIni . '" and `Fecha` < DATE_ADD("' . $fechaFin . '", INTERVAL 1 DAY)';
        }
        $sql = $sql . $and;
        $albaranes = $this->consulta($sql);
        if (isset($albaranes['error'])) {
            $respuesta = $albaranes;
        } else {
            $ids = 0;
            $idsQueSuman = 0;
            if (isset($albaranes['datos'])) {
                $ids = implode(', ', array_column($albaranes['datos'], 'id'));
                $guardados = array();
                foreach ($albaranes['datos'] as $albaran) {
                    if ($albaran['estado'] !== 'Sin Guardar') {
                        $guardados[] = $albaran['id'];
                    }
                }
                if (count($guardados) > 0) {
                    $idsQueSuman = implode(', ', $guardados);
                }
            }
            if ($ids == 0) {

                $respuesta['error'][] = $this->montarAdvertencia('warning', 'No hay albaranes para ese proveedor entre las fechas seleccionadas');
            } else {
                $sql = 'SELECT idalbpro, idArticulo, costeSiva ,SUM(nunidades) as totalUnidades FROM `albprolinea` WHERE idalbpro  IN(' . $idsQueSuman . ') and
                `estadoLinea` <> "Eliminado" GROUP BY idalbpro,idArticulo,costeSiva';
                $productos = $this->consulta($sql);
                if (isset($productos['error'])) {
                    $respuesta['error'][] = $this->montarAdvertencia('danger', 'Error al obtener los albaranes encontrados.<br/>'
                        . 'Error:' . $productos['error'] . '<br/>'
                        . 'Consulta:' . $productos['consulta'], '<br/>');
                } else {
                    $respuesta['productos'] = $productos['datos'];
                }
                $sql = 'SELECT i.* , t.Su_numero,t.idTienda, t.estado, t.idUsuario, sum(i.totalbase) as sumabase , sum(i.importeIva)
                as sumarIva, t.Fecha as fecha   from albproIva as i
                left JOIN albprot as t on t.id=i.idalbpro   where idalbpro
                in (' . $ids . ')  GROUP BY idalbpro ORDER BY fecha;';

                $resumenBases = $this->consulta($sql);
                if (isset($resumenBases['error'])) {
                    $respuesta['error'][] = $this->montarAdvertencia('danger', 'Error al obtener el resumen de las bases de albaranes encontrados.<br/>'
                        . 'Error:' . $resumenBases['error'] . '<br/>'
                        . 'Consulta:' . $resumenBases['consulta'], '<br/>');
                } else {
                    $respuesta['resumenBases'] = $resumenBases['datos'];
                }
                $sql = 'SELECT *, sum(importeIva) as sumiva , sum(totalbase) as sumBase from albproIva where idalbpro
                in (' . $idsQueSuman . ')  GROUP BY iva;';
                $desglose = $this->consulta($sql);
                if (isset($desglose['error'])) {
                    $respuesta['error'][] = $this->montarAdvertencia('danger', 'Error al obtener el desglose ivas de albaranes encontrados.<br/>'
                        . 'Error:' . $desglose['error'] . '<br/>'
                        . 'Consulta:' . $desglose['consulta'], '<br/>');
                } else {
                    $respuesta['desglose'] = $desglose['datos'];
                }
            }
        }
        return $respuesta;
    }


    public function SumaLineasAlbaranesProveedores($LineasProductos, $quitarIdArticulo = 'OK')
    {
        // @ Objetivo
        // Obtener un array con la suma de productos comprados con su precio coste medio de unos albaranes determinado.
        // @ Parametros:
        // $LineasProductos -> Es un array que tiene que trae :
        //          - idArticulo
        //          - costeSiva
        //          - totalUnidades
        // $quitarIdArticulo -> (string)- >'OK  para indicar si devolvemos array con key = IdArticulo o 'KO' pone autonumerico.
        // @ Devolvemos:
        //  El mismo array , cambiando:
        //       costeSiva=  cambia por coste medio de todas lineas del mismo producto.
        //       totalUnidades = cambia por la suma de todas la cantidad unidades de todas las lineas
        //  y añadiendo:
        //       num_comprados = Indica la cantidad lineas que había de ese mismo producto.
        //       coste_medio = Es un string que con 'KO' o 'OK' que indica si se calculo coste medio o no.

        $totalProductos = 0;
        $totalLineas = 0;

        $Productos = []; // inicializa tabla que aparece como resumen productos
        foreach ($LineasProductos as $producto) {
            $id_producto = $producto['idArticulo'];
            if (array_key_exists($id_producto, $Productos) == false) { // busca el indice. Si no existe lo crea con $producto
                $Productos[$id_producto] = $producto;
                $Productos[$id_producto]['costeSiva'] = $producto['costeSiva'];
                $Productos[$id_producto]['coste_medio'] = 'KO';
                $Productos[$id_producto]['totalUnidades'] = $producto['totalUnidades'];
                $Productos[$id_producto]['num_compras'] = 1;
            } else {  // Si ya existe suma las unidades y calcula el precio medio
                $total_producto = $producto['totalUnidades'] * $producto['costeSiva'];
                if ($Productos[$id_producto]['costeSiva'] !== $producto['costeSiva']) {
                    $Productos[$id_producto]['coste_medio'] = 'OK';
                    $suma = $Productos[$id_producto]['totalUnidades'] + $producto['totalUnidades'];
                    if ($suma != 0) {
                        $Productos[$id_producto]['costeSiva'] = ($Productos[$id_producto]['total_linea'] + $total_producto) / $suma;
                    }
                }
                $Productos[$id_producto]['totalUnidades'] += $producto['totalUnidades'];
                $Productos[$id_producto]['num_compras'] += 1;
            }
            $Productos[$id_producto]['total_linea'] = $Productos[$id_producto]['totalUnidades'] * $Productos[$id_producto]['costeSiva'];
        }
        // Una vez terminado, Volvemos a recorrer el array para quitar indice que pusimos como el idArticulo,
        // esto podría se opcional, ya que si queremos utilizar el array para añadir mas datos, puede ser interesante
        // poder recibirlo asi , o no.
        $respuesta = [];
        if ($quitarIdArticulo == 'OK') {
            foreach ($Productos  as $producto) {
                $respuesta[] = $producto;
            }
        } else {
            $respuesta = $Productos;
        }
        return $respuesta;
    }



    public function guardarProveedor($datosPost)
    {
        // @ Objetivo:
        // Añadir un proveedor o modificar los datos.
        // Devolver las comprobaciones ( advertencias de la comprobaciones).
        // Devolver datos nuevos o antiguos si no fue modificado.
        // estado OK o KO si fue creado o modificado (grabado).
        // @ Parametros:
        //  Array post con los datos para añadir o modificar.
        // @ Devuelve:
        // Array con :
        //     ['datos']            ->Se devuelve datos modificados o grabados en caso OK, KO se devuelve los mismos que nos mando.
        //     ['comprobaciones']   -> Advertencias de la comprobaciones.
        //     ['estado']           -> KO o OK , si fue creado o modificado.
        //     ['errores']          -> Solo se devuelve en caso KO, y se devuelve array no string.
        $respuesta = array();
        $errores   = array();
        // Eliminamos el campos de btn de ficha.
        $datosPost = $this->eliminarBtnFichaPost($datosPost);
        // Creamos array con todos los datos, ya que puede que no vengan todos.
        $datosNuevos = $this->arrayProveedor;
        foreach ($datosPost as $key => $datos) {
            // Se hace por si No vienen todos para montar array completo.
            // ya que es necesario validar todos los campos.
            $datosNuevos[$key] = $datos;
        }
        // Ahora se debería validar los datos.
        $comprobar = $this->validarDatos($datosNuevos);
        $respuesta['datos'] = $datosPost; // Por si no guarda devolvemos los mismos datos que envio.
        $respuesta['estado'] = 'KO';
        if (!isset($comprobar['errores'])) {
            if ($datosPost['idProveedor'] > 0) {
                // Cuando ya existe se modifica
                $modificar = $this->modificarDatosProveedor($datosNuevos);

                if (is_array($modificar)) {
                    // Hubo error grave.
                    $respuesta['error'] = $modificar['error'];
                } else {
                    if ($modificar <> 1) {
                        // El proveedor que se quiere modificar no existe.
                        $respuesta['error'] = 'No existe el proveedor ' . intval($datosPost['idProveedor']) . '.[ERROR:proveedor 1]';
                    } else {
                        $respuesta['datos'] = $this->getProveedorCompleto($datosPost['idProveedor']);
                        $respuesta['estado'] = 'OK';
                    }
                }
            } else {
                $guardar = $this->addProveedorNuevo($datosNuevos);
                if (is_array($guardar)) {
                    // Hubo error grave.
                    $respuesta['error'] = $guardar['error'];
                } else {
                    $respuesta['datos'] = $this->getProveedorCompleto($guardar);
                    $respuesta['estado'] = 'OK';
                }
            }
        } else {
            $respuesta['error'] = $comprobar['errores'];
        }

        $respuesta['comprobaciones'] = $comprobar['comprobaciones'];

        return $respuesta;
    }

    public function validarDatos($datos)
    {
        // @ Objetivo:
        // Hacer las validaciones y comprobaciones de los campos antes de guardar o modificar.
        // @ Parametros:
        //  $datos -> Array de campos a validar.
        // @ Devuelve:
        // Un array con:
        //    ['datos']         -> Siempre devuelve array con datos o vacio.
        //    ['errores']       -> No siempre lo tiene que devolver, solo si queremos indicar errores graves.
        //    ['comprobaciones']-> Siempre lo devolvemos , aunque se vacio, montamos warning
        $respuesta = array();
        $comprobaciones = array();
        $generales = array('tabla' => 'proveedores', 'campo_obtener' => 'idProveedor', 'limite' => 15);
        $descarte = array('idProveedor' => $datos['idProveedor']);
        // Solo el NIF y el teléfono se miran contra los demás proveedores
        $repetibles = array('nif' => $datos['nif'], 'telefono' => $datos['telefono']);
        $comprobar = $this->comprobarExisteValorCampo($generales, $repetibles, $descarte);
        foreach ($comprobar as $campo => $c) {
            if (isset($c['error'])) {
                // Hubo uno o varios errores en la consulta, es un error grave.
                $respuesta['errores'][] = $c['error'];
            } else {
                // Validamos aquí los campos que tienen valor y encontro registros iguales.
                if ($datos[$campo] <> '' && count($c['datos']) > 0) {
                    // Validamos campos que no estan vacios y tiene datos.
                    $quienes = implode(', ', array_column($c['datos'], 'idProveedor'));
                    if ($campo === 'nif') {
                        // Si existe nif otro no permito continuar grabando/modificarlo, se manda error.
                        $respuesta['errores'][] = $this->montarAdvertencia('danger', 'El NIF ' . $datos[$campo] . ' ya lo tiene el proveedor ' . $quienes);
                    }
                    if ($campo === 'telefono') {
                        // Si existe telefono envio un warning
                        $comprobaciones[] = $this->montarAdvertencia('warning', 'El teléfono ' . $datos[$campo] . ' ya lo tiene el proveedor ' . $quienes);
                    }
                }
            }
        }
        // Otras validaciones:
        if ($datos['nombrecomercial'] === '' && $datos['razonsocial'] === '') {
            // Damos error ya que no tiene sentido no cubrir cualquiera de estos campos.
            $respuesta['errores'][] = $this->montarAdvertencia('danger', 'Debe poner nombre comercial o razon social');
        }
        // El estado, uno de los que deja elegir la ficha
        if (!in_array($datos['estado'], $this->estados, true)) {
            $respuesta['errores'][] = $this->montarAdvertencia('danger', 'El estado «' . $datos['estado'] . '» no es un estado de proveedor');
        }
        // Cada dato ha de caber en su columna: si no, se dice cuál
        foreach ($this->longitudesDeLosCampos() as $campo => $longitud) {
            if (isset($datos[$campo]) && mb_strlen((string) $datos[$campo]) > $longitud) {
                $respuesta['errores'][] = $this->montarAdvertencia('danger', 'El campo ' . $campo . ' admite ' . $longitud . ' caracteres, y tiene ' . mb_strlen((string) $datos[$campo]));
            }
        }
        $respuesta['comprobaciones'] = $comprobaciones;
        return $respuesta;
    }

    public function longitudesDeLosCampos()
    {
        // @ Objetivo:
        // Los caracteres que admite cada columna de texto de la tabla de proveedores, leídos de la base.
        // @ Devolvemos:
        // (array) nombre de la columna => caracteres.
        $longitudes = array();
        $columnas = $this->consulta('SHOW COLUMNS FROM proveedores');
        if (is_array($columnas['datos'])) {
            foreach ($columnas['datos'] as $columna) {
                $tipo = $columna['Type'];
                if (strpos($tipo, 'char(') !== false) {
                    $longitudes[$columna['Field']] = intval(substr($tipo, strpos($tipo, '(') + 1));
                }
            }
        }
        return $longitudes;
    }

    public function eliminarBtnFichaPost($datos)
    {
        // Eliminamos el campos de btn de ficha.
        if (isset($datos['Guardar'])) {
            unset($datos['Guardar']);
        }
        // Si existe tb eliminamos el campo Resumen que envia el post.
        if (isset($datos['Resumen'])) {
            unset($datos['Resumen']);
        }
        return $datos;
    }

    // ------------------- METODOS COMUNES ----------------------  //
    // -  Al final de cada clase suelo poner aquellos metodos   -  //
    // - que considero que puede ser añadimos algun controlador -  //
    // - comun del core, ya que pienso son necesarios para mas  -  //
    // - modulos.                                                  //
    // ----------------------------------------------------------  //

    // public function montarAdvertencia($tipo,$mensaje){
    //     // @ Objetivo:
    //     // Montar array para error
    //     $advertencia = array ( 'tipo'    =>$tipo,
    //                       'mensaje' => $mensaje
    //                     );
    //     return $advertencia;

    // }


    public function comprobarExisteValorCampo($generales, $campos, $descarte = array())
    {
        // @Objetivo
        // Comprobar varios campos si existen con el mismo valor en algun registros de la tabla indicada.
        // Puede ser necesario que enviemos un campo con un valor para descartar, por ejemplo al modificar
        // un registro queremos descartar el propio registro.
        //
        // @Parametros
        //   $generales -> Array ( tabla         => (string) Nombre de tabla que donde buscamos,
        //                         campo_obtener => (string) nombre campo obtener,
        //                         limite        => (int) 0 ->todos, n -> trae cantidad registros
        //   $campos    -> Array de arrays [0]{ "nombre_campo' => 'valor_campo'}
        //                             ...
        //   $descarte  -> Array ( nombre_campo_descartar => Valor que vamos descartar)
        //
        //
        // @Devolvemos
        // Array => NombreCampo => Array ( 'datos'=>  Siempre se devuelve aunque sea  vacio,
        //                                 'error'=> En caso de que la consulta de un error.
        $respuesta = array();
        $descarte_limite = '';
        if ($generales['limite'] > 0) {
            $descarte_limite = ' limit 0,' . $generales['limite'];
        }
        $valores_descarte = array();
        if (count($descarte) > 0) {
            $campo_descarte = key($descarte);
            $valores_descarte[] = $descarte[$campo_descarte];
            $descarte_limite = ' AND ' . DB::ident($campo_descarte) . '<>?' . $descarte_limite;
        }
        foreach ($campos as $nombre_campo => $valor_campo) {
            // Los valores van como parámetros; los nombres de campo y de tabla, comprobados
            $sql = 'SELECT ' . DB::ident($generales['campo_obtener']) . ' FROM ' . DB::ident($generales['tabla']) . ' where ' . DB::ident($nombre_campo) . '=?' . $descarte_limite;
            $consulta = $this->consulta($sql, array_merge(array($valor_campo), $valores_descarte));

            if (isset($consulta['error'])) {
                $respuesta[$nombre_campo]['error'] = $consulta['error'];
            }
            if (!isset($consulta['datos'])) {
                // No se relamente es necesario, ya que si la consulta es correcta devuelve algo?
                $consulta['datos'] = array();
            }
            $respuesta[$nombre_campo]['datos'] = $consulta['datos'];
        }
        return $respuesta;
    }

    // obtener resumenAnualProveedor
    public function obtenerResumenAnualProveedor($idProveedor = '')
    {
        // @ Objetivo:
        // Obtener resumen anual de compras de un proveedor.
        // @ Parametros:
        //  $idProveedor -> Id del proveedor.
        //  $anio        -> Año del que queremos el resumen.
        // @ Devolvemos:
        //  Array con :
        //      ['resumen'] -> Array con resumen mensual.
        //      ['errores'] -> Array con errores si los hubo.
        $respuesta = array();
        $sql = 'SELECT * from vw_resumenProveedoresFacturas';
        if ($idProveedor != '') {
            $sql = $sql . ' where idProveedor=' . $idProveedor . ';';
        }
        $resumen = $this->consulta($sql);
        if (isset($resumen['error'])) {
            $respuesta['errores'][] = $this->montarAdvertencia('danger', 'Error al obtener el resumen anual del proveedor.<br/>'
                . 'Error:' . $resumen['error'] . '<br/>'
                . 'Consulta:' . $resumen['consulta'], '<br/>');
        } else {
            $respuesta['resumen_facturas'] = $resumen['datos'];
        }
        return $respuesta;
    }
}
