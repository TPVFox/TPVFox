<?php

function prepararVersionInstalada($instalada)
{
    // @ Objetivo:
    // Preparar los textos del bloque «Versión de TPVFox».
    // @ Parametros:
    // $instalada -> (array) Lo que devuelve ClaseVersionTPVFox::leerInstalada().
    // @ Devolvemos:
    // Array con avisos (html), version, rama, commit, nota, tituloFicheros, ficheros (los 20 primeros),
    // masFicheros y claseFicheros, para que la lista salga abierta si se cambiaron a mano.
    $datos = $instalada['datos'];
    $respuesta = array(
        'avisos' => array(),
        'version' => 'No se conoce',
        'rama' => 'No se conoce',
        'commit' => 'No se conoce',
        'nota' => '',
        'tituloFicheros' => '',
        'ficheros' => array(),
        'masFicheros' => 0,
        'claseFicheros' => '',
    );

    if (isset($instalada['error'])) {
        $respuesta['avisos'][] = $instalada['error'];
    } elseif ($datos['version'] === null) {
        $respuesta['version'] = 'Anterior a la ' . ClaseVersionTPVFox::PRIMERA_VERSION;
    } else {
        $respuesta['version'] = $datos['version'];
        if ($datos['commitsPosteriores'] === null) {
            $respuesta['nota'] = 'No se ha podido saber si hay commits posteriores.';
        } elseif ($datos['commitsPosteriores'] === 1) {
            $respuesta['version'] .= ' y 1 commit posterior';
        } elseif ($datos['commitsPosteriores'] > 1) {
            $respuesta['version'] .= ' y ' . $datos['commitsPosteriores'] . ' commits posteriores';
        }
    }
    if (isset($instalada['aviso'])) {
        $respuesta['avisos'][] = $instalada['aviso'];
        $respuesta['claseFicheros'] = ' in';
    }

    if ($datos['rama'] === '') {
        $respuesta['rama'] = 'Ninguna';
    } elseif ($datos['rama'] !== null) {
        $respuesta['rama'] = $datos['rama'];
    }
    if ($datos['commit'] !== null) {
        $respuesta['commit'] = substr($datos['commit'], 0, 8);
    }

    $ficheros = array();
    foreach ($datos['faltan'] as $ruta) {
        $ficheros[] = $ruta . ' (falta)';
    }
    foreach ($datos['distintos'] as $ruta) {
        $ficheros[] = $ruta;
    }
    if (count($ficheros) === 1) {
        $respuesta['tituloFicheros'] = '1 fichero distinto de la versión';
    } elseif (count($ficheros) > 1) {
        $respuesta['tituloFicheros'] = count($ficheros) . ' ficheros distintos de la versión';
    }
    $respuesta['ficheros'] = array_slice($ficheros, 0, 20);
    $respuesta['masFicheros'] = count($ficheros) - count($respuesta['ficheros']);

    return $respuesta;
}

function prepararVersionBase($estado, $permisoParches = 0, $permisoCopia = 0)
{
    // @ Objetivo:
    // Preparar los textos del bloque «Versión de la base».
    // @ Parametros:
    // $estado -> (array) Lo que devuelve ClaseParchesBase::leerEstado(), o null.
    // $permisoParches, $permisoCopia -> Los del usuario para aplicar los parches y para hacer la copia.
    // @ Devolvemos:
    // Array con aviso (html), version, ultimo, listas (cada una con su titulo y sus parches), sePuedeAplicar y
    // sePuedeCopiar.
    $respuesta = array('aviso' => '', 'version' => 'Al día', 'ultimo' => '', 'listas' => array());

    if ($estado === null) {
        $respuesta['version'] = 'No se conoce: los parches no están apuntados en esta base.';
    } else {
        $faltan = count($estado['faltan']);
        $desconocidos = count($estado['desconocidos']);
        if ($faltan > 0 || count($estado['sinTerminar']) > 0) {
            $respuesta['version'] = 'No está al día';
        } elseif ($desconocidos > 0) {
            $respuesta['version'] = 'Por delante de este programa';
        }
        if (isset($estado['aviso'])) {
            $respuesta['aviso'] = $estado['aviso'];
        }
        if ($estado['ultimo'] !== null) {
            $respuesta['ultimo'] = $estado['ultimo']['nombre'] . ', ' . date('d-m-Y', strtotime($estado['ultimo']['fecha']));
        }
        if ($faltan > 0) {
            $titulo = 'Falta 1 parche:';
            if ($faltan > 1) {
                $titulo = 'Faltan ' . $faltan . ' parches:';
            }
            $respuesta['listas'][] = array('titulo' => $titulo, 'parches' => $estado['faltan']);
        }
        if ($desconocidos > 0) {
            $titulo = 'Tiene 1 parche que este programa no conoce:';
            if ($desconocidos > 1) {
                $titulo = 'Tiene ' . $desconocidos . ' parches que este programa no conoce:';
            }
            $respuesta['listas'][] = array('titulo' => $titulo, 'parches' => $estado['desconocidos']);
        }
    }

    $pendientes = $estado === null || count($estado['faltan']) > 0 || count($estado['sinTerminar']) > 0;
    $respuesta['sePuedeAplicar'] = $pendientes && $permisoParches == 1;
    $respuesta['sePuedeCopiar'] = $permisoCopia == 1;

    return $respuesta;
}

function prepararFichaCopia($instalada, $ficheros, $estado)
{
    // @ Objetivo:
    // Reunir la versión de TPVFox y los parches de la base para la ficha de la copia.
    // @ Parametros:
    // $instalada -> (array) Lo que devuelve ClaseVersionTPVFox::leerInstalada().
    // $ficheros -> (array) Lo que devuelve ClaseParchesBase::leerFicheros().
    // $estado -> (array) Lo que devuelve ClaseParchesBase::leerEstado(), o null.
    // @ Devolvemos:
    // Array con version, commitsPosteriores, rama, commit y parches (los terminados). Lo que no se conoce, null.
    $respuesta = array();
    foreach (array('version', 'commitsPosteriores', 'rama', 'commit') as $dato) {
        $respuesta[$dato] = $instalada['datos'][$dato];
    }
    $respuesta['parches'] = null;
    if ($estado !== null) {
        $aplicados = array_merge(array_diff($ficheros, $estado['faltan']), $estado['desconocidos']);
        $respuesta['parches'] = array_values(array_diff($aplicados, $estado['sinTerminar']));
    }

    return $respuesta;
}

function prepararTextoCambioDeAno($tienda)
{
    // @ Objetivo:
    // El texto de la opción que hace la copia de cambio de año.
    // @ Parametros:
    // $tienda -> (array) La tienda de la sesión.
    // @ Devolvemos:
    // (string) Con el año siguiente al de la tienda, si lo tiene.
    $respuesta = 'Copia para el año siguiente';
    if (isset($tienda['ano']) && (int) $tienda['ano'] > 0) {
        $respuesta = 'Copia para el año ' . ((int) $tienda['ano'] + 1);
    }

    return $respuesta;
}
