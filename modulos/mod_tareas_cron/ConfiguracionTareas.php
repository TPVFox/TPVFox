<?php
// La configuración de las tareas programadas: prepara los datos y termina incluyendo su vista
// (template/view_configuracion.php).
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
include_once $URLCom . '/clases/ClaseTestigo.php';

$CConfiguracion = new ConfiguracionTareas();
$avisos = array();

// Guardar: las casillas que no se marcan no llegan, y son No
if (isset($_POST['accion']) && $_POST['accion'] === 'guardar') {
    $testigo = isset($_POST['testigo']) ? (string) $_POST['testigo'] : '';
    if (!(new ClaseTestigo())->gastar('tareas_configuracion', $testigo)) {
        // Sin el testigo de la pantalla, el guardado no sale de ella: no se guarda nada
        $avisos[] = $CConfiguracion->montarAdvertencia('danger', 'La petición no es válida: vuelva a abrir la configuración y guarde de nuevo.', 'OK');
    } else {
        $nueva = array(
            'disparo_sesion' => isset($_POST['disparo_sesion']) ? 'Si' : 'No',
            'disparo_direccion' => isset($_POST['disparo_direccion']) ? 'Si' : 'No',
            'clave' => isset($_POST['clave']) && preg_match('/^[0-9a-f]{32}$/', (string) $_POST['clave']) ? (string) $_POST['clave'] : '',
            'responsable' => isset($_POST['responsable']) ? (string) (int) $_POST['responsable'] : '1',
            'interprete' => isset($_POST['interprete']) ? trim((string) $_POST['interprete']) : '',
        );
        if ($CConfiguracion->guardar($nueva) === false) {
            $avisos[] = $CConfiguracion->montarAdvertencia('danger', 'No se pudo guardar la configuración. El intérprete de PHP tiene que ser una ruta completa, como /usr/bin/php, o quedar vacío.', 'OK');
        } else {
            $avisos[] = $CConfiguracion->montarAdvertencia('success', 'Configuración guardada.', 'OK');
        }
    }
}

$configuracion = $CConfiguracion->leer();
$usuarios = $CConfiguracion->usuariosActivos();

// El testigo de la pantalla, para guardarla
$testigoConfiguracion = (new ClaseTestigo())->crear('tareas_configuracion');

// Lo que enseña la vista, preparado aquí: una clave nueva para el botón y el intérprete de la instalación
$claveNueva = $CConfiguracion->nuevaClave();
$interpreteDefecto = $CConfiguracion->interpretePorDefecto();

include __DIR__ . '/template/view_configuracion.php';
