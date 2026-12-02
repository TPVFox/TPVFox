<?php

// var_dump('------------------------------------------------------------------------');
// $real_path = realpath(__DIR__ . '/../../../');
// var_dump($real_path);
// include_once $real_path.'/inicial.php';
// $URLCom = $real_path;
// // var_dump('ellll');
// var_dump($URLCom);
// var_dump('------------------------------------------------------------------------');

if (!isset($URLCom)) {
    // var_dump('------------------------------------------------------------------------'); // DEBUG
    $URLCom = realpath(__DIR__ . '/../../../');
    // var_dump('------------------------------------------------------------------------'); // DEBUG
}

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/MTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/MAcumuladoCompra.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseArticulos.php';

class AcumuladoComprasTarea
{
    const DESCRIPCION = 'Calcula el coste medio de cada artículo con sus compras, y el acumulado de compras por mes';
    const CAMPOS = array();

    protected MTareasCron $tarea;
    protected MAcumuladoCompra $acumulado_compra;

    public function __construct(int $tareaid = 0)
    {
        $this->tarea = new MTareasCron();
        $this->tarea->find($tareaid);
        $this->acumulado_compra = new MAcumuladoCompra();
    }

    public function execute()
    {
        // error_log('pasamos por execute() ------AcumuladoComprasTarea--------          '); // TRACE
        // error_log('Tarea-> ' . ($this->tarea->getTareaCron())['id']); // TRACE
        $this->tarea->updateEstado(MTareasCron::ESTADO_EN_PROCESO);
        $acumulados = $this->acumulado_compra->leer();
        if (isset($acumulados['error'])) {
            // La lectura falló: la tarea pasa a error y no escribe nada
            error_log('AcumuladoComprasTarea: ' . json_encode($acumulados['error']));
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO);
            return;
        }
        // Sin compras, la lectura no trae filas: una lista vacía
        $datos_acumulados = $acumulados['datos'] ?? [];
        // Los meses que ya no tienen compras quedan a cero; los que tienen se escriben después
        $this->acumulado_compra->ponerACeroSinCompras();
        $this->volcarAcumulados($datos_acumulados);
        $this->tarea->updateFechaEjecucion(($this->tarea->getTareaCron())['id']);
        //ejecutaFinTarea('AcumuladoComprasTarea');
    }

    public function volcarAcumulados(array $acumulados)
    {
        if (count($acumulados) > 0) {
            $articulo = new alArticulos();
            $suma_cantidad = 0;
            $suma_coste = 0;
            $idarticulo = $acumulados[0]['idarticulo'];
            foreach ($acumulados as $indice => $acumulado) {
                if ($acumulado['idarticulo'] != $idarticulo) {
                    if ($suma_cantidad != 0) {
                        //Grabar acumulado
                        $resultado = $articulo->update(['costepromedio' => $suma_coste / $suma_cantidad], ['IdArticulo = ' . $idarticulo]);
                    }
                    //inicializar acumulado
                    $suma_cantidad = 0;
                    $suma_coste = 0;
                    $idarticulo = $acumulado['idarticulo'];
                }

                $suma_cantidad += $acumulado['cantidad'];
                $suma_coste += ($acumulado['costemedio'] * $acumulado['cantidad']);
                $this->acumulado_compra->actualizar($acumulado);
            }
            // El último artículo del recorrido no tiene siguiente: se graba al acabar
            if ($suma_cantidad != 0) {
                $resultado = $articulo->update(['costepromedio' => $suma_coste / $suma_cantidad], ['IdArticulo = ' . $idarticulo]);
            }
        }
    }
}
