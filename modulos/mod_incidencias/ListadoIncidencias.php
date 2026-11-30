<?php
// @ Objetivo:
// Listado de incidencias, en la vista elegida, con buscador, filtro por estado y paginado. Aquí se preparan los
// datos; el HTML está en template/view_listado.php.
include_once("./../../inicial.php");
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once($URLCom . '/controllers/parametros.php');
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
$Controler = new ControladorComun;
$Controler->loadDbtpv($BDTpv);
$CIncidencia = new ClaseIncidencia($BDTpv);
// Los permisos: la vista, con la misma comprobación que el menú, y las acciones del listado
$puedeVer = $ClasePermisos->comprobarPermisos($ClasePermisos->permisos, 'mod_incidencias', 'ListadoIncidencias.php')['permiso'] === 'Ok';
$vistaListado = array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php');
$puedeCrear = $ClasePermisos->getAccion('crear', $vistaListado) == 1;
$puedeModificar = $ClasePermisos->getAccion('modificar', $vistaListado) == 1;

$ClasesParametros = new ClaseParametros('parametros.xml');
$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
$configuracion = $Controler->obtenerConfiguracion($conf_defecto, 'mod_incidencias', $Usuario['id']);
$configuracion = json_decode(json_encode($configuracion), true);
$configuracion = $configuracion['incidencias'];

$avisos = array();
$dedonde = 'listado Incidencias';
$vistas = array();
$vista = '';
$CantidadRegistros = 0;
$htmlPG = '';
$htmlBuscar = '';
$htmlFiltrar = '';
$incidencias = array();
if (!$puedeVer) {
	$avisos[] = array('tipo' => 'warning', 'mensaje' => 'No tiene permiso para ver las incidencias.');
} else {
	// La vista del listado. Quien ve todas: todas, las mías sin resolver, las sin asignar o las creadas por mí. El
	// resto, solo las suyas: las mías sin resolver, las creadas por mí o todas las mías
	if ($CIncidencia->puedeVerTodas($ClasePermisos)) {
		$vistas = array('todas' => 'Todas', 'mias' => 'Mis incidencias', 'sinasignar' => 'Sin asignar', 'creadas' => 'Creadas por mí');
		$vista = 'todas';
	} else {
		$vistas = array('mias' => 'Mis incidencias', 'creadas' => 'Creadas por mí', 'suyas' => 'Todas las mías');
		$vista = 'mias';
	}
	if (isset($_GET['vista']) && isset($vistas[$_GET['vista']])) {
		$vista = $_GET['vista'];
	}
	$NPaginado = new PluginClasePaginacion(__FILE__);
	$NPaginado->AnahadirLinkBase('vista=' . $vista . '&');
	// Se busca en de qué va la incidencia y en su responsable; se filtra por su estado
	$NPaginado->SetCamposControler(array('t.asunto', 't.responsable'));
	$NPaginado->SetCampoFiltro('t.estado');
	$NPaginado->SetOrderConsulta('t.num_incidencia');
	$filtro = $NPaginado->GetFiltroWhere('OR');
	$filtroParams = $NPaginado->GetFiltroParams();
	$CantidadRegistros = $CIncidencia->contarListado($vista, $Usuario['id'], $filtro, $filtroParams);
	$NPaginado->SetCantidadRegistros($CantidadRegistros);
	$htmlPG = $NPaginado->htmlPaginado();
	$htmlBuscar = $NPaginado->htmlBuscar();
	$htmlFiltrar = $NPaginado->htmlFiltrar(array_values(ClaseIncidencia::ESTADOS), 'Filtrar por estado');
	// Buscar y filtrar, en la vista: los formularios la llevan en un campo oculto
	$campoVista = '<input type="hidden" name="vista" value="' . $vista . '">';
	$htmlBuscar = str_replace('name="formBuscar">', 'name="formBuscar">' . $campoVista, $htmlBuscar);
	$htmlFiltrar = str_replace('name="formFiltrar">', 'name="formFiltrar">' . $campoVista, $htmlFiltrar);

	$listado = $CIncidencia->listado($vista, $Usuario['id'], $filtro, $filtroParams, $NPaginado->GetLimitConsulta());
	if (isset($listado['error'])) {
		$avisos[] = array('tipo' => 'danger', 'mensaje' => 'Error en la base de datos: ' . $listado['error']);
	}
	foreach ($listado['NItems'] as $incidencia) {
		$incidencia['dia'] = date_format(date_create($incidencia['fecha']), 'Y-m-d');
		$incidencia['documentos'] = $CIncidencia->documentosDe($incidencia['num_incidencia']);
		$incidencias[] = $incidencia;
	}
}

include $URLCom . '/modulos/mod_incidencias/template/view_listado.php';
