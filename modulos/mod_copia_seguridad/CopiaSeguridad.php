<!DOCTYPE html>
<html>

<head>
	<?php
	include './../../head.php';
	include("./../../controllers/Controladores.php");
	include_once $URLCom . '/modulos/mod_copia_seguridad/clases/ClaseVersionTPVFox.php';
	include_once $URLCom . '/modulos/mod_copia_seguridad/clases/ClaseParchesBase.php';
	include_once $URLCom . '/modulos/mod_copia_seguridad/funciones.php';

	$CVersion = new ClaseVersionTPVFox($URLCom);
	$versionInstalada = prepararVersionInstalada($CVersion->leerInstalada());
	$CParches = new ClaseParchesBase();
	$permisoCopia = $ClasePermisos->getAccion('nuevaCopia', array('modulo' => 'mod_copia_seguridad', 'vista' => 'CopiaSeguridad.php'));
	$permisoParches = $ClasePermisos->getAccion('AplicarParches', array('modulo' => 'mod_copia_seguridad', 'vista' => 'CopiaSeguridad.php'));
	$versionBase = prepararVersionBase($CParches->leerEstado($URLCom . '/BD/Update/'), $permisoParches, $permisoCopia);
	$textoCambioDeAno = prepararTextoCambioDeAno($Tienda);
	// Lo trae exportarBD_backup.php cuando no se ha podido hacer la copia
	if (!isset($avisoCopia)) {
		$avisoCopia = '';
	}


	//~ echo '<pre>';
	//~ print_r($tickets);
	//~ echo '</pre>';


	?>

	<script>
		// Declaramos variables globales
		var checkID = [];
	</script>
	<script src="<?php echo $HostNombre; ?>/modulos/mod_copia_seguridad/funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
	<script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>


</head>

<body>
	<?php
	//~ include './../../header.php';
	include_once $URLCom . '/modulos/mod_menu/menu.php';
	?>

	<div class="container">
		<div class="row">
			<div class="col-md-12 text-center">
				<h2> Copias de Seguridad </h2>
			</div>
			<!--=================  Sidebar -- Menu y filtro ===============
				Efecto de que permanezca fixo con Scroll , el problema es en
				movil
	        -->

			<nav class="col-sm-2" id="myScrollspy">
				<a class="text-ritght" href="./tpv.php">Volver Atrás</a>
				<div data-offset-top="505">
					<h5> Opciones de copias de seguridad</h5>
					<ul class="nav nav-pills nav-stacked">
						<?php if ($permisoCopia == 1) { ?>
							<li><a href="./exportarBD_backup.php" ;>Hacer Copia Seguridad</a></li>
							<li><a href="./exportarBD_backup.php?tipo=cambioDeAno"><?php echo $textoCambioDeAno; ?></a></li>
						<?php } ?>
						<li><a href="#section2" onclick="metodoClick('restaurar');" ;>Restaurar</a></li>
					</ul>
				</div>
			</nav>
			<div class="col-md-10">
				<div>
					<div class="alert-info" style="width:30%">
						<?php 	// Mostramos paginacion
						$mensaje = 'Para restaurar <strong>indicar/pasar tabla</strong>.';
						echo $mensaje;
						?>
					</div>
					<?php echo $avisoCopia; ?>
					<?php include $URLCom . '/modulos/mod_copia_seguridad/template/view_version.php'; ?>
					<?php include $URLCom . '/modulos/mod_copia_seguridad/template/view_versionBase.php'; ?>
					<script type="text/template" id="avisoParchesSinRespuesta"><?php echo $CParches->montarAdvertencia('danger', 'No se sabe si han terminado. Recarga la página para ver los que faltan.', 'OK'); ?></script>
				</div>
			</div>
		</div>
	</div>
	<?php // Incluimos paginas modales
	echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js?v=' . filemtime($URLCom . '/plugins/modal/func_modal.js') . '"></script>';
	include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
	?>
</body>

</html>
