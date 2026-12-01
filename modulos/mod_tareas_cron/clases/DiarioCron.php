<?php

include_once __DIR__ . '/../../../inicial.php';
//include_once 'inicial.php';
include_once $URLCom . '/clases/ClaseTFModelo.php';
//

class DiarioCron extends TFModelo
{
    public static function log($descripcion = '', $tarea_id = 0)
    {
        // La descripción y la tarea, como parámetros: un apóstrofo en el texto no rompe la instrucción
        $sql = 'INSERT INTO diario_cron SET descripcion=?';
        $params = array((string) $descripcion);
        if ($tarea_id !== 0) {
            $sql .= ', tarea_id=?';
            $params[] = $tarea_id;
        }
        return self::_consultaDML($sql, $params);
    }
}
