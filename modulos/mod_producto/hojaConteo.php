<?php
// @ Objetivo
// La hoja de conteo, como un documento: la cabecera y sus productos. Según su estado:
//   En creación -> se quitan productos con la papelera, y «Empezar conteo».
//   En conteo   -> se pone lo contado de cada producto («No queda» es 0) y la hora de fin; Guardar y
//                  «Dar por terminada».
//   Contada     -> todo en solo lectura, con la diferencia de cada producto.
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/funciones.php';
include_once './clases/ClaseHojasConteo.php';
$CHojas = new ClaseHojasConteo();
$idHoja = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$hoja = $CHojas->hoja($idHoja);
$productos = $hoja === null ? array() : $CHojas->productos($idHoja);
$vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
$puedeCrear = isset($ClasePermisos) && $ClasePermisos->getAccion('Crear', $vistaHoja) == 1;
$puedeContar = isset($ClasePermisos) && $ClasePermisos->getAccion('Contar', $vistaHoja) == 1;
$enCreacion = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CREACION;
$enConteo = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CONTEO;
// Las familias, en el árbol que usa el filtro del listado de productos.
$arbolFamilias = ($enCreacion && $puedeCrear) ? selectFamilias(0, '', array(), $BDTpv) : array();

// La diferencia, con palabras: «Faltan 2», «Sobran 1» o «Coincide».
function textoDiferenciaHojaConteo($diferencia)
{
    if ($diferencia === null) {
        return '';
    }
    $diferencia = (float) $diferencia;
    if (abs($diferencia) < 0.0005) {
        return 'Coincide';
    }
    $cantidad = rtrim(rtrim(number_format(abs($diferencia), 3, ',', ''), '0'), ',');
    return ($diferencia < 0 ? 'Faltan ' : 'Sobran ') . $cantidad;
}
?>
<!DOCTYPE html>
<html>

