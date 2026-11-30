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
	$datosIncidencias = array();
	$cabecera = array();
	$documentos = array();
	$esSuya = true;


	if (isset($_GET['id'])) {
		//Si recibe el numero de la incidencia carga todas las incidencias de ese número determminado
		// El número, como entero: lo que llega por la dirección no se escribe tal cual en la página
		$id = (int) $_GET['id'];
		// Sin ver todas, solo una suya; y escribe en ella su responsable, quien la creó o quien ve todas
		$puedeVerTodas = $CIncidencia->puedeVerTodas($ClasePermisos);
		$esSuya = $puedeVerTodas || $CIncidencia->esSuya($id, $Usuario['id']);
		$puedeResponder = $esSuya && $CIncidencia->puedeEscribir($id, $Usuario['id'], $ClasePermisos);
		if ($esSuya) {
			$datosIncidencias = $CIncidencia->incidenciasNumero($id);
			$cabecera = $CIncidencia->cabecera($id);
			$documentos = $CIncidencia->documentosDe($id);
		}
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
	if (!$esSuya) {
		// Una incidencia que no es suya, solo para quien ve todas
		echo '<div class="container"><div class="alert alert-warning">No puede ver esta incidencia.</div></div></body></html>';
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
			<?php if (empty($datosIncidencias)) { ?>
				<div class="alert alert-warning">No existe esa incidencia.</div>
			<?php } elseif (!empty($cabecera)) { ?>
				<!-- La incidencia: su estado y su responsable de ahora, y quién la abrió y cuándo -->
				<div class="col-md-12" id="cabeceraIncidencia">
					<div class="col-md-3">
						<strong>Estado:</strong><br>
						<input type="text" id="estadoIncidencia" value="<?php echo htmlspecialchars((string) $cabecera['estado'], ENT_QUOTES); ?>" size="10" readonly>
					</div>
					<div class="col-md-3">
						<strong>Responsable:</strong><br>
						<input type="text" id="responsableIncidencia" value="<?php echo htmlspecialchars((string) $cabecera['responsable'], ENT_QUOTES); ?>" size="15" readonly>
					</div>
					<div class="col-md-3">
						<strong>Abierta por:</strong><br>
						<input type="text" id="creadaPor" value="<?php echo htmlspecialchars((string) $cabecera['creadaPor'], ENT_QUOTES); ?>" size="15" readonly>
					</div>
					<div class="col-md-3">
						<strong>Fecha:</strong><br>
						<input type="text" id="fechaIncidencia" value="<?php echo htmlspecialchars((string) $cabecera['fecha_creacion'], ENT_QUOTES); ?>" size="18" readonly>
					</div>
					<?php if (!empty($documentos)) { ?>
						<!-- Sus documentos, cada uno con su enlace -->
						<div class="col-md-12"><strong>Documentos:</strong>
							<?php foreach ($documentos as $documento) {
								echo ' ' . ($documento['enlace'] === null
									? htmlspecialchars($documento['nombre'], ENT_QUOTES)
									: '<a href="' . $HostNombre . '/' . htmlspecialchars($documento['enlace'], ENT_QUOTES) . '">' . htmlspecialchars($documento['nombre'], ENT_QUOTES) . '</a>');
							} ?>
						</div>
					<?php } ?>
				</div>
			<?php } ?>
			<!-- Contenedor de incidencia -->
			<?php
			// Cada anotación es un paso: hasta el siguiente —o hasta ahora, el último— la tuvo su responsable
			$pasos = array_values($datosIncidencias);
			$ahoraBase = (new DB($BDTpv))->pquery('SELECT NOW()')->fetch_row()[0];
			foreach ($pasos as $numeroPaso => $datosIncidencia) {
				$hasta = isset($pasos[$numeroPaso + 1]) ? $pasos[$numeroPaso + 1]['fecha_creacion'] : $ahoraBase;
				$diasPaso = (int) floor((strtotime($hasta) - strtotime($datosIncidencia['fecha_creacion'])) / 86400);
				$documentoPaso = !empty($datosIncidencia['id_documento'])
					? $CIncidencia->nombreDocumento($datosIncidencia['dedonde'], $datosIncidencia['vista'], $datosIncidencia['id_documento']) : null;
				// El responsable que fija esta anotación —de su columna o, en una de antes, de sus datos—, sin pasar a las siguientes
				$usuarioSelect = array();
				$datosPrincipales = json_decode($datosIncidencia['datos']);
				$idAsignado = !empty($datosIncidencia['id_asignado']) ? (int) $datosIncidencia['id_asignado'] : (isset($datosPrincipales->usuarioSelec) ? (int) $datosPrincipales->usuarioSelec : 0);
				if ($idAsignado > 0) {
					$sql = 'select * from usuarios where id=?';

					$smt = (new DB($BDTpv))->pquery($sql, array($idAsignado));
					if ($result = $smt->fetch_assoc()) {
						$usuarioSelect = $result;
					}
				}
				$fecha = date_format(date_create($datosIncidencia['fecha_creacion']), 'Y-m-d');

			?>
				<div class="col-md-12">
					<h4>Paso <?php echo $numeroPaso + 1; ?>: <?php echo htmlspecialchars((string) $datosIncidencia['username'], ENT_QUOTES); ?>,
						el <?php echo htmlspecialchars((string) $datosIncidencia['fecha_creacion'], ENT_QUOTES); ?>
						<?php echo isset($usuarioSelect['id']) ? '— la pasa a ' . htmlspecialchars((string) $usuarioSelect['username'], ENT_QUOTES) : ''; ?>
						— la tuvo <?php echo $diasPaso; ?> días</h4>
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
									<strong>Asigna a:</strong><br>
									<input type="text" id="usuarioAsig" name="usuarioAsig" value="<?php echo htmlspecialchars((string) $usuarioSelect['username'], ENT_QUOTES); ?>" size="10" readonly>
								</div>
							<?php
							}
							?>
							<?php if ($documentoPaso !== null) { ?>
								<div class="col-md-12">
									<strong>Documento:</strong>
									<?php echo $documentoPaso['enlace'] === null
										? htmlspecialchars($documentoPaso['nombre'], ENT_QUOTES)
										: '<a href="' . $HostNombre . '/' . htmlspecialchars($documentoPaso['enlace'], ENT_QUOTES) . '">' . htmlspecialchars($documentoPaso['nombre'], ENT_QUOTES) . '</a>'; ?>
								</div>
							<?php } ?>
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
