<?php
require_once __DIR__ . '/../../clases/DB.php';
function htmlLineaFamilias($item, $idProducto, $familia = '')
{
    // @Objetivo:
    // Montar linea de codbarras , para añadir o para modificar.
    $nuevaFila = '<tr>'
        . '<td><input type="hidden" id="idFamilias_' . $familia['idFamilia']
        . '" name="idFamilias_' . $familia['idFamilia'] . '" value="' . $familia['idFamilia'] . '">'
        . $familia['idFamilia'] . '</td>'
        . '<td>' . $familia['familiaNombre'] . '</td>'
        . '<td><a id="eliminar_' . $familia['idFamilia']
        . '" class="glyphicon glyphicon-trash" onclick="eliminarFamiliaProducto(this)"></a>'
        . '</td>' . '</tr>';
    return $nuevaFila;
}



function htmlLineaCodigoBarras($item, $codBarras = '')
{
    // @Objetivo:
    // Montar linea de codbarras , para añadir o para modificar.
    $nuevaFila = '<tr>'
        . '<td><input data-obj="cajaCodBarras" type="text" id="codBarras_'
        . $item . '" name="codBarras_' . $item . '" value="' . $codBarras . '" onkeydown="controlEventos(event)"></td>'
        . '<td><a id="eliminar_' . $item
        . '" class="glyphicon glyphicon-trash" onclick="eliminarCodBarras(this)"></a></td>'
        . '</tr>';
    return $nuevaFila;
}

function htmlLineaProveedorCoste($proveedor, $borrar_ref_prov = 'KO')
{
    // @ Objetivo:
    // Montar linea de proveedores_coste, para añadir o para modificar.
    // @ Parametros :
    //      $item -> (int) Numero item
    //      $proveedor-> (array) Datos de proveedor: idProveedor,crefProveedor,coste,fechaActualizacion,estado,nombrecomercial,razonsocial.

    // Montamos campos ocultos de IDProveedor
    $camposIdProveedor = '<input class="idProveedor" type="hidden" name="idProveedor_' . $proveedor['idProveedor'] . '" id="idProveedor_' . $proveedor['idProveedor'] . '" value="' . $proveedor['idProveedor'] . '">';
    $nom_proveedor = $proveedor['idProveedor'] . '.-';
    // Monstamos nombre y razon social juntas
    if ($proveedor['nombrecomercial'] !== $proveedor['razonsocial']) {
        $nom_proveedor .= $proveedor['razonsocial'] . '-' . $proveedor['nombrecomercial'];
    } else {
        $nom_proveedor .= $proveedor['razonsocial'];
    }
    $atributos = ' name="check_pro" '; // Los check ponemos el mismo nombre ya solo podemos devolver uno como principal

    if (isset($proveedor['principal'])) {
        if ($proveedor['principal'] === 'Si') {
            // Ponemos check y readonly y ponemos onclick="return false; asi no permite cambiar.. :-)
            // [OJO] -> readonly deja cambiar el check igualmente..
            $atributos .= 'readonly onclick="return false;" checked="true"';
        }
    } else {
        $atributos .= ' disabled';
    }
    if (!isset($proveedor['crefProveedor'])) {
        $proveedor['crefProveedor'] = '';
    }
    $style_color = '';
    if (isset($proveedor['ultimo_pro'])) {
        $style_color = ' style="color:red;" ';
    }
    $nuevaFila = '<tr>'
        . '<td><input ' . $atributos . ' type="checkbox" id="check_pro_'
        . $proveedor['idProveedor'] . '" value="' . $proveedor['idProveedor'] . '"></td>'
        . '<td width="45%">'
        . '<small>' . $camposIdProveedor . $nom_proveedor . '</small>'
        . '</td>'
        . '<td>'
        . '<input type="text" size="10" name="prov_cref_' . $proveedor['idProveedor'] . '" id="prov_cref_'
        . $proveedor['idProveedor'] . '" value="' . $proveedor['crefProveedor'] . '" readonly>'
        . '</td>'
        . '<td>'
        . '<input type="text" size="8" name="prov_coste_' . $proveedor['idProveedor']
        . '" pattern="[-+]?[0-9]*[.]?[0-9]+" data-obj= "cajaCosteProv" id="prov_coste_'
        . $proveedor['idProveedor'] . '" value="' . $proveedor['coste'] . '" readonly>'
        . '</td>'
        . '<td>'
        . '<span class="glyphicon glyphicon-calendar" title="' . $proveedor['estado'] . ' :'
        . $proveedor['fechaActualizacion'] . '" ' . $style_color . '>' . '</span>'
        . '<a style="padding:0 10px;"  id="desActivarProv_' . $proveedor['idProveedor']
        . '" class="glyphicon glyphicon-cog" onclick="desActivarCajasProveedor(this)"></a>';
    if ($borrar_ref_prov == 'Ok') {
        $nuevaFila .= '<a id="eliminarRefProv_' . $proveedor['idProveedor']
            . '" class="glyphicon glyphicon-trash" onclick="EliminarRefProveedor(this)"></a>';
    }
    $nuevaFila .= '</td>'
        . '</tr>';

    return $nuevaFila;
}

function htmlLineaRefTienda($item, $crefTienda, $link, $permiso_borrar)
{
    // @ Objetivo:
    // Montar linea de proveedores_coste, para añadir o para modificar.
    // @ Parametros :
    //      $item -> (int) Numero item
    //      $crefTienda-> (array) Datos de crefTienda: idTienda,crefTienda,idVirtuemart,...



    $nuevaFila = '<tr id="ref_tienda_' . $item . '">';
    $nuevaFila .= '<td>' . $crefTienda['idTienda'] . '</td>';
    $nuevaFila .= '<td>';
    $nuevaFila .= '<small>' . $crefTienda['crefTienda'] . '/' . $crefTienda['idVirtuemart'] . '</small>';
    $nuevaFila .= '</td>';
    $nuevaFila .= '<td>';
    $nuevaFila .= $crefTienda['tipoTienda'];
    $nuevaFila .= '</td>';
    $nuevaFila .= '<td>' . $link . '</td>';
    $nuevaFila .= '<td>';
    if ($permiso_borrar != 0) {
        $nuevaFila .= '<a id="eliminarref_tienda_' . $item . '" class="glyphicon glyphicon-trash" onclick="EliminarReferenciaTienda(' . $crefTienda['id'] . ',this)"></a>';
    }
    $nuevaFila .= '</td></tr>';
    return $nuevaFila;
}

function  htmlTablaBalanza($relacion_balanza)
{
    // @ Objetivo
    // Montar la tabla html de codbarras
    // @ Parametros
    //      $codBarras -> (array) con los codbarras del producto.
    $html =  '<table id="tbalanzas" class="table table-striped">'
        . '      <thead>'
        . '          <tr>'
        . '              <th>Balanza</th>'
        . '              <th>Plu</th>'
        . '              <th>Tecla</th>'
        . '              <th></th>'
        . '          </tr>'
        . '      </thead>'
        . '      <tbody>';
    if (count($relacion_balanza) > 0) {
        foreach ($relacion_balanza as $item => $balanza) {
            $html .=    '<tr><td>' . $balanza['idBalanza']
                . '<td>' . $balanza['plu'] . '</td>'
                . '<td>' . $balanza['seccion'] . '</td>'
                . '<td><a id="eliminar_' . $balanza['id'] . '" class="glyphicon glyphicon-trash" onclick="EliminarReferenciaBalanza('
                . $balanza['id'] . ',this)"></a></td>'
                . '</tr>';
        }
    }
    $html .= '</tbody> </table> ';
    return $html;
}

function  htmlTablaCodBarras($codBarras)
{
    // @ Objetivo
    // Montar la tabla html de codbarras
    // @ Parametros
    //      $codBarras -> (array) con los codbarras del producto.
    $html =  '<table id="tcodigo" class="table table-striped">'
        . '      <thead>'
        . '          <tr>'
        . '              <th>Codigos Barras</th>'
        . '              <th>' . '<a id="agregar" onclick="AnhadirCodbarras()">Añadir'
        . '                  <span class="glyphicon glyphicon-plus"></span>'
        . '                  </a>'
        . '              </th>'
        . '          </tr>'
        . '      </thead>'
        . '      <tbody>';
    if (count($codBarras) > 0) {
        foreach ($codBarras as $item => $valor) {
            $html .= htmlLineaCodigoBarras($item, $valor);
        }
    }

    $html .= '</tbody> </table> ';
    return $html;
}

function  htmlTablaFamilias($familias, $idProducto)
{
    // @ Objetivo
    // Montar la tabla html de familias del producto
    // @ Parametros
    //      $familias -> (array) idFamilias y NombreFamilias
    $html =  '<table id="tfamilias" class="table table-striped">'
        . '      <thead>'
        . '          <tr>'
        . '              <th>idFamilias</th>'
        . '              <th>Nombre de Familia</th>'
        . '              <th>' . '<a id="agregar" onclick="modalFamiliaProducto(' . $idProducto . ')">Añadir'
        . '                  <span class="glyphicon glyphicon-plus"></span>'
        . '                  </a>'
        . '              </th>'
        . '          </tr>'
        . '      </thead>';
    if (isset($familias)) {
        foreach ($familias as $item => $valor) {
            $html .= htmlLineaFamilias($item, $idProducto, $valor);
        }
    }
    $html .= '</table>  ';
    return $html;
}



