<?php
// @ Objetivo
// El HTML del listado de los que no tienen movimientos en el año, como el de productos y el de clientes.
// @ Parametros (de SinMovimientos.php)
//      $respuestas, $busqueda, $filas, $filasPagina, $marcados, $htmlPG, $avisos, $puedeAplicar y $puedeEliminar.
$titulosTipo = array('productos' => 'PRODUCTO', 'clientes' => 'CLIENTE', 'proveedores' => 'PROVEEDOR');
$titulosGrupo = array(
    'sinIndicativo' => 'Los que no llevan indicativo',
    'conIndicativo' => 'Los que ya llevan indicativo',
    'conMovimientos' => 'Los que lo llevan y sí han tenido movimientos',
);
?>
<div class="container">
    <div class="row">
        <div class="col-md-12 text-center">
            <h2> Sin movimientos en el año </h2>
        </div>
        <nav class="col-sm-2" id="myScrollspy">
            <h4> Buscar en</h4>
            <ul class="nav nav-pills nav-stacked">
                <?php foreach ($titulosTipo as $tipo => $titulo) { ?>
                    <li<?php if ($tipo === $respuestas['tipo']) { echo ' class="active"'; } ?>><a href="SinMovimientos.php?tipo=<?php echo $tipo; ?>"><?php echo ucfirst($tipo); ?></a></li>
                <?php } ?>
            </ul>
            <?php if ($puedeAplicar && count($filas) > 0) { ?>
                <h4>Marcados <span class="label label-default textoCantidad"><?php echo count($marcados); ?></span></h4>
                <button id="botonAplicarSinMovimientos" class="btn btn-primary" onclick="aplicarSinMovimientos()">Aplicar</button>
            <?php } ?>
        </nav>
        <div class="col-md-10">
            <div id="avisosSinMovimientos"><?php echo implode('', $avisos); ?></div>
            <div id="avisoSinRespuesta" style="display:none"><?php echo $CSinMovimientos->montarAdvertencia('danger', 'El servidor no ha respondido. Vuelve a buscar.', 'OK'); ?></div>
            <form action="./SinMovimientos.php" method="GET" name="formBuscar">
                <input type="hidden" name="tipo" value="<?php echo escapar($respuestas['tipo']); ?>">
                <div class="row">
                    <?php foreach (ClaseSinMovimientos::RESPUESTAS as $grupo => $opciones) { ?>
                        <div class="col-md-4 form-group">
                            <label for="<?php echo $grupo; ?>"><?php echo $titulosGrupo[$grupo]; ?></label>
                            <select id="<?php echo $grupo; ?>" name="<?php echo $grupo; ?>" class="form-control">
                                <?php foreach ($opciones as $valor => $texto) {
                                    if ($valor !== 'eliminar' || ($respuestas['tipo'] === 'proveedores' && $puedeEliminar)) { ?>
                                        <option value="<?php echo $valor; ?>"<?php if ($respuestas[$grupo] === $valor) { echo ' selected'; } ?>><?php echo $texto; ?></option>
                                <?php }
                                } ?>
                            </select>
                        </div>
                    <?php } ?>
                </div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="indicativo">Indicativo que ya llevan</label>
                        <input id="indicativo" type="text" name="indicativo" class="form-control" maxlength="10" value="<?php echo escapar($respuestas['indicativo']); ?>">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="nuevoIndicativo">Indicativo que se pone</label>
                        <input id="nuevoIndicativo" type="text" name="nuevoIndicativo" class="form-control" maxlength="10" value="<?php echo escapar($respuestas['nuevoIndicativo']); ?>">
                        <span class="help-block">Sale en tickets, etiquetas, balanza y web.</span>
                    </div>
                    <div class="col-md-4 form-group">
                        <label>&nbsp;</label><br>
                        <input type="submit" value="buscar">
                    </div>
                </div>
            </form>
            <div id="listaSinMovimientos">
                <input type="hidden" id="busqueda" value="<?php echo escapar($busqueda); ?>">
                <p>
                    -Encontrados:
                    <?php echo count($filas); ?>
                </p>
                <?php echo $htmlPG; ?>
                <table class="table table-bordered table-hover">
                    <thead>
                        <tr>
                            <th><?php if ($puedeAplicar) { ?><input type="checkbox" id="checkUsuTodos" onclick="seleccionarTodo()"><?php } ?></th>
                            <th>ID</th>
                            <th><?php echo $titulosTipo[$respuestas['tipo']] ?? ''; ?></th>
                            <th>QUEDARÁ</th>
                            <?php if ($respuestas['tipo'] === 'productos') { ?>
                                <th>STOCK</th>
                            <?php } ?>
                            <th>ESTADO</th>
                            <th>AVISO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filasPagina as $fila) { ?>
                            <tr>
                                <td class="rowUsuario">
                                    <?php if ($puedeAplicar && $fila['accion'] !== 'nada') { ?>
                                        <input type="checkbox" value="<?php echo $fila['id']; ?>" onclick="marcarSinMovimientos(this)"<?php if (isset($marcados[$fila['id']])) { echo ' checked'; } ?>>
                                    <?php } ?>
                                </td>
                                <td><?php echo $fila['id']; ?></td>
                                <td><?php echo escapar($fila['nombre']); ?></td>
                                <td><?php echo escapar($fila['queda']); ?></td>
                                <?php if ($respuestas['tipo'] === 'productos') { ?>
                                    <td><?php echo number_format($fila['stock'], 2, ',', ''); ?></td>
                                <?php } ?>
                                <td><?php echo escapar($fila['estado']); ?></td>
                                <td><?php echo escapar(implode(' ', $fila['avisos'])); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
