<?php
include_once("./../../inicial.php");
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();
include_once("./../../configuracion.php");
// Incluimos funciones
include_once $URLCom . '/modulos/mod_usuario/funciones.php';
include_once $URLCom . '/modulos/mod_usuario/clases/claseUsuarios.php';

$Cusuario = new ClaseUsuarios($BDTpv);
// Obtenemos funcion que nos envia...

$pulsado = $_POST['pulsado'];

// Todas las órdenes piden el permiso de cambiar permisos, menos quitar la configuración propia
$propia = $pulsado === 'eliminarConfigModulo' && (string) $_POST['idUsuario'] === (string) $Usuario['id'];
if (!$propia && $ClasePermisos->getAccion('permiso', array('modulo' => 'mod_usuario', 'vista' => 'usuario.php')) != 1) {
	$pulsado = 'sinPermiso';
}

switch ($pulsado) {

	case 'sinPermiso':
		$aviso = $Cusuario->montarAdvertencia('warning', 'No tienes permiso para cambiar usuarios: pídeselo al administrador.', 'OK');
		$respuesta = array('error' => $aviso, 'html' => $aviso);
		break;

	case 'CopiarDescripcion':

		if (isset($_POST['id'])) {
			$id = $_POST['id'];
			$DatosRefCruzadas = $_POST['DatosRefCruzadas'];
		}

		$respuesta = CopiarDescripcion($id, $DatosRefCruzadas, $prefijoJoomla, $BDWebJoomla);
		header("Content-Type: application/json;charset=utf-8");

		break;
	case 'eliminarConfigModulo':
		$idUsuario = $_POST['idUsuario'];
		$modulo = $_POST['modulo'];
		$eliminar = $Cusuario->eliminarConfiguracionUsuario($idUsuario, $modulo);
		if ($eliminar['error'] != '0') {
			$respuesta['error'] = $eliminar['error'];
			$respuesta['consulta'] = $eliminar['consulta'];
		} else {
			$respuesta = array();
		}
		break;
	case 'copiarPermisosUsuario':
		$usuarioNuevo = $_POST['usuarioNuevo'];
		$id_array = array('id' => $usuarioNuevo);

		$permisosUsuario = $ClasePermisos->getPermisosUsuario($id_array);
		$respuesta['permisosUsuario'] = $permisosUsuario;
		break;
	case 'accionesMultiplesUsuarios':
		include_once $URLCom . '/modulos/mod_usuario/tareas/AccionesMultiplesUsuarios.php';
		break;
	case 'cambiarAnoUsuarios':
		$html = '';
		if (isset($_POST['idsSeleccionados'])) {
			$idsUsuarios = $_POST['idsSeleccionados'];
		} else {
			$idsUsuarios = array();
		}
		$html = htmlCambiarAnoUsuarios($idsUsuarios);
		$respuesta['html'] = $html;
		break;
	case 'confirmarCambiarAnoUsuarios':
		$idsUsuarios = $_POST['idsSeleccionados'];
		$CUsuarios = new ClaseUsuarios();
		$nuevaContraseña = $_POST['nuevaContrasena'];
		$respuesta['inactivarUsuarios'] = $CUsuarios->inactivarRestoUsuarios($idsUsuarios);
		$respuesta['cambiarContraseñaUsuarios'] = $CUsuarios->cambiarContraseñaUsuarios($idsUsuarios, $nuevaContraseña);
		$respuesta['activarUsuarios'] = $CUsuarios->activarUsuarios($idsUsuarios);
		if ($respuesta['inactivarUsuarios']['error'] == '0' && $respuesta['cambiarContraseñaUsuarios']['error'] == '0' && $respuesta['activarUsuarios']['error'] == '0') {
			$respuesta['mensaje'] = 'Operación realizada con éxito.';
		} else {
			$respuesta['mensaje'] = 'Se han producido errores en la operación.';
		}
		break;
	case 'inactivarUsuarios':
		$html = '';
		if (isset($_POST['idsSeleccionados'])) {
			$idsUsuarios = $_POST['idsSeleccionados'];
		} else {
			$idsUsuarios = array();
		}
		$html = htmlInactivarUsuarios($idsUsuarios);
		$respuesta['html'] = $html;
		break;
	case 'confirmarInactivarUsuarios':
		$idsUsuarios = eliminarIdAdmin($_POST['idsSeleccionados']);
		$CUsuarios = new ClaseUsuarios();
		$respuesta['inactivarUsuarios'] = $CUsuarios->inactivarUsuarios($idsUsuarios);
		if ($respuesta['inactivarUsuarios']['error'] == '0') {
			$respuesta['mensaje'] = 'Operación realizada con éxito.';
		} else {
			$respuesta['mensaje'] = 'Se han producido errores en la operación.';
		}
		break;
	case 'eliminarUsuarios':
		$html = '';
		if (isset($_POST['idsSeleccionados'])) {
			$idsUsuarios = $_POST['idsSeleccionados'];
		} else {
			$idsUsuarios = array();
		}
		$html = htmlEliminarUsuarios($idsUsuarios);
		$respuesta['html'] = $html;
		break;
	case 'confirmarEliminarUsuarios':
		$idsUsuarios = eliminarIdAdmin($_POST['idsSeleccionados']);
		$CUsuarios = new ClaseUsuarios();
		$respuesta['eliminarUsuarios'] = $CUsuarios->eliminarUsuarios($idsUsuarios);
		if ($respuesta['eliminarUsuarios']['error'] == '0') {
			$respuesta['mensaje'] = 'Operación realizada con éxito.';
		} else {
			$respuesta['mensaje'] = 'Se han producido errores en la operación.';
		}
		break;
	case 'activarUsuarios':
		$html = '';
		if (isset($_POST['idsSeleccionados'])) {
			$idsUsuarios = $_POST['idsSeleccionados'];
		} else {
			$idsUsuarios = array();
		}
		$html = htmlActivarUsuarios($idsUsuarios);
		$respuesta['html'] = $html;
		break;
	case 'confirmarActivarUsuarios':
		$idsUsuarios = $_POST['idsSeleccionados'];
		$CUsuarios = new ClaseUsuarios();
		$respuesta['activarUsuarios'] = $CUsuarios->activarUsuarios($idsUsuarios);
		if ($respuesta['activarUsuarios']['error'] == '0') {
			$respuesta['mensaje'] = 'Operación realizada con éxito.';
		} else {
			$respuesta['mensaje'] = 'Se han producido errores en la operación.';
		}
		break;
}
echo json_encode($respuesta);
return $respuesta;
