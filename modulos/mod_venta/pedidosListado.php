<?php
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_venta/funciones.php';
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once $URLCom . '/clases/cliente.php';
include_once $URLCom . '/modulos/mod_venta/clases/pedidosVentas.php';
include_once($URLCom . '/controllers/parametros.php');
$ClasesParametros = new ClaseParametros('parametros.xml');
$Ccliente = new Cliente($BDTpv);
$Cpedido = new PedidosVentas($BDTpv);
$Controler = new ControladorComun;
$todosTemporal = $Cpedido->TodosTemporal();
if (isset($todosTemporal['error'])) {
    $errores[0] = array(
        'tipo' => 'Danger!',
        'dato' => $todosTemporal['consulta'],
        'class' => 'alert alert-danger',
        'mensaje' => 'ERROR EN LA BASE DE DATOS!'
    );
}
$todosTemporal = array_reverse($todosTemporal);

// ===========    Paginacion  ====================== //
$NPaginado = new PluginClasePaginacion(__FILE__);
$campos = array('a.Numpedcli', 'b.Nombre');
$campoFiltro = 'a.estado';
$campoOrden = 'a.Numpedcli';
$NPaginado->SetCamposControler($campos);
if (isset($_GET['orden']) && $_GET['orden'] != '') {
    $campoOrden = $_GET['orden'];
    $NPaginado->SetOrderByConsulta($campoOrden);
} else {
    $NPaginado->SetOrderConsulta($campoOrden);
}
$NPaginado->SetCampoFiltro($campoFiltro);
// --- Ahora contamos registro que hay para es filtro --- //
$filtro = $NPaginado->GetFiltroWhere('OR'); // mando operador para montar filtro ya que por defecto es AND
$filtroParams = $NPaginado->GetFiltroParams();

$CantidadRegistros = 0;
// Obtenemos la cantidad registros
$p = $Cpedido->TodosPedidosFiltro($filtro, $filtroParams);
$CantidadRegistros = count($p['Items']);

