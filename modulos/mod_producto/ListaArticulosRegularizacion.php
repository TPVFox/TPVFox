<?php
// @ Objetivo
// La lista de hojas de conteo, como la lista de albaranes de compras: a la izquierda las opciones generales y
// las hojas abiertas; a la derecha las hojas, con su paginado, buscar, filtrar y ordenar. Con ?ajustes=1, la
// derecha enseña los ajustes antiguos —las regularizaciones hechas desde la ficha del producto—.
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/funciones.php';
include_once './clases/ClaseHojasConteo.php';
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
$CHojas = new ClaseHojasConteo();
$verAjustes = isset($_GET['ajustes']) && $_GET['ajustes'] === '1';
$vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
$puedeCrearHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Crear', $vistaHoja) == 1;
$puedeContarHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Contar', $vistaHoja) == 1;
$puedeAnularHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Anular', $vistaHoja) == 1;
$puedeAnularAplicado = isset($ClasePermisos) && $ClasePermisos->getAccion('Anular', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) == 1;
$puedeDocumentarAplicado = isset($ClasePermisos) && $ClasePermisos->getAccion('Documentar', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) == 1;
$puedeBorrarAjuste = isset($ClasePermisos) && $ClasePermisos->getAccion('Borrar', array('modulo' => 'mod_producto', 'vista' => 'ListaArticulosRegularizacion.php')) == 1;
$puedeConfigurar = isset($ClasePermisos) && $ClasePermisos->getAccion('Configurar', array('modulo' => 'mod_producto', 'vista' => 'ListaArticulosRegularizacion.php')) == 1;
$seleccionados = isset($_SESSION['productos_seleccionados']) ? count($_SESSION['productos_seleccionados']) : 0;
// Las hojas abiertas: las que están en creación o en conteo, para seguir con ellas.
$hojasAbiertas = $CHojas->hojas('WHERE t.estado IN (?, ?)', array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO));

if ($verAjustes) {
    include './clases/ClaseRegularizaciones.php';
    $alArticulo = new alArticulosRegularizacion();
    $Productos = $alArticulo->leerTodos(['regu.estado="' . K_STOCKREGULARIZACION_ESTADO_ACTIVO . '"'], ['regu.*', 'arts.articulo_name', 'TIMESTAMPDIFF(DAY, regu.fechaRegularizacion, NOW()) AS dias']);
} else {
    // ===========    Paginacion, buscar, filtrar y ordenar, como en los listados  ====================== //
    $NPaginado = new PluginClasePaginacion(__FILE__);
    $NPaginado->SetCamposControler(array('t.id', 't.tipoConteo', 't.motivo'));
    // Solo se ordena por el número o por la fecha.
    $ordenPedido = isset($_GET['orden']) ? explode(':', $_GET['orden'])[0] : '';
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
    $NPaginado->SetCantidadRegistros($CantidadRegistros);
    $htmlPG = $NPaginado->htmlPaginado();
    $htmlBuscar = $NPaginado->htmlBuscar();
    $estadosHojas = array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO, ClaseHojasConteo::HOJA_CONTADA, ClaseHojasConteo::HOJA_ANULADA);
    $htmlFiltrar = $NPaginado->htmlFiltrar($estadosHojas, 'Filtrar por estado');
    $htmlOrdenarNumero = $NPaginado->htmlOrdenar('t.id');
    $htmlOrdenarFecha = $NPaginado->htmlOrdenar('t.Fecha');
    $hojas = $CHojas->hojas($filtro, $filtroParams, $NPaginado->GetLimitConsulta());
    // =================================================== //
}
?>
<!DOCTYPE html>
<html>

