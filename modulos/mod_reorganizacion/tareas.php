<?php

/*
 * @Copyright 2018, Alagoro Software.
 * @licencia   GNU General Public License version 2 or later; see LICENSE.txt
 * @Autor Alberto Lago Rodríguez. Alagoro. alberto arroba alagoro punto com
 * @Descripción
 */


/* Fichero de tareas a realizar.
 *
 *
 * Con el switch al final y variable $pulsado
 *
 *
 *
 */


/* ===============  REALIZAMOS CONEXIONES  =============== */


$pulsado = $_POST['pulsado'];

include_once("./../../inicial.php");
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();

// Crealizamos conexion a la BD Datos
include_once './clases/ClaseReorganizar.php';
include_once '../mod_producto/clases/ClaseArticulos.php';
include_once '../mod_producto/clases/ClaseArticulosStocks.php';
include_once 'funciones.php';
include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseCierreAlDia.php';

// Comprobación de existencias en el cambio de año.
include_once './clases/ClaseComprobacionStockContexto.php';
include_once './clases/ClaseComprobacionStockExtraccion.php';
include_once './clases/ClaseComprobacionStockEmision.php';
include_once './clases/ClaseComprobacionStockAdmision.php';
include_once './clases/ClaseComprobacionStockMinimo.php';
include_once './clases/ClaseComprobacionStockClasificacion.php';

