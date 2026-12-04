<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';

class MAvisosPorFecha extends TFModelo
{

    public function __construct()
    {
        $this->tabla = '';
    }

    public function documentosQueTocan($documento, $estados, $dias, $desde, $hasta)
    {
        // @ Objetivo:
        // Los documentos de un aviso: en uno de sus estados, cuyo momento —el día de su fecha más los días del
        // aviso— cae entre $desde y $hasta, y creados antes de ese momento.
        // @ Parametros:
        // $documento -> (array) El documento, como lo describe ClaseIncidencia::DOCUMENTOS.
        // $estados -> (array) Los estados en que avisa.
        // $dias -> (int) Los días respecto a su fecha, con signo.
        // $desde, $hasta -> (string) La ventana, Y-m-d H:i:s.
        // @ Devolvemos:
        // array con 'datos' (id, numero, fecha y tercero de cada uno) o con 'error'.
        $tercero = ClaseIncidencia::TERCEROS[$documento['tercero']];
        $momento = 'DATE_ADD(DATE(d.Fecha), INTERVAL ? DAY)';
        $marcas = implode(', ', array_fill(0, count($estados), '?'));
        $sql = 'SELECT d.' . $documento['clave'] . ' AS id, d.' . $documento['numero'] . ' AS numero, DATE(d.Fecha) AS fecha, '
            . $tercero['nombre'] . ' AS tercero'
            . ' FROM ' . $documento['tabla'] . ' d'
            . ' LEFT JOIN ' . $tercero['tabla'] . ' t ON t.' . $tercero['clave'] . ' = d.' . $documento['columnaTercero']
            . ' WHERE d.estado IN (' . $marcas . ')'
            . ' AND ' . $momento . ' > ? AND ' . $momento . ' <= ?'
            . ' AND d.fechaCreacion < ' . $momento
            . ' ORDER BY d.Fecha, d.' . $documento['clave'];
        $params = array_merge(array_values($estados), array((int) $dias, $desde, (int) $dias, $hasta, (int) $dias));
        return $this->consulta($sql, $params);
    }
}
