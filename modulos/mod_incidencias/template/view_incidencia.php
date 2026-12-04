<?php
// @ Objetivo:
// Pintar la ficha de una incidencia: la cabecera en un panel y cada paso en su tarjeta. Todo llega preparado desde
// incidencia.php: aquí no se calcula ni se consulta nada.
?>
<!DOCTYPE html>
<html>

<head>
	<?php include_once $URLCom . '/head.php'; ?>
	<link rel="stylesheet" href="<?php echo $HostNombre; ?>/modulos/mod_incidencias/css/mod_incidencias.css?v=<?php echo filemtime($URLCom . '/modulos/mod_incidencias/css/mod_incidencias.css'); ?>">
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
		<div class="container vista-incidencia">
			<h2 class="titulo-incidencia">Datos de la incidencia Nº <?php echo $id; ?></h2>
			<div class="row">
				<div class="col-md-2 acciones-incidencia">
					<a href="./ListadoIncidencias.php" class="btn btn-default btn-block">Volver atrás</a>
					<?php if ($puedeResponder) { ?>
						<a class="btn btn-primary btn-block" role="button" onclick="abrirModalIndicencia('<?php echo $dedonde; ?>' , configuracion, <?php echo $id; ?>);">Responder incidencia</a>
					<?php } ?>
				</div>
				<div class="col-md-10">
					<?php if (empty($pasos)) { ?>
						<div class="alert alert-warning">No existe esa incidencia.</div>
					<?php } else { ?>
						<?php if (!empty($cabecera)) { ?>
							<!-- La incidencia: su estado y su responsable de ahora, y quién la abrió y cuándo -->
							<div class="panel panel-default" id="cabeceraIncidencia">
								<div class="panel-heading"><strong>Información general</strong></div>
								<div class="panel-body">
									<div class="row">
										<div class="col-sm-3">
											<strong>Estado</strong><br>
											<span class="label <?php echo $cabecera['claseEstado']; ?>" id="estadoIncidencia"><?php echo htmlspecialchars((string) $cabecera['estado'], ENT_QUOTES); ?></span>
										</div>
										<div class="col-sm-3">
											<strong>Responsable</strong>
											<p id="responsableIncidencia"><?php echo htmlspecialchars((string) $cabecera['responsable'], ENT_QUOTES); ?></p>
										</div>
										<div class="col-sm-3">
											<strong>Abierta por</strong>
											<p id="creadaPor"><?php echo htmlspecialchars((string) $cabecera['creadaPor'], ENT_QUOTES); ?></p>
										</div>
										<div class="col-sm-3">
											<strong>Fecha</strong>
											<p id="fechaIncidencia"><?php echo $cabecera['fecha']; ?></p>
										</div>
									</div>
									<?php if (!empty($documentos)) { ?>
										<!-- Sus documentos, cada uno con su enlace -->
										<div class="row">
											<div class="col-sm-12"><strong>Documentos:</strong>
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
										</div>
									<?php } ?>
								</div>
							</div>
						<?php } ?>
						<!-- Cada anotación es un paso -->
						<div class="panel panel-default">
							<div class="panel-heading"><strong>Historial de la incidencia</strong></div>
							<div class="panel-body">
								<ol class="historial-incidencia" aria-label="Historial de la incidencia">
									<?php foreach ($pasos as $numeroPaso => $paso) { ?>
										<li class="paso-incidencia">
											<h4>Paso <?php echo $numeroPaso + 1; ?>: <span class="pasoUsuario"><?php echo htmlspecialchars((string) $paso['username'], ENT_QUOTES); ?></span> <span class="label <?php echo $paso['claseEstado']; ?> pasoEstado"><?php echo htmlspecialchars((string) $paso['estado'], ENT_QUOTES); ?></span></h4>
											<p class="paso-cuando"><?php echo $paso['cuando']; ?><?php if (isset($paso['pasaA']['id'])) { ?> · la pasa a <span class="pasoAsignado"><?php echo htmlspecialchars((string) $paso['pasaA']['username'], ENT_QUOTES); ?></span><?php } ?> · la tuvo <?php echo $paso['dias']; ?> días</p>
											<div class="row">
												<div class="col-sm-6"><strong>Desde:</strong> <?php echo htmlspecialchars((string) $paso['dedonde'], ENT_QUOTES); ?></div>
												<?php if ($paso['documento'] !== null) { ?>
													<div class="col-sm-6"><strong>Documento:</strong>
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
											<div class="mensaje-incidencia"><?php echo htmlspecialchars((string) $paso['mensaje'], ENT_QUOTES); ?></div>
										</li>
									<?php } ?>
								</ol>
							</div>
						</div>
					<?php } ?>
				</div>
			</div>
		</div>
	<?php
		echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
		include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
	}
	?>
</body>

</html>
