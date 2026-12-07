<?php
// @ Objetivo
// La configuración de las hojas de conteo de este local: la web y la clave de las imágenes, los minutos de la reserva al
// contar desde el móvil, el cliente del consumo interno, el máximo de aplicados abiertos y los «qué pasó» predefinidos. Se guarda en la base de datos del local, no en parametros.xml.
// La clave de la web nunca se enseña: solo se escribe una nueva o se quita. Prepara los datos; el HTML está en
// template/view_configuracionConteo.php.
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
    $testigo = '';
    if (isset($_POST['testigo'])) {
        $testigo = (string) $_POST['testigo'];
    }
    $CTestigo = new ClaseTestigo();
    if (!$CTestigo->gastar('conteo_configuracion', $testigo)) {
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
$CTestigoPantalla = new ClaseTestigo();
$testigoConfiguracion = $CTestigoPantalla->crear('conteo_configuracion');
// El aviso del guardado, compuesto
$avisoGuardado = '';
if ($aviso !== '') {
    $avisoGuardado = $CHojas->montarAdvertencia($tipoAviso, escapar($aviso), 'OK');
}
// Los «qué pasó» guardados y, para añadir, hasta tres filas en blanco sin pasar de 20
$filasQuePaso = array();
$textoConsumoInterno = '';
if ($avisoLectura === '') {
    $filasQuePaso = $configuracion['que_paso'];
    $enBlanco = min(3, max(0, 20 - count($filasQuePaso)));
    for ($i = 0; $i < $enBlanco; $i++) {
        $filasQuePaso[] = array('id' => '', 'texto' => '', 'causa' => '', 'causa_valida' => true);
    }
    $textoConsumoInterno = '0: sin consumo interno';
    if ($configuracion['consumo_interno'] > 0) {
        $textoConsumoInterno = $configuracion['nombre_consumo_interno'];
    }
}

include __DIR__ . '/template/view_configuracionConteo.php';
