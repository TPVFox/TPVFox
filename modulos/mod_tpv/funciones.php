<?php

/*
 * @version     0.1
 * @copyright   Copyright (C) 2017 TpvOlalla de Soluciones Vigo.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @author      Ricardo Carpintero ,
 * @Descripcion Funciones en php para modulo TPV
 * */
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseArticulosStocks.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseProductos.php';


function BuscarProductos($id_input, $campoAbuscar, $busqueda, $BDTpv)
{
    // @ Objetivo:
    //  Es buscar por Referencia / Codbarras / Descripcion nombre.
    //  tanto buscamos identicos como Likes
    // @ Parametros:
    //      campoAbuscar-> indicamos que campo estamos buscando.
    //      busqueda -- string a buscar, puede contener varias palabras
    //      BDTpv-> conexion a la base datos.
    //      vuelta = 1, para buscar algo identico, si viene con 2 busca con %like% segunda llamada
    $resultado = array();
    $palabras = array();
    $products = array();

    if ($busqueda === '') {
        $resultado['Estado'] = 'NoSeBusco';
        return $resultado; // No continuamos ya que no tiene sentido.
    }

    // Limpio busqueda para evitar rotura en la consulta.
    $buscar = array(',', ';', '(', ')', '"', "'");
    $sustituir = array(' , ', ' ; ', ' ( ', ' ) ', ' ', ' ');
    $string = str_replace($buscar, $sustituir, trim($busqueda));
    $palabras = explode(' ', $string); //array de varias palabras, si las hay..

    // El campo de búsqueda es un identificador (columna): no se puede
    // parametrizar, así que se restringe a la lista de columnas permitidas.
    $columnasPermitidas = array('ac.codBarras', 'at.crefTienda', 'a.articulo_name');
    if (!in_array($campoAbuscar, $columnasPermitidas, true)) {
        $resultado['Estado'] = 'CampoNoValido';
        return $resultado;
    }

    $condLike = array();
    $paramsLike = array();
    $condIdentico = array();
    $paramsIdentico = array();

    foreach ($palabras as $key => $palabra) {
        if (trim($palabra) !== '') {
            // La palabra va como parámetro; el campo ya está en la lista blanca.
            $condLike[] = $campoAbuscar . ' LIKE ?';
            $paramsLike[] = '%' . $palabra . '%';
            $condIdentico[] = $campoAbuscar . ' = ?';
            $paramsIdentico[] = $palabra;
        } else {
            unset($palabras[$key]);
        }
    }
    $resultado['palabras'] = $palabras;

    //si vuelta es distinto de 1 es que entra por 2da vez busca %likes%
    $busquedas = array();

    if (count($palabras) > 0) {
        $busquedas[] = array('where' => implode(' and ', $condIdentico), 'params' => $paramsIdentico);
        $busquedas[] = array('where' => implode(' and ', $condLike), 'params' => $paramsLike);
    }
    $dbl = new DB($BDTpv);
    foreach ($busquedas as $key => $buscar) {
        /* Bandera ($key) nos va indicar si busco por identico o por like */
        $sql = 'SELECT a.`idArticulo` , a.`articulo_name` , a.tipo, ac.`codBarras` , ap.pvpCiva, at.crefTienda , a.`iva` '
            . ' FROM `articulos` AS a LEFT JOIN `articulosCodigoBarras` AS ac '
            . ' ON a.idArticulo = ac.idArticulo LEFT JOIN `articulosPrecios` AS ap '
            . ' ON a.idArticulo = ap.idArticulo AND ap.idTienda =1 LEFT JOIN `articulosTiendas` '
            . ' AS at ON a.idArticulo = at.idArticulo AND at.idTienda =1 WHERE ' . $buscar['where'] . ' LIMIT 0 , 30 ';
        $resultado['sql'] = $sql;
        $res = $dbl->pquery($sql, $buscar['params']);

        $resultado['Nitems'] = $res->num_rows;
        // Al ser identicos, es correcto, eso en la primera busqueda
        if ($key === 0) {
            if ($res->num_rows > 0) {
                $resultado['Estado'] = 'Correcto';
                // No volvemos a buscar posibles (LIKE)
                break;
            }
        }
        //compruebo error en consulta
        if (mysqli_error($BDTpv)) {
            $resultado['consulta'] = $sql;
            $resultado['error'] = $BDTpv->error_list;
            error_log('Error_buscar_producto:' . json_encode($resultado['error']) . '  Consulta:' . $sql);
            return $resultado;
        }
    }

    if (isset($res->num_rows)) {
        // Si existe resultado entramos.
        if ($res->num_rows > 0) {
            if (!isset($resultado['Estado']) || $resultado['Nitems'] > 1) {
                // Quiere decir que no encontro ninguno o encontro mas de uno igual, sino que encontro LIKE
                // es posible el resultado busqueda sea uno solo, pero lo hizo con LIKE
                // mostramos listado (popup) igualmente.
                $resultado['Estado'] = 'Listado';
            }
        } else {
            if ($res->num_rows === 0) {
                // Cuando se busco pero no se encontro nada.
                $resultado['Estado'] = 'NoExiste';
            }
        }
        while ($fila = $res->fetch_assoc()) {
            $products[] = $fila;
            $resultado['datos'] = $products;
        }
    }
    $resultado['tipo_busqueda'] = $key; // 0 es identico y 1 es por like
    return $resultado;
}

function htmlProductos($productos, $id_input, $campoAbuscar, $busqueda)
{
    // @ Objetivo
    // Obtener listado de produtos despues de busqueda.
    $resultado = array();

    $resultado['encontrados'] = count($productos);
    $resultado['html'] = "<script type='text/javascript'>
                    // Ahora debemos añadir parametro campo a objeto de cajaBusquedaProductos" .
        "cajaBusquedaproductos.parametros.campo.__defineSetter__ =" . "'" . $campoAbuscar . "';
                        idN.parametros.campo.__defineSetter__ =" . "'" . $campoAbuscar . "';
                        </script>";
    $resultado['html'] .= '<label>Busqueda por ' . $id_input . '</label>';
    // Utilizo el metodo onkeydown ya que encuentro que onKeyup no funciona en igual con todas las teclas.

    $resultado['html'] .= '<input id="cajaBusqueda" name="' . $id_input . '" placeholder="Buscar" data-obj="cajaBusquedaproductos" size="13" value="' . $busqueda . '" onkeydown="controlEventos(event)" type="text">';
    if (count($productos) > 10) {
        $resultado['html'] .= '<span>10 productos de ' . count($productos) . '</span>';
    }
    if ($resultado['encontrados'] === 0) {
        // Hay que tener en cuenta tambien si la caja tiene datos ya que sino no es lo mismo.
        if (strlen($busqueda) === 0) {
            // Si no encontro resultados, entonces debemos porne una alert y incluso sonorá era guay...
            $resultado['html'] .= '<div class="alert alert-info">';
            $resultado['html'] .= ' <strong>Buscar!</strong> Pon las palabras para buscar productos que consideres.</div>';
        } else {
            // Si no encontro resultados, entonces debemos porne una alert y incluso sonorá era guay...
            $resultado['html'] .= '<div class="alert alert-warning">';
            $resultado['html'] .= ' <strong>Error!</strong> No se encontrado nada con esa busqueda.</div>';
        }
    } else {

        $resultado['html'] .= '<table class="table table-striped"><thead>';
        $resultado['html'] .= ' <th></th>';
        $resultado['html'] .= '</thead><tbody>';
        $resultado['html'] .= htmlTrProductosModal($productos, $id_input, 20);
        $resultado['html'] .= '</tbody></table>';
    }
    $resultado['campo'] = $campoAbuscar;

    return $resultado;
}
function htmlModalListadoPorFamilias($familias, $productos, $id_input)
{
    // Objetivo
    // Mostrar listado productos de una familia y familias hijas.
    $htmlTR = '<tr></tr>';
    $btn_familias = [];
    if (count($familias) > 0) {
        foreach ($familias as $familia) {
            $btn_familias[] =   '<button class="btn btn-warning" onclick="listadofamilia(' . $familia['idFamilia'] . ')">'
                . $familia['familiaNombre'] . '</button>';
        }
    }
    if (count($productos) > 0) {
        $htmlTR = htmlTrProductosModal($productos, $id_input);
    }
    $resultado = '<div class="col-md-12">' . implode('', $btn_familias) . '</div>';
    $resultado .= '<table class="table table-striped"><thead>';
    $resultado .= ' <th></th>';
    $resultado .= '</thead><tbody>';
    $resultado .= $htmlTR;
    $resultado .= '</tbody></table>';

    return $resultado;
}

