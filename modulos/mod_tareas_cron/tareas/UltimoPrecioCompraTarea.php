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
include_once $URLCom . '/modulos/mod_tareas_cron/clases/MUltimoPrecioCompra.php';

class UltimoPrecioCompraTarea
{
    const DESCRIPCION = 'Pone a cada artículo el coste de su última compra';
    const CAMPOS = array();

    protected MTareasCron $tarea;
    protected MUltimoPrecioCompra $ultimo_precio_compra;

    public function __construct(int $tareaid = 0)
    {
        $this->tarea = new MTareasCron();
        $this->tarea->find($tareaid);
        $this->ultimo_precio_compra = new MUltimoPrecioCompra();
    }

    public function execute()
    {
        // error_log('pasamos por execute() ------UltimoPrecioCompraTarea--------          '); // TRACE
        // error_log('Tarea-> ' . ($this->tarea->getTareaCron())['id']); // TRACE
        //$this->tarea->updateEstado(MTareasCron::ESTADO_EN_PROCESO);
        $articulos_compra = $this->ultimo_precio_compra->leer();
        if (!isset($articulos_compra['error'])) {
            // Sin compras, la lectura no trae filas: no hay nada que escribir, pero la tarea se ejecutó
            $this->volcarUltimoPrecio($articulos_compra['datos'] ?? []);
            //$this->tarea->updateEstado(MTareasCron::ESTADO_ACTIVO);
            $this->tarea->updateFechaEjecucion(($this->tarea->getTareaCron())['id']);
        } else {
            error_log($articulos_compra['consulta']);
            error_log(json_encode($articulos_compra['error']));
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO);
            // enviar aviso al administrador de tareas
        }
    }

    public function volcarUltimoPrecio(array $articulos_compra)
    {
        if (count($articulos_compra) > 0) {
            $ultimo_articulo = 0;
            foreach ($articulos_compra as $indice => $articulo_compra) {
                // error_log(json_encode($articulo_compra)); // TRACE
                if ($ultimo_articulo != $articulo_compra['idArticulo']) {
                    $this->ultimo_precio_compra->actualizar_articulo($articulo_compra['idArticulo'], $articulo_compra['costeSIva']);
                    // error_log('Precio articulo: ' . $articulo_compra['idArticulo']); // TRACE
                    // error_log('---> ' . $articulo_compra['costeSIva']); // TRACE
                }
                $ultimo_articulo = $articulo_compra['idArticulo'];
            }
        }
    }
}
