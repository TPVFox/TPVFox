<?php
// La ficha de una tarea —alta, modificación y «Ver»—: prepara los datos y termina incluyendo su vista
// (template/view_tarea.php).
include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';

// Solo entra quien tiene sesión y el permiso del módulo, antes de procesar nada.
// Se compara con 1: quien no tiene fila de permiso recibe ''.
if (!sesionCorrecta() || $ClasePermisos->getAccion('', array('modulo' => 'mod_tareas_cron', 'vista' => '')) != 1) {
    header('Location: ' . $HostNombre . '/index.php');
    exit;
}

// Crear una tarea y modificarla, cada una con su permiso; «Ver», con el del módulo
$vistaLista = array('modulo' => 'mod_tareas_cron', 'vista' => 'ListaTareasCron.php');
$accionPedida = isset($_GET['accion']) ? (string) $_GET['accion'] : '';
$permisoPedido = '';
if ($accionPedida === '') {
    $permisoPedido = 'Crear';
} elseif ($accionPedida === 'modificar') {
    $permisoPedido = 'Modificar';
} elseif ($accionPedida === 'guardar') {
    $permisoPedido = empty($_POST['id']) ? 'Crear' : 'Modificar';
}
if ($permisoPedido !== '' && $ClasePermisos->getAccion($permisoPedido, $vistaLista) != 1) {
    header('Location: ListaTareasCron.php');
    exit;
}

include_once $URLCom . '/modulos/mod_tareas_cron/clases/CTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/TareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/funciones.php';
include_once $URLCom . '/clases/ClaseTestigo.php';

$CTareasCron = new CTareasCron();

$mensaje_cabecera = 'Crear Tarea';
$soloVer = false;
$errores = array();

if (isset($_GET['accion'])) {
    $accion = $_GET['accion'];

    switch ($accion) {
        case 'ver':
        case 'modificar':
            $mensaje_cabecera = $accion === 'ver' ? 'Ver Tarea' : 'Modificar Tarea';
            $soloVer = $accion === 'ver';
            if (isset($_GET['tarea'])) {
                $tareaid = $_GET['tarea'];
                $CTareasCron->edit($tareaid);
            }
            break;
        case 'guardar':
            // Sin el testigo de la ficha, el guardado no sale de ella: no se guarda nada
            if (!(new ClaseTestigo())->gastar('tareas_ficha', isset($_POST['testigo']) ? (string) $_POST['testigo'] : '')) {
                $errores[] = ['tipo' => 'danger', 'mensaje' => 'La petición no es válida: vuelva a abrir la ficha y guarde de nuevo.'];
            } else {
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
}

$tarea = $CTareasCron->tareaCron;
$disponibles = $CTareasCron->tareasDisponibles();
$valoresGuardados = json_decode((string) $tarea['parametros'], true);
$valoresGuardados = is_array($valoresGuardados) ? $valoresGuardados : array();
$usuarios = (new ConfiguracionTareas())->usuariosActivos();
$activadaPor = !empty($tarea['id_usuario_activa']) ? $CTareasCron->tareasCron->nombreUsuario($tarea['id_usuario_activa']) : '';
$inicio = $tarea['inicio_ejecucion'] ? date_create($tarea['inicio_ejecucion']) : false;
$valorInicio = $inicio ? $inicio->format('Y-m-d\TH:i') : date('Y-m-d') . 'T00:00';
$proxima = !empty($tarea['id']) ? proximaVez(new TareasCron($URLCom), $tarea, date_create(date(FORMATO_FECHA_MYSQL))) : '';

// El testigo de la ficha, para guardarla
$testigoFicha = $soloVer ? '' : (new ClaseTestigo())->crear('tareas_ficha');

// Lo que enseña la vista, preparado aquí: el estado, la tarea con su descripción, el período, los valores de sus
// campos como texto y cuándo se activó
$estadoActual = (int) $tarea['estado'];
$textoEstado = $CTareasCron->tareasCron->textoEstado($estadoActual);
$descripcion = 'Esta tarea ya no está en el programa.';
$camposVer = array();
if (isset($disponibles[$tarea['nombre_clase']])) {
    $descripcion = $disponibles[$tarea['nombre_clase']]['descripcion'];
    foreach ($disponibles[$tarea['nombre_clase']]['campos'] as $campo) {
        $valor = array_key_exists($campo['nombre'], $valoresGuardados) ? $valoresGuardados[$campo['nombre']] : '';
        $camposVer[] = array('etiqueta' => $campo['etiqueta'], 'texto' => textoValorCampo($campo, $valor, $usuarios));
    }
}
$textoPeriodo = $tarea['cantidad_periodo'] . ' ' . $CTareasCron->tareasCron->textoPeriodo($tarea['tipo_periodo']);
$activadaEl = '';
if (!empty($tarea['fecha_activacion'])) {
    $activadaEl = date_format(date_create($tarea['fecha_activacion']), 'd-m-Y H:i');
}

include __DIR__ . '/template/view_tarea.php';
