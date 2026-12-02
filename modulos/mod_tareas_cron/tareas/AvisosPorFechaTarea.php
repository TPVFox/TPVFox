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
            return;
        }
        [$origen, $vista] = self::DOCUMENTOS[$parametros['documento']];
        $this->delDocumento = self::DOCUMENTOS[$parametros['documento']][2];
        $documento = ClaseIncidencia::DOCUMENTOS[$origen][$vista];
        $estados = isset($parametros['estados']) && is_array($parametros['estados']) ? $parametros['estados'] : array();
        $dias = isset($parametros['dias']) ? (int) $parametros['dias'] : 0;

        // La ventana: desde la última ejecución, pero nunca antes de la activación
        $desde = max((string) $tarea['ultima_ejecucion'], (string) $tarea['fecha_activacion']);
        $ahora = date(FORMATO_FECHA_MYSQL);
        if ($desde === '' || count($estados) === 0) {
            return;
        }
        $documentos = $this->avisos->documentosQueTocan($documento, $estados, $dias, $desde, $ahora);
        if (isset($documentos['error'])) {
            error_log('AvisosPorFechaTarea: ' . json_encode($documentos['error']));
            $this->tarea->updateEstado(MTareasCron::ESTADO_ERROR_EN_PROCESO, $id);
            return;
        }

        // El responsable, si sigue activo; si no, el de las tareas, y el texto lo dice. Firma quien la activó.
        $nota = '';
        $responsable = isset($parametros['responsable']) ? (int) $parametros['responsable'] : 0;
        if (!$this->tarea->usuarioActivo($responsable)) {
            $configuracion = (new ConfiguracionTareas())->leer();
            $responsable = $this->tarea->usuarioActivo((int) $configuracion['responsable']) ? (int) $configuracion['responsable'] : 1;
            $nota = ' (el responsable del aviso está de baja)';
        }
        $firma = (int) $tarea['id_usuario_activa'];
        if (!$this->tarea->usuarioActivo($firma)) {
            $firma = 1;
        }

        $incidencia = new ClaseIncidencia($this->tarea->conexion());
        foreach ($documentos['datos'] ?? array() as $fila) {
            try {
                $this->avisar($incidencia, $tarea, $origen, $vista, $fila, (string) ($parametros['texto'] ?? ''), $nota, $responsable, $firma);
            } catch (\Throwable $e) {
                error_log('AvisosPorFechaTarea: ' . $e->getMessage());
                DiarioCron::log('Avisos por fecha: no se pudo avisar del documento ' . $fila['id'] . ': ' . $e->getMessage(), $id, 'error');
            }
        }
    }

    public function avisar($incidencia, $tarea, $origen, $vista, $fila, $texto, $nota, $responsable, $firma)
    {
        // @ Objetivo:
        // La incidencia de un documento: la nueva, para el responsable, y el paso que la adjunta al documento, con
        // la tarea y la fecha avisada en sus datos. Si ya tiene una de esta tarea y su fecha cambió, un paso en
        // ella que lo dice, sin cambiar su responsable ni su estado.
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
        if ($avisado !== null) {
            if ($avisado['fechaDocumento'] !== (string) $fila['fecha']) {
                $mensaje = 'La fecha ' . $this->delDocumento . ' ha cambiado del ' . date('d-m-Y', strtotime($avisado['fechaDocumento']))
                    . ' al ' . date('d-m-Y', strtotime($fila['fecha']));
                $estado = (string) array_search($avisado['estadoActual'], ClaseIncidencia::ESTADOS, true);
                $datos = json_encode(array('vista' => $vista, 'idReal' => (string) $fila['id'], 'tarea' => $id, 'fechaDocumento' => $fila['fecha']));
                $cambio = $incidencia->addIncidencia($origen, $datos, $mensaje, $estado, (int) $avisado['num_incidencia'], false, $firma);
                if (isset($cambio['error'])) {
                    throw new \RuntimeException('no se anotó el cambio de fecha en la incidencia ' . $avisado['num_incidencia']);
                }
            }
            return;
        }
        $mensaje = str_replace(
            array('{número}', '{cliente}', '{proveedor}', '{fecha}'),
            array((string) $fila['numero'], (string) $fila['tercero'], (string) $fila['tercero'], date('d-m-Y', strtotime($fila['fecha']))),
            $texto
        ) . $nota;
        $alta = $incidencia->addIncidencia('mod_tareas_cron', json_encode(array('usuarioSelec' => (string) $responsable)), $mensaje, '0', 0, false, $firma);
        if (isset($alta['error'])) {
            throw new \RuntimeException('no se creó la incidencia');
        }
        $paso = $incidencia->datosIncidencia($alta['id']);
        $datos = json_encode(array('vista' => $vista, 'idReal' => (string) $fila['id'], 'tarea' => $id, 'fechaDocumento' => $fila['fecha']));
        $adjunto = $incidencia->addIncidencia($origen, $datos, 'Aviso de la tarea ' . $tarea['nombre'], '0', (int) $paso['num_incidencia'], false, $firma);
        if (isset($adjunto['error'])) {
            throw new \RuntimeException('no se adjuntó la incidencia ' . $paso['num_incidencia']);
        }
    }
}