function htmlTrProductosModal($productos, $id_input, $max = 15)
{
    // @ Objetivo
    // Devolver html tr de cada producto para caja modal
    // @ Parametros
    // $productos = array de producos.
    // $max = Maximo de producos a mostrar.
    $htmlTr = '';
    foreach ($productos as $key => $producto) {
        // Obtenemos el codigo barras
        $codbarras = '';
        if (is_array($producto['codBarras'])) {
            // Es un array vacio, por lo que no ponemo valor
            if (count($producto['codBarras']) > 0) {
                $codbarras = $producto['codBarras'][0]; // por defecto el primero.
            }
        } else {
            // Esto lo hago para funcion htmlProductos ahora..
            $codbarras = $producto['codBarras'];
        }
        $crefTienda = '';
        if (isset($producto['cref_tienda_principal'])) {
            $crefTienda = $producto['cref_tienda_principal']; // por defecto el primero.
        } else {
            // Esto lo hago para funcion htmlProductos ahora..
            $crefTienda = $producto['crefTienda'];
        }
        $datos = "'" . $id_input . "'," .
            "'" . addslashes(htmlspecialchars($crefTienda, ENT_COMPAT)) . "','"
            . addslashes(htmlentities($producto['articulo_name'], ENT_COMPAT)) . "','"
            . number_format($producto['iva'], 2) . "','" . $codbarras . "',"
            . number_format($producto['pvpCiva'], 2) . ",'" . $producto['idArticulo'] . "','" . $producto['tipo'] . "'";
        $Fila_N = 'Fila_' . $key;
        $htmlTr .= '<tr class="FilaModal" id="' . $Fila_N . '"  onclick="escribirProductoSeleccionado('
            . $datos . ');">';

        $htmlTr .= '<td id="C' . $key . '_Lin">'
            . '<input id="N_' . $key . '" name="filaproducto"  data-obj="idN"  onkeydown="controlEventos(event)" type="image" alt=""><span class="glyphicon glyphicon-plus-sign agregar"></span></td>';
        $htmlTr .= '<td>' . htmlspecialchars($crefTienda, ENT_QUOTES) . '</td>';
        $htmlTr .= '<td>' . htmlspecialchars($producto['articulo_name'], ENT_QUOTES) . '</td>';
        $htmlTr .= '<td>' . number_format($producto['pvpCiva'], 2) . '</td>';
        // Montamos icono peso
        $icono_peso = '';
        if ($producto['tipo'] == 'peso') {
            $icono_peso = '<img src="../../css/img/balanza.png" title="Peso" alt="Peso">';
        }
        $htmlTr .= '<td>' . $icono_peso . '</td>';
        $htmlTr .= '</tr>';
        if ($key === $max) {
            break;
        }
    }
    return $htmlTr;
}


function htmlDesgloseIvas($desglose)
{
    // @ Objetivo
    // Obtener html del desglose ivas
    $html = '';
    foreach ($desglose as $tipo => $baseYiva) {
        $html .= '<tr><td class="tipo_' . (int)$tipo . '">'
            . (int)$tipo
            . '%</td>'
            . '<td class="base">'
            . $baseYiva['base']
            . '</td>'
            . '<td class="importe_iva">'
            . $baseYiva['iva']
            . '</td>'
            . '</tr>';
    }
    return $html;
}

function htmlCobrar($total, $configuracion)
{
    // @ Objetivo:
    // Crear el html de ventana de cobrar, la cual mostramos en modo modal.
    $resultado = array();
    $resultado['entregado'] = 0;
    $resultado['modoPago'] = 0;
    $resultado['imprimir'] = 0;
    $resultado['html'] = '<div style="margin:0 auto; display:table; text-align:right;">'
        . '<div id="avisoEntrega"></div>'
        . '<h1>' . number_format($total, 2) . '<span class="small"> €</span></h1>'
        . '<h4> Entrega &nbsp <input pattern="[\-+]?[0-9]*[.]?[0-9]+" id="entrega" name="entrega" class="text-right" value="' . number_format($total, 2, '.', '') . '" data-obj="entrega" size="8" onkeydown="controlEventos(event)" ></input></h4>'
        . '<h4> Cambio &nbsp<input class="text-right" disabled id="cambio" size="8" type="text" name="cambio" value="0"></input></h4>'
        . '<div class="checkbox" style="text-align:center">';
    if ($configuracion['impresion_ticket'] === 'Si') {
        $chek = 'checked';
    } else {
        $chek = '';
    }
    $resultado['html'] .= '<label><input name="checkimprimir" type="checkbox" ' . $chek . '> Imprimir</label>'
        . '</div>'
        . '<div>'
        . '<select name="modoPago" id="modoPago">'
        . '<option value="contado">Contado</option>'
        . '<option value="tarjeta">Tarjeta</option>'
        . '</select>'
        . ' <button id="CobrarAceptar" type="button" data-obj="CobrarAceptar" onkeydown="controlEventos(event)" class="btn btn-primary" onclick="controlEventos(event)" >Aceptar</button>'
        . '</div>'
        . '</div>';

    return $resultado;
}

function grabarTicketsTemporales($BDTpv, $productos, $cabecera, $total)
{
    // @ Objetivo:  Guardar datos en tabla temporal de tickets.
    // @ Parametros:
    //  $BDTpv -> Conexion a base de datos.
    //  $productos -> Array de productos añadidos a ticket
    //  $cabecera _> Array con datos de la cabecera.
    $resultado = array('ok' => true);
    // Tomamos el valor de la fecha actual.
    $fecha = date("Y-m-d H:i:s");
    // Ponemods datos de variables cabecera.
    $idTienda = $cabecera['idTienda'];
    $idCliente = $cabecera['idCliente'];
    $idUsuario = $cabecera['idUsuario'];
    // Sabemos comprobamos estado ticket para saber si obtenemos numero.
    if ($cabecera['estadoTicket'] === 'Nuevo') {
        // Tenemos que obtener en que numero ticket temporal de tabla indices.
        $campo = "tempticket";
        $numTicket = ObtenerNumIndices($BDTpv, $campo, $idUsuario, $idTienda, true);
    } else {
        // Sino es nuevo , será abierto, por lo que ya exite numero.
        $numTicket = $cabecera['numTicket'];
    }
    /*  ================ Montamos el json para guardar productos en un solo campo. ==== */
    $productos_json = array();
    foreach ($productos as $product) {
        $productos_json[] = json_encode($product);
    }
    $UnicoCampoProductos = json_encode($productos_json);
    $PrepProductos = $BDTpv->real_escape_string($UnicoCampoProductos); //  Escapa los caracteres especiales de una cadena para usarla en una sentencia SQL, tomando en cuenta el conjunto de caracteres actual de la conexión
    /*  ================ Montamos instrucción, según estado. ==== */

    if ($cabecera['estadoTicket'] === 'Nuevo') {
        // Variables cambiadas.
        $resultado['estadoTicket'] = 'Actual';
        $resultado['fechaInicial'] = $fecha;

        // Insertamos el nuevo tickettemporal
        // Con sentencia preparada se liga el valor sin escapar (evita doble escape);
        // se pasa $UnicoCampoProductos en lugar de $PrepProductos (real_escape_string).
        $SQL = 'INSERT INTO `ticketstemporales`(`numticket`,`estadoTicket`, `idTienda`, `idUsuario`, `fechaInicio`, `idClientes`, `total`, `Productos`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
        (new DB($BDTpv))->execute($SQL, array($numTicket, $resultado['estadoTicket'], $idTienda, $idUsuario, $fecha, $idCliente, $total, $UnicoCampoProductos));
        $resultado['consulta'][] = $SQL;
        if (mysqli_error($BDTpv)) {
            $resultado['error'][] = $BDTpv->error_list;
        }
    } else {
        // Si NO es Nuevo entonces se hace UPDATE
        $SQL = 'UPDATE `ticketstemporales` SET `idClientes`= ?,`fechaFinal`= ?,`total`= ?,`Productos`= ? WHERE `idTienda`= ? and `idUsuario`= ? and numticket = ? and `estadoTicket` <> "Cobrado"';
        $cambiados = (new DB($BDTpv))->execute($SQL, array($idCliente, $fecha, $total, $UnicoCampoProductos, $idTienda, $idUsuario, $numTicket));
        if ($cambiados === 0) {
            // Nada cambió: el ticket ya está cobrado, o ya estaba igual
            $temporal = ObtenerUnTicketTemporal($BDTpv, $idTienda, $idUsuario, $numTicket);
            if (isset($temporal['estadoTicket']) && $temporal['estadoTicket'] === 'Cobrado') {
                $resultado['ok'] = false;
                $resultado['motivo'] = 'Pase los productos nuevos en otro ticket.';
            } elseif (isset($temporal['error'])) {
                error_log('TPV: no se ha guardado el ticket temporal ' . $numTicket . ', no se puede leer');
                $resultado['ok'] = false;
            }
        }
        if ($cabecera['estadoTicket'] != 'Abierto') {
            // Quiere decir que no es el actual...
            // aun no las tengo todas conmigo.. para decir esto.
        }

        $resultado['estadoTicket'] = 'Actual';
        $resultado['fechaFinal'] = $fecha;
        $resultado['consulta'][] = $SQL;
        if (mysqli_error($BDTpv)) {
            $resultado['error'][] = $BDTpv->error_list;
        }
    }
    $resultado['NumeroTicket'] = $numTicket;
    //~ $resultado['productos'] = $productos_json;
    $resultado['productos'] = $PrepProductos;
    return $resultado;
}

