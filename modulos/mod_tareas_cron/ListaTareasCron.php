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

$CTareasCron = new CTareasCron($RutaDatos);

// El borrado solo llega por POST desde «Eliminar»: una simple dirección no borra nada
if (isset($_POST['accion']) && $_POST['accion'] === 'eliminar' && isset($_POST['tareaid'])) {
    $tareaid = $_POST['tareaid'];
    $resultado = $CTareasCron->eliminar($tareaid);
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
$puedeConfigurar = $ClasePermisos->getAccion('Configurar', array('modulo' => 'mod_tareas_cron', 'vista' => 'ListaTareasCron.php')) == 1;

include __DIR__ . '/template/view_lista.php';
