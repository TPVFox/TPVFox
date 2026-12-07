<?php
// @ Objetivo
// La hoja de conteo, como un albarán: se abre para ver o para editar (?id=&accion=ver|editar; sin accion, ver).
// Se edita en creación con Crear y en conteo con Contar; si no, se ve. Una hoja en conteo se abre para contar
// también con ver, con Contar. Al editar, según su estado:
//   En creación -> se añaden productos de uno en uno con la fila de entrada, o en bloque por identificadores,
//                  familia o proveedor; se quitan con la papelera. El conteo empieza con «Iniciar conteo» o con
//                  tarjetas; aquí no se imprime.
//   En conteo   -> se pone lo contado de cada producto («No queda» es 0) y la hora de fin; Guardar y
//                  «Dar por terminada». Se imprime; sin nada contado, imprimir vuelve a tomar el inicio.
// Contada o anulada, solo se ve. En creación, en conteo o contada, se puede anular.
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/funciones.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once $URLCom . '/controllers/parametros.php';
include_once './clases/ClaseHojasConteo.php';
$Controler = new ControladorComun;
$CHojas = new ClaseHojasConteo();
$idHoja = isset($_GET['id']) ? (int) $_GET['id'] : 0;
// Si la base no deja leer la hoja, sus productos o sus aplicados, se enseña el aviso en lugar de la hoja.
$avisoLectura = '';
$hoja = $CHojas->hoja($idHoja);
$productos = array();
$conAplicados = false;
if ($hoja !== null && !isset($hoja['error'])) {
    $productos = $CHojas->productos($idHoja);
    $conAplicados = $CHojas->tieneAplicados((int) $hoja['id']);
}
foreach (array($hoja, $productos, $conAplicados) as $lectura) {
    if (is_array($lectura) && isset($lectura['error'])) {
        $avisoLectura = $lectura['error'];
    }
}
if ($avisoLectura !== '') {
    $hoja = null;
    $productos = array();
}
$vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
$puedeCrear = isset($ClasePermisos) && $ClasePermisos->getAccion('Crear', $vistaHoja) == 1;
$puedeContar = isset($ClasePermisos) && $ClasePermisos->getAccion('Contar', $vistaHoja) == 1;
$puedeAnular = isset($ClasePermisos) && $ClasePermisos->getAccion('Anular', $vistaHoja) == 1;
// Aplicar un conteo al stock es regularizar: el mismo permiso que el de la ficha del producto.
$puedeAplicar = isset($ClasePermisos) && $ClasePermisos->getAccion('regularizar', array('modulo' => 'mod_producto', 'vista' => 'ListaProductos.php')) == 1;
$enCreacion = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CREACION;
$enConteo = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CONTEO;
$aplicar = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_CONTADA && $puedeAplicar;
// Una hoja con aplicados abiertos o documentados no se anula: su corrección del stock se quedaría sin su conteo
$anulable = $hoja !== null && in_array($hoja['estado'], array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO, ClaseHojasConteo::HOJA_CONTADA), true)
    && !$conAplicados;
