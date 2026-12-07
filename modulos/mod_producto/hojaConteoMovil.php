<?php
// @ Objetivo
// Contar una hoja de conteo desde el móvil, producto a producto: una tarjeta por producto, que se guarda al momento.
// Hace falta la acción Contar de la hoja, y la hoja en creación o en conteo. Deslizar a la izquierda salta el producto
// y a la derecha vuelve al anterior; ningún gesto guarda. Prepara los datos; el HTML está en template/view_hojaConteoMovil.php.
include_once './../../inicial.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once './clases/ClaseHojasConteo.php';
$Controler = new ControladorComun;
$CHojas = new ClaseHojasConteo();
$idHoja = 0;
if (isset($_GET['id'])) {
    $idHoja = (int) $_GET['id'];
}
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
// Sin hoja o sin poder contarla, la página solo enseña su aviso
$avisoPagina = $avisoLectura;
if ($avisoPagina === '' && $hoja === null) {
    $avisoPagina = $CHojas->montarAdvertencia('warning', 'No existe esa hoja de conteo.', 'OK');
} elseif ($avisoPagina === '' && !$sePuedeContar) {
    $avisoPagina = $CHojas->montarAdvertencia('warning', 'No se puede contar esta hoja desde aquí: hace falta el permiso de contar y que la hoja esté en creación o en conteo.', 'OK');
}

include __DIR__ . '/template/view_hojaConteoMovil.php';
