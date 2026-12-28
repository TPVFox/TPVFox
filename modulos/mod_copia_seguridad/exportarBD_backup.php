<?php
// @ Objetivo:
// Hacer la copia de la base y descargarla. Si no se puede, sale la pantalla de copias con el aviso.
// @ Parametros:
// tipo -> (GET) cambioDeAno, para la base del año siguiente. Sin él, la copia de seguridad.
include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';
include_once $URLCom . '/modulos/mod_copia_seguridad/clases/ClaseVersionTPVFox.php';
include_once $URLCom . '/modulos/mod_copia_seguridad/clases/ClaseParchesBase.php';
include_once $URLCom . '/modulos/mod_copia_seguridad/clases/ClaseCopiaBase.php';
include_once $URLCom . '/modulos/mod_copia_seguridad/funciones.php';

if (!sesionCorrecta() || $ClasePermisos->getAccion('nuevaCopia', array('modulo' => 'mod_copia_seguridad', 'vista' => 'CopiaSeguridad.php')) != 1) {
	header('Location: ' . $HostNombre . '/index.php');
	exit;
}
// Con la sesión abierta, el TPV de otra pestaña esperaría a que termine la copia
session_write_close();
set_time_limit(900);
// La conexión del programa no se usa mientras se copia, y MySQL la cerraría
$BDTpv->query('SET SESSION wait_timeout = 900');

$CVersion = new ClaseVersionTPVFox($URLCom);
$CParches = new ClaseParchesBase();
$carpeta = $URLCom . '/BD/Update/';
$ficha = prepararFichaCopia($CVersion->leerInstalada(), $CParches->leerFicheros($carpeta), $CParches->leerEstado($carpeta));
$Conexion = new ClaseConexion();
$CCopia = new ClaseCopiaBase($Conexion->getConexion());
$tipo = 'seguridad';
if (isset($_GET['tipo']) && $_GET['tipo'] === 'cambioDeAno') {
	$tipo = 'cambioDeAno';
}
$copia = $CCopia->hacer($ficha, $tipo);

if ($copia['ok']) {
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	header('Content-Type: application/sql');
	header('Content-Disposition: attachment; filename="' . $copia['nombre'] . '"');
	header('Content-Length: ' . $copia['bytes']);
	header('Cache-Control: no-store');
	rewind($copia['fichero']);
	fpassthru($copia['fichero']);
} else {
	$avisoCopia = $CParches->montarAdvertencia('danger', htmlspecialchars($copia['motivo'], ENT_QUOTES), 'OK');
	include $URLCom . '/modulos/mod_copia_seguridad/CopiaSeguridad.php';
}