// Como en el albarán: se pide editar, y si la hoja o el permiso no lo dejan, se ve.
$accion = (isset($_GET['accion']) && $_GET['accion'] === 'editar') ? 'editar' : 'ver';
// Una hoja en conteo se abre siempre para contar, a quien puede contar
if ($enConteo && $puedeContar) {
    $accion = 'editar';
}
if ($accion === 'editar' && !(($enCreacion && $puedeCrear) || ($enConteo && $puedeContar))) {
    $accion = 'ver';
}
$editar = $accion === 'editar';
// Las incidencias de la hoja: si no tiene ninguna, no hay botón, como en el albarán
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
$incidenciasHoja = false;
if ($hoja !== null) {
    $datosIncidencias = (new ClaseIncidencia($BDTpv))->incidenciasDelDocumento((int) $hoja['id'], 'mod_producto', 'hoja');
    $incidenciasHoja = !isset($datosIncidencias['error']) && count($datosIncidencias) > 0;
}
$anadir = $editar && $enCreacion;
$contar = $editar && $enConteo;
// Las familias, en el árbol que usa el filtro del listado de productos.
$arbolFamilias = $anadir ? selectFamilias(0, '', array(), $BDTpv) : array();
// Las cajas de la hoja y sus teclas, con los nombres de las de los documentos de compras.
$ClasesParametros = new ClaseParametros('parametrosHojaConteo.xml');
$VarJS = $Controler->ObtenerCajasInputParametros($ClasesParametros->getRoot());
// El resumen del pie: cuántos productos, contados y sin contar, y cuánto falta y sobra.
$resumen = array('productos' => count($productos), 'contados' => 0, 'faltan' => 0, 'sobran' => 0);
foreach ($productos as $producto) {
    if ($producto['stockFinal'] !== null) {
        $resumen['contados']++;
        if ($producto['stockActual'] !== null) {
            $diferencia = (float) $producto['stockFinal'] - (float) $producto['stockActual'];
            if ($diferencia < 0) {
                $resumen['faltan'] -= $diferencia;
            } else {
                $resumen['sobran'] += $diferencia;
            }
        }
    }
}
// Lo que queda por aplicar —contado, con diferencia y sin aplicado, como el botón de la línea— y sus aplicados abiertos
$quedaPorAplicar = false;
$aplicadosAbiertosHoja = 0;
foreach ($productos as $producto) {
    // Un conteo cuyo aplicado se anuló entero se puede volver a aplicar
    if (((int) $producto['aplicado'] === 0 || $producto['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ANULADO)
        && $producto['estado'] === K_STOCKREGULARIZACION_ESTADO_CONTADO
        && abs((float) $producto['stockFinal'] - (float) $producto['stockActual']) >= 0.0005) {
        $quedaPorAplicar = true;
    }
    if ($producto['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ACTIVO) {
        $aplicadosAbiertosHoja++;
    }
}
$titulo = 'Hoja de conteo' . ($hoja === null ? '' : ' nº ' . (int) $hoja['id'] . ' - ' . $accion);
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
                <?php if ($avisoLectura !== '') { ?>
                    <?php echo $avisoLectura; ?>
                <?php } else { ?>
                    <?php echo $CHojas->montarAdvertencia('warning', 'No existe esa hoja de conteo.', 'OK'); ?>
                <?php } ?>
            </div>
        <?php } else { ?>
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
                    <?php if ($enCreacion && $puedeContar && count($productos) > 0) { ?>
                        <button type="button" class="btn btn-primary" onclick="iniciarConteoHojaConteo(<?php echo (int) $hoja['id']; ?>)">Iniciar conteo</button>
                    <?php } ?>
                    <?php if (($enCreacion || $enConteo) && $puedeContar) { ?>
                        <a class="btn btn-default" href="hojaConteoMovil.php?id=<?php echo (int) $hoja['id']; ?>">Contar con tarjetas</a>
                    <?php } ?>
                    <?php if (!$enCreacion && count($productos) > 0) { ?>
                        <script>var idsProductosHojaConteo = '<?php echo implode(',', array_map('intval', array_column($productos, 'idArticulo'))); ?>';</script>
                        <?php // Un botón que imprime ciega, para contar; «Con el stock», en su desplegable. En conteo, con Contar, imprimir vuelve a tomar el inicio si no hay nada contado ?>
                        <?php $argsImprimir = "idsProductosHojaConteo, 'Hoja de conteo nº " . (int) $hoja['id'] . "', " . (int) $hoja['id'] . ', false, ' . ($enConteo && $puedeContar ? 'true' : 'false'); ?>
                        <div class="btn-group">
                            <button type="button" class="btn btn-default" onclick="imprimirHojaConteo('ciega', <?php echo $argsImprimir; ?>)">Imprimir</button>
                            <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" title="Otras formas de imprimir"><span class="caret"></span></button>
                            <ul class="dropdown-menu">
                                <li><a style="cursor:pointer" onclick="imprimirHojaConteo('normal', <?php echo $argsImprimir; ?>)">Con el stock</a></li>
                            </ul>
                        </div>
                    <?php } ?>
                </div>
                <div class="col-md-4 text-right">
                    <?php if ($aplicar && $quedaPorAplicar) { ?>
                        <select id="origenAplicado" title="Por qué se aplica">
                            <?php foreach (ClaseHojasConteo::ORIGENES_APLICADO as $origen) { ?>
                                <option value="<?php echo $origen; ?>"><?php echo $origen; ?></option>
                            <?php } ?>
                        </select>
                        <button type="button" class="btn btn-warning" onclick="aplicarHojaConteo(<?php echo (int) $hoja['id']; ?>)">Aplicar la hoja</button>
                    <?php } ?>
                    <?php if ($anulable && $puedeAnular) { ?>
                        <button type="button" class="btn btn-danger" onclick="anularHojaConteo(<?php echo (int) $hoja['id']; ?>)">Anular</button>
                    <?php } ?>
                    <?php // Una hoja anulada vuelve a su estado con una razón, que reabre su incidencia ?>
                    <?php if ($hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_ANULADA && $puedeAnular) { ?>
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
                                <input type="datetime-local" id="fechaFinalHojaConteo"
                                    value="<?php echo $hoja['fechaFinal'] === null ? '' : htmlspecialchars(str_replace(' ', 'T', substr($hoja['fechaFinal'], 0, 16))); ?>">
                                <?php
                                // «Ahora» con el reloj del servidor, el que comprueba que la hora de fin no sea posterior a este momento
                                $horaServidor = $BDTpv->query('SELECT NOW()')->fetch_row()[0];
                                ?>
                                <script>var horaServidorHojaConteo = '<?php echo htmlspecialchars((string) $horaServidor); ?>'; var cargadaHojaConteo = Date.now();</script>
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
                    <div class="col-md-12" style="margin-top:15px">
                    <div class="panel panel-default">
                        <div class="panel-heading">Añadir en bloque
                            <label class="pull-right" style="font-weight:normal"><input type="checkbox" id="soloActivosHojaConteo" checked> Solo activos</label>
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
                                <tr><td>Sin contar</td><td><?php echo (int) ($resumen['productos'] - $resumen['contados']); ?></td></tr>
                                <tr><td>Unidades que faltan</td><td><?php echo cantidadHojaConteo($resumen['faltan']); ?></td></tr>
                                <tr><td>Unidades que sobran</td><td><?php echo cantidadHojaConteo($resumen['sobran']); ?></td></tr>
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
                                    <?php if ($contar) { ?>
                                        <td>
                                            <input type="text" size="8" placeholder="Contado" class="contadoHojaConteo" name="contado[<?php echo (int) $producto['id']; ?>]"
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
                                        <?php if ((int) $producto['aplicado'] > 0) { ?>
                                            <?php
                                            // Abierto, a su fila de la lista, donde se resuelve; documentado o anulado, a su incidencia, donde
                                            // quedan el albarán y qué pasó; sin incidencia, solo el texto
                                            $abiertoLinea = $producto['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ACTIVO;
                                            $textoAplicado = 'Aplicado: ' . ($abiertoLinea ? 'abierto' : mb_strtolower((string) $producto['estadoAplicado']));
                                            if ($abiertoLinea) {
                                                echo '<a href="ListaArticulosRegularizacion.php?id=' . (int) $producto['idAplicado'] . '">' . htmlspecialchars($textoAplicado) . '</a>';
                                            } elseif (!empty($producto['incidenciaAplicado'])) {
                                                echo '<a href="../mod_incidencias/incidencia.php?id=' . (int) $producto['incidenciaAplicado'] . '">' . htmlspecialchars($textoAplicado) . '</a>';
                                            } else {
                                                echo htmlspecialchars($textoAplicado);
                                            }
                                            ?>
                                        <?php } ?>
                                        <?php // Sin aplicado, o con el último anulado entero, se puede aplicar ?>
                                        <?php if ($aplicar && ((int) $producto['aplicado'] === 0 || $producto['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ANULADO)
                                            && $producto['estado'] === K_STOCKREGULARIZACION_ESTADO_CONTADO
                                            && abs((float) $producto['stockFinal'] - (float) $producto['stockActual']) >= 0.0005) { ?>
                                            <button type="button" class="btn btn-xs btn-warning" onclick="aplicarConteoHoja(<?php echo (int) $producto['id']; ?>)">Aplicar</button>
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
    <?php // El modal de los listados de productos y proveedores, y de las preguntas de la hoja
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
    include $URLCom . '/plugins/modal/ventanaModal.php';
    include $URLCom . '/modulos/mod_producto/template/view_avisosHojaConteo.php';
    ?>
</body>

</html>
