<?php
$pulsado = $_POST['pulsado'];

include_once("./../../inicial.php");
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
$Cincidencias = new ClaseIncidencia($BDTpv);

switch ($pulsado) {
	case 'abririncidencia':
		// La ventana de incidencia, con el origen de este módulo
		$respuesta = $Cincidencias->abrirDesde('mod_incidencia', $_POST, $ClasePermisos);
		break;

	case 'nuevaIncidencia':
		$respuesta = $Cincidencias->guardarDesde('mod_incidencia', $_POST, $ClasePermisos);
		break;

	default:
		// Una orden que no existe recibe un error
		error_log('Tarea incidencias case no encontrado: ' . $pulsado);
		$respuesta = array('error' => 'La orden no existe.');
}
echo json_encode($respuesta);
return $respuesta;
