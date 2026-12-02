<?php
include_once 'inicial.php';
// Cabeceras de seguridad (antes de cualquier salida HTML).
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}
?>
<meta name="language" content="es">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>TPVFox-<?php echo escapar($thisTpv->getNombreFichero($_SERVER['REQUEST_URI'])) ?></title>
<link href="<?php echo $HostNombre; ?>/css/img/favicon.ico" rel="shortcut icon" type="image/vnd.microsoft.icon" />
<link rel="stylesheet" href="<?php echo $HostNombre; ?>/css/bootstrap.min.css" type="text/css">
<link rel="stylesheet" href="<?php echo $HostNombre; ?>/css/template.css" type="text/css">

<script src="<?php echo $HostNombre; ?>/jquery/jquery-2.2.5-pre.min.js"></script>
<script src="<?php echo $HostNombre; ?>/css/bootstrap.min.js"></script>
<script src="<?php echo $HostNombre; ?>/lib/js/sesionCaducada.js?v=<?php echo filemtime($URLCom . '/lib/js/sesionCaducada.js'); ?>"></script>
<?php

if ($_SESSION['estadoTpv'] != "Correcto") {
	// Controlamos si no hay session correcta mostramos formulario de acceso.
	// Asi evitamos el inicio de procesos si no hay usuario.
	// con ello evito errores innecesarios.
	include_once($URLCom . "/plugins/controlUser/modalUsuario.php");
	echo '</head>';
	echo '</body>';
	echo '</html>';
	exit;
}
// Tras iniciar sesión, la primera página pide la pasada de las tareas programadas, si está activa
if (!empty($_SESSION['tareasAlIniciarSesion'])) {
	include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';
	include_once $URLCom . '/app/TareasCron/LoginListener.php';
	echo LoginListener::scriptPendiente($HostNombre);
}

?>
