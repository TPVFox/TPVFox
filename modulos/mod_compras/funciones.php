<?php
require_once __DIR__ . '/../../clases/DB.php';
include_once './../../inicial.php';
include_once $URLCom . '/configuracion.php';
include_once $URLCom . '/clases/FormasPago.php';
include_once $URLCom . '/clases/articulos.php';
//~ include_once $URLCom.'/clases/ClaseTablaTienda.php';
include_once $URLCom . '/modulos/mod_tienda/clases/ClaseTienda.php';
include_once $URLCom . '/clases/imprimir.php';



function htmlProveedores($busqueda, $dedonde, $idcaja, $proveedores = array())
{
    // @ Objetivo:
    // Montar el hmtl para mostrar con los proveeodr si los hubiera.
    // @ parametros:
    //      $busqueda -> El valor a buscar,aunque puede venir vacio..
    //      $dedonde  -> Nos indica de donde viene. ()
    $resultado = array();
    $resultado['encontrados'] = count($proveedores);
    $resultado['html'] = '<label>Busqueda Proveedor en ' . $dedonde . '</label>'
        . '<input id="cajaBusquedaproveedor" name="valorproveedor" placeholder="Buscar"'
        . 'size="13" data-obj="cajaBusquedaproveedor" value="' . htmlspecialchars($busqueda, ENT_QUOTES)
        . '" onkeydown="controlEventos(event)" type="text">';

    if (count($proveedores) > 10) {
        $resultado['html'] .= '<span> Se muestra 10 proveedores de ' . count($proveedores) . '</span>';
    }
    $resultado['html'] .= '<table class="table table-striped"><thead>'
        . ' <th></th> <th>Nombre</th><th>Razon social</th><th>NIF</th></thead><tbody>';
    if (count($proveedores) > 0) {
        $contador_inactivo = 0;
        $pintados = 0;
        foreach ($proveedores as $key => $proveedor) {
            $clase_inactiva = '';
            if ($proveedor['estado'] == 'inactivo') {
                $clase_inactiva = ' danger';
                $contador_inactivo++;
            }
            $resultado['html'] .= '<tr id="Fila_' . $key
                . '" class="FilaModal'
                . $clase_inactiva . '" onclick="buscarProveedor(' . "'" . $dedonde . "'" . ' , '
                . "'id_proveedor'" . ', ' . $proveedor['idProveedor'] . ', ' . "'popup'" . ');" >'
                . '<td id="C' . $key . '_Lin" >'
                . '<input id="N_'
                . $key . '" name="filaproveedor" '
                . 'data-obj="idN" onkeydown="controlEventos(event)" type="image"  alt="">'
                . '<span  class="glyphicon glyphicon-plus-sign agregar"></span></td>'
                . '<td>' . htmlspecialchars($proveedor['nombrecomercial'], ENT_QUOTES) . '</td>'
                . '<td>' . htmlentities($proveedor['razonsocial'], ENT_QUOTES) . '</td>'
                . '<td>' . htmlspecialchars($proveedor['nif'], ENT_QUOTES) . '</td>'
                . '</tr>';
            $pintados++;
            if ($pintados === 10) {
                // Solo mostramos 10 como máximo.
                break;
            }
        }
        if ($contador_inactivo > 0) {
            $resultado['html'] .=   ' <div class="alert alert-danger">'
                . 'Recuerda que los proveedores INACTIVOS están Rojo, no se puede añadir</div> ';
        }
    } else {
        // No se encontro nada con esa busqueda.
        $resultado['html'] .= ' <div class="alert alert-warning">No se encontro ningun proveedor, para esa busqueda</div> ';
    }
    $resultado['html'] .= '</tbody></table>';
    // Ahora generamos objetos de filas.
    // Objetos queremos controlar.
    return $resultado;
}

function BuscarProductos($id_input, $campoAbuscar, $idcaja, $busqueda, $BDTpv, $idProveedor)
{
    // @ Objetivo:
    //  Es buscar por Referencia / Codbarras / Descripcion nombre.
    // @ Parametros:
    //      campoAbuscar-> indicamos que campo estamos buscando.
    //      busqueda -- string a buscar, puede contener varias palabras
    //      BDTpv-> conexion a la base datos.
    //      vuelta = 1, para buscar algo identico, si viene con 2 busca con %like% segunda llamada
    $resultado = array();
    $palabras = array();
    $products = array();
    $busqueda = trim($busqueda);
    $palabras = explode(' ', $busqueda); // array de varias palabras, si las hay..
    $resultado['palabras'] = $palabras;
    $resultado['datos'] = array();
    // El campo de búsqueda es un identificador (columna): no se puede
    // parametrizar, así que se restringe a la lista blanca de columnas
    // (los valores válidos de parametros.xml). $campoAbuscar viene de $_POST.
    $columnasPermitidas = array('a.idArticulo', 'at.crefTienda', 'p.crefProveedor', 'ac.codBarras', 'a.articulo_name');
    if (!in_array($campoAbuscar, $columnasPermitidas, true)) {
        $resultado['error'] = 'CampoNoValido';
        return $resultado;
    }

    $likes = array();
    $paramsLike = array();
    $whereIdentico = array();
    $paramsIdentico = array();
    foreach ($palabras as $palabra) {
        // El campo ya está en la lista blanca; la palabra va como parámetro.
        $likes[] =  $campoAbuscar . ' LIKE ? ';
        $paramsLike[] = '%' . $palabra . '%';
        $whereIdentico[] = $campoAbuscar . ' = ?';
        $paramsIdentico[] = $palabra;
    }
    //si vuelta es distinto de 1 es que entra por 2da vez busca %likes%
    $busquedas = array();
    if ($palabra !== '') {
        if ($idcaja == "cajaBusqueda") {
            $busquedas[] = array('where' => implode(' and ', $likes), 'params' => $paramsLike);
        } else {
            if ($idcaja !== "Descripcion") {
                $busquedas[] = array('where' => implode(' and ', $whereIdentico), 'params' => $paramsIdentico);
            }
            $busquedas[] = array('where' => implode(' and ', $likes), 'params' => $paramsLike);
        }
    }

    foreach ($busquedas as $i => $buscar) {
        $sql = 'SELECT a.`idArticulo` , a.`articulo_name` , ac.`codBarras` , a.ultimoCoste,
             at.crefTienda ,p.`crefProveedor` as ref_prov, p.coste, p.fechaActualizacion,  a.`iva` , a.estado as estadoTabla, a.tipo'
            . ' FROM `articulos` AS a LEFT JOIN `articulosCodigoBarras` AS ac '
            . ' ON a.idArticulo = ac.idArticulo '
            . '  LEFT JOIN `articulosTiendas` '
            . ' AS at ON a.idArticulo = at.idArticulo AND at.idTienda =1 left join articulosProveedores
            as p on a.idArticulo=p.`idArticulo` and p.idProveedor= ? WHERE '
            . $buscar['where'] . ' group by  a.idArticulo LIMIT 0 , 30 ';
        $resultado['sql'][] = $sql;
        // idProveedor es el primer ? (del JOIN); los valores del WHERE van después.
        $res = (new DB($BDTpv))->pquery($sql, array_merge(array($idProveedor), $buscar['params']));
        if ($i === 0) {
            // Es la primera busqueda ( es decir puede ser la identico, no volvemos a buscar. )
            if (isset($res->num_rows) && $res->num_rows > 0) {
                break;
            }
        }
        if (mysqli_error($BDTpv)) {
            //compruebo error en consulta
            $resultado['error'] = $BDTpv->error_list;
            // Volvemo y salimos de bucle ya que hubo un error.
            return $resultado;
        }
    }
    if (isset($res->num_rows) && $res->num_rows > 0) {
        //fetch_assoc es un boleano..
        while ($fila = $res->fetch_assoc()) {
            $resultado['datos'][] = $fila;
        }
    }
    return $resultado;
}

function enlaceFlechaFactura($CFac, $numeroFactura, $idProveedor, $tipo, $titulo, $icono)
{
    // @ Objetivo:
    // El enlace de una flecha de la factura: a la anterior o a la siguiente por su número, de todas o de
    // un proveedor, enlazada con el identificador de la factura hallada.
    // @ Parametros:
    // $numeroFactura -> (int) Número de la factura abierta.
    // $idProveedor -> (int) 0 para todas las facturas, o el proveedor.
    // $tipo -> (string) 'anterior' o 'siguiente'.
    // @ Devolvemos:
    // (string) El html del enlace, o vacío si no hay factura a la que ir.
    $html = '';
    $numero = $CFac->getFacturaAnteriorSiguiente($numeroFactura, $idProveedor, $tipo);
    if (!is_array($numero) && intval($numero) > 0) {
        $factura = $CFac->buscarFacturaNumero(intval($numero));
        if (isset($factura['id'])) {
            $html = ' <a class="nohistory" href="factura.php?id=' . intval($factura['id'])
                . '&accion=ver" title="' . $titulo . '">'
                . '<span class="glyphicon ' . $icono . '"></span></a> ';
        }
    }
    return $html;
}

