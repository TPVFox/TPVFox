<!DOCTYPE html>
<html>

<head>
	<?php
	include_once("./../../inicial.php");
	include_once $URLCom . '/head.php';
	include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
	include_once $URLCom . '/controllers/Controladores.php';
	include_once($URLCom . '/controllers/parametros.php');
	include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
	$Controler = new ControladorComun;
	$Controler->loadDbtpv($BDTpv);
	$CIncidencia = new ClaseIncidencia($BDTpv);
	// Los permisos: la vista, con la misma comprobación que el menú, y las acciones del listado
	$puedeVer = $ClasePermisos->comprobarPermisos($ClasePermisos->permisos, 'mod_incidencias', 'ListadoIncidencias.php')['permiso'] === 'Ok';
	$vistaListado = array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php');
	$puedeCrear = $ClasePermisos->getAccion('crear', $vistaListado) == 1;
	$puedeModificar = $ClasePermisos->getAccion('modificar', $vistaListado) == 1;

	$ClasesParametros = new ClaseParametros('parametros.xml');
	$parametros = $ClasesParametros->getRoot();
	// Cargamos configuracion modulo tanto de parametros (por defecto) como si existen en tabla modulo_configuracion
	$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');

	$errores = array();
	$dedonde = 'listado Incidencias';
	// La vista del listado. Quien ve todas: todas, las mías sin resolver, las sin asignar o las creadas por mí. El
	// resto, solo las suyas: las mías sin resolver, las creadas por mí o todas las mías
	if ($CIncidencia->puedeVerTodas($ClasePermisos)) {
		$vistas = array('todas' => 'Todas', 'mias' => 'Mis incidencias', 'sinasignar' => 'Sin asignar', 'creadas' => 'Creadas por mí');
		$vistaPorDefecto = 'todas';
	} else {
		$vistas = array('mias' => 'Mis incidencias', 'creadas' => 'Creadas por mí', 'suyas' => 'Todas las mías');
		$vistaPorDefecto = 'mias';
	}
	$vista = (isset($_GET['vista']) && isset($vistas[$_GET['vista']])) ? $_GET['vista'] : $vistaPorDefecto;
	// --- Inicializamos objteto de Paginado --- //
	$NPaginado = new PluginClasePaginacion(__FILE__);
	$NPaginado->AnahadirLinkBase('vista=' . $vista . '&');
	// Se busca en de qué va la incidencia y en su responsable; se filtra por su estado
	$NPaginado->SetCamposControler(array('t.asunto', 't.responsable'));
	$NPaginado->SetCampoFiltro('t.estado');
	$NPaginado->SetOrderConsulta('t.num_incidencia');
	// --- Ahora contamos registro que hay para es filtro --- //
	$filtro = $NPaginado->GetFiltroWhere('OR');
	$filtroParams = $NPaginado->GetFiltroParams();
	$CantidadRegistros = $CIncidencia->contarListado($vista, $Usuario['id'], $filtro, $filtroParams);
	$NPaginado->SetCantidadRegistros($CantidadRegistros);
	$htmlPG = $NPaginado->htmlPaginado();
	$htmlBuscar = $NPaginado->htmlBuscar();
	$htmlFiltrar = $NPaginado->htmlFiltrar(array_values(ClaseIncidencia::ESTADOS), 'Filtrar por estado');
	// Buscar y filtrar, en la vista: los formularios la llevan en un campo oculto
	$campoVista = '<input type="hidden" name="vista" value="' . $vista . '">';
	$htmlBuscar = str_replace('name="formBuscar">', 'name="formBuscar">' . $campoVista, $htmlBuscar);
	$htmlFiltrar = str_replace('name="formFiltrar">', 'name="formFiltrar">' . $campoVista, $htmlFiltrar);
	// -- Fin de paginado -- //


	$parametros = $ClasesParametros->getRoot();
	$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
	$configuracion = $Controler->obtenerConfiguracion($conf_defecto, 'mod_incidencias', $Usuario['id']);

	$configuracion = json_decode(json_encode($configuracion), true);
	$configuracion = $configuracion['incidencias'];

	$incidenciasFiltro = $CIncidencia->listado($vista, $Usuario['id'], $filtro, $filtroParams, $NPaginado->GetLimitConsulta());
	if (isset($incidenciasFiltro['error'])) {
		$errores[1] = array(
			'tipo' => 'Danger!',
			'dato' => $incidenciasFiltro['consulta'],
			'class' => 'alert alert-danger',
			'mensaje' => 'ERROR EN LA BASE DE DATOS!'
		);
	}
	?>
