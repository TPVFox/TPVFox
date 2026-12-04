<?php
// La lista de las tareas programadas: prepara los datos y termina incluyendo su vista (template/view_lista.php).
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
include_once $URLCom . '/modulos/mod_tareas_cron/funciones.php';
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
include_once $URLCom . '/clases/ClaseTestigo.php';

$CTareasCron = new CTareasCron($RutaDatos);

// Las acciones de la lista, cada una con su permiso
$vistaLista = array('modulo' => 'mod_tareas_cron', 'vista' => 'ListaTareasCron.php');
$puede = array();
foreach (array('Crear', 'Modificar', 'Eliminar', 'Ejecutar', 'Configurar') as $accionLista) {
    $puede[$accionLista] = $ClasePermisos->getAccion($accionLista, $vistaLista) == 1;
}

// El borrado solo llega por POST desde «Eliminar»: una simple dirección no borra nada; y solo con su permiso
if (isset($_POST['accion']) && $_POST['accion'] === 'eliminar' && isset($_POST['tareaid'])) {
    if (!$puede['Eliminar']) {
        $resultado = array(array('No tiene permiso para eliminar tareas.'), false);
    } elseif (!(new ClaseTestigo())->gastar('tareas_lista', isset($_POST['testigo']) ? (string) $_POST['testigo'] : '')) {
        // Sin el testigo de la lista, el borrado no sale de ella
        $resultado = array(array('La petición no es válida: recargue la lista y vuelva a intentarlo.'), false);
    } else {
        $tareaid = $_POST['tareaid'];
        $resultado = $CTareasCron->eliminar($tareaid);
    }
}

// ===========    Paginación y buscador  ====================== //
$NPaginado = new PluginClasePaginacion(__FILE__);
$NPaginado->SetCamposControler(array('t.nombre', 't.nombre_clase'));
$NPaginado->SetOrderConsulta('t.nombre');
$filtro = $NPaginado->GetFiltroWhere('OR');
$filtroParams = $NPaginado->GetFiltroParams();
$CantidadRegistros = count($CTareasCron->tareasCron()->getTareasFiltro($filtro, $filtroParams));
$NPaginado->SetCantidadRegistros($CantidadRegistros);
$htmlPG = $NPaginado->htmlPaginado();
$htmlBuscar = $NPaginado->htmlBuscar();
$tareasCron = $CTareasCron->tareasCron()->getTareasFiltro($filtro . $NPaginado->GetLimitConsulta(), $filtroParams);

$tareasAtencion = $CTareasCron->tareasCron()->getTareasQueRequierenAtencion();
$disponibles = $CTareasCron->tareasDisponibles();
$planificador = new TareasCron($URLCom);
$ahora = date_create(date(FORMATO_FECHA_MYSQL));
// Lo que enseña cada fila, preparado aquí: el período, qué tarea es, el estado y la próxima vez que le toca
$filas = array();
foreach ($tareasCron as $tareaCron) {
    $descripcion = $tareaCron['nombre_clase'];
    if (isset($disponibles[$tareaCron['nombre_clase']])) {
        $descripcion = $disponibles[$tareaCron['nombre_clase']]['descripcion'];
    }
    $tareaCron['periodo'] = $tareaCron['cantidad_periodo'] . ' ' . $CTareasCron->tareasCron()->textoPeriodo($tareaCron['tipo_periodo']);
    $tareaCron['descripcion'] = $descripcion;
    $tareaCron['texto_estado'] = $CTareasCron->tareasCron()->textoEstado($tareaCron['estado']);
    $tareaCron['proxima'] = proximaVez($planificador, $tareaCron, $ahora);
    $filas[] = $tareaCron;
}
foreach ($tareasAtencion as $indice => $atencion) {
    $tareasAtencion[$indice]['texto_estado'] = $CTareasCron->tareasCron()->textoEstado($atencion['estado']);
}
$puedeConfigurar = $puede['Configurar'];

// El testigo de la lista, para borrar y ejecutar desde ella
$testigoLista = (new ClaseTestigo())->crear('tareas_lista');

include __DIR__ . '/template/view_lista.php';
