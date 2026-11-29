<?php
$pulsado = $_POST['pulsado'];

include_once("./../../inicial.php");
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
$Cincidencias = new ClaseIncidencia($BDTpv);

// Una incidencia nueva pide el permiso de crear; una respuesta, el de responder
$numeroPedido = isset($_POST['numIncidencia']) ? (int) $_POST['numIncidencia'] : 0;
if (in_array($pulsado, array('abririncidencia', 'nuevaIncidencia'), true)) {
	$permitido = $numeroPedido > 0
		? $ClasePermisos->getAccion('responder', array('modulo' => 'mod_incidencias', 'vista' => 'incidencia.php')) == 1
		: $ClasePermisos->getAccion('crear', array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php')) == 1;
	if (!$permitido) {
		echo json_encode(array('error' => $numeroPedido > 0 ? 'No tiene permiso para responder incidencias.' : 'No tiene permiso para crear incidencias.'));
		return;
	}
}


switch ($pulsado) {
	case 'abririncidencia':
		$numIncidencia	= $_POST['numIncidencia']; // Siempre lo debemos enviar, si es nuevo enviamos 0
		$configuracion	= $_POST['configuracion'];
		$dedonde		= 'mod_incidencia';
		$datos = array(
			'vista' => $_POST['dedonde']
		);
		$datos			= json_encode($datos);
		$estado = "No resuelto";
		$html 	=	$Cincidencias->htmlModalIncidencia($datos, $dedonde, $configuracion, $estado, $numIncidencia);
		$respuesta['html'] = $html;
		$respuesta['datos'] = $datos;

		break;

	case 'nuevaIncidencia':
		$respuesta = array();
		$datos = $_POST['datos'];
		$dedonde = $_POST['dedonde'];
		$estado = $_POST['estado'];
		$mensaje = $_POST['mensaje'];
		if (isset($_POST['usuarioSelec'])) {
			$usuarioSelect = $_POST['usuarioSelec'];
		}

		if ($usuarioSelect > 0) {
			$datos = json_decode($datos);
			$datos->usuarioSelec = $usuarioSelect;
			$datos = json_encode($datos);
		}
		$numIncidencia = 0;
		if (isset($_POST['numIncidencia'])) {
			$numIncidencia = $_POST['numIncidencia'];
		}

		if ($mensaje) {
			$respuesta = $Cincidencias->addIncidencia($dedonde, $datos, $mensaje, $estado, $numIncidencia);
		}


		break;

	default:
		// Una orden que no existe recibe un error
		error_log('Tarea incidencias case no encontrado: ' . $pulsado);
		$respuesta = array('error' => 'La orden no existe.');
}
echo json_encode($respuesta);
return $respuesta;