switch ($pulsado) {

    case 'contarproductos':
        $tipo = $_POST['tipo'];
        $CReorganizar = new ClaseReorganizar();
        if (count($CReorganizar->SetPlugin('ClaseVirtuemart')->TiendaWeb) > 0) {
            $TiendaWeb = $CReorganizar->SetPlugin('ClaseVirtuemart')->TiendaWeb;
            $CReorganizar->setIdTiendaWeb($TiendaWeb['idTienda']);
        }
        $totalProductos = $CReorganizar->contar($tipo);
        echo json_encode(compact('totalProductos'));
        break;
    case 'generastock':
        $inicial = $_POST['inicial'];
        $pagina = $_POST['pagina'];
        $totalProductos = $_POST['totalProductos'];

        if ($inicial == 0) {
            alArticulosStocks::limpiaStock(); //idTienda = 1
            $resultado['stocks'][] = ['id' => 0, 'stock' => '000'];
        }

        $resultado = ['totalProductos' => $totalProductos, 'pagina' => $pagina];
        $articulo = new alArticulos();
        // Los aplicados abiertos corrigieron el stock sin documento: se suman a lo que dan los documentos.
        include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
        $CHojasRegenerar = new ClaseHojasConteo();
        $seleccionArticulos = $articulo->leer(0, $inicial, $pagina);
        if ($seleccionArticulos) {
            $resultado['elementos'] = count($seleccionArticulos);
            $resultado['actual'] = $inicial + $resultado['elementos'];
            $idTienda = 1;
            foreach ($seleccionArticulos as $seleccionado) {

                $idArticulo = $seleccionado['idArticulo'];
                if ($articulo->existe($idArticulo)) {
                    $stock = $articulo->calculaStock($idArticulo) + $CHojasRegenerar->sumaAplicadosAbiertos($idArticulo, $idTienda);
                    if ($stock != 0) {
                        alArticulosStocks::actualizarStock($idArticulo, $idTienda, $stock, K_STOCKARTICULO_SUMA);
                        $resultado['stocks'][] = ['id' => $idArticulo, 'stock' => $stock];
                    }
                } else {
                    $resultado = 'No existe articulo';
                }
            }
        }
        echo json_encode($resultado);
        break;

    case 'subirStockYPrecio':
        $inicial = $_POST['inicial'];
        $cantidad = $_POST['cantidad'];
        $totalProductos = $_POST['totalProductos'];
        $CReorganizar = new ClaseReorganizar();
        if (isset($CReorganizar->SetPlugin('ClaseVirtuemart')->TiendaWeb)) {
            $CVirtuemart = $CReorganizar->SetPlugin('ClaseVirtuemart');
            $TiendaWeb = $CVirtuemart->TiendaWeb;
            $CReorganizar->setIdTiendaWeb($TiendaWeb['idTienda']);
        }
        // Ahora obtenemos los ids productos de la web
        $idsWeb = $CReorganizar->obtenerIdsWeb($inicial, $cantidad);
        // Ahora enviamos a la web.
        $productos = json_encode($idsWeb['datos']);
        $r = $CVirtuemart->enviarStockYPrecio($productos);
        $resultado = array(
            'elementos' => $r['Datos']['consulta1'],
            'elementos_precios' => $r['Datos']['consulta2'],
            'actual' => $inicial + count($idsWeb['datos']) + 1,
            'totalProductos' => $totalProductos
        );
        // Si hubo un error deberías añadirlo.
        if (isset($r['Datos']['error'])) {
            $resultado['error'] = $r;
        }

        echo json_encode($resultado);
        break;

    case 'reorganizarPermisosModulos':
        // Objetivo limpiar los permisos de modulos que no existen.
        $registro = $_POST['inicial'];
        $total_usuario = $_POST['total']; // total usuarios
        $usuario_default = array('id' => '0', 'group_id' => '0');
        if ($registro === '0') {
            // Eliminamos los permiso del usuario 0 , que son los permisos por defecto.
            $borrado = $ClasePermisos->borrarPermisosUsuario(0);
            $resultado['borrado_default'] = $borrado;
        }
        $permisos_usuario_actual = $ClasePermisos->permisos;
        // Ahora obtenemos los permisos por defecto.
        $permisos_defecto = $ClasePermisos->getPermisosUsuario($usuario_default); // Agray con todos los permisos.
        $ClasePermisos->permisos = $permisos_defecto; // La instancia de permisos tiene los permisos por defecto.

        // Ahora obtenemos todos los usuarios, para enviar .. el registro actual
        $CReorganizar = new ClaseReorganizar();
        $usuarios = $CReorganizar->obtenerUsuarios();
        $permisos_usuario_analizar = $ClasePermisos->getPermisosUsuario($usuarios[$registro]);
        // Ahora comprobamos los permisos del usuario analizar y vemos si existe en permisos default, si no existe los eliminamos BD
        $eliminamos = 0;
        foreach ($permisos_usuario_analizar['resultado'] as $k => $permiso) {
            $valor = ''; // valor por defecto.
            if ($permiso['accion'] === '') {
                if ($permiso['vista'] === '') {
                    // Es el permiso de un modulo
                    $valor = $ClasePermisos->getModulo($permiso['modulo']);
                } else {
                    // Es el permiso de una vista
                    $valor = $ClasePermisos->getVista($permiso['vista'], $permiso['modulo']);
                }
            } else {
                // Es el permiso de una accion
                $valor = $ClasePermisos->getAccion($permiso['accion'], array('modulo' => $permiso['modulo'], 'vista' => $permiso['vista']));
            }
            if ($valor === '') {
                // No existe default , por debemos eliminar registro de permiso de ese usuario en Base de datos.
                $eliminamos += $ClasePermisos->borrarPermisosUsuario($permiso['idUsuario'], $permiso['id']);
            }
        }
        // Ahora hay que comprobar en permisos default los que no existen en usuario y crearlos.
        $ClasePermisos->permisos = $permisos_usuario_analizar; // La instancia de clase permisos le ponemos los permisos por usuario analizar
        $creados = 0;
        foreach ($permisos_defecto['resultado'] as $k => $permiso) {
            $valor = ''; // valor por defecto.
            if ($permiso['accion'] === '') {
                if ($permiso['vista'] === '') {
                    // Es el permiso de un modulo
                    $valor = $ClasePermisos->getModulo($permiso['modulo']);
                } else {
                    // Es el permiso de una vista
                    $valor = $ClasePermisos->getVista($permiso['vista'], $permiso['modulo']);
                }
            } else {
                // Es el permiso de una accion
                $valor = $ClasePermisos->getAccion($permiso['accion'], array('modulo' => $permiso['modulo'], 'vista' => $permiso['vista']));
            }
            if ($valor === '') {
                // No existe permiso en usuario , por lo que debemos crearlo para ese usuario.
                unset($permiso['id']);
                $permiso['idUsuario'] = $usuarios[$registro]['id'];
                if ($usuarios[$registro]['group_id'] == 9) {
                    // Entonces es administrador y el permiso es 1
                    $permiso['permiso'] = 1;
                }
                $creados += $ClasePermisos->crearUnPermisoUsuario($permiso);
            }
        }
        // Volvemos a poner en la instancia de permisos tiene los permisos del usuario actual.
        $ClasePermisos->permisos = $permisos_usuario_actual;
        $resultado['usuario'] = $usuarios[$registro];
        $resultado['eliminado'] =  $eliminamos;
        $resultado['creados'] =  $creados;

        echo json_encode($resultado);

        break;
    case 'contarfamilias':
        $idFamiliaCierreStock = json_decode($_POST['idFamiliaCierreStock'], true);
        // Si este valor viene vacio se buscaran todas las familias, si viene con ids se excluiran esas familias del cierre de stock anual.
        if ($idFamiliaCierreStock == '') {
            $CReorganizar = new ClaseReorganizar();
            $ClasesParametros = new ClaseParametros('parametros.xml');
            $xml = $ClasesParametros->getNodeInternBySection('configuracion', 'cierre_stock_anual');
            $CReorganizar->fijarTraspaso(modoDeTraspaso($xml), $xml->ajustes_globales->proveedor['id']);
            // Obtenemos el array de ids del xml attibuto familias dentro de familias_excluidas
            foreach ($xml->familias_excluidas->familia as $familia) {
                $idsFamiliaExcluidas[] = (string)$familia['id'];
            }
            $totalFamilias = $CReorganizar->contarFamilias($idsFamiliaExcluidas);
        } else {
            // Transformar string a array de ids familias a excluir del cierre de stock anual.
            $totalFamilias = explode(',', $idFamiliaCierreStock);
        }
        // devolver array con los ids familias No cuenta array
        echo json_encode($totalFamilias);
        break;
    case 'cerrarStockAnoActual':
        $CReorganizar = new ClaseReorganizar();
        // Cerrar el stock pide su permiso, no solo que la pantalla enseñe el botón
        $vistaCierre = array('modulo' => 'mod_reorganizacion', 'vista' => 'ListadoReorganizar.php');
        if (!isset($ClasePermisos) || $ClasePermisos->getAccion('cerrar_stock_anual', $vistaCierre) != 1) {
            echo json_encode(array('error' => $CReorganizar->montarAdvertencia('danger', 'No tiene permiso para cerrar el stock anual.', 'OK')));
            break;
        }
        // Obtenemos los datos de Ajax via POST
        $inicial = $_POST['inicial'];
        $pagina = $_POST['pagina'];
        $familias = json_decode($_POST['familias'], true);
        $idProveedor = $_POST['idProveedor'];
        $configuracion = json_decode($_POST['configuracion'], true);
        // De configuración solo nos interesa el modo: manual o automatico.
        $modo = $configuracion['modo'];

        // Parámetros globales desde XML
        $ClasesParametros = new ClaseParametros('parametros.xml');
        $xml = $ClasesParametros->getNodeInternBySection('configuracion', 'cierre_stock_anual');
        $limiteProductosAlbaran = (int)$xml->ajustes_globales->num_productos;
        $serieAlbaranCierre = (string)$xml->ajustes_globales->serie_albaran->cierre;
        $CReorganizar->fijarTraspaso(modoDeTraspaso($xml), $xml->ajustes_globales->proveedor['id']);
        if ($limiteProductosAlbaran < 1) {
            // El reparto en albaranes divide por este número: sin un entero positivo no se cierra nada
            echo json_encode(array('error' => $CReorganizar->montarAdvertencia('warning', 'El número de productos por albarán de la configuración tiene que ser mayor que cero.', 'OK')));
            break;
        }


        $familiasExcluidas = array();
        foreach ($xml->familias_excluidas->familia as $familia) {
            $familiasExcluidas[] = (string)$familia['id'];
        }

        // Modo manual: se cierra una familia concreta idN1 o idN5. El cierre no se fragmenta por subfamilia, se cierra toda la familia y si tiene más productos de los permitidos se generan varios albaranes.
        // Modo automático: se cierra por familias idN1, pero si una familia tiene más productos de los permitidos se fragmenta por subfamilias idN2, y si una subfamilia tiene más productos de los permitidos se generan varios albaranes.
        // En el futuro se podria añadir un metodo enfocado a que se automatico pero por proveedor en lugar de por familia.
        $familia_id = $familias[$inicial]; // Se toma la familia a cerrar

        // Las existencias, por la conexión del albarán: por otra no se desharían
        $anterior = ModeloP::usarConexion($BDTpv);
        if ($CReorganizar->ocuparCierre()) {
            $BDTpv->begin_transaction();
            try {
                if ($modo === 'manual') {
                    // Si es modo manual solo llega 1 familia a cerrar.
                    // Proceso:
                    // 1. Contar el número de productos que hay en la familia a cerrar.
                    // 2. Si el número de productos es menor o igual al limite de productos por albarán, se cierra la familia en un solo albarán.
                    // 3. Si el número de productos es mayor al limite de productos por albarán, se cierra la familia en varios albaranes.
                    $idNivel = $CReorganizar->obtenerNivelFamilia($familia_id);
                    // También a mano se dejan fuera las familias excluidas de la configuración
                    if ($idNivel == 1) {
                        $idsProductos = $CReorganizar->obtenerProductosPorFamilia($familia_id, array(), $familiasExcluidas);
                    } else if ($idNivel == 2) {
                        $idsProductos = $CReorganizar->obtenerProductosPorSubfamilia($familia_id, $familiasExcluidas);
                    } else {
                        $idsProductos = $CReorganizar->obtenerProductosPorIdFamilia($familia_id, $familiasExcluidas);
                    }
                    $idsProductosUnicos = $CReorganizar->conEstimado(normalizarProductos($idsProductos));
                    $subfamiliasProcesar = [$familia_id];
                    if (count($idsProductosUnicos) > 0) {
                        $productos = obtenerDatosProductoAlbaranCierre($idsProductosUnicos, $familia_id);
                        generarAlbaranesConLimite($productos, $familia_id, $limiteProductosAlbaran, $idProveedor, $serieAlbaranCierre);
                    }
                } else {
                    $subfamilias = $CReorganizar->contarProductosSubfamilias($familia_id, $familiasExcluidas);

                    $subfamiliasProcesar = [];
                    $totalProductosFamilia = 0;
                    foreach ($subfamilias as $subfamilia) {
                        $totalProductosFamilia += $subfamilia['total_articulos'];
                    }
                    // Si la familia es demasiado grande, separamos el cierre por subfamilias
                    // para evitar generar albaranes con más productos de los permitidos
                    if ($totalProductosFamilia > $limiteProductosAlbaran) {
                        $productosAcumulados = 0;
                        foreach ($subfamilias as $subfamilia) {
                            $productosAcumulados += $subfamilia['total_articulos'];

                            // Cuando el resto de productos cabe en un solo albarán,
                            // dejamos de dividir
                            $subfamiliasProcesar[] = $subfamilia['idN2'];
                            if (($totalProductosFamilia - $productosAcumulados) <= $limiteProductosAlbaran) {
                                break;
                            }
                        }
                    }

                    $numeroAlbaranes = array();
                    // Procesamos las subfamilias que hemos decidido cerrar por separado
                    if (count($subfamiliasProcesar) > 0) {
                        // Si hay subfamilias para procesar, las mostramos
                        foreach ($subfamiliasProcesar as $subfamilia_id) {
                            $idsProductos = $CReorganizar->obtenerProductosPorSubfamilia($subfamilia_id, $familiasExcluidas);
                            // Simplificamos el array para eliminar productos duplicados
                            $idsProductosUnicos = $CReorganizar->conEstimado(normalizarProductos($idsProductos));
                            $productos = obtenerDatosProductoAlbaranCierre($idsProductosUnicos, $subfamilia_id);
                            generarAlbaranesConLimite($productos, $subfamilia_id, $limiteProductosAlbaran, $idProveedor, $serieAlbaranCierre);
                        }
                    }

                    $idsProductos = $CReorganizar->obtenerProductosPorFamilia($familia_id, $subfamiliasProcesar, $familiasExcluidas);
                    // Simplificamos el array para eliminar productos duplicados

                    $idsProductosUnicos = $CReorganizar->conEstimado(normalizarProductos($idsProductos));
                    if (count($idsProductosUnicos) > 0 && !$CReorganizar->yaEstaCerrada($familia_id)) {
                        $productos = obtenerDatosProductoAlbaranCierre($idsProductosUnicos, $familia_id);
                        generarCierreAlbaran($productos, $familia_id, $idProveedor, $serieAlbaranCierre);
                    }

                    // Si es la ultima familia hacemos una revisión final
                    if (($inicial + $pagina) >= count($familias)) {
                        $idsProductosPendientes = $CReorganizar->obtenerProductosPendientesCierre($familiasExcluidas);
                        $CAlDia = new ClaseCierreAlDia($CReorganizar, $xml);
                        $idsProductosPendientes = $CAlDia->quitarDeFamiliaCerrada($idsProductosPendientes);
                        // Simplificamos el array para eliminar productos duplicados
                        $idsProductosPendientes = $CReorganizar->conEstimado(normalizarProductos($idsProductosPendientes));
                        if (count($idsProductosPendientes) > 0) {
                            $productosPendientes = obtenerDatosProductoAlbaranCierre($idsProductosPendientes, "SINID");
                            generarAlbaranesConLimite($productosPendientes, "SINID", $limiteProductosAlbaran, $idProveedor, $serieAlbaranCierre);
                        }
                    }
                }

                $resultado['elementos'] = count($subfamiliasProcesar) > 0 ? count($subfamiliasProcesar) + 1 : 1;
                $resultado['actual'] = $inicial + $pagina;
                $resultado['totalFamilias'] = $subfamiliasProcesar;
                $resultado['pagina'] = $pagina;
                $resultado['idProveedor'] = $_POST['idProveedor'];
                if ($CReorganizar->yaCerradas) {
                    $resultado['aviso'] = $CReorganizar->montarAdvertencia('warning', 'Había familias ya cerradas. Lo que les falte entra con «Poner al día el cierre».', 'OK');
                }
                $BDTpv->commit();
            } catch (\Throwable $e) {
                $BDTpv->rollback();
                error_log('Cierre de la familia ' . $familia_id . ' deshecho: ' . $e);
                $resultado = array('error' => $CReorganizar->montarAdvertencia('danger', 'El cierre se ha parado en la familia ' . (int) $familia_id . '. De esa no se ha cerrado nada: vuelve a lanzarlo.', 'OK'));
            }
            $CReorganizar->soltarCierre();
        } else {
            $resultado = array('error' => $CReorganizar->montarAdvertencia('warning', 'Hay otro cierre en marcha. Espera a que termine y vuelve a lanzarlo.', 'OK'));
        }
        ModeloP::usarConexion($anterior);

        echo json_encode($resultado);
        break;
    // Poner al día un cierre ya hecho: ver qué cambia, aplicarlo y descargar los cambios.
    case 'cambiosDelCierre':
    case 'ponerAlDiaCierre':
    case 'descargarCambiosCierre':
        include 'tareas/ponerAlDiaCierre.php';
        echo json_encode($respuesta);
        return $respuesta;
    // Modal para ampliar la configuración del cierre de stock anual
    case 'modalCerrarStock':
        $ClasesParametros = new ClaseParametros('parametros.xml');
        $titulo = $_POST['titulo'];
        $dedonde = $_POST['dedonde'];
        $xml = $ClasesParametros->getNodeInternBySection('configuracion', 'cierre_stock_anual');
        $CReorganizar = new ClaseReorganizar();
        $CAlDia = new ClaseCierreAlDia($CReorganizar, $xml);
        $estaCerrado = count($CReorganizar->albaranesDelCierre()) > 0;
        $ficherosCambios = $CAlDia->ficheros($RutaServidor . $rutatmp . '/');
        include_once 'tareas/modalCerrarStock.php';
        echo json_encode($respuesta);
        return $respuesta;
        break;
    case 'abrirConfiguracionXML':
        $ClasesParametros = new ClaseParametros('parametros.xml');
        $seccion = $_POST['seccion'];
        $dedonde = $_POST['dedonde'];
        $xml = $ClasesParametros->getNodeInternBySection('configuracion', $seccion);
        $vistaUrl = 'tareas/modalConfigXML' . $seccion . '.php';
        include $vistaUrl;
        // $respuesta['html'] se genera dentro del archivo incluido
        echo json_encode($respuesta);
        return $respuesta;
        break;
    case 'buscarFamilias':
        include_once 'tareas/buscarFamilias.php';
        break;
    case 'catalogoFamilias':
        include_once 'tareas/catalogoFamilias.php';
        break;
    case 'guardarConfiguracionXML':
        $seccion = $_POST['seccion'];
        $datos = json_decode($_POST['datos'], true);
        if ($seccion === 'aplicar_relacion') {
            include 'tareas/guardarConfiguracionAplicacion.php';
            echo json_encode($respuesta);
            return $respuesta;
        }
        $ClasesParametros = new ClaseParametros('parametros.xml');
        $xml = $ClasesParametros->getNodeInternBySection('configuracion', $seccion);
        guardarConfiguracionXML($xml, $datos, $seccion);
        $ClasesParametros->save();
        echo json_encode(['guardado' => true]);
        break;
    case 'validarConfiguracionXML':
        $seccion = $_POST['seccion'];
        $ClasesParametros = new ClaseParametros('parametros.xml');
        $xml = $ClasesParametros->getNodeInternBySection('configuracion', $seccion);
        $validacion = validarDatosXML($xml, $seccion);
        echo json_encode($validacion);
        return $validacion;
        break;
    case 'validarDatosFormulario':
        $seccion = $_POST['seccion'];
        $datos = json_decode($_POST['datos'], true);
        $validacion = validarDatosFormulario($datos, $seccion);
        echo json_encode($validacion);
        return $validacion;
        break;

    // Comprobación de existencias: cada orden pide su acción en la vista del listado, y sin
    // ella responde por qué. El vigente va por lotes: empezar, cada lote y componer.
    case 'iniciarComprobacionStockVigente':
    case 'loteComprobacionStockVigente':
    case 'componerComprobacionStockVigente':
    case 'exportarComprobacionStockXML':
    case 'admitirComprobacionStock':
    case 'exportarInformeComprobacionStock':
        $accionesComprobacion = array(
            'iniciarComprobacionStockVigente' => 'ComprobarExistencias',
            'loteComprobacionStockVigente' => 'ComprobarExistencias',
            'componerComprobacionStockVigente' => 'ComprobarExistencias',
            'exportarComprobacionStockXML' => 'ExportarComprobacion',
            'admitirComprobacionStock' => 'AdmitirComprobacion',
            'exportarInformeComprobacionStock' => 'ExportarComprobacion',
        );
        $vistaListado = array('modulo' => 'mod_reorganizacion', 'vista' => 'ListadoReorganizar.php');
        if (!isset($ClasePermisos) || $ClasePermisos->getAccion($accionesComprobacion[$pulsado], $vistaListado) != 1) {
            $motivo = 'No tiene permiso para esta acción de la comprobación de existencias.';
            $respuesta = array('ok' => false, 'motivo' => $motivo, 'html' => htmlAlertaComprobacionStock($motivo));
            echo json_encode($respuesta);
            return $respuesta;
        }
        // Los ficheros de la descarga y de la admisión escriben su propia respuesta y
        // terminan con exit(); los del vigente dejan la suya en $respuesta.
        include 'tareas/' . $pulsado . '.php';
        echo json_encode($respuesta);
        return $respuesta;

    // Aplicar una relación a un periodo, ofrecer sus periodos y sus recetas hermanas, y preparar su
    // albarán de compras. Devuelven la respuesta además de escribirla, como validarDatosFormulario.
    case 'calcularAplicacion':
        include 'tareas/calcularAplicacion.php';
        echo json_encode($respuesta);
        return $respuesta;
    case 'prepararAlbaranAplicacion':
        include 'tareas/prepararAlbaranAplicacion.php';
        echo json_encode($respuesta);
        return $respuesta;
    case 'verAjusteAplicacion':
        include 'tareas/verAjusteAplicacion.php';
        echo json_encode($respuesta);
        return $respuesta;
    case 'ajustarDespieceAplicacion':
        include 'tareas/ajustarDespieceAplicacion.php';
        echo json_encode($respuesta);
        return $respuesta;
    case 'periodosAplicacion':
        include 'tareas/periodosAplicacion.php';
        echo json_encode($respuesta);
        return $respuesta;
    case 'hermanasAplicacion':
        include 'tareas/hermanasAplicacion.php';
        echo json_encode($respuesta);
        return $respuesta;

    // Los que no tienen movimientos en el año: marcar los de la lista y aplicar lo marcado.
    case 'marcarSinMovimientos':
    case 'aplicarSinMovimientos':
        include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseSinMovimientos.php';
        $CSinMovimientos = new ClaseSinMovimientos();
        $busqueda = isset($_POST['busqueda']) ? (string) $_POST['busqueda'] : '';
        if ($ClasePermisos->getAccion('Aplicar', array('modulo' => 'mod_reorganizacion', 'vista' => 'SinMovimientos.php')) != 1) {
            $respuesta = array('error' => $CSinMovimientos->montarAdvertencia('warning', 'No tienes permiso para aplicar: pídeselo al administrador.', 'OK'));
        } elseif ($pulsado === 'aplicarSinMovimientos') {
            include 'tareas/aplicarSinMovimientos.php';
        } else {
            $respuesta = marcarSinMovimientos($busqueda, (array) json_decode($_POST['ids'], true), $_POST['marcar'] == 1);
            if (!$respuesta['ok']) {
                $respuesta['error'] = $CSinMovimientos->montarAdvertencia('warning', $respuesta['motivo'], 'OK');
            }
        }
        echo json_encode($respuesta);
        return $respuesta;

    // La vista de stock: añadirle los movimientos de los dos años anteriores.
    case 'actualizarVistaStock':
        include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseVistaStock.php';
        $CVistaStock = new ClaseVistaStock();
        if ($ClasePermisos->getAccion('ActualizarVistaStock', array('modulo' => 'mod_reorganizacion', 'vista' => 'ListadoReorganizar.php')) != 1) {
            $respuesta = array('ok' => false, 'error' => $CVistaStock->montarAdvertencia('warning', 'No tienes permiso para actualizar la vista de stock: pídeselo al administrador.', 'OK'));
        } else {
            $respuesta = $CVistaStock->actualizar(trim($_POST['anterior']), trim($_POST['antes']));
            if ($respuesta['ok']) {
                $respuesta['html'] = $CVistaStock->montarAdvertencia('success', $respuesta['texto'], 'OK');
            } elseif (isset($respuesta['motivo'])) {
                $respuesta['error'] = $CVistaStock->montarAdvertencia('warning', htmlspecialchars($respuesta['motivo'], ENT_QUOTES), 'OK');
            }
        }
        echo json_encode($respuesta);
        return $respuesta;
}
