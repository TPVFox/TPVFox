<?php
include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';

// Solo entra quien tiene sesión, el permiso del módulo y el de configurar, antes de procesar nada.
// Se compara con 1: quien no tiene fila de permiso recibe ''.
$vistaLista = array('modulo' => 'mod_tareas_cron', 'vista' => 'ListaTareasCron.php');
if (!sesionCorrecta()
    || $ClasePermisos->getAccion('', array('modulo' => 'mod_tareas_cron', 'vista' => '')) != 1
    || $ClasePermisos->getAccion('Configurar', $vistaLista) != 1) {
    header('Location: ' . $HostNombre . '/index.php');
    exit;
}

include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';

$CConfiguracion = new ConfiguracionTareas();
$avisos = array();

// Guardar: las casillas que no se marcan no llegan, y son No
if (isset($_POST['accion']) && $_POST['accion'] === 'guardar') {
    $nueva = array(
        'disparo_sesion' => isset($_POST['disparo_sesion']) ? 'Si' : 'No',
        'disparo_direccion' => isset($_POST['disparo_direccion']) ? 'Si' : 'No',
        'clave' => isset($_POST['clave']) && preg_match('/^[0-9a-f]{32}$/', (string) $_POST['clave']) ? (string) $_POST['clave'] : '',
        'responsable' => isset($_POST['responsable']) ? (string) (int) $_POST['responsable'] : '1',
    );
    if ($CConfiguracion->guardar($nueva) === false) {
        $avisos[] = $CConfiguracion->montarAdvertencia('danger', 'No se pudo guardar la configuración.', 'OK');
    } else {
        $avisos[] = $CConfiguracion->montarAdvertencia('success', 'Configuración guardada.', 'OK');
    }
}

$configuracion = $CConfiguracion->leer();
$usuarios = $CConfiguracion->usuariosActivos();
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
        <?php echo implode('', $avisos); ?>
        <div class="col-md-12 text-center">
            <h2>Configuración de las tareas</h2>
        </div>
        <form action="ConfiguracionTareas.php" method="POST" name="formConfiguracionTareas">
            <input type="hidden" name="accion" value="guardar" />
            <div class="row">
                <div class="col-6">
                    <label>
                        <input type="checkbox" name="disparo_sesion" id="disparo_sesion" value="Si" <?php echo $configuracion['disparo_sesion'] === 'Si' ? 'checked' : ''; ?> />
                        Lanzar las tareas al iniciar sesión
                    </label>
                </div>
            </div>
            <div class="row">
                <div class="col-6">
                    <label>
                        <input type="checkbox" name="disparo_direccion" id="disparo_direccion" value="Si" <?php echo $configuracion['disparo_direccion'] === 'Si' ? 'checked' : ''; ?> />
                        Lanzar las tareas desde una dirección con clave (cron externo)
                    </label>
                </div>
            </div>
            <div class="row">
                <div class="col-6">
                    <label for="clave">Clave de la dirección:</label>
                    <input type="text" name="clave" id="clave" size="34" readonly value="<?php echo escapar($configuracion['clave']); ?>" />
                    <button type="button" name="nuevaClave" onclick="metodoClick('nueva-clave', this)"
                        data-clave="<?php echo escapar($CConfiguracion->nuevaClave()); ?>">Nueva clave</button>
                </div>
            </div>
            <div class="row">
                <div class="col-6">
                    <label for="responsable">Responsable de las tareas:</label>
                    <select name="responsable" id="responsable">
                        <?php foreach ($usuarios as $usuario) { ?>
                            <option value="<?php echo (int) $usuario['id']; ?>" <?php echo (string) $usuario['id'] === $configuracion['responsable'] ? 'selected' : ''; ?>><?php echo escapar($usuario['nombre']); ?></option>
                        <?php } ?>
                    </select>
                </div>
            </div>
            <div class="row">
                <div class="col-2">
                    <button type="submit">Guardar</button>
                </div>
                <div class="col-2">
                    <button type="button" name="volver" data-url="ListaTareasCron.php" onclick="metodoClick('volver',this)">Volver</button>
                </div>
            </div>
        </form>
    </div>
    <script src="funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
</body>

</html>
