<!DOCTYPE html>
<html>

<head>
	<?php
	require_once __DIR__ . '/../../clases/DB.php';
	include_once("./../../inicial.php");
	include_once $URLCom . '/head.php';
	include_once $URLCom . '/controllers/Controladores.php';
	include_once($URLCom . '/controllers/parametros.php');
	include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
	// Los permisos: la vista, con la misma comprobación que el menú, y responder
	$puedeVer = $ClasePermisos->comprobarPermisos($ClasePermisos->permisos, 'mod_incidencias', 'incidencia.php')['permiso'] === 'Ok';
	$puedeResponder = $ClasePermisos->getAccion('responder', array('modulo' => 'mod_incidencias', 'vista' => 'incidencia.php')) == 1;
	$ClasesParametros = new ClaseParametros('parametros.xml');

	$Controler = new ControladorComun;

	$Controler = new ControladorComun;
	$Controler->loadDbtpv($BDTpv);
	$CIncidencia = new ClaseIncidencia($BDTpv);

	$dedonde = 'incidencia';
	$parametros = $ClasesParametros->getRoot();
	$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
	$configuracion = $Controler->obtenerConfiguracion($conf_defecto, 'mod_incidencias', $Usuario['id']);

	$configuracion = json_decode(json_encode($configuracion), true);
	$configuracion = $configuracion['incidencias'];
	$id = "";


	if (isset($_GET['id'])) {
		//Si recibe el numero de la incidencia carga todas las incidencias de ese número determminado
		// El número, como entero: lo que llega por la dirección no se escribe tal cual en la página
		$id = (int) $_GET['id'];
		$datosIncidencias = $CIncidencia->incidenciasNumero($id);
	}
	?>
	<script src="<?php echo $HostNombre; ?>/modulos/mod_incidencias/funciones.js"></script>
	<script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
	<script type="text/javascript">
		<?php echo 'var configuracion=' . json_encode($configuracion) . ';'; ?>
	</script>

</head>

<body>
	<?php
	//~ include '../../header.php';
	include_once $URLCom . '/modulos/mod_menu/menu.php';
	if (!$puedeVer) {
		// Sin el permiso de la vista, solo el menú y el aviso
		echo '<div class="container"><div class="alert alert-warning">No tiene permiso para ver las incidencias.</div></div></body></html>';
		return;
	}
	?>
	<script src="<?php echo $HostNombre; ?>/lib/js/teclado.js"></script>
	<div class="container">
		<h2 class="text-center">Datos de la incidencia Nº <?php echo $id; ?></h2>
		<div class="col-md-2">
			<a href="./ListadoIncidencias.php">Volver Atrás</a><br><br>
			<?php if ($puedeResponder) { ?>
				<a onclick="abrirModalIndicencia('<?php echo $dedonde; ?>' , configuracion, <?php echo $id; ?>);">Responder incidencia</a>
			<?php } ?>
		</div>
		<div class="col-md-10">
			<!-- Contenedor de incidencia -->
			<?php
			foreach ($datosIncidencias as $datosIncidencia) {

				$datosPrincipales = json_decode($datosIncidencia['datos']);

				if (isset($datosPrincipales->usuarioSelec)) {
					$sql = 'select * from usuarios where id=?';

					$smt = (new DB($BDTpv))->pquery($sql, array($datosPrincipales->usuarioSelec));
					if ($result = $smt->fetch_assoc()) {
						$usuarioSelect = $result;
					}
				}
				$fecha = date_format(date_create($datosIncidencia['fecha_creacion']), 'Y-m-d');

			?>
				<div class="col-md-12">
					<h4>Fecha:<?php echo htmlspecialchars((string) $datosIncidencia['fecha_creacion'], ENT_QUOTES); ?></h2>
						<div class="col-md-6">
							<div class="col-md-4">
								<strong>Estado:</strong><br>
								<input type="text" id="Estado" name="Estado" value="<?php echo htmlspecialchars((string) $datosIncidencia['estado'], ENT_QUOTES); ?>" size="10" readonly>
							</div>

							<div class="col-md-4">
								<strong>Desde donde:</strong><br>
								<input type="text" id="dedonde" name="dedonde" value="<?php echo htmlspecialchars((string) $datosIncidencia['dedonde'], ENT_QUOTES); ?>" size="15" readonly>
							</div>

							<?php
							if (isset($usuarioSelect['id'])) {
							?>
								<div class="col-md-4">
									<strong>Usuario Asignado:</strong><br>
									<input type="text" id="usuarioAsig" name="usuarioAsig" value="<?php echo htmlspecialchars((string) $usuarioSelect['username'], ENT_QUOTES); ?>" size="10" readonly>
								</div>
							<?php
							}
							?>
							<div class="col-md-12">
								<strong>Datos:</strong><br>
								<textarea rows="4" cols="60" readonly><?php echo htmlspecialchars((string) $datosIncidencia['datos'], ENT_QUOTES); ?></textarea>
							</div>
						</div>
						<div class="col-md-6">
							<div class="col-md-12">
								<strong>Creado por :</strong><br>
								<input type="text" id="usuario" name="usuario" value="<?php echo htmlspecialchars((string) $datosIncidencia['username'], ENT_QUOTES); ?>" size="10" readonly>
							</div>
							<div class="col-md-12">
								<strong>Mensaje:</strong><br>
								<textarea rows="4" cols="60" readonly><?php echo htmlspecialchars((string) $datosIncidencia['mensaje'], ENT_QUOTES); ?></textarea>
							</div>
						</div>
						<div class="col-xs-12 col-sm-12 ">
							<hr>
						</div>
				</div>
			<?php
			}
			?>
		</div>
	</div>
	<?php // Incluimos paginas modales
	echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
	include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
	?>
</body>

</html>