function recalculoTotales($productos)
{
    // @ Objetivo recalcular los totales y desglose del ticket
    // @ Parametro:
    //  $productos (array) no objeto.
    $respuesta = array();
    $desglose = array();
    $ivas = array();
    $subtotal = 0;
    // Creamos array de tipos de ivas hay en productos.
    //~ $ivas = array_unique(array_column($productos,'ctipoiva'));
    //~ sort($ivas); // Ordenamos el array obtenido, ya que los indices seguramente no son correlativos.
    foreach ($productos as $product) {
        // Si la linea esta eliminada, no se pone.
        if ($product->estado === 'Activo') {
            $totalLinea = $product->unidad * $product->pvpconiva;
            //~ $respuesta['lineatotal'][$product->nfila] = number_format($totalLinea,2);
            $subtotal = $subtotal + $totalLinea; // Subtotal sumamos importes de lineas.
            // Ahora calculmos bases por ivas
            $desglose[$product->ctipoiva]['BaseYiva'] = (!isset($desglose[$product->ctipoiva]['BaseYiva']) ? $totalLinea : $desglose[$product->ctipoiva]['BaseYiva'] + $totalLinea);
            // Ahora calculamos base y iva
            $operador = (100 + $product->ctipoiva) / 100;
            $desglose[$product->ctipoiva]['base'] = number_format(($desglose[$product->ctipoiva]['BaseYiva'] / $operador), 2, '.', '');
            $desglose[$product->ctipoiva]['iva'] = number_format($desglose[$product->ctipoiva]['BaseYiva'] - $desglose[$product->ctipoiva]['base'], 2, '.', '');
            //~ $desglose[$product->ctipoiva]['tipoIva'] =$iva;
        }
    }
    $respuesta['desglose'] = $desglose;
    $respuesta['total'] = number_format($subtotal, 2, '.', '');
    return $respuesta;
}

function ControlEstadoTicketsAbierto($BDTpv, $idUsuario, $idTienda)
{
    // @ Objetivo:
    // Es poner el estado Abierto todos los tickets temporales de ese usuario y tienda que tenga estado Actual.
    // Se entiende que al entrar en ticket tpv , vamos hacer uno nuevo y abandonamos el que estuvieramos haciendo.
    // por lo cual lo pasamos a abierto.
    $respuesta = array();
    // Montamos consulta
    $sql = 'UPDATE `ticketstemporales` SET `estadoTicket` = "Abierto" WHERE `idTienda` = ? AND `idUsuario` = ? AND estadoTicket ="Actual"';
    $num_afectados = (new DB($BDTpv))->execute($sql, array($idTienda, $idUsuario));
    if (mysqli_error($BDTpv)) {
        $resultado['consulta'] = $sql;
        $resultado['error'] = $BDTpv->error_list;
    }
    // Si fue correcto comprobamos a cuantos afectos, que sería los tickets abiertos.
    $respuesta['num_afectados'] = $num_afectados;
    return $respuesta;
}

function ObtenerUnTicketTemporal($BDTpv, $idTienda, $idUsuario, $numero_ticket)
{
    // @ Objetivo
    // Obtener los datos de un ticket ( ticketsTemporal ), con sus productos en un array.
    // Hay que tener en cuenta que todos los productos del tickets esta en un campo unico, en un array JSON
    $respuesta = array();
    $productos = array();
    $Sql = 'SELECT t.`id` , t.`numticket` , t.`estadoTicket` , t.`idTienda` , t.`idUsuario` , t.`fechaInicio` , t.`fechaFinal` , t.`idClientes` , t.`total` , c.`Nombre` , c.`razonsocial`,t.`Productos` FROM `ticketstemporales` AS t LEFT JOIN `clientes` AS c ON c.`idClientes` = t.`idClientes` WHERE `idTienda` = ? AND `idUsuario` = ? AND `numticket` = ?';


    if ($resp = (new DB($BDTpv))->pquery($Sql, array($idTienda, $idUsuario, $numero_ticket))) {
        // Quiere decir que hay resultados.
        $respuesta['Numero_rows'] = $resp->num_rows;
        if ($respuesta['Numero_rows'] === 1) {
            $row = $resp->fetch_assoc();
            // Enviamos datos cabecera tambien.
            $respuesta['numticket'] = $row['numticket'];
            $respuesta['idClientes'] = $row['idClientes'];
            $respuesta['fechaInicio'] = $row['fechaInicio'];
            $respuesta['fechaFinal'] = $row['fechaFinal'];
            $respuesta['Nombre'] = $row['Nombre'];
            $respuesta['razonsocial'] = $row['razonsocial'];
            $respuesta['estadoTicket'] = $row['estadoTicket'];

            // Obtenemos array de productos con campo unico que es un Json con los campos
            $productos_json = json_decode($row['Productos']);
            foreach ($productos_json as $product) {
                $temp = json_decode($product);
                $productos[$temp->nfila - 1] = $temp;
                //~ $productos[] = json_decode($product);// Obtenemos campos del producto.
            }
        } else {
            // Quiere decir que algo salio mal, ya que obtuvo mas o ninguno registro.
            $respuesta['error'] = ' Numeros tickets obtenidos: ' . $respuesta['Numero_rows'];
            $respuesta['consulta'] = $Sql;
            return $respuesta; // No continuamos.
        }
    } elseif (mysqli_error($BDTpv)) {
        $respuesta['consulta'] = $Sql;
        $respuesta['error'] = $BDTpv->error_list;
        return $respuesta; // No continuamos si hay error en la consulta.
    }
    /* liberar el conjunto de resultados */
    $resp->free();
    $respuesta['productos'] = $productos;
    return $respuesta;
}

function anhadirLineasTicket($productos, $CONF_campoPeso)
{
    //@ Objetivo:
    // Obtener html de todas las lineas de productos.
    $htmlLineas = array();
    foreach ($productos as $product) {
        $num_item = $product->nfila - 1;
        $unaLinea = htmlLineaTicket($product, $num_item, $CONF_campoPeso);
        $htmlLineas[$num_item] = $unaLinea;
    }
    return $htmlLineas;
}

function htmlLineaTicket($producto, $num_item, $CONF_campoPeso)
{
    //@ Objetivo:
    // Obtener html de una linea de productos.
    //@ Parametros:
    // $product -> Debería ser un objeto, pero por javascritp viene como un array por lo comprobamos y convertimos.
    // Variables que vamos utilizar:
    $classtr = ''; // para clase en tr
    $estadoInput = ''; // estado input cantidad.
    if (!is_object($producto)) {
        // Comprobamos si product no es objeto lo convertimos.
        $product = (object) $producto;
    } else {
        $product = $producto;
    }
    //Comprobamos si el campo unidad esta vacío, en caso de que lo este, la convertimos en 1
    if ($product->unidad == '') {
        $product->unidad = 1;
    }
    // Creamos importe -->
    $importe = $product->pvpconiva * $product->unidad;
    $importe = number_format($importe, 2);
    // Si estado es eliminado tenemos añadir class y disabled input
    if ($product->estado !== 'Activo') {
        $classtr = ' class="tachado" ';
        $estadoInput = 'disabled';
        $funcOnclick = ' retornarFila(' . $num_item . ');';
        $btn_eliminar = '<span class="glyphicon glyphicon-export"></span>';
    } else {
        $funcOnclick = ' eliminarFila(' . $num_item . ');';
        $btn_eliminar = '<span class="glyphicon glyphicon-trash"></span>';
    }
    $icono_eliminar = '<td class="eliminar"><a onclick="' . $funcOnclick . '">' . $btn_eliminar . '</a></td>';
    // Montamos icono peso
    $icono_peso = '';
    if (isset($product->tipo) && $product->tipo == 'peso') {
        $icono_peso = '<img src="../../css/img/balanza.png" title="Peso" alt="Peso">';
    }
    $nuevaFila = '<tr id="Row' . ($product->nfila) . '" ' . $classtr . '>'
        . '<td class="linea">' . $product->nfila . '</td>' //num linea
        . '<td class="codbarras">' . $product->ccodebar . '</td>'
        . '<td class="referencia">' . $icono_peso . ' ' . $product->cref . '</td>'
        . '<td class="detalle">' . $product->cdetalle . '</td>'
        . '<td><input pattern="[\-+]?[0-9]*[.]?[0-9]+" id="Unidad_Fila_' . $product->nfila
        . '" type="text" data-obj="Unidad_Fila" name="unidad" placeholder="unidad" size="4"  value="'
        . $product->unidad . '"  ' . $estadoInput . ' onkeydown="controlEventos(event,'
        . "'Unidad_Fila_" . $product->nfila . "'" . ')" onBlur="controlEventos(event)"></td>';
    //si en config peso=si, mostramos columna peso
    if ($CONF_campoPeso === 'si') {
        $nuevaFila .= '<td><input pattern="[\-+]?[0-9]*[.]?[0-9]+" id="C' . $product->nfila . '_Kilo" type="text" name="kilo" size="3" placeholder="peso" value="" ></td>'; //cant/kilo
    } else {
        $nuevaFila .= '<td style="display:none"><input id="C' . $product->nfila . '_Kilo" type="text" name="kilo" size="3" placeholder="peso" value="" ></td>';
    }
    $nuevaFila .= '<td class="pvp"><input pattern="[\-+]?[0-9]*[.]?[0-9]+" id="precioCIva_' . $product->nfila
        . '" name="precioCIva_' . $product->nfila . '" value="' . $product->pvpconiva . '" size="3" data-obj="cajaPrecioCIva"'
        . ' onkeydown="controlEventos(event)"  readonly>'
        . '<a onclick="ActivarPrecioCIva(event,' . $product->nfila . ')">'
        . '<span class="glyphicon glyphicon-cog"></span>'
        . '</a></td>'
        . '<td class="tipoiva">' . (int) $product->ctipoiva . '%</td>'
        . '<td id="N' . $product->nfila . '_Importe" class="importe" >' . $importe . '</td>' //importe
        . $icono_eliminar // Mostramos btn eliminar o retornar y iconos informacion.
        . '</tr>';
    return $nuevaFila;
}

