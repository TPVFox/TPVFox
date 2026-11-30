<?php
// @ Objetivo:
// Pintar la ficha de una incidencia. Todo llega preparado desde incidencia.php: aquí no se calcula ni se consulta
// nada.
?>
<!DOCTYPE html>
<html>

<head>
	<?php include_once $URLCom . '/head.php'; ?>
	<script src="<?php echo $HostNombre; ?>/modulos/mod_incidencias/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_incidencias/funciones.js'); ?>"></script>
	<script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
	<script type="text/javascript">
		<?php echo 'var configuracion=' . json_encode($configuracion) . ';'; ?>
	</script>

</head>

<body>
	<?php
	include_once $URLCom . '/modulos/mod_menu/menu.php';
	foreach ($avisos as $aviso) {
		echo '<div class="alert alert-' . $aviso['tipo'] . '">' . htmlspecialchars($aviso['mensaje'], ENT_QUOTES) . '</div>';
	}
	if ($puedeVer && $esSuya) {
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
				<?php if (empty($pasos)) { ?>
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
								<?php
								foreach ($documentos as $documento) {
									if ($documento['enlace'] === null) {
										echo ' ' . htmlspecialchars($documento['nombre'], ENT_QUOTES);
									} else {
										echo ' <a href="' . $HostNombre . '/' . htmlspecialchars($documento['enlace'], ENT_QUOTES) . '">' . htmlspecialchars($documento['nombre'], ENT_QUOTES) . '</a>';
									}
								}
								?>
							</div>
						<?php } ?>
					</div>
				<?php } ?>
				<!-- Contenedor de incidencia -->
				<?php
				foreach ($pasos as $numeroPaso => $paso) {
				?>
					<div class="col-md-12">
						<h4>Paso <?php echo $numeroPaso + 1; ?>: <?php echo htmlspecialchars((string) $paso['username'], ENT_QUOTES); ?>,
							el <?php echo htmlspecialchars((string) $paso['fecha_creacion'], ENT_QUOTES); ?>
							<?php if (isset($paso['pasaA']['id'])) { ?>— la pasa a <?php echo htmlspecialchars((string) $paso['pasaA']['username'], ENT_QUOTES); ?><?php } ?>
							— la tuvo <?php echo $paso['dias']; ?> días</h4>
							<div class="col-md-6">
								<div class="col-md-4">
									<strong>Estado:</strong><br>
									<input type="text" id="Estado" name="Estado" value="<?php echo htmlspecialchars((string) $paso['estado'], ENT_QUOTES); ?>" size="10" readonly>
								</div>

								<div class="col-md-4">
									<strong>Desde donde:</strong><br>
									<input type="text" id="dedonde" name="dedonde" value="<?php echo htmlspecialchars((string) $paso['dedonde'], ENT_QUOTES); ?>" size="15" readonly>
								</div>

								<?php if (isset($paso['pasaA']['id'])) { ?>
									<div class="col-md-4">
										<strong>Asigna a:</strong><br>
										<input type="text" id="usuarioAsig" name="usuarioAsig" value="<?php echo htmlspecialchars((string) $paso['pasaA']['username'], ENT_QUOTES); ?>" size="10" readonly>
									</div>
								<?php } ?>
								<?php if ($paso['documento'] !== null) { ?>
									<div class="col-md-12">
										<strong>Documento:</strong>
										<?php
										if ($paso['documento']['enlace'] === null) {
											echo htmlspecialchars($paso['documento']['nombre'], ENT_QUOTES);
										} else {
											echo '<a href="' . $HostNombre . '/' . htmlspecialchars($paso['documento']['enlace'], ENT_QUOTES) . '">' . htmlspecialchars($paso['documento']['nombre'], ENT_QUOTES) . '</a>';
										}
										?>
									</div>
								<?php } ?>
							</div>
							<div class="col-md-6">
								<div class="col-md-12">
									<strong>Creado por :</strong><br>
									<input type="text" id="usuario" name="usuario" value="<?php echo htmlspecialchars((string) $paso['username'], ENT_QUOTES); ?>" size="10" readonly>
								</div>
								<div class="col-md-12">
									<strong>Mensaje:</strong><br>
									<textarea rows="4" cols="60" readonly><?php echo htmlspecialchars((string) $paso['mensaje'], ENT_QUOTES); ?></textarea>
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
	<?php
		echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
		include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
	}
	?>
</body>

</html>
