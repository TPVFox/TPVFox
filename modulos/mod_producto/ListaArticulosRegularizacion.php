<?php
// @ Objetivo
// La lista de hojas de conteo, como la lista de albaranes de compras: a la izquierda las opciones generales y
// las hojas abiertas; a la derecha las hojas, con su paginado, buscar, filtrar y ordenar. A la izquierda, detrás de las
// opciones, los enlaces a sus tres vistas. Con ?desajustes=1, la derecha enseña los conteos con diferencia, para consultarlos. Con ?ajustes=1, la
// derecha enseña los aplicados abiertos, con su incidencia y su hoja, paginados; ?hoja=N, los de esa hoja; ?id=N, ese
// aplicado, que es el enlace del documento «Aplicado» de su incidencia. Lo que se lee, se lee antes del HTML.
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/funciones.php';
include_once './clases/ClaseHojasConteo.php';
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
$CHojas = new ClaseHojasConteo();
$idAplicadoPedido = 0;
if (isset($_GET['id'])) {
    $idAplicadoPedido = (int) $_GET['id'];
}
$idHojaPedida = 0;
if (isset($_GET['hoja'])) {
    $idHojaPedida = (int) $_GET['hoja'];
}
$verAjustes = (isset($_GET['ajustes']) && $_GET['ajustes'] === '1') || $idAplicadoPedido > 0;
$verDesajustes = !$verAjustes && isset($_GET['desajustes']) && $_GET['desajustes'] === '1';
$vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
$puedeCrearHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Crear', $vistaHoja) == 1;
$puedeContarHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Contar', $vistaHoja) == 1;
$puedeAnularHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Anular', $vistaHoja) == 1;
// Anular un aplicado es la acción Anular de las hojas, la misma que anular una hoja
$puedeDocumentarAplicado = isset($ClasePermisos) && $ClasePermisos->getAccion('Documentar', $vistaHoja) == 1;
$puedeConfigurar = isset($ClasePermisos) && $ClasePermisos->getAccion('Configurar', array('modulo' => 'mod_producto', 'vista' => 'ListaArticulosRegularizacion.php')) == 1;
$seleccionados = 0;
if (isset($_SESSION['productos_seleccionados'])) {
    $seleccionados = count($_SESSION['productos_seleccionados']);
}
// Las hojas abiertas: las que están en creación o en conteo, para seguir con ellas.
$hojasAbiertas = $CHojas->hojasAbiertas();
// Si la base no deja leer las hojas, los desajustes o los aplicados, se enseña el aviso y la lista sale vacía.
$avisoLectura = '';
if (isset($hojasAbiertas['error'])) {
    $avisoLectura = $hojasAbiertas['error'];
    $hojasAbiertas = array();
}

