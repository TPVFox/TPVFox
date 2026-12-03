<?php
// @ Objetivo:
// La ficha de una incidencia: su cabecera, sus documentos y cada anotación como un paso. Aquí se preparan los
// datos; el HTML está en template/view_incidencia.php.
include_once("./../../inicial.php");
include_once $URLCom . '/controllers/Controladores.php';
include_once($URLCom . '/controllers/parametros.php');
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
// Los permisos: la vista, con la misma comprobación que el menú, y responder
$puedeVer = $ClasePermisos->comprobarPermisos($ClasePermisos->permisos, 'mod_incidencias', 'incidencia.php')['permiso'] === 'Ok';
$puedeResponder = $ClasePermisos->getAccion('responder', array('modulo' => 'mod_incidencias', 'vista' => 'incidencia.php')) == 1;

$Controler = new ControladorComun;
$Controler->loadDbtpv($BDTpv);
$CIncidencia = new ClaseIncidencia($BDTpv);
$ClasesParametros = new ClaseParametros('parametros.xml');
$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
$configuracion = $Controler->obtenerConfiguracion($conf_defecto, 'mod_incidencias', $Usuario['id']);
$configuracion = json_decode(json_encode($configuracion), true);
$configuracion = $configuracion['incidencias'];

$avisos = array();
$dedonde = 'incidencia';
$id = "";
$esSuya = true;
$anotaciones = array();
$pasos = array();
$cabecera = array();
$documentos = array();
if (!$puedeVer) {
	$avisos[] = array('tipo' => 'warning', 'mensaje' => 'No tiene permiso para ver las incidencias.');
} elseif (isset($_GET['id'])) {
	// El número, como entero: lo que llega por la dirección no se escribe tal cual en la página
	$id = (int) $_GET['id'];
	// Sin ver todas, solo una suya o sin asignar; y escribe en ella su responsable, quien la creó, quien ve todas o,
	// si está sin asignar, cualquiera
	$esSuya = $CIncidencia->puedeVerTodas($ClasePermisos) || $CIncidencia->esSuya($id, $Usuario['id']) || $CIncidencia->sinAsignar($id);
	$puedeResponder = $esSuya && $CIncidencia->puedeEscribir($id, $Usuario['id'], $ClasePermisos);
	if (!$esSuya) {
		$avisos[] = array('tipo' => 'warning', 'mensaje' => 'No puede ver esta incidencia.');
	} else {
		$anotaciones = $CIncidencia->incidenciasNumero($id);
		if (isset($anotaciones['error'])) {
			$avisos[] = array('tipo' => 'danger', 'mensaje' => 'Error en la base de datos: ' . $anotaciones['error']);
			$anotaciones = array();
		}
		$cabecera = $CIncidencia->cabecera($id);
		$documentos = $CIncidencia->documentosDe($id);
		// El color del estado y la fecha con el formato del programa, para la cabecera y cada paso
		if (!empty($cabecera)) {
			$cabecera['claseEstado'] = 'label-default';
			if (isset(ClaseIncidencia::ETIQUETAS_ESTADO[$cabecera['estado']])) {
				$cabecera['claseEstado'] = ClaseIncidencia::ETIQUETAS_ESTADO[$cabecera['estado']];
			}
			$cabecera['fecha'] = date(FORMATO_FECHA_ES, strtotime($cabecera['fecha_creacion']));
		}
		foreach ($CIncidencia->pasosDe($anotaciones) as $paso) {
			$paso['claseEstado'] = 'label-default';
			if (isset(ClaseIncidencia::ETIQUETAS_ESTADO[$paso['estado']])) {
				$paso['claseEstado'] = ClaseIncidencia::ETIQUETAS_ESTADO[$paso['estado']];
			}
			$paso['cuando'] = date(FORMATO_FECHA_ES, strtotime($paso['fecha_creacion']));
			$pasos[] = $paso;
		}
	}
}

include $URLCom . '/modulos/mod_incidencias/template/view_incidencia.php';
