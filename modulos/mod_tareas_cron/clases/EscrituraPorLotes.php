<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';

class EscrituraPorLotes extends TFModelo
{
    // Las escrituras que van juntas en un lote, y los segundos de pausa entre un lote y el siguiente
    protected $tamano;
    protected $pausa;
    // El recorrido en curso: si ya había una transacción abierta, si hay un lote abierto, cuántas escrituras lleva
    // y cuántos lotes se han abierto
    protected $dentro = false;
    protected $abierto = false;
    protected $enElLote = 0;
    protected $lotes = 0;

    public function __construct($tamano = 1000, $pausa = 0.2)
    {
        $this->tabla = '';
        $this->tamano = max(1, (int) $tamano);
        $this->pausa = max(0, (float) $pausa);
    }

    public function empezar()
    {
        // @ Objetivo:
        // Empezar a escribir por lotes, para no cargar la base de la caja: cada lote, una transacción que se confirma
        // —o un punto de guardado si ya hay una transacción abierta—, con una pausa entre uno y otro.
        $this->dentro = (int) (new DB(self::getDbo()))->pquery('SELECT @@in_transaction')->fetch_row()[0] === 1;
        $this->abierto = false;
        $this->enElLote = 0;
        $this->lotes = 0;
    }

    public function antesDeEscribir()
    {
        // @ Objetivo:
        // Abrir un lote si no hay uno abierto; entre un lote y el siguiente, la pausa.
        if (!$this->abierto) {
            if ($this->lotes > 0 && $this->pausa > 0) {
                usleep((int) ($this->pausa * 1000000));
            }
            $this->empezarLote();
            $this->abierto = true;
            $this->lotes++;
        }
    }

    public function escrita()
    {
        // @ Objetivo:
        // Contar una escritura hecha y, con el lote lleno, confirmarlo.
        $this->enElLote++;
        if ($this->enElLote >= $this->tamano) {
            $this->terminarLote(true);
            $this->abierto = false;
            $this->enElLote = 0;
        }
    }

    public function terminar($bien)
    {
        // @ Objetivo:
        // Acabar: si todo fue bien, se confirma el lote abierto; si una escritura falló, se deshace. Los lotes ya
        // confirmados quedan.
        // @ Parametros:
        // $bien -> (bool) Si se escribió todo.
        if ($this->abierto) {
            $this->terminarLote($bien);
            $this->abierto = false;
        }
        $this->enElLote = 0;
    }

    private function empezarLote()
    {
        $db = self::getDbo();
        if ($this->dentro) {
            $db->savepoint('lote_tareas');
        } else {
            $db->begin_transaction();
        }
    }

    private function terminarLote($confirmar)
    {
        $db = self::getDbo();
        if ($this->dentro && $confirmar) {
            $db->release_savepoint('lote_tareas');
        } elseif ($this->dentro) {
            (new DB($db))->execute('ROLLBACK TO SAVEPOINT lote_tareas');
        } elseif ($confirmar) {
            $db->commit();
        } else {
            $db->rollback();
        }
    }
}