if ($verAjustes) {
    // ===========    Paginacion y buscar por producto, como en los listados  ====================== //
    $NPaginado = new PluginClasePaginacion(__FILE__);
    $parametrosAplicados = array('ajustes' => '1');
    if ($idHojaPedida > 0) {
        $parametrosAplicados['hoja'] = $idHojaPedida;
    }
    $NPaginado->AnahadirLinkBase(http_build_query($parametrosAplicados) . '&');
    $NPaginado->SetCamposControler(array('arts.articulo_name'));
    $filtro = $NPaginado->GetFiltroWhere('OR');
    $filtroParams = $NPaginado->GetFiltroParams();
    // Los de la página se ponen al día antes de leerla. Si la página pedida ya no existe, es la última que haya
    $porPagina = $NPaginado->GetLimite();
    $alDia = $CHojas->ponerAlDiaLista($filtro, $filtroParams, $NPaginado->GetPagActual(), $porPagina, $idHojaPedida, $idAplicadoPedido, $Usuario['id']);
    $NPaginado->PagActual = $alDia['pagina'];
    $NPaginado->desde = ($alDia['pagina'] - 1) * $porPagina;
    if (isset($alDia['error'])) {
        $avisoLectura = $alDia['error'];
    }
    // Los que se han anulado al entrar. Del aplicado pedido por su número ya lo dice su propio aviso
    $avisoAnulados = '';
    if ($idAplicadoPedido === 0 && count($alDia['anulados']) > 0) {
        $nombres = array();
        foreach ($alDia['anulados'] as $anulado) {
            $nombre = htmlspecialchars((string) $anulado['articulo_name']);
            if ($anulado['numIncidencia'] !== null) {
                $numero = (int) $anulado['numIncidencia'];
                $nombre .= ' (<a href="../mod_incidencias/incidencia.php?id=' . $numero . '">incidencia nº ' . $numero . '</a>)';
            }
            $nombres[] = $nombre;
        }
        $textoAnulados = 'Ya no tiene diferencia y se ha anulado: ';
        if (count($nombres) > 1) {
            $textoAnulados = 'Ya no tienen diferencia y se han anulado: ';
        }
        $avisoAnulados = $CHojas->montarAdvertencia('info', $textoAnulados . implode(', ', $nombres) . '.', 'OK');
    }
    $CantidadRegistros = $CHojas->contarAplicadosDeLaLista($filtro, $filtroParams, $idHojaPedida, $idAplicadoPedido);
    if (isset($CantidadRegistros['error'])) {
        $avisoLectura = $CantidadRegistros['error'];
        $CantidadRegistros = 0;
    }
    $NPaginado->SetCantidadRegistros($CantidadRegistros);
    $htmlPG = $NPaginado->htmlPaginado();
    // El formulario de buscar lleva la vista y la hoja: un GET no manda los parámetros de su action
    $ocultosAplicados = '';
    foreach ($parametrosAplicados as $nombre => $valor) {
        $ocultosAplicados .= '<input type="hidden" name="' . $nombre . '" value="' . htmlspecialchars((string) $valor) . '">';
    }
    $htmlBuscar = str_replace('<input type="submit"', $ocultosAplicados . '<input type="submit"', $NPaginado->htmlBuscar());
    $Productos = $CHojas->aplicadosDeLaLista($filtro, $filtroParams, $NPaginado->GetLimitConsulta(), $idHojaPedida, $idAplicadoPedido);
    if (isset($Productos['error'])) {
        $avisoLectura = $Productos['error'];
        $Productos = array();
    }
    // Las causas para documentar los aplicados
    $causasDocumentar = $CHojas->causasParaDocumentar();
    if (isset($causasDocumentar['error'])) {
        $avisoLectura = $causasDocumentar['error'];
        $causasDocumentar = array();
    }
    // Los «qué pasó» predefinidos para documentar
    $quePasoDocumentar = array();
    if ($puedeDocumentarAplicado) {
        $configuracionDocumentar = $CHojas->configuracionConteo();
        $quePasoDocumentar = $configuracionDocumentar['que_paso'];
    }
    // El enlace de un aplicado que ya no está abierto: se dice qué pasó con él. El albarán y qué pasó quedan en su
    // incidencia: se enlaza, si la tiene
    $avisoAplicadoPedido = '';
    if ($idAplicadoPedido > 0 && count($Productos) === 1 && $Productos[0]['estado'] !== K_STOCKREGULARIZACION_ESTADO_ACTIVO) {
        $cerrado = $Productos[0];
        $Productos = array();
        $estadoCerrado = mb_strtolower((string) $cerrado['estado']);
        $enlaceIncidencia = '';
        if ($cerrado['numIncidencia'] !== null) {
            $enlaceIncidencia = ' <a href="../mod_incidencias/incidencia.php?id=' . (int) $cerrado['numIncidencia'] . '">Ver su incidencia nº ' . (int) $cerrado['numIncidencia'] . '</a> ·';
        }
        $avisoAplicadoPedido = $CHojas->montarAdvertencia('info', 'Este aplicado ya está ' . htmlspecialchars($estadoCerrado) . '.' . $enlaceIncidencia
            . ' <a href="ListaArticulosRegularizacion.php?ajustes=1">Ver los aplicados abiertos</a>', 'OK');
    } elseif ($avisoLectura === '' && $idAplicadoPedido > 0 && count($Productos) === 0) {
        $avisoAplicadoPedido = $CHojas->montarAdvertencia('info', 'No existe ese aplicado. <a href="ListaArticulosRegularizacion.php?ajustes=1">Ver los aplicados abiertos</a>', 'OK');
    }
    $configuracionConteo = $CHojas->configuracionParaPantalla();
    $seEdita = !isset($configuracionConteo['error']) && $configuracionConteo['max_ediciones_conteo'] > 0;
    // De cada aplicado, el albarán temporal sin guardar que lo documenta: se dice cuál y se enlaza; no se marca ni se
    // anula, lo que documenta es guardar ese albarán. Si no se puede leer, el aviso en su fila, y no se marca ni se anula
    foreach ($Productos as $i => $producto) {
        // El motivo del aplicado; sin él, es un ajuste antiguo
        $Productos[$i]['motivo'] = 'Ajuste antiguo';
        if (isset($producto['origen']) && (string) $producto['origen'] !== '') {
            $Productos[$i]['motivo'] = (string) $producto['origen'];
        }
        if ($producto['horaConteo'] !== null) {
            $Productos[$i]['horaConteo'] = date('d/m/Y', strtotime($producto['horaConteo'])) . ' a las ' . date('H:i', strtotime($producto['horaConteo']));
        }
        $enTemporal = $CHojas->temporalDelAplicado($producto['id']);
        $Productos[$i]['avisoTemporal'] = '';
        if (isset($enTemporal['error'])) {
            $Productos[$i]['avisoTemporal'] = $enTemporal['error'];
        }
        $Productos[$i]['enTemporal'] = $enTemporal;
        $Productos[$i]['queda'] = (float) $producto['stockModif'] - (float) $producto['anulado'];
        $Productos[$i]['abierto'] = $enTemporal === null && $producto['estado'] === K_STOCKREGULARIZACION_ESTADO_ACTIVO;
    }
    // =================================================== //
} elseif ($verDesajustes) {
    // ===========    Paginacion, buscar, filtrar y ordenar, como en los listados  ====================== //
    $NPaginado = new PluginClasePaginacion(__FILE__);
    $NPaginado->AnahadirLinkBase('desajustes=1&');
    $NPaginado->SetCamposControler(array('d.articulo_name', 'd.idArticulo'));
    // Solo se ordena por la fecha, el ID o el nombre.
    $ordenPedido = '';
    if (isset($_GET['orden'])) {
        $partesOrden = explode(':', $_GET['orden']);
        $ordenPedido = $partesOrden[0];
    }
    if (in_array($ordenPedido, array('d.fecha', 'd.idArticulo', 'd.articulo_name'), true)) {
        $NPaginado->SetOrderByConsulta($_GET['orden']);
    } else {
        // Por defecto, el más reciente primero.
        $NPaginado->SetDireccionOrd('DESC');
        $NPaginado->SetOrderConsulta('d.fecha');
    }
    $NPaginado->SetCampoFiltro('d.estado');
    $filtro = $NPaginado->GetFiltroWhere('OR');
    $filtroParams = $NPaginado->GetFiltroParams();
    $CantidadRegistros = $CHojas->contarDesajustes($Tienda['idTienda'], $filtro, $filtroParams);
    if (isset($CantidadRegistros['error'])) {
        $avisoLectura = $CantidadRegistros['error'];
        $CantidadRegistros = 0;
    }
    $NPaginado->SetCantidadRegistros($CantidadRegistros);
    $htmlPG = $NPaginado->htmlPaginado();
    // Los formularios de buscar y filtrar llevan la vista: un GET no manda los parámetros de su action
    $ocultoDesajustes = '<input type="hidden" name="desajustes" value="1">';
    $htmlBuscar = str_replace('<input type="submit"', $ocultoDesajustes . '<input type="submit"', $NPaginado->htmlBuscar());
    $estadosDesajuste = array(ClaseHojasConteo::DESAJUSTE_APLICADO, ClaseHojasConteo::DESAJUSTE_DOCUMENTADO, ClaseHojasConteo::DESAJUSTE_SIN_APLICAR);
    $htmlFiltrar = str_replace('<select name="filtro"', $ocultoDesajustes . '<select name="filtro"', $NPaginado->htmlFiltrar($estadosDesajuste, 'Filtrar por estado'));
    $htmlOrdenarId = $NPaginado->htmlOrdenar('d.idArticulo');
    $htmlOrdenarNombre = $NPaginado->htmlOrdenar('d.articulo_name');
    $htmlOrdenarFecha = $NPaginado->htmlOrdenar('d.fecha');
    $desajustes = $CHojas->desajustes($Tienda['idTienda'], $filtro, $filtroParams, $NPaginado->GetLimitConsulta());
    if (isset($desajustes['error'])) {
        $avisoLectura = $desajustes['error'];
        $desajustes = array();
    }
    // =================================================== //
} else {
    // ===========    Paginacion, buscar, filtrar y ordenar, como en los listados  ====================== //
    $NPaginado = new PluginClasePaginacion(__FILE__);
    $NPaginado->SetCamposControler(array('t.id', 't.tipoConteo', 't.motivo'));
    // Solo se ordena por el número o por la fecha.
    $ordenPedido = '';
    if (isset($_GET['orden'])) {
        $partesOrden = explode(':', $_GET['orden']);
        $ordenPedido = $partesOrden[0];
    }
    if (in_array($ordenPedido, array('t.id', 't.Fecha'), true)) {
        $NPaginado->SetOrderByConsulta($_GET['orden']);
    } else {
        // Por defecto, la más reciente primero.
        $NPaginado->SetDireccionOrd('DESC');
        $NPaginado->SetOrderConsulta('t.id');
    }
    $NPaginado->SetCampoFiltro('t.estado');
    $filtro = $NPaginado->GetFiltroWhere('OR');
    $filtroParams = $NPaginado->GetFiltroParams();
    $CantidadRegistros = $CHojas->contarHojas($filtro, $filtroParams);
    if (isset($CantidadRegistros['error'])) {
        $avisoLectura = $CantidadRegistros['error'];
        $CantidadRegistros = 0;
    }
    $NPaginado->SetCantidadRegistros($CantidadRegistros);
    $htmlPG = $NPaginado->htmlPaginado();
    $htmlBuscar = $NPaginado->htmlBuscar();
    $estadosHojas = array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO, ClaseHojasConteo::HOJA_CONTADA, ClaseHojasConteo::HOJA_ANULADA);
    $htmlFiltrar = $NPaginado->htmlFiltrar($estadosHojas, 'Filtrar por estado');
    $htmlOrdenarNumero = $NPaginado->htmlOrdenar('t.id');
    $htmlOrdenarFecha = $NPaginado->htmlOrdenar('t.Fecha');
    $hojas = $CHojas->hojas($filtro, $filtroParams, $NPaginado->GetLimitConsulta());
    if (isset($hojas['error'])) {
        $avisoLectura = $hojas['error'];
        $hojas = array();
    }
    // Los días y productos del reconteo, de la configuración: la ventana sale con ellos
    $configuracionReconteo = array();
    if ($puedeCrearHoja) {
        $configuracionReconteo = $CHojas->configuracionConteo();
    }
    // =================================================== //
}
?>
<!DOCTYPE html>
<html>

