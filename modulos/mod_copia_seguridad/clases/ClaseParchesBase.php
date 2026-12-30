<?php
// Los parches de la base de datos: los que trae el programa en BD/Update y los que la base tiene apuntados en la tabla
// migraciones. Los compara y aplica los que faltan.

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseParchesBase extends TFModelo
{
    use MontarAdvertenciaTrait;

    // Los parches hasta este número ya van dentro del esquema base, BD/BDtpv/tpvfox_V_0_4-2.84.sql
    const ESQUEMA_BASE = '0.4.2.84';

    // Crea lo que usan los apuntes y reconoce los parches que la base ya tiene: va el primero. Cambia al darle número
    const PARCHE_APUNTES = 'install_update_migraciones.sql';

    public function leerEstado($carpeta)
    {
        // @ Objetivo:
        // Saber qué parches del programa tiene la base.
        // @ Parametros:
        // $carpeta -> (string) La de los parches, terminada en /.
        // @ Devolvemos:
        // Lo que devuelve comparar(), con aviso (html) si alguno no terminó, o null si la base no tiene apuntes.
        $apuntados = array();
        // Una base muy antigua no tiene la tabla
        $tabla = $this->consulta("SHOW TABLES LIKE 'migraciones'");
        if (is_array($tabla['datos']) && count($tabla['datos']) > 0) {
            $consulta = $this->consulta('SELECT migration_name, end_time FROM migraciones ORDER BY version');
            if (is_array($consulta['datos'])) {
                $apuntados = $consulta['datos'];
            }
        }
        $respuesta = $this->comparar($this->leerFicheros($carpeta), $apuntados);
        if ($respuesta !== null && count($respuesta['sinTerminar']) > 0) {
            $mensaje = 'Un parche no terminó: ';
            if (count($respuesta['sinTerminar']) > 1) {
                $mensaje = count($respuesta['sinTerminar']) . ' parches no terminaron: ';
            }
            $mensaje .= htmlspecialchars(implode(', ', $respuesta['sinTerminar']), ENT_QUOTES) . '.';
            $respuesta['aviso'] = $this->montarAdvertencia('danger', $mensaje, 'OK');
        }

        return $respuesta;
    }

    public function mantenerConexion($segundos)
    {
        // @ Objetivo:
        // Que MySQL no cierre la conexión del programa mientras se hace la copia, que va por otra.
        // @ Parametros:
        // $segundos -> (int) Lo que puede estar sin usarse.
        if ($this->consultaDML('SET SESSION wait_timeout = ' . (int) $segundos) === false) {
            error_log('Copia de seguridad: ' . $this->getFallo()['descripcion']);
        }
    }

    public function leerFicheros($carpeta)
    {
        // @ Objetivo:
        // Saber qué parches trae el programa.
        // @ Devolvemos:
        // (array) Los nombres de los parches posteriores al esquema base, en el orden de su número. Los que aún no
        // tienen número, al final.
        $ficheros = array();
        foreach (scandir($carpeta) as $nombre) {
            if (preg_match('/^install_update.*\.sql$/', $nombre) && !$this->esDelEsquemaBase($nombre)) {
                $orden = 'sin numero';
                if (preg_match('/_v(\d+)\.(\d+)\.(\d+)\.(\d+)\.sql$/', $nombre, $numero)) {
                    $orden = sprintf('%05d.%05d.%05d.%05d', $numero[1], $numero[2], $numero[3], $numero[4]);
                }
                $ficheros[$orden . ' ' . $nombre] = $nombre;
            }
        }
        ksort($ficheros);

        return array_values($ficheros);
    }

    public function comparar($ficheros, $apuntados)
    {
        // @ Objetivo:
        // Comparar los parches del programa con los apuntados en la base.
        // @ Parametros:
        // $ficheros -> (array) Lo que devuelve leerFicheros().
        // $apuntados -> (array) Las filas de migraciones, con migration_name y end_time.
        // @ Devolvemos:
        // Array con los nombres de los que faltan, sinTerminar y desconocidos, y el ultimo que terminó (nombre y
        // fecha, o null). Si no hay ningún apunte, null: no se sabe qué tiene la base.
        $respuesta = null;
        if (count($apuntados) > 0) {
            $respuesta = array('faltan' => array(), 'sinTerminar' => array(), 'desconocidos' => array(), 'ultimo' => null);
            $fechas = array();
            foreach ($apuntados as $apuntado) {
                $nombre = $apuntado['migration_name'];
                $fechas[$nombre] = $apuntado['end_time'];
                if ($apuntado['end_time'] === null) {
                    $respuesta['sinTerminar'][] = $nombre;
                }
                if (!in_array($nombre, $ficheros, true) && !$this->esDelEsquemaBase($nombre)) {
                    $respuesta['desconocidos'][] = $nombre;
                }
            }
            foreach ($ficheros as $nombre) {
                if (!array_key_exists($nombre, $fechas)) {
                    $respuesta['faltan'][] = $nombre;
                } elseif ($fechas[$nombre] !== null) {
                    $respuesta['ultimo'] = array('nombre' => $nombre, 'fecha' => $fechas[$nombre]);
                }
            }
        }

        return $respuesta;
    }

    public function aplicar($carpeta, $idUsuario)
    {
        // @ Objetivo:
        // Aplicar en orden los parches que faltan y el que no terminó. Se para en el primero que falla.
        // @ Parametros:
        // $carpeta -> (string) La de los parches, terminada en /.
        // $idUsuario -> (int) Quién los aplica.
        // @ Devolvemos:
        // (array) 'ok' y 'aplicados'; si no se puede, 'ok' a false y 'motivo'; si falla la base, 'error' y 'consulta'.
        $respuesta = array('ok' => true, 'aplicados' => array());
        $nombre = '';
        try {
            $bloqueo = $this->consulta("SELECT GET_LOCK(CONCAT('parches ', DATABASE()), 0) AS libre");
            if ($bloqueo['datos'][0]['libre'] != 1) {
                $respuesta = array('ok' => false, 'motivo' => 'Otra persona está aplicando los parches: espera a que termine.');
            } else {
                $pendientes = $this->leerPendientes($carpeta);
                if (in_array(self::PARCHE_APUNTES, $pendientes, true)) {
                    $nombre = self::PARCHE_APUNTES;
                    $this->lanzar($carpeta . $nombre);
                    $this->escribir('UPDATE migraciones SET idUsuario = ? WHERE migration_name = ?', array($idUsuario, $nombre));
                    $respuesta['aplicados'][] = $nombre;
                    $pendientes = $this->leerPendientes($carpeta);
                }
                foreach ($pendientes as $nombre) {
                    $version = $this->leerNumero($nombre);
                    if ($version === 0) {
                        $respuesta = array(
                            'ok' => false,
                            'motivo' => 'El parche ' . $nombre . ' no tiene número: no se puede aplicar desde aquí.',
                            'aplicados' => $respuesta['aplicados'],
                        );
                        break;
                    }
                    $this->apuntarInicio($version, $nombre, $idUsuario);
                    $this->lanzar($carpeta . $nombre);
                    $this->apuntarFin($version);
                    $respuesta['aplicados'][] = $nombre;
                }
            }
        } catch (\Throwable $e) {
            error_log('Parches de la base: ' . $nombre . ': ' . $e->getMessage());
            $mensaje = 'No se han podido leer los parches.';
            if ($nombre !== '') {
                $mensaje = 'No se pudo aplicar el parche ' . htmlspecialchars($nombre, ENT_QUOTES) . '. Los siguientes no se han aplicado.';
            }
            $respuesta['ok'] = false;
            $respuesta['error'] = $this->montarAdvertencia('danger', $mensaje . '<br/>' . htmlspecialchars($e->getMessage(), ENT_QUOTES), 'OK');
            $respuesta['consulta'] = $nombre;
        }
        $this->consultaDML("DO RELEASE_LOCK(CONCAT('parches ', DATABASE()))");

        return $respuesta;
    }

    private function leerPendientes($carpeta)
    {
        // @ Objetivo:
        // Saber qué parches hay que aplicar.
        // @ Devolvemos:
        // (array) Los que faltan y los que no terminaron, por su número. Si la base no tiene apuntes, todos.
        $pendientes = $this->leerFicheros($carpeta);
        $estado = $this->leerEstado($carpeta);
        if ($estado !== null) {
            $pendientes = array_values(array_intersect($pendientes, array_merge($estado['faltan'], $estado['sinTerminar'])));
        }

        return $pendientes;
    }

    private function leerNumero($nombre)
    {
        // @ Objetivo:
        // Sacar del nombre de un parche su versión, para apuntarla.
        // @ Devolvemos:
        // (int) La versión con cada parte a tres cifras: v0.4.5.65 es 4005065. Sin número en el nombre, 0.
        $version = 0;
        if (preg_match('/_v(\d+)\.(\d+)\.(\d+)\.(\d+)\.sql$/', $nombre, $numero)) {
            $version = (int) sprintf('%d%03d%03d%03d', $numero[1], $numero[2], $numero[3], $numero[4]);
        }

        return $version;
    }

    private function lanzar($fichero)
    {
        // @ Objetivo:
        // Lanzar un parche entero. MySQL deja de ejecutar en la primera sentencia que falla, y salta la excepción.
        // @ Parametros:
        // $fichero -> (string) Su ruta.
        $db = parent::getDbo();
        $db->multi_query(file_get_contents($fichero));
        do {
            $resultado = $db->store_result();
            if ($resultado) {
                $resultado->free();
            }
        } while ($db->more_results() && $db->next_result());
    }

    private function apuntarInicio($version, $nombre, $idUsuario)
    {
        // @ Objetivo:
        // Apuntar que empieza un parche. Sin fin hasta que termine, también si se repite.
        $this->escribir(
            'INSERT INTO migraciones (version, migration_name, start_time, idUsuario) VALUES (?, ?, NOW(), ?)'
            . ' ON DUPLICATE KEY UPDATE migration_name = VALUES(migration_name), start_time = NOW(), end_time = NULL, idUsuario = VALUES(idUsuario)',
            array($version, $nombre, $idUsuario)
        );
    }

    private function apuntarFin($version)
    {
        // @ Objetivo:
        // Apuntar que un parche terminó y cómo quedan las tablas.
        $this->escribir('SET SESSION group_concat_max_len = 16777216', array());
        $this->escribir('UPDATE migraciones SET end_time = NOW(), estructura = (SELECT estructura FROM vw_estado_tablas) WHERE version = ?', array($version));
    }

    private function escribir($sql, $params)
    {
        // @ Objetivo:
        // Escribir en la base. Si falla, lanza la excepción que recoge aplicar().
        if ($this->consultaDML($sql, $params) === false) {
            throw new Exception($this->getFallo()['descripcion']);
        }
    }

    private function esDelEsquemaBase($nombre)
    {
        // @ Objetivo:
        // Saber si un parche ya va dentro del esquema base, por el número de su nombre.
        $respuesta = false;
        // Los más antiguos se llaman de otras formas: v0.2.0, v0.0.15a, v0.3.5.25_8
        if (preg_match('/_v(\d+(\.\d+)+)/', $nombre, $numero)) {
            $respuesta = version_compare($numero[1], self::ESQUEMA_BASE, '<=');
        }

        return $respuesta;
    }
}
