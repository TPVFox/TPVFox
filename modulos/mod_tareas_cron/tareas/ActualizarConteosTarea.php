<?php

if (!isset($URLCom)) {
    $URLCom = realpath(__DIR__ . '/../../../');
}

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/MTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
include_once $URLCom . '/modulos/claseModeloP.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';

class ActualizarConteosTarea
{
    // Los conteos de una hoja que nadie abre también se ponen al día
    const DESCRIPCION = 'Pone al día todos los conteos con los movimientos como están ahora: su diferencia y, en los aplicados abiertos, también el stock';

    const MINIMO = 20;
    const MAXIMO = 40;
    // Entre un lote y el siguiente, en microsegundos, para no cargar la base de la caja
    const PAUSA = 200000;

    const CAMPOS = array(
        array('nombre' => 'productos', 'etiqueta' => 'Productos de cada lote, de 20 a 40', 'tipo' => 'numero', 'defecto' => 40),
    );

    protected MTareasCron $tarea;

    public function __construct(int $tareaid = 0)
    {
        $this->tarea = new MTareasCron();
        $this->tarea->find($tareaid);
    }

    public function execute()
    {
        // @ Objetivo:
        // Poner al día los conteos de todos los productos, por lotes. Si el tamaño del lote no vale, o no se pueden leer los
        // movimientos, la tarea pasa a error.
        $tarea = $this->tarea->getTareaCron();
        $id = (int) $tarea['id'];
        $parametros = json_decode((string) $tarea['parametros'], true);
        $porLote = 0;
        if (is_array($parametros) && isset($parametros['productos']) && is_numeric($parametros['productos'])) {
            $porLote = (int) $parametros['productos'];
        }
        $motivo = '';
        if ($porLote < self::MINIMO || $porLote > self::MAXIMO) {
            $motivo = 'los productos de cada lote tienen que ser de ' . self::MINIMO . ' a ' . self::MAXIMO;
        } elseif (!$this->actualizar($id, $porLote, (int) $tarea['id_usuario_activa'])) {
            $motivo = 'no se pudieron leer los conteos o sus movimientos';
        }
        if ($motivo !== '') {
            DiarioCron::log('Actualizar conteos: ' . $motivo, $id, 'error');
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO, $id);
        }
    }

    private function actualizar($id, $porLote, $firma)
    {
        // @ Objetivo:
        // Recorrer los lotes, cada uno de una sola tienda, con una pausa entre ellos. Un producto que falla se anota y se sigue.
        // @ Parametros:
        //  $id -> (int) la tarea, para su diario; $porLote -> (int) los productos de cada lote;
        //  $firma -> (int) quien activó la tarea; si ya no está activo, el usuario 1.
        // @ Devolvemos:
        //  (bool) false si no se pudo leer: los lotes que quedan no se hacen.
        if (!$this->tarea->usuarioActivo($firma)) {
            $firma = 1;
        }
        $hojas = new ClaseHojasConteo();
        $productos = $hojas->productosConConteos();
        $bien = !isset($productos['error']);
        $porTienda = array();
        if ($bien) {
            foreach ($productos as $producto) {
                $porTienda[$producto['idTienda']][] = $producto['idArticulo'];
            }
        }
        $lotes = 0;
        $corregidos = 0;
        foreach ($porTienda as $idTienda => $suyos) {
            foreach (array_chunk($suyos, $porLote) as $lote) {
                if ($bien) {
                    if ($lotes > 0) {
                        usleep(self::PAUSA);
                    }
                    $hecho = $hojas->ponerAlDiaLote($lote, $idTienda, $firma);
                    $bien = $hecho['ok'];
                    if ($bien) {
                        $lotes++;
                        $corregidos += $hecho['corregidos'];
                        if (count($hecho['fallos']) > 0) {
                            DiarioCron::log('Actualizar conteos: no se pudo corregir el producto ' . implode(', ', $hecho['fallos']), $id, 'error');
                        }
                    }
                }
            }
        }
        if ($bien) {
            DiarioCron::log('Actualizar conteos: ' . count($productos) . ' productos en ' . $lotes . ' lotes, ' . $corregidos . ' corregidos', $id);
        }
        return $bien;
    }
}
