<?php
// @ Objetivo
// La configuración de las hojas de conteo de este local: la web y la clave de las imágenes, los minutos de la reserva al
// contar desde el móvil y el cliente del consumo interno. Se guarda en la base de datos del local, no en parametros.xml.
// La clave de la web nunca se enseña: solo se escribe una nueva o se quita.
include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';

// Solo entra quien tiene sesión y la acción Configurar de la lista de hojas, antes de procesar nada.
$vistaLista = array('modulo' => 'mod_producto', 'vista' => 'ListaArticulosRegularizacion.php');
if (!sesionCorrecta() || !isset($ClasePermisos) || $ClasePermisos->getAccion('Configurar', $vistaLista) != 1) {
    header('Location: ' . $HostNombre . '/index.php');
    exit;
}

include_once './clases/ClaseHojasConteo.php';
include_once $URLCom . '/clases/ClaseTestigo.php';
$CHojas = new ClaseHojasConteo();
$aviso = '';
$tipoAviso = 'success';

if (isset($_POST['accion']) && $_POST['accion'] === 'guardar') {
    $testigo = isset($_POST['testigo']) ? (string) $_POST['testigo'] : '';
    if (!(new ClaseTestigo())->gastar('conteo_configuracion', $testigo)) {
        // Sin el testigo de la pantalla, el guardado no sale de ella: no se guarda nada
        $tipoAviso = 'danger';
        $aviso = 'La petición no es válida: vuelva a abrir la configuración y guarde de nuevo.';
    } else {
        $respuesta = $CHojas->guardarConfiguracionConteo($_POST);
        if ($respuesta['ok']) {
            $aviso = 'Configuración guardada.';
        } else {
            $tipoAviso = 'danger';
            $aviso = 'No se ha guardado nada. ' . $respuesta['error'];
        }
    }
}

$configuracion = $CHojas->configuracionParaPantalla();
$testigoConfiguracion = (new ClaseTestigo())->crear('conteo_configuracion');
?>
<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>
    <div class="container">
        <?php if ($aviso !== '') { ?>
            <div class="alert alert-<?php echo $tipoAviso; ?>"><?php echo escapar($aviso); ?></div>
        <?php } ?>
        <div class="col-md-12 text-center">
            <h2>Configuración de las hojas de conteo</h2>
            <p>Solo para este local.</p>
        </div>
        <form action="ConfiguracionConteo.php" method="POST" name="formConfiguracionConteo" autocomplete="off">
            <input type="hidden" name="accion" value="guardar" />
            <input type="hidden" name="testigo" value="<?php echo escapar($testigoConfiguracion); ?>" />
            <div class="col-md-12">
                <a class="text-right" href="./ListaArticulosRegularizacion.php">Volver Atrás</a>
                <input type="submit" value="Guardar">
            </div>
            <div class="col-md-12">
                <div class="col-md-6 form-group">
                    <label for="imagenes_url">Web de la tienda para las imágenes:</label>
                    <input type="text" class="form-control" name="imagenes_url" id="imagenes_url" value="<?php echo escapar($configuracion['imagenes_url']); ?>" />
                    <small>Por ejemplo https://mitienda.es/index.php. Vacía, las tarjetas salen sin imagen.</small>
                </div>
                <div class="col-md-6 form-group">
                    <label for="imagenes_token">Clave (token) de la web:</label>
                    <input type="password" class="form-control" name="imagenes_token" id="imagenes_token" value="" autocomplete="new-password" />
                    <?php if ($configuracion['hay_token']) { ?>
                        <small>Hay un token guardado. Déjelo vacío para conservarlo.</small>
                        <label><input type="checkbox" name="quitar_token" value="1" /> Quitar el token</label>
                    <?php } else { ?>
                        <small>No hay token guardado: sin él, las tarjetas salen sin imagen.</small>
                    <?php } ?>
                </div>
                <div class="col-md-6 form-group">
                    <label for="reserva_conteo_minutos">Minutos que un producto queda reservado a quien lo cuenta:</label>
                    <input type="number" class="form-control" name="reserva_conteo_minutos" id="reserva_conteo_minutos" min="1" max="240" value="<?php echo (int) $configuracion['reserva_conteo_minutos']; ?>" />
                </div>
                <div class="col-md-6 form-group">
                    <label for="consumo_interno">Número del cliente del consumo interno:</label>
                    <input type="number" class="form-control" name="consumo_interno" id="consumo_interno" min="0" value="<?php echo (int) $configuracion['consumo_interno']; ?>" />
                    <small><?php echo $configuracion['consumo_interno'] > 0 ? escapar($configuracion['nombre_consumo_interno']) : '0: sin consumo interno'; ?>. No puede ser un cliente Especial.</small>
                </div>
                <div class="col-md-6 form-group">
                    <label for="max_aplicados_abiertos">Máximo de aplicados abiertos por producto:</label>
                    <input type="number" class="form-control" name="max_aplicados_abiertos" id="max_aplicados_abiertos" min="0" max="50" value="<?php echo (int) $configuracion['max_aplicados_abiertos']; ?>" />
                    <small>1: un aplicado abierto bloquea el producto hasta que se explique. 2 a 50: el producto admite hasta ese número, pero no se aplica un conteo si ya se aplicó el producto desde que empezó su hoja. 0: sin tope.</small>
                </div>
            </div>
        </form>
    </div>
</body>

</html>
