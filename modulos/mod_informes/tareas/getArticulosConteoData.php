<?php
// @ Objetivo: devolver la lista de artículos, con su nombre y su idArticulo, para la hoja de conteo rápida:
// ClaseInformes::articulosParaConteo(), que lee también la hoja de conteo al añadir en bloque.
// Parámetros POST:
//   ids_articulos  — string, IDs separados por comas (opcional)
//   id_familia     — int, filtro por familia (opcional)
//   id_subfamilia  — int, filtro por subfamilia (opcional)
//   solo_activos   — '1'|'0', default '1'
include_once $URLCom . '/modulos/mod_informes/clases/ClaseInformes.php';
$campos = array('ids_articulos' => '', 'id_familia' => 0, 'id_subfamilia' => 0, 'solo_activos' => '1');
foreach ($campos as $campo => $defecto) {
    if (isset($_POST[$campo])) {
        $campos[$campo] = $_POST[$campo];
    }
}
$soloActivos = $campos['solo_activos'] !== '0';
$CInformes = new ClaseInformes();
$respuesta = $CInformes->articulosParaConteo(trim((string) $campos['ids_articulos']), (int) $campos['id_familia'], (int) $campos['id_subfamilia'], $soloActivos);
