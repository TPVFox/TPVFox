<?php

// @ Objetivo
// Aplicar lo marcado de la búsqueda que está en la sesión. Vuelve a buscar y a decidir: solo se cambia aquel al
// que le sigue tocando lo mismo que se enseñó; de los demás se dice el nombre. Los cambios de nombre y de estado
// van juntos, todos o ninguno; los proveedores que se eliminan, uno a uno, como desde su ficha.
// Usa $CSinMovimientos, $busqueda, $BDTpv, $Tienda, $Usuario, $ClasePermisos y $URLCom de tareas.php.

include_once $URLCom . '/controllers/parametros.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
include_once $URLCom . '/modulos/mod_proveedor/funciones.php';
include_once $URLCom . '/modulos/mod_proveedor/clases/ClaseProveedor.php';

$motivo = '';
$encontrados = array('datos' => array());
if (!isset($_SESSION['sinMovimientos']) || $_SESSION['sinMovimientos']['busqueda'] !== $busqueda) {
    $motivo = 'Esta lista ya no vale: vuelve a buscar.';
} elseif (count($_SESSION['sinMovimientos']['marcados']) === 0) {
    $motivo = 'No hay ninguno marcado.';
} else {
    $guardada = $_SESSION['sinMovimientos'];
    $comprobacion = $CSinMovimientos->comprobarRespuestas($guardada['respuestas'], puedeLimpiarProveedor($ClasePermisos, $Usuario));
    if ($comprobacion['ok']) {
        $encontrados = $CSinMovimientos->buscar($guardada['respuestas'], $Tienda, proveedorDelCierreDeStock($URLCom));
    } else {
        $motivo = $comprobacion['motivo'];
    }
}

if ($motivo !== '') {
    $respuesta = array('error' => $CSinMovimientos->montarAdvertencia('warning', $motivo, 'OK'));
} elseif (isset($encontrados['error'])) {
    $respuesta = array('error' => $encontrados['error']);
} else {
    $cambian = array();
    $eliminan = array();
    $pendientes = $guardada['marcados']; // Los que quedan aquí al final no se han tocado
    foreach ($encontrados['datos'] as $fila) {
        $id = $fila['id'];
        if (isset($pendientes[$id]) && $fila['accion'] === $guardada['ofrecidos'][$id]['accion']) {
            if ($fila['accion'] === 'eliminar') {
                $eliminan[$id] = $fila;
            } else {
                $cambian[$id] = $fila;
            }
        }
    }

    $CIncidencia = new ClaseIncidencia($BDTpv);
    $respuesta = array();
    $hechos = 0;
    $numIncidencia = 0;
    if (count($cambian) > 0) {
        $respuesta = $CSinMovimientos->aplicar($guardada['respuestas'], $cambian, $BDTpv, $CIncidencia);
        if (!isset($respuesta['error'])) {
            $hechos = count($cambian);
            $numIncidencia = $respuesta['datos'];
            $pendientes = array_diff_key($pendientes, $cambian);
        }
    }
    if (!isset($respuesta['error'])) {
        $CProveedor = new ClaseProveedor($BDTpv);
        foreach ($eliminan as $id => $fila) {
            $limpieza = $CProveedor->limpiarProveedor($id, $BDTpv, $CIncidencia);
            if (isset($limpieza['error'])) {
                error_log('Sin movimientos: proveedor ' . $id . ': ' . $limpieza['error']);
            } else {
                $hechos++;
                unset($pendientes[$id]);
            }
        }

        $texto = 'Hechos: ' . $hechos . '.';
        if ($numIncidencia > 0) {
            $texto .= ' Incidencia ' . $numIncidencia . '.';
        }
        $respuesta['html'] = $CSinMovimientos->montarAdvertencia('success', $texto, 'OK');
        if (count($pendientes) > 0) {
            $nombres = array();
            foreach ($pendientes as $id => $marcado) {
                $nombres[] = escapar($id . ' ' . $guardada['ofrecidos'][$id]['nombre']);
            }
            $respuesta['html'] .= $CSinMovimientos->montarAdvertencia('warning', 'No se han tocado, revísalos:<br>' . implode('<br>', $nombres), 'OK');
        }
        // La lista ya no vale: aplicar otra vez pide buscar antes
        unset($_SESSION['sinMovimientos']);
    }
}
