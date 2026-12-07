<?php
// @ Objetivo
// Contar una hoja de conteo desde el móvil, producto a producto: una tarjeta por producto, que se guarda al momento.
// Hace falta la acción Contar de la hoja, y la hoja en creación o en conteo. Deslizar a la izquierda salta el producto
// y a la derecha vuelve al anterior; ningún gesto guarda.
include_once './../../inicial.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once './clases/ClaseHojasConteo.php';
$Controler = new ControladorComun;
$CHojas = new ClaseHojasConteo();
$idHoja = isset($_GET['id']) ? (int) $_GET['id'] : 0;
// Si la base no deja leer la hoja, se enseña el aviso en lugar de la hoja.
$avisoLectura = '';
$hoja = $CHojas->hoja($idHoja);
if (isset($hoja['error'])) {
    $avisoLectura = $hoja['error'];
    $hoja = null;
}
$vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
$puedeContar = isset($ClasePermisos) && $ClasePermisos->getAccion('Contar', $vistaHoja) == 1;
$sePuedeContar = $hoja !== null && $puedeContar
    && in_array($hoja['estado'], array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO), true);
?>
<!DOCTYPE html>
<html>

<head>
    <?php include './../../head.php'; ?>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/funciones.js'); ?>"></script>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>
    <div class="container">
        <?php if ($avisoLectura !== '') { ?>
            <?php echo $avisoLectura; ?>
        <?php } elseif ($hoja === null) { ?>
            <?php echo $CHojas->montarAdvertencia('warning', 'No existe esa hoja de conteo.', 'OK'); ?>
        <?php } elseif (!$sePuedeContar) { ?>
            <a href="hojaConteo.php?id=<?php echo (int) $hoja['id']; ?>">Volver a la hoja</a>
            <?php echo $CHojas->montarAdvertencia('warning', 'No se puede contar esta hoja desde aquí: hace falta el permiso de contar y que la hoja esté en creación o en conteo.', 'OK'); ?>
        <?php } else { ?>
            <h4 class="text-center">Hoja de conteo nº <?php echo (int) $hoja['id']; ?></h4>
            <p class="text-center"><a href="hojaConteo.php?id=<?php echo (int) $hoja['id']; ?>&accion=editar">Ver la hoja</a></p>
            <div id="avisoHojaConteo"></div>
            <p id="etiquetaGestoMovil" class="text-center text-muted" style="height:1.5em"></p>
            <div id="tarjetaMovil" class="text-center" style="touch-action: pan-y"></div>
            <script>
                // El gesto se mide de un extremo a otro de la tarjeta y la tarjeta sigue al dedo; ningún gesto guarda.
                var tarjeta = document.getElementById('tarjetaMovil');
                tarjeta.addEventListener('touchstart', function (e) {
                    empezarGestoConteoMovil(e.changedTouches[0].clientX, e.changedTouches[0].clientY, e.target);
                });
                tarjeta.addEventListener('touchmove', function (e) {
                    moverGestoConteoMovil(e.changedTouches[0].clientX, e.changedTouches[0].clientY);
                });
                tarjeta.addEventListener('touchend', function (e) {
                    soltarGestoConteoMovil(e.changedTouches[0].clientX, e.changedTouches[0].clientY);
                });
                tarjeta.addEventListener('touchcancel', cancelarGestoConteoMovil);
                entrarConteoMovil(<?php echo (int) $hoja['id']; ?>);
            </script>
        <?php } ?>
    </div>
    <?php // La ventana de las preguntas, y los avisos y la tarjeta de la hoja
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
    include $URLCom . '/plugins/modal/ventanaModal.php';
    include $URLCom . '/modulos/mod_producto/template/view_avisosHojaConteo.php';
    ?>
</body>

</html>
