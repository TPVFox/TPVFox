<?php
require_once __DIR__ . '/../../../clases/DB.php';
// Clase base para modulo de compras.
if (!isset($URLCom) || empty($URLCom)) {
    $URLCom = dirname(dirname(dirname(__DIR__)));
}
include_once $URLCom . '/clases/articulos.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseCompras
{

    use MontarAdvertenciaTrait;

    public $db; //(Objeto) Es la conexion;
    public $affected_rows; // Numero filas que afecto la consulta, se guarda cuando hacemos una consulta.
    public $insert_id; // id del registro insertado. ( ojo.. como sabe que el campo es id)



    public function consulta($sql, $params = [])
    {
        // Realizamos la consulta a traves de la capa DB parametrizada.
        $db = $this->db;
        $smt = (new DB($db))->pquery($sql, $params);
        // Nota: pquery() devuelve get_result(): un mysqli_result en los
        // SELECT y false en los INSERT/UPDATE/DELETE correctos. Distinguimos el
        // exito de escritura (false + errno 0) del fallo real (errno != 0) para
        // conservar el contrato previo (query() devolvia true en escrituras).
        if ($smt !== false) {
            $respuesta = $smt;
        } elseif ($db->errno === 0) {
            $respuesta = true;
        } else {
            $respuesta = array();
            $respuesta['consulta'] = $sql;
            $respuesta['error'] = $db->error;
        }
        // Guardamos la filas afectadas.
        $this->affected_rows = $db->affected_rows;
        $this->insert_id = $db->insert_id;
        return $respuesta;
    }

    public function __construct($conexion)
    {
        $this->db = $conexion;
    }

    public function htmlPendientes() {}

    public function sumarIvaBases($from_where, $params = [])
    {
        //Función para sumar los ivas de un pedido
        $db = $this->db;
        // $from_where trae FROM + WHERE con placeholders (?); los valores llegan
        // ya parametrizados en $params (los llamantes no concatenan valores).
        $smt = (new DB($db))->pquery('select sum(importeIva ) as importeIva , sum(totalbase) as  totalbase ' . $from_where, $params);
        if ($result = $smt->fetch_assoc()) {
            $sumaIvasBases = $result;
        }
        return $sumaIvasBases;
    }

    public function deleteRegistrosTabla($tabla, $where = '')
    {
        //@ Objetivo:
        // Eliminar registros de una tabla y si indicamos where, pues eliminamos solo los registros de la condicion,.
        //@ Parametros:
        //   $tabla-> (string) nombre de la tabla.
        //   $where-> (string) completo where y lo queramos indicar..
        $sql = 'DELETE FROM ' . $tabla . ' ' . $where;
        $smt = $this->consulta($sql);
        return $smt;
    }

    public function SelectUnResult($tabla, $where)
    {
        $db = $this->db;
        $sql = 'SELECT * from ' . $tabla . ' where ' . $where;
        $smt = $this->consulta($sql);
        $resultado  = array();
        if (gettype($smt) === 'array') {
            $resultado['error'] = $smt['error'];
            $resultado['consulta'] = $smt['consulta'];
        } else {
            if ($result = $smt->fetch_assoc()) {
                $resultado = $result;
            }
        }
        return $resultado;
    }

    public function SelectVariosResult($tabla, $where)
    {
        $respuesta = array();
        $db = $this->db;
        $sql = 'SELECT * from ' . $tabla . ' where ' . $where;
        $smt = $this->consulta($sql);
        if (gettype($smt) === 'array') {
            // Devuelve array con error y consulta
            $respuesta = $smt;
        } else {
            while ($result = $smt->fetch_assoc()) {
                array_push($respuesta, $result);
            }
        }
        return $respuesta;
    }

    public function recalculoTotales($productos, $campo_estado = 'estado')
    {
        // @ Objetivo
        //  Recalcular los totales y desglose de los productos recibidos, igual que en ventas:
        //  cada línea sin IVA a céntimos, base por tipo, IVA una vez por tipo y total, la suma del desglose.
        // @ Parametro:
        // 	$productos (array) de objetos.
        //  $campo_estado -> (string) por compatibilidad de versiones anteriores
        $respuesta = array();
        $desglose = array();
        $subivas = 0;
        $subtotal = 0;
        // PASO A: acumular en su tipo cada línea, ya redondeada a céntimos
        foreach ($productos as $product) {
            // Comprobamos que producto es un objeto
            if (gettype($product) !== 'object') {
                // Lo convertimos en objeto, por si recibimos array.
                $product = (object)$product;
            }
            if ($product->$campo_estado === 'Activo') {
                // Solo se añade calcula los que el estado sea Activo.
                $iva     = $product->iva;
                $importe = isset($product->importe)
                    ? (float)$product->importe
                    : (float)$product->ncant * floatval($product->ultimoCoste);
                // Primero a 8 decimales: la multiplicación puede dejar un medio céntimo un poco por debajo
                $importe = round(round($importe, 8), 2);
                $desglose[$iva]['base_raw'] = ($desglose[$iva]['base_raw'] ?? 0.0) + $importe;
            }
        }
        // PASO B: calcular IVA una sola vez por tipo y redondear.
        // Se acumulan los valores YA redondeados para que base + IVA = TOTAL
        // sea exactamente lo que se muestra en pantalla (enfoque B).
        foreach ($desglose as $tipoIva => &$des) {
            $base        = round($des['base_raw'], 2);
            $iva_importe = round($base * $tipoIva / 100, 2);
            $des['base']     = number_format($base,                2, '.', '');
            $des['iva']      = number_format($iva_importe,         2, '.', '');
            $des['BaseYiva'] = number_format($base + $iva_importe, 2, '.', '');
            $subivas  += (float)$des['iva'];
            $subtotal += (float)$des['base'] + (float)$des['iva'];
        }
        unset($des);
        $respuesta['desglose'] = $desglose;
        $respuesta['subivas'] = number_format($subivas, 2, '.', '');
        $respuesta['total']   = number_format($subtotal, 2, '.', '');
        return $respuesta;
    }

    public function totalesGuardados($total, $ivas, $productos)
    {
        // @ Objetivo
        //  Los totales de un documento guardado, tal como se guardaron, sin recalcularlos.
        // @ Parametros:
        //  $total -> El total de su cabecera.
        //  $ivas -> (array) Las filas de su tabla de IVA.
        //  $productos -> Sus líneas, como en recalculoTotales(): solo se usan si no tiene desglose.
        // @ Devolvemos: lo mismo que recalculoTotales()
        if (count($ivas) === 0 || isset($ivas['error'])) {
            $respuesta = $this->recalculoTotales($productos);
        } else {
            $respuesta = array('desglose' => array());
            $subivas = 0;
            foreach ($ivas as $fila) {
                $respuesta['desglose'][number_format($fila['iva'], 2, '.', '')] = array(
                    'base'     => $fila['totalbase'],
                    'iva'      => $fila['importeIva'],
                    'BaseYiva' => number_format($fila['totalbase'] + $fila['importeIva'], 2, '.', '')
                );
                $subivas += $fila['importeIva'];
            }
            $respuesta['subivas'] = number_format($subivas, 2, '.', '');
            $respuesta['total']   = number_format($total, 2, '.', '');
        }
        return $respuesta;
    }

    public function comprobarHistoricoCoste($productos, $dedonde, $numDoc,  $idProveedor, $fecha, $idUsuario)
    {
        // Objetivo:
        //  Añade coste de ese articulo de ese proveedor.
        //  Añado a historico costes si fuera necesario,ver NOTA ***
        // [NOTA ***]
        // Se añade registro a tabla historico_precios, cuando al buscar el producto en la tabla articulosProveedores de ese
        // proveedor  la fecha actualizacion es menos a la fecha que traemos como parametro.
        $errores = array();
        $BDTpv = $this->db;
        $CArt = new Articulos($BDTpv);
        $datos = array(
            'dedonde' => $dedonde,
            'numDoc' => $numDoc,
            'tipo' => "compras"
        );
        $productos = json_decode($productos, true);
        if (count($productos) > 0) {
            foreach ($productos as $producto) {
                $buscar = $CArt->buscarReferencia($producto['idArticulo'], $idProveedor);
                if (isset($buscar['error'])) {
                    array_push(
                        $errores,
                        $this->montarAdvertencia(
                            'danger',
                            'Error en $CArt->buscarReferencia. <br>'
                                . $buscar['error'] . '<br>'
                                . $buscar['consulta']
                        )
                    );
                } else {
                    if (isset($producto['CosteAnt'])) {
                        // Cuando existe precios coste anterior, se modifica coste en articulosproveedor
                        // pero solo si la fechaActualizacion es menor a fecha (parametro)
                        $datosNuevos = array(
                            'coste' => $producto['ultimoCoste'],
                            'idArticulo' => $producto['idArticulo'],
                            'idProveedor' => $idProveedor,
                            'fecha' => $fecha,
                            'estado' => "activo"
                        );
                        if (isset($buscar['fechaActualizacion'])) {
                            if ($buscar['fechaActualizacion'] > $fecha) {
                                array_push(
                                    $errores,
                                    $this->montarAdvertencia(
                                        'warning',
                                        'La fecha de la tabla articulos proveedor es mayor que la del producto'
                                            . $producto['idArticulo']
                                    )
                                );
                            } else {
                                $mod = $CArt->modificarCosteProveedorArticulo($datosNuevos);
                                if (isset($mod['error'])) {
                                    array_push(
                                        $errores,
                                        $this->montarAdvertencia(
                                            'danger',
                                            'Error en $CAart->modificarCosteProveedorArticulo. <br/>'
                                                . $mod['error'] . '<br/>'
                                                . $mod['consulta']
                                        )
                                    );
                                }
                            }
                        }
                        if (count($errores) === 0) {
                            // Solo añado al historico si no hay errores.
                            $datos['idArticulo'] = $producto['idArticulo'];
                            $datos['antes'] = $producto['CosteAnt'];
                            $datos['nuevo'] = $producto['ultimoCoste'];
                            $datos['estado'] = "Pendiente";
                            $datos['idUsuario'] = $idUsuario;
                            $nuevoHistorico = $CArt->addHistorico($datos);
                            if (isset($nuevoHistorico['error'])) {
                                array_push(
                                    $errores,
                                    $this->montarAdvertencia(
                                        'danger',
                                        'Error en $CArt->addHistorico. <br/>'
                                            . $nuevoHistorico['error'] . '<br/>'
                                            . $nuevoHistorico['consulta']
                                    )
                                );
                            }
                        }
                    } else {
                        // Cuando no existe en tabla articulosProveedores el producto para ese proveedor.
                        // [PENDIENTE]
                        // Pienso que debemos añadir al historico tambien ese precio, para revisarlo.
                        if (!isset($buscar['idArticulo'])) {
                            $datosNuevos = array(
                                'coste' => $producto['ultimoCoste'],
                                'idArticulo' => $producto['idArticulo'],
                                'idProveedor' => $idProveedor,
                                'fecha' => $fecha,
                                'estado' => "activo",
                                'refProveedor' => ""
                            );
                            $add = $CArt->addArticulosProveedores($datosNuevos);
                            if (isset($add['error'])) {
                                array_push(
                                    $errores,
                                    $this->montarAdvertencia(
                                        'danger',
                                        'Error en $CArt->addHistorico. <br/>'
                                            . $add['error'] . '<br/>'
                                            . $add['consulta']
                                    )
                                );
                            }
                        }
                    }
                }
            }
        } else {
            array_push(
                $errores,
                $this->montarAdvertencia(
                    'danger',
                    'Error no tiene productos'
                )
            );
        }
        return $errores;
    }



    // ------------------- METODOS COMUNES ----------------------  //
    // -  Al final de cada clase suelo poner aquellos metodos   -  //
    // - que considero que puede ser añadimos algun controlador -  //
    // - comun del core, ya que pienso son necesarios para mas  -  //
    // - modulos.                                                  //
    // ----------------------------------------------------------  //
    public function obtenerDatosUsuario($id)
    {
        // @ Objetivo:
        // Obtener los datos de un usuario del id que recibe, es necesarios para obtener el nombre de
        // creadores o quienes modificaron.
        // El identificador, el usuario y el nombre: la contraseña no hace falta para enseñar quién fue
        $datosUsuario = array();
        $usuarios = (new DB($this->db))->select('SELECT id, username, nombre FROM usuarios WHERE id = ?', array(intval($id)));
        if (count($usuarios) > 0) {
            $datosUsuario = $usuarios[0];
        }
        return $datosUsuario;
    }


    // Se pasa a un trait
    // public function montarAdvertencia($tipo,$mensaje,$html='KO'){
    //     // @ Objetivo:
    //     // Montar array para error/advertencia , tb podemos devolver el html
    //     // @ Parametros
    //     //  $tipo -> (string) Indica tipo error/advertencia puede ser : danger,warning,success y info
    //     //  $mensaje -> puede ser string o array. Este ultimos es comodo por ejemplo en las cosultas.
    //     //  $html -> (string) Indicamos si queremos que devuelva html en vez del array.
    //     // @ Devolvemos
    //     //  Array ( tipo, mensaje ) o html con advertencia o error.
    //     $advertencia = array ( 'tipo'    =>$tipo,
    //                       'mensaje' => $mensaje
    //                     );
    //     if ($html === 'OK'){
    //         $advertencia = '<div class="alert alert-'.$tipo.'">'
    //                       . '<strong>'.$tipo.' </strong><br/> ';
    //                 if (is_array($mensaje)){
    //                     $p = print_r($mensaje,TRUE);
    //                     $advertencia .= '<pre>'.$p.'</pre>';
    //                 } else {
    //                     $advertencia .= $mensaje;
    //                 }
    //                 $advertencia .= '</div>';

    //     }

    //     return $advertencia;
    // }

}