function enlaceFlechaAlbaran($CAlb, $numeroAlbaran, $idProveedor, $tipo, $titulo, $icono)
{
    // @ Objetivo:
    // El enlace de una flecha del albarán: al anterior o al siguiente por su número, de todos o de un proveedor,
    // enlazado con el identificador del albarán hallado. Como enlaceFlechaFactura().
    // @ Devolvemos:
    // (string) El html del enlace, o vacío si no hay albarán al que ir.
    $html = '';
    $numero = $CAlb->getAlbaranAnteriorSiguiente($numeroAlbaran, $idProveedor, $tipo);
    if (!is_array($numero) && intval($numero) > 0) {
        $albaran = $CAlb->buscarAlbaranNumero(intval($numero));
        if (isset($albaran['id'])) {
            $html = ' <a class="nohistory" href="albaran.php?id=' . intval($albaran['id'])
                . '&accion=ver" title="' . $titulo . '">'
                . '<span class="glyphicon ' . $icono . '"></span></a> ';
        }
    }
    return $html;
}

function textoParaJs($texto)
{
    // @ Objetivo:
    // Preparar un texto para escribirlo dentro de una cadena de JavaScript entre comillas simples, en la
    // página: se escapan la barra, la comilla, los signos de etiqueta y los saltos de línea.
    // @ Devolvemos:
    // (string) El texto, listo para ir entre las comillas.
    $buscar = array('\\', "'", '<', '>', "\n", "\r");
    $poner = array('\\\\', "\\'", '\\x3C', '\\x3E', '\\n', '\\r');
    return str_replace($buscar, $poner, (string) $texto);
}

function htmlProductos($productos, $id_input, $campoAbuscar, $busqueda, $dedonde)
{
    // @ Objetivo
    // Obtener listado de produtos despues de busqueda.
    $cantidad_productos = count($productos);
    $html = '';
    $campoParaJs = textoParaJs($campoAbuscar);
    // Cambiamos valor parametro campo para que busque correctamente.
    $html = "<script type='text/javascript'>
            cajaBusquedaproductos.parametros.campo=" . "'" . $campoParaJs . "';" . "
            </script>";
    $html .= '<label>Busqueda por ' . htmlspecialchars($id_input, ENT_QUOTES) . '</label>' .
        '<input id="cajaBusqueda" name="' . htmlspecialchars($id_input, ENT_QUOTES) . '" placeholder="Buscar"
            data-obj="cajaBusquedaproductos" size="13" value="'
        . htmlspecialchars($busqueda, ENT_QUOTES) . '" onkeydown="controlEventos(event)" type="text">';
    if ($cantidad_productos > 10) {
        $html .= '<span>10 productos de ' . $cantidad_productos . '</span>';
    }
    if ($cantidad_productos === 0) {
        // Hay que tener en cuenta tambien si la caja tiene datos ya que sino no es lo mismo.
        if (strlen($busqueda) === 0) {
            // Si no encontro resultados, entonces debemos porne una alert y incluso sonorá era guay...
            $html .= '<div class="alert alert-info">' .
                ' <strong>Buscar!</strong> Pon las palabras para buscar productos que consideres.</div>';
        } else {
            // Si no encontro resultados, entonces debemos porne una alert y incluso sonorá era guay...
            $html .= '<div class="alert alert-warning">' .
                ' <strong>Error!</strong> No se encontrado nada con esa busqueda.</div>';
        }
    } else {
        $html .= '<table class="table table-striped"><thead><th></th></thead><tbody>';
        $contad = 0;
        foreach ($productos as $producto) {
            $style = "";
            $datos =    "'" . $id_input . "'," .
                "'" . addslashes(htmlspecialchars($producto['crefTienda'], ENT_COMPAT)) . "','"
                . addslashes(htmlentities($producto['articulo_name'], ENT_COMPAT)) . "','"
                . number_format($producto['iva'], 2) . "','" . $producto['codBarras'] . "','"
                . $producto['ultimoCoste'] . "'," . $producto['idArticulo'] . ", '" . $dedonde . "' , " .
                "'" . addslashes(htmlspecialchars($producto['ref_prov'], ENT_COMPAT)) . "' , '" . $producto['coste'] . "' , '"
                . $producto['fechaActualizacion'] . "' , '" . $producto['tipo'] . "'";
            if (strlen($producto['ref_prov']) == 0 && strlen($producto['coste']) == 0) {
                $style = 'style="opacity:0.5;"';
            }
            if ($producto['estadoTabla'] == "Baja") {
                $style = 'style="background-color:#f5b7b1;"';
                $onclick = "";
            } else {
                $onclick = 'onclick="escribirProductoSeleccionado(' . $datos . ');"';
            }
            $html .= '<tr id="Fila_' . $contad . '" ' . $style . ' class="FilaModal" ' . $onclick .
                ' >' .
                '<td id="C' . $contad . '_Lin" ><input id="N_' . $contad .
                '" name="filaproducto" data-obj="idN"  onkeydown="controlEventos(event)" ' .
                ' type="image"  alt=""><span class="glyphicon glyphicon-plus-sign agregar"></span></td>';
            if ($id_input == "ReferenciaPro") {
                $html .= '<td>' . htmlspecialchars($producto['ref_prov'], ENT_QUOTES) . '</td>';
            } else {
                $html .= '<td>' . htmlspecialchars($producto['crefTienda'], ENT_QUOTES) . '</td>';
            }

            $html   .= '<td>' . htmlspecialchars($producto['articulo_name'], ENT_QUOTES) . '</td>'
                . '<td ' . $style . '>' . $producto['ultimoCoste'] . '</td>'
                . '<td ' . $style . '>' . number_format($producto['coste'], 2, '.', '') . '</td>'

                . '</tr>';
            $contad = $contad + 1;
            if ($contad === 10) {
                break;
            }
        }
        $html .= '</tbody></table>';
    }
    return $html;
}


function tieneCosteCambiado($producto)
{
    // @Objetivo: saber si el coste de la línea ya no es el que traía del proveedor.
    $producto = (array)$producto;
    return isset($producto['CosteAnt'])
        && floatval($producto['CosteAnt']) !== floatval($producto['ultimoCoste']);
}