function  htmlTablaProveedoresCostes($proveedores, $borrar_ref_prov)
{
    // @ Objetivo
    // Montar la tabla html de codbarras
    // @ Parametros
    //      //      $proveedores-> (array) de Arrays con datos de proveedor: idProveedor,crefProveedor,coste,fechaActualizacion,estado,nombrecomercial,razonsocial.
    $html =  '<table id="tproveedor" class="table table-striped">'
        . '      <thead>'
        . '          <tr>'
        . '              <th><span title="Proveedor Principal" class="glyphicon glyphicon-check"></span></th>'
        . '              <th>Proveedor</th>'
        . '              <th>Ref_proveedor</th>'
        . '              <th>Coste</th>'
        . '              <th>Fecha</th>'
        . '              <th>'
        . '              <a  title="Añade un posible proveedor para este producto"'
        . '              id="agregar_proveedor" class="glyphicon glyphicon-plus" onclick="BuscarProveedor()"></a>'
        . '              </th>'
        . '          </tr>'
        . '      </thead>';
    if (count($proveedores) > 0) {
        // Creamos <script> para añadir varible de proveedores,
        // ya que no hace falta para no añadirlo en la cja busqueda proveedores.
        $JSproveedores = 'var proveedores =' . json_encode($proveedores) . ';';
        foreach ($proveedores as $item => $proveedor_coste) {
            $html .= htmlLineaProveedorCoste($proveedor_coste, $borrar_ref_prov);
        }
    }
    $html .= '</table>  ';
    // Solo si hay claro proveedores, añadimos variable proveedores a JS.
    if (isset($JSproveedores)) {
        $html .= '<script>' . $JSproveedores . '</script>';
    }
    return $html;
}

function htmlTablaAlbaranes($albaranes)
{
    $lineas = 0;
    $html =  '<table id="thitorico" class="table table-striped">'
        . '      <thead>'
        . '          <tr>'
        . '              <th>Fecha</th>'
        . '              <th>Nº Albaran</th>'
        . '              <th>Proveedor</th>'
        . '              <th>Coste</th>'
        . '              <th>Estado</th>'
        . '              <th></th>'
        . '          </tr>'
        . '      </thead>';
    if (isset($albaranes)) {
        $lineas = $lineas + 1;
        foreach ($albaranes as $albaran) {
            $html .= '<tr>'
                . '<td>' . date_format(date_create($albaran['Fecha']), 'd-m-Y') . '</td>'
                . '<td>' . $albaran['Numalbpro'] . '</td>'
                . '<td>' . $albaran['razonsocial'] . '</td>'
                . '<td>' . $albaran['costeSiva'] . '</td>'
                . '<td>' . $albaran['estado'] . '</td>'
                . '<td><a class=
                            "glyphicon glyphicon-new-window" href="../../modulos/mod_compras/albaran.php?id=' . $albaran['Numalbpro'] . '&accion=ver"></a></tr>';
        }
    }
    $html .= '</table>  ';
    return $html;
}

function htmlTablaPedidos($pedidos)
{
    $lineas = 0;
    $html =  '<table id="thitorico" class="table table-striped">'
        . '      <thead>'
        . '          <tr>'
        . '              <th>Fecha</th>'
        . '              <th>Nº pedido</th>'
        . '              <th>Proveedor</th>'
        . '              <th>Coste</th>'
        . '              <th>Estado</th>'
        . '              <th></th>'
        . '          </tr>'
        . '      </thead>';
    if (isset($pedidos)) {
        $lineas = $lineas + 1;
        foreach ($pedidos as $pedido) {
            $html .= '<tr>'
                . '<td>' . date_format(date_create($pedido['Fecha']), 'd-m-Y') . '</td>'
                . '<td>' . $pedido['id'] . '</td>'
                . '<td>' . $pedido['razonsocial'] . '</td>'
                . '<td>' . $pedido['costeSiva'] . '</td>'
                . '<td>' . $pedido['estado'] . '</td>'
                . '<td><a class="glyphicon glyphicon-new-window" href="../../modulos/mod_compras/pedido.php?id=' . $pedido['id'] . '&accion=ver"></a></tr>';
        }
    }
    $html .= '</table>  ';
    return $html;
}

