<?php
/* Fichero de tareas a realizar.
 *
 *
 * Con el switch al final y variable $pulsado
 *
 *  */
/* ===============  REALIZAMOS CONEXIONES  ===============*/


$pulsado = $_POST['pulsado'];
include_once("./../../inicial.php");
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
$rutaCompleta = $RutaServidor . $HostNombre;
include_once($rutaCompleta . '/clases/ClaseSession.php');
$CSession =  new ClaseSession();
// Incluimos controlador.
include_once $URLCom . '/controllers/Controladores.php';
$Controler = new ControladorComun;
// Incluimos funciones
include_once $URLCom . '/modulos/mod_producto/funciones.php';
// Añado la conexion a controlador.
$Controler->loadDbtpv($BDTpv);
// Nueva clase
include_once $URLCom . '/modulos/mod_producto/clases/ClaseProductos.php';
$NCArticulo = new ClaseProductos($BDTpv);
include_once $URLCom . '/clases/articulos.php';
$CArticulo = new Articulos($BDTpv);
include_once $URLCom . '/modulos/mod_compras/clases/albaranesCompras.php';
$CAlbaran = new AlbaranesCompras($BDTpv);

include_once $URLCom . '/modulos/mod_familia/clases/ClaseFamilias.php';
$CFamilia = new ClaseFamilias($BDTpv);
include_once $URLCom . '/clases/Proveedores.php';
$CProveedor = new Proveedores($BDTpv);


include_once $URLCom . '/modulos/mod_balanza/clases/ClaseBalanza.php';
$CBalanza = new ClaseBalanza($BDTpv);
$respuesta = array();