// --- Ahora envio a NPaginado la cantidad registros --- //
$NPaginado->SetCantidadRegistros($CantidadRegistros);
$estadosPedidos = $Cpedido->getEstadosPedidos();
$htmlPG = $NPaginado->htmlPaginado();
$htmlBuscar = $NPaginado->htmlBuscar();
$htmlFiltrar = $NPaginado->htmlFiltrar($estadosPedidos, 'Filtrar por estado');
$htmlOrdenarFecha = $NPaginado->htmlOrdenar('a.Fecha');
$htmlOrdenarNumPedido = $NPaginado->htmlOrdenar('a.Numpedcli');
//GUardamos un array con los datos de los albaranes real pero solo el número de albaranes indicado
$d = $Cpedido->TodosPedidosFiltro($filtro . $NPaginado->GetLimitConsulta(), $filtroParams);
$pedidosDef = $d['Items'];
if (isset($d['error'])) {
    $errores[] = array(
        'tipo' => 'Danger!',
        'dato' => $d['consulta'],
        'class' => 'alert alert-danger',
        'mensaje' => 'ERROR EN LA BASE DE DATOS!'
    );
}
if (count($d['Items']) == 0) {
    $errores[] = array(
        'tipo' => 'Warning!',
        'dato' => '',
        'class' => 'alert alert-warning',
        'mensaje' => 'No tienes pedidos guardados!'
    );
}
?>
<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_venta/funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_venta/js/AccionesDirectas.js?v=<?php echo filemtime(__DIR__ . '/js/AccionesDirectas.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
    <script src="<?php echo $HostNombre; ?>/lib/js/teclado.js"></script>
</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    if (isset($errores)) {
        foreach ($errores as $error) {
            echo '<div class="' . $error['class'] . '">'
                . '<strong>' . $error['tipo'] . ' </strong> ' . $error['mensaje'] . ' <br>Sentencia: ' . $error['dato']
                . '</div>';
        }
    }
    ?>
    <div class="container">
        <div class="row">
            <div class="col-md-12 text-center">
                <h2>Pedidos de clientes </h2>
            </div>
            <div class="col-sm-3">
                <h4> Opciones generales</h4>
                <?php
                if ($ClasePermisos->getAccion("Crear") == 1) {
                    echo '<a class="btn btn-default" href="./pedido.php">Añadir</a>';
                    echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'Repetir' . "','" . 'pedido' . "'" . ')">Repetir</button>';
                }
                if ($ClasePermisos->getAccion("Ver") == 1) {
                    echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'Ver' . "','" . 'pedido' . "'" . ')">Ver</button>';
                }
                if ($ClasePermisos->getAccion("Modificar") == 1) {
                    echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'Modificar' . "','" . 'pedido' . "'" . ')">Modificar</button>';
                }
                if ($ClasePermisos->getAccion("CambiarEstadoPedido") == 1) {
                    echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'cambiarEstado' . "','" . 'pedido' . "'" . ')">Cambiar estado</button>';
                }
                ?>
                <div class="col-md-12">
                    <h4 class="text-center"> Pedidos Abiertos</h4>
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th WIDTH="4">Nº Temp</th>
                                <th WIDTH="100">Nº Alb</th>
                                <th WIDTH="4">Cliente</th>
                                <th WIDTH="4">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (isset($todosTemporal)) {
                                foreach ($todosTemporal as $temporal) {
                                    $numDocumento = "";
                                    if ($temporal['Numpedcli']) {
                                        $numDocumento = $temporal['Numpedcli'];
                                    };
                            ?>
                                    <tr>
                                        <td><a href="pedido.php?tActual=<?php echo $temporal['id']; ?>"><?php echo $temporal['id']; ?></td>
                                        <td><?php echo $numDocumento; ?></td>
                                        <td><?php echo $temporal['Nombre']; ?></td>
                                        <td><?php echo number_format($temporal['total'], 2); ?></td>
                                    </tr>
                            <?php
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-9">
                <p>
                    -Pedidos encontrados BD local filtrados:
                    <?php echo $CantidadRegistros; ?>
                </p>
                <?php     // Mostramos paginacion
                echo $htmlPG;
                //enviamos por get palabras a buscar, las recogemos al inicio de la pagina
                ?>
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
                                <th>Nª PEDIDO <?php echo $htmlOrdenarNumPedido; ?></th>
                                <th>FECHA <?php echo $htmlOrdenarFecha; ?></th>
                                <th>CLIENTE</th>
                                <th>BASE</th>
                                <th>IVA</th>
                                <th>TOTAL</th>
                                <th>ESTADO</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            foreach ($pedidosDef as $k => $pedido) {
                                $totaliva   = $Cpedido->sumarIva($pedido['Numpedcli']);
                                $date       = date_create($pedido['Fecha']);
                            ?>
                                <tr>
                                    <td>
                                        <input class="Check" type="checkbox" name="check_<?php echo $k; ?>" value="<?php echo $pedido['id']; ?>">
                                    </td>

                                    <td>
                                        <?php
                                        if ($ClasePermisos->getAccion("Modificar") == 1) {
                                            echo '<a title="Editar pedido" class="glyphicon glyphicon-pencil" href="./pedido.php?id=' . $pedido['id'] . '&accion=editar"></a>';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        if ($ClasePermisos->getAccion("Ver") == 1) {
                                            echo '<a title="Ver pedido" class="glyphicon glyphicon-eye-open" href="./pedido.php?id=' . $pedido['id'] . '&estado=ver"></a>';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo $pedido['Numpedcli']; ?></td>
                                    <td><?php echo date_format($date, 'Y-m-d'); ?></td>
                                    <td><?php echo $pedido['Nombre']; ?></td>
                                    <td><?php echo $totaliva['totalbase']; ?></td>
                                    <td><?php echo $totaliva['importeIva']; ?></td>
                                    <td><?php echo $pedido['total']; ?></td>
                                    <td>
                                        <?php
                                        echo $pedido['estado'];
                                        if ($pedido !== 'Sin Guardar') {
                                            $onclick = " onclick='imprimir(" . $pedido['id'] . ',"pedido",' . json_encode($_SESSION['tiendaTpv']) . ")'";
                                            echo '<a title="Imprimir pedido" class="glyphicon glyphicon-print" ' . $onclick . '></a>';
                                        }
                                        // Enviar por correo al cliente, si tiene correo y hay permiso
                                        if ($ClasePermisos->getAccion("EnviarEmail") == 1 && !empty($pedido['email'])) {
                                            echo ' <a title="Enviar por correo a ' . htmlspecialchars($pedido['email'], ENT_QUOTES) . '" class="glyphicon glyphicon-envelope"'
                                                . " onclick='formularioEnvioEmail(" . intval($pedido['id']) . ', "pedido")\'></a>';
                                        }
                                        ?>
                                    </td>
                                </tr>
                            <?php
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php // Incluimos paginas modales
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js?v=' . filemtime($URLCom . '/plugins/modal/func_modal.js') . '"></script>';
    include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
    ?>
</body>

</html>