function htmlTablaConteos($conteos)
{
    // @ Objetivo
    // La tabla del panel «Conteos» de la ficha: cada conteo con su fecha, su hoja, lo contado, la diferencia, qué se
    // hizo con ella y el enlace a la hoja.
    // @ Parametros
    // $conteos: los de ClaseHojasConteo::ultimosConteos().
    // @ Devolvemos
    // El html de la tabla, o el aviso si no se pudieron leer.
    if (isset($conteos['error'])) {
        $html = $conteos['error'];
    } else {
        $html =  '<table class="table table-striped">'
            . '      <thead>'
            . '          <tr>'
            . '              <th>Fecha</th>'
            . '              <th>Nº hoja</th>'
            . '              <th>Contado</th>'
            . '              <th>Diferencia</th>'
            . '              <th>Estado</th>'
            . '              <th></th>'
            . '          </tr>'
            . '      </thead>';
        foreach ($conteos as $conteo) {
            $diferencia = textoDiferenciaHojaConteo($conteo['diferencia']);
            $estado = '';
            if ($conteo['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ACTIVO) {
                $estado = 'Aplicado';
            } elseif ($conteo['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO) {
                $estado = 'Documentado';
            } elseif ($diferencia !== 'Coincide') {
                $estado = 'Sin aplicar';
            }
            $html .= '<tr>'
                . '<td>' . date_format(date_create($conteo['fecha']), 'd-m-Y') . '</td>'
                . '<td>' . $conteo['idHoja'] . '</td>'
                . '<td>' . cantidadHojaConteo($conteo['contado']) . '</td>'
                . '<td>' . $diferencia . '</td>'
                . '<td>' . $estado . '</td>'
                . '<td><a class="glyphicon glyphicon-new-window" href="../../modulos/mod_producto/hojaConteo.php?id=' . $conteo['idHoja'] . '"></a></td>'
                . '</tr>';
        }
        $html .= '</table>  ';
    }
    return $html;
}

function  htmlTablaRefTiendas($crefTiendas, $link, $permiso_borrar = 0)
{
    // @ Objetivo
    // Montar la tabla html de codbarras
    // @ Parametros
    //      //      $crefTiendas-> (array) de Arrays con datos de productos en otras tiendas.
    $html =  '<table id="tproveedor" class="table table-striped">'
        . '  <thead>'
        . '      <tr>'
        . '          <th>idTienda</th>'
        . '          <th>Cref / id </th>'
        . '          <th>Tipo Tienda</th>'
        . '          <th>link</th>'
        . '          <th></th>'
        . '      </tr>'
        . '  </thead>';
    if (count($crefTiendas) > 0) {
        foreach ($crefTiendas as $item => $crefTienda) {
            if ($crefTienda['tipoTienda'] !== 'principal') {
                // No generamos html de tienda principal ya que no tiene sentido.
                $html .= htmlLineaRefTienda($item, $crefTienda, $link, $permiso_borrar);
            }
        }
    }
    $html .= '</table>  ';
    return $html;
}

function htmlTablaHistoricoPrecios($historicoPrecios)
{
    $lineas = 0;
    $html =  '<table id="thitorico" class="table table-striped">'
        . '      <thead>'
        . '          <tr>'
        . '              <th>Fecha</th>'
        . '              <th>Antes</th>'
        . '              <th>Nuevo</th>'
        . '              <th>NumDoc</th>'
        . '              <th>De donde</th>'
        . '              <th>Tipo</th>'
        . '              <th></th>'
        . '          </tr>'
        . '      </thead>';
    if (isset($historicoPrecios)) {
        $lineas = $lineas + 1;
        $historicoPrecios = array_reverse($historicoPrecios);
        foreach ($historicoPrecios as $historico) {
            $html .= '<tr>'
                . '<td>' . date_format(date_create($historico['Fecha_Creacion']), 'd-m-Y') . '</td>'
                . '<td>' . $historico['Antes'] . '</td>'
                . '<td>' . $historico['Nuevo'] . '</td>'
                . '<td>' . $historico['NumDoc'] . '</td>'
                . '<td>' . $historico['Dedonde'] . '</td>'
                . '<td>' . $historico['Tipo'] . '</td>'
                . '<td><a class="glyphicon glyphicon-trash" id="eliminarHist_' . $lineas . '" onclick="EliminarHistorico(' . $historico['id'] . ', this)"></a></td>'
                . '</tr>';
        }
    }
    $html .= '</table>  ';
    return $html;
}

function htmlOptionIvas($ivas, $ivaProducto)
{
    //  Objetivo :
    // Montar html Option para selecciona Ivas, poniendo seleccionado el ivaProducto
    $htmlIvas = '';
    foreach ($ivas as $item) {
        $es_seleccionado = '';
        if ($ivaProducto === $item['iva']) {
            $es_seleccionado = ' selected';
        }
        $htmlIvas .= '<option value="' . $item['idIva'] . '" ' . $es_seleccionado . '>' . $item['iva'] . '%' . '</option>';
    }
    return $htmlIvas;
}

function htmlOptionEstados($posibles_estados, $estado = '')
{
    //  Objetivo :
    // Montar html Option para selecciona Estados, poniendo seleccionado el estado enviado
    //  @ Parametros
    //      $posibles_estados -> (array) de posibles estados..
    //      $ estado -> (string) Con el estado que queremos este seleccionado
    $htmlEstados = '';
    foreach ($posibles_estados as $item) {
        $es_seleccionado = '';
        if ($estado === $item['estado']) {
            $es_seleccionado = ' selected';
        }
        $htmlEstados .= '<option value="' . $item['estado'] . '" ' . $es_seleccionado . '>' . $item['estado'] . '</option>';
    }
    return $htmlEstados;
}


function htmlPanelDesplegable($num_desplegable, $titulo, $body)
{
    // @ Objetivo:
    // Montar html de desplegable.
    // @ Parametros:
    //      $num_desplegable -> (int) que indica el numero deplegable para un correcto funcionamiento.
    //      $titulo-> (string) El titulo que se muestra en desplegable
    //      $body-> (String) lo que contiene el desplegable.
    // Ejemplo tomado de:
    // https://www.w3schools.com/bootstrap/tryit.asp?filename=trybs_collapsible_panel&stacked=h

    $collapse = 'collapse' . $num_desplegable;
    $html = '<div class="panel panel-default">'
        .       '<div class="panel-heading">'
        .           '<h2 class="panel-title">'
        .           '<a data-toggle="collapse" href="#' . $collapse . '">'
        .           $titulo . '</a>'
        .           '</h2>'
        .       '</div>'
        .       '<div id="' . $collapse . '" class="panel-collapse collapse">'
        .           '<div class="panel-body">'
        .               $body
        .           '</div>'
        .       '</div>'
        . '</div>';
    return $html;
}


function MostrarColumnaConfiguracion($mostrar_lista, $parametro)
{
    // @ Objetivo:
    // Es comprobar el estado de la configuracion, para saber si muestra o no, lo utilizo Listadoproductos
    // @ Parametros:
    //      $mostrar_lista:(Array) Array de objectos de configuracion de mostrar_lista.
    //      $parametro: (String) Nombre de campo que ponemos en configuracion.
    // @ Devuelve:
    // (String) Si o No.
    foreach ($mostrar_lista as $lista) {
        if ($parametro == $lista->nombre) {
            return $lista->valor;
        }
    }
}



function HtmlListadoCheckMostrar($mostrar_lista)
{
    // @ Objetivo:
    // Obtener el html de los parametros que no sea por defecto para poder cambiarlos.
    // @ Parametros:
    //      $mostrar_lista:(Array) Array de objectos de configuracion de mostrar_lista.
    // @ Devuelve:
    //   Array :
    //      [htmlCheck]     (string) Los inputs con lo check que podemos modificar
    //      [htmlOption]    (string) Select con opciones si sesta marcado como SI.
    //      [error]         (string) Si hubo mas de un parametro por defecto.
    //      [campo_defecto] (string) Con el nombre del parametro por defecto.
    $respuesta              = array();
    $respuesta['htmlOption'] = '';
    $respuesta['htmlCheck'] = '';
    $c = 0; // Contador de campos con buscar_default
    foreach ($mostrar_lista as $mostrar) {
        if (!isset($mostrar->buscar_default)) {
            // No pongo opcion de cambiar aquel que esta por defecto.
            // Solo lo podemos cambiar fichero parametros.xml.
            $c = ' onchange="GuardarConfiguracion(this)"';
            if ($mostrar->valor === 'Si') {
                $c = ' checked ' . $c;
                $respuesta['htmlOption'] .= '<option value="' . $mostrar->nombre . '">' . $mostrar->descripcion . '</option>';
            }
            $respuesta['htmlCheck'] .= '<input class="configuracion" type="checkbox" name="' . $mostrar->nombre . '" value="' . $mostrar->valor . '"' . $c . '>' . $mostrar->descripcion . '<br>';
        } else {
            $c++;
            if ($c > 1) {
                // Hubo un error no puede haber mas que uno por default.
                $respuesta['error'] = 'El fichero de parametros o la tabla modulos_configuracion para este usuario y modulo es incorrecta, ya que tiene mas de un parametro por default.';
                // No continuamos.
                return $respuesta;
            }
            $respuesta['campo_defecto'] =   $mostrar->nombre;
            $respuesta['htmlOption']    =   '<option value="' . $mostrar->nombre . '">'
                . $mostrar->descripcion . '</option>' . $respuesta['htmlOption'];
        }
    }
    return $respuesta;
}

function prepararandoPostProducto($array, $claseArticulos)
{
    //@ Objetivo
    //  Preparar los que recibimos por POST en productos,

    //@ Parametros
    //   $array => Array ( post) con los datos del formulario.

    // Obtenemos (array) Key del array recibido
    $Post = array_keys($array);
    // Recorremos las keys y montamos DatosProducto que son los datos Post formateados.
    $DatosProducto = array();
    $DatosProducto['codBarras'] = array();
    $DatosProducto['proveedores_costes'] = array();
    $DatosProducto['familias'] = array();
    // Primero de todo obtengo idTienda.
    $DatosProducto['idTienda'] = $claseArticulos->GetIdTienda();
    $DatosProducto['refProducto'] = $array['cref_tienda_principal'];
    foreach ($Post as $key) {
        switch ($key) {
            case 'articulo_name':
                if (trim($array['articulo_name']) === '') {
                    // Viene vacio, por lo que no continuamos.
                    $advertencia = array(
                        'tipo' => 'danger',
                        'mensaje' => 'El campo nombre producto no puede estar vacio.',
                        'dato' => 'Case de funciones.php en prepararandoPostProducto'
                    );
                    $DatosProducto['comprobaciones'][] = $advertencia;
                } else {
                    $DatosProducto['articulo_name'] = $array['articulo_name'];
                }
                break;
            case 'idIva':
                // Obtenemos iva según id obtenido en el formulario.
                $DatosProducto['iva']       = $claseArticulos->GetUnIva($array['idIva']);
                break;
            case 'id':
                // Solo creamos elemento array (id) si es mayor 0, es decir modificado.
                if ($array['id'] > 0) {
                    $DatosProducto['idArticulo'] = $array['id'];
                }
                break;
            case 'check_pro':
                // Creamos proveedor_principal
                $DatosProducto['idProveedor'] = $array['check_pro'];
                break;

            case (substr($key, 0, 10) === 'codBarras_'):
                if (trim($array[$key]) !== '') {
                    // No enviamos texto blanco o vacio
                    array_push($DatosProducto['codBarras'], $array[$key]);
                }
                break;

            case (substr($key, 0, 12) === 'idProveedor_'):
                // Montamos array de provedores y costes
                $resto = 12 - strlen($key);
                $idProveedor = substr($key, $resto);
                $p_r = trim($array['prov_cref_' . $idProveedor]);
                $p_c = trim($array['prov_coste_' . $idProveedor]);
                $monto = 'Si';
                if ($p_r === '' &&  $p_c == 0) {
                    // No tiene datos comprobamos si esta marcado como principal
                    // sino no lo montamos.
                    if ($array['check_pro'] !== $idProveedor) {
                        $monto = 'No';
                        // Monstamos advertencia
                        $advertencia = array(
                            'tipo' => 'warning',
                            'mensaje' => 'El proveedor ' . $idProveedor . ' no lo añadimos ya que no tiene referencia , ni coste y no esta marcado como principal',
                            'dato' => $sqlArticulo
                        );
                        $DatosProducto['comprobaciones'][] = $advertencia;
                    }
                }
                if ($monto === 'Si') {
                    // Contiene datos no esta vacio.
                    $prov_coste = array(
                        'idArticulo'    => $array['id'],
                        'idProveedor'   => $idProveedor,
                        'crefProveedor' => $p_r,
                        'coste'         => $p_c
                    );
                    array_push($DatosProducto['proveedores_costes'], $prov_coste);
                }
                break;

            case (substr($key, 0, 11) === 'idFamilias_'):
                // Montamos array de familias.
                // El array que debo obtener es:
                //  [idFamilia] => Id de la familia ( que obtengo de array[idFamilia_XX]
                //  [familiaNombre] => NOmbre tengo que obtenerlo
                //  [familiaPadre] => Id de padre , tengo que obtenerlo.
                $resto = 11 - strlen($key);
                $idFamilia = substr($key, $resto);
                $familia = array(
                    'idFamilia' => $idFamilia
                );
                array_push($DatosProducto['familias'], $familia);

            default:
                // tengo descarta elemento prov_cref_XX , prov_coste_XX y idFamilias_XX
                if (substr($key, 0, 10) !== 'prov_cref_' && substr($key, 0, 11) !== 'prov_coste_' && substr($key, 0, 11) !== 'idFamilias_') {
                    $DatosProducto[$key]        = $array[$key];
                }
        }
    }

    return $DatosProducto;
}

function productosSesion($idProducto, $seleccionar)
{
    // @ Objetivo
    // Guardar en la session los productos seleccionados.
    // @ Parametro:
    //      idProducto-> (int) Id del producto seleccionado.
    //      session-> (array) de los valores de session obtenidos.
    $respuesta = array();
    $respuesta['Nitems'] = 0; // Por defecto. items..
    if (!isset($_SESSION['productos_seleccionados'])) {
        // Si no existe lo creamos como un array
        $_SESSION['productos_seleccionados'] = array();
    }

    switch ($seleccionar) {
        case 'seleccionar':
            if (!in_array($idProducto, $_SESSION['productos_seleccionados'])) {
                array_push($_SESSION['productos_seleccionados'], $idProducto);
            }
            break;
        case 'NoSeleccionar':
            foreach ($_SESSION['productos_seleccionados'] as $key => $prod) {
                if ($prod == $idProducto) {
                    $respuesta['prod'] = $prod;
                    unset($_SESSION['productos_seleccionados'][$key]);
                }
            }
            break;
        default:
            if (!in_array($idProducto, $_SESSION['productos_seleccionados'])) {
                array_push($_SESSION['productos_seleccionados'], $idProducto);
            } else {
                foreach ($_SESSION['productos_seleccionados'] as $key => $prod) {
                    if ($prod == $idProducto) {
                        $respuesta['prod'] = $prod;
                        unset($_SESSION['productos_seleccionados'][$key]);
                    }
                }
            }
            break;
    }








    if (count($_SESSION['productos_seleccionados']) > 0) {
        $respuesta['Nitems'] = count($_SESSION['productos_seleccionados']);
    }
    $_SESSION['productos_seleccionados'] = array_values($_SESSION['productos_seleccionados']);
    $respuesta['idProducto'] = $idProducto;
    $respuesta['productos_seleccionados'] = $_SESSION['productos_seleccionados'];
    return $respuesta;
}
function htmlBuscarProveedor($busqueda, $dedonde, $proveedores, $descartados)
{
    // @ Objetivo:
    // Montar el hmtl para mostrar con los proveeodr si los hubiera.
    // @ parametros:
    //      $busqueda   -> (string) El valor a buscar,aunque puede venir vacio..
    //      $dedonde    -> (string) Nos indica de donde viene. ()
    //      $provedores -> (array) Con o sin datos de los proveedores que encontramos.
    //      $descartados-> (array) Con o sin datos de los proveedores descartados, porque ya los tiene añadidos.
    $resultado = array();
    if (!is_null($proveedores)) {
        $resultado['encontrados'] = count($proveedores);
        $resultado['html'] = '<label>Busqueda Proveedor en ' . $dedonde . '</label>'
            . '<input id="cajaBusquedaproveedor" name="valorproveedor" placeholder="Buscar"'
            . 'size="13" data-obj="cajaBusquedaproveedor" value="' . $busqueda
            . '" onkeydown="controlEventos(event)" type="text">';

        if (count($proveedores) > 10) {
            $resultado['html'] .= '<span>10 proveedores de ' . count($proveedores) . '</span>';
        }
        $resultado['html'] .= '<table class="table table-striped"><thead>'
            . ' <th></th> <th>Nombre</th><th>Razon social</th><th>NIF</th></thead><tbody>';
        if (count($proveedores) > 0) {
            $contad = 0;
            foreach ($proveedores as $proveedor) {

                $razonsocial_nombre = $proveedor['nombrecomercial'] . ' - ' . $proveedor['razonsocial'];
                $datos =    "'" . $proveedor['idProveedor'] . "','" . addslashes(htmlentities($razonsocial_nombre, ENT_COMPAT)) . "'";
                $idFila = 'Fila_' . $contad;
                $resultado['html']  .= '<tr class="FilaModal" id="' . $idFila . '" onclick="seleccionProveedor('
                    . "'" . $dedonde . "'" . ' , ' . "'" . $proveedor['idProveedor'] . "'" . ')">'
                    . '<td id="C' . $contad . '_Lin" >'
                    . '<input id="N_' . $contad . '" name="filaproveedor" data-obj="idN" onkeydown="controlEventos(event)" type="image"  alt="">'
                    . '<span  class="glyphicon glyphicon-plus-sign agregar"></span></td>'
                    . '<td>' . htmlspecialchars($proveedor['nombrecomercial'], ENT_QUOTES) . '</td>'
                    . '<td>' . htmlentities($proveedor['razonsocial'], ENT_QUOTES) . '</td>'
                    . '<td>' . $proveedor['nif'] . '</td>'
                    . '</tr>';
                $contad = $contad + 1;
                if ($contad === 10) {
                    break;
                }
            }
        }
        $resultado['html'] .= '</tbody></table>';
        // Ahora mostramos los proveedores descartados.

        if (count($descartados) > 0) {
            $resultado['html'] .= '<div class="alert alert-danger">'
                . '<h4>Proveedores descartados porque ya existen</h4>';
            foreach ($descartados as $descartado) {
                $resultado['html'] .= '<p>' . $descartado['nombrecomercial'] . ' - ' . $descartado['razonsocial'] . '</p>';
            }
            $resultado['html'] .= '</div>';
        }
    } else {
        $resultado['html'] = '<label>Busqueda Proveedor en ' . $dedonde . '</label>'
            . '<input id="cajaBusquedaproveedor" name="valorproveedor" placeholder="Buscar"'
            . 'size="13" data-obj="cajaBusquedaproveedor" value="' . $busqueda
            . '" onkeydown="controlEventos(event)" type="text">';

        $resultado['html'] .= '<table class="table table-striped"><thead>'
            . ' <th></th> <th>Nombre</th><th>Razon social</th><th>NIF</th></thead><tbody>';

        $resultado['html'] .= '</tbody></table>';
        $resultado['html'] .= '<div class="alert alert-danger">'
            . '<h4>No existe ningun proveedor valido con los terminos de busqueda</h4>';
        $resultado['html'] .= '<p>' . $busqueda . '</p>';
        $resultado['html'] .= '</div>';
    }
    // Ahora generamos objetos de filas.
    // Objetos queremos controlar.
    return $resultado;
}

function htmlEtiquetaLinea1($producto, $medida)
{
    // Objetivo:
    // Obtener la primera linea de cada etiqueta.
    // Variable que puede no imprimirse:
    $linea = '';
    $proveedor_principal = '';
    if (isset($producto['proveedor_principal']['idProveedor'])) {
        $proveedor_principal = ' Prov:' . $producto['proveedor_principal']['idProveedor'];
    }
    $linea .= '<font size="' . $medida['font_linea'] . ' em" align="center"><br>  Fecha: ' . date('Y-m-d') . '  Id: ' . $producto['idArticulo'] . $proveedor_principal . '<br></font>';
    return $linea;
}


function htmlEtiquetaLineaNombre($producto, $medida, $plu = '')
{
    // Objetivo:
    // Obtener la primera linea de cada etiqueta.
    // Variable que puede no imprimirse:
    $linea = '';
    $emNombre = $medida['font_nombre']; // Defecto A5
    $emTecla  = $medida['font_tecla'];
    if (strlen(trim($producto['articulo_name'])) > 15) {
        $emNombre = $medida['font_nombre_largo'];
    }
    if ($plu !== '') {
        // Creamos tabla solo si tiene imprimir plu
        $linea .= '<table ' . $medida['width'] . '>'
            . '<tr><td ' . $medida['width_tecla'] . '>'
            . '<font size="10 em" align="left">' . $medida['teclaOReferencia'] . ':<br></font><font size="' . $emTecla . ' em" align="left"><b>'
            . $plu . '</b></font> '
            . '</td><td>';
    }
    $linea .= '<b><font size="' . $emNombre . ' em">' . $producto['articulo_name'] . '<br></font></b>';
    if ($plu != '') {
        $linea .= '</td></tr></table>';
    }
    return $linea;
}

function htmlEtiquetaLineaUltima($producto, $medida)
{
    // @ Objetivo:
    // Obtener la referencia nuestra y los codigos de barras. ( Ojo que puede tener muchos codbarras, por lo que hay que controlar cual se muestra)
    // @ Parametros:
    //   $productos -> Array del producto en cuestion.
    //   $em -> String con la medida de la letra.
    $em = $medida['font_linea'] . ' em';
    $linea = '<font size="' . $em . '" >';
    if ($producto['cref_tienda_principal'] !== '') {
        $linea .= 'Ref: ' . $producto['cref_tienda_principal'];
    }
    if (count($producto['codBarras']) > 0) {
        $linea .= ' Codbarras: ';
        $cod = array();
        foreach ($producto['codBarras'] as $codigo) {
            $cod[] = $codigo;
        }
        $linea .= implode(',', $cod);
    }
    $linea .= '</font>';

    return $linea;
}




function ObtenerMedidasEtiquetas($tipo)
{
    // @ Objetivo:
    // Imprimir etiquetas
    $medidas = array(
        'A5' => array(
            'etiquetas_hoja' => 2,
            'etiquetas_columna' => 1,
            'height' => 'height:375px;',
            'width' => 'width="790px"',
            'width_tecla' => 'width="130px"',
            'font_precio' => 200,
            'font_tecla' => 45,
            'font_nombre' => 30,
            'font_nombre_largo' => 20,
            'font_linea' => 10
        ),
        'A7' => array(
            'etiquetas_hoja' => 8,
            'etiquetas_columna' => 2,
            'height' => 'height:187px;',
            'width' => 'width="360px"',
            'width_tecla' => 'width="60px"',
            'font_precio' => 80,
            'font_tecla' => 20,
            'font_nombre' => 12,
            'font_nombre_largo' => 10,
            'font_linea' => 7
        ),
        'A8' => array(
            'etiquetas_hoja' => 24,
            'etiquetas_columna' => 3,
            'height' => 'height:94px;',
            'width' => 'width="260px"',
            'width_tecla' => 'width="30px"',
            'font_precio' => 28,
            'font_tecla' => 20,
            'font_nombre' => 10,
            'font_nombre_largo' => 8,
            'font_linea' => 6
        ),
        'A9' => array(
            'etiquetas_hoja' => 36,
            'etiquetas_columna' => 4,
            'height' => 'height:82px;',
            'width' => 'width="195px"',
            'width_tecla' => 'width="20px"',
            'font_precio' => 25,
            'font_tecla' => 14,
            'font_nombre' => 9,
            'font_nombre_largo' => 7,
            'font_linea' => 5
        )
    );
    return $medidas[$tipo];
}

function ImprimirEtiquetas($productos, $tipo, $teclaOReferencia = '')
{
    //@objetivo: imprimir las etiquetas de tamaño A5
    //@Parametros:
    //  $Productos: listado de productos que vamos a imprimir
    //  $balanza: La balanza queremos que muestre tecla, el id
    //@Return:
    //html montado para imprimir
    $medida = ObtenerMedidasEtiquetas($tipo);
    $imprimir = array(
        'html' => '',
        'cabecera' => ''
    );
    $etiqueta_hoja = 0;
    $columna = 0;
    $imprimir['html'] .= "";
    $imprimir['html'] .= '<table border="1px" style="table-layout: fixed;">';
    foreach ($productos as $producto) {
        // La etiqueta puede pidamos mas una para algun producto
        for ($i = 1; $i <= $producto['numEtiquetas']; $i++) {
            $columna++;
            if ($columna === 1) {
                $imprimir['html'] .= '<tr>';
            }
            $imprimir['html'] .= '<td align="center" style="' . $medida['height'] . '" >';
            // Obtenemos primera linea
            $plu = '';
            if ($teclaOReferencia !== '') {
                if ($teclaOReferencia == 2) {
                    if (isset($producto['plu'])) {
                        $plu = $producto['plu'];
                        $medida['teclaOReferencia'] = 'Tecla';
                    }
                } elseif ($teclaOReferencia == 3) {
                    $plu = $producto['cref_tienda_principal'];
                    $medida['teclaOReferencia'] = 'Referencia';
                }
            }
            $Linea1 = htmlEtiquetaLinea1($producto, $medida);
            $imprimir['html'] .= '<font size="5em">' . $tipo . '</font>' . $Linea1;
            $imprimir['html'] .= htmlEtiquetaLineaNombre($producto, $medida, $plu);
            $imprimir['html'] .= '<b><font size="' . $medida['font_precio'] . ' em">' . number_format($producto['pvpCiva'], 2, ',', '') . '</font>€</b>';
            $imprimir['html'] .= '<font size="' . $medida['font_precio'] . ' em"><br></font>';
            $imprimir['html'] .= htmlEtiquetaLineaUltima($producto, $medida);
            $imprimir['html'] .=  '</td>';

            if ($columna == $medida['etiquetas_columna']) {
                $imprimir['html'] .= '</tr>';
                $columna = 0;
            }
            $etiqueta_hoja++;
            if ($etiqueta_hoja == $medida['etiquetas_hoja']) {
                // Volvemos abrir la tabla
                $imprimir['html'] .= '</table><table border="1px">';
                $etiqueta_hoja = 0;
            }
        }
    }
    if ($columna < $medida['etiquetas_columna'] && $columna !== 0) {
        $rep = $medida['etiquetas_columna'] - $columna;

        $imprimir['html'] .= str_repeat("<td></td>", $rep);
        $imprimir['html'] .= '</tr>';
    }
    $imprimir['html'] .= '</table>';
    return $imprimir;
}
function eliminarSeleccion()
{
    $_SESSION['productos_seleccionados'] = array();
}


function comprobarUltimaCompraProveedor($Pro_costes)
{
    // @Objetivo
    // Comprobar a quien se compro por ultima vez un producto.
    // @Parametros
    //      $Pro_costes -> Array con los proveedores y los costes que se compro es te producto.
    $respuesta = array();
    $ultimo_coste = 0;
    if (count($Pro_costes) > 0) {
        $id_proveedor_ultimo = 0;
        $fecha_ultima = "0000-00-00";
        foreach ($Pro_costes as $key => $proveedor) {
            if ($proveedor['fechaActualizacion'] > $fecha_ultima) {
                $id_proveedor_ultimo = $proveedor['idProveedor'];
                $ultimo_coste = $proveedor['coste'];
                $fecha_ultima = $proveedor['fechaActualizacion'];
                $item = $key;
            }
        }
        $Pro_costes[$item]['ultimo_pro'] = 'Si';
    }
    $respuesta['proveedores'] = $Pro_costes;
    $respuesta['coste_ultimo'] = $ultimo_coste;
    return $respuesta;
}
function comprobarRecalculosSuperiores($productos, $CArticulo)
{
    // @ Objetivo:
    // Comprobar si hay registros con fecha superior.

    $i = 0;
    foreach ($productos as $producto) {
        //producto['idArticulo'] es el id del articulo
        $datosHistorico = $CArticulo->ComprobarFechasHistorico($producto['idArticulo'], $producto['Fecha_Creacion']);
        if (isset($datosHistorico['error'])) {
            $productos['error'] = $datosHistorico['error'];
            $productos['consulta'] = $datosHistorico['consulta'];
        } else {
            // Si encuentra uno superior entonces cambiamos estado "Sin revisar" ya que o se va revisar o ya esta revisado
            // con fecha superior.
            if (count($datosHistorico) > 0) {
                $productos[$i]['estado'] = "Sin revisar";
                //producto['id'] es el id del regitro de historico precio de ese producto
                $modHistorico = $CArticulo->modificarRegHistorico($producto['id'], "Sin revisar");
                if (isset($modHistorico['error'])) {
                    $productos['error'] = $modHistorico['error'];
                    $productos['consulta'] = $modHistorico['consulta'];
                }
            }
        }
        $i++;
    }
    return $productos;
}
function modalAutocompleteFamilias($familias, $idProducto, $dedonde)
{
    $cantidad = count($familias);
    $html = "IdProducto" . $idProducto;
    $html .= ' <input type="text" value="' . $idProducto . '" id="idProductoModal" style="visibility:hidden">';
    $html .= ' <input type="text" value="' . $dedonde . '" id="ProductoModalDedonde" style="visibility:hidden">';
    $html .= '<div class="ui-widget" id="divFamilias">
            <label for="tags">Familias: ' . $cantidad . '</label>
            <select id="combobox" class="familias">
            <option value="0"></option>';
    foreach ($familias as $familia) {
        $html .= '<option value="' . $familia['idFamilia'] . '">' . $familia['familiaNombre'] . '</option>';
    }
    $html .= '</select></div>';
    if ($dedonde === 'ListadoProductos') {
        // Botton para cuando añadimos familia a varios productos.
        $html .= '<p id="botonEnviar2"></p>';
    } else {
        $html .= '<p id="botonEnviar"></p>';
    }

    return $html;
}

function modalAutocompleteEstadoProductos($productos, $posibles_estados)
{
    // @ Objetivo
    // Montar inpurt y select para autocompleto de posibles estados.
    $stringProductos = implode(",", $productos);

    $html = "";
    $html .= '<input type="text" value="' . $stringProductos . '" id="idProductosModal" style="visibility:hidden">
            <div class="ui-widget" id="divEstados">
            <label for="tags">Estados: </label>
            <select id="combobox" class="estados">
                <option value="0"></option>';
    foreach ($posibles_estados as $e) {
        $html .= '<option value="' . $e['estado'] . '">' . $e['estado'] . '</option>';
    }
    $html .= ' </select>';
    $html .= '<p id="botonEnviarEstados"></p>';
    return $html;
}
function selectFamilias($padre = 0, $espacio, $array_familias, $conexion, $descendente = 0, $title_padre = '')
{
    // @ Objetivo:
    // Obtener las familias padre y luego obtener los hijos ( funcion recurrente)
    // [ NOTA]
    // Esta funcion no debería hacer la consulta, debería utilizarse la Clase familia.

    $sql = 'select idFamilia, familiaNombre, familiaPadre  FROM familias where familiaPadre=? ORDER BY idFamilia ASC';
    $res = (new DB($conexion))->pquery($sql, array($padre));
    if ($padre > 0) {
        $espacio .= '-';
        $descendente++;
        foreach ($array_familias as $key => $familia) {
            if ($padre == $familia['id']) {
                $array_familias[$key]['hijos'] = $res->num_rows;
                break;
            }
        }
    } else {
        $descendente = 0;
    }
    if ($res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {
            if (strlen($title_padre) > 0) {
                $nombre_completo = $title_padre . '&#187;' . $row['familiaNombre'];
            } else {
                $nombre_completo = $row['familiaNombre'];
            }
            $array_familias[] = array(
                "id" => $row['idFamilia'],
                "name" => $espacio . $row['familiaNombre'],
                "title" => $nombre_completo,
                "padre" => $padre,
                "descendente" => $descendente
            );
            $Nuevo_title_padre = $nombre_completo;
            $array_familias = selectFamilias($row['idFamilia'], $espacio, $array_familias, $conexion, $descendente, $Nuevo_title_padre);
        }
    }

    return $array_familias;
}

function htmlTipoProducto($tipo)
{
    switch ($tipo) {
        case 'unidad':
            $html = '<select name="tipo">
                <option value="unidad" selected="">Unidad</option>
                <option value="peso">Peso</option>
                </select>';
            break;
        case 'peso':
            $html = '<select name="tipo">
                <option value="peso" selected="">peso</option>
                <option value="unidad">Unidad</option>
                </select>';
            break;
        default:
            $html = '<select name="tipo">
                <option value="unidad" selected="">Unidad</option>
                <option value="peso">Peso</option>
                </select>';
            break;
    }
    return $html;
}


function construirHTMLEliminarProductos($productosEliminados, $productosNoEliminados)
{
    $miHtml = '<h4>Productos Eliminados</h4>';
    $miHtml .= '<table>';
    if (count($productosEliminados) == 0) {
        $miHtml .= '<tr><td> Productos eliminados: 0</td></tr>';
    } else {
        $miHtml .= '<tr><th>id</th><th>nombre</td></tr>';
        foreach ($productosEliminados as $productoEliminado) {
            $miHtml .= '<tr><td>' . $productoEliminado['id'] . '</td><td>' . $productoEliminado['nombre'] . '</td></tr>';
        }
    }
    $miHtml .= '</table>';
    if (count($productosNoEliminados) > 0) {
        $miHtml .= '<h4>Productos NO Eliminados</h4>';
        $miHtml .= '<table>';
        $miHtml .= '<tr><th>id - nombre</td><td>mensaje/s - relación/es</td></tr>';
        foreach ($productosNoEliminados as $noEliminado) {
            $miHtml .= '<tr><td>' . $noEliminado['id'] . ' - ' . $noEliminado['nombre'] . '</td></tr>';
            $miHtml .= '<tr><td> <ul>';
            foreach ($noEliminado['comprobaciones'] as $comprobacion) {
                $miHtml .= '<li>' . $comprobacion['mensaje'] . '</li>';
            }
            $miHtml .= '</ul></td></tr>';
        }
        $miHtml .= '</table>';
    }

    return $miHtml;
}


// ---------------------------------------------------------------------------------------------


//Almacenar datos de unidades
function guardarDatosUnidades($datosArray, $datosArrayEs, $format)
{

    $datosArray['stock'] = $datosArray['entrega'] - $datosArray['salida'];
    $datosArrayEs['stockEs'] = $datosArrayEs['entrega'] - $datosArrayEs['salida'];

    $datosArray['entradaSinEs'] = $datosArray['entrega'] - $datosArrayEs['entrega'];
    $datosArray['salidaSinEs'] = $datosArray['salida'] - $datosArrayEs['salida'];
    $datosArray['stockSinEs'] = $datosArray['stock'] - $datosArrayEs['stockEs'];

    //Hago un array para almacenar los datos que me interesan para ponerlos en l primera tabla de la derecha
    $datosMesesUnidades = array(
        number_format($datosArray['entrega'], $format, '.', ''),
        number_format($datosArray['salida'], $format, '.', ''),
        number_format($datosArray['stock'], $format, '.', '')
    );
    $datosMesesUnidades2 = array(
        number_format($datosArrayEs['entrega'], $format, '.', ''),
        number_format($datosArrayEs['salida'], $format, '.', ''),
        number_format($datosArrayEs['stockEs'], $format, '.', '')
    );
    $datosMesesUnidades3 = array(
        number_format($datosArray['entradaSinEs'], $format, '.', ''),
        number_format($datosArray['salidaSinEs'], $format, '.', ''),
        number_format($datosArray['stockSinEs'], $format, '.', '')
    );

    $datosMeses = array($datosMesesUnidades, $datosMesesUnidades2, $datosMesesUnidades3);

    return $datosMeses;
}

function guardarDatosImportes($datosArray, $datosArrayEs, $format)
{
    $datosArray['beneficio'] = $datosArray['ventas'] - $datosArray['compras'];
    $datosArrayEs['beneficioEs'] = $datosArrayEs['ventas'] - $datosArrayEs['compras'];
    $datosArray['comprasSinEs'] = $datosArray['compras'] - $datosArrayEs['entrega'];
    $datosArray['ventasSinEs'] = $datosArray['ventas'] - $datosArrayEs['ventas'];
    $datosArray['beneficioSinEs'] = $datosArray['beneficio'] - $datosArrayEs['beneficioEs'];
    //Hago un array para almacenar todos los datos
    $datosMesesUnidades = array(
        number_format($datosArray['compras'], $format, '.', ''),
        number_format($datosArray['ventas'], $format, '.', ''),
        number_format($datosArray['beneficio'], $format, '.', '')
    );
    $datosMesesUnidades2 = array(
        number_format($datosArrayEs['entrega'], $format, '.', ''),
        number_format($datosArrayEs['ventas'], $format, '.', ''),
        number_format($datosArrayEs['beneficioEs'], $format, '.', '')
    );
    $datosMesesUnidades3 = array(
        number_format($datosArray['comprasSinEs'], $format, '.', ''),
        number_format($datosArray['ventasSinEs'], $format, '.', ''),
        number_format($datosArray['beneficioSinEs'], $format, '.', '')
    );

    // Junto los arrays
    $datosMeses = array($datosMesesUnidades, $datosMesesUnidades2, $datosMesesUnidades3);

    return $datosMeses;
}


function tablasSubMes($clase, $datosArray, $productoTipo)
{

    $tabla =  "<tr class='" . $clase . "'>
            <td colspan=2></td>
            <td><b>Entradas</b></td>
            <td><b>Salidas</b></td>
            <td></td>
            <td></td>
            <td><b>Compras</b></td>
            <td><b>Ventas</b></td>
            <td><b>Beneficios</b></td>
        </tr>
        <tr class='" . $clase . "'>
            <td colspan=2><b>Subtotal</b></td>
            <td><b>" . number_format($datosArray['cantidades'][0][0], $productoTipo, '.', '') . "</b></td>
            <td><b>" . number_format($datosArray['cantidades'][0][1], $productoTipo, '.', '') . "</b></td>
            <td></td><td></td><td><b>" . number_format($datosArray['importes'][0][0], 2, '.', '') . "</b></td>
            <td><b>" . number_format($datosArray['importes'][0][1], 2, '.', '') . "</b></td>
            <td><b>" . number_format($datosArray['importes'][0][2], 2, '.', '') . " €</b></td>
        </tr>";

    return $tabla;
}

function tablaTotal($clase, $datosArray, $productoTipo)
{
    $resultado = "<table class='" . $clase . "'>
            <thead>
                <tr>
                    <th colspan=2></th>
                    <th>Entradas</th>
                    <th>Salidas</th>
                    <th></th>
                    <th>Compras</th>
                    <th>Ventas</th>
                    <th>Beneficios</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan=2><b>Total</b></td>
                    <td><b>" . number_format($datosArray['entrega'], $productoTipo, '.', '') . "</b></td>
                    <td><b>" . number_format($datosArray['salida'], $productoTipo, '.', '') . "</b></td>
                    <td></td>
                    <td><b>" . number_format($datosArray['compras'], 2, '.', '') . "</b></td>
                    <td><b>" . number_format($datosArray['ventas'], 2, '.', '') . "</b></td>
                    <td><b>Beneficio = " . number_format($datosArray['beneficio'], 2, '.', '') . " €</b></td>
                </tr>
                <tr>
                    <td colspan=2><b>Especiales</b></td>
                    <td><b>" . number_format($datosArray['entregaES'], $productoTipo, '.', '') . "</b></td>
                    <td><b>" . number_format($datosArray['salidaES'], $productoTipo, '.', '') . "</b></td>
                    <td></td>
                    <td><b>" . number_format($datosArray['comprasES'], 2, '.', '') . "</b></td>
                    <td><b>" . number_format($datosArray['ventasES'], 2, '.', '') . "</b></td>
                    <td><b>Beneficio Especial = " . number_format($datosArray['beneficioES'], 2, '.', '') . " €</b></td>
                </tr>
            </tbody>
        </table>";


    return $resultado;
}

function tablasLateral($datosMesesTabla, $tipo, $indice)
{
    $respuesta = '';

    foreach ($datosMesesTabla as $mesArray => $dato) {

        $color = ($dato[$tipo][$indice][2] > 0 ? '' : ' class="bg-warning"');

        $respuesta .= '<tr' . $color . '>'
            . '<td>' . $mesArray . '</td>'
            . '<td>' . $dato[$tipo][$indice][0] . '</td>'
            . '<td>' . $dato[$tipo][$indice][1] . '</td>'
            . '<td>' . $dato[$tipo][$indice][2] . '</td>'
            . '</tr>';
    }
    return $respuesta;
}

function sumar_reduce($result, $item)
{
    if (!isset($result['entrega'])) {
        $result = array('entrega' => 0, 'salida' => 0, 'compras' => 0, 'ventas' => 0);
    }
    $result['entrega'] +=  $item['entrega'];
    $result['salida'] += $item['salida'];
    $result['compras'] +=  $item['compras'];
    $result['ventas'] +=  $item['ventas'];
    return $result;
}

function textoDiferenciaHojaConteo($diferencia)
{
    // @ Objetivo
    // La diferencia de un conteo, con palabras, para las pantallas: la de ClaseHojasConteo::textoDiferencia().
    // @ Parametros
    // $diferencia: lo contado menos el stock del programa; null, sin contar.
    // @ Devolvemos
    // El texto: «Faltan 2», «Sobran 1,5», «Coincide» o vacío.
    global $RutaServidor, $HostNombre, $URLCom;
    include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
    return ClaseHojasConteo::textoDiferencia($diferencia);
}

function cantidadHojaConteo($cantidad)
{
    // @ Objetivo
    // Una cantidad de un conteo sin ceros de más, para las pantallas: la de ClaseHojasConteo::cantidad().
    // @ Parametros
    // $cantidad: la cantidad.
    // @ Devolvemos
    // La cantidad como texto, sin ceros de más.
    global $RutaServidor, $HostNombre, $URLCom;
    include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
    return ClaseHojasConteo::cantidad($cantidad);
}

function htmlLineaConteoMayor($conteo, $ver, $HostNombre)
{
    // @ Objetivo
    // La línea de un conteo en el mayor, solo para enseñarlo: sin entrada, salida ni stock, que ya lo da la
    // fila de arriba. En la columna «Conteo», lo contado; el documento, la hoja;
    // el nombre, el tipo de conteo —o «Ajuste», un ajuste antiguo—; el estado, la diferencia, con el stock contra
    // el que se mide al pasar el ratón. Oculta si la casilla «Ver conteos» está desmarcada, o si el conteo está anulado:
    // esa la enseña «Ver anulados», en gris.
    // @ Parametros
    // $conteo: fecha, contado, idHoja, tipo, stockHoja, diferencia y estado. $ver: true si «Ver conteos» está marcada.
    // $HostNombre: la dirección del programa, para el enlace a la hoja.
    // @ Devolvemos
    // El html de la fila.
    $anulado = $conteo['estado'] === K_STOCKREGULARIZACION_ESTADO_ANULADO;
    $estilo = $ver && !$anulado ? '' : ' style="display:none"';
    $documento = '';
    $enlace = '';
    if ($conteo['idHoja'] !== null) {
        $documento = 'Hoja ' . (int) $conteo['idHoja'];
        $enlace = '<a target="_blank" href="' . $HostNombre . '/modulos/mod_producto/hojaConteo.php?id=' . (int) $conteo['idHoja'] . '"><span class="glyphicon glyphicon-eye-open"></span></a>';
    }
    return '<tr class="filaConteo ' . ($anulado ? 'filaConteoAnulado active text-muted' : 'info') . '"' . $estilo . '>'
        . '<td></td>'
        . '<td>' . htmlspecialchars($conteo['fecha']) . '</td>'
        . '<td></td><td></td><td></td>'
        . '<td>' . cantidadHojaConteo($conteo['contado']) . '</td>'
        . '<td></td><td></td>'
        . '<td>' . $documento . '</td>'
        . '<td>' . htmlspecialchars($conteo['tipo']) . '</td>'
        . '<td title="Respecto al stock del programa al contar: ' . cantidadHojaConteo($conteo['stockHoja']) . '">'
        . textoDiferenciaHojaConteo($conteo['diferencia']) . ($anulado ? ' (anulado)' : '') . '</td>'
        . '<td>' . $enlace . '</td>'
        . '</tr>';
}

function movimientosConAplicados($movimientos, $aplicados)
{
    // @ Objetivo
    // Los movimientos del mayor con los aplicados abiertos del producto entre ellos, por su fecha: cada aplicado es
    // un movimiento más («A»), con lo que queda de su diferencia en la entrada si suma o en la salida si resta, sin
    // precio ni cliente. Como documento, «Aplicado»; como nombre, su motivo, o «Ajuste antiguo» sin él.
    // @ Parametros
    // $movimientos: los del mayor, en ['datos']. $aplicados: id, fecha, cantidad y origen de cada aplicado abierto.
    // @ Devolvemos
    // $movimientos, con los aplicados en ['datos'] ordenados por fecha. Sin aplicados, tal cual.
    if (count($aplicados) > 0) {
        $movimientos = movimientosConAplicadosOrdenados($movimientos, $aplicados);
    }
    return $movimientos;
}

function movimientosConAplicadosOrdenados($movimientos, $aplicados)
{
    // @ Objetivo
    // Lo de movimientosConAplicados(), con algún aplicado: los añade y ordena por fecha.
    // @ Parametros
    // $movimientos y $aplicados, los de movimientosConAplicados().
    // @ Devolvemos
    // $movimientos, con los aplicados en ['datos'] ordenados por fecha.
    $datos = array();
    if (isset($movimientos['datos'])) {
        $datos = $movimientos['datos'];
    }
    foreach ($aplicados as $aplicado) {
        $cantidad = (float) $aplicado['cantidad'];
        $datos[] = array(
            'fecha' => $aplicado['fecha'],
            'entrega' => $cantidad > 0 ? $cantidad : 0,
            'precioentrada' => 0,
            'salida' => $cantidad < 0 ? 0 - $cantidad : 0,
            'preciosalida' => 0,
            'tipodoc' => 'A',
            'serie' => '',
            'numdocu' => 'Aplicado',
            'numid' => $aplicado['id'],
            'nombre' => $aplicado['origen'] === null || $aplicado['origen'] === '' ? 'Ajuste antiguo' : $aplicado['origen'],
            'estadoCliente' => '',
            'estado' => 'Abierto',
        );
    }
    // A la misma hora, el aplicado va después del documento: usort no cambia el orden de los iguales.
    usort($datos, 'compararFechaMovimiento');
    $movimientos['datos'] = $datos;
    return $movimientos;
}

function compararFechaMovimiento($movimiento, $otro)
{
    // @ Objetivo
    // El orden de dos movimientos del mayor por su fecha, para usort().
    // @ Parametros
    // $movimiento, $otro: dos movimientos, con su fecha.
    // @ Devolvemos
    // Menor que 0 si el primero va antes, 0 si a la vez, mayor que 0 si va después.
    return strcmp($movimiento['fecha'], $otro['fecha']);
}

function pintarConteosMayor($conteos, &$siguiente, $hasta, $mes, $ver, $HostNombre)
{
    // @ Objetivo
    // Las líneas de los conteos que tocan en este punto del mayor, empezando por el siguiente sin pintar:
    // los de hora anterior a $hasta (sin $hasta, todos) y, si se da $mes, solo los de ese mes.
    // Los conteos llegan ordenados por su hora.
    // @ Parametros
    // $conteos: los del producto. $siguiente: el primero sin pintar; avanza con cada uno que se pinta.
    // $hasta: la hora del movimiento siguiente, o null. $mes: el mes, o null. $ver y $HostNombre, los de htmlLineaConteoMayor().
    // @ Devolvemos
    // El html de las filas.
    $html = '';
    while ($siguiente < count($conteos)) {
        $conteo = $conteos[$siguiente];
        if ($hasta !== null && $conteo['fecha'] >= $hasta) {
            break;
        }
        if ($mes !== null && Date("m", strtotime($conteo['fecha'])) != $mes) {
            break;
        }
        $html .= htmlLineaConteoMayor($conteo, $ver, $HostNombre);
        $siguiente++;
    }
    return $html;
}

function htmlRespuestaRegularizacion($respuesta)
{
    // @ Objetivo
    // Lo que dice el modal de regularizar al grabar: que el conteo quedó registrado en su hoja y si se aplicó al
    // stock, o por qué no.
    // @ Parametros
    // $respuesta: la de ClaseHojasConteo::regularizarDesdeFicha().
    // @ Devolvemos
    // El html del modal.
    if (empty($respuesta['ok'])) {
        $motivo = 'No se pudo regularizar.';
        if (isset($respuesta['motivo'])) {
            $motivo = (string) $respuesta['motivo'];
        }
        $CHojas = new ClaseHojasConteo();
        $html = $CHojas->montarAdvertencia('danger', htmlspecialchars($motivo), 'OK');
    } else {
        $html = '<p>El conteo quedó registrado en la hoja nº ' . (int) $respuesta['idHoja'] . '.</p>';
        if (!empty($respuesta['aplicado'])) {
            $html .= '<p>Se aplicó al stock. Queda abierto hasta que se resuelva su causa.</p>';
        } elseif (isset($respuesta['motivo'])) {
            $html .= '<p class="text-warning">No se aplicó al stock: ' . htmlspecialchars((string) $respuesta['motivo']) . '</p>';
        } else {
            $html .= '<p>No se aplicó al stock: hace falta el permiso de regularizar.</p>';
        }
    }
    return $html;
}

function htmlAplicadosAbiertos($aplicados)
{
    // @ Objetivo
    // El aviso de la ficha bajo el stock: cada aplicado abierto del producto, con su diferencia, la fecha de su conteo y su
    // motivo. Sin ninguno, nada.
    // @ Parametros
    // $aplicados: los de ClaseHojasConteo::aplicadosAbiertos().
    // @ Devolvemos
    // El aviso, o '' sin aplicados.
    $aviso = '';
    if (count($aplicados) > 0) {
        $html = '';
        foreach ($aplicados as $aplicado) {
            $motivo = $aplicado['origen'];
            if ($motivo === null || $motivo === '') {
                $motivo = 'ajuste antiguo';
            }
            $diferencia = textoDiferenciaHojaConteo($aplicado['stockModif']);
            $fecha = date('d/m/Y', strtotime($aplicado['fecha']));
            $html .= '<div><b>Aplicado abierto:</b> ' . htmlspecialchars($diferencia) . ', del ' . $fecha . ' (' . htmlspecialchars($motivo) . ')</div>';
        }
        $CHojas = new ClaseHojasConteo();
        $aviso = $CHojas->montarAdvertencia('warning', $html, 'OK');
    }
    return $aviso;
}

function anadirProductosHojaConteo($CHojas, $idHoja, $idsArticulos, $idFamilia, $idProveedor, $soloActivos, $idTienda, $idUsuario, $BDTpv)
{
    // @ Objetivo
    // Añadir a la hoja los productos elegidos con el método de la hoja de conteo de informes: una familia, unos
    // identificadores y solo los activos. Por proveedor, sus productos se buscan con la consulta de POSStock y pasan
    // como identificadores. Sin familia, identificadores ni proveedor no se atiende: daría el catálogo entero.
    // @ Parametros
    // $CHojas: ClaseHojasConteo. $idsArticulos: identificadores separados por comas. $soloActivos: true, solo los activos.
    // Necesita incluidas PosstockQueryRepository y ClaseInformes.
    // @ Devolvemos
    // Lo que devuelve ClaseHojasConteo::anadir(), o array('ok' => false, 'motivo' => ...) si no se atiende.
    $respuesta = null;
    if ($idProveedor > 0) {
        $repositorio = new PosstockQueryRepository($BDTpv);
        $deProveedor = $repositorio->queryIdsArticulosByProveedoresTodos((string) $idProveedor);
        if (isset($deProveedor['error']) || count($deProveedor) === 0) {
            $respuesta = array('ok' => false, 'motivo' => 'Ese proveedor no tiene productos.');
        } else {
            $idsArticulos = implode(',', array_column($deProveedor, 'idArticulo'));
            $idFamilia = 0;
        }
    }
    if ($respuesta === null && trim($idsArticulos) === '' && $idFamilia === 0) {
        $respuesta = array('ok' => false, 'motivo' => 'Elige una familia o un proveedor, o escribe los identificadores de los productos.');
    }
    if ($respuesta === null) {
        $CInformes = new ClaseInformes();
        $articulos = $CInformes->articulosParaConteo(trim($idsArticulos), $idFamilia, 0, $soloActivos);
        if (isset($articulos['error'])) {
            $respuesta = array('ok' => false, 'motivo' => $articulos['error']);
        } else {
            $respuesta = $CHojas->anadir($idHoja, array_column($articulos['filas'], 'idArticulo'), $idTienda, $idUsuario);
        }
    }
    return $respuesta;
}

function buscarProductosHojaConteo($idInput, $campo, $idcaja, $busqueda, $BDTpv)
{
    // @ Objetivo
    // La búsqueda de la fila de entrada de la hoja, la misma de albaranes, facturas y pedidos de compras, sin proveedor.
    // Necesita incluido mod_compras/funciones.php.
    // @ Parametros
    // $idInput, $campo, $idcaja y $busqueda: la caja de la fila de entrada, el campo por el que busca, la caja desde la
    // que se busca y lo escrito.
    // @ Devolvemos
    // Nitems y, con un resultado fuera de la caja de búsqueda, sus datos; si no, el html del listado del modal.
    // Si falla la consulta, error.
    $respuesta = array();
    $productos = BuscarProductos($idInput, $campo, $idcaja, $busqueda, $BDTpv, 0);
    if (isset($productos['datos'])) {
        $respuesta['Nitems'] = count($productos['datos']);
        if ($respuesta['Nitems'] == 1 && $idcaja <> 'cajaBusqueda') {
            $respuesta['datos'] = $productos['datos'];
        } else {
            $respuesta['html'] = htmlProductos($productos['datos'], $idInput, $campo, $busqueda, 'hojaConteo');
        }
    } else {
        $respuesta['error'] = $productos;
    }
    return $respuesta;
}

function crearHojaConteoDesdeInforme($CHojas, $tipo, $idsTexto, $porQueJson, $idTienda, $idUsuario)
{
    // @ Objetivo
    // Crear una hoja desde un informe —hoy, POSStock—: sus productos, el porqué de cada uno y el tipo del informe.
    // @ Parametros
    // $idsTexto: identificadores separados por comas. $porQueJson: el porqué de cada producto, en JSON.
    // @ Devolvemos
    // Lo que devuelve ClaseHojasConteo::crear(), o array('ok' => false, 'motivo' => ...) si el informe no crea hojas.
    $tiposDeInforme = array('POSStock');
    if (!in_array($tipo, $tiposDeInforme, true)) {
        $respuesta = array('ok' => false, 'motivo' => 'Ese informe no crea hojas de conteo.');
    } else {
        $ids = array();
        if ($idsTexto !== '') {
            $ids = explode(',', $idsTexto);
        }
        $porQue = json_decode($porQueJson, true);
        if (!is_array($porQue)) {
            $porQue = array();
        }
        $respuesta = $CHojas->crear($idTienda, $idUsuario, $ids, false, $tipo, $porQue);
    }
    return $respuesta;
}

function avisoReservadasHojaConteo($CHojas, $idHoja, $respuesta)
{
    // @ Objetivo
    // Al guardar la hoja, el aviso con los productos que no guardó porque otra persona los está contando desde el
    // móvil, por su nombre.
    // @ Parametros
    // $CHojas: ClaseHojasConteo. $idHoja: la hoja. $respuesta: la de ClaseHojasConteo::guardar().
    // @ Devolvemos
    // $respuesta, con aviso si hubo reservadas.
    if (!empty($respuesta['reservadas'])) {
        $lineasHoja = $CHojas->productos($idHoja);
        if (isset($lineasHoja['error'])) {
            $lineasHoja = array();
        }
        $nombresReservadas = array();
        foreach ($lineasHoja as $lineaHoja) {
            if (in_array((int) $lineaHoja['id'], $respuesta['reservadas'], true)) {
                $nombresReservadas[] = $lineaHoja['articulo_name'];
            }
        }
        $respuesta['aviso'] = $CHojas->montarAdvertencia('warning', 'No se guardó lo contado de estos productos, porque otra persona los está contando desde el móvil: '
            . htmlspecialchars(implode(', ', $nombresReservadas)) . '.', 'OK');
    }
    return $respuesta;
}

function avisoAplicarHojaConteo($CHojas, $respuesta)
{
    // @ Objetivo
    // Al aplicar la hoja, el aviso de cuántos aplicó y cuántos saltó, y los saltados con su motivo: cada motivo y sus
    // productos.
    // @ Parametros
    // $CHojas: ClaseHojasConteo. $respuesta: la de ClaseHojasConteo::aplicarHoja().
    // @ Devolvemos
    // $respuesta, con aviso si se aplicó.
    if (!empty($respuesta['ok'])) {
        $textoAplicados = 'Aplicados: ' . (int) $respuesta['aplicados'] . '. Saltados: ' . (int) $respuesta['saltados'] . '.';
        foreach ($respuesta['saltadosPorMotivo'] as $motivoSaltados => $productosSaltados) {
            $textoAplicados .= '<p>' . htmlspecialchars($motivoSaltados) . '<br/>' . htmlspecialchars(implode(', ', $productosSaltados)) . '</p>';
        }
        $respuesta['aviso'] = $CHojas->montarAdvertencia('info', $textoAplicados, 'OK');
    }
    return $respuesta;
}

function listaDeIdsHojaConteo($texto)
{
    // @ Objetivo
    // Los identificadores de un texto separado por comas, sin los huecos vacíos.
    // @ Parametros
    // $texto: los identificadores, separados por comas.
    // @ Devolvemos
    // array de los identificadores, como texto.
    $ids = array();
    foreach (explode(',', $texto) as $id) {
        if ($id !== '') {
            $ids[] = $id;
        }
    }
    return $ids;
}