function MaquetarFecha($fecha, $tipo = 'dmy')
{
    // @ Objetivo formatear una una fecha y obtener al tipo indicado
    // @ Parametros
    //  $fecha : Dato de fecha
    //  $tipo : Pueder ser
    //              HM -> Hora Minuto
    //              dmy -> Dia Mes Año
    // Creamos array de fecha
    $fechaArray = date_parse($fecha);
    $horaMinuto = sprintf("%'.02d", $fechaArray['hour']) . ':' . sprintf("%'.02d", $fechaArray['minute']);
    $DiaMesAnho = sprintf("%'.02d", $fechaArray['day']) . '/' . sprintf("%'.02d", $fechaArray['month']) . '/' . $fechaArray['year'];
    if ($tipo === 'HM') {
        $respuesta = $horaMinuto;
    } else {
        $respuesta = $DiaMesAnho;
    }
    return $respuesta;
}

function ObtenerNumIndices($BDTpv, $campo, $idUsuario, $idTienda, $incrementar = false)
{
    // @ Objetivo
    // Obtener el numero tickets a utilizar en las tablas tickets y si lo indicamos a la funcion podemos incrementarlo.
    // @ Parametros
    //   $campo: (String) `Numtempticket`,`Numticket` , segun se la tabla que utilicemos.
    //   $idUsuario ->(int);
    //   $idTienda  ->(int);
    //   $incrementar ---> booleano ( lo utilizamos para indicar a la funcion que incremente el numeros de ticket en el registro y campo indicado.
    // Hay que tener en cuenta que tenemos un registro por Usuario y Tienda para llevar un control numeros ticket.
    // $campo es un identificador (columna): no se puede ligar con ?; se valida contra lista blanca.
    $campoValido = DB::identWhitelist($campo, array('tempticket', 'numticket'));
    $sql = 'SELECT ' . $campoValido . ' FROM `indices` WHERE `idTienda` = ? AND `idUsuario` = ?';
    $resp = (new DB($BDTpv))->pquery($sql, array($idTienda, $idUsuario));

    $row = $resp->fetch_array(MYSQLI_NUM);
    if (count($row) === 1) {
        $numTicket = $row[0];
    } else {
        error_log('NO existe Indice de usuario, Algo salio mal en mod_tpv/funciones.php en funcion grabarTicketTemporal');
        //devolvemos
        $numTicket = -1;
        exit;
    }
    if ($incrementar === true) {
        // Si trae parametro $incrementar , se añade uno al valor actual del campo indicado.
        $numTicket = $numTicket + 1;
        $sql = 'UPDATE `indices` SET ' . $campoValido . ' = ? WHERE `idTienda` = ? AND `idUsuario` = ?';
        (new DB($BDTpv))->execute($sql, array($numTicket, $idTienda, $idUsuario));
        if (mysqli_error($BDTpv)) {
            $numTicket = -2;
            error_log('No se pudo grabar en indices, algo salio mal en mod_tpv/funciones.php en funcion grabarTicketTemporal');
        }
    }

    return $numTicket;
}

function marcarTicketCobrado($BDTpv, $cabecera)
{
    // @ Objetivo:
    // Marcar el temporal como cobrado antes de grabar el ticket, para que solo lo cobre un equipo.
    // @ Parametros:
    // $cabecera -> (array) idTienda, idUsuario y numTickTemporal.
    // @ Devolvemos:
    // (array) ['ok' => true], o ['ok' => false, 'motivo' => ..] si ya estaba cobrado.
    $respuesta = array('ok' => true);
    $sql = 'UPDATE `ticketstemporales` SET `fechaFinal`= ?,`estadoTicket`= "Cobrado" WHERE `idTienda`= ? and `idUsuario`= ? and numticket = ? and `estadoTicket` <> "Cobrado"';
    $marcados = (new DB($BDTpv))->execute($sql, array(date("Y-m-d H:i:s"), $cabecera['idTienda'], $cabecera['idUsuario'], $cabecera['numTickTemporal']));
    if ($marcados === 0) {
        $respuesta = array('ok' => false, 'motivo' => 'No lo cobre otra vez.');
    }
    return $respuesta;
}

