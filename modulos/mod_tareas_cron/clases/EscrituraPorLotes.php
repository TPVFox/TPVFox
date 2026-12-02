<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';

class EscrituraPorLotes extends TFModelo
{
    // Las escrituras que van juntas en un lote, y los segundos de pausa entre un lote y el siguiente
    protected $tamano;
    protected $pausa;

    public function __construct($tamano = 1000, $pausa = 0.2)
    {
        $this->tabla = '';
        $this->tamano = max(1, (int) $tamano);
        $this->pausa = max(0, (float) $pausa);
    }

    public function escribir($filas, $escribir)
    {
        // @ Objetivo:
        // Escribir las filas de una tarea larga por lotes, para no cargar la base de la caja: cada lote, una
        // transacción que se confirma —o un punto de guardado si ya hay una transacción abierta—, con una pausa
        // entre uno y otro. Si una escritura falla, se deshace su lote; los anteriores quedan.
        // @ Parametros:
        // $filas -> (array) Lo que se escribe.
        // $escribir -> (callable) Escribe una fila; devuelve false si falla.
        // @ Devolvemos:
        // (bool) Si se escribieron todas.
        $db = self::getDbo();
        $dentro = (int) (new DB($db))->pquery('SELECT @@in_transaction')->fetch_row()[0] === 1;
        $enElLote = 0;
        $lotes = 0;
        foreach ($filas as $fila) {
            if ($enElLote === 0) {
                if ($lotes > 0 && $this->pausa > 0) {
                    usleep((int) ($this->pausa * 1000000));
                }
                $this->empezarLote($db, $dentro);
                $lotes++;
            }
            $bien = false;
            try {
                $bien = $escribir($fila) !== false;
            } catch (\Throwable $e) {
                error_log('EscrituraPorLotes: ' . $e->getMessage());
            }
            if (!$bien) {
                $this->terminarLote($db, $dentro, false);
                return false;
            }
            $enElLote++;
            if ($enElLote >= $this->tamano) {
                $this->terminarLote($db, $dentro, true);
                $enElLote = 0;
            }
        }
        if ($enElLote > 0) {
            $this->terminarLote($db, $dentro, true);
        }
        return true;
    }

    private function empezarLote($db, $dentro)
    {
        if ($dentro) {
            $db->savepoint('lote_tareas');
        } else {
            $db->begin_transaction();
        }
    }

    private function terminarLote($db, $dentro, $confirmar)
    {
        if ($dentro && $confirmar) {
            $db->release_savepoint('lote_tareas');
        } elseif ($dentro) {
            (new DB($db))->execute('ROLLBACK TO SAVEPOINT lote_tareas');
        } elseif ($confirmar) {
            $db->commit();
        } else {
            $db->rollback();
        }
    }
}