function htmlLineaProducto($producto, $dedonde, $solo_lectura = '')
{
    //@ Objetivo:
    // Objetivo montar el html de la linea de los productos tanto para pedido, albaran y factura
    //@ Parametros
    // $solo_lectura = No es obligatorio, y si vienes es readonly
    $respuesta = array('html' => '');
    // Las cajas de la linea lanzan sus acciones solo si se pueden editar: en solo lectura (ver) solo se ven
    $eventos = ' onkeydown="controlEventos(event)" onBlur="controlEventos(event)" ';
    if ($solo_lectura !== '') {
        $eventos = '';
    }
    if (!is_array($producto)) {
        // Comprobamos si product es objeto lo convertimos en array.
        $producto = (array)$producto;
    }
    // Valores por defecto o calculo.
    $producto['ultimoCoste'] = floatval($producto['ultimoCoste']);
    $codBarra = "";
    $cant = number_format($producto['nunidades'], 3, '.', '');
    // El importe con IVA se calcula sobre el número: el texto lleva separador de miles
    $importeNumero = $producto['ultimoCoste'] * floatval($producto['nunidades']);
    $importe = number_format(round($importeNumero, 8), 2);
    $importeIva = number_format($importeNumero + ($importeNumero * (floatval($producto['iva']) / 100)), 2);
    $classtr = '';
    $estadoInput = '';
    $funcOnclick = ' eliminarFila(' . $producto['nfila'] . ' , ' . "'" . $dedonde . "'" . ');';
    $iconE_R = '<span class="glyphicon glyphicon-trash"></span>';
    $html_numeroDoc = ''; // Valor por defecto.
    $coste = number_format($producto['ultimoCoste'], 4);
    $html_coste = $coste;
    $html_descripcion = '<td class="detalle">' . htmlspecialchars((string) $producto['cdetalle'], ENT_QUOTES) . '</td>';
    // Si hay valor de ccodbar lo ponemos en variable.
    if (isset($producto['ccodbar'])) {
        if ($producto['ccodbar'] > 0) {
            $codBarra = $producto['ccodbar'];
        }
    }
    // Si el estado es activo lo muestra normal con el boton de eleminar producto si no la linea esta desactivada con el botón de retornar
    if ($producto['estado'] !== 'Activo') {
        $classtr = ' class="tachado" ';
        $estadoInput = 'disabled';
        $funcOnclick = ' retornarFila(' . $producto['nfila'] . ', ' . "'" . $dedonde . "'" . ');';
        $iconE_R = '<span class="glyphicon glyphicon-export"></span>';
    }
    // En el albarán, la línea cuyo coste ya no es el que traía del proveedor se ve de otro color
    if ($dedonde === 'albaran' && tieneCosteCambiado($producto)) {
        $classtr = $classtr === '' ? ' class="warning" ' : ' class="tachado warning" ';
    }
    if ($solo_lectura === '') {
        // Si es solo lectura no se muestra , para evitar que lo elimine
        $btnELiminar_Retornar = '<td class="eliminar"><a onclick="' . $funcOnclick . '">' . $iconE_R . '</a></td>';
    } else {
        $btnELiminar_Retornar = '<td></td>';
    }
    if ($dedonde == "albaran" || $dedonde == "factura") {
        // En albaran y factura se puede cambiar el coste.
        // Ademas se tiene que obtener numdocumento, ya que pudieron ser añadido los productos
        // con un adjunto.
        $html_coste  = '<input type="text" id="ultimo_coste_' . $producto['nfila']
            . '" data-obj="ultimo_coste"' . $eventos
            . ' name="ultimo[]" value="' . number_format($producto['ultimoCoste'], 4, '.', '') . '" ' . $solo_lectura . ' size="4">';

        // Ahora montamos td de numDoc
        $numeroDoc = '';
        // El array de producto, puede traer los dos campos: NumpedPro o Numalbpro
        // por eso se comprueba dedonde.
        if ($dedonde == "albaran") {
            if (isset($producto['idpedpro']) && $producto['idpedpro'] > 0) {
                // Si obtuvo con metodo de la clase AlbCompra
                $numeroDoc = $producto['idpedpro'];
            }
            // Debajo de la caja, el coste que traía la línea, para poder volver a él
            $html_coste .= '<div class="small" id="coste_antes_' . $producto['nfila'] . '">'
                . (tieneCosteCambiado($producto) ? 'antes ' . floatval($producto['CosteAnt']) : '') . '</div>';
        }
        if ($dedonde == "factura") {
            if (isset($producto['Numalbpro']) && $producto['Numalbpro'] > 0) {
                $numeroDoc = $producto['Numalbpro'];
            }
            if (isset($producto['numAlbaran']) && $producto['numAlbaran'] > 0) {
                $numeroDoc = $producto['numAlbaran'];
            }
        }
        $html_numeroDoc = '<td class="Ndocumento">' . $numeroDoc . '</td>';
    } else {
        // Al ser un pedido permitimos editar la descripcion
        $html_descripcion = '<td><input id="Descripcion_Fila_'
            . $producto['nfila'] . '" type="text" data-obj="Descripcion_Fila" '
            . 'name="descripcion[]" value="' . htmlspecialchars((string) $producto['cdetalle'], ENT_QUOTES) . '" size=40 ' . $eventos
            . $solo_lectura . '></td>';
    }
    // ================== Montamos td de referencia de filaProveedor ========================
    // Montamos td de referencia proveedor,
    // Es input, que puede ser solo lectura si $solo_lectura = readonly y no montamos btn_ref_prov ( esto es estado ver)
    // Montamos btn_ref_prov siempre que $solo_lectura esta vacio, aunque no lo mostramos siempre.
    // Solo mostramos btn_ref_prov cuando contienes datos $producto[ref_prov], asi identificamos aquellos que metimos nuevos en ese momento.
    $btn_ref_prov = '';
    $displayRefProv = 'display:none'; // Por defecto si no existe.
    $ref_prov = 'value="" placeholder="ref"'; // Por defecto si no existe.
    if (isset($producto['ref_prov'])) {
        // Existe -- Ahora compruebo si tiene datos.
        if (strlen($producto['ref_prov']) > 0) {
            $displayRefProv = 'text-align: right'; // Para mostrar btn_ref_prov
            $ref_prov = 'value="' . htmlspecialchars((string) $producto['ref_prov'], ENT_QUOTES) . '"';
        }
    }
    if ($solo_lectura === '') {
        // Montamos btn_ref_prov referencia proveedor.
        $btn_ref_prov = '<a onclick="permitirModificarReferenciaProveedor(' . "'" . 'Proveedor_Fila_'
            . $producto['nfila'] . "'" . ')" style="' . $displayRefProv . '" id="enlaceCambio'
            . $producto['nfila'] . '">'
            . '<span class="glyphicon glyphicon-cog"></span>'
            . '</a>';
    }
    $filaProveedor = '<td><input id="Proveedor_Fila_'
        . $producto['nfila'] . '" type="text" data-obj="Proveedor_Fila" '
        . 'name="proveedor_fila[]" ' . $ref_prov . ' size="7" ' . $eventos
        . $solo_lectura . '>' . $btn_ref_prov;
    $filaProveedor .= '</td>';
    // =================  FIN de montar td de referencia de filaProveedor  ==============================

    $respuesta['html'] .= '<tr id="Row' . ($producto['nfila']) . '" ' . $classtr . '>'
        . '<td class="linea">' . $producto['nfila'] . '</td>'
        . $html_numeroDoc
        . '<td class="idArticulo">' . $producto['idArticulo'] . '</td>'
        . '<td class="referencia">' . htmlspecialchars((string) $producto['cref'], ENT_QUOTES) . '</td>' . $filaProveedor
        . '<td class="codbarras">' . htmlspecialchars((string) $codBarra, ENT_QUOTES) . '</td>'
        . $html_descripcion
        . '<td><input class="unidad" id="Unidad_Fila_' . $producto['nfila']
        . '" type="text" data-obj="Unidad_Fila"  '
        . ' pattern="[-+]?[0-9]*[.]?[0-9]+" name="unidad[]" placeholder="unidad"'
        . ' size="4"  value="' . $cant . '" ' . $solo_lectura . ' '
        . $estadoInput . $eventos . '/></td>'
        . '<td class="pvp">' . $html_coste . '</td>'
        . '<td class="tipoiva">' . $producto['iva'] . '%</td>'
        . '<td  id="N' . $producto['nfila'] . '_Importe" class="importe" >'
        . $importe . '</td>'
        . '<td class="ImporteIva" id="N' . $producto['nfila'] . '_ImporteIva">' . $importeIva . '</td>'
        . $btnELiminar_Retornar . '</tr>';

    $respuesta['productos'] = $producto;
    return $respuesta;
}

function modificarArrayProductos($productos)
{
    //@Objetivo:
    // Modificar el array de productos para poder trabajar en facturas , pedidos y albaranes
    $respuesta = array();
    foreach ($productos as $producto) {
        $pro = array(
            'ccodbar'       => $producto['ccodbar'],
            'cdetalle'      => $producto['cdetalle'],
            'cref'          => $producto['cref'],
            'ref_prov'      => $producto['ref_prov'],
            'estado'        => $producto['estadoLinea'],
            'idArticulo'    => $producto['idArticulo'],
            'importe'       => $producto['costeSiva'] * $producto['nunidades'],
            'iva'           => $producto['iva'],
            'ncant'         => $producto['ncant'],
            'nfila'         => $producto['nfila'],
            'nunidades'     => $producto['nunidades'],
            'ultimoCoste'   => $producto['costeSiva']
        );
        if (isset($producto['Numpedpro'])) {
            $pro['numPedido'] = $producto['Numpedpro'];
        }
        if (isset($producto['Numalbpro'])) {
            $pro['numAlbaran'] = $producto['Numalbpro'];
        }
        array_push($respuesta, $pro);
    }
    return $respuesta;
}

function modalAdjunto($adjuntos, $dedonde, $BDTpv)
{
    //@Objetivo:
    //retornar el html dle modal de adjuntos tanto como si buscamos un pedido en albaranes o un albarán en facturas
    $respuesta = array(
        'html' => ""
    );
    $respuesta['html']  .= '<table class="table table-striped"><thead>'
        . '<th><td>Número</td><td>Fecha</td>';
    if ($dedonde == "factura") {
        $respuesta['html']  .= '<td>Fecha Venci</td><td>Forma Pago</td><td>Su Número</td>';
    }
    $respuesta['html']  .= '<td>TotalCiva</td>';
    if ($dedonde == "factura") {
        $respuesta['html']  .= '<td>TotalSiva</td></th></thead><tbody>';
    }
    $contad = 0;
    foreach ($adjuntos as $adjunto) {
        $fecha = date_create($adjunto['Fecha']);
        if ($dedonde == "albaran") {
            $numAdjunto = $adjunto['Numpedpro'];
        } else {
            $numAdjunto = $adjunto['Numalbpro'];
        }
        $fecha = date_format($fecha, 'Y-m-d');
        $respuesta['html']  .= '<tr id="Fila_' . $contad . '" class="FilaModal" onclick="buscarAdjunto('
            . "'" . $dedonde . "'" . ', ' . $numAdjunto . ');">';

        $respuesta['html']  .= '<td id="C' . $contad . '_Lin" ><input id="N_' . $contad
            . '" name="filaproducto" data-obj="idN" onkeydown="controlEventos(event)"
         type="image"  alt=""><span  class="glyphicon glyphicon-plus-sign agregar"></span></td>';
        $respuesta['html']  .= '<td>' . $numAdjunto . '</td><td>' . $fecha . '</td>';
        if ($dedonde == "factura") {
            $fechaVenci = "";
            $textformaPago = "";
            if (isset($adjunto['FechaVencimiento'])) {
                if ($adjunto['FechaVencimiento'] != "0000-00-00") {
                    $fechaVenci = $adjunto['FechaVencimiento'];
                }
            }
            if ($adjunto['formaPago']) {
                $formasPago = new FormasPago($BDTpv);
                $datosFormaPago = $formasPago->datosPrincipal($adjunto['formaPago']);
                $textformaPago = $datosFormaPago['descripcion'];
            }
            $respuesta['html']  .= '<td>' . $fechaVenci . '</td><td>' . $textformaPago . '</td>';
            $respuesta['html'] .= ControladorComun::insertTd($adjunto['Su_numero']);
        }
        $respuesta['html']  .= '<td>' . $adjunto['total'] . '</td>';
        if ($dedonde == "factura") {
            $respuesta['html']  .= '<td>' . $adjunto['totalSiva'] . '</td></tr>';
        }
        $contad = $contad + 1;
        if ($contad === 30) {
            // Mostramos solo 10 albaranes...
            // Un problema. ( Puede haber muchos mas);
            break;
        }
    }
    $respuesta['html'] .= '</tbody></table>';
    return $respuesta;
}

