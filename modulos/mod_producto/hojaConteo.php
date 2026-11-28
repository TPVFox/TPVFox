<?php
// @ Objetivo
// La hoja de conteo, como un documento: la cabecera y sus productos. Según su estado:
//   En creación -> se añaden productos de uno en uno con la fila de entrada, como en un albarán, o en bloque
//                  por identificadores, familia o proveedor; se quitan con la papelera, y «Empezar conteo».
//   En conteo   -> se pone lo contado de cada producto («No queda» es 0) y la hora de fin; Guardar y
//                  «Dar por terminada».
//   Contada     -> todo en solo lectura, con la diferencia de cada producto.
//   Anulada     -> como contada, sin ningún botón de orden.
// En creación, en conteo o contada, se puede anular.
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/funciones.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once $URLCom . '/controllers/parametros.php';
include_once './clases/ClaseHojasConteo.php';
$Controler = new ControladorComun;
$CHojas = new ClaseHojasConteo();
$idHoja = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$hoja = $CHojas->hoja($idHoja);
$productos = $hoja === null ? array() : $CHojas->productos($idHoja);
$vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
$puedeCrear = isset($ClasePermisos) && $ClasePermisos->getAccion('Crear', $vistaHoja) == 1;
$puedeContar = isset($ClasePermisos) && $ClasePermisos->getAccion('Contar', $vistaHoja) == 1;
$enCreacion = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CREACION;
$enConteo = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CONTEO;
$anadir = $enCreacion && $puedeCrear;
$puedeAnular = isset($ClasePermisos) && $ClasePermisos->getAccion('Anular', $vistaHoja) == 1;
$anulable = $hoja !== null && in_array($hoja['estado'], array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO, ClaseHojasConteo::HOJA_CONTADA), true);
// Las familias, en el árbol que usa el filtro del listado de productos.
$arbolFamilias = $anadir ? selectFamilias(0, '', array(), $BDTpv) : array();
// Las cajas de la hoja y sus teclas, con los nombres de las de los documentos de compras.
$ClasesParametros = new ClaseParametros('parametrosHojaConteo.xml');
$VarJS = $Controler->ObtenerCajasInputParametros($ClasesParametros->getRoot());
?>
<!DOCTYPE html>
<html>

