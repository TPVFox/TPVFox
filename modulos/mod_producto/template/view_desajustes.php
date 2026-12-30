<?php
// @ Objetivo
// Los desajustes: los conteos con diferencia de todos los productos, aplicados o no. Solo se consultan: se aplican desde
// su hoja. La incluye ListaArticulosRegularizacion.php, con $desajustes, $CantidadRegistros, la paginación y los filtros.
?>
<h3> Desajustes </h3>
<p>-Desajustes encontrados: <?php echo (int) $CantidadRegistros; ?></p>
<?php echo $htmlPG; ?>
<div class="row">
    <div class="col-md-6">
        <?php echo $htmlBuscar; ?>
    </div>
    <div class="col-md-6 text-right">
        <?php echo $htmlFiltrar; ?>
    </div>
</div>
<table class="table table-bordered table-hover">
    <thead>
        <tr>
            <th>ID <?php echo $htmlOrdenarId; ?></th>
            <th></th>
            <th>PRODUCTO <?php echo $htmlOrdenarNombre; ?></th>
            <th>FECHA <?php echo $htmlOrdenarFecha; ?></th>
            <th>STOCK</th>
            <th>CONTADO</th>
            <th>DIFERENCIA</th>
            <th>ESTADO</th>
            <th>HOJA</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($desajustes as $desajuste) { ?>
            <tr>
                <td><?php echo (int) $desajuste['idArticulo']; ?></td>
                <td><a class="glyphicon glyphicon-list-alt" title="Ver el mayor" target="_blank" href="DetalleMayor.php?idArticulo=<?php echo (int) $desajuste['idArticulo']; ?>"></a></td>
                <td><?php echo htmlspecialchars((string) $desajuste['articulo_name']); ?></td>
                <td><?php echo htmlspecialchars((string) $desajuste['fecha']); ?></td>
                <td><?php echo cantidadHojaConteo($desajuste['stockActual']); ?></td>
                <td><?php echo cantidadHojaConteo($desajuste['stockFinal']); ?></td>
                <td><?php echo textoDiferenciaHojaConteo($desajuste['diferencia']); ?></td>
                <td><?php echo htmlspecialchars($desajuste['estado']); ?></td>
                <td><a href="hojaConteo.php?id=<?php echo (int) $desajuste['idHoja']; ?>">nº <?php echo (int) $desajuste['idHoja']; ?></a></td>
            </tr>
        <?php } ?>
    </tbody>
</table>
