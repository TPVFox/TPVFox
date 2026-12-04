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
include_once $URLCom . '/modulos/mod_tareas_cron/clases/EscrituraPorLotes.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';

class UltimoPrecioCompraTarea
{
    const DESCRIPCION = 'Pone a cada artículo el coste de su última compra';
    const CAMPOS = array();

    protected MTareasCron $tarea;
    protected MUltimoPrecioCompra $ultimo_precio_compra;
    protected EscrituraPorLotes $lotes;

    public function __construct(int $tareaid = 0)
    {
        $this->tarea = new MTareasCron();
        $this->tarea->find($tareaid);
        $this->ultimo_precio_compra = new MUltimoPrecioCompra();
        $this->lotes = new EscrituraPorLotes();
    }

    public function setLotes($tamano, $pausa)
    {
        // El tamaño de los lotes y la pausa entre ellos, para la prueba y la medida
        $this->lotes = new EscrituraPorLotes($tamano, $pausa);
    }

    public function execute()
    {
        // error_log('pasamos por execute() ------UltimoPrecioCompraTarea--------          '); // TRACE
        // error_log('Tarea-> ' . ($this->tarea->getTareaCron())['id']); // TRACE
        //$this->tarea->updateEstado(MTareasCron::ESTADO_EN_PROCESO);
        $articulos_compra = $this->ultimo_precio_compra->leer();
        if (!isset($articulos_compra['error'])) {
            // Sin compras, la lectura no trae filas: no hay nada que escribir, pero la tarea se ejecutó
            if ($this->volcarUltimoPrecio($articulos_compra['datos'] ?? [])) {
                $this->tarea->updateFechaEjecucion(($this->tarea->getTareaCron())['id']);
            } else {
                // Un lote no se pudo escribir: se deshizo, y la tarea pasa a error
                DiarioCron::log('Último coste: falló la escritura de un lote', (int) ($this->tarea->getTareaCron())['id'], 'error');
                $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO);
            }
        } else {
            error_log($articulos_compra['consulta']);
            error_log(json_encode($articulos_compra['error']));
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO);
            // enviar aviso al administrador de tareas
        }
    }

    public function volcarUltimoPrecio(array $articulos_compra)
    {
        // @ Objetivo:
        // Escribir, por lotes, el último coste de cada artículo: la primera fila de cada uno.
        // @ Devolvemos:
        // (bool) Si se escribió todo.
        $bien = true;
        $ultimo_articulo = 0;
        $this->lotes->empezar();
        foreach ($articulos_compra as $articulo_compra) {
            if ($bien && $ultimo_articulo != $articulo_compra['idArticulo']) {
                $this->lotes->antesDeEscribir();
                $bien = $this->ultimo_precio_compra->actualizar_articulo($articulo_compra['idArticulo'], $articulo_compra['costeSIva']) !== false;
                if ($bien) {
                    $this->lotes->escrita();
                }
            }
            $ultimo_articulo = $articulo_compra['idArticulo'];
        }
        $this->lotes->terminar($bien);
        return $bien;
    }
}