function modalSelectEstadoAlbaranes()
{
    // @Objetivo:
    // Obtener los posibles estados de albaranes compra
    // Lo preparamos para en el futuro cambiar la columna estado a ENUM en la BD.
    $estados = [
        'Guardado'   => 'Guardado',
        'Exportado'  => 'Exportado',
        'Importado'  => 'Importado',
        'Facturado'  => 'Facturado',
        'Validado'  => 'Validado', // Este estado sirve para validar albaranes sin necesidad de facturarlos, sirve para usar los albaranes Guardados como albaranes en proceso.
    ];

    $options = '<option value="">Seleccione un estado</option>';

    foreach ($estados as $value => $label) {
        $options .= "<option value=\"{$value}\">{$label}</option>";
    }

    $html = "";
    $html .= ' <div>
            <label>Nuevo estado para albaranes: </label>
            <select id="Nuevo_estado_albaranes" class="estados">
                <option value="0"></option>'
        . $options .
        '
            </select>
            <button class="btn btn-primary" onclick="cambiarEstadoVariosAlbaranes()">Cambiar</button>
            </div>';
    return $html;
}


function lineaAdjunto($adjunto, $dedonde, $accion = 'editar')
{
    //@Objetivo:
    //Retornar el html de la linea de adjuntos(esto puede ser un pedido en albarán o un albarán en factura).
    //@Parametros:
    //adjunto: los datos del albarán o pedido a adjuntar
    //dedonde: de donde venimos si de albarán o de factura
    //accion : que puede hacer.
    $respuesta['html'] = "";
    if (isset($adjunto)) {
        if ($adjunto['estado']) {
            if (isset($adjunto['NumAdjunto'])) {
                $num = $adjunto['NumAdjunto'];
            }
            if (isset($adjunto['Numpedpro'])) {
                $num = $adjunto['Numpedpro'];
            }
            if ($adjunto['estado'] == "activo") {
                $funcOnclick = ' eliminarAdjunto(' . $num . ' , ' . "'" . $dedonde . "'" . ' , ' . $adjunto['nfila'] . ');';
                $btnELiminar_Retornar = '<td class="eliminar"><a onclick="' . $funcOnclick . '">
                <span class="glyphicon glyphicon-trash"></span></a></td>';
                $classtr = '';
                $estadoInput = '';
            } else {
                $classtr = ' class="tachado" ';
                $estadoInput = 'disabled';
                $funcOnclick = ' retornarAdjunto(' . $num . ', ' . "'" . $dedonde . "'" . ', ' . $adjunto['nfila'] . ');';
                $btnELiminar_Retornar = '<td class="eliminar"><a onclick="' . $funcOnclick . '">
                <span class="glyphicon glyphicon-export"></span></a></td>';
            }
        }
        $respuesta['html'] .= '<tr id="lineaP' . ($adjunto['nfila']) . '" ' . $classtr . '>';
        if (isset($adjunto['NumAdjunto'])) {
            if ($dedonde == "factura") {
                $href = "./albaran.php?id=" . $adjunto['NumAdjunto'] . "&accion=ver";
            } else {
                $href = "./pedido.php?id=" . $adjunto['NumAdjunto'] . "&accion=ver";
            }
            $respuesta['html'] .= '<td><a href="' . $href . '">' . $adjunto['NumAdjunto'] . '</a></td>';
        }
        if ($dedonde == "factura") {
            $a = (isset($adjunto['Su_numero'])) ? $adjunto['Su_numero'] : '';
            $respuesta['html'] .= '<td>' . $a . '</td>';
        }
        $date = date_create($adjunto['fecha']);
        $fecha = date_format($date, 'd-m-Y');
        $totalSiva = (isset($adjunto['totalSiva'])) ? $adjunto['totalSiva'] : '0.00';
        $respuesta['html'] .= '<td>' . $fecha . '</td>' .
            '<td>' . number_format($totalSiva, 2, '.', '') . '</td>' .
            '<td>' . $adjunto['total'] . '</td>';

        if ($accion !== 'ver') {
            $respuesta['html'] .= $btnELiminar_Retornar;
        }
        $respuesta['html'] .= '</tr>';
    }
    return $respuesta;
}

