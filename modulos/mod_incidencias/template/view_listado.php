<?php
// @ Objetivo:
// Pintar el listado de incidencias. Todo llega preparado desde ListadoIncidencias.php: aquí no se calcula ni se
// consulta nada.
?>
<!DOCTYPE html>
<html>

<head>
	<?php include_once $URLCom . '/head.php'; ?>
</head>

<body>
	<script src="<?php echo $HostNombre; ?>/modulos/mod_incidencias/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_incidencias/funciones.js'); ?>"></script>
	<script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
	<script type="text/javascript">
		<?php echo 'var configuracion=' . json_encode($configuracion) . ';'; ?>
	</script>
	<?php
	include_once $URLCom . '/modulos/mod_menu/menu.php';
	foreach ($avisos as $aviso) {
		echo '<div class="alert alert-' . $aviso['tipo'] . '">' . htmlspecialchars($aviso['mensaje'], ENT_QUOTES) . '</div>';
	}
	if ($puedeVer) {
	?>
		<div class="container">
			<div class="row">
				<div class="col-md-12 text-center">
					<h2> Listado de incidencias </h2>
				</div>
				<nav class="col-sm-3">
					<h4> Opciones generales</h4>
					<ul class="nav nav-pills nav-stacked">
						<?php if ($puedeCrear) { ?>
							<li><a onclick="abrirModalIndicencia('<?php echo $dedonde; ?>' , configuracion);">Añadir</a></li>
						<?php } ?>
						<?php if ($puedeModificar) { ?>
							<li><a href="#section2" onclick="metodoClick('Ver','incidencia');" ;>Modificar</a></li>
						<?php } ?>
					</ul>
					<h4> Ver</h4>
					<?php
					foreach ($vistas as $clave => $nombre) {
						// La vista elegida, marcada
						$clase = $clave === $vista ? 'btn btn-primary' : 'btn btn-default';
						echo '<a class="' . $clase . '" href="./ListadoIncidencias.php?vista=' . $clave . '">' . $nombre . '</a> ';
					}
					?>
				</nav>


				<div class="col-md-9">
					<p>
						-Incidencias encontradas BD local filtrados:
						<?php echo $CantidadRegistros; ?>
					</p>
					<?php echo $htmlPG; ?>
					<div class="row">
						<div class="col-md-6">
							<?php echo $htmlBuscar; ?>
						</div>
						<div class="col-md-6 text-right">
							<?php echo $htmlFiltrar; ?>
						</div>
					</div>

					<div>
						<table class="table table-bordered table-hover">
							<thead>
								<tr>
									<th></th>

									<th>Nª INCIDENCIA</th>
									<th>FECHA</th>
									<th>DE QUÉ VA</th>
									<th>DE DONDE</th>
									<th>RESPONSABLE</th>
									<th>ESTADO</th>
									<th>DÍAS</th>
									<th>DÍAS CON ÉL</th>
									<th>DOCUMENTOS</th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ($incidencias as $fila => $incidencia) {
								?>
									<tr>
										<td class="rowUsuario"><input type="checkbox" name="checkUsu<?php echo $fila + 1; ?>" value="<?php echo $incidencia['num_incidencia']; ?>">
										<td><?php echo $incidencia['num_incidencia']; ?>
											<?php
											// Cuántas anotaciones tiene
											if ((int) $incidencia['anotaciones'] > 1) {
											?>
												<div style="float:right">
													<a class="glyphicon glyphicon-envelope"></a> <?php echo (int) $incidencia['anotaciones']; ?>
												</div>
											<?php
											}

											?>
										</td>
										<td><?php echo $incidencia['dia']; ?></td>
										<td><?php echo htmlspecialchars((string) $incidencia['asunto'], ENT_QUOTES); ?></td>
										<td><?php echo htmlspecialchars((string) $incidencia['dedonde'], ENT_QUOTES); ?></td>
										<td><?php echo htmlspecialchars((string) $incidencia['responsable'], ENT_QUOTES); ?></td>
										<td><?php echo htmlspecialchars((string) $incidencia['estado'], ENT_QUOTES); ?></td>
										<td><?php echo (int) $incidencia['dias']; ?></td>
										<td><?php echo (int) $incidencia['diasConEl']; ?></td>
										<td>
											<?php
											// Sus documentos, cada uno con su enlace
											foreach ($incidencia['documentos'] as $documento) {
												if ($documento['enlace'] === null) {
													echo htmlspecialchars($documento['nombre'], ENT_QUOTES) . '<br>';
												} else {
													echo '<a href="' . $HostNombre . '/' . htmlspecialchars($documento['enlace'], ENT_QUOTES) . '">' . htmlspecialchars($documento['nombre'], ENT_QUOTES) . '</a><br>';
												}
											}
											?>
										</td>
									</tr>
								<?php
								}

								?>
							</tbody>
						</table>
					</div>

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
