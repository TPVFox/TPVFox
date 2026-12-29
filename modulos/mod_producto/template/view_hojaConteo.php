<?php
// @ Objetivo
// Pintar la hoja de conteo, como un albarán. Todo llega preparado desde hojaConteo.php: aquí no se calcula ni se
// consulta nada. Sin hoja, solo su aviso.
?>
<!DOCTYPE html>
<html>

<head>
    <?php include $URLCom . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo $HostNombre; ?>/modulos/mod_producto/css/mod_producto.css?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/css/mod_producto.css'); ?>">
    <script type="text/javascript">
        <?php echo $VarJS; ?>
        var idHojaConteo = <?php echo (int) $idHoja; ?>;
    </script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js?v=<?php echo filemtime($URLCom . '/controllers/global.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/lib/js/teclado.js?v=<?php echo filemtime($URLCom . '/lib/js/teclado.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/js/AccionesDirectas.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/js/AccionesDirectas.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/funciones.js'); ?>"></script>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>
    <div class="container">
        <h3 class="text-center"><?php echo $titulo; ?></h3>
        <?php if ($hoja === null) { ?>
            <div class="col-md-12">
                <a href="ListaArticulosRegularizacion.php">Volver a las hojas de conteo</a>
                <?php echo $avisoPagina; ?>
            </div>
        <?php } else { ?>
            <?php echo $avisoPagina; ?>
            <!-- Los botones del documento -->
            <div class="col-md-12">
                <div class="col-md-8">
                    <?php echo $Controler->getHtmlLinkVolver('Volver'); ?>
                    <?php if ($incidenciasHoja) { ?>
                        <button type="button" class="btn btn-info" onclick="abrirIncidenciasHojaConteo(<?php echo (int) $hoja['id']; ?>)">Incidencias adjuntas</button>
                    <?php } ?>
                    <?php if ($contar) { ?>
                        <button type="button" class="btn btn-primary" accesskey="G" onclick="guardarHojaConteo(<?php echo (int) $hoja['id']; ?>, false)">Guardar (Alt+G)</button>
                        <button type="button" class="btn btn-success" onclick="darPorTerminadaHojaConteo(<?php echo (int) $hoja['id']; ?>)">Dar por terminada</button>
                    <?php } ?>
                    <?php if ($puedeIniciar) { ?>
                        <button type="button" class="btn btn-primary" onclick="iniciarConteoHojaConteo(<?php echo (int) $hoja['id']; ?>)">Iniciar conteo</button>
                    <?php } ?>
                    <?php if ($conTarjetas) { ?>
                        <a class="btn btn-default" href="hojaConteoMovil.php?id=<?php echo (int) $hoja['id']; ?>">Contar con tarjetas</a>
                    <?php } ?>
                    <?php if ($imprimible) { ?>
                        <script>var idsProductosHojaConteo = '<?php echo $idsProductosHoja; ?>';</script>
                        <div class="btn-group">
                            <button type="button" class="btn btn-default" onclick="imprimirHojaConteo('ciega', <?php echo $argsImprimir; ?>)">Imprimir</button>
                            <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" title="Otras formas de imprimir"><span class="caret"></span></button>
                            <ul class="dropdown-menu">
                                <li><a class="opcionSinEnlace" onclick="imprimirHojaConteo('normal', <?php echo $argsImprimir; ?>)">Con el stock</a></li>
                            </ul>
                        </div>
                    <?php } ?>
                </div>
                <div class="col-md-4 text-right">
                    <?php if ($aplicarHoja) { ?>
                        <select id="origenAplicado" title="Por qué se aplica">
                            <?php foreach ($origenesAplicado as $origen) { ?>
                                <option value="<?php echo $origen; ?>"><?php echo $origen; ?></option>
                            <?php } ?>
                        </select>
                        <button type="button" class="btn btn-warning" onclick="aplicarHojaConteo(<?php echo (int) $hoja['id']; ?>)">Aplicar la hoja</button>
                    <?php } ?>
                    <?php if ($anular) { ?>
                        <button type="button" class="btn btn-danger" onclick="anularHojaConteo(<?php echo (int) $hoja['id']; ?>)">Anular</button>
                    <?php } ?>
                    <?php if ($deshacerAnulacion) { ?>
                        <button type="button" class="btn btn-default" onclick="deshacerAnulacionHojaConteo(<?php echo (int) $hoja['id']; ?>)">Deshacer la anulación</button>
                    <?php } ?>
                </div>
            </div>
            <div class="row">
                <!-- La cabecera -->
                <div class="col-md-7">
                    <div class="col-md-12">
                        <div class="col-md-3">
                            <label>Fecha:</label>
                            <input type="text" size="16" value="<?php echo htmlspecialchars((string) $hoja['Fecha']); ?>" readonly>
                        </div>
                        <div class="col-md-3">
                            <label>Estado:</label>
                            <input type="text" id="estado" size="10" value="<?php echo htmlspecialchars($hoja['estado']); ?>" readonly>
                        </div>
                        <div class="col-md-3">
                            <label>Creado por:</label>
                            <input type="text" size="10" value="<?php echo htmlspecialchars((string) $hoja['creadoPor']); ?>" readonly>
                        </div>
                        <div class="col-md-3">
                            <label>Tipo:</label>
                            <input type="text" size="8" value="<?php echo htmlspecialchars($hoja['tipoConteo']); ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="col-md-12">
                            <label for="motivoHojaConteo">Motivo:</label>
                            <?php if ($anadir) { ?>
                                <input type="text" id="motivoHojaConteo" size="60" maxlength="120" placeholder="Por qué se crea la hoja"
                                    value="<?php echo htmlspecialchars((string) $hoja['motivo']); ?>" onchange="guardarMotivoHojaConteo(<?php echo (int) $hoja['id']; ?>)">
                            <?php } else { ?>
                                <input type="text" id="motivoHojaConteo" size="60" value="<?php echo htmlspecialchars((string) $hoja['motivo']); ?>" readonly>
                            <?php } ?>
                        </div>
                    </div>
                    <?php if (!empty($hoja['pedido'])) { ?>
                    <div class="col-md-12">
                        <div class="col-md-12">
                            <label>Pedido:</label>
                            <input type="text" size="45" value="<?php echo htmlspecialchars($hoja['pedido']); ?>" readonly>
                        </div>
                    </div>
                    <?php } ?>
                    <div class="col-md-12">
                        <div class="col-md-6">
                            <label>Inicio del conteo:</label>
                            <input type="text" size="16" value="<?php echo htmlspecialchars((string) $hoja['fechaInicio']); ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label for="fechaFinalHojaConteo">Fin del conteo:</label>
                            <?php if ($contar) { ?>
                                <input type="datetime-local" id="fechaFinalHojaConteo" value="<?php echo htmlspecialchars($valorFechaFinal); ?>">
                                <script>var horaServidorHojaConteo = '<?php echo htmlspecialchars($horaServidor); ?>'; var cargadaHojaConteo = Date.now();</script>
                                <button type="button" class="btn btn-default btn-sm" onclick="ponerAhoraHojaConteo()">Ahora</button>
                            <?php } else { ?>
                                <input type="text" size="16" value="<?php echo htmlspecialchars((string) $hoja['fechaFinal']); ?>" readonly>
                            <?php } ?>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div id="avisoHojaConteo"></div>
                    </div>
                    <?php if ($anadir) { ?>
                    <!-- Añadir en bloque, con el método de la hoja de conteo de informes: dentro de la cabecera, en tercios -->
                    <div class="col-md-12 bloqueHojaConteo">
                    <div class="panel panel-default">
                        <div class="panel-heading">Añadir en bloque
                            <label class="pull-right etiquetaSoloActivos"><input type="checkbox" id="soloActivosHojaConteo" checked> Solo activos</label>
                        </div>
                        <div class="panel-body row">
                            <div class="col-md-4">
                                <div class="form-group">
                            <label for="idsHojaConteo">Identificadores</label>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control" id="idsHojaConteo" name="idsHojaConteo" data-obj="cajaIdsHojaConteo"
                                    placeholder="12, 15, 40" onkeydown="controlEventos(event)">
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" title="Añadir" onclick="anadirProductosHojaConteo('ids')"><i class="glyphicon glyphicon-plus"></i></button>
                                </span>
                            </div>
                        </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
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
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                            <label for="id_proveedor">Proveedor</label>
                            <div class="row">
                                <div class="col-xs-3 idProveedorHojaConteo">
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
                    </div>
                    <?php } ?>
                </div>
                <!-- Al lado de la cabecera, donde el albarán pone su bloque: el resumen de la hoja -->
                <div class="col-md-5">
                        <table id="resumenHojaConteo" class="table">
                            <thead>
                                <tr>
                                    <th colspan="2">Resumen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr><td>Productos</td><td><?php echo (int) $resumen['productos']; ?></td></tr>
                                <tr><td>Contados</td><td><?php echo (int) $resumen['contados']; ?></td></tr>
                                <tr><td>Sin contar</td><td><?php echo (int) $resumen['sinContar']; ?></td></tr>
                                <?php if ($resumen['anulados'] > 0) { ?>
                                    <tr><td>Anulados</td><td><?php echo (int) $resumen['anulados']; ?></td></tr>
                                <?php } ?>
                                <tr><td>Unidades que faltan</td><td><?php echo $resumen['textoFaltan']; ?></td></tr>
                                <tr><td>Unidades que sobran</td><td><?php echo $resumen['textoSobran']; ?></td></tr>
                                <?php if ($aplicadosAbiertosHoja > 0) { ?>
                                    <tr><td colspan="2" class="text-right"><a href="ListaArticulosRegularizacion.php?ajustes=1&amp;hoja=<?php echo (int) $hoja['id']; ?>">Ver sus aplicados abiertos (<?php echo $aplicadosAbiertosHoja; ?>)</a></td></tr>
                                <?php } ?>
                            </tbody>
                        </table>
                </div>
                <!-- Las líneas -->
                <div class="col-md-12">
                    <?php if ($anadir) { ?>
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
                    <div class="col-md-12">
                    <table id="tabla" class="table table-striped">
                        <thead>
                            <tr>
                                <th>L</th>
                                <th>Id Articulo</th>
                                <th></th>
                                <th>Descripcion</th>
                                <th>Por qué se cuenta</th>
                                <th>Stock en el programa</th>
                                <th>Contado</th>
                                <th>Diferencia</th>
                                <?php if ($verEstado) { ?>
                                    <th>Estado</th>
                                    <th></th>
                                <?php } ?>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lineasHoja as $numero => $producto) { ?>
                                <tr<?php echo $producto['anulado'] ? ' class="tachado"' : ''; ?>>
                                    <td><?php echo $numero + 1; ?></td>
                                    <td><?php echo (int) $producto['idArticulo']; ?></td>
                                    <td><a class="glyphicon glyphicon-list-alt" title="Ver el mayor" target="_blank" href="DetalleMayor.php?idArticulo=<?php echo (int) $producto['idArticulo']; ?>"></a></td>
                                    <td><?php echo htmlspecialchars($producto['articulo_name']); ?></td>
                                    <td><?php echo htmlspecialchars((string) $producto['porQue']); ?></td>
                                    <td><?php echo $producto['textoStock']; ?></td>
                                    <?php if ($contar) { ?>
                                        <td>
                                            <input type="text" size="8" placeholder="Contado" class="contadoHojaConteo" name="contado[<?php echo (int) $producto['id']; ?>]"
                                                data-linea="<?php echo (int) $producto['id']; ?>"
                                                value="<?php echo htmlspecialchars($producto['valorContado']); ?>">
                                            <button type="button" class="btn btn-xs btn-default" onclick="noQuedaHojaConteo(<?php echo (int) $producto['id']; ?>)">No queda</button>
                                        </td>
                                    <?php } else { ?>
                                        <td><?php echo $producto['textoContado']; ?></td>
                                    <?php } ?>
                                    <td><?php echo htmlspecialchars($producto['textoDiferencia']); ?></td>
                                    <?php if ($verEstado) { ?>
                                        <td>
                                            <?php if ($producto['enlaceAplicado'] !== '') { ?>
                                                <a href="<?php echo $producto['enlaceAplicado']; ?>"<?php echo $producto['ayudaAplicado']; ?>><?php echo htmlspecialchars($producto['textoAplicado']); ?></a>
                                            <?php } else { ?>
                                                <?php echo htmlspecialchars($producto['textoAplicado']); ?>
                                            <?php } ?>
                                        </td>
                                        <td>
                                            <?php if ($aplicar && $producto['sePuedeAplicar']) { ?>
                                                <a class="glyphicon glyphicon-ok" title="Aplicar al stock" onclick="aplicarConteoHoja(<?php echo (int) $producto['id']; ?>)"></a>
                                            <?php } ?>
                                        </td>
                                    <?php } ?>
                                    <td>
                                        <?php if ($anadir) { ?>
                                            <a class="glyphicon glyphicon-trash" title="Quitar de la hoja"
                                                onclick="quitarProductoHojaConteo(<?php echo (int) $hoja['id']; ?>, <?php echo (int) $producto['id']; ?>)"></a>
                                        <?php } ?>
                                        <?php if ($producto['sePuedeAnular']) { ?>
                                            <a class="glyphicon glyphicon-trash" title="Anular el conteo"
                                                onclick="anularConteoHoja(<?php echo (int) $hoja['id']; ?>, <?php echo (int) $producto['id']; ?>)"></a>
                                        <?php } ?>
                                        <?php if ($cambiarConteos && $producto['anulado']) { ?>
                                            <a class="glyphicon glyphicon-export" title="Reactivar el conteo"
                                                onclick="reactivarConteoHoja(<?php echo (int) $hoja['id']; ?>, <?php echo (int) $producto['id']; ?>)"></a>
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>
    <!-- El modal de los listados de productos y proveedores, y de las preguntas de la hoja -->
    <script src="<?php echo $HostNombre; ?>/plugins/modal/func_modal.js?v=<?php echo filemtime($URLCom . '/plugins/modal/func_modal.js'); ?>"></script>
    <?php include $URLCom . '/plugins/modal/ventanaModal.php'; ?>
    <?php include $URLCom . '/modulos/mod_producto/template/view_avisosHojaConteo.php'; ?>
</body>

</html>