switch ($pulsado) {

    case 'abrirIncidenciasAdjuntas':
        // Las incidencias de una hoja de conteo: las del conteo y las de cada diferencia aplicada
        include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
        $datosIncidencia = (new ClaseIncidencia($BDTpv))->incidenciasDelDocumento((int) $_POST['id'], 'mod_producto', 'hoja');
        if (isset($datosIncidencia['error'])) {
            // La consulta y su fallo ya quedan en el registro; a la pantalla, el aviso fijo
            include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
            $respuesta['error'] = (new ClaseHojasConteo())->montarAdvertencia('danger', 'No se pudieron leer las incidencias de la hoja.', 'OK');
        } else {
            $respuesta['html'] = (new ClaseIncidencia(null))->htmlAdjuntas($datosIncidencia);
        }
        break;

    case 'idExiste':

        $idNuevo = json_decode($_POST['id']);
        $productoNuevo = $NCArticulo->GetProducto($idNuevo);

        $exito = false;

        if ($productoNuevo["idArticulo"] <> "") {
            $exito = true;
        }

        $respuesta =  $exito;
        break;
    case 'guardarFamiliaProductos':
        $idFamilia = $_POST['idfamilia'];
        $idProducto = $_POST['idProducto'];
        if (isset($_POST['dedonde']) && $_POST['dedonde'] === 'ListadoProductos') {
            // Añadimos familia a varios productos.
            $productosEnFamilia = array();
            $productos = $_SESSION['productos_seleccionados'];
            $respuesta['productos'] = $productos;
            $contadorProductos = 0;
            foreach ($productos as $idProducto) {
                $comprobar = $CFamilia->comprobarRegistro($idProducto, $idFamilia);
                $respuesta['datos'] = $comprobar['datos'];
                if (isset($comprobar['datos'])) {
                    array_push($productosEnFamilia, $idProducto);
                } else {
                    $addFamilia = $CFamilia->guardarProductoFamilia($idProducto, $idFamilia);
                    if ($addFamilia['error']) {
                        $respuesta['error'] = $addFamilia;
                    } else {
                        $contadorProductos = $contadorProductos + 1;
                    }
                }
            }
            $respuesta['contadorProductos'] = $contadorProductos;
            $respuesta['productosEnFamilia'] = $productosEnFamilia;
        } else {
            $comprobar = $CFamilia->comprobarRegistro($idProducto, $idFamilia);
            $respuesta['comprobar'] = $comprobar;
            if (isset($comprobar['datos'])) {
                $respuesta['error'] = 1;
            } else {
                $nombreFamilia = $CFamilia->buscarPorId($idFamilia);
                $nuevaFila = '<tr>'
                    . '<td><input type="hidden" id="idFamilias_' . $idFamilia
                    . '" name="idFamilias_' . $idFamilia . '" value="' . $idFamilia . '">'
                    . $idFamilia . '</td>'
                    . '<td>' . $nombreFamilia['datos'][0]['familiaNombre'] . '</td>'
                    . '<td><a id="eliminar_' . $idFamilia
                    . '" class="glyphicon glyphicon-trash" onclick="eliminarFamiliaProducto(this)"></a>'
                    . '</td>' . '</tr>';
                $respuesta['html'] = $nuevaFila;
                $respuesta['nombre'] = $nombreFamilia;
            }
        }
        break;

    case 'buscarProductosDeFamilia':
        if ($_POST['idfamilia'] == "0") {
            $productos = $CFamilia->buscarProductosSinFamilias();
        } else {
            $productos = $CFamilia->buscarProductosFamilias($_POST['idfamilia']);
        }
        $idsProductos = array();
        if (isset($productos['datos'])) {
            foreach ($productos['datos'] as $producto) {
                array_push($idsProductos, $producto['idArticulo']);
            }
        }
        $respuesta['Productos'] = $idsProductos;
        break;

    case 'buscarProductosProveedor':
        $productos = $CProveedor->buscarProductosProveedor($_POST['idProveedor']);
        $idsProductos = array();
        foreach ($productos as $producto) {

            array_push($idsProductos, $producto['idArticulo']);
        }
        $respuesta['Productos'] = $idsProductos;
        break;

    case 'cambiarEstadoProductos':
        $productos = $_POST['productos'];
        $estado = $_POST['estado'];
        $modEstado = $NCArticulo->modificarVariosEstados($estado, $productos);
        $respuesta['consulta'] = $modEstado;
        $respuesta['productos'] = $productos;
        $respuesta['estado'] = $estado;
        break;

    case 'comprobarReferencia':
        $referencia = $_POST['referencia'];
        $comprobacion = $NCArticulo->buscarReferenciaProductoTienda($referencia);
        $respuesta = $comprobacion;
        break;

    case 'ComprobarSiExisteCodbarras':
        $respuesta = $NCArticulo->GetProductosConCodbarras($_POST['codBarras']);
        break;

    case 'datosRegularizar':
        include_once $URLCom . '/modulos/mod_producto/tareas/htmlModalRegularizacionStock.php';
        break;

    case 'cambiarEstadoRecalculo':
        // Con esta  opcion , cambiamos el estado del producto a Sin Cambios o Pendiente,
        // Sin Cambios: Queda el registro que no se cambio el PVP aun que si se registro el cambio de Coste.
        $idArticulo = $_POST['idArticulo'];
        $dedonde = $_POST['dedonde'];
        $respuesta['accion'] = $_POST['accion'];
        $id = $_POST['id'];
        $tipo = $_POST['tipo'];
        if ($respuesta['accion'] == 'eliminar') {
            $estado = 'Sin Cambios';
        }
        if ($respuesta['accion'] == 'retorno') {
            $estado = 'Pendiente';
        }
        $mod = $CArticulo->modEstadoArticuloHistorico($idArticulo, $id, $dedonde, $tipo, $estado);
        $respuesta['sql'] = $mod;

        break;

    case 'eliminarSeleccion':
        $deseleccionar = eliminarSeleccion();
        $respuesta['deseleccionado'] = ' Se deselecciono ' . $deseleccionar;
        break;

    case 'eliminarHistorico':
        $idHistorico = $_POST['idHistorico'];
        $eliminar = $NCArticulo->EliminarHistorico($idHistorico);
        $respuesta = $eliminar;
        break;

    case 'eliminarReferenciaTienda':
        $idCruce = $_POST['idCruce'];
        $eliminar_cruce_tienda = $NCArticulo->EliminarCruceTienda($idCruce);
        $respuesta = $eliminar_cruce_tienda;
        break;
    case 'eliminarReferenciaBalanza':
        $id = $_POST['id'];
        $eliminar_referencia_balanza = $NCArticulo->EliminarReferenciaBalanza($id);
        $respuesta = $eliminar_referencia_balanza;
        break;

    case 'eliminarRefProveedor':
        $idProveedor = $_POST['idProveedor'];
        $idArticulo = $_POST['idArticulo'];
        $eliminar_ref_proveedor = $NCArticulo->EliminarRefProveedor($idArticulo, $idProveedor);
        $respuesta = $eliminar_ref_proveedor;
        break;

    case 'eliminarProductos':
        $tiendaWeb = $_POST['idTiendaWeb'];
        $productos = $_SESSION['productos_seleccionados'];
        $productosNoEliminados = array();
        $productosEliminados = array();
        foreach ($productos as $idProducto) {
            $carga = $NCArticulo->GetProducto($idProducto);
            $datosProducto = $NCArticulo->ArrayPropiedades();
            $datos = [
                'nombre' => $datosProducto['articulo_name'],
                'id' => $idProducto,
                'comprobaciones' => '',
            ];

            if ($datosProducto['estado'] == "Baja") {
                $comprobacionesEliminar = $NCArticulo->ComprobarEliminar($idProducto, $tiendaWeb);
                if ($comprobacionesEliminar['bandera'] == 1) {
                    $datos['comprobaciones'] = $comprobacionesEliminar['resultado'];
                    $productosNoEliminados[] = $datos;
                } else {
                    $productosEliminados[] = $datos;
                    productosSesion($idProducto, 'NoSeleccionar');
                }

                if (isset($comprobacionesEliminar['resultado']['error'])) {
                    $respuesta['errores'] = [
                        'datos' => $datos,
                        'consulta' => $comprobacionesEliminar['consulta'],
                    ];
                }
            } else {
                $datos['comprobaciones'] = array(0 => ['mensaje' => 'Revisa estado producto, tiene que estar: baja']);
                array_push($productosNoEliminados, $datos);
            }
        }
        $respuesta['NoEliminados'] = $productosNoEliminados;
        $respuesta['Eliminados'] = $productosEliminados;

        $respuesta['html'] = construirHTMLEliminarProductos($productosEliminados, $productosNoEliminados);
        break;

    case 'grabarRegularizacion':
        // El modal de regularizar: registra siempre el conteo, como una hoja de un producto ya contada, y con el
        // permiso de regularizar lo aplica al stock.
        include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
        $idTienda = isset($_SESSION['tiendaTpv']) ? $_SESSION['tiendaTpv']['idTienda'] : 1;
        $idUsuario = isset($_SESSION['usuarioTpv']) ? $_SESSION['usuarioTpv']['id'] : 0;
        $puedeAplicar = isset($ClasePermisos) && $ClasePermisos->getAccion('regularizar', array('modulo' => 'mod_producto', 'vista' => 'ListaProductos.php')) == 1;
        $respuesta = (new ClaseHojasConteo())->regularizarDesdeFicha($_POST['idarticulo'] ?? 0, $_POST['stockReal'] ?? '', $idTienda, $idUsuario, $puedeAplicar);
        $respuesta['html'] = htmlRespuestaRegularizacion($respuesta);
        break;

    case 'aplicarConteoHoja':
    case 'aplicarHojaConteo':
        // Aplicar al stock un producto contado de una hoja, o la hoja entera: con el permiso de regularizar.
        include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
        if (!isset($ClasePermisos) || $ClasePermisos->getAccion('regularizar', array('modulo' => 'mod_producto', 'vista' => 'ListaProductos.php')) != 1) {
            $respuesta = array('ok' => false, 'motivo' => 'No tiene permiso para aplicar conteos al stock.');
            break;
        }
        $CHojasAplicar = new ClaseHojasConteo();
        $origenAplicado = isset($_POST['origen']) ? (string) $_POST['origen'] : '';
        if ($pulsado === 'aplicarConteoHoja') {
            $respuesta = $CHojasAplicar->aplicar(isset($_POST['idLinea']) ? (int) $_POST['idLinea'] : 0, $origenAplicado, $_SESSION['tiendaTpv']['idTienda'], $_SESSION['usuarioTpv']['id']);
        } else {
            $respuesta = $CHojasAplicar->aplicarHoja(isset($_POST['id']) ? (int) $_POST['id'] : 0, $origenAplicado, $_SESSION['tiendaTpv']['idTienda'], $_SESSION['usuarioTpv']['id']);
            $respuesta = avisoAplicarHojaConteo($CHojasAplicar, $respuesta);
        }
        break;

    case 'Grabar_configuracion':
        // Grabamos configuracion
        $configuracion = $_POST['configuracion'];
        // Ahora obtenemos nombre_modulo y usuario , lo ponermos en variable y quitamos array configuracion.
        $nombre_modulo = $configuracion['nombre_modulo'];
        $idUsuario = $configuracion['idUsuario'];
        unset($configuracion['nombre_modulo'], $configuracion['idUsuario']);

        $respuesta = $Controler->GrabarConfiguracionModulo($nombre_modulo, $idUsuario, $configuracion);
        $respuesta['configuracion'] = $configuracion;
        break;

    case 'HtmlCajaBuscarProveedor':
        include_once $URLCom . '/modulos/mod_producto/tareas/htmlCajaBuscarProveedor.php';
        break;

    case 'HtmlLineaCodigoBarras';
        $respuesta['html']    = HtmlLineaCodigoBarras($_POST['fila']);
        break;

    case 'imprimir':
        // De momento solo se usa para Recalculo
        $id = $_POST['id'];
        $dedonde = "Recalculo";
        $nombreTmp = $dedonde . "recalculo.pdf";
        include_once $URLCom . '/modulos/mod_producto/tareas/imprimirRecalculo.php';
        //$htmlImprimir=montarHTMLimprimir($id, $BDTpv, $dedonde, $CArticulo, $CAlbaran, $CProveedor);
        $cabecera = $htmlImprimir['cabecera'];
        $html = $htmlImprimir['html'];
        include_once $URLCom . '/clases/imprimir.php';
        include_once $URLCom . '/controllers/planImprimirRe.php';
        $ficheroCompleto = $rutatmp . '/' . $nombreTmp;
        $respuesta['fichero'] = $ficheroCompleto;
        //~ $respuesta['html']=$html;
        break;

    case 'imprimirEtiquetas':
        include_once $URLCom . '/modulos/mod_producto/tareas/imprimirEtiquetas.php';
        break;

    case 'obtenerCostesProveedor':
        include_once $URLCom . '/modulos/mod_producto/tareas/obtenerCostesProveedor.php';
        break;

    case 'productosSesion':
        $respuesta = productosSesion($_POST['id'], $_POST['seleccionar']);
        break;

    case 'obtenerEstadoProductoWeb';
        // Objetivo es obtener el estado de los productos que enviemos a la web.
        // @ Parametros:
        //      ids_productos = (array) ids de la los productos de tpv.
        //      id_web = (int) con el id de la tienda web.
        $ids_productos  = $_POST['ids_productos'];
        $id_tiendaWeb   = $_POST['id_tiendaWeb'];
        // @ Devolvemos:
        // array con los ids_productos y si estado
        $ObjVirtuemart = $NCArticulo->SetPlugin('ClaseVirtuemart');         // Creo el objeto de plugin Virtuemart.
        // Lo  ideal sería mandar solo una petición ya que así no saturamos la red...
        // pero de momento lo dejo..
        foreach ($ids_productos as $key => $idProducto) {
            $producto = $NCArticulo->GetProducto($idProducto);
            $idVirtuemart = 0;
            foreach ($producto['ref_tiendas'] as $ref) {
                // Debemos comprobar que es la referencia de la tienda web.. FALTA
                if ($ref['idVirtuemart'] > 0) {
                    $idVirtuemart = $ref['idVirtuemart'];
                    // Creamos fecha_modificado con 1 hora mas, para que controlar si hacemos consulta
                    $f = '000-00-00 00:00';
                    if ($ref['fechaModificacion'] != null) {
                        $f = $ref['fechaModificacion'];
                    }
                    $fecha_modificado = new DateTime($f);
                    $fecha_modificado->modify('+1 hours');
                    $ahora = new DateTime();

                    $estado = $ref['estado'];
                }
            }

            if ($idVirtuemart > 0) {
                if ($ahora > $fecha_modificado) {
                    $datosWebCompletos = $ObjVirtuemart->datosCompletosTiendaWeb($idVirtuemart, $producto['iva'], $producto['idArticulo'], $id_tiendaWeb);
                    if (isset($datosWebCompletos['datosWeb']['estado'])) {
                        $estado = $datosWebCompletos['datosWeb']['estado'];
                        // Ahora guardamos estado tienda en local para que podamos contralar si consultamos o no nuevamente.
                        $cambiarEstado = $NCArticulo->modificarEstadoWeb($producto['idArticulo'], $datosWebCompletos['datosWeb']['estado'], $id_tiendaWeb);
                    } else {
                        $estado = 'Error';
                    }
                } else {

                    if ($estado == 'Publicado') {
                        $estado = '1';
                    } else {
                        $estado = '0';
                    }
                }
            } else {
                $estado = 'NoExiste';
            }
            $respuesta[$key] = array(
                'estado' => $estado,
                'idArticulo' => $idProducto
            );
        }
        break;

    case 'modalFamiliaProducto':
        $idProducto = 0; // Si es cero el POST, se pone valor 0 para obtenga los idsProductos session.
        if ($_POST['idProducto'] !== "") {
            $idProducto = $_POST['idProducto'];
        }
        $familias = $CFamilia->todoslosPadres();
        $modal = modalAutocompleteFamilias($familias['datos'], $idProducto, $_POST['dedonde']);
        $respuesta['familias'] = $familias;
        $respuesta['html'] = $modal;
        break;

    // La hoja de conteo: cada orden pide su acción en la vista de la hoja, y el estado de la hoja
    // decide si se atiende. Contar no cambia el stock del programa.
    case 'crearHojaConteo':
    case 'nuevaHojaConteo':
    case 'anadirProductosHojaConteo':
    case 'buscarProductosHojaConteo':
    case 'quitarProductoHojaConteo':
    case 'empezarHojaConteo':
    case 'reimprimirHojaConteo':
    case 'guardarHojaConteo':
    case 'terminarHojaConteo':
    case 'siguienteConteoMovil':
    case 'guardarConteoMovil':
    case 'saltarConteoMovil':
    case 'imagenConteoMovil':
    case 'imagenesConteoMovil':
    case 'anularHojaConteo':
    case 'guardarMotivoHojaConteo':
    case 'crearHojaConteoDesdeInforme':
    case 'reconteoHojaConteo':
    case 'deshacerAnulacionHojaConteo':
        include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
        $accionesHoja = array(
            'crearHojaConteo' => 'Crear',
            'nuevaHojaConteo' => 'Crear',
            'anadirProductosHojaConteo' => 'Crear',
            'buscarProductosHojaConteo' => 'Crear',
            'quitarProductoHojaConteo' => 'Crear',
            'empezarHojaConteo' => 'Contar',
            'reimprimirHojaConteo' => 'Contar',
            'guardarHojaConteo' => 'Contar',
            'terminarHojaConteo' => 'Contar',
            'siguienteConteoMovil' => 'Contar',
            'guardarConteoMovil' => 'Contar',
            'saltarConteoMovil' => 'Contar',
            'imagenConteoMovil' => 'Contar',
            'imagenesConteoMovil' => 'Contar',
            'anularHojaConteo' => 'Anular',
            'guardarMotivoHojaConteo' => 'Crear',
            'crearHojaConteoDesdeInforme' => 'Crear',
            'reconteoHojaConteo' => 'Crear',
            'deshacerAnulacionHojaConteo' => 'Anular',
        );
        $vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
        if (!isset($ClasePermisos) || $ClasePermisos->getAccion($accionesHoja[$pulsado], $vistaHoja) != 1) {
            $respuesta = array('ok' => false, 'motivo' => 'No tiene permiso para esta acción de la hoja de conteo.');
            break;
        }
        $CHojas = new ClaseHojasConteo();
        $idTiendaHoja = $_SESSION['tiendaTpv']['idTienda'];
        $idUsuarioHoja = $_SESSION['usuarioTpv']['id'];
        $idHoja = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        switch ($pulsado) {
            case 'crearHojaConteo':
                $seleccion = isset($_SESSION['productos_seleccionados']) ? $_SESSION['productos_seleccionados'] : array();
                $respuesta = $CHojas->crear($idTiendaHoja, $idUsuarioHoja, $seleccion);
                break;
            case 'nuevaHojaConteo':
                $respuesta = $CHojas->crear($idTiendaHoja, $idUsuarioHoja, array(), true);
                break;
            case 'anadirProductosHojaConteo':
                include_once $URLCom . '/modulos/mod_informes/clases/PosstockQueryRepository.php';
                include_once $URLCom . '/modulos/mod_informes/clases/ClaseInformes.php';
                $respuesta = anadirProductosHojaConteo($CHojas, $idHoja, isset($_POST['ids_articulos']) ? (string) $_POST['ids_articulos'] : '',
                    (int) (isset($_POST['id_familia']) ? $_POST['id_familia'] : 0), (int) (isset($_POST['id_proveedor']) ? $_POST['id_proveedor'] : 0),
                    (isset($_POST['solo_activos']) ? $_POST['solo_activos'] : '1') !== '0', $idTiendaHoja, $idUsuarioHoja, $BDTpv);
                break;
            case 'buscarProductosHojaConteo':
                include_once $URLCom . '/modulos/mod_compras/funciones.php';
                $respuesta = buscarProductosHojaConteo($_POST['id_input'], $_POST['campo'], $_POST['idcaja'], $_POST['valorCampo'], $BDTpv);
                break;
            case 'quitarProductoHojaConteo':
                $respuesta = $CHojas->quitar($idHoja, isset($_POST['idLinea']) ? (int) $_POST['idLinea'] : 0, $idUsuarioHoja);
                break;
            case 'empezarHojaConteo':
                // Desde la hoja, «Iniciar conteo»; sin desde, imprimir desde la lista
                $respuesta = $CHojas->empezar($idHoja, $idTiendaHoja, $idUsuarioHoja, isset($_POST['desde']) ? (string) $_POST['desde'] : '');
                break;
            case 'reimprimirHojaConteo':
                $respuesta = $CHojas->reimprimir($idHoja, $idTiendaHoja, $idUsuarioHoja);
                break;
            case 'guardarHojaConteo':
                $respuesta = $CHojas->guardar($idHoja, isset($_POST['fechaFinal']) ? $_POST['fechaFinal'] : '',
                    isset($_POST['contado']) ? $_POST['contado'] : array(), $idUsuarioHoja);
                $respuesta = avisoReservadasHojaConteo($CHojas, $idHoja, $respuesta);
                break;
            case 'terminarHojaConteo':
                $respuesta = $CHojas->terminar($idHoja, $idUsuarioHoja);
                break;
            // Contar desde el móvil, producto a producto: el stock y la hora los pone el servidor.
            case 'siguienteConteoMovil':
                $respuesta = $CHojas->siguienteParaContar($idHoja, $idUsuarioHoja, isset($_POST['despuesDe']) ? (int) $_POST['despuesDe'] : 0);
                break;
            case 'guardarConteoMovil':
                $respuesta = $CHojas->guardarConteo($idHoja, (int) $_POST['idLinea'], isset($_POST['cantidad']) ? $_POST['cantidad'] : '', $idUsuarioHoja, $idTiendaHoja, !empty($_POST['confirmar']));
                break;
            case 'saltarConteoMovil':
                $respuesta = $CHojas->saltarConteo($idHoja, (int) $_POST['idLinea'], $idUsuarioHoja);
                break;
            case 'imagenConteoMovil':
                $respuesta = array('ok' => true, 'imagen' => $CHojas->imagenDelProducto((int) $_POST['idArticulo']));
                break;
            case 'imagenesConteoMovil':
                // La precarga de las imágenes: sin ids, los productos de la hoja; con ids, sus imágenes. Solo lee.
                $respuesta = $CHojas->imagenesDeLaHoja($idHoja, isset($_POST['ids']) ? array_filter(explode(',', (string) $_POST['ids']), 'strlen') : null, $idTiendaHoja);
                break;
            case 'anularHojaConteo':
                $respuesta = $CHojas->anular($idHoja, $idUsuarioHoja);
                break;
            case 'deshacerAnulacionHojaConteo':
                $respuesta = $CHojas->deshacerAnulacion($idHoja, isset($_POST['razon']) ? (string) $_POST['razon'] : '', $idUsuarioHoja);
                break;
            case 'reconteoHojaConteo':
                // Sin hojas, las diferencias de los últimos días; con hojas, sus diferencias o las hojas enteras
                $respuesta = $CHojas->reconteo($idTiendaHoja, $idUsuarioHoja,
                    explode(',', isset($_POST['hojas']) ? (string) $_POST['hojas'] : ''),
                    isset($_POST['modo']) ? (string) $_POST['modo'] : '',
                    isset($_POST['dias']) ? trim((string) $_POST['dias']) : '',
                    isset($_POST['productos']) ? trim((string) $_POST['productos']) : '');
                break;
            case 'crearHojaConteoDesdeInforme':
                $respuesta = crearHojaConteoDesdeInforme($CHojas, isset($_POST['tipo']) ? (string) $_POST['tipo'] : '',
                    isset($_POST['ids_articulos']) ? (string) $_POST['ids_articulos'] : '', isset($_POST['por_que']) ? (string) $_POST['por_que'] : '',
                    $idTiendaHoja, $idUsuarioHoja);
                break;
            case 'guardarMotivoHojaConteo':
                $respuesta = $CHojas->guardarMotivo($idHoja, isset($_POST['motivo']) ? $_POST['motivo'] : '', $idUsuarioHoja);
                break;
        }
        break;

    case 'documentarAplicados':
        // Llevar aplicados abiertos al albarán Especial de su causa y del día del conteo; la acción Documentar de las hojas.
        include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
        if (!isset($ClasePermisos) || $ClasePermisos->getAccion('Documentar', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
            $respuesta = array('ok' => false, 'motivo' => 'No tiene permiso para documentar aplicados.');
            break;
        }
        $partesCausa = explode(':', isset($_POST['causa']) ? (string) $_POST['causa'] : '');
        $respuesta = (new ClaseHojasConteo())->documentar(isset($_POST['ids']) ? explode(',', (string) $_POST['ids']) : array(), $partesCausa[0],
            isset($partesCausa[1]) ? (int) $partesCausa[1] : 0, isset($_POST['texto']) ? $_POST['texto'] : '', $_SESSION['usuarioTpv']['id'], $_SESSION['tiendaTpv']['idTienda'],
            isset($_POST['opcion']) ? (int) $_POST['opcion'] : 0);
        break;

    case 'anularAplicado':
        // Anular un aplicado abierto, entero o en parte, con lo que pasó; la acción Anular de las hojas de conteo.
        include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
        if (!isset($ClasePermisos) || $ClasePermisos->getAccion('Anular', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) != 1) {
            $respuesta = array('ok' => false, 'motivo' => 'No tiene permiso para anular aplicados.');
            break;
        }
        $respuesta = (new ClaseHojasConteo())->anularAplicado(isset($_POST['idLinea']) ? (int) $_POST['idLinea'] : 0,
            isset($_POST['unidades']) ? $_POST['unidades'] : '', isset($_POST['texto']) ? $_POST['texto'] : '', $_SESSION['usuarioTpv']['id']);
        break;

    case 'modalEstadoProductos':
        $productos = $_SESSION['productos_seleccionados'];
        $posibles_estados = $NCArticulo->posiblesEstados('articulos');
        $modal = modalAutocompleteEstadoProductos($productos, $posibles_estados);
        $respuesta['html'] = $modal;
        break;
}
// El rechazo de una orden de las hojas de conteo: además de su motivo, el aviso compuesto para la pantalla
$ordenesHojaConteo = array('aplicarConteoHoja', 'aplicarHojaConteo', 'crearHojaConteo', 'nuevaHojaConteo', 'anadirProductosHojaConteo',
    'quitarProductoHojaConteo', 'empezarHojaConteo', 'reimprimirHojaConteo', 'guardarHojaConteo', 'terminarHojaConteo', 'siguienteConteoMovil',
    'guardarConteoMovil', 'saltarConteoMovil', 'imagenConteoMovil', 'imagenesConteoMovil', 'anularHojaConteo', 'guardarMotivoHojaConteo',
    'crearHojaConteoDesdeInforme', 'reconteoHojaConteo', 'deshacerAnulacionHojaConteo', 'documentarAplicados', 'anularAplicado');
if (in_array($pulsado, $ordenesHojaConteo, true) && isset($respuesta['ok'], $respuesta['motivo']) && $respuesta['ok'] === false) {
    $respuesta['error'] = (new ClaseHojasConteo())->montarAdvertencia('warning', htmlspecialchars((string) $respuesta['motivo']), 'OK');
}
echo json_encode($respuesta);