<head>
    <?php include './../../head.php'; ?>
    <script>
        // Declaramos variables globales
        var checkID = [];
    </script>
    <!-- Cargamos fuciones de modulo. -->
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/funciones.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/js/AccionesDirectas.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/js/AccionesDirectas.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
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
            <h4> Opciones generales</h4>
            <?php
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
            if ($puedeCrearHoja && $seleccionados > 0) {
                echo '<button class="btn btn-default" onclick="crearHojaConteo()">Crear con los ' . (int) $seleccionados . ' seleccionados</button>';
            }
            if ($verAjustes) {
                echo '<a class="btn btn-default" href="ListaArticulosRegularizacion.php">Hojas de conteo</a>';
            } else {
                echo '<a class="btn btn-default" href="ListaArticulosRegularizacion.php?ajustes=1">Aplicados abiertos</a>';
            }
            if ($puedeConfigurar) {
                echo '<a class="btn btn-default" href="ConfiguracionConteo.php">Configuración</a>';
            }
            ?>
            <div class="col-md-12">
                <h4 class="text-center"> Hojas abiertas</h4>
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Nº</th>
                            <th>Tipo</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        foreach ($hojasAbiertas as $abierta) {
                            $url = 'hojaConteo.php?id=' . (int) $abierta['id'] . '&accion=editar';
                            $tdl = '<td style="cursor:pointer" onclick="redireccionA(' . "'" . $url . "'" . ')">';
                        ?>
                            <tr class="hojaAbierta">
                                <?php
                                echo $tdl . (int) $abierta['id'] . '</td>'
                                    . $tdl . htmlspecialchars((string) $abierta['tipoConteo']) . '</td>'
                                    . $tdl . htmlspecialchars((string) $abierta['estado']) . '</td>';
                                if ($puedeAnularHoja) {
                                ?>
                                    <td>
                                        <a title="Anular la hoja" onclick="anularHojaConteo(<?php echo (int) $abierta['id']; ?>)">
                                            <span class="glyphicon glyphicon-trash"></span>
                                        </a>
                                    </td>
                                <?php
                                }
                                ?>
                            </tr>
                        <?php
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-md-9">
            <div id="avisoHojaConteo"></div>
            <?php if ($verAjustes) { ?>
                <!-- LOS APLICADOS ABIERTOS: las regularizaciones activas sin hoja —los ajustes de la ficha y los conteos
                     aplicados— que corrigieron el stock y falta resolver -->
                <h3> Aplicados abiertos </h3>
                <div>
                    <form action="ordenar">
                    </form>
                    <?php if ($puedeDocumentarAplicado) { ?>
                        <!-- Documentar los marcados: el albarán Especial de la causa, con la fecha del conteo -->
                        <div class="form-inline" style="margin-bottom:8px">
                            <?php $quePasoDocumentar = (new ClaseHojasConteo())->configuracionConteo()['que_paso']; ?>
                            <?php if (count($quePasoDocumentar) > 0) { ?>
                                <select id="quePasoDocumentar" class="form-control" title="Qué pasó" onchange="elegirQuePaso()">
                                    <?php foreach ($quePasoDocumentar as $opcion) { ?>
                                        <option value="<?php echo (int) $opcion['id']; ?>" data-causa="<?php echo htmlspecialchars($opcion['causa']); ?>"><?php echo htmlspecialchars($opcion['texto']); ?></option>
                                    <?php } ?>
                                    <option value="0" data-causa="">Otro (escribe qué pasó)</option>
                                </select>
                            <?php } ?>
                            <select id="causaDocumentar" class="form-control" title="Causa">
                                <?php foreach ((new ClaseHojasConteo())->causasParaDocumentar() as $causa) { ?>
                                    <option value="<?php echo htmlspecialchars($causa['valor']); ?>"><?php echo htmlspecialchars($causa['texto']); ?></option>
                                <?php } ?>
                            </select>
                            <input type="text" id="textoDocumentar" class="form-control" size="40" placeholder="<?php echo count($quePasoDocumentar) > 0 ? 'Comentario (obligatorio con «Otro»)' : 'Qué pasó'; ?>">
                            <button type="button" class="btn btn-primary" onclick="documentarAplicados()">Documentar los marcados</button>
                            <?php if (count($quePasoDocumentar) > 0) { ?>
                                <script>$(document).ready(function () { elegirQuePaso(); });</script>
                            <?php } ?>
                        </div>
                    <?php } ?>
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th></th>
                                <th>ID</th>
                                <th>PRODUCTO</th>
                                <th>Fecha reg</th>
                                <th>Stock inicial</th>
                                <th>Modificacion</th>
                                <th>stock final</th>
                                <th>idUsuario</th>
                                <th>idAlbaran</th>
                                <th>Estado</th>
                                <th>Motivo</th>
                                <th>Días</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <?php
                        if (isset($Productos)) {
                            foreach ($Productos as $producto) {
                                // Un aplicado documentado en un albarán temporal sin guardar: se dice cuál y se enlaza; no se
                                // marca ni se anula, lo que documenta es guardar ese albarán
                                $enTemporal = $CHojas->temporalDelAplicado($producto['id']);
                        ?>
                                <tr>
                                    <td><?php if ($puedeDocumentarAplicado && $enTemporal === null && $producto['estado'] === 'Activo' && $producto['idstocksRegularizaciont'] === null) { ?>
                                        <input type="checkbox" class="check_aplicado" value="<?php echo (int) $producto['id']; ?>">
                                    <?php } ?></td>
                                    <td><?php echo (int) $producto['id']; ?></td>
                                    <td><?php echo htmlspecialchars((string) $producto['articulo_name']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $producto['fechaRegularizacion']); ?></td>
                                    <td><?php echo number_format($producto['stockActual'], 2); ?></td>
                                    <td><?php echo number_format($producto['stockModif'], 2); ?></td>
                                    <td><?php echo number_format($producto['stockFinal'], 2); ?></td>
                                    <td><?php echo (int) $producto['idUsuario']; ?></td>
                                    <td><?php echo htmlspecialchars((string) $producto['idAlbaran']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $producto['estado']); ?>
                                        <?php if ($enTemporal !== null) { ?>
                                            <br>En el albarán temporal nº <a href="<?php echo htmlspecialchars($enTemporal['enlace']); ?>"><?php echo (int) $enTemporal['id']; ?></a> de <?php echo htmlspecialchars($enTemporal['tipo']); ?>, sin guardar
                                        <?php } ?></td>
                                    <td><?php echo htmlspecialchars((string) ($producto['origen'] ?? '') === '' ? 'Ajuste antiguo' : (string) $producto['origen']); ?></td>
                                    <td><?php echo (int) $producto['dias']; ?></td>
                                    <td><button class="btn btn-sm boton-mayor" data-idarticulo="<?php echo (int) $producto['idArticulo']; ?>">Listado Mayor</button>
                                        <?php if ($puedeAnularAplicado && $enTemporal === null && $producto['estado'] === 'Activo' && $producto['idstocksRegularizaciont'] === null) { ?>
                                            <button type="button" class="btn btn-sm btn-warning"
                                                onclick="anularAplicado(<?php echo (int) $producto['id']; ?>, <?php echo (float) $producto['stockModif'] - (float) $producto['anulado']; ?>)">Anular</button>
                                        <?php } ?>
                                        <?php if ($puedeBorrarAjuste) { ?>
                                            <a class="glyphicon glyphicon-trash" title="Borrar el ajuste"
                                                onclick="borrarAjusteAntiguo(<?php echo (int) $producto['id']; ?>)"></a>
                                        <?php } ?>
                                    </td>
                                </tr>
                        <?php
                            }
                        }
                        ?>
                    </table>
                </div>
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
                                        echo ' <a title="Imprimir hoja" style="cursor:pointer" class="glyphicon glyphicon-print"'
                                            . " onclick=\"imprimirHojaConteo('ciega', '" . htmlspecialchars((string) $hoja['idsArticulos']) . "', 'Hoja de conteo nº " . (int) $hoja['id'] . "', " . (int) $hoja['id'] . ")\"></a>";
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
    <?php // Incluimos paginas modales
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
    include $URLCom . '/plugins/modal/ventanaModal.php';
    ?>
</body>

</html>
