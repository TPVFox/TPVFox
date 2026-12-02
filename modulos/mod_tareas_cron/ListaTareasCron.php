<?php
include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';

// Solo entra quien tiene sesión y el permiso del módulo, antes de procesar nada.
// Se compara con 1: quien no tiene fila de permiso recibe ''.
if (!sesionCorrecta() || $ClasePermisos->getAccion('', array('modulo' => 'mod_tareas_cron', 'vista' => '')) != 1) {
    header('Location: ' . $HostNombre . '/index.php');
    exit;
}

include_once $URLCom . '/modulos/mod_tareas_cron/clases/CTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/TareasCron.php';

//include_once $URLCom . '/clases/CorreoElectronico.php';

$CTareasCron = new CTareasCron($RutaDatos);

if (isset($_GET['accion'])) {
    $accion = $_GET['accion'];
    switch ($accion) {
        case 'correo':
            //            $resultadoCorreo = CorreoElectronico::enviarSimple('informatica@alagoro.com', 'Este es un correo automatico', 'Importante para el resto de tu vida');
            break;
    }
}

// El borrado solo llega por POST desde el botón Eliminar: una simple dirección no borra nada
if (isset($_POST['accion']) && $_POST['accion'] === 'eliminar' && isset($_POST['tareaid'])) {
    $tareaid = $_POST['tareaid'];
    $resultado = $CTareasCron->eliminar($tareaid);
}
$tareasCron = $CTareasCron->list();
$planificador = new TareasCron($URLCom);
$ahora = date_create(date(FORMATO_FECHA_MYSQL));

function proximaVez($planificador, $tarea, $ahora)
{
    // @ Objetivo:
    // Cuándo le toca a la tarea, con la regla del planificador: solo para las activas.
    if ((int) $tarea['estado'] !== MTareasCron::ESTADO_ACTIVO) {
        return '—';
    }
    $toca = $planificador->horaQueToca($tarea, $ahora);
    if ($toca['antesDeInicio']) {
        return date_format(date_create($tarea['inicio_ejecucion']), 'd/m/Y H:i');
    }
    if ($toca['toca']) {
        return 'En la próxima pasada';
    }
    return $toca['siguiente'] ? $toca['siguiente']->format('d/m/Y H:i') : '';
}
?>

<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    ?>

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

            <nav class="col-sm-2" id="myScrollspy">
                <div data-offset-top="505">
                    <ul class="nav nav-pills nav-stacked">
                        <li><a href="TareaCron.php">Nueva</a></li>
                        <?php if ($ClasePermisos->getAccion('Configurar', array('modulo' => 'mod_tareas_cron', 'vista' => 'ListaTareasCron.php')) == 1) { ?>
                            <li><a href="ConfiguracionTareas.php">Configuración</a></li>
                        <?php } ?>
                    </ul>
                </div>

            </nav>
            <table class="table table-bordered table-hover">
                <thead>
                    <tr>
                        <th></th>
                        <th>Nombre</th>
                        <th>Período </th>
                        <th>Clase</th>
                        <th>Inicio ejecución</th>
                        <th>Última ejecución</th>
                        <th>Estado</th>
                        <th>Próxima</th>
                        <th>Activada por</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <?php if (isset($tareasCron)) {
                    foreach ($tareasCron as $tareaCron) { ?>
                        <tr>
                            <td><input class="rowCheck" type="checkbox" name="informe" value="1">
                            <td><?php echo escapar($tareaCron['nombre']) ?></td>
                            <td><?php echo escapar($tareaCron['cantidad_periodo']) ?> <?php echo escapar($CTareasCron->tareasCron->textoPeriodo($tareaCron['tipo_periodo'])) ?></td>
                            <td><?php echo escapar($tareaCron['nombre_clase']) ?></td>
                            <td><?php echo date_format(date_create($tareaCron['inicio_ejecucion']), 'd/m/Y') ?> </td>
                            <td><?php echo escapar($tareaCron['ultima_ejecucion']) ?> </td>
                            <td><?php echo escapar($CTareasCron->tareasCron()->textoEstado($tareaCron['estado'])) ?> </td>
                            <td><?php echo escapar(proximaVez($planificador, $tareaCron, $ahora)) ?></td>
                            <td><?php echo escapar($tareaCron['activada_por'] ?? '') ?></td>
                            <td>

                                <a class="btn btn-primary" href="TareaCron.php?accion=modificar&tarea=<?php echo (int) $tareaCron['id'] ?>">Edit</a>
                                <button class="btn btn-info" type="button" onclick="metodoClick('btn-ejecutar-cron',this)"
                                    data-tareaid="<?php echo (int) $tareaCron['id'] ?>"
                                    <?php if ($tareaCron['estado'] != MTareasCron::ESTADO_ACTIVO) {
                                        echo ('disabled');
                                    } ?>>Ejecutar</button>
                                <button class="btn btn-danger" type="button" onclick="metodoClick('btn-eliminar',this)"
                                    data-tareaid="<?php echo (int) $tareaCron['id'] ?>"
                                    data-tarea-nombre="<?php echo escapar($tareaCron['nombre']) ?>"
                                    data-url="ListaTareasCron.php">Eliminar</button>
                            </td>
                        </tr>
                <?php }
                } ?>
        </div>
    </div>
    </div>
    </div>
    <a class="btn btn-success" href="ListaTareasCron.php?accion=correo" name="enviarCorreo">Correo</a>
    <script>
        // Declaramos variables globales
        var checkID = [];
    </script>
    <!-- Cargamos funciones de modulo. -->
    <!-- <script src="<?php echo $HostNombre; ?>/modulos/mod_/funciones.js" type="module"></script> -->
    <?php
    if (isset($resultadoCorreo)) {
        dump($resultadoCorreo);
        if ($resultadoCorreo == 1) {
            $CTareasCron->montarAdvertencia('success', 'Enviado con éxito', 'OK');
        }
    }
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
    include $URLCom . '/plugins/modal/ventanaModal.php';
    ?>
    <!-- <script src="clases/claseTareasCron.js"></script> -->
    <script src="funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
</body>

</html>
