<?php
// Los parches de la base de datos: los que trae el programa en BD/Update y los que la base tiene apuntados en la tabla
// migraciones. Solo lee.

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseParchesBase extends TFModelo
{
    use MontarAdvertenciaTrait;

    // Los parches hasta este número ya van dentro del esquema base, BD/BDtpv/tpvfox_V_0_4-2.84.sql
    const ESQUEMA_BASE = '0.4.2.84';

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

    public function leerFicheros($carpeta)
    {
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

    private function esDelEsquemaBase($nombre)
    {
        $respuesta = false;
        // Los más antiguos se llaman de otras formas: v0.2.0, v0.0.15a, v0.3.5.25_8
        if (preg_match('/_v(\d+(\.\d+)+)/', $nombre, $numero)) {
            $respuesta = version_compare($numero[1], self::ESQUEMA_BASE, '<=');
        }

        return $respuesta;
    }
}
