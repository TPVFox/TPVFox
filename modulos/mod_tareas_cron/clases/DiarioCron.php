<?php

include_once __DIR__ . '/../../../inicial.php';
//include_once 'inicial.php';
include_once $URLCom . '/clases/ClaseTFModelo.php';
//

class DiarioCron extends TFModelo
{
    public static function log($descripcion = '', $tarea_id = 0, $resultado = null)
    {
        // La descripción y la tarea, como parámetros: un apóstrofo en el texto no rompe la instrucción
        $sql = 'INSERT INTO diario_cron SET descripcion=?';
        // La columna admite 500 caracteres: lo que no cabe se recorta, para que la entrada se escriba siempre
        $params = array(mb_substr((string) $descripcion, 0, 500));
        if ($tarea_id !== 0) {
            $sql .= ', tarea_id=?';
            $params[] = $tarea_id;
        }
        // Cómo acabó una ejecución: ok o error
        if ($resultado !== null) {
            $sql .= ', resultado=?';
            $params[] = (string) $resultado;
        }
        return self::_consultaDML($sql, $params);
    }
}
