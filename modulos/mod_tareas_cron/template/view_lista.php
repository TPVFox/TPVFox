<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>

    <div class="container">
        <?php
        // Si el borrado no se hizo, el motivo
        if (isset($resultado) && count($resultado[0]) > 0) {
            echo $CTareasCron->montarAdvertencia('danger', implode('<br/>', $resultado[0]), 'OK');
        }
        ?>
        <!-- El aviso de Ejecutar, que llega montado; y el recuadro si la petición no llega a responder -->
        <div id="avisoEjecucion" hidden></div>
        <div id="falloEjecucion" class="alert alert-danger" hidden></div>
        <!-- Lo que enseña la ventana de avisos y la confirmación del borrado, y el formulario del borrado -->
        <div id="textoUnaTarea" hidden><p>Que tarea tienes seleccionada? Solo puedes tener una seleccionada</p></div>
        <div id="textoSoloActivas" hidden><p>Solo se pueden ejecutar las tareas activas.</p></div>
        <div id="confirmarBorrado" hidden>
            <p>Eliminar la tarea <strong class="nombreTarea"></strong>.</p>
            <button type="button" class="btn btn-danger" onclick="metodoClick('confirmarEliminar')">Eliminar</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
        </div>
        <form id="formEliminar" method="post" action="ListaTareasCron.php" hidden>
            <input type="hidden" name="accion" value="eliminar" />
            <input type="hidden" name="tareaid" id="eliminarTareaid" value="" />
            <input type="hidden" name="testigo" id="eliminarTestigo" value="" />
        </form>
        <div class="row">
            <div class="col-md-12 text-center">
                <h2> Listados de tareas </h2>
            </div>
            <div class="col-sm-3">
                <h4> Opciones generales</h4>
                <input type="hidden" id="testigoLista" value="<?php echo escapar($testigoLista); ?>" />
                <?php if ($puede['Crear']) { ?>
                    <a class="btn btn-default" href="./TareaCron.php">Añadir</a>
                <?php } ?>
                <button class="btn btn-default" onclick="metodoClick('Ver')">Ver</button>
                <?php if ($puede['Modificar']) { ?>
                    <button class="btn btn-default" onclick="metodoClick('Modificar')">Modificar</button>
                <?php } ?>
                <?php if ($puede['Ejecutar']) { ?>
                    <button class="btn btn-default" onclick="metodoClick('Ejecutar')">Ejecutar</button>
                <?php } ?>
                <?php if ($puede['Eliminar']) { ?>
                    <button class="btn btn-default" onclick="metodoClick('Eliminar')">Eliminar</button>
                <?php } ?>
                <?php if ($puedeConfigurar) { ?>
                    <a class="btn btn-default" href="./ConfiguracionTareas.php">Configuración</a>
                <?php } ?>
                <div class="col-md-12">
                    <h4 class="text-center"> Tareas que requieren atención</h4>
                    <table class="table table-striped table-hover" id="tareasAtencion">
                        <thead>
                            <tr>
                                <th>Tarea</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tareasAtencion as $atencion) { ?>
                                <tr>
                                    <td><a href="./TareaCron.php?accion=ver&tarea=<?php echo (int) $atencion['id']; ?>"><?php echo escapar($atencion['nombre']); ?></a></td>
                                    <td><?php echo escapar($atencion['texto_estado']); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-9">
                <p>-Tareas encontradas: <?php echo (int) $CantidadRegistros; ?></p>
                <?php echo $htmlPG; ?>
                <div class="row">
                    <div class="col-md-6">
                        <?php echo $htmlBuscar; ?>
                    </div>
                </div>
                <table class="table table-bordered table-hover">
                    <thead>
                        <tr>
                            <th></th>
                            <th>NOMBRE</th>
                            <th>PERÍODO</th>
                            <th>TAREA</th>
                            <th>INICIO</th>
                            <th>ÚLTIMA EJECUCIÓN</th>
                            <th>ESTADO</th>
                            <th>PRÓXIMA</th>
                            <th>ACTIVADA POR</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filas as $tareaCron) { ?>
                            <tr>
                                <td><input class="Check" type="checkbox" name="check_<?php echo (int) $tareaCron['id']; ?>" value="<?php echo (int) $tareaCron['id']; ?>"
                                        data-estado="<?php echo (int) $tareaCron['estado']; ?>" data-nombre="<?php echo escapar($tareaCron['nombre']); ?>"></td>
                                <td><?php echo escapar($tareaCron['nombre']); ?></td>
                                <td><?php echo escapar($tareaCron['periodo']); ?></td>
                                <td><?php echo escapar($tareaCron['descripcion']); ?></td>
                                <td><?php echo date_format(date_create($tareaCron['inicio_ejecucion']), 'd/m/Y'); ?></td>
                                <td><?php echo escapar($tareaCron['ultima_ejecucion']); ?></td>
                                <td><?php echo escapar($tareaCron['texto_estado']); ?></td>
                                <td><?php echo escapar($tareaCron['proxima']); ?></td>
                                <td><?php echo escapar($tareaCron['activada_por'] ?? ''); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js?v=' . filemtime($URLCom . '/plugins/modal/func_modal.js') . '"></script>';
    include $URLCom . '/plugins/modal/ventanaModal.php';
    ?>
    <script src="funciones.js?v=<?php echo filemtime(__DIR__ . '/../funciones.js'); ?>"></script>
</body>

</html>
