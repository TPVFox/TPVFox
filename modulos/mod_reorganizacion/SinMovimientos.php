<?php

include_once './../../inicial.php';
include_once $URLCom . '/controllers/parametros.php';
include_once $URLCom . '/plugins/paginacion/ClasePaginacion.php';
include_once $URLCom . '/modulos/mod_proveedor/funciones.php';
include_once $URLCom . '/modulos/mod_reorganizacion/funciones.php';
include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseSinMovimientos.php';

// @ Objetivo
// El listado de los productos, clientes o proveedores sin movimientos en el año, con lo que se hará a cada uno
// según lo respondido. Buscar no cambia nada: deja en la sesión lo que se enseñó y los marcados, con el número de
// la búsqueda, para que valgan al pasar de página y al aplicar.

if ($ClasePermisos->getAccion('ver') != 1) {
    header('Location: ' . $HostNombre . '/index.php');
    exit;
}

$CSinMovimientos = new ClaseSinMovimientos();
$puedeAplicar = $ClasePermisos->getAccion('Aplicar') == 1;
$puedeEliminar = puedeLimpiarProveedor($ClasePermisos, $Usuario);
$respuestas = respuestasSinMovimientos($_GET);
$avisos = array();
$filas = array();

$comprobacion = $CSinMovimientos->comprobarRespuestas($respuestas, $puedeEliminar);
if ($comprobacion['ok']) {
    $encontrados = $CSinMovimientos->buscar($respuestas, $Tienda, proveedorDelCierreDeStock($URLCom));
    if (isset($encontrados['error'])) {
        $avisos[] = $encontrados['error'];
    } else {
        $filas = $encontrados['datos'];
    }
} else {
    $avisos[] = $CSinMovimientos->montarAdvertencia('warning', $comprobacion['motivo'], 'OK');
}

// Al pasar de página se sigue con la misma búsqueda y sus marcados; si no, empieza otra
$busqueda = '';
if (isset($_GET['busqueda'])) {
    $busqueda = $_GET['busqueda'];
}
if (!isset($_SESSION['sinMovimientos']) || $_SESSION['sinMovimientos']['busqueda'] !== $busqueda
    || $_SESSION['sinMovimientos']['respuestas'] !== $respuestas) {
    $busqueda = empezarBusquedaSinMovimientos($respuestas, $filas);
}
$marcados = $_SESSION['sinMovimientos']['marcados'];

$NPaginado = new PluginClasePaginacion(__FILE__);
$NPaginado->AnahadirLinkBase(escapar(http_build_query($respuestas + array('busqueda' => $busqueda)) . '&'));
$NPaginado->SetCantidadRegistros(count($filas));
$htmlPG = $NPaginado->htmlPaginado();
$filasPagina = array_slice($filas, $NPaginado->GetDesde(), $NPaginado->GetLimite());
?>
<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_reorganizacion/sinMovimientos.js?v=<?php echo filemtime(__DIR__ . '/sinMovimientos.js'); ?>"></script>
</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    include __DIR__ . '/template/view_sin_movimientos.php';
    ?>
</body>

</html>