<head>
    <?php include './../../head.php'; ?>
    <script type="text/javascript">
        <?php echo $VarJS; ?>
        var idHojaConteo = <?php echo (int) $idHoja; ?>;
    </script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
    <script src="<?php echo $HostNombre; ?>/lib/js/teclado.js"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/js/AccionesDirectas.js"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js"></script>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>
    <div class="container">
        <div class="row">
            <div class="col-md-12 text-center">
                <h2> Hoja de conteo <?php echo $hoja === null ? '' : 'nº ' . (int) $hoja['id']; ?></h2>
            </div>
            <?php if ($hoja === null) { ?>
                <div class="col-md-12">
                    <a href="ListaArticulosRegularizacion.php">Volver a las hojas de conteo</a>
                    <div class="alert alert-warning">No existe esa hoja de conteo.</div>
                </div>
            <?php } else { ?>
                <!-- Los botones del documento -->
                <div class="col-md-12">
                    <a class="btn btn-default" href="ListaArticulosRegularizacion.php">Volver</a>
                    <?php if (count($productos) > 0) { ?>
                        <button type="button" class="btn btn-default" onclick="imprimirHojaConteo('normal')">Imprimir hoja</button>
                        <button type="button" class="btn btn-default" onclick="imprimirHojaConteo('ciega')">Imprimir hoja ciega</button>
                        <script>var idsProductosHojaConteo = '<?php echo implode(',', array_map('intval', array_column($productos, 'idArticulo'))); ?>';</script>
                    <?php } ?>
                    <?php if ($enCreacion && $puedeContar) { ?>
                        <button type="button" class="btn btn-primary" onclick="empezarHojaConteo(<?php echo (int) $hoja['id']; ?>)">Empezar conteo</button>
                    <?php } ?>
                    <?php if ($enConteo && $puedeContar) { ?>
                        <button type="button" class="btn btn-primary" accesskey="G" onclick="guardarHojaConteo(<?php echo (int) $hoja['id']; ?>, false)">Guardar (Alt+G)</button>
                        <button type="button" class="btn btn-success" onclick="guardarHojaConteo(<?php echo (int) $hoja['id']; ?>, true)">Dar por terminada</button>
                    <?php } ?>
                    <?php if ($anulable && $puedeAnular) { ?>
                        <button type="button" class="btn btn-danger" onclick="anularHojaConteo(<?php echo (int) $hoja['id']; ?>)">Anular</button>
                    <?php } ?>
                </div>
                <!-- La cabecera -->
                <div class="col-md-12" style="margin-top:10px">
                    <!-- La cabecera en una línea: cada dato en su form-group dentro de form-inline -->
                    <style>
                        #cabeceraHojaConteo .form-group { margin-right: 18px; }
                        #cabeceraHojaConteo label { margin-right: 4px; }
                    </style>
                    <div class="form-inline" id="cabeceraHojaConteo" style="margin-bottom:15px">
                        <div class="form-group">
                            <label>Estado:</label> <input type="text" class="form-control input-sm" size="10" value="<?php echo htmlspecialchars($hoja['estado']); ?>" readonly>
                        </div>
                        <div class="form-group">
                            <label>Tipo:</label> <input type="text" class="form-control input-sm" size="8" value="<?php echo htmlspecialchars($hoja['tipoConteo']); ?>" readonly>
                        </div>
                        <div class="form-group">
                            <label>Creada:</label> <input type="text" class="form-control input-sm" size="16" value="<?php echo htmlspecialchars((string) $hoja['Fecha']); ?>" readonly>
                        </div>
                        <div class="form-group">
                            <label>Inicio del conteo:</label> <input type="text" class="form-control input-sm" size="16" value="<?php echo htmlspecialchars((string) $hoja['fechaInicio']); ?>" readonly>
                        </div>
                        <div class="form-group">
                            <label for="fechaFinalHojaConteo">Fin del conteo:</label>
                            <?php if ($enConteo && $puedeContar) { ?>
                                <input type="datetime-local" class="form-control input-sm" id="fechaFinalHojaConteo"
                                    value="<?php echo $hoja['fechaFinal'] === null ? '' : htmlspecialchars(str_replace(' ', 'T', substr($hoja['fechaFinal'], 0, 16))); ?>">
                            <?php } else { ?>
                                <input type="text" class="form-control input-sm" size="16" value="<?php echo htmlspecialchars((string) $hoja['fechaFinal']); ?>" readonly>
                            <?php } ?>
                        </div>
                    </div>
                    <div id="avisoHojaConteo"></div>
                </div>
                <?php if ($anadir) { ?>
                    <!-- Añadir en bloque, con el método de la hoja de conteo de informes -->
                    <div class="col-md-12">
                        <div class="panel panel-default">
                            <div class="panel-heading">Añadir en bloque
                                <label class="pull-right" style="font-weight:normal"><input type="checkbox" id="soloActivosHojaConteo" checked> Solo activos</label>
                            </div>
                            <!-- Las tres formas una al lado de otra, en tercios -->
                            <div class="panel-body row">
                                <div class="col-md-4">
                                    <label for="idsHojaConteo">Identificadores</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" class="form-control" id="idsHojaConteo" name="idsHojaConteo" data-obj="cajaIdsHojaConteo"
                                            placeholder="12, 15, 40" onkeydown="controlEventos(event)">
                                        <span class="input-group-btn">
                                            <button type="button" class="btn btn-default" title="Añadir" onclick="anadirProductosHojaConteo('ids')"><i class="glyphicon glyphicon-plus"></i></button>
                                        </span>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label for="familiaHojaConteo">Familia</label>
                                    <div class="input-group input-group-sm">
                                        <select class="form-control" id="familiaHojaConteo">
                                            <option value="0">—</option>
                                            <?php foreach ($arbolFamilias as $familia) { ?>
                                                <option value="<?php echo (int) $familia['id']; ?>"><?php echo htmlspecialchars($familia['name']); ?></option>
                                            <?php } ?>
                                        </select>
                                        <span class="input-group-btn">
                                            <button type="button" class="btn btn-default" title="Añadir" onclick="anadirProductosHojaConteo('familia')"><i class="glyphicon glyphicon-plus"></i></button>
                                        </span>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label for="id_proveedor">Proveedor</label>
                                    <div class="row">
                                        <div class="col-xs-3" style="padding-right:0">
                                            <input type="text" class="form-control input-sm" id="id_proveedor" name="id_proveedor" data-obj="cajaIdProveedor"
                                                placeholder="ID" onkeydown="controlEventos(event)">
                                        </div>
                                        <div class="col-xs-9">
                                            <div class="input-group input-group-sm">
                                                <input type="text" class="form-control" id="Proveedor" name="Proveedor" data-obj="cajaProveedor"
                                                    placeholder="Nombre..." onkeydown="controlEventos(event)">
                                                <span class="input-group-btn">
                                                    <button type="button" class="btn btn-default" title="Buscar" onclick="BuscarProveedor('hojaConteo', $('#Proveedor').val())"><i class="glyphicon glyphicon-search"></i></button>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- La fila de entrada de productos, como en albaranes, facturas y pedidos -->
                    <div class="col-md-12 form-inline bg-success" id="Row0">
                        <div class="form-group">
                            <input id="idArticulo" type="text" name="idArticulo" placeholder="idArticulo"
                                data-obj="cajaidArticulo" size="4" value="" onkeydown="controlEventos(event)" autofocus>
                        </div>
                        <div class="form-group">
                            <input id="Referencia" type="text" name="Referencia" placeholder="Referencia"
                                data-obj="cajaReferencia" size="8" value="" onkeydown="controlEventos(event)">
                        </div>
                        <div class="form-group">
                            <input id="Codbarras" type="text" name="Codbarras" placeholder="Codbarras"
                                data-obj="cajaCodBarras" size="12" value="" onkeydown="controlEventos(event)">
                        </div>
                        <div class="form-group">
                            <input id="Descripcion" type="text" name="Descripcion" placeholder="Descripcion"
                                data-obj="cajaDescripcion" size="17" value="" onkeydown="controlEventos(event)">
                        </div>
                    </div>
                <?php } ?>
                <!-- Las líneas -->
                <div class="col-md-12">
                    <table id="tabla" class="table table-striped">
                        <thead>
                            <tr>
                                <th>L</th>
                                <th>Id Articulo</th>
                                <th>Descripcion</th>
                                <th>Por qué se cuenta</th>
                                <th>Stock en el programa</th>
                                <th>Contado</th>
                                <th>Diferencia</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($productos as $numero => $producto) { ?>
                                <tr>
                                    <td><?php echo $numero + 1; ?></td>
                                    <td><?php echo (int) $producto['idArticulo']; ?></td>
                                    <td><?php echo htmlspecialchars($producto['articulo_name']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $producto['porQue']); ?></td>
                                    <td><?php echo $producto['stockActual'] === null ? '' : number_format((float) $producto['stockActual'], 2, ',', ''); ?></td>
                                    <?php if ($enConteo && $puedeContar) { ?>
                                        <td>
                                            <input type="text" size="8" class="contadoHojaConteo" name="contado[<?php echo (int) $producto['id']; ?>]"
                                                data-linea="<?php echo (int) $producto['id']; ?>"
                                                value="<?php echo $producto['stockFinal'] === null ? '' : htmlspecialchars((string) (float) $producto['stockFinal']); ?>">
                                            <button type="button" class="btn btn-xs btn-default" onclick="noQuedaHojaConteo(<?php echo (int) $producto['id']; ?>)">No queda</button>
                                        </td>
                                    <?php } else { ?>
                                        <td><?php echo $producto['stockFinal'] === null ? '' : number_format((float) $producto['stockFinal'], 2, ',', ''); ?></td>
                                    <?php } ?>
                                    <td><?php echo htmlspecialchars(textoDiferenciaHojaConteo($producto['stockModif'])); ?></td>
                                    <td>
                                        <?php if ($anadir) { ?>
                                            <a class="glyphicon glyphicon-trash" title="Quitar de la hoja"
                                                onclick="quitarProductoHojaConteo(<?php echo (int) $hoja['id']; ?>, <?php echo (int) $producto['id']; ?>)"></a>
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>
    <?php // El modal de los listados de productos y proveedores
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
    include $URLCom . '/plugins/modal/ventanaModal.php';
    ?>
</body>

</html>
