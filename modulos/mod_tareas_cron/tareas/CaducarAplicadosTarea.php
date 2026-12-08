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

class CaducarAplicadosTarea
{
    // Un aplicado que nadie atendió no se queda abierto para siempre
    const DESCRIPCION = 'Anula los aplicados de un conteo abiertos desde hace más días que el plazo; su incidencia sigue abierta con el texto';

    const TEXTO = 'Caducó a los {días} días sin averiguar qué pasó. Se anuló el aplicado nº {aplicado} del producto «{producto}» ({diferencia}, del conteo de la hoja nº {hoja} del {fecha}): el stock vuelve a como estaba antes de aplicarlo. Para decidir: vuelve a contar el producto (Reconteo en la lista de hojas), compara en su mayor el conteo de la hoja nº {hoja} con el nuevo y aplica el que corresponda desde su hoja. El conteo de la hoja nº {hoja} se puede volver a aplicar.';

    const CAMPOS = array(
        array('nombre' => 'dias', 'etiqueta' => 'Días desde que se aplicó, sin resolver', 'tipo' => 'numero', 'defecto' => 28),
        array('nombre' => 'texto', 'etiqueta' => 'Texto: admite {días}, {aplicado}, {producto}, {diferencia}, {hoja} y {fecha}', 'tipo' => 'textolargo', 'defecto' => self::TEXTO),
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
        // Anular entero cada aplicado «Activo» que pasó el plazo desde que se aplicó, sin resolverla: el texto relleno es su
        // paso, firmado por quien activó la tarea. Uno que no se anula (en un temporal) se anota y se sigue; sin días
        // válidos, la tarea pasa a error sin anular nada.
        $tarea = $this->tarea->getTareaCron();
        $id = (int) $tarea['id'];
        $parametros = json_decode((string) $tarea['parametros'], true);
        $dias = 0;
        $texto = self::TEXTO;
        if (is_array($parametros)) {
            if (isset($parametros['dias']) && is_numeric($parametros['dias'])) {
                $dias = (int) $parametros['dias'];
            }
            if (isset($parametros['texto']) && trim((string) $parametros['texto']) !== '') {
                $texto = (string) $parametros['texto'];
            }
        }
        if ($dias < 1) {
            DiarioCron::log('Caducar aplicados: la tarea no tiene un número de días válido', $id, 'error');
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO, $id);
        } else {
            $this->caducar($id, $dias, $texto, (int) $tarea['id_usuario_activa']);
        }
    }

    private function caducar($id, $dias, $texto, $firma)
    {
        // @ Objetivo:
        // Anular los aplicados que pasaron el plazo, con el texto como paso de su incidencia.
        // @ Parametros:
        //  $id -> (int) la tarea, para su diario; $dias -> (int) el plazo; $texto -> (string) el paso, con sus marcas;
        //  $firma -> (int) quien activó la tarea; si ya no está activo, el usuario 1.
        // @ Devolvemos:
        //  Nada: lo que no se anula queda en el diario.
        if (!$this->tarea->usuarioActivo($firma)) {
            $firma = 1;
        }
        $hojas = new ClaseHojasConteo();
        // Antes de caducar, los que apuntan a un temporal que ya no los tiene se sueltan, con su paso
        if ($hojas->soltarTemporalesPerdidos($firma) === false) {
            DiarioCron::log('Caducar aplicados: no se pudieron revisar los albaranes temporales', $id, 'error');
        }
        foreach ($hojas->aplicadosCaducados($dias) as $fila) {
            $paso = strtr($texto, array(
                '{días}' => (string) $dias,
                '{aplicado}' => (string) $fila['id'],
                '{producto}' => (string) $fila['producto'],
                '{diferencia}' => (string) $fila['diferencia'],
                '{hoja}' => (string) $fila['hoja'],
                '{fecha}' => (string) $fila['fecha'],
            ));
            $anulado = $hojas->anularAplicado($fila['id'], '', $paso, $firma, true);
            if (empty($anulado['ok'])) {
                $motivo = 'no se pudo escribir';
                if (isset($anulado['motivo'])) {
                    $motivo = $anulado['motivo'];
                }
                DiarioCron::log('Caducar aplicados: no se anuló el aplicado nº ' . $fila['id'] . ': ' . $motivo, $id, 'error');
                // En su temporal, su incidencia lo dice una vez
                if (!$hojas->avisarTemporalOlvidado($fila['id'], $firma)) {
                    DiarioCron::log('Caducar aplicados: no se anotó en la incidencia del aplicado nº ' . $fila['id'], $id, 'error');
                }
            }
        }
    }
}
