<?php

if (!isset($URLCom)) {
    $URLCom = realpath(__DIR__ . '/../../../');
}

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/MTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/MAvisosPorFecha.php';

class AvisosPorFechaTarea
{
    const DESCRIPCION = 'Crea una incidencia, adjunta al documento, cuando llega su fecha más los días del aviso';

    // Los documentos que guardan cuándo se crearon, con su origen y su vista en las incidencias, y cómo se nombran
    // en el paso de la fecha que cambia
    const DOCUMENTOS = array(
        'Pedido de cliente' => array('mod_ventas', 'pedido', 'del pedido'),
        'Pedido a proveedor' => array('mod_compras', 'pedido', 'del pedido'),
        'Factura de cliente' => array('mod_ventas', 'factura', 'de la factura'),
    );

    const CAMPOS = array(
        array('nombre' => 'documento', 'etiqueta' => 'Documento', 'tipo' => 'lista', 'opciones' => array('Pedido de cliente', 'Pedido a proveedor', 'Factura de cliente'), 'defecto' => 'Pedido de cliente'),
        array('nombre' => 'dias', 'etiqueta' => 'Días respecto a su fecha (0 el mismo día, -2 dos días antes)', 'tipo' => 'numero', 'defecto' => 0),
        array('nombre' => 'estados', 'etiqueta' => 'Estados del documento', 'tipo' => 'varios', 'opciones' => array('Sin guardar', 'Guardado', 'Procesado', 'Facturado'), 'defecto' => array('Sin guardar', 'Guardado')),
        array('nombre' => 'responsable', 'etiqueta' => 'Responsable', 'tipo' => 'usuario'),
        array('nombre' => 'texto', 'etiqueta' => 'Texto: admite {número}, {cliente} o {proveedor} y {fecha}', 'tipo' => 'texto', 'defecto' => 'Expedir el pedido {número} de {cliente}, para el {fecha}'),
    );

    protected MTareasCron $tarea;
    protected MAvisosPorFecha $avisos;
    protected string $delDocumento = 'del documento';

    public function __construct(int $tareaid = 0)
    {
        $this->tarea = new MTareasCron();
        $this->tarea->find($tareaid);
        $this->avisos = new MAvisosPorFecha();
    }

