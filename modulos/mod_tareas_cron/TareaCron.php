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
include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';
include_once $URLCom . '/modulos/mod_tareas_cron/funciones.php';

$CTareasCron = new CTareasCron();

$mensaje_cabecera = 'Crear Tarea';

if (isset($_GET['accion'])) {
    $accion = $_GET['accion'];

    switch ($accion) {
        case 'modificar':
            $mensaje_cabecera = 'Modificar Tarea';
            if (isset($_GET['tarea'])) {
                $tareaid = $_GET['tarea'];
                $CTareasCron->edit($tareaid);
            }
            break;
        case 'guardar':
            $resultado = $CTareasCron->guardar($_POST, $Usuario['id']);
            // Guardar sin cambios no modifica ninguna fila (0) y es correcto: solo false es un fallo
            if (isset($resultado) && count($resultado[1]) == 0 && $resultado[0] !== false) {
                header('Location: ListaTareasCron.php');
            } else {
                foreach ($resultado[1] as $campo => $mensaje) {
                    $errores[] = ['tipo' => 'warning', 'mensaje' => $campo . ': ' . $mensaje];
                }
                $errores[] = ['tipo' => 'danger', 'mensaje' => 'Por favor complete correctamente el formulario y pulse nuevamente \'guardar\''];
            }
    }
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
        if (isset($errores) && count($errores) > 0) {
            foreach ($errores as $error) {
                echo '<div class="alert alert-' . $error['tipo'] . '">'
                    . '<strong>' . $error['tipo'] . ' </strong><br/> ';
                if (is_array($error['mensaje'])) {
                    echo '<pre>';
                    print_r($error['mensaje']);
                    echo '</pre>';
                } else {
                    echo $error['mensaje'];
                }
                echo '</div>';
            }
        }
        ?>

        <div class="col-md-12 text-center">
            <h2> <?php echo $mensaje_cabecera ?> </h2>
        </div>
        <form action="TareaCron.php?accion=guardar" method="POST" name="formTareaCron">
            <input type="hidden" name="id" id="tareaid" value="<?php echo escapar($CTareasCron?->tareaCron['id']) ?>" />
            <div class="row">
                <div class="col-4">
                    <label for="nombre">Nombre:</label>
                    <input name="nombre" id="nombre" value="<?php echo escapar($CTareasCron?->tareaCron['nombre']) ?>" />
                </div>
                <div class="col-2">
                    <label for="periodo">Período:</label>
                    <input name="cantidad_periodo" id="periodo" value="<?php echo escapar($CTareasCron?->tareaCron['cantidad_periodo']) ?>" />
                </div>
                <div class="col-3">
                    <label for="select_tipo_periodo">Tipo de Período:</label>
                    <select name="tipo_periodo" id="select_tipo_periodo">
                        <?php foreach ($CTareasCron->tareasCron->getTipoPeriodos() as $indice => $tipo_periodo) { ?>
                            <option value="<?php echo (int) $indice ?>" <?php echo ((int) $indice === (int) $CTareasCron->tareaCron['tipo_periodo']) ? 'selected' : ''; ?>><?php echo escapar($tipo_periodo) ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="col-3">
                    <label for="fecha_inicio">Inicio tarea:</label>
                    <?php
                    // La fecha y hora guardadas; una tarea nueva, hoy a las 00:00
                    $inicio = $CTareasCron->tareaCron['inicio_ejecucion'] ? date_create($CTareasCron->tareaCron['inicio_ejecucion']) : false;
                    $valorInicio = $inicio ? $inicio->format('Y-m-d\TH:i') : date('Y-m-d') . 'T00:00';
                    ?>
                    <input type="datetime-local" name="inicio_ejecucion" id="fecha_inicio" value="<?php echo escapar($valorInicio); ?>" title="Fecha y hora a la que le toca por primera vez" />
                </div>

            </div>
            <div class="row">
                <div class="col-6">
                    <?php
                    // La tarea, elegida entre las del programa, con lo que hace y sus campos
                    $valoresGuardados = json_decode((string) $CTareasCron->tareaCron['parametros'], true);
                    echo htmlTareaDeLaFicha($CTareasCron->tareasDisponibles(), (string) $CTareasCron->tareaCron['nombre_clase'], is_array($valoresGuardados) ? $valoresGuardados : array(), (new ConfiguracionTareas())->usuariosActivos());
                    ?>
                </div>
                <div class="col-2">
                    <label for="tiempo_maximo">Tiempo máximo (min):</label>
                    <input name="tiempo_maximo" id="tiempo_maximo" size="4" value="<?php echo escapar($CTareasCron->tareaCron['tiempo_maximo']) ?>" />
                </div>
                <div class="col-4">
                    Activo <input type="radio" name="estado" id="estado-activo" value="1" <?php if ($CTareasCron->tareaCron['estado'] == MTareasCron::ESTADO_ACTIVO) {
                                                                                                echo 'checked';
                                                                                            } ?>>
                    Baja <input type="radio" name="estado" id="estado-baja" value="0" <?php if ($CTareasCron->tareaCron['estado'] == MTareasCron::ESTADO_BAJA) {
                                                                                            echo 'checked';
                                                                                        } ?>>
                    <?php
                    // Un estado que no es Activo ni Baja se enseña y se conserva si no se marca otro
                    $estadoActual = (int) $CTareasCron->tareaCron['estado'];
                    if (!empty($CTareasCron->tareaCron['id']) && $estadoActual !== MTareasCron::ESTADO_ACTIVO && $estadoActual !== MTareasCron::ESTADO_BAJA) {
                        echo '<br/><small>Estado actual: <strong>' . escapar($CTareasCron->tareasCron->textoEstado($estadoActual)) . '</strong>. Se conserva si no marca Activo ni Baja.</small>';
                    }
                    ?>
                </div>
            </div>
            <?php if (!empty($CTareasCron->tareaCron['id_usuario_activa'])) { ?>
                <div class="row">
                    <div class="col-6">
                        Activada por <strong><?php echo escapar($CTareasCron->tareasCron->nombreUsuario($CTareasCron->tareaCron['id_usuario_activa'])) ?></strong>
                        el <?php echo escapar(date_format(date_create($CTareasCron->tareaCron['fecha_activacion']), 'd-m-Y H:i')) ?>
                    </div>
                </div>
            <?php } ?>
            <div class="row">
                <div class="col-2">
                    <button type="submit" name="accion">Guardar</button>
                </div>
                <div class="col-2">
                    <button type="button" name="volver"
                        data-url="ListaTareasCron.php"
                        onclick="metodoClick('volver',this)">Volver</button>
                </div>
            </div>

        </form>
    </div>

    <?php
    //  echo '<script src="'.$HostNombre.'/plugins/modal/func_modal.js"></script>';
    //  include $URLCom.'/plugins/modal/ventanaModal.php';
    ?>
    <script src="funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
</body>

</html>
