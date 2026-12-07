<?php
// @ Objetivo
// Pintar la hoja de conteo con tarjetas. Todo llega preparado desde hojaConteoMovil.php: aquí no se calcula ni se
// consulta nada. Con $avisoPagina, solo el aviso; si no, la tarjeta, que monta funciones.js.
?>
<!DOCTYPE html>
<html>

<head>
    <?php include $URLCom . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo $HostNombre; ?>/modulos/mod_producto/css/mod_producto.css?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/css/mod_producto.css'); ?>">
    <script src="<?php echo $HostNombre; ?>/controllers/global.js?v=<?php echo filemtime($URLCom . '/controllers/global.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_producto/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_producto/funciones.js'); ?>"></script>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>
    <div class="container">
        <?php if ($avisoPagina !== '') { ?>
            <?php if ($hoja !== null) { ?>
                <a href="hojaConteo.php?id=<?php echo (int) $hoja['id']; ?>">Volver a la hoja</a>
            <?php } ?>
            <?php echo $avisoPagina; ?>
        <?php } else { ?>
            <h4 class="text-center">Hoja de conteo nº <?php echo (int) $hoja['id']; ?></h4>
            <p class="text-center"><a href="hojaConteo.php?id=<?php echo (int) $hoja['id']; ?>&accion=editar">Ver la hoja</a></p>
            <div id="avisoHojaConteo"></div>
            <p id="etiquetaGestoMovil" class="etiquetaGestoMovil text-center text-muted"></p>
            <div id="tarjetaMovil" class="tarjetaMovil text-center"></div>
            <script>
                iniciarGestosConteoMovil();
                entrarConteoMovil(<?php echo (int) $hoja['id']; ?>);
            </script>
        <?php } ?>
    </div>
    <!-- La ventana de las preguntas, y los avisos y la tarjeta de la hoja -->
    <script src="<?php echo $HostNombre; ?>/plugins/modal/func_modal.js?v=<?php echo filemtime($URLCom . '/plugins/modal/func_modal.js'); ?>"></script>
    <?php include $URLCom . '/plugins/modal/ventanaModal.php'; ?>
    <?php include $URLCom . '/modulos/mod_producto/template/view_avisosHojaConteo.php'; ?>
</body>

</html>
