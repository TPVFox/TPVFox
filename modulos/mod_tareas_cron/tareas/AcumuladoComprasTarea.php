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
include_once $URLCom . '/modulos/mod_tareas_cron/clases/EscrituraPorLotes.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';

class AcumuladoComprasTarea
{
    const DESCRIPCION = 'Calcula el coste medio de cada artículo con sus compras, y el acumulado de compras por mes';
    const CAMPOS = array();

    protected MTareasCron $tarea;
    protected MAcumuladoCompra $acumulado_compra;
    protected EscrituraPorLotes $lotes;

    public function __construct(int $tareaid = 0)
    {
        $this->tarea = new MTareasCron();
        $this->tarea->find($tareaid);
        $this->acumulado_compra = new MAcumuladoCompra();
        $this->lotes = new EscrituraPorLotes();
    }

    public function setLotes($tamano, $pausa)
    {
        // El tamaño de los lotes y la pausa entre ellos, para la prueba y la medida
        $this->lotes = new EscrituraPorLotes($tamano, $pausa);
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
        if (!$this->volcarAcumulados($datos_acumulados)) {
            // Un lote no se pudo escribir: se deshizo, y la tarea pasa a error
            DiarioCron::log('Coste medio: falló la escritura de un lote', (int) ($this->tarea->getTareaCron())['id'], 'error');
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO);
            return;
        }
        $this->tarea->updateFechaEjecucion(($this->tarea->getTareaCron())['id']);
        //ejecutaFinTarea('AcumuladoComprasTarea');
    }

    public function volcarAcumulados(array $acumulados)
    {
        // @ Objetivo:
        // Escribir, por lotes, el acumulado de cada artículo y mes y, al pasar al artículo siguiente, el coste medio
        // del anterior. El del último artículo, al acabar.
        // @ Devolvemos:
        // (bool) Si se escribió todo.
        if (count($acumulados) === 0) {
            return true;
        }
        $articulo = new alArticulos();
        $suma_cantidad = 0;
        $suma_coste = 0;
        $idarticulo = $acumulados[0]['idarticulo'];
        $acumulado_compra = $this->acumulado_compra;
        $escribir = function ($acumulado) use ($articulo, $acumulado_compra, &$suma_cantidad, &$suma_coste, &$idarticulo) {
            $bien = true;
            if ($acumulado['idarticulo'] != $idarticulo) {
                if ($suma_cantidad != 0) {
                    //Grabar acumulado
                    $bien = $articulo->update(['costepromedio' => $suma_coste / $suma_cantidad], ['IdArticulo = ' . $idarticulo]) !== false;
                }
                //inicializar acumulado
                $suma_cantidad = 0;
                $suma_coste = 0;
                $idarticulo = $acumulado['idarticulo'];
            }
            $suma_cantidad += $acumulado['cantidad'];
            $suma_coste += ($acumulado['costemedio'] * $acumulado['cantidad']);
            return $bien && $acumulado_compra->actualizar($acumulado) !== false;
        };
        $bien = $this->lotes->escribir($acumulados, $escribir);
        // El último artículo del recorrido no tiene siguiente: se graba al acabar
        if ($bien && $suma_cantidad != 0) {
            $coste = $suma_coste / $suma_cantidad;
            $bien = $this->lotes->escribir(array($idarticulo), function ($id) use ($articulo, $coste) {
                return $articulo->update(['costepromedio' => $coste], ['IdArticulo = ' . $id]) !== false;
            });
        }
        return $bien;
    }
}