</head>

<body>
	<script src="<?php echo $HostNombre; ?>/modulos/mod_incidencias/funciones.js"></script>
	<script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
	<script type="text/javascript">
		<?php echo 'var configuracion=' . json_encode($configuracion) . ';'; ?>
	</script>
	<?php

	//~ include '../../header.php';
	include_once $URLCom . '/modulos/mod_menu/menu.php';
	if (!$puedeVer) {
		// Sin el permiso de la vista, solo el menú y el aviso
		echo '<div class="container"><div class="alert alert-warning">No tiene permiso para ver las incidencias.</div></div></body></html>';
		return;
	}
	//Mostrar los errores que tiene los sql;
	if (isset($errores)) {
		foreach ($errores as $error) {
			echo '<div class="' . $error['class'] . '">'
				. '<strong>' . $error['tipo'] . ' </strong> ' . $error['mensaje'] . ' <br>Sentencia: ' . $error['dato']
				. '</div>';
		}
	}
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
				<?php 	// Mostramos paginacion
				echo $htmlPG;
				?>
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
							$checkUser = 0;
							foreach ($incidenciasFiltro['NItems'] as $incidencia) {
								$checkUser = $checkUser + 1;
								$date = date_create($incidencia['fecha']);
								// Cuántas anotaciones tiene
								$numInci = (int) $incidencia['anotaciones'];
							?>
								<tr>
									<td class="rowUsuario"><input type="checkbox" name="checkUsu<?php echo $checkUser; ?>" value="<?php echo $incidencia['num_incidencia']; ?>">
									<td><?php echo $incidencia['num_incidencia']; ?>
										<?php
										if ($numInci > 1) {
										?>
											<div style="float:right">
												<a class="glyphicon glyphicon-envelope"></a> <?php echo $numInci; ?>
											</div>
										<?php
										}

										?>
									</td>
									<td><?php echo date_format($date, 'Y-m-d'); ?></td>
									<td><?php echo htmlspecialchars((string) $incidencia['asunto'], ENT_QUOTES); ?></td>
									<td><?php echo htmlspecialchars((string) $incidencia['dedonde'], ENT_QUOTES); ?></td>
									<td><?php echo htmlspecialchars((string) $incidencia['responsable'], ENT_QUOTES); ?></td>
									<td><?php echo htmlspecialchars((string) $incidencia['estado'], ENT_QUOTES); ?></td>
									<td><?php echo (int) $incidencia['dias']; ?></td>
									<td><?php echo (int) $incidencia['diasConEl']; ?></td>
									<td>
										<?php
										// Sus documentos, cada uno con su enlace
										foreach ($CIncidencia->documentosDe($incidencia['num_incidencia']) as $documento) {
											echo $documento['enlace'] === null
												? htmlspecialchars($documento['nombre'], ENT_QUOTES) . '<br>'
												: '<a href="' . $HostNombre . '/' . htmlspecialchars($documento['enlace'], ENT_QUOTES) . '">' . htmlspecialchars($documento['nombre'], ENT_QUOTES) . '</a><br>';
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
			<?php // Incluimos paginas modales
			echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
			include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
			// hacemos comprobaciones de estilos
			?>
</body>

</html>