<head>
    <?php include $URLCom . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo $HostNombre; ?>/modulos/mod_producto/css/mod_producto.css?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/css/mod_producto.css'); ?>">
    <script>
        // Declaramos variables globales
        var checkID = [];
    </script>
    <!-- Cargamos fuciones de modulo. -->
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/funciones.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/js/AccionesDirectas.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/js/AccionesDirectas.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js?v=<?php echo filemtime($URLCom . '/controllers/global.js'); ?>"></script>
</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    ?>
    <div class="container">
        <div class="col-md-12 text-center">
            <h2> Hojas de conteo </h2>
        </div>
        <div class="col-sm-3">
            <?php
            // Las opciones que obran sobre una hoja marcada, solo donde se marcan hojas: no en las otras vistas
            if (!$verAjustes && !$verDesajustes) {
                echo '<h4> Opciones generales</h4>';
                if ($puedeCrearHoja) {
                    echo '<button class="btn btn-default" onclick="nuevaHojaConteo()" accesskey="A">Añadir (Alt+A)</button>';
                }
                echo '<button class="btn btn-default" onclick="verHojaConteoMarcada(' . "'ver'" . ')">Ver</button>';
                if ($puedeCrearHoja || $puedeContarHoja) {
                    echo '<button class="btn btn-default" onclick="verHojaConteoMarcada(' . "'editar'" . ')">Modificar</button>';
                }
                if ($puedeAnularHoja) {
                    echo '<button class="btn btn-default" onclick="anularHojasConteoMarcadas()">Anular</button>';
                }
                // Reconteo: sin hojas marcadas, las diferencias de los últimos días; con hojas, sus
                // diferencias o las hojas enteras. La ventana sale con los días y productos de la configuración
                if ($puedeCrearHoja) {
                    echo '<script>var reconteoHojaConteo = {dias: ' . (int) $configuracionReconteo['reconteo_dias']
                        . ', productos: ' . (int) $configuracionReconteo['reconteo_productos'] . '};</script>';
                    echo '<button class="btn btn-default" onclick="reconteoHojasConteo()">Reconteo</button>';
                }
                if ($puedeCrearHoja && $seleccionados > 0) {
                    echo '<button class="btn btn-default" onclick="crearHojaConteo()">Crear con los ' . (int) $seleccionados . ' seleccionados</button>';
                }
            }
            ?>
            <h4> Navegación</h4>
            <ul class="nav nav-pills nav-stacked">
                <li><a href="ListaArticulosRegularizacion.php">Hojas de conteo</a></li>
                <li><a href="ListaArticulosRegularizacion.php?desajustes=1">Desajustes</a></li>
                <li><a href="ListaArticulosRegularizacion.php?ajustes=1">Aplicados abiertos</a></li>
            </ul>
            <?php if ($puedeConfigurar) { ?>
                <br>
                <ul class="nav nav-pills nav-stacked">
                    <li><a href="ConfiguracionConteo.php">Configuración</a></li>
                </ul>
            <?php } ?>
            <div class="col-md-12">
                <h4 class="text-center"> Hojas abiertas</h4>
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Nº</th>
                            <th>Tipo</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($hojasAbiertas as $abierta) {
                            // Para seguir con ella: se abre para editar, y la hoja decide ver o editar con el permiso
                            $url = 'hojaConteo.php?id=' . (int) $abierta['id'] . '&accion=editar';
                            $tdl = '<td class="opcionSinEnlace" onclick="redireccionA(' . "'" . $url . "'" . ')">';
                        ?>
                            <tr class="hojaAbierta">
                                <?php
                                echo $tdl . (int) $abierta['id'] . '</td>'
                                    . $tdl . htmlspecialchars((string) $abierta['tipoConteo']) . '</td>'
                                    . $tdl . htmlspecialchars((string) $abierta['estado']) . '</td>';
                                ?>
                                <td><a href="<?php echo htmlspecialchars($url); ?>" title="Abrir la hoja"><span class="glyphicon glyphicon-pencil"></span></a></td>
                            </tr>
                        <?php
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-md-9">
            <?php echo $avisoLectura; ?>
            <div id="avisoHojaConteo"></div>
            <?php if ($verAjustes) { ?>
                <!-- LOS APLICADOS ABIERTOS: las regularizaciones activas sin hoja —los conteos aplicados y los ajustes
                     antiguos— que corrigieron el stock y falta resolver, con su incidencia y la hoja de su conteo -->
                <h3><?php echo $idHojaPedida > 0 ? 'Aplicados de la hoja nº ' . $idHojaPedida : ' Aplicados abiertos '; ?></h3>
                <?php if ($idHojaPedida > 0) { ?>
                    <p><a href="ListaArticulosRegularizacion.php?ajustes=1">Ver todos los aplicados abiertos</a></p>
                <?php } ?>
                <?php echo $avisoAplicadoPedido; ?>
                <?php echo $avisoAnulados; ?>
                <div>
                    <?php if ($puedeDocumentarAplicado) { ?>
                        <!-- Documentar los marcados: el albarán Especial de la causa, con la fecha del conteo -->
                        <p>Marca los aplicados en la tabla y documenta aquí.</p>
                        <div class="form-inline formDocumentarAplicados">
                            <?php if (count($quePasoDocumentar) > 0) { ?>
                                <div class="form-group">
                                    <label for="quePasoDocumentar">Qué pasó</label>
                                    <select id="quePasoDocumentar" class="form-control" onchange="elegirQuePaso()">
                                        <?php foreach ($quePasoDocumentar as $opcion) { ?>
                                            <option value="<?php echo (int) $opcion['id']; ?>" data-causa="<?php echo htmlspecialchars($opcion['causa']); ?>"><?php echo htmlspecialchars($opcion['texto']); ?></option>
                                        <?php } ?>
                                        <option value="0" data-causa="">Otro (escribe qué pasó)</option>
                                    </select>
                                </div>
                            <?php } ?>
                            <div class="form-group">
                                <label for="causaDocumentar">Causa</label>
                                <select id="causaDocumentar" class="form-control">
                                    <?php foreach ($causasDocumentar as $causa) { ?>
                                        <option value="<?php echo htmlspecialchars($causa['valor']); ?>"><?php echo htmlspecialchars($causa['texto']); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="textoDocumentar"><?php echo count($quePasoDocumentar) > 0 ? 'Comentario' : 'Qué pasó'; ?></label>
                                <input type="text" id="textoDocumentar" class="form-control" size="40" placeholder="<?php echo count($quePasoDocumentar) > 0 ? 'Obligatorio con «Otro»' : 'Escribe qué pasó'; ?>">
                            </div>
                            <button type="button" class="btn btn-primary botonDocumentarAplicados" onclick="documentarAplicados()">Documentar los marcados</button>
                            <?php if (count($quePasoDocumentar) > 0) { ?>
                                <script>$(document).ready(function () { elegirQuePaso(); });</script>
                            <?php } ?>
                        </div>
                    <?php } ?>
                    <?php if ($idAplicadoPedido === 0) { ?>
                        <p>-Aplicados encontrados: <?php echo (int) $CantidadRegistros; ?></p>
                        <?php echo $htmlPG; ?>
                        <?php echo $htmlBuscar; ?>
                    <?php } ?>
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th></th>
                                <th>ID</th>
                                <th></th>
                                <th>PRODUCTO</th>
                                <th>Fecha reg</th>
                                <th>Stock inicial</th>
                                <th>Modificacion</th>
                                <th>stock final</th>
                                <th>Incidencia</th>
                                <th>Hoja</th>
                                <th>Estado</th>
                                <th>Motivo</th>
                                <th>Días</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <?php
                        foreach ($Productos as $producto) {
                            $enTemporal = $producto['enTemporal'];
                            $avisoTemporal = $producto['avisoTemporal'];
                            $abierto = $producto['abierto'];
                        ?>
                            <tr>
                                <td><?php if ($puedeDocumentarAplicado && $abierto) { ?>
                                    <input type="checkbox" class="check_aplicado" value="<?php echo (int) $producto['id']; ?>">
                                    <input type="hidden" id="quedaAplicado<?php echo (int) $producto['id']; ?>" value="<?php echo $producto['queda']; ?>">
                                <?php } ?></td>
                                <td><?php echo (int) $producto['idArticulo']; ?></td>
                                <td><a class="glyphicon glyphicon-list-alt" title="Ver el mayor" target="_blank" href="DetalleMayor.php?idArticulo=<?php echo (int) $producto['idArticulo']; ?>"></a></td>
                                <td><?php echo htmlspecialchars((string) $producto['articulo_name']); ?></td>
                                <td><?php echo htmlspecialchars((string) $producto['fechaRegularizacion']); ?></td>
                                <td><?php echo number_format($producto['stockActual'], 2); ?></td>
                                <td><?php echo number_format($producto['stockModif'], 2); ?></td>
                                <td><?php echo number_format($producto['stockFinal'], 2); ?></td>
                                <td><?php if ($producto['numIncidencia'] !== null) { ?>
                                        <a href="../mod_incidencias/incidencia.php?id=<?php echo (int) $producto['numIncidencia']; ?>">nº <?php echo (int) $producto['numIncidencia']; ?></a>
                                        <br><?php echo (string) $producto['responsable'] === '' ? 'Sin asignar' : htmlspecialchars((string) $producto['responsable']); ?>
                                        <br><?php echo htmlspecialchars((string) $producto['estadoIncidencia']); ?>
                                    <?php } else { ?>
                                        —
                                    <?php } ?></td>
                                <td><?php if ($producto['idHoja'] !== null) { ?>
                                        <a href="hojaConteo.php?id=<?php echo (int) $producto['idHoja']; ?>">nº <?php echo (int) $producto['idHoja']; ?></a>
                                        <br><?php echo htmlspecialchars((string) $producto['tipoHoja']); ?>
                                        <?php echo $producto['estadoHoja'] === ClaseHojasConteo::HOJA_ANULADA ? '<br>(anulada)' : ''; ?>
                                    <?php } else { ?>
                                        Ajuste antiguo
                                    <?php } ?></td>
                                <td><?php echo htmlspecialchars((string) $producto['estado']); ?>
                                    <?php if ($avisoTemporal !== '') { ?>
                                        <?php echo $avisoTemporal; ?>
                                    <?php } elseif ($enTemporal !== null) { ?>
                                        <br>En el albarán temporal nº <a href="<?php echo htmlspecialchars($enTemporal['enlace']); ?>"><?php echo (int) $enTemporal['id']; ?></a> de <?php echo htmlspecialchars($enTemporal['tipo']); ?>, sin guardar
                                    <?php } ?></td>
                                <td><?php echo htmlspecialchars($producto['motivo']); ?></td>
                                <td><?php echo (int) $producto['dias']; ?></td>
                                <td><?php if ($puedeAnularHoja && $abierto) { ?>
                                        <?php if ($seEdita && $producto['idConteo'] !== null) { ?>
                                            <button type="button" class="btn btn-sm btn-default"
                                                onclick="editarAplicado(<?php echo (int) $producto['id']; ?>, <?php echo (float) $producto['contado']; ?>, '<?php echo $producto['horaConteo']; ?>')">Editar</button>
                                        <?php } ?>
                                        <button type="button" class="btn btn-sm btn-warning" onclick="anularAplicado(<?php echo (int) $producto['id']; ?>)">Eliminar</button>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php
                        }
                        ?>
                    </table>
                </div>
            <?php } elseif ($verDesajustes) { ?>
                <!-- LOS DESAJUSTES: los conteos con diferencia de todos los productos, aplicados o no. Solo se consultan:
                     se aplican desde su hoja -->
                <h3> Desajustes </h3>
                <p>-Desajustes encontrados: <?php echo (int) $CantidadRegistros; ?></p>
                <?php echo $htmlPG; ?>
                <div class="row">
                    <div class="col-md-6">
                        <?php echo $htmlBuscar; ?>
                    </div>
                    <div class="col-md-6 text-right">
                        <?php echo $htmlFiltrar; ?>
                    </div>
                </div>
                <table class="table table-bordered table-hover">
                    <thead>
                        <tr>
                            <th>ID <?php echo $htmlOrdenarId; ?></th>
                            <th></th>
                            <th>PRODUCTO <?php echo $htmlOrdenarNombre; ?></th>
                            <th>FECHA <?php echo $htmlOrdenarFecha; ?></th>
                            <th>STOCK</th>
                            <th>CONTADO</th>
                            <th>DIFERENCIA</th>
                            <th>ESTADO</th>
                            <th>HOJA</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($desajustes as $desajuste) { ?>
                            <tr>
                                <td><?php echo (int) $desajuste['idArticulo']; ?></td>
                                <td><a class="glyphicon glyphicon-list-alt" title="Ver el mayor" target="_blank" href="DetalleMayor.php?idArticulo=<?php echo (int) $desajuste['idArticulo']; ?>"></a></td>
                                <td><?php echo htmlspecialchars((string) $desajuste['articulo_name']); ?></td>
                                <td><?php echo htmlspecialchars((string) $desajuste['fecha']); ?></td>
                                <td><?php echo cantidadHojaConteo($desajuste['stockActual']); ?></td>
                                <td><?php echo cantidadHojaConteo($desajuste['stockFinal']); ?></td>
                                <td><?php echo textoDiferenciaHojaConteo($desajuste['diferencia']); ?></td>
                                <td><?php echo htmlspecialchars($desajuste['estado']); ?></td>
                                <td><a href="hojaConteo.php?id=<?php echo (int) $desajuste['idHoja']; ?>">nº <?php echo (int) $desajuste['idHoja']; ?></a></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } else { ?>
                <p>
                    -Hojas encontradas filtradas:
                    <?php echo (int) $CantidadRegistros; ?>
                </p>
                <?php echo $htmlPG; ?>
                <div class="row">
                    <div class="col-md-6">
                        <?php echo $htmlBuscar; ?>
                    </div>
                    <div class="col-md-6 text-right">
                        <?php echo $htmlFiltrar; ?>
                    </div>
                </div>
                <div>
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th></th>
                                <th></th>
                                <th></th>
                                <th>Nº <?php echo $htmlOrdenarNumero; ?></th>
                                <th>FECHA <?php echo $htmlOrdenarFecha; ?></th>
                                <th>TIPO</th>
                                <th>PEDIDO</th>
                                <th>MOTIVO</th>
                                <th>PRODUCTOS</th>
                                <th>CONTADOS</th>
                                <th>INICIO DEL CONTEO</th>
                                <th>FIN DEL CONTEO</th>
                                <th>ESTADO</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $checkUser = 0;
                            foreach ($hojas as $hoja) {
                                $checkUser++;
                                // Se edita en creación con Crear, y en conteo con Contar.
                                $editable = ($hoja['estado'] === ClaseHojasConteo::HOJA_EN_CREACION && $puedeCrearHoja)
                                    || ($hoja['estado'] === ClaseHojasConteo::HOJA_EN_CONTEO && $puedeContarHoja);
                            ?>
                                <tr>
                                    <td class="rowUsuario">
                                        <?php
                                        $check_name = 'checkUsu' . $checkUser;
                                        echo '<input type="checkbox" id="' . $check_name . '" name="' . $check_name . '" value="' . (int) $hoja['id'] . '" class="check_hoja">';
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        if ($editable) {
                                            echo '<a title="Editar hoja" class="glyphicon glyphicon-pencil" href="./hojaConteo.php?id=' . (int) $hoja['id'] . '&accion=editar"></a>';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        echo '<a title="Ver hoja" class="glyphicon glyphicon-eye-open" href="./hojaConteo.php?id=' . (int) $hoja['id'] . '&accion=ver"></a>';
                                        ?>
                                    </td>
                                    <td><?php echo (int) $hoja['id']; ?></td>
                                    <td><?php echo htmlspecialchars((string) $hoja['Fecha']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $hoja['tipoConteo']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $hoja['pedido']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $hoja['motivo']); ?></td>
                                    <td><?php echo (int) $hoja['productos']; ?></td>
                                    <td><?php echo (int) $hoja['contados']; ?></td>
                                    <td><?php echo htmlspecialchars((string) $hoja['fechaInicio']); ?></td>
                                    <?php // La hora de fin solo se enseña cuando la hoja ya se dio por terminada: antes puede estar guardada pero la hoja sigue abierta ?>
                                    <td><?php echo in_array($hoja['estado'], array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO), true) ? '' : htmlspecialchars((string) $hoja['fechaFinal']); ?></td>
                                    <?php
                                    echo '<td>' . htmlspecialchars((string) $hoja['estado']);
                                    if ((int) $hoja['productos'] > 0) {
                                        echo ' <a title="Imprimir hoja" class="glyphicon glyphicon-print opcionSinEnlace"'
                                            . " onclick=\"imprimirHojaConteo('ciega', '" . htmlspecialchars((string) $hoja['idsArticulos']) . "', 'Hoja de conteo nº " . (int) $hoja['id'] . "', " . (int) $hoja['id'] . ', '
                                            . ($hoja['estado'] === ClaseHojasConteo::HOJA_EN_CREACION ? 'true' : 'false') . ', '
                                            . ($hoja['estado'] === ClaseHojasConteo::HOJA_EN_CONTEO && $puedeContarHoja ? 'true' : 'false') . ")\"></a>";
                                    }
                                    echo '</td>';
                                    ?>
                                </tr>
                            <?php
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>
    <?php // Incluimos paginas modales, y los avisos y las ventanas de las hojas ?>
    <script src="<?php echo $HostNombre; ?>/plugins/modal/func_modal.js?v=<?php echo filemtime($URLCom . '/plugins/modal/func_modal.js'); ?>"></script>
    <?php
    include $URLCom . '/plugins/modal/ventanaModal.php';
    include $URLCom . '/modulos/mod_producto/template/view_avisosHojaConteo.php';
    ?>
</body>

</html>
