<?php
// @ Objetivo: devolver la lista de artículos, con su nombre y su idArticulo, para la hoja de conteo rápida:
// ClaseInformes::articulosParaConteo(), que lee también la hoja de conteo al añadir en bloque.
// Parámetros POST:
//   ids_articulos  — string, IDs separados por comas (opcional)
//   id_familia     — int, filtro por familia (opcional)
//   id_subfamilia  — int, filtro por subfamilia (opcional)
//   solo_activos   — '1'|'0', default '1'
include_once $URLCom . '/modulos/mod_informes/clases/ClaseInformes.php';
$respuesta = (new ClaseInformes())->articulosParaConteo(trim($_POST['ids_articulos'] ?? ''), (int) ($_POST['id_familia'] ?? 0),
    (int) ($_POST['id_subfamilia'] ?? 0), ($_POST['solo_activos'] ?? '1') !== '0');
