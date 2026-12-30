<!DOCTYPE html>
<html>

<head>
    <?php
    include_once './../../inicial.php';
    include_once $URLCom . '/head.php';
    include_once $URLCom . '/modulos/mod_proveedor/funciones.php';
    include_once $URLCom . '/modulos/mod_proveedor/clases/ClaseProveedor.php';
    include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';

    $CProveedor = new ClaseProveedor();
    // --- Inicializamos objeto de Paginado --- //
    $NPaginado = new PluginClasePaginacion(__FILE__);
    $campos = array('razonsocial', 'nombrecomercial', 'nif');
    $NPaginado->SetCamposControler($campos);
    $filtro = $NPaginado->GetFiltroWhere('OR');
    $filtroParams = $NPaginado->GetFiltroParams();

    // --- Ahora contamos registro que hay para es filtro y enviamos clase paginado --- //
    $NPaginado->SetCantidadRegistros($CProveedor->contarRegistros($filtro, $filtroParams));
    $htmlPG = $NPaginado->htmlPaginado(); // Montamos html Paginado

    $proveedores =  $CProveedor->obtenerProveedores($filtro . $NPaginado->GetLimitConsulta(), $filtroParams);

    ?>
    <script>
        // Declaramos variables globales
        var checkID = [];
    </script>
    <!-- Cargamos fuciones de modulo. -->
    <script src="<?php echo $HostNombre; ?>/modulos/mod_proveedor/funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>



</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    ?>

    <div class="container">
        <?php
        if (isset($_GET['alerta']) && $_GET['alerta'] === 'sin_productos') {
            $idProv = isset($_GET['id_proveedor']) ? (int)$_GET['id_proveedor'] : '';
            $nombreProv = isset($_GET['nombre_proveedor']) ? htmlspecialchars($_GET['nombre_proveedor']) : '';
            echo '<div class="alert alert-warning alert-dismissible" role="alert">
                    <button type="button" class="close" data-dismiss="alert" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    <strong>Aviso:</strong> El proveedor <strong>' . $idProv . ' - ' . $nombreProv . '</strong> no tiene ningún producto como principal.
                  </div>';
        }
        ?>
        <div class="row">
            <div class="col-md-12 text-center">
                <h2> Proveedores: Editar y Añadir Proveedor </h2>
            </div>

            <nav class="col-sm-2" id="myScrollspy">
                <div data-offset-top="505">
                    <h4> Proveedores</h4>
                    <h5> Opciones para una selección</h5>
                    <ul class="nav nav-pills nav-stacked">
                        <?php
                        if ($ClasePermisos->getAccion("crear") == 1) {
                        ?>
                            <li><a href="#section1" onclick="metodoClick('AgregarProveedor');" ;>Añadir</a></li>
                        <?php
                        }
                        if ($ClasePermisos->getAccion("ver") == 1) {
                        ?>
                            <li><a href="#section2" onclick="metodoClick('VerProveedor');" ;>Ver</a></li>
                        <?php
                        }
                        ?>
                        <li><a href="#section2" onclick="metodoClick('ListadoProductos');" ;>Sus productos principales</a></li>
                        <li><a href="#section2" onclick="metodoClick('ResumenAlbaranes');" ;>Resumen de albaranes</a></li>
                        <li><a href="./OtrasVistas/resumenProveedores.php" ;>Resumen anual de proveedores</a></li>


                    </ul>
                </div>
            </nav>
            <div class="col-md-10">
                <p>
                    -Proveedores encontrados BD local filtrados:
                    <?php echo $CProveedor->contarRegistros($filtro, $filtroParams); ?>
                </p>
                <?php   // Mostramos paginacion
                echo $htmlPG;
                //enviamos por get palabras a buscar, las recogemos al inicio de la pagina
                ?>
                <form action="./ListaProveedores.php" method="GET" name="formBuscar">
                    <div class="form-group ClaseBuscar">
                        <label>Buscar en nombre comercial </label>
                        <input type="text" name="buscar" value="">
                        <input type="submit" value="buscar">
                    </div>
                </form>
                <!-- TABLA DE PRODUCTOS -->
                <div>
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th></th>
                                <th></th>
                                <th></th>
                                <th>ID</th>
                                <th>NOMBRE COMERCIAL</th>
                                <th>RAZON SOCIAL</th>
                                <th>NIF</th>
                                <th>Registro Sanitario</th>
                                <th>TELEFONO</th>
                                <th>MOVIL</th>
                                <th>EMAIL</th>
                                <th>FECHA ALTA</th>
                                <th>ESTADO</th>
                            </tr>
                        </thead>

                        <?php
                        $checkUser = 0;
                        foreach ($proveedores as $proveedor) {
                            $checkUser = $checkUser + 1;
                            // Para evitar notice
                            if (!isset($proveedor['fecha_creado'])) {
                                $proveedor['fecha_creado'] = "";
                            }
                        ?>

                            <tr>

                                <td class="rowUsuario"><input type="checkbox" name="checkUsu<?php echo $checkUser; ?>" value="<?php echo $proveedor['idProveedor']; ?>">
                                </td>
                                <td>
                                    <?php
                                    if ($ClasePermisos->getAccion("modificar") == 1) {
                                    ?>
                                        <a class="glyphicon glyphicon-pencil" href='./proveedor.php?id=<?php echo $proveedor['idProveedor']; ?>&accion=editar'>
                                        <?php
                                    }
                                        ?>
                                </td>
                                <td>
                                    <?php
                                    if ($ClasePermisos->getAccion("ver") == 1) {
                                    ?>
                                        <a class="glyphicon glyphicon-eye-open" href='./proveedor.php?id=<?php echo $proveedor['idProveedor']; ?>&accion=ver'>
                                        <?php
                                    }
                                        ?>

                                </td>
                                <td><?php echo $proveedor['idProveedor']; ?></td>
                                <td><?php echo $proveedor['nombrecomercial']; ?></td>
                                <td><?php echo $proveedor['razonsocial']; ?></td>
                                <td><?php echo $proveedor['nif']; ?></td>
                                <td><?php echo $proveedor['registro_sanitario']; ?></td>
                                <td><?php echo $proveedor['telefono']; ?></td>
                                <td><?php
                                    if (trim($proveedor['movil']) !== '') {
                                        echo $proveedor['movil']
                                            . '<a href="https://web.whatsapp.com/send?phone=34+' . $proveedor['movil'] . '">'
                                            . '<span class="glyphicon glyphicon-comment"></span>'
                                            . '</a>';
                                    }
                                    ?>
                                </td>
                                <?php
                                // Mostrar email

                                if ($proveedor['email'] <> '') {
                                    $email = '<a href="mailto:' . $proveedor['email'] . '"><span class="glyphicon glyphicon-envelope"></span><a>';
                                } else {
                                    $email = '';
                                }
                                ?>
                                <td><?php echo $email; ?></td>
                                <td><?php echo $proveedor['fecha_creado']; ?></td>
                                <td><?php echo $proveedor['estado']; ?></td>

                            </tr>

                        <?php
                        }
                        ?>

                    </table>
                </div>
            </div>
        </div>
    </div>

</body>

</html>