function grabarTicketCobrado($BDTpv, $productos, $cabecera, $desglose)
{
    // @ Objetivo:
    // Grabar el ticketCerrado (Cobrado). Si falla, el ticketTemporal vuelve al estado que tenía.
    // @ Parametros:
    //      $cabecera : Array que trae ->
    //              $cabecera['total']
    //              $cabecera['entregado']
    //              $cabecera['formaPago']
    //              $cabecera['idTienda']
    //              $cabecera['idCliente']
    //              $cabecera['idUsuario']
    //              $cabecera['estadoTicket']
    //              $cabecera['numTickTemporal']
    //              $cabecera['cambio']
    //      $productos . Array de Objetos que trae ->
    //              [0] Indice producto.
    //                  producto.id;
    //                  productos.cref;
    //                  productos.cdetalle;
    //                  productos.pvpconiva;
    //                  productos.ccodebar
    //                  productos.ctipoiva
    //                  productos.unidad
    //                  productos.estado;
    //                  productos.nfila
    //      $desglose -> Arrayque trae ->
    //              ["10"]["BaseYiva"] -> Subtotal
    //                    ["base"] -> Base
    //                    ["iva"]: -> Importe Iva
    //              ["4"]...  El orden puede ser cualquiera de los ivas y no tiene que porquetodos..
    //              ["21"] ...
    // Recuerda que tenemos que obtener el numticket en el que va el usuario.
    // por logica solo podrá utilizar la aplicación un usuario en una sola tienda a la vez.:-)
    // La fecha y hora ( timedate) la del momento de cobrar.
    // Campo de tabla ticketst
    // id   , Numticket , Numtempticket ,Fecha  datetime, idUsuario, idCliente, estado, formaPago, entregado
    $SqlTickets = array(); // Creamos array para SQL
    $Impresion = array(); // Creamos array para luego enviar imprimir
    $fecha = date("Y-m-d H:i:s");
    $estado = 'Cobrado';
    try {
        // Solo falta obtener el numticket que tiene en indice es usuario para esa tienda.
        $campo = 'numticket';
        // Obtenemos el numero ticket para grabar y ya cambiado en indice... por si somos muy rápidos.. :-)
        $numticket = ObtenerNumIndices($BDTpv, $campo, $cabecera['idUsuario'], $cabecera['idTienda'], true); // Lo incrementamos
        // Creamos la consulta para graba en
        // Preparamos SQl para Consulta en tickest
        $SqlTicket = 'INSERT INTO `ticketst`(`Numticket`, `Numtempticket`, `Fecha`'
            . ', `idUsuario`, `idTienda`, `idCliente`, `estado`, `formaPago`'
            . ', `entregado`, `total`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
        // Ejecutamos consulta para obtener el id ( autoincremental) que el que va enlazar los tickets
        (new DB($BDTpv))->execute($SqlTicket, array($numticket, $cabecera['numTickTemporal'], $fecha, $cabecera['idUsuario'], $cabecera['idTienda'], $cabecera['idCliente'], $estado, $cabecera['formaPago'], $cabecera['entregado'], $cabecera['total']));
        $numIdTicketT = $BDTpv->insert_id;
        if (mysqli_error($BDTpv)) {
            $resultado['error'][]['tipo'] = 'danger';
            $resultado['error'][]['mensaje'] = 'Consulta:' . $SqlTicket;
            $resultado['error'][]['datos'] = json_encode($BDTpv->error_list);
            // Registro igualmente en log, de momento...
            error_log(' Rotura en funcion grabarTicketCobrado()->Error al grabar en ticketst');
            error_log(json_encode($BDTpv->error_list));
        }

        // Preparamos SQl para Consulta para ticketLinea
        // Aquí va ser insert de varios registros , la cantidad productos que tenga el ticket
        // Inserción multi-fila: se genera un grupo de placeholders (?, ...) por fila
        // y se acumulan los valores en un array de parámetros en el mismo orden.
        $valor = array();
        $paramsLinea = array();
        $articulosStock = [];
        foreach ($productos as $producto) {
            $cantidad = (float) $producto->unidad;
            // De momento esto lo dejamos igual pero lo deberíamos controlar con $CONF_campoPeso
            $unidad = $cantidad; // En el momento que se gestione hay que cambiar la tabla.
            $valor[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            $paramsLinea[] = $numIdTicketT;
            $paramsLinea[] = $numticket;
            $paramsLinea[] = $producto->id;
            $paramsLinea[] = $producto->cref;
            $paramsLinea[] = $producto->ccodebar;
            $paramsLinea[] = $producto->cdetalle;
            $paramsLinea[] = $cantidad;
            $paramsLinea[] = $unidad;
            $paramsLinea[] = $producto->pvpconiva;
            $paramsLinea[] = $producto->ctipoiva;
            $paramsLinea[] = $producto->nfila;
            $paramsLinea[] = $producto->estado;
            if ($producto->estado == 'Activo') {
                $articulosStock[] = ['idArticulo' => $producto->id, 'idTienda' => $cabecera['idTienda'], 'nunidades' => $cantidad];
            }
        }
        $valores = implode(',', $valor);
        $SqlTickets[] = array(
            'sql' => 'INSERT INTO `ticketslinea`(`idticketst`,`Numticket`, `idArticulo`'
                . ', `cref`, `ccodbar`, `cdetalle`, `ncant`, `nunidades`, `precioCiva`'
                . ', `iva`,nfila,estadoLinea) VALUES ' . $valores,
            'params' => $paramsLinea,
        );


        // Preparamos SQl para Consulta para ticketstiva
        if (count($desglose) > 0) {
            // En tickets con valor 0 , no hay datos desglose..
            $iva = array();
            $paramsIva = array();
            foreach ($desglose as $index => $valor) {
                $iva[] = '(?, ?, ?, ?, ?)';
                $paramsIva[] = $numIdTicketT;
                $paramsIva[] = $numticket;
                $paramsIva[] = $index;
                $paramsIva[] = $valor['iva'];
                $paramsIva[] = $valor['base'];
                // $valor['iva'] -> Es el importe del iva.
            }
            $ivas = implode(',', $iva);
            if ($ivas != '') {
                $SqlTickets[] = array(
                    'sql' => 'INSERT INTO `ticketstIva`(`idticketst`,`Numticket`, `iva`, `importeIva`,`totalbase`) VALUES ' . $ivas,
                    'params' => $paramsIva,
                );
            }
        }
        // Ejecutamos las consultas.
        $dbl = new DB($BDTpv);
        foreach ($SqlTickets as $key => $consulta) {
            $afectados = $dbl->execute($consulta['sql'], $consulta['params']);
            if (mysqli_error($BDTpv)) {
                $resultado['error'][$key]['tipo'] = 'danger';
                $resultado['error'][$key]['mensaje'] = 'Consulta:' . $consulta['sql'];
                $resultado['error'][$key]['datos'] = json_encode($BDTpv->error_list);
                // Registro igualmente en log, de momento...
                error_log(' Rotura en funcion grabarTicketCobrado()-> Consulta:' . $consulta['sql']);
                error_log(json_encode($BDTpv->error_list));
            } else {
                // Enviamos datos que cuantos registros fueron añadidos o modificados por cada consulta..
                // aunque no lo utilizamos.
                $resultado['num_filas_consulta'][$key] = $afectados;
            }
        }
    } catch (\Throwable $e) {
        error_log('mod_tpv grabarTicketCobrado: ' . $e->getMessage());
        $sql = 'UPDATE `ticketstemporales` SET `estadoTicket`= ? WHERE `idTienda`= ? and `idUsuario`= ? and numticket = ?';
        (new DB($BDTpv))->execute($sql, array($cabecera['estadoTicket'], $cabecera['idTienda'], $cabecera['idUsuario'], $cabecera['numTickTemporal']));
        // La página avisa del fallo cuando la petición no responde
        throw $e;
    }
    foreach ($articulosStock as $articuloStock) {
        alArticulosStocks::actualizarStock(
            $articuloStock['idArticulo'],
            $articuloStock['idTienda'],
            $articuloStock['nunidades'],
            K_STOCKARTICULO_RESTA
        );
    }
    // Devolvemos los numeros ticket , tanto temporal como real.
    $resultado['sql_ivas'] = gettype($desglose);
    $resultado['Numtickets'] = $numticket;
    $resultado['fecha'] = $fecha;
    return $resultado;
}

function ComprobarImpresoraTickets($ruta_impresora)
{
    // @ Objetivo :
    // Comprobar si la ruta de la impresora es correcto.
    // @ Parametro:
    //   ruta_impresora-> (string) Ruta de la impresora.
    // @ Devuelve:
    //   boreano-> true (correcto) , false (no la encuentra)
    $respuesta = false;
    if (preg_match('/^\//', $ruta_impresora)) {
        // La impresora es un fichero, como /dev/usb/lp0: se comprueba con PHP, sin órdenes del sistema
        if (file_exists($ruta_impresora)) {
            $respuesta = true;
        }
    } else {
        $data = parse_url($ruta_impresora);
        $test_conn = @fsockopen($data['host'], $data['port'], $errno, $errstr, 1);
        if (is_resource($test_conn)) {
            $respuesta = true;
        }
    }
    return $respuesta;
}




function ivas($BDTpv)
{
    //recojo array de ivas
    $sql = 'SELECT `iva` AS iva FROM `ticketstIva` GROUP by iva';
    $resp = (new DB($BDTpv))->pquery($sql);
    $resultado = array();
    if ($resp->num_rows > 0) {
        $i = 0;
        while ($fila = $resp->fetch_assoc()) {
            $resultado[$i] = $fila['iva'];
            $i++;
        }
    } else {
        $resultado = 0;
    }
    return $resultado;
}

function DatosTiendaID($BDTpv, $idTienda)
{
    // @ Obtener datos de tienda
    // Esta funcion pienso que no debería ser necesaria, pero no encontre otra forma pasar los datos ahora.
    $resultado = array();
    $sql = 'SELECT idTienda,razonsocial,telefono,direccion,NombreComercial,nif,ano,estado '
        . ' FROM tiendas WHERE idTienda = ?';
    $res = (new DB($BDTpv))->pquery($sql, array($idTienda));
    //compruebo error en consulta
    if (mysqli_error($BDTpv)) {
        $resultado['consulta'] = $sql;
        $resultado['error'] = $BDTpv->error_list;
        return $resultado;
    }
    $datos = $res->fetch_assoc();
    $resultado = $datos;
    return $resultado;
}

function ObtenerRefWebProductos($BDTpv, $productos, $idWeb)
{
    // @ Objetivo
    // Obtener el idVirtuemart del producto que utilizamos en virtuemart
    // @ Parametros
    //   $productos-> Array de objetos.
    // Montamos where para buscar los idArticulo de los productos.
    $resultado = array();
    $wheres = array();
    foreach ($productos as $producto) {
        $wheres[] = (int) $producto['idArticulo']; // castea a int para el IN (...) seguro
    }
    $where = '(' . implode(',', $wheres) . ')';

    // Nota: la lista IN (...) se construye con ids casteados a int (no ligables con ?);
    // el resto de valores (idTienda) va parametrizado.
    $consulta = 'SELECT idArticulo,idVirtuemart FROM articulosTiendas WHERE `idTienda` = ? AND idArticulo IN ' . $where;
    $res = (new DB($BDTpv))->pquery($consulta, array($idWeb));
    if (mysqli_error($BDTpv)) {
        $resultado['error'] = ' Error en la consulta';
        $resultado['consulta'] = $consulta;
    } else {
        while ($dato = $res->fetch_assoc()) {
            $key_id_producto = $dato['idArticulo'];
            foreach ($productos as $key => $producto) {
                // Montamos productos con idVirtuemart.
                if ($producto['idArticulo'] === $key_id_producto) {
                    $productos[$key]['idVirtuemart'] = $dato['idVirtuemart'];
                }
            }
        }
    }
    $resultado['productos'] = $productos;
    return $resultado;
}

function ObtenerEnvioIdTickets($BDTpv, $idTicketst)
{
    // @Objetivo :
    // Es obtener si se envio el stock de ese ticket
    $resultado = array();
    $sql = 'SELECT * FROM `importar_virtuemart_tickets` WHERE `idTicketst`= ?';
    $Consulta_envio_stock = (new DB($BDTpv))->pquery($sql, array($idTicketst));
    if (mysqli_error($BDTpv)) {
        $resultado['consulta'] = $sql;
        $resultado['error'] = $BDTpv->error_list;
        error_log(' Rotura en funcion ObtenerEnvioIdTickets funcion.php de mod_tpv linea 720');
        error_log($BDTpv->error_list);
        // Rompemos programa..
        //exit();
    } else {
        // Quiere decir que la consulta fue correcta.
        // Ahora comprobamos cuantos registros, ya que solo debería haber uno.
        $resultado['respuesta_envio_rows'] = $Consulta_envio_stock->num_rows;
        if ($Consulta_envio_stock->num_rows === 1) {
            while ($fila_envio_stock = $Consulta_envio_stock->fetch_assoc()) {
                $resultado['enviado_stock'] = $fila_envio_stock['estado'];
                $resultado['respuesta_envio'] = $fila_envio_stock['Fecha'] . '(' . $Consulta_envio_stock->num_rows . ')';
            }
        } else {
            if ($resultado['respuesta_envio_rows'] > 1) {
                // Quiere decir que hubo  mas 1 resultado.
                $resultado['enviado_stock'] = 'Erroneo';
                $resultado['respuesta_envio'] = 'Error ObtenerEnvioIdTickets.Hubo mas de un resultado.(' . $Consulta_envio_stock->num_rows . ')';
            }
        }
    }
    return $resultado;
}

function htmlFechaNueva($tickets)
{
    // @Objetivo :
    // Es obtener html con formulario para cambiar la fecha de los tickets seleccionados.
    $resultado = array();
    if (count($tickets) > 0) {
        $resultado['html'] = '<div>' . count($tickets) . ' ticket(s) seleccionados para cambiar la fecha:'
            . '<input type="date" name="fechaNueva" id="fechaNueva" size="8"  onchange="activar_btn_cambiar()" onkeydown="controlEventos(event)"/ ></div>'
            . '<button id="btn_cambiar" disabled class="btn btn-primary" onclick="cambioFechaTickets()">Cambiar</button>';
    }
    return $resultado;
}
/* * *****************************************************************************
 *              FUNCIONES REPETIDAS Y COMUNES EN OTROS MODULOS: CIERRES Y TPV           *
 * ****************************************************************************** */

function BuscarTienda($BDTpv, $idWeb)
{
    $consulta = 'SELECT * FROM tiendas WHERE  idTienda = ?';
    $unaOpc = (new DB($BDTpv))->pquery($consulta, array($idWeb));
    if (mysqli_error($BDTpv)) {
        $fila = $unaOpc;
    } else {
        $fila = $unaOpc->fetch_assoc();
    }
    //~ $fila['sql'] = $unaOpc;
    $fila['consulta'] = $consulta;
    return $fila;
}

function baseIva($BDTpv, $idticketst)
{
    //@ tabla : ticketstIva
    //@ campo : idticketst
    //@ Objetivo:
    //Agrupamos por iva, para obtener sumIva, sumBase
    //se le pasa idtickets, e iva, para recoger sum(importeIva) y suma(totalbase)
    //seria idtickets de ticketstIva es la relacion de id de ticketst, porque 2 usuarios pueden tener mismo NumTicket.
    // Nota: $idticketst puede venir como lista de ids separados por comas (no ligable
    // con ?); se sanea a enteros con intval antes de construir el IN (...).
    $idsLimpios = implode(',', array_map('intval', explode(',', (string) $idticketst)));
    $sql = 'SELECT SUM(`importeIva`) AS importeIva, SUM(`totalbase`) AS importeBase, iva '
        . ' FROM `ticketstIva` '
        . ' WHERE `idticketst` IN (' . $idsLimpios . ') GROUP BY `iva`';
    $resp = (new DB($BDTpv))->pquery($sql);
    $resultado = array();
    if ($resp->num_rows > 0) {
        $i = 0;
        while ($fila = $resp->fetch_assoc()) {
            $resultado['items'][$i] = $fila;
            $i++;
        }
        $resultado['sql'] = $sql;
    } else {
        $resultado = 0;
    }

    return $resultado;
}

function BusquedaClientes($busqueda, $BDTpv, $tabla, $dedonde)
{
    // @ Objetivo es buscar los clientes
    // @ Parametros
    //  $busqueda --> Lo que vamos a buscar
    //  $BDTpv--> Conexion
    //  $tabla--> tabla donde buscar.
    // Campos que vamos a Buscar: 'Nombre','razonsocial','nif','telefono','movil'
    $resultado = array();
    // $tabla es un identificador (nombre de tabla): no se puede ligar con ?; se valida.
    $tablaValida = DB::ident($tabla);
    $params = array();
    // Separamos la busqueda en varias palabras
    if ($dedonde == "Linea_tpv" || $dedonde == "Linea_cobrados") {
        $sql = 'SELECT idClientes, nombre, razonsocial, nif,estado  FROM ' . $tablaValida . ' WHERE idClientes= ?';
        $params[] = $busqueda;
    } else {
        $palabras = explode(' ', $busqueda);
        $likesNombre = array();
        $likesRazon = array();
        $patrones = array();
        $num = 'KO';
        foreach ($palabras as $key => $palabra) {
            //  Identificamos si hay numeros o palabras
            if (is_numeric($palabra) == false) {
                // Montamos consulta por palabras de varias palabras, en nombre o razon social
                $likesNombre[] = 'Nombre LIKE ?';
                $likesRazon[] = 'razonsocial LIKE ?';
                $patrones[] = '%' . $palabra . '%';
            } else {
                $num = 'OK';
            }
        }
        $sql = 'SELECT idClientes, nombre, razonsocial, nif,estado  FROM ' . $tablaValida . ' WHERE ';
        if (count($likesNombre) > 0) {
            // Si no hay palabras ya no buscamos por nombre
            // Bloque Nombre OR bloque razonsocial; cada bloque usa el mismo patrón por palabra.
            $sql .= '(' . implode(' and ', $likesNombre) . ') OR (' . implode(' and ', $likesRazon) . ')';
            $params = array_merge($params, $patrones, $patrones);
        } else {
            if ($num == 'OK') {
                // Quiere decir que debemos buscar en los campos telefono.
                $sql .= '( nif LIKE ? OR telefono LIKE ? OR movil LIKE ?)';
                $params[] = '%' . $busqueda . '%';
                $params[] = '%' . $busqueda . '%';
                $params[] = '%' . $busqueda . '%';
            }
        }
    }
    $res = (new DB($BDTpv))->pquery($sql, $params);
    //~ error_log($sql);
    //compruebo error en consulta
    if (mysqli_error($BDTpv)) {
        $resultado['consulta'] = $sql;
        $resultado['error'] = $BDTpv->error_list;
        return $resultado;
    }

    $arr = array();
    $i = 0;
    //fetch_assoc es un boleano..
    while ($fila = $res->fetch_assoc()) {
        $arr[$i] = $fila;

        $resultado['datos'][0] = $fila;
        $resultado['datos'] = $arr;
        $i++;
    }
    return $resultado;
}

function htmlClientes($busqueda, $dedonde, $clientes = array())
{
    // @ Objetivo:
    // Montar el hmtl para mostrar con los clientes si los hubiera.
    // @ parametros:
    //      $busqueda -> El valor a buscar,aunque puede venir vacio..
    //      $dedonde  -> Nos indica de donde viene.
    //               (tpv y cerrados)
    $html = '<label>Busqueda Cliente en ' . $dedonde . '</label>'
        . '<input id="cajaBusquedacliente" name="valorCliente" placeholder="Buscar"'
        . 'size="13" data-obj="cajaBusquedacliente" value="' . $busqueda
        . '" onkeydown="controlEventos(event)" type="text">';

    if (count($clientes) > 10) {
        $html .= '<span> Se muestra 12 clientes de ' . count($clientes) . '</span>';
    }
    $html .= '<table class="table table-striped"><thead>'
        . ' <th></th>' //cabecera blanca para boton agregar
        . ' <th>Nombre</th>'
        . ' <th>Razon social</th>'
        . ' <th>NIF</th>'
        . '</thead><tbody>';
    if (count($clientes) > 0) {
        $contador_inactivo = 0;
        foreach ($clientes as $key => $cliente) {
            $clase_inactiva = '';
            if ($cliente['estado'] !== 'Activo') {
                $clase_inactiva = ' danger';
                $contador_inactivo++;
            }

            $razonsocial_nombre = $cliente['nombre'] . ' - ' . $cliente['razonsocial'];
            $datos = "'" . $cliente['idClientes'] . "','" . addslashes(htmlentities($razonsocial_nombre, ENT_COMPAT)) . "'";
            $html .= '<tr class="FilaModal'
                . $clase_inactiva . '" id="Fila_'
                . $key . '" onclick="buscarClientes(' . "'" . "Linea_" . $dedonde . "','" . $cliente['idClientes'] . "'" . ');">'
                . '<td id="C' . $key . '_Lin" >'
                . '<input id="N_' . $key . '" name="filacliente" data-obj="idN" onkeydown="controlEventos(event)" type="image"  alt="">'
                . '<span  class="glyphicon glyphicon-plus-sign agregar"></span></td>'
                . '<td>' . htmlspecialchars($cliente['nombre'], ENT_QUOTES) . '</td>'
                . '<td>' . htmlentities($cliente['razonsocial'], ENT_QUOTES) . '</td>'
                . '<td>' . $cliente['nif'] . '</td>'
                . '</tr>';
            if ($key === 10) {
                break;
            }
        }
        if ($contador_inactivo > 0) {
            $html .= ' <div class="alert alert-danger">'
                . 'Recuerda que los clientes INACTIVOS están Rojo, no se puede añadir</div> ';
        }
    }
    $html .= '</tbody></table>';
    return $html;
}

function RegistrarRestaStock($BDTpv, $id, $estado, $datos)
{
    // @ Objetivo:
    // Registrar aquellos tickets que hemos ya descontado stock en la web.
    $resultado = array();
    $sql = 'INSERT INTO `importar_virtuemart_tickets`(idTicketst, Fecha, estado, respuesta) VALUES (?, now(), ?, ?)';

    (new DB($BDTpv))->execute($sql, array($id, $estado, 'Registros cambiados ' . $datos['row_afectados']));
    if (mysqli_error($BDTpv)) {
        $resultado['consulta'] = $sql;
        $resultado['error'] = $BDTpv->error_list;
        error_log(' Rotura en funcion RegistrarRestaSoctk funcion.php de mod_tpv');
        error_log($BDTpv->error_list);
        // Rompemos programa..
    } else {
        // Enviamos datos que cuantos registros fueron añadidos o modificados por cada consulta..
        // aunque no lo utilizamos.
        $resultado['estado'] = 'Correcto';
        $resultado['mensaje'] = 'Registrado correctamente en tabla importar_virtuemart_tickets';
    }
    return $resultado;
}

function htmlSelectConfiguracionSalto($campo)
{
    $campos = array('Referencia', 'Codbarras', 'Descripcion');
    $html = '<select  onchange="CambiarSaltoCampo()" title="Escoje casilla de salto" id="salto" name="salto">';
    foreach ($campos as $c) {
        $select = '';
        if ($c === $campo) {
            $select = 'selected';
        }
        $html .= '<option value="' . $c . '" ' . $select . '>' . $c . '</option>';
    }
    $html .= '</select>';
    return $html;
}


function htmlConfiguracionBase($configuracion)
{
    // @ Objetivo:
    // Crear un formulario para presentar los datos de configuración de parametros .xml y poder guardar los cambios en cache local.
    // @ Parametros:
    //      $configuracion -> xml con los datos de configuración, que se obtiene del archivo parametros.xml
    //      - impresion_ticket
    //      - corte_tickets
    //      - campo_peso
    //      - impresora_ticket
    //      - input_pordefecto:
    //      - btn_familias
    //      - incidencias: Valor-> Si Attributo -> mostrar_Select
    //      - incidencias: Valor-> 1 Attributo -> usuario_Defecto
    $campos = array('Referencia', 'Codbarras', 'Descripcion');
    $html = '';
    $html .= '<div class="panel-body">';
    $html .= '<form class="form-horizontal" id="configForm">';

    $html .= '<legend>Dispositivos y Salida</legend>';

    // --- Impresión Ticket ---
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Impresión Ticket</label>';
    $html .= '<div class="col-sm-8">';
    $html .= '<select class="form-control" name="impresion_ticket" id="impresion_ticket">';
    $html .= '<option value="Si" ' . ($configuracion->impresion_ticket == 'Si' ? 'selected' : '') . '>Sí</option>';
    $html .= '<option value="No" ' . ($configuracion->impresion_ticket == 'No' ? 'selected' : '') . '>No</option>';
    $html .= '</select>';
    $html .= '</div>';
    $html .= '</div>';

    // --- Ruta Impresora ---
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Ruta Impresora</label>';
    $html .= '<div class="col-sm-8">';
    $html .= '<div class="input-group">';
    $html .= '<span class="input-group-addon"><i class="glyphicon glyphicon-print"></i></span>';
    $html .= '<input type="text" class="form-control" name="impresora_ticket" id="impresora_ticket" value="' . $configuracion->impresora_ticket . '" placeholder="/dev/usb/lp0 o http://ip:puerto">';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';

    // --- Corte Ticket ---
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Corte Ticket</label>';
    $html .= '<div class="col-sm-8">';
    $html .= '<select class="form-control" name="corte_tickets" id  ="corte_tickets">';
    $html .= '<option value="Si" ' . ($configuracion->corte_tickets == 'Si' ? 'selected' : '') . '>Sí</option>';
    $html .= '<option value="No" ' . ($configuracion->corte_tickets == 'No' ? 'selected' : '') . '>No</option>';
    $html .= '</select>';
    $html .= '</div>';
    $html .= '</div>';

    $html .= '<legend>Comportamiento de Vistas</legend>';

    // --- Input por Defecto ---
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Input por Defecto</label>';
    $html .= '<div class="col-sm-8">';
    $html .= '<select class="form-control" name="input_pordefecto" id="input_pordefecto">';
    foreach ($campos as $c) {
        $selected = ((string)$configuracion->input_pordefecto === $c) ? 'selected' : '';
        $html .= '<option value="' . $c . '" ' . $selected . '>' . $c . '</option>';
    }
    $html .= '</select>';
    $html .= '</div>';
    $html .= '</div>';

    // --- Mostrar Campo Peso ---
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Mostrar Campo Peso</label>';
    $html .= '<div class="col-sm-8">';
    $html .= '<select class="form-control" name="campo_peso" id="campo_peso">';
    $html .= '<option value="Si" ' . ($configuracion->campo_peso == 'Si' ? 'selected' : '') . '>Sí</option>';
    $html .= '<option value="No" ' . ($configuracion->campo_peso == 'No' ? 'selected' : '') . '>No</option>';
    $html .= '</select>';
    $html .= '</div>';
    $html .= '</div>';

    // --- Mostrar Boton Familias ---
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Mostrar Botón Familias</label>';
    $html .= '<div class="col-sm-8">';
    $html .= '<select class="form-control" name="btn_familias" id="btn_familias">';
    $html .= '<option value="Si" ' . ($configuracion->btn_familias == 'Si' ? 'selected' : '') . '>Sí</option>';
    $html .= '<option value="No" ' . ($configuracion->btn_familias == 'No' ? 'selected' : '') . '>No</option>';
    $html .= '</select>';
    $html .= '</div>';
    $html .= '</div>';

    $html .= '<legend>Módulo Incidencias</legend>';

    // --- Incidencias: Mostrar Selector ---
    // Según tu objeto, es la posición [0] del nodo incidencias
    $val_mostrar = (string)$configuracion->incidencias[0];
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Mostrar Selector</label>';
    $html .= '<div class="col-sm-8">';
    $html .= '<select class="form-control" name="incidencias_mostrar_Select" id="incidencias_mostrar_Select">';
    $html .= '<option value="Si" ' . ($val_mostrar == 'Si' ? 'selected' : '') . '>Sí</option>';
    $html .= '<option value="No" ' . ($val_mostrar == 'No' ? 'selected' : '') . '>No</option>';
    $html .= '</select>';
    $html .= '</div>';
    $html .= '</div>';

    // --- Incidencias: Usuario Defecto ---
    // Según tu objeto, es la posición [1] del nodo incidencias
    $val_usuario = (string)$configuracion->incidencias[1];
    $html .= '<div class="form-group">';
    $html .= '<label class="col-sm-4 control-label">Usuario Defecto</label>';
    $html .= '<div class="col-sm-4">';
    $html .= '<input type="number" class="form-control" name="incidencias_usuario_Defecto" id="incidencias_usuario_Defecto" value="' . $val_usuario . '">';
    $html .= '</div>';
    $html .= '</div>';

    $html .= '<hr>';
    $html .= '<div class="form-group">';
    $html .= '<div class="col-sm-offset-4 col-sm-8">';
    $html .= '<button type="button" class="btn btn-success" onclick="guardarXML()">';
    $html .= '<i class="glyphicon glyphicon-floppy-disk"></i> Guardar en Local</button>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</form>';
    $html .= '</div>';

    return $html;
}

function validarXML($xml, $datos)
{
    // @ Objetivo:
    // Validar que el XML tenga los campos necesarios para la configuración, aunque no tengan valor, pero que existan.
    // Validamos que el XML tenga la estructura esperada.
    if (!isset($xml->impresion_ticket)) {
        throw new Exception("El XML no tiene la sección 'impresion_ticket'");
    }
    if (!isset($xml->impresora_ticket)) {
        throw new Exception("El XML no tiene la sección 'impresora_ticket'");
    }
    if (!isset($xml->corte_tickets)) {
        throw new Exception("El XML no tiene la sección 'corte_tickets'");
    }
    if (!isset($xml->input_pordefecto)) {
        throw new Exception("El XML no tiene la sección 'input_pordefecto'");
    }
    if (!isset($xml->campo_peso)) {
        throw new Exception("El XML no tiene la sección 'campo_peso'");
    }
    if (!isset($xml->btn_familias)) {
        throw new Exception("El XML no tiene la sección 'btn_familias'");
    }
    if (!isset($xml->incidencias) || count($xml->incidencias) < 2) {
        throw new Exception("El XML no tiene la sección 'incidencias' con al menos 2 valores");
    }

    // Validamos que los datos recibidos tengan la estructura esperada.
    if (!isset($datos['impresion_ticket'])) {
        throw new Exception("Los datos no tienen la clave 'impresion_ticket'");
    }
    if (!isset($datos['impresora_ticket'])) {
        throw new Exception("Los datos no tienen la clave 'impresora_ticket'");
    }
    if (!isset($datos['corte_tickets'])) {
        throw new Exception("Los datos no tienen la clave 'corte_tickets'");
    }
    if (!isset($datos['input_pordefecto'])) {
        throw new Exception("Los datos no tienen la clave 'input_pordefecto'");
    }
    if (!isset($datos['campo_peso'])) {
        throw new Exception("Los datos no tienen la clave 'campo_peso'");
    }
    if (!isset($datos['btn_familias'])) {
        throw new Exception("Los datos no tienen la clave 'btn_familias'");
    }
    if (!isset($datos['incidencias_mostrar_Select'])) {
        throw new Exception("Los datos no tienen la clave 'incidencias_mostrar_Select'");
    }
    if (!isset($datos['incidencias_usuario_Defecto'])) {
        throw new Exception("Los datos no tienen la clave 'incidencias_usuario_Defecto'");
    }

    actualizarXML($xml, $datos);
}

function actualizarXML($xml, $datos)
{
    // @ Objetivo:
    // Actualizar el XML cuando el campo de la configuración cambie
    if ($xml->impresion_ticket != $datos['impresion_ticket']) {
        $xml->impresion_ticket = $datos['impresion_ticket'];
    }
    if ($xml->impresora_ticket != $datos['impresora_ticket']) {
        $xml->impresora_ticket = $datos['impresora_ticket'];
    }
    if ($xml->corte_tickets != $datos['corte_tickets']) {
        $xml->corte_tickets = $datos['corte_tickets'];
    }
    if ($xml->input_pordefecto != $datos['input_pordefecto']) {
        $xml->input_pordefecto = $datos['input_pordefecto'];
    }
    if ($xml->campo_peso != $datos['campo_peso']) {
        $xml->campo_peso = $datos['campo_peso'];
    }
    if ($xml->btn_familias != $datos['btn_familias']) {
        $xml->btn_familias = $datos['btn_familias'];
    }
    if ($xml->incidencias[0] != $datos['incidencias_mostrar_Select']) {
        $xml->incidencias[0] = $datos['incidencias_mostrar_Select'];
    }
    if ($xml->incidencias[1] != $datos['incidencias_usuario_Defecto']) {
        $xml->incidencias[1] = $datos['incidencias_usuario_Defecto'];
    }

    return $xml;
}

function pdfTicket($datosImpresion, $fichero)
{
    // @ Objetivo:
    // Escribir un ticket en PDF con la forma del ticket de papel, para guardarlo o enviarlo.
    // Imita lo que tareas/impresoraTicket.php manda a la impresora: 42 columnas de letra de ancho fijo en un rollo
    // de 80 mm, cada parte con su tamaño, centrado hasta el total y a la derecha el total y el pago.
    // Es una sola página, con el alto que pidan sus líneas.
    // @ Parametros:
    // 	$datosImpresion -> (array) El ticket preparado con prepararParaImprimirTicket().
    // 	$fichero -> (string) Dónde se escribe el PDF.
    // Se pinta una vez para medir el alto y otra en una página de ese alto.
    $medida = pdfTicketPagina(2000);
    pdfTicketPintar($medida, $datosImpresion);
    $alto = ceil($medida->GetY()) + 4;
    $pdf = pdfTicketPagina($alto);
    pdfTicketPintar($pdf, $datosImpresion);
    $pdf->Output($fichero, 'F');
}

function pdfTicketPagina($alto)
{
    // @ Objetivo:
    // Una página de 80 mm de ancho y el alto dado, sin cabecera ni pie, con 4 mm de margen.
    // @ Parametros:
    //     $alto -> (int) Los milímetros de alto.
    // @ Devolvemos:
    //     (TCPDF) La página.
    $pdf = new TCPDF('P', 'mm', array(80, $alto), true, 'UTF-8', false);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(4, 4, 4);
    $pdf->setCellPaddings(0, 0, 0, 0);
    $pdf->SetAutoPageBreak(false);
    $pdf->AddPage();
    return $pdf;
}

function pdfTicketPintar($pdf, $datosImpresion)
{
    // @ Objetivo:
    // Pintar el ticket en el PDF como lo imprime la impresora.
    // @ Parametros:
    //     $pdf -> (TCPDF) La página.
    //     $datosImpresion -> (array) El ticket preparado con prepararParaImprimirTicket().
    $columnas = 42;
    // Los puntos de la letra para que quepan las 42 columnas en los 72 mm útiles
    $base = 72 / ($columnas * 0.6) / 0.3528;
    // La tienda, a cuádruple ancho y doble alto, partida por palabras para que el nombre quepa entero
    pdfTicketTexto($pdf, $datosImpresion['cabecera1'], $base, 4, 2, 'C', true);
    pdfTicketTexto($pdf, $datosImpresion['cabecera1-datos'], $base, 1, 1, 'C');
    pdfTicketTexto($pdf, $datosImpresion['cabecera2'], $base, 2, 1, 'C');
    pdfTicketTexto($pdf, $datosImpresion['cabecera2-datos'], $base, 1, 1, 'C');
    pdfTicketTexto($pdf, $datosImpresion['body'], $base, 1, 1, 'C');
    pdfTicketTexto($pdf, $datosImpresion['pie-datos'], $base, 1, 1, 'C');
    // El total: «Total:» con la letra normal y el importe a doble ancho y alto, a la derecha
    $pdf->setFontStretching(100);
    $html = '<span style="font-family:dejavusansmono;font-size:' . $base . 'pt">Total:</span>'
        . '<span style="font-family:dejavusansmono;font-size:' . ($base * 2) . 'pt">'
        . htmlspecialchars($datosImpresion['pie-total'], ENT_QUOTES, 'UTF-8') . '€</span>';
    $pdf->writeHTMLCell(0, 0, '', '', $html, 0, 1, false, true, 'R');
    $pdf->Ln(2);
    pdfTicketTexto($pdf, 'Forma pago:' . $datosImpresion['pie-formaPago'] . '  - Entregado:' . $datosImpresion['pie-entregado']
        . "\nCambio:" . $datosImpresion['pie-cambio'], $base, 1, 1, 'R');
    pdfTicketTexto($pdf, $datosImpresion['pie-datos2'], $base, 1, 1, 'C');
}

function pdfTicketTexto($pdf, $texto, $base, $ancho, $alto, $alineacion, $porPalabras = false)
{
    // @ Objetivo:
    // Escribir un texto del ticket con el tamaño de la impresora: $ancho y $alto como setTextSize().
    // Cada línea se parte cada tantos caracteres como quepan, como hace la impresora, o por palabras.
    // @ Parametros:
    //     $pdf -> (TCPDF) La página.
    //     $texto -> (string) El texto, con sus saltos de línea.
    //     $base -> (float) Los puntos de la letra de tamaño 1.
    //     $ancho, $alto -> (int) El tamaño de la impresora.
    //     $alineacion -> (string) L, C o R.
    //     $porPalabras -> (bool) Partir por palabras en lugar de por caracteres.
    $columnas = intdiv(42, $ancho);
    $pdf->SetFont('dejavusansmono', '', $base * $alto);
    $pdf->setFontStretching(100 * $ancho / $alto);
    $altoLinea = $base * $alto * 0.3528 * 1.15;
    foreach (explode("\n", rtrim($texto, "\n")) as $linea) {
        if ($porPalabras) {
            // Por palabras, contando letras y no bytes; una palabra más larga que la línea, partida
            $trozos = array();
            $actual = '';
            foreach (explode(' ', $linea) as $palabra) {
                $conPalabra = ($actual === '') ? $palabra : $actual . ' ' . $palabra;
                if (mb_strlen($conPalabra) <= $columnas) {
                    $actual = $conPalabra;
                } else {
                    if ($actual !== '') {
                        $trozos[] = $actual;
                    }
                    $partes = mb_str_split($palabra, $columnas);
                    $actual = array_pop($partes);
                    $trozos = array_merge($trozos, $partes);
                }
            }
            $trozos[] = $actual;
        } else {
            $trozos = ($linea === '') ? array('') : mb_str_split($linea, $columnas);
        }
        foreach ($trozos as $trozo) {
            $pdf->Cell(0, $altoLinea, $trozo, 0, 1, $alineacion);
        }
    }
}

function motivoTicketNoLeido($ticket)
{
    // @ Objetivo:
    // Decir por qué no se puede usar un ticket leído con obtenerUnTicket(): el que no existe, sin cabecera, no se
    // encuentra; el que existe y se leyó con error, con los mensajes de la lectura.
    // @ Parametros:
    //     $ticket -> (array) Lo que devuelve obtenerUnTicket().
    // @ Devolvemos:
    //     (string) El motivo.
    $respuesta = 'No se encuentra el ticket.';
    if (isset($ticket['cabecera'])) {
        $mensajes = array();
        foreach ($ticket['error'] ?? array() as $error) {
            if (isset($error['mensaje'])) {
                $mensajes[] = $error['mensaje'];
            } elseif (isset($error['error']['mensaje'])) {
                $mensajes[] = $error['error']['mensaje'];
            }
        }
        $respuesta = 'El ticket no se pudo leer: ' . implode(' ', $mensajes);
    }
    return $respuesta;
}
