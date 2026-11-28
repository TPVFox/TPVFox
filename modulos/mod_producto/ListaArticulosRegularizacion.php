<?php
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/funciones.php';
include './clases/ClaseRegularizaciones.php';
$alArticulo = new alArticulosRegularizacion();
$Productos = $alArticulo->leerTodos(['regu.estado="' . K_STOCKREGULARIZACION_ESTADO_ACTIVO . '"'], ['regu.*', 'arts.articulo_name']);
// Las hojas de conteo, arriba; los ajustes antiguos —las regularizaciones hechas desde la ficha—, debajo.
include_once './clases/ClaseHojasConteo.php';
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
$CHojas = new ClaseHojasConteo();
// ===========    Paginacion y filtro por estado, como en los listados  ====================== //
$NPaginado = new PluginClasePaginacion(__FILE__);
$NPaginado->SetCampoFiltro('t.estado');
$filtro = $NPaginado->GetFiltroWhere();
$filtroParams = $NPaginado->GetFiltroParams();
$NPaginado->SetCantidadRegistros($CHojas->contarHojas($filtro, $filtroParams));
$htmlPG = $NPaginado->htmlPaginado();
$estadosHojas = array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO, ClaseHojasConteo::HOJA_CONTADA);
$htmlFiltrar = $NPaginado->htmlFiltrar($estadosHojas, 'Filtrar por estado');
$hojas = $CHojas->hojas($filtro, $filtroParams, $NPaginado->GetLimitConsulta());
// =================================================== //
$puedeCrearHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) == 1;
$puedeBorrarAjuste = isset($ClasePermisos) && $ClasePermisos->getAccion('Borrar', array('modulo' => 'mod_producto', 'vista' => 'ListaArticulosRegularizacion.php')) == 1;
$puedeAnularHoja = isset($ClasePermisos) && $ClasePermisos->getAccion('Anular', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) == 1;
// Las hojas que se pueden anular: en creación, en conteo o contadas.
$hojasAnulables = array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO, ClaseHojasConteo::HOJA_CONTADA);
$seleccionados = isset($_SESSION['productos_seleccionados']) ? count($_SESSION['productos_seleccionados']) : 0;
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
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/js/AccionesDirectas.js"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    ?>
    <div class="container">
        <div class="row">
            <div class="col-md-12 text-center">
                <h2> Hojas de conteo </h2>
            </div>
            <div class="col-sm-2">
                <div class="nav">
                    <h4> Productos</h4>
                    <h5> Opciones para una selección</h5>
                </div>

            </div>
            <div class="col-md-10">
                <!-- LAS HOJAS DE CONTEO -->
                <div id="avisoHojaConteo"></div>
                <?php if ($puedeCrearHoja) { ?>
                    <p>
                        <button type="button" class="btn btn-primary" onclick="nuevaHojaConteo();">Nueva hoja de conteo</button>
                    </p>
                    <p>
                        <?php if ($seleccionados > 0) { ?>
                            <button type="button" class="btn btn-default" onclick="crearHojaConteo();">Crear hoja de conteo con los <?php echo (int) $seleccionados; ?> productos seleccionados</button>
                        <?php } else { ?>
                            También se puede crear con los productos seleccionados en el
                            <a href="ListaProductos.php">listado de productos</a>.
                        <?php } ?>
                    </p>
                <?php } ?>
                <div>
                    <?php echo $htmlFiltrar; ?>
                    <?php echo $htmlPG; ?>
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>Nº</th>
                                <th>Fecha</th>
                                <th>Tipo</th>
                                <th>Estado</th>
                                <th>Productos</th>
                                <th>Contados</th>
                                <th>Inicio del conteo</th>
                                <th>Fin del conteo</th>
                                <th></th>
                            </tr>
                        </thead>
                        <?php foreach ($hojas as $hoja) { ?>
                            <tr>
                                <td><?php echo (int) $hoja['id']; ?></td>
                                <td><?php echo htmlspecialchars((string) $hoja['Fecha']); ?></td>
                                <td><?php echo htmlspecialchars((string) $hoja['tipoConteo']); ?></td>
                                <td><?php echo htmlspecialchars((string) $hoja['estado']); ?></td>
                                <td><?php echo (int) $hoja['productos']; ?></td>
                                <td><?php echo (int) $hoja['contados']; ?></td>
                                <td><?php echo htmlspecialchars((string) $hoja['fechaInicio']); ?></td>
                                <td><?php echo htmlspecialchars((string) $hoja['fechaFinal']); ?></td>
                                <td><a class="btn btn-sm btn-default" href="hojaConteo.php?id=<?php echo (int) $hoja['id']; ?>">Abrir</a>
                                    <?php if ($puedeAnularHoja && in_array($hoja['estado'], $hojasAnulables, true)) { ?>
                                        <button type="button" class="btn btn-sm btn-danger" onclick="anularHojaConteo(<?php echo (int) $hoja['id']; ?>)">Anular</button>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </table>
                </div>
                <!-- LOS AJUSTES ANTIGUOS: las regularizaciones hechas desde la ficha del producto; sin ninguno, no sale -->
                <?php if (!empty($Productos)) { ?>
                <h3> Ajustes antiguos </h3>
                <div>
                    <form action="ordenar">
                    </form>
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
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <?php
                        if (isset($Productos)) {
                            foreach ($Productos as $producto) {
                        ?>
                                <tr>
                                    <td></td>
                                    <td><?php echo $producto['id']; ?></td>
                                    <td><?php echo $producto['articulo_name']; ?></td>
                                    <td><?php echo $producto['fechaRegularizacion']; ?></td>
                                    <td><?php echo number_format($producto['stockActual'], 2); ?></td>
                                    <td><?php echo number_format($producto['stockModif'], 2); ?></td>
                                    <td><?php echo number_format($producto['stockFinal'], 2); ?></td>
                                    <td><?php echo $producto['idUsuario']; ?></td>
                                    <td><?php echo $producto['idAlbaran']; ?></td>
                                    <td><?php echo $producto['estado']; ?></td>
                                    <td><button class="btn btn-sm boton-mayor" data-idarticulo="<?php echo $producto['idArticulo']; ?>">Listado Mayor</button>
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
                <?php } ?>
            </div>
        </div>
    </div>
</body>

</html>
