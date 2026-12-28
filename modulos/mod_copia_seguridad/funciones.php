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
        $respuesta['version'] = 'Versión anterior a la ' . ClaseVersionTPVFox::PRIMERA_VERSION;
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
