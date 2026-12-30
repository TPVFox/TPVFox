<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';

class MAcumuladoCompra extends TFModelo
{

    public function __construct()
    {
        $this->tabla = 'acumulado_compras';
    }

    public function leer()
    {
        $sql = 'SELECT lineas.idArticulo AS idarticulo, YEAR(albaranes.Fecha) as year, MONTH(albaranes.Fecha) as month,';
        $sql .= 'IF( SUM(ncant) <> 0, (SUM(costeSiva * ncant)/SUM(ncant)), 0) as costemedio, SUM(ncant) as cantidad ';
        $sql .= 'FROM `albprolinea` as lineas';
        $sql .= ' LEFT OUTER JOIN albprot as albaranes ON (albaranes.id=lineas.idalbpro) GROUP BY idarticulo, year, month';
        $sql .= ' ORDER BY idarticulo, year, month';
        return $this->consulta($sql);
    }

    public function ponerACeroSinCompras()
    {
        // @ Objetivo
        // Los meses del acumulado que ya no tienen líneas de compra, a cero. Solo los del año de la última compra:
        // los años anteriores se conservan, porque sus compras están en la base de su año
        $sql = 'UPDATE ' . $this->tabla . ' AS acumulado SET acumulado.cantidad = 0, acumulado.costemedio = 0, acumulado.update_at = NOW()'
            . ' WHERE acumulado.year = (SELECT YEAR(MAX(Fecha)) FROM albprot)'
            . ' AND NOT EXISTS (SELECT 1 FROM `albprolinea` AS lineas INNER JOIN albprot AS albaranes ON (albaranes.id = lineas.idalbpro)'
            . ' WHERE lineas.idArticulo = acumulado.idArticulo AND YEAR(albaranes.Fecha) = acumulado.year AND MONTH(albaranes.Fecha) = acumulado.month)';
        return $this->consultaDML($sql);
    }

    public function crear($datos)
    {
        return $this->insert($datos);
    }

    public function actualizar($acumulado)
    {
        $datos['id'] = null;
        $datosKey = $this->desglosaDatosPorNombre($acumulado, ['year', 'month', 'idarticulo']);
        $datos = $this->desglosaNoDatosPorNombre($acumulado, ['year', 'month', 'idarticulo']);
        $datos['update_at'] = date(FORMATO_FECHA_MYSQL);
        // Como insertOrUpdate(), pero devolviendo lo que hizo la escritura: false si falló
        $respuesta = false;
        $existe = $this->consulta(
            'SELECT count(id) as contador FROM ' . $this->tabla . ' WHERE year = ? AND month = ? AND idarticulo = ?',
            array($datosKey['year'], $datosKey['month'], $datosKey['idarticulo'])
        );
        if (!isset($existe['error']) && $existe['datos']) {
            if ($existe['datos'][0]['contador'] > 0) {
                $respuesta = $this->update($datos, $datosKey, false, true, true);
            } else {
                $respuesta = $this->insert($datosKey + $datos);
            }
        }
        return $respuesta;
    }

    // public function updateFechaEjecucion($tareaId, $withEstadoActivo = true)
    // {
    //     $sql = 'UPDATE  ' . $this->tabla . ' SET ultima_ejecucion="' . date_create('now')->format('Y-m-d') . '", estado=' . Self::ESTADO_ACTIVO . ' WHERE id=' . $tareaId;
    //     return $this->consultaDML($sql);
    // }

}
