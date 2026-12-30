<?php
// La versión instalada de TPVFox. Cada versión publicada lleva un índice, version.json, con su número y la huella de
// cada fichero que la forma. No usa la base de datos.

include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseVersionTPVFox
{
    use MontarAdvertenciaTrait;

    // La primera versión que lleva índice
    const PRIMERA_VERSION = 'v0.4.6.0';
    const INDICE = 'modulos/mod_copia_seguridad/version.json';
    const FORMATO_VERSION = '/^v\d+\.\d+\.\d+\.\d+$/D';

    private $carpeta;

    public function __construct($carpeta)
    {
        $this->carpeta = realpath($carpeta);
    }

    public function leerInstalada()
    {
        // @ Objetivo:
        // Saber qué versión hay instalada y si los ficheros son los suyos.
        // @ Devolvemos:
        // Array con:
        //  datos -> version, fecha, commitsPosteriores, rama, commit, distintos y faltan. Lo que no se conoce es null.
        //  error -> (string) Aviso, si el índice está dañado.
        //  aviso -> (string) Aviso, si hay ficheros cambiados a mano.
        $ramaYCommit = $this->leerRamaYCommit();
        $respuesta = array('datos' => array(
            'version' => null,
            'fecha' => null,
            'commitsPosteriores' => null,
            'rama' => $ramaYCommit['rama'],
            'commit' => $ramaYCommit['commit'],
            'distintos' => array(),
            'faltan' => array(),
        ));
        if (is_file($this->carpeta . '/' . self::INDICE)) {
            $indice = $this->leerIndice();
            if (count($indice) > 0) {
                $respuesta['datos']['version'] = $indice['version'];
                $respuesta['datos']['fecha'] = $indice['fecha'];
                $respuesta['datos']['commitsPosteriores'] = $this->contarCommitsPosteriores();
                foreach ($indice['ficheros'] as $ruta => $huella) {
                    $fichero = $this->carpeta . '/' . $ruta;
                    if (!is_file($fichero)) {
                        $respuesta['datos']['faltan'][] = $ruta;
                    } elseif (@md5_file($fichero) !== $huella) {
                        $respuesta['datos']['distintos'][] = $ruta;
                    }
                }
                $cuantos = count($respuesta['datos']['distintos']) + count($respuesta['datos']['faltan']);
                // Con commits posteriores no se sabe si los cambió un commit o alguien a mano
                if ($cuantos > 0 && $respuesta['datos']['commitsPosteriores'] === 0) {
                    $mensaje = 'Hay ' . $cuantos . ' ficheros cambiados a mano.';
                    if ($cuantos === 1) {
                        $mensaje = 'Hay 1 fichero cambiado a mano.';
                    }
                    $respuesta['aviso'] = $this->montarAdvertencia('warning', $mensaje, 'OK');
                }
            } else {
                error_log('mod_copia_seguridad: el índice de la versión está dañado: ' . self::INDICE);
                $respuesta['error'] = $this->montarAdvertencia('danger', 'El índice de la versión está dañado.', 'OK');
            }
        }

        return $respuesta;
    }

    public function generarIndice($version)
    {
        // @ Objetivo:
        // Escribir el índice de la versión que se va a publicar, con los ficheros guardados en git.
        // @ Parametros:
        // $version -> (string) El número, como v0.4.6.0.
        // @ Devolvemos:
        // Array con ok; si se niega, motivo; si no, ficheros, cuántos lleva.
        $cambios = $this->ejecutarGit('status --porcelain -- . ' . escapeshellarg(':(exclude)' . self::INDICE));
        $rutas = $this->ejecutarGit('ls-files -z');
        if (!preg_match(self::FORMATO_VERSION, $version)) {
            $respuesta = array('ok' => false, 'motivo' => 'La versión se escribe como v0.4.6.0.');
        } elseif ($cambios === null || $rutas === null) {
            $respuesta = array('ok' => false, 'motivo' => 'Git no contesta en esta carpeta.');
        } elseif (count($cambios) > 0) {
            $respuesta = array('ok' => false, 'motivo' => 'Hay cambios sin guardar en git.');
        } else {
            $ficheros = array();
            foreach (explode("\0", implode("\n", $rutas)) as $ruta) {
                $fichero = $this->carpeta . '/' . $ruta;
                // Los enlaces y las carpetas de los submódulos no llevan huella
                if ($ruta !== self::INDICE && is_file($fichero) && !is_link($fichero)) {
                    $ficheros[$ruta] = md5_file($fichero);
                }
            }
            $indice = json_encode(
                array('version' => $version, 'fecha' => date('Y-m-d'), 'ficheros' => $ficheros),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
            $respuesta = array('ok' => true, 'ficheros' => count($ficheros));
            if ($indice === false || file_put_contents($this->carpeta . '/' . self::INDICE, $indice . "\n") === false) {
                $respuesta = array('ok' => false, 'motivo' => 'No se ha podido escribir el índice.');
            }
        }

        return $respuesta;
    }

    private function leerIndice()
    {
        // @ Objetivo:
        // Leer el índice de ficheros que trae el programa.
        // @ Devolvemos:
        // (array) El índice, o vacío si no está entero.
        $respuesta = array();
        $indice = json_decode((string) @file_get_contents($this->carpeta . '/' . self::INDICE), true);
        if (isset($indice['version'], $indice['fecha'], $indice['ficheros'])
            && preg_match(self::FORMATO_VERSION, $indice['version'])
            && is_array($indice['ficheros']) && count($indice['ficheros']) > 0) {
            $respuesta = $indice;
        }

        return $respuesta;
    }

    private function leerRamaYCommit()
    {
        // @ Objetivo:
        // Leer la rama y el commit de los ficheros de texto de git, sin ejecutarlo.
        // @ Devolvemos:
        // Array con rama y commit: null si no se conocen, y la rama vacía si no se está en ninguna.
        $respuesta = array('rama' => null, 'commit' => null);
        $git = $this->carpeta . '/.git';
        if (is_file($git)) {
            // En un submódulo, .git es un fichero que dice dónde está la carpeta
            $git = trim(str_replace('gitdir:', '', (string) @file_get_contents($git)));
            if (substr($git, 0, 1) !== '/') {
                $git = $this->carpeta . '/' . $git;
            }
        }
        $cabeza = trim((string) @file_get_contents($git . '/HEAD'));
        if (strpos($cabeza, 'ref: ') === 0) {
            $referencia = substr($cabeza, 5);
            $commit = trim((string) @file_get_contents($git . '/' . $referencia));
            if ($commit === '') {
                // Git agrupa las ramas en packed-refs de vez en cuando
                $lineas = explode("\n", (string) @file_get_contents($git . '/packed-refs'));
                foreach ($lineas as $linea) {
                    if (substr($linea, 41) === $referencia) {
                        $commit = substr($linea, 0, 40);
                    }
                }
            }
            $respuesta['rama'] = str_replace('refs/heads/', '', $referencia);
            if ($commit !== '') {
                $respuesta['commit'] = $commit;
            }
        } elseif ($cabeza !== '') {
            $respuesta = array('rama' => '', 'commit' => $cabeza);
        }

        return $respuesta;
    }

    private function contarCommitsPosteriores()
    {
        // @ Objetivo:
        // Contar los commits que hay después del que guardó el índice.
        // @ Devolvemos:
        // (int) Cuántos, o null si git no contesta.
        $respuesta = null;
        $publicado = $this->ejecutarGit('log -1 --format=%H -- ' . escapeshellarg(self::INDICE));
        if (!empty($publicado[0])) {
            $cuantos = $this->ejecutarGit('rev-list --count ' . escapeshellarg($publicado[0] . '..HEAD'));
            if (isset($cuantos[0])) {
                $respuesta = (int) $cuantos[0];
            }
        }

        return $respuesta;
    }

    private function ejecutarGit($orden)
    {
        // @ Objetivo:
        // Ejecutar git en la carpeta de TPVFox, 3 segundos como mucho.
        // @ Devolvemos:
        // (array) Las líneas que contesta, o null si falla.
        $respuesta = null;
        if (function_exists('exec')) {
            // safe.directory: la carpeta puede ser de otro usuario, y se admite solo en esta orden
            $git = 'timeout 3 git -c ' . escapeshellarg('safe.directory=' . $this->carpeta) . ' -C ' . escapeshellarg($this->carpeta);
            exec($git . ' ' . $orden . ' 2>/dev/null', $salida, $codigo);
            if ($codigo === 0) {
                $respuesta = $salida;
            }
        }

        return $respuesta;
    }
}