    public function execute()
    {
        // @ Objetivo:
        // Avisar de los documentos cuyo momento cae entre la última ejecución —la primera vez, la activación— y
        // ahora. Un fallo en un documento se anota y se sigue; si falla la lectura, la tarea pasa a error.
        $tarea = $this->tarea->getTareaCron();
        $id = (int) $tarea['id'];
        $parametros = json_decode((string) $tarea['parametros'], true);
        if (!is_array($parametros) || !isset($parametros['documento'], self::DOCUMENTOS[$parametros['documento']])) {
            DiarioCron::log('Avisos por fecha: la tarea no tiene un documento válido', $id, 'error');
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO, $id);
        } else {
            $origen = self::DOCUMENTOS[$parametros['documento']][0];
            $vista = self::DOCUMENTOS[$parametros['documento']][1];
            $this->delDocumento = self::DOCUMENTOS[$parametros['documento']][2];
            $estados = array();
            if (isset($parametros['estados']) && is_array($parametros['estados'])) {
                $estados = $parametros['estados'];
            }
            $dias = isset($parametros['dias']) ? (int) $parametros['dias'] : 0;
            // La ventana: desde la última ejecución, pero nunca antes de la activación
            $desde = max((string) $tarea['ultima_ejecucion'], (string) $tarea['fecha_activacion']);
            if ($desde !== '' && count($estados) > 0) {
                $documentos = $this->avisos->documentosQueTocan(ClaseIncidencia::DOCUMENTOS[$origen][$vista], $estados, $dias, $desde, date(FORMATO_FECHA_MYSQL));
                if (isset($documentos['error'])) {
                    error_log('AvisosPorFechaTarea: ' . json_encode($documentos['error']));
                    $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO, $id);
                } else {
                    $this->avisarDocumentos($tarea, $parametros, $origen, $vista, $documentos['datos'] ?? array());
                }
            }
        }
    }

    public function avisarDocumentos($tarea, $parametros, $origen, $vista, $documentos)
    {
        // @ Objetivo:
        // Avisar de cada documento. El responsable, si sigue activo, o «Sin asignar» (0) si se eligió así; si no
        // —de baja o sin guardar—, el de las tareas, y el texto lo dice; sin ninguno activo, o con las tareas
        // «Sin asignar», queda sin asignar.
        // Firma quien la activó. Un documento que falla se anota en el diario y se sigue con los demás.
        // @ Parametros:
        // $tarea -> (array) La fila de la tarea.
        // $parametros -> (array) Sus valores.
        // $origen, $vista -> (string) El documento, como en las incidencias.
        // $documentos -> (array) Los documentos a los que les toca.
        $id = (int) $tarea['id'];
        $nota = '';
        // -1: ninguno guardado, que no es lo mismo que elegir «Sin asignar»
        $responsable = -1;
        if (isset($parametros['responsable'])) {
            $responsable = (int) $parametros['responsable'];
        }
        if ($responsable !== 0 && !$this->tarea->usuarioActivo($responsable)) {
            $configuracion = (new ConfiguracionTareas())->leer();
            $responsable = 0;
            if ($this->tarea->usuarioActivo((int) $configuracion['responsable'])) {
                $responsable = (int) $configuracion['responsable'];
            }
            $nota = ' (el responsable del aviso está de baja)';
        }
        $firma = (int) $tarea['id_usuario_activa'];
        if (!$this->tarea->usuarioActivo($firma)) {
            $firma = 1;
        }
        $incidencia = new ClaseIncidencia($this->tarea->conexion());
        $texto = isset($parametros['texto']) ? (string) $parametros['texto'] : '';
        foreach ($documentos as $fila) {
            $aviso = $this->avisar($incidencia, $tarea, $origen, $vista, $fila, $texto, $nota, $responsable, $firma);
            if (isset($aviso['error'])) {
                error_log('AvisosPorFechaTarea: ' . $aviso['error']);
                DiarioCron::log('Avisos por fecha: no se pudo avisar del documento ' . $fila['id'] . ': ' . $aviso['error'], $id, 'error');
            }
        }
    }

    public function avisar($incidencia, $tarea, $origen, $vista, $fila, $texto, $nota, $responsable, $firma)
    {
        // @ Objetivo:
        // La incidencia de un documento: la nueva, para el responsable, y el paso que la adjunta al documento, con
        // la tarea y la fecha avisada en sus datos. Si ya tiene una de esta tarea y su fecha cambió, un paso en
        // ella que lo dice, sin cambiar su responsable ni su estado.
        // @ Devolvemos:
        // array vacío, o con 'error' si no se pudo.
        $respuesta = array();
        $id = (int) $tarea['id'];
        $avisado = null;
        foreach ($incidencia->incidenciasAdjuntas($fila['id'], $origen, $vista) as $paso) {
            $datos = json_decode((string) $paso['datos'], true);
            if (is_array($datos) && isset($datos['tarea']) && (int) $datos['tarea'] === $id) {
                // El último paso de la tarea tiene la fecha que se avisó la última vez
                if ($avisado === null || (int) $paso['id'] > (int) $avisado['id']) {
                    $avisado = $paso;
                    $avisado['fechaDocumento'] = isset($datos['fechaDocumento']) ? (string) $datos['fechaDocumento'] : '';
                }
            }
        }
        $datos = json_encode(array('vista' => $vista, 'idReal' => (string) $fila['id'], 'tarea' => $id, 'fechaDocumento' => $fila['fecha']));
        if ($avisado !== null && $avisado['fechaDocumento'] !== (string) $fila['fecha']) {
            $mensaje = 'La fecha ' . $this->delDocumento . ' ha cambiado del ' . date('d-m-Y', strtotime($avisado['fechaDocumento']))
                . ' al ' . date('d-m-Y', strtotime($fila['fecha']));
            $estado = (string) array_search($avisado['estadoActual'], ClaseIncidencia::ESTADOS, true);
            $cambio = $incidencia->addIncidencia($origen, $datos, $mensaje, $estado, (int) $avisado['num_incidencia'], false, $firma);
            if (isset($cambio['error'])) {
                $respuesta['error'] = 'no se anotó el cambio de fecha en la incidencia ' . $avisado['num_incidencia'];
            }
        } elseif ($avisado === null) {
            $mensaje = str_replace(
                array('{número}', '{cliente}', '{proveedor}', '{fecha}'),
                array((string) $fila['numero'], (string) $fila['tercero'], (string) $fila['tercero'], date('d-m-Y', strtotime($fila['fecha']))),
                $texto
            ) . $nota;
            $alta = $incidencia->addIncidencia('mod_tareas_cron', json_encode(array('usuarioSelec' => (string) $responsable)), $mensaje, '0', 0, false, $firma);
            if (isset($alta['error'])) {
                $respuesta['error'] = 'no se creó la incidencia';
            } else {
                $paso = $incidencia->datosIncidencia($alta['id']);
                $adjunto = $incidencia->addIncidencia($origen, $datos, 'Aviso de la tarea ' . $tarea['nombre'], '0', (int) $paso['num_incidencia'], false, $firma);
                if (isset($adjunto['error'])) {
                    $respuesta['error'] = 'no se adjuntó la incidencia ' . $paso['num_incidencia'];
                }
            }
        }
        return $respuesta;
    }
}
