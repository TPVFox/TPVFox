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
                                    <td><?php echo escapar($CTareasCron->tareasCron()->textoEstado($atencion['estado'])); ?></td>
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
                        <?php foreach ($tareasCron as $tareaCron) { ?>
                            <tr>
                                <td><input class="Check" type="checkbox" name="check_<?php echo (int) $tareaCron['id']; ?>" value="<?php echo (int) $tareaCron['id']; ?>"
                                        data-estado="<?php echo (int) $tareaCron['estado']; ?>" data-nombre="<?php echo escapar($tareaCron['nombre']); ?>"></td>
                                <td><?php echo escapar($tareaCron['nombre']); ?></td>
                                <td><?php echo escapar($tareaCron['cantidad_periodo']); ?> <?php echo escapar($CTareasCron->tareasCron()->textoPeriodo($tareaCron['tipo_periodo'])); ?></td>
                                <td><?php echo escapar(isset($disponibles[$tareaCron['nombre_clase']]) ? $disponibles[$tareaCron['nombre_clase']]['descripcion'] : $tareaCron['nombre_clase']); ?></td>
                                <td><?php echo date_format(date_create($tareaCron['inicio_ejecucion']), 'd/m/Y'); ?></td>
                                <td><?php echo escapar($tareaCron['ultima_ejecucion']); ?></td>
                                <td><?php echo escapar($CTareasCron->tareasCron()->textoEstado($tareaCron['estado'])); ?></td>
                                <td><?php echo escapar(proximaVez($planificador, $tareaCron, $ahora)); ?></td>
                                <td><?php echo escapar($tareaCron['activada_por'] ?? ''); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
    include $URLCom . '/plugins/modal/ventanaModal.php';
    ?>
    <script src="funciones.js?v=<?php echo filemtime(__DIR__ . '/../funciones.js'); ?>"></script>
</body>

</html>
