<?php
// @ Objetivo
// La configuración de las hojas de conteo de este local: la web y la clave de las imágenes, los minutos de la reserva al
// contar desde el móvil, el cliente del consumo interno, el máximo de aplicados abiertos y los «qué pasó» predefinidos. Se guarda en la base de datos del local, no en parametros.xml.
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
$causasConfiguracion = $CHojas->causasParaDocumentar();
// Si la base no deja leer la configuración, se enseña el aviso y no el formulario: guardarlo vacío la borraría.
$avisoLectura = '';
foreach (array($configuracion, $causasConfiguracion) as $lectura) {
    if (isset($lectura['error'])) {
        $avisoLectura = $lectura['error'];
    }
}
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
        <?php if ($avisoLectura !== '') { ?>
            <?php echo $avisoLectura; ?>
        <?php } else { ?>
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
                    <div class="col-md-6 form-group">
                        <label for="preguntar_ceros_pedido">Preguntar por los productos de peso a 0 al guardar un pedido:</label>
                        <select class="form-control" name="preguntar_ceros_pedido" id="preguntar_ceros_pedido">
                            <option value="1"<?php echo (int) $configuracion['preguntar_ceros_pedido'] === 1 ? ' selected' : ''; ?>>Sí</option>
                            <option value="0"<?php echo (int) $configuracion['preguntar_ceros_pedido'] === 0 ? ' selected' : ''; ?>>No</option>
                        </select>
                        <small>Con «No», al guardar un pedido no sale la ventana de los productos de peso a 0: la hoja de 0 se crea a mano desde la lista de hojas.</small>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="reconteo_dias">Días del reconteo:</label>
                        <input type="number" class="form-control" name="reconteo_dias" id="reconteo_dias" min="1" max="90" value="<?php echo (int) $configuracion['reconteo_dias']; ?>" />
                        <small>De 1 a 90. «Reconteo» en la lista de hojas, sin hojas marcadas, busca las diferencias de estos últimos días; se puede cambiar en la ventana.</small>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="reconteo_productos">Productos del reconteo:</label>
                        <input type="number" class="form-control" name="reconteo_productos" id="reconteo_productos" min="1" max="200" value="<?php echo (int) $configuracion['reconteo_productos']; ?>" />
                        <small>De 1 a 200. Los productos que entran como mucho en ese reconteo, los más recientes; se puede cambiar en la ventana.</small>
                    </div>
                    <div class="col-md-12 form-group">
                        <label>«Qué pasó» predefinidos al documentar aplicados:</label>
                        <small>Cada fila es una opción de la lista de aplicados abiertos. Con una causa asociada, al elegirla la causa queda fija; sin causa, se elige al documentar. Para quitar una opción, vacía su fila. Hasta 20.</small>
                        <?php
                        $filasQuePaso = $configuracion['que_paso'];
                        $enBlanco = min(3, max(0, 20 - count($filasQuePaso)));
                        for ($i = 0; $i < $enBlanco; $i++) {
                            $filasQuePaso[] = array('id' => '', 'texto' => '', 'causa' => '', 'causa_valida' => true);
                        }
                        foreach ($filasQuePaso as $i => $fila) { ?>
                            <div class="row" style="margin-top:4px">
                                <div class="col-md-6">
                                    <input type="hidden" name="que_paso[<?php echo $i; ?>][id]" value="<?php echo escapar((string) $fila['id']); ?>" />
                                    <input type="text" class="form-control" name="que_paso[<?php echo $i; ?>][texto]" maxlength="100" placeholder="Qué pasó" value="<?php echo escapar($fila['texto']); ?>" />
                                </div>
                                <div class="col-md-6">
                                    <select class="form-control" name="que_paso[<?php echo $i; ?>][causa]">
                                        <option value="">Sin causa asociada: se elige al documentar</option>
                                        <?php foreach ($causasConfiguracion as $causa) { ?>
                                            <option value="<?php echo escapar($causa['valor']); ?>"<?php echo $causa['valor'] === $fila['causa'] ? ' selected' : ''; ?>><?php echo escapar($causa['texto']); ?></option>
                                        <?php } ?>
                                        <?php if (!$fila['causa_valida']) { ?>
                                            <option value="<?php echo escapar($fila['causa']); ?>" selected>Esta causa ya no vale: elige otra o quítala</option>
                                        <?php } ?>
                                    </select>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </form>
        <?php } ?>
    </div>
</body>

</html>