<head>
    <?php include './../../head.php'; ?>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>
    <div class="container">
        <div class="row">
            <div class="col-md-12 text-center">
                <h2> Hoja de conteo <?php echo $hoja === null ? '' : 'nº ' . (int) $hoja['id']; ?></h2>
            </div>
            <div class="col-md-12">
                <a href="ListaArticulosRegularizacion.php">Volver a las hojas de conteo</a>
            </div>
            <?php if ($hoja === null) { ?>
                <div class="col-md-12">
                    <div class="alert alert-warning">No existe esa hoja de conteo.</div>
                </div>
            <?php } else { ?>
                <div class="col-md-12">
                    <p>
                        <strong>Estado:</strong> <?php echo htmlspecialchars($hoja['estado']); ?> ·
                        <strong>Tipo:</strong> <?php echo htmlspecialchars($hoja['tipoConteo']); ?> ·
                        <strong>Creada:</strong> <?php echo htmlspecialchars((string) $hoja['Fecha']); ?> ·
                        <strong>Inicio del conteo:</strong> <?php echo htmlspecialchars((string) $hoja['fechaInicio']); ?>
                    </p>
                    <div id="avisoHojaConteo"></div>
                    <?php if ($enConteo && $puedeContar) { ?>
                        <p>
                            <label for="fechaFinalHojaConteo">Fin del conteo:</label>
                            <input type="datetime-local" id="fechaFinalHojaConteo"
                                value="<?php echo $hoja['fechaFinal'] === null ? '' : htmlspecialchars(str_replace(' ', 'T', substr($hoja['fechaFinal'], 0, 16))); ?>">
                        </p>
                    <?php } else { ?>
                        <p><strong>Fin del conteo:</strong> <?php echo htmlspecialchars((string) $hoja['fechaFinal']); ?></p>
                    <?php } ?>
                </div>
                <?php if ($enCreacion && $puedeCrear) { ?>
                    <!-- Añadir productos, con el método de la hoja de conteo de informes -->
                    <div class="col-md-12">
                        <div class="panel panel-default">
                            <div class="panel-heading">Añadir productos</div>
                            <div class="panel-body form-inline">
                                <label for="familiaHojaConteo">Familia</label>
                                <select class="form-control input-sm" id="familiaHojaConteo">
                                    <option value="0">—</option>
                                    <?php foreach ($arbolFamilias as $familia) { ?>
                                        <option value="<?php echo (int) $familia['id']; ?>"><?php echo htmlspecialchars($familia['name']); ?></option>
                                    <?php } ?>
                                </select>
                                <label for="idsHojaConteo">o identificadores</label>
                                <input type="text" class="form-control input-sm" id="idsHojaConteo" placeholder="12, 15, 40">
                                <label><input type="checkbox" id="soloActivosHojaConteo" checked> Solo activos</label>
                                <button type="button" class="btn btn-sm btn-primary" onclick="anadirProductosHojaConteo(<?php echo (int) $hoja['id']; ?>)">Añadir a la hoja</button>
                            </div>
                        </div>
                    </div>
                <?php } ?>
                <div class="col-md-12">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Producto</th>
                                <th>Por qué se cuenta</th>
                                <th>Stock en el programa</th>
                                <th>Contado</th>
                                <th>Diferencia</th>
                                <th></th>
                            </tr>
                        </thead>
                        <?php foreach ($productos as $producto) { ?>
                            <tr>
                                <td><?php echo (int) $producto['idArticulo']; ?></td>
                                <td><?php echo htmlspecialchars($producto['articulo_name']); ?></td>
                                <td><?php echo htmlspecialchars((string) $producto['porQue']); ?></td>
                                <td><?php echo $producto['stockActual'] === null ? '' : number_format((float) $producto['stockActual'], 2, ',', ''); ?></td>
                                <?php if ($enConteo && $puedeContar) { ?>
                                    <td>
                                        <input type="text" size="8" class="contadoHojaConteo" name="contado[<?php echo (int) $producto['id']; ?>]"
                                            data-linea="<?php echo (int) $producto['id']; ?>"
                                            value="<?php echo $producto['stockFinal'] === null ? '' : htmlspecialchars((string) (float) $producto['stockFinal']); ?>">
                                        <button type="button" class="btn btn-xs btn-default" onclick="noQuedaHojaConteo(<?php echo (int) $producto['id']; ?>)">No queda</button>
                                    </td>
                                <?php } else { ?>
                                    <td><?php echo $producto['stockFinal'] === null ? '' : number_format((float) $producto['stockFinal'], 2, ',', ''); ?></td>
                                <?php } ?>
                                <td><?php echo htmlspecialchars(textoDiferenciaHojaConteo($producto['stockModif'])); ?></td>
                                <td>
                                    <?php if ($enCreacion && $puedeCrear) { ?>
                                        <a class="glyphicon glyphicon-trash" title="Quitar de la hoja"
                                            onclick="quitarProductoHojaConteo(<?php echo (int) $hoja['id']; ?>, <?php echo (int) $producto['id']; ?>)"></a>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </table>
                </div>
                <div class="col-md-12">
                    <?php if (count($productos) > 0) { ?>
                        <button type="button" class="btn btn-default" onclick="imprimirHojaConteo('normal')">Imprimir hoja</button>
                        <button type="button" class="btn btn-default" onclick="imprimirHojaConteo('ciega')">Imprimir hoja ciega</button>
                        <script>var idsProductosHojaConteo = '<?php echo implode(',', array_map('intval', array_column($productos, 'idArticulo'))); ?>';</script>
                    <?php } ?>
                    <?php if ($enCreacion && $puedeContar) { ?>
                        <button type="button" class="btn btn-primary" onclick="empezarHojaConteo(<?php echo (int) $hoja['id']; ?>)">Empezar conteo</button>
                    <?php } ?>
                    <?php if ($enConteo && $puedeContar) { ?>
                        <button type="button" class="btn btn-primary" onclick="guardarHojaConteo(<?php echo (int) $hoja['id']; ?>, false)">Guardar</button>
                        <button type="button" class="btn btn-success" onclick="guardarHojaConteo(<?php echo (int) $hoja['id']; ?>, true)">Dar por terminada</button>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </div>
</body>

</html>
