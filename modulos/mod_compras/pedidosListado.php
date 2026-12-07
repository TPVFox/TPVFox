<?php
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_compras/funciones.php';
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once $URLCom . '/clases/Proveedores.php';
include_once $URLCom . '/modulos/mod_compras/clases/pedidosCompras.php';
// Creamos el objeto de controlador.
$Controler = new ControladorComun;
// Creamos el objeto de pedido
$Cpedido = new PedidosCompras($BDTpv);
// Creamos el objeto de proveedor
$Cproveedor = new Proveedores($BDTpv);
//Obtenemos los registros temporarles
$todoTemporal = $Cpedido->TodosTemporal();
if (isset($todoTemporal['error'])) {
    $errores[0] = array(
        'tipo' => 'Danger!',
        'dato' => $todoTemporal['consulta'],
        'class' => 'alert alert-danger',
        'mensaje' => 'ERROR EN LA BASE DE DATOS!'
    );
}

if (isset($todoTemporal['error'])) {
    // Con un error no hay temporales que enseñar
    $todoTemporal = array();
}
$todoTemporal = array_reverse($todoTemporal);

// ===========    Paginacion  ====================== //
$NPaginado = new PluginClasePaginacion(__FILE__);
$campos = array('a.Numpedpro', 'b.nombrecomercial');
$campoFiltro = 'a.estado';
$campoOrden = 'a.Numpedpro';
if (isset($_GET['orden']) && $_GET['orden'] != '') {
    $campoOrden = $_GET['orden'];
    $NPaginado->SetOrderByConsulta($campoOrden);
} else {
    $NPaginado->SetOrderConsulta($campoOrden);
}
$NPaginado->SetCamposControler($campos);
$NPaginado->SetCampoFiltro($campoFiltro);
// --- Ahora contamos registro que hay para es filtro --- //
$filtro = $NPaginado->GetFiltroWhere('OR'); // mando operador para montar filtro ya que por defecto es AND
$filtroParams = $NPaginado->GetFiltroParams();
$CantidadRegistros = 0;
// Obtenemos la cantidad registros
$p = $Cpedido->TodosPedidosLimite($filtro, $filtroParams);
$CantidadRegistros = count($p['Items']);
// --- Ahora envio a NPaginado la cantidad registros --- //
$NPaginado->SetCantidadRegistros($CantidadRegistros);
$estadosPedidos = $Cpedido->getEstadosPedidos();
$htmlPG = $NPaginado->htmlPaginado();
$htmlBuscar = $NPaginado->htmlBuscar();
$htmlFiltrar = $NPaginado->htmlFiltrar($estadosPedidos, 'Filtrar por estado');
$htmlOrdenarFecha = $NPaginado->htmlOrdenar('a.Fecha');
$htmlOrdenarNumPed = $NPaginado->htmlOrdenar('a.Numpedpro');
//GUardamos un array con los datos de los albaranes real pero solo el número de albaranes indicado
$p = $Cpedido->TodosPedidosLimite($filtro . $NPaginado->GetLimitConsulta(), $filtroParams);
$pedidosDef = isset($p['Items']) ? $p['Items'] : array();
if (isset($p['error'])) {
    $errores[1] = array(
        'tipo' => 'Danger!',
        'dato' => $p['consulta'],
        'class' => 'alert alert-danger',
        'mensaje' => 'ERROR EN LA BASE DE DATOS!'
    );
}
if (count($pedidosDef) == 0) {
    $errores[0] = array(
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
    <script src="<?php echo $HostNombre; ?>/modulos/mod_compras/funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_compras/js/AccionesDirectas.js?v=<?php echo filemtime(__DIR__ . '/js/AccionesDirectas.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js?v=1.3.1.171"></script>
    <script src="<?php echo $HostNombre; ?>/lib/js/teclado.js?v=1.3.1.171"></script>
</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    if (isset($errores)) {
        foreach ($errores as $error) {
            // El aviso, sin la sentencia de la base, y la página sigue
            echo '<div class="' . $error['class'] . '">'
                . '<strong>' . $error['tipo'] . ' </strong> ' . $error['mensaje']
                . '</div>';
        }
    }
    ?>
    <div class="container">
        <div class="col-md-12 text-center">
            <h2>Pedidos de proveedores </h2>
        </div>
        <div class="col-md-3">
            <h4> Opciones generales</h4>
            <?php
            if ($ClasePermisos->getAccion("Crear") == 1) {
                echo '<a class="btn btn-default" href="./pedido.php">Añadir</a>';
                echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'Repetir' . "','" . 'pedido' . "'" . ')">Repetir</button>';
            }
            if ($ClasePermisos->getAccion('Crear', array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php')) == 1) {
                echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'Contar' . "','" . 'pedido' . "'" . ')">Contar</button>';
            }
            // La ventana de «Contar» ofrece ir a la lista de hojas solo a quien puede abrirla
            if ($ClasePermisos->comprobarPermisos($ClasePermisos->permisos, 'mod_producto', 'ListaArticulosRegularizacion.php')['permiso'] == 'Ok') {
                echo "<script>var urlHojasDeConteo = '../mod_producto/ListaArticulosRegularizacion.php';</script>";
            }
            if ($ClasePermisos->getAccion("Ver") == 1) {
                echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'Ver' . "','" . 'pedido' . "'" . ')">Ver</button>';
            }
            if ($ClasePermisos->getAccion("Modificar") == 1) {
                echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'Modificar' . "','" . 'pedido' . "'" . ')">Modificar</button>';
            }
            if ($ClasePermisos->getAccion("CambiarEstado") == 1) {
                echo '<button class="btn btn-default" onclick="metodoClick(' . "'" . 'cambiarEstado' . "','" . 'pedidos' . "'" . ')">Cambiar estado</button>';
            }
            ?>
            <h4> Opciones para una selección</h4>
            <div class="col-md-12">
                <h4 class="text-center"> Pedidos Abiertos</h4>
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Nº Ped</th>
                            <th>Pro.</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if (isset($todoTemporal)) {
                            foreach ($todoTemporal as $temporal) {
                                $numTemporal = "";
                                if ($temporal['idPedpro']) {
                                    $numTemporal = $temporal['Numpedpro'];
                                }
                                $url = 'pedido.php?tActual=' . $temporal['id'];
                                $tdl = '<td style="cursor:pointer" onclick="redireccionA('
                                    . "'" . $url . "'" . ')" title="Pedido con numero temporal:'
                                    . $temporal['id'] . '">';
                                $td_temporal = $tdl . $numTemporal . '</td>'
                                    . $tdl . htmlspecialchars((string) $temporal['nombrecomercial'], ENT_QUOTES) . '</td>'
                                    . $tdl . number_format($temporal['total'], 2) . '</td>';
                        ?>
                                <tr>
                                    <?php echo $td_temporal;
                                    // Solo mostramos la opcion de eliminar temporal si tiene permisos.
                                    if ($ClasePermisos->getAccion("EliminarTemporal") == 1) {
                                    ?>
                                        <td>
                                            <a title="Eliminar pedido temporal" onclick="eliminarTemporal(<?php echo $temporal['id']; ?>, 'ListadoPedidos')">
                                                <span class="glyphicon glyphicon-trash"></span>
                                            </a>
                                        </td>
                                    <?php
                                    }
                                    ?>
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
                            <th>Nª PEDIDO <?php echo $htmlOrdenarNumPed; ?></th>
                            <th>FECHA <?php echo $htmlOrdenarFecha; ?></th>
                            <th>PROVEEDOR</th>
                            <th>BASE</th>
                            <th>IVA</th>
                            <th>TOTAL</th>
                            <th>ESTADO</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $checkUser = 0;
                        foreach ($pedidosDef as $pedido) {
                            $checkUser++;
                            $totaliva = $Cpedido->sumarIva($pedido['id']);
                        ?>
                            <tr>
                                <td class="rowUsuario">
                                    <?php
                                    $check_name = 'checkUsu' . $checkUser; // El prefijo esta mal, debería corregirlo en todas la aplicacion
                                    echo '<input type="checkbox" id="' . $check_name . '" name="' . $check_name . '" value="' . $pedido['id'] . '" class="check_pedido">';
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    if ($ClasePermisos->getAccion("Modificar") == 1 && $pedido['estado'] !== 'Facturado') {
                                        echo '<a title="Editar pedido" class="glyphicon glyphicon-pencil" href="./pedido.php?id=' . $pedido['id'] . '&accion=editar"></a>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    if ($ClasePermisos->getAccion("Ver") == 1) {
                                        echo '<a title="Ver pedido" class="glyphicon glyphicon-eye-open" href="./pedido.php?id=' . $pedido['id'] . '&accion=ver"></a>';
                                    }
                                    ?>
                                </td>
                                <td><?php echo $pedido['Numpedpro']; ?></td>
                                <td><?php echo $pedido['Fecha']; ?></td>
                                <td><?php echo htmlspecialchars((string) $pedido['nombrecomercial'], ENT_QUOTES); ?></td>
                                <td><?php echo $totaliva['totalbase']; ?></td>
                                <td><?php echo $totaliva['importeIva']; ?></td>
                                <td><?php echo $pedido['total']; ?></td>
                                <?php
                                $clas_estado = '';
                                if ($pedido['estado'] !== "Sin Guardar") {
                                    $linkImprimir = ' <a title="Imprimir pedido" class="glyphicon glyphicon-print" ' .
                                        "onclick='imprimir(" . $pedido['id'] .
                                        ' , "pedido" , ' . $Tienda['idTienda'] . ")'></a>";
                                    $linkEmail = '';
                                    if ($ClasePermisos->getAccion("EnviarPedidoEmail") == 1) {
                                        // Hay permiso para poder enviar un pedido por email.
                                        $linkEmail = $pedido['email'] ? ' <a title="Enviar pedido por email" class="glyphicon glyphicon-envelope" ' .
                                            'title="' . htmlspecialchars((string) $pedido['email'], ENT_QUOTES) . '"' . "onclick='formularioEnvioEmail(" . intval($pedido['id']) .
                                            ' , "pedido" , ' . intval($Tienda['idTienda']) . ',"' . htmlspecialchars(addslashes((string) $pedido['email']), ENT_QUOTES) . '"' . ")'></a>" : '';
                                    }
                                } else {
                                    // Color danger cuando es Sin Guardar
                                    $clas_estado = ' class="alert-danger"';
                                    $linkImprimir = '';
                                    $linkEmail = '';
                                }

                                echo '<td' . $clas_estado . '>' . $pedido['estado'] . '</td>';
                                echo '<td' . $clas_estado . '>' . $linkImprimir . '&nbsp' . $linkEmail . '</td>';
                                ?>
                            </tr>
                        <?php
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js?v=1.3.1.171"></script>';
    if (isset($_SESSION['preguntaCeros'])) {
        // Se acaba de guardar un pedido con productos de peso: se pregunta cuáles han llegado a 0
        echo '<script>$(function(){ preguntaCeros(' . (int) $_SESSION['preguntaCeros'] . '); });</script>';
        unset($_SESSION['preguntaCeros']);
    }
    include $URLCom . '/plugins/modal/ventanaModal.php';
    ?>
</body>

</html>