function modificarArrayAdjunto($adjuntos, $BDTpv, $dedonde)
{
    $respuesta = array();
    $i = 1;
    $res = array();
    foreach ($adjuntos as $adjunto) {
        if ($dedonde == "albaran") {
            $res['NumAdjunto'] = $adjunto['numPedido'];
            $datosAdjunto = (new DB($BDTpv))->pquery('SELECT * FROM pedprot WHERE id= ?', array($adjunto['idPedido']));
        } else {
            $res['NumAdjunto'] = $adjunto['numAlbaran'];
            $datosAdjunto = (new DB($BDTpv))->pquery('SELECT a.Su_numero, a.Numalbpro , a.Fecha , a.total,
            a.id , a.FechaVencimiento, a.idProveedor , a.formaPago , sum(b.totalbase) as
            totalSiva FROM albprot as a INNER JOIN albproIva as b on a.
            `id`=b.idalbpro where a.Numalbpro= ? GROUP by a.id ', array($adjunto['idAlbaran']));
        }

        while ($fila = $datosAdjunto->fetch_assoc()) {
            $adj = $fila;
            $res['idAdjunto'] = $adj['id'];
            $res['idPePro'] = $adj['idProveedor'];
            $res['total'] = $adj['total'];
            $res['fecha'] = $adj['Fecha'];

            if ($dedonde !== "albaran") {
                $res['totalSiva'] = $adj['totalSiva'];
                $res['Su_numero'] = $adj['Su_numero'];
            }
        }
        $res['estado'] = "activo";
        $res['nfila'] = $i;
        array_push($respuesta, $res);
        $i++;
    }
    return $respuesta;
}

function generarPDFTemporal($dedonde, $id, $BDTpv, $idTienda, $rutatmp, $URLCom)
{

    $nombreTmp = $dedonde . "compras.pdf";
    $htmlImprimir = montarHTMLimprimir($id, $BDTpv, $dedonde, $idTienda);
    $cabecera = $htmlImprimir['cabecera'];
    $margen_top_caja_texto = 56;
    $html = $htmlImprimir['html'];
    include_once $URLCom . '/controllers/planImprimir.php';

    $ficheroCompleto = $rutatmp . '/' . $nombreTmp;

    return $ficheroCompleto;
}

function htmlFormularioEmail($destinatario, $conf_email, $id, $dedonde, $idTienda)
{
    $html = '   <div class="row">' .
        '        <div class="col-md-12">' .
        '            <div class="well well-sm">' .
        '                 <form class="form-horizontal" id="FormEmail"  method="post">' .
        '                    <fieldset>' .
        '                        <div class="form-group">' .
        '                            <span class="col-md-1 col-md-offset-2 text-center"><i class="glyphicon glyphicon-user"></i></span>' .
        '                            <div class="col-md-8">' .
        '                                <input id="email" name="destinatario" type="text" class="form-control" value ="' . $destinatario . '" readonly>' .
        '                            </div>' .
        '                        </div>' .
        '                        <div class="form-group">' .
        '                            <span class="col-md-1 col-md-offset-2 text-center"><i class="glyphicon glyphicon-pencil"></i></span>' .
        '                            <div class="col-md-12">' .
        '                                <input id="asunto" name="asunto" type="text"  class="form-control" value="' . $conf_email['asunto'] . '">' .
        '                            </div>' .
        '                        </div>' .
        '                        <div class="form-group">' .
        '                            <span class="col-md-1 col-md-offset-2 text-center"><i class="glyphicon glyphicon-pencil"></i></span>' .
        '                            <div class="col-md-12">' .
        '                                <textarea class="form-control" id="message" name="message" placeholder="Enter your massage for us here. We will get back to you within 2 business days." rows="7">' . $conf_email['body'] . '</textarea>' .
        '                            </div>' .
        '                       </div>' .
        '                        <div class="form-group">' .
        '                            <div class="col-md-12 text-center">' .
        '                               <input name="id" type="hidden" value="' . $id . '">' .
        '                               <input name="dedonde" type="hidden" value="' . $dedonde . '">' .
        '                               <input name="idTienda" type="hidden" value="' . $idTienda . '">' .
        '                               <input name="pulsado" type="hidden" value="enviarEmail">' .
        '                               <input type="button" class="btn btn-primary btn-lg" id="botonenviar" onclick="enviarCorreo(this)"  value="Enviar">' .
        '                            </div>' .
        '                        </div>' .
        '                    </fieldset>' .
        '                </form>' .
        '            </div>' .
        '        </div>' .
        '   </div>';
    return $html;
}

function comprobarAlbaran($idProveedor, $BDTpv)
{
    $Calb = new AlbaranesCompras($BDTpv);
    $estado = "Guardado";
    $bandera = 0;
    $con = $Calb->albaranesProveedorGuardado($idProveedor, $estado);
    if (count($con) > 0) {
        $bandera = 1;
    }
    return $bandera;
}


function htmlTotales($Datostotales)
{
    $htmlIvas['html'] = '';
    $totalBase = 0;
    $totaliva = 0;
    if (isset($Datostotales['desglose'])) {
        foreach ($Datostotales['desglose'] as  $key => $basesYivas) {
            $key = intval($key);
            $htmlIvas['html'] .= '<tr id="line' . $key . '">'
                . '<td id="tipo' . $key . '"> ' . $key . '%</td>'
                . '<td id="base' . $key . '"> ' . number_format($basesYivas['base'], 2) . '</td>'
                . '<td id="iva' . $key . '">' . number_format($basesYivas['iva'], 2) . '</td>'
                . '</tr>';
            $totalBase = $totalBase + $basesYivas['base'];
            $totaliva = $totaliva + $basesYivas['iva'];
        }
        // Fila "Totales": suma de los valores redondeados por tipo mostrados arriba.
        // Puede diferir del TOTAL en ±0,01€ por redondeo — es el comportamiento estándar.
        $htmlIvas['html'] .= '<tr>'
            . '<td> Totales </td>'
            . '<td>' . number_format($totalBase, 2) . '</td>'
            . '<td>' . number_format($totaliva, 2) . '</td>'
            . '</tr>'

            . '<tr>'
            . '<td>            <h3>TOTAL</h3></td>
                       <td colspan="2">
                    <div class="totalImporte" style="font-size: 3em;">'
            . (isset($Datostotales['total']) ? number_format((float)$Datostotales['total'], 2, '.', '') : '')
            . '</div>'
            . '</td>'
            . '</tr>';
    }
    return $htmlIvas;
}

function cancelarFactura($idFacturaTemporal, $BDTpv)
{
    //@Objetivo: Eliminar la factura temporal y si este tiene alguún albarán adjunto cambiarle
    //el estado a "Guardado"
    //@Parametros:
    //$datosGet: envío los datos de get
    //Si no existe el id Temporal no dejo hacer las funciones siguientes
    //y muestro un error info
    //@Funciones de clase:
    //buscarFacturaTemporal, primero busco los datos de la factura temporal
    //                      comprobación de error sql en la función
    // modEstadoAlbaran, despues compruebo si tengo albaranes adjuntos a la factura
    //              si es así le modifico el estado para que se puedan adjuntar en otro
    //EliminarRegistroTemporal: Por último elimino el registro temporal y como en los
    //                  anteriores compruebo los errores de sql
    $error = array();
    $CFac = new FacturasCompras($BDTpv);
    $CAlb = new AlbaranesCompras($BDTpv);
    if ($idFacturaTemporal > 0) {
        $idFactura = 0;
        $datosFactura = $CFac->buscarFacturaTemporal($idFacturaTemporal);
        if (isset($datosFactura['error'])) {
            $error = array(
                'tipo' => 'Danger!',
                'dato' => $datosFactura['consulta'],
                'class' => 'alert alert-danger',
                'mensaje' => 'Error de SQL '
            );
        } else {
            $albaranes = json_decode($datosFactura['Albaranes'], true);
            if (count($albaranes) > 0) {
                foreach ($albaranes as $albaran) {
                    $mod = $CAlb->modEstadoAlbaran($albaran['idAdjunto'], "Guardado");
                    if (isset($mod['error'])) {
                        $error = array(
                            'tipo' => 'Danger!',
                            'dato' => $mod['consulta'],
                            'class' => 'alert alert-danger',
                            'mensaje' => 'Error de SQL'
                        );
                        break;
                    }
                }
            }
            $eliminarTemporal = $CFac->EliminarRegistroTemporal($idFacturaTemporal, $idFactura);
            if (isset($eliminarTemporal['error'])) {
                $error = array(
                    'tipo' => 'Danger!',
                    'dato' => $eliminarTemporal['consulta'],
                    'class' => 'alert alert-danger',
                    'mensaje' => 'Error de SQL'
                );
            }
        }
    } else {
        $error = array(
            'tipo' => 'Info!',
            'dato' => '',
            'class' => 'alert alert-info',
            'mensaje' => 'Sólo se pueden cancelar las facturas Temporales'
        );
    }
    return $error;
}

function cancelarPedido($idTemporal, $BDTpv)
{
    //@Objetivo: Eliminar el pedido temporal
    //@Parametros:
    //$datosGet: envío los datos de get
    //Si no existe el id Temporal no dejo hacer las funciones siguientes
    //y muestro un error info
    //@Funciones de clase:
    //buscarPedidoTemporal, primero busco los datos del pedido temporal
    //                      comprobación de error sql en la función
    //EliminarRegistroTemporal: Por último elimino el registro temporal y como en los
    //                  anteriores compruebo los errores de sql
    $Cped = new PedidosCompras($BDTpv);
    $error = array();
    $idPedido = 0;
    if ($idTemporal > 0) {

        $datosPedido = $Cped->DatosTemporal($idTemporal);
        if (isset($datosPedido['error'])) {
            $error = array(
                'tipo' => 'Danger!',
                'dato' => $datosPedido['consulta'],
                'class' => 'alert alert-danger',
                'mensaje' => 'Error de SQL '
            );
        } else {
            $eliminarTemporal = $Cped->eliminarTemporal($idTemporal, $idPedido);
            if (isset($eliminarTemporal['error'])) {
                $error = array(
                    'tipo' => 'Danger!',
                    'dato' => $eliminarTemporal['consulta'],
                    'class' => 'alert alert-danger',
                    'mensaje' => 'Error de SQL '
                );
            }
        }
    } else {
        $error = array(
            'tipo' => 'Info!',
            'dato' => '',
            'class' => 'alert alert-info',
            'mensaje' => 'Sólo se pueden cancelar los pedidos Temporales'
        );
    }
    return $error;
}

function cancelarAlbaran($idTemporal, $BDTpv)
{
    //@ Objetivo:
    // Eliminar el albarán temporal
    // Si tiene algún pedido adjunto cambiarle el estado a "Guardado"
    //@ Parametros:
    //$idTemporal: envío los datos de get
    //@ Devolvemos :
    // errores si hubo algun error al cancelarAlbaran temporal.

    $CAlb = new AlbaranesCompras($BDTpv);
    $Cped = new PedidosCompras($BDTpv);
    $error = array();
    $idAlbaran = 0;
    if ($idTemporal > 0) {
        $datosAlbaran = $CAlb->buscarAlbaranTemporal($idTemporal);
        if (isset($datosAlbaran['error'])) {
            $error = array(
                'tipo' => 'Danger!',
                'dato' => $datosAlbaran['consulta'],
                'class' => 'alert alert-danger',
                'mensaje' => 'Error de SQL '
            );
        } else {
            if (isset($datosAlbaran['Pedidos'])) {
                $pedidos = json_decode($datosAlbaran['Pedidos'], true);
                if (count($pedidos) > 0) {
                    foreach ($pedidos as $pedido) {
                        $mod = $Cped->modEstadoPedido($pedido['idAdjunto'], "Guardado");
                        if (isset($mod['error'])) {
                            $error = array(
                                'tipo' => 'Danger!',
                                'dato' => $mod['consulta'],
                                'class' => 'alert alert-danger',
                                'mensaje' => 'Error de SQL '
                            );
                            break;
                        }
                    }
                }
            }
            $eliminarTemporal = $CAlb->EliminarRegistroTemporal($idTemporal, $idAlbaran);
            if (isset($eliminarTemporal['error'])) {
                $error = array(
                    'tipo' => 'Danger!',
                    'dato' => $eliminarTemporal['consulta'],
                    'class' => 'alert alert-danger',
                    'mensaje' => 'Error de SQL '
                );
            }
        }
    } else {
        $error = array(
            'tipo' => 'Info!',
            'dato' => '',
            'class' => 'alert alert-info',
            'mensaje' => 'Sólo se pueden cancelar los albaranes Temporales'
        );
    }
    return $error;
}

function htmlImporteFactura($datos, $BDTpv)
{
    $formaPago = new FormasPago($BDTpv);
    $datosPago = $formaPago->datosPrincipal($datos['forma']);
    $respuesta = array(
        'html' => ""
    );
    $respuesta['html'] .= '<tr><td>' . $datos['importe'] . '</td>'
        . '<td>' . $datos['fecha'] . '</td>'
        . '<td>' . $datosPago['descripcion'] . '</td>'
        . '<td>' . htmlspecialchars((string) $datos['referencia'], ENT_QUOTES) . '</td>'
        . '<td>' . $datos['pendiente'] . '</td></tr>';
    return $respuesta;
}

function htmlFormasVenci($formaVenci, $BDTpv)
{
    $html = "";
    $formasPago = new FormasPago($BDTpv);
    $principal = $formasPago->datosPrincipal(intval($formaVenci));
    if (gettype($principal) === 'array') {
        $html .= '<option value="' . $principal['id'] . '">' . $principal['descripcion'] . '</option>';
    } else {
        $html .= '<option value=""></option>';
    }

    $otras = $formasPago->formadePagoSinPrincipal(intval($formaVenci));
    foreach ($otras as $otra) {
        $html .= '<option value= "' . $otra['id'] . '">' . $otra['descripcion'] . '</option>';
    }
    $respuesta['formas'] = $formaVenci;
    $respuesta['html'] = $html;
    return $respuesta;
}

function modificarArraysImportes($importes, $total)
{
    $importesDef = array();
    foreach ($importes as $importe) {
        $imp = floatval($importe['importe']);
        $total = $total - $imp;
        $total = number_format((float)$total, 2, '.', '');
        $nuevo = array(
            'importe'   => $importe['importe'],
            'fecha'     => $importe['FechaPago'],
            'referencia' => $importe['Referencia'],
            'forma'     => $importe['idFormasPago'],
            'pendiente' => $total
        );
        array_push($importesDef, $nuevo);
    }
    return $importesDef;
}


function htmlDatosAdjuntoProductos($datos, $dedonde)
{
    $total = 0;
    $totalSiva = 0;
    $suNumero = "";
    if (isset($datos['total'])) {
        $total = $datos['total'];
    }
    if (isset($datos['totalSiva'])) {
        $totalSiva = $datos['totalSiva'];
    }
    if (isset($datos['Su_numero'])) {
        $suNumero = $datos['Su_numero'];
    }
    if ($dedonde === 'albaran') {
        $n_adjunto = '<strong>NºPedido: <a href="./pedido.php?id=' . $datos['NumAdjunto'] . '&accion=ver">';
    } else {
        $n_adjunto = '<strong>NºAlbaran: <a href="./albaran.php?id=' . $datos['NumAdjunto'] . '&accion=ver">';
    }
    $n_adjunto .= $datos['NumAdjunto'] . '</a></strong>';
    $respuesta = '<tr class="success">
            <td colspan="2">' . $n_adjunto . '</td>
            <td colspan="3"><strong>Su número:' . $suNumero . '</strong></td>
            <td colspan="2"><strong>Fecha:' . $datos['fecha'] . '</strong></td>
            <td colspan="2"><strong>Total sin IVA:' . $totalSiva . '</strong></td>
            <td><strong>Total con IVA:' . $total . '</strong></td>
            </tr>';
    return $respuesta;
}

function incidenciasAdjuntas($id, $dedonde, $BDTpv, $vista)
{
    include_once('../mod_incidencias/clases/ClaseIncidencia.php');
    $Cindicencia = new ClaseIncidencia($BDTpv);
    // Las del documento y las de los documentos de los que viene
    $incidenciasAdjuntas = $Cindicencia->incidenciasDelDocumento($id, $dedonde, $vista);
    if (isset($incidenciasAdjuntas['error'])) {
        $respuesta['error'] = $incidenciasAdjuntas['error'];
        $respuesta['consulta'] = $incidenciasAdjuntas['consulta'];
    } else {
        $respuesta['datos'] = $incidenciasAdjuntas;
    }
    return $respuesta;
}

function modalIncidenciasAdjuntas($datos)
{
    // Las incidencias del documento, una fila por incidencia: la forma, de la clase de incidencias
    include_once __DIR__ . '/../mod_incidencias/clases/ClaseIncidencia.php';
    return (new ClaseIncidencia(null))->htmlAdjuntas($datos);
}

function productosParaRepetirPedido($lineas, $idProveedor, $BDTpv)
{
    // @ Objetivo:
    // Los productos de un pedido que se repite: de cada línea activa, solo el producto y las unidades, buscado para el
    // proveedor como al añadirlo a mano, con su coste vigente. Un producto de baja entra eliminado.
    // @ Parametros:
    //  $lineas -> (array) Las líneas del pedido, de ProductosPedido().
    //  $idProveedor -> (int) El proveedor del pedido.
    // @ Devolvemos:
    //  (array) 'productos', las líneas del temporal; 'bajas', los nombres de los productos de baja.
    $respuesta = array('productos' => array(), 'bajas' => array());
    foreach ($lineas as $linea) {
        if ($linea['estadoLinea'] !== 'Activo') {
            continue;
        }
        $buscado = BuscarProductos('', 'a.idArticulo', 'idArticulo', $linea['idArticulo'], $BDTpv, $idProveedor);
        if (!isset($buscado['datos'][0])) {
            continue;
        }
        $datos = $buscado['datos'][0];
        // El coste del proveedor; si no lo tiene, el último coste del artículo, como al añadirlo a mano
        $coste = floatval($datos['coste']);
        if ($coste == 0) {
            $coste = floatval($datos['ultimoCoste']);
        }
        $estado = 'Activo';
        if ($datos['estadoTabla'] === 'Baja') {
            $estado = 'Eliminado';
            $respuesta['bajas'][] = $datos['articulo_name'];
        }
        $respuesta['productos'][] = array(
            'idArticulo' => $datos['idArticulo'],
            'cref' => $datos['crefTienda'],
            'ref_prov' => $datos['ref_prov'],
            'ccodbar' => $datos['codBarras'],
            'cdetalle' => $datos['articulo_name'],
            'iva' => $datos['iva'],
            'nunidades' => $linea['nunidades'],
            'ncant' => $linea['nunidades'],
            'estado' => $estado,
            'nfila' => count($respuesta['productos']) + 1,
            'ultimoCoste' => $coste,
            'importe' => $coste * floatval($linea['nunidades'])
        );
    }
    return $respuesta;
}

function pedidoAbiertoDelProveedor($CPed, $idProveedor)
{
    // @ Objetivo:
    // El pedido abierto de un proveedor, al que se añade lo que llega del punto de pedido de POSStock:
    // su temporal más reciente o, si no tiene, su pedido de hoy en estado Guardado. Un pedido
    // «Sin Guardar» ya tiene su temporal; uno facturado o de otro día no está abierto.
    // @ Parametros:
    //  $CPed -> (PedidosCompras) La clase de los pedidos.
    //  $idProveedor -> (int) El proveedor.
    // @ Devolvemos:
    //  (array) Vacío si no hay pedido abierto; si lo hay, 'abierto' ('temporal' o 'pedido'), 'datos' (su fila),
    //  'numero' (el del temporal o el del pedido) y 'productos', sus líneas como las lleva el temporal. Con
    //  error de la base, 'error'.
    $respuesta = array();
    $abierto = $CPed->abiertoDelProveedor($idProveedor);
    if (isset($abierto['error'])) {
        $respuesta = $abierto;
    } elseif ($abierto['tipo'] === 'temporal') {
        $temporal = $abierto['fila'];
        $productos = json_decode((string) $temporal['Productos'], true);
        if (!is_array($productos)) {
            $productos = array();
        }
        $respuesta = array('abierto' => 'temporal', 'datos' => $temporal, 'numero' => $temporal['id'], 'productos' => $productos);
    } elseif ($abierto['tipo'] === 'pedido') {
        $pedido = $abierto['fila'];
        $lineas = $CPed->ProductosPedido($pedido['id']);
        if (isset($lineas['error'])) {
            $respuesta = $lineas;
        } else {
            $productos = modificarArrayProductos($lineas);
            $respuesta = array('abierto' => 'pedido', 'datos' => $pedido, 'numero' => $pedido['Numpedpro'], 'productos' => $productos);
        }
    }
    return $respuesta;
}

function pedidoAbiertoParaPosstock($CPed, $puedeCrear, $idProveedor)
{
    // @ Objetivo:
    // Lo que comparten las dos órdenes de POSStock: comprobar el permiso de crear pedidos y leer el pedido abierto
    // del proveedor. El detalle de un fallo de la base va al registro; al usuario, el aviso.
    // @ Parametros:
    //  $CPed -> (PedidosCompras) La clase de los pedidos.
    //  $puedeCrear -> (bool) Si quien pide puede crear pedidos.
    //  $idProveedor -> (int) El proveedor.
    // @ Devolvemos:
    //  (array) Lo que devuelve pedidoAbiertoDelProveedor() o, sin permiso o con un fallo de la base, 'error' con el
    //  aviso compuesto.
    if (!$puedeCrear) {
        $respuesta = array('error' => $CPed->montarAdvertencia('warning', 'No tiene permiso para crear pedidos.', 'OK'));
    } else {
        $respuesta = pedidoAbiertoDelProveedor($CPed, $idProveedor);
        if (isset($respuesta['error'])) {
            error_log('mod_compras pedido abierto del proveedor ' . $idProveedor . ': ' . json_encode($respuesta));
            $respuesta = array('error' => $CPed->montarAdvertencia('danger', 'No se pudo consultar el pedido del proveedor.', 'OK'));
        }
    }
    return $respuesta;
}

function htmlVentanaElegirPedido($puedeVerLista)
{
    // @ Objetivo:
    // La ventana de «Contar» del listado de pedidos sin un solo pedido marcado: lo pide y, a quien puede abrirla,
    // ofrece la lista de hojas de conteo.
    // @ Parametros:
    //  $puedeVerLista -> (bool) Si quien pide puede abrir la lista de hojas.
    // @ Devolvemos:
    //  (string) El HTML de la ventana.
    $html = '<p>Para crear una hoja desde pedidos tienes que seleccionar un pedido. Puedes consultar el estado de las hojas de conteo aquí.</p>';
    if ($puedeVerLista) {
        $html .= '<p><a class="btn btn-default" href="../mod_producto/ListaArticulosRegularizacion.php">Ver las hojas de conteo</a></p>';
    }
    return $html;
}

function htmlVentanaResponsableConteo($idPedido, $personas)
{
    // @ Objetivo:
    // La ventana de «Contar» de un pedido sin hoja abierta: quién se encarga del conteo, «Sin asignar» por defecto, y
    // el botón de crear la hoja con la persona elegida.
    // @ Parametros:
    //  $idPedido -> (int) El pedido.
    //  $personas -> (array) Las personas que se pueden elegir, cada una con 'id' y 'nombre'.
    // @ Devolvemos:
    //  (string) El HTML de la ventana.
    $opciones = '<option value="0" selected>Sin asignar</option>';
    foreach ($personas as $persona) {
        $opciones .= '<option value="' . (int) $persona['id'] . '">' . htmlspecialchars($persona['nombre'], ENT_QUOTES) . '</option>';
    }
    $html = '<p>Quién se encarga del conteo. Sin asignar, la incidencia la ven todos los que ven incidencias.</p>'
        . '<p><select id="responsableConteo" class="form-control">' . $opciones . '</select></p>'
        . '<p><button type="button" class="btn btn-primary" onclick="crearHojaDelPedido(' . (int) $idPedido
        . ', document.getElementById(\'responsableConteo\').value)">Crear la hoja</button></p>';
    return $html;
}

function htmlVentanaHojaDelPedido($idPedido, $idTemporal, $idHoja, $anadidos, $quitados)
{
    // @ Objetivo:
    // La ventana de un pedido que ya tiene hoja de conteo abierta: abrirla y, si el pedido ha cambiado, actualizar el
    // conteo, con lo que añade y lo que quita.
    // @ Parametros:
    //  $idPedido -> (int) El pedido guardado, o 0 si está en preparación.
    //  $idTemporal -> (int) Su temporal, o 0.
    //  $idHoja -> (int) La hoja abierta.
    //  $anadidos -> (int) Los productos que el pedido tiene de más.
    //  $quitados -> (int) Los que ya no tiene, sin contar.
    // @ Devolvemos:
    //  (string) El HTML de la ventana.
    $html = '<p>Ya hay una hoja de conteo para este pedido.</p>'
        . '<p><a class="btn btn-primary" href="../mod_producto/hojaConteo.php?id=' . (int) $idHoja . '&amp;accion=editar">Abrir la hoja</a></p>';
    if ($anadidos > 0 || $quitados > 0) {
        $html .= '<p>El pedido ha cambiado: actualizar el conteo añade ' . (int) $anadidos . ' productos y quita ' . (int) $quitados . ' sin contar.</p>'
            . '<p><button type="button" class="btn btn-default" onclick="actualizarConteoPedido(' . (int) $idPedido . ', ' . (int) $idTemporal
            . ', ' . (int) $idHoja . ')">Actualizar el conteo</button></p>';
    }
    return $html;
}

function htmlVentanaProductosA0($idPedido, $productos)
{
    // @ Objetivo:
    // La pregunta de los productos de peso de un pedido guardado que han llegado a 0, con su stock del programa. Sin
    // productos que ofrecer, no hay pregunta.
    // @ Parametros:
    //  $idPedido -> (int) El pedido guardado.
    //  $productos -> (array) Los productos, cada uno con 'idArticulo', 'nombre' y 'stock'.
    // @ Devolvemos:
    //  (string) El HTML de la ventana, o vacío si no hay productos.
    $html = '';
    if (count($productos) > 0) {
        $html = '<p>¿Se ha terminado alguno de estos productos de peso? Marca los que no tengan nada: se crea una hoja'
            . ' de conteo con ellos contados a 0 y, con el permiso de regularizar, su stock pasa a 0. Los demás no cambian.</p>'
            . '<table class="table table-condensed"><thead><tr><th></th><th>Producto</th><th>Stock del programa</th></tr></thead><tbody>';
        foreach ($productos as $producto) {
            $html .= '<tr><td><input type="checkbox" class="productoA0" value="' . (int) $producto['idArticulo'] . '"></td>'
                . '<td>' . htmlspecialchars($producto['nombre'], ENT_QUOTES) . '</td><td>' . htmlspecialchars((string) $producto['stock'], ENT_QUOTES) . '</td></tr>';
        }
        $html .= '</tbody></table>'
            . '<button class="btn btn-primary" onclick="crearHojaDeCeros(' . (int) $idPedido . ')">Crear la hoja</button> '
            . '<button class="btn btn-default" onclick="cerrarPopUp()">Ninguno</button>';
    }
    return $html;
}

function htmlVentanaHojaDeCeros($idHoja, $aplicados)
{
    // @ Objetivo:
    // Lo que ha pasado al crear la hoja de los productos de peso a 0: la hoja creada con su enlace y si el stock ha
    // cambiado, o que no se ha creado ninguna.
    // @ Parametros:
    //  $idHoja -> (int) La hoja creada, o 0 si no se creó.
    //  $aplicados -> (int) Los productos cuyo stock pasó a 0.
    // @ Devolvemos:
    //  (string) El HTML de la ventana.
    if ($idHoja > 0) {
        $html = '<p>Se ha creado la hoja nº ' . (int) $idHoja . '. <a href="../mod_producto/hojaConteo.php?id=' . (int) $idHoja . '&amp;accion=ver">Ver la hoja</a></p>';
        if ($aplicados > 0) {
            $html .= '<p>El stock de ' . (int) $aplicados . ' producto(s) ha pasado a 0.</p>';
        } else {
            $html .= '<p>No se ha cambiado el stock: lo aplica quien tenga permiso para regularizar.</p>';
        }
    } else {
        $html = '<p>No se ha creado ninguna hoja: esos productos ya tenían una hoja de 0 de este pedido o un aplicado abierto.</p>';
    }
    $html .= '<button class="btn btn-default" onclick="cerrarPopUp()">Cerrar</button>';
    return $html;
}

function anadirLineasNuevasAlPedido($productos, $nuevos)
{
    // @ Objetivo:
    // Las líneas de un pedido abierto sin tocar —ni cantidad, ni estado, ni orden— y detrás los productos nuevos
    // que no tiene, numerados a continuación. Un producto que ya está, activo o tachado, no se
    // añade otra vez.
    // @ Parametros:
    //  $productos -> (array) Las líneas del pedido abierto, como las lleva el temporal.
    //  $nuevos -> (array) Las líneas que llegan, de productosParaRepetirPedido().
    // @ Devolvemos:
    //  (array) 'productos', las líneas resultantes; 'anadidos' y 'yaEstaban', los nombres de los que llegaron.
    $respuesta = array('productos' => array_values($productos), 'anadidos' => array(), 'yaEstaban' => array());
    $enPedido = array();
    $nfila = 0;
    foreach ($productos as $producto) {
        $enPedido[(string) $producto['idArticulo']] = true;
        $nfila = max($nfila, intval($producto['nfila'] ?? 0));
    }
    foreach ($nuevos as $nuevo) {
        if (isset($enPedido[(string) $nuevo['idArticulo']])) {
            $respuesta['yaEstaban'][] = $nuevo['cdetalle'];
            continue;
        }
        $nfila++;
        $nuevo['nfila'] = $nfila;
        $respuesta['productos'][] = $nuevo;
        $respuesta['anadidos'][] = $nuevo['cdetalle'];
        $enPedido[(string) $nuevo['idArticulo']] = true;
    }
    return $respuesta;
}

function abrirPedidoGuardadoEnTemporal($CPed, $pedido, $idTienda, $productos, $idProveedor)
{
    // @ Objetivo:
    // Abrir para editar un pedido guardado, con las líneas dadas, todo o nada: crear su temporal «Sin Guardar», ponerle
    // el número del pedido y pasar el pedido a «Sin Guardar», dentro de una transacción (un punto de guardado si ya hay
    // una abierta); si una escritura falla, se deshacen todas.
    // @ Parametros:
    // $CPed -> La clase de pedidos de compras.
    // $pedido -> (array) El pedido guardado: id, idUsuario y Fecha.
    // $idTienda -> (int) La tienda de la sesión.
    // $productos -> (array) Las líneas del temporal.
    // $idProveedor -> (int) El proveedor del pedido.
    // @ Devolvemos:
    // (array) 'id' del temporal, o 'error' y 'consulta' de la escritura que falló.
    $dentro = (int) (new DB($CPed->db))->pquery('SELECT @@in_transaction')->fetch_row()[0] === 1;
    if ($dentro) {
        $CPed->db->savepoint('abrir_pedido');
    } else {
        $CPed->db->begin_transaction();
    }
    $respuesta = $CPed->insertarDatosPedidoTemporal($pedido['idUsuario'], $idTienda, 'Sin Guardar', substr($pedido['Fecha'], 0, 10), $productos, $idProveedor);
    if (!isset($respuesta['error'])) {
        $respuesta = array('id' => $respuesta['id']);
        $numero = $CPed->addNumRealTemporal($respuesta['id'], $pedido['id']);
        if (isset($numero['error'])) {
            $respuesta = $numero;
        }
    }
    if (!isset($respuesta['error'])) {
        $estado = $CPed->modEstadoPedido($pedido['id'], 'Sin Guardar');
        if (isset($estado['error'])) {
            $respuesta = $estado;
        }
    }
    if ($dentro && !isset($respuesta['error'])) {
        $CPed->db->release_savepoint('abrir_pedido');
    } elseif ($dentro) {
        (new DB($CPed->db))->execute('ROLLBACK TO SAVEPOINT abrir_pedido');
    } elseif (!isset($respuesta['error'])) {
        $CPed->db->commit();
    } else {
        $CPed->db->rollback();
    }
    return $respuesta;
}

function modalSelectEstadoPedidos()
{
    // @Objetivo:
    // La ventana de «Cambiar estado» del listado de pedidos, como la de los albaranes: sirve para reparar un estado que
    // un proceso dejó mal, así que ofrece todos los estados que pone el programa a un pedido.
    $estados = estadosPedidoCompras();
    $options = '';
    foreach ($estados as $estado) {
        $options .= '<option value="' . $estado . '">' . $estado . '</option>';
    }
    $html = ' <div>
            <label>Nuevo estado para pedidos: </label>
            <select id="Nuevo_estado_pedidos" class="estados">
                <option value=""></option>'
        . $options .
        '
            </select>
            <button class="btn btn-primary" onclick="cambiarEstadoVariosPedidos()">Cambiar</button>
            </div>';
    return $html;
}

function estadosPedidoCompras()
{
    // @ Objetivo:
    // Los estados que el programa pone a un pedido de proveedor: los que ofrece y admite «Cambiar estado».
    // @ Devolvemos:
    // (array) Los estados.
    return array('Guardado', 'Sin Guardar', 'Facturado');
}

function pedidosConTemporal($CPed, $ids)
{
    // @ Objetivo:
    // Los pedidos marcados que se están editando (tienen un temporal abierto), para preguntar antes de cambiar su estado.
    // @ Parametros:
    // $CPed -> La clase de pedidos de compras.
    // $ids -> (array) Los pedidos marcados.
    // @ Devolvemos:
    // (array) 'temporales' con los pedidos que tienen temporal, o 'error' con el aviso si no se pudo comprobar.
    $respuesta = array('temporales' => array());
    foreach ($ids as $id) {
        if (!isset($respuesta['error'])) {
            $temporales = $CPed->TodosTemporal($id);
            if (isset($temporales['error'])) {
                // El detalle de la base, al registro; al usuario, el aviso
                error_log('mod_compras pedidosConTemporal: ' . json_encode($temporales['error']));
                $respuesta = array('error' => $CPed->montarAdvertencia('danger', 'No se pudo comprobar si el pedido ' . $id . ' se está editando. No se ha cambiado nada.', 'OK'));
            } elseif (count($temporales) > 0) {
                $respuesta['temporales'][] = $id;
            }
        }
    }
    return $respuesta;
}

function cambiarEstadoPedidos($CPed, $ids, $estado)
{
    // @ Objetivo:
    // Cambiar el estado de los pedidos marcados, todos o ninguno: dentro de una transacción (un punto de guardado
    // si ya hay una abierta); si uno falla, se deshace el lote.
    // @ Parametros:
    // $CPed -> La clase de pedidos de compras.
    // $ids -> (array) Los pedidos marcados.
    // $estado -> (string) El estado que se pone.
    // @ Devolvemos:
    // (array) Vacío, o 'error' con el aviso del pedido que falló.
    $respuesta = array();
    $dentro = (int) (new DB($CPed->db))->pquery('SELECT @@in_transaction')->fetch_row()[0] === 1;
    if ($dentro) {
        $CPed->db->savepoint('estado_pedidos');
    } else {
        $CPed->db->begin_transaction();
    }
    foreach ($ids as $id) {
        if (!isset($respuesta['error'])) {
            $modEstado = $CPed->modEstadoPedido($id, $estado);
            if (isset($modEstado['error'])) {
                // El detalle de la base, al registro; al usuario, el aviso
                error_log('mod_compras cambiarEstadoPedidos: ' . json_encode($modEstado['error']));
                $respuesta['error'] = $CPed->montarAdvertencia('danger', 'No se pudo cambiar el estado del pedido ' . $id . '. No se ha cambiado ninguno.', 'OK');
            }
        }
    }
    if ($dentro && !isset($respuesta['error'])) {
        $CPed->db->release_savepoint('estado_pedidos');
    } elseif ($dentro) {
        (new DB($CPed->db))->execute('ROLLBACK TO SAVEPOINT estado_pedidos');
    } elseif (!isset($respuesta['error'])) {
        $CPed->db->commit();
    } else {
        $CPed->db->rollback();
    }
    return $respuesta;
}

function htmlPreguntaTemporales($ClaseCompras, $temporales)
{
    // @ Objetivo:
    // La pregunta antes de cambiar el estado de pedidos que se están editando, con su botón para cambiarlo igualmente.
    // @ Parametros:
    // $ClaseCompras -> La clase de compras que monta el aviso.
    // $temporales -> (array) Los pedidos con un temporal abierto.
    // @ Devolvemos:
    // (string) El html de la pregunta.
    $html = $ClaseCompras->montarAdvertencia('warning', 'Se están editando (tienen un temporal abierto): ' . implode(', ', $temporales) . '. ¿Cambiar también su estado?', 'OK')
        . '<button type="button" class="btn btn-primary" onclick="cambiarEstadoVariosPedidos(1)">Cambiar igualmente</button> '
        . '<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>';
    return $html;
}

function htmlAvisoBajasRepetir($ClaseCompras, $bajas, $idTemporal)
{
    // @ Objetivo:
    // El aviso de los productos de baja que entran desactivados al repetir un pedido, con el botón que abre el pedido.
    // @ Parametros:
    // $ClaseCompras -> La clase de compras que monta el aviso.
    // $bajas -> (array) Los nombres de los productos de baja.
    // $idTemporal -> (int) El temporal del pedido repetido.
    // @ Devolvemos:
    // (string) El html del aviso.
    $nombres = array();
    foreach ($bajas as $baja) {
        $nombres[] = htmlspecialchars($baja);
    }
    $html = $ClaseCompras->montarAdvertencia('warning', 'Estos productos están dados de baja y se han copiado desactivados:<br/>' . implode('<br/>', $nombres), 'OK')
        . '<a class="btn btn-primary" href="./pedido.php?tActual=' . intval($idTemporal) . '">Abrir el pedido</a>';
    return $html;
}

function htmlCambiosApertura($cambios, $sinAplicar, $resumen)
{
    // @ Objetivo: la lista de lo que cambia en la apertura y de lo que no se aplica.
    return include __DIR__ . '/template/view_cambiosApertura.php';
}
