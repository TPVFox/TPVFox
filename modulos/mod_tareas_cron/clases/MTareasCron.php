<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';

class MTareasCron extends TFModelo
{
    const ESTADO_ACTIVO = 1,
        ESTADO_EN_PROCESO = 2,
        ESTADO_BAJA = 0,
        ESTADO_FICHERO_NO_ENCONTRADO = 3,
        ESTADO_ERROR_EN_PROCESO = 4;

    const PERIODO_MINUTOS = 1,
        PERIODO_HORAS = 2,
        PERIODO_DIAS = 3,
        PERIODO_MESES = 4;

    private array $textosEstado = [
        'Baja',
        'activo',
        'En proceso',
        'Fichero no encontrado',
        'Error',
    ];

    private array $textosPeriodo = [
        1 => 'Minutos',
        2 => 'Horas',
        3 => 'Días',
        4 => 'Meses',

    ];

    private array $tareaCron = [];

    public function textoEstado($estado = 1)
    {
        return $this->textosEstado[$estado];
    }

    public function textoPeriodo($tipo_periodo = 1)
    {
        return $this->textosPeriodo[$tipo_periodo];
    }

    public function getTipoPeriodos()
    {
        return $this->textosPeriodo;
    }

    public function __construct()
    {
        $this->tabla = 'tareas_cron';
        $this->_initTareaCron();
    }

    protected function _initTareaCron(): void
    {
        $this->tareaCron = [
            'id' => null,
            'nombre' => '',
            'cantidad_periodo' => '',
            'tipo_periodo' => self::PERIODO_MINUTOS,
            'nombre_clase' => '',
            'inicio_ejecucion' => date(FORMATO_FECHA_INPUT),
            'ultima_ejecucion' => null,
            'estado' => self::ESTADO_ACTIVO,
            'tiempo_maximo' => 10,
            'id_usuario_activa' => null,
            'fecha_activacion' => null,
            'parametros' => null,
        ];
    }

    public function getTareaCron()
    {
        return $this->tareaCron;
    }

    public function leer(int $id = 0)
    {
        $sql = 'SELECT * FROM ' . $this->tabla . ' WHERE id= ' . $id;

        return $this->consulta($sql)['datos'] ? $this->consulta($sql)['datos'][0] : null;
    }

    public function existe(int $id = 0)
    {
        $sql = 'SELECT count(id) AS contador FROM ' . $this->tabla . ' WHERE id= ' . $id;
        $resultado = $this->consulta($sql)['datos'] ? $this->consulta($sql)['datos'][0] : ['contador' => null];

        return $resultado['contador'];
    }

    public function getTareas($estado = '')
    {
        // Con el nombre de quien activó cada tarea
        $sql = 'SELECT t.*, u.nombre AS activada_por FROM ' . $this->tabla . ' AS t LEFT JOIN usuarios AS u ON u.id = t.id_usuario_activa';

        return $this->consulta($sql)['datos'];
    }

    public function getTareasFiltro($filtro = '', $params = array())
    {
        // @ Objetivo:
        // Las tareas de la lista, con el filtro y el orden del buscador y el paginado, y quién las activó.
        $sql = 'SELECT t.*, u.nombre AS activada_por FROM ' . $this->tabla . ' AS t LEFT JOIN usuarios AS u ON u.id = t.id_usuario_activa ' . $filtro;
        $resultado = $this->consulta($sql, $params);
        return $resultado['datos'] ?? array();
    }

    public function getTareasQueRequierenAtencion()
    {
        // Las que están en proceso, en error o sin fichero
        $sql = 'SELECT id, nombre, estado FROM ' . $this->tabla . ' WHERE estado IN (' . self::ESTADO_EN_PROCESO . ', ' . self::ESTADO_FICHERO_NO_ENCONTRADO . ', ' . self::ESTADO_ERROR_EN_PROCESO . ') ORDER BY nombre';
        $resultado = $this->consulta($sql);
        return $resultado['datos'] ?? array();
    }

    public function getTareasActivas()
    {

        $sql = 'SELECT * FROM ' . $this->tabla
            . ' WHERE estado = 1';

        return $this->consulta($sql)['datos'];
    }

    public function initTareaCron()
    {
        $this->_initTareaCron();
        return $this->tareaCron;
    }

    public function find(int $tareaId)
    {
        $this->_initTareaCron();
        $sql = 'SELECT * FROM ' . $this->tabla . ' WHERE id=' . $tareaId . ' LIMIT 1';
        $resultado = $this->consulta($sql);
        $resultado = $resultado['datos'] ? ($resultado['datos'][0]) : [];
        if ($resultado) {
            foreach ($this->tareaCron as $indice => $valor) {
                $this->tareaCron[$indice] = $resultado[$indice];
            }
        }
        return $this->tareaCron;
    }

    public function crear($datos)
    {
        return $this->insert($datos);
    }

    public function actualizar($datos, $tareaId = null)
    {
        $tareaId = $tareaId ?: $datos['id'];
        return $this->update($datos, ['id =' . $tareaId], false, true);
    }

    public function reservar(int $tareaId, string $ahora, bool $soloActiva = true, ?string $antesDe = null)
    {
        // @ Objetivo:
        // Pasar la tarea a en proceso con una sola sentencia, solo si nadie la ha lanzado ya y no corre otra
        // de su clase. El planificador la pide activa y que todavía le toque ($antesDe: su última ejecución,
        // anterior a esa hora); la ejecución manual, en cualquier estado salvo en proceso.
        // @ Devolvemos:
        // (bool) true si la reservó.
        $sql = 'UPDATE ' . $this->tabla . ' AS t SET t.estado = ' . self::ESTADO_EN_PROCESO . ', t.inicio_proceso = ?'
            . ' WHERE t.id = ?'
            . ($soloActiva ? ' AND t.estado = ' . self::ESTADO_ACTIVO : ' AND t.estado <> ' . self::ESTADO_EN_PROCESO)
            . ' AND NOT EXISTS (SELECT 1 FROM (SELECT nombre_clase FROM ' . $this->tabla . ' WHERE estado = ' . self::ESTADO_EN_PROCESO . ') AS enProceso'
            . ' WHERE enProceso.nombre_clase = t.nombre_clase)';
        $params = array($ahora, $tareaId);
        if ($antesDe !== null) {
            $sql .= ' AND (t.ultima_ejecucion IS NULL OR t.ultima_ejecucion < ?)';
            $params[] = $antesDe;
        }
        $resultado = $this->consultaDML($sql, $params);
        return $resultado !== false && (int) $resultado['affected_rows'] === 1;
    }

    public function terminar(int $tareaId, int $estado, ?string $ejecutada = null)
    {
        // @ Objetivo:
        // Soltar la reserva con el estado en que queda la tarea y, si terminó bien, su última ejecución.
        $sql = 'UPDATE ' . $this->tabla . ' SET estado = ?, inicio_proceso = NULL';
        $params = array($estado);
        if ($ejecutada !== null) {
            $sql .= ', ultima_ejecucion = ?';
            $params[] = $ejecutada;
        }
        $sql .= ' WHERE id = ?';
        $params[] = $tareaId;
        return $this->consultaDML($sql, $params);
    }

    public function leerEstado(int $tareaId)
    {
        $tarea = $this->leer($tareaId);
        return $tarea ? (int) $tarea['estado'] : null;
    }

    public function colgadas(string $ahora)
    {
        // @ Objetivo:
        // Las tareas que llevan en proceso más que su tiempo máximo, y las que están en proceso sin hora de
        // reserva: se quedaron así fuera del planificador y bloquearían su clase para siempre.
        $sql = 'SELECT id, nombre, tiempo_maximo, inicio_proceso FROM ' . $this->tabla . ' WHERE estado = ?'
            . ' AND (inicio_proceso IS NULL OR inicio_proceso < DATE_SUB(?, INTERVAL tiempo_maximo MINUTE))';
        $resultado = $this->consulta($sql, array(self::ESTADO_EN_PROCESO, $ahora));
        return $resultado['datos'] ?? [];
    }

    public function usuarioActivo($idUsuario)
    {
        // Si el usuario existe y está activo
        $resultado = $this->consulta('SELECT id FROM usuarios WHERE id = ? AND estado = "activo"', array((int) $idUsuario));
        return !empty($resultado['datos']);
    }

    public function claseEnProceso(int $tareaId)
    {
        // Si la tarea, u otra de su clase, está en proceso
        $sql = 'SELECT COUNT(*) AS contador FROM ' . $this->tabla . ' WHERE estado = ? AND nombre_clase = (SELECT nombre_clase FROM ' . $this->tabla . ' WHERE id = ?)';
        $resultado = $this->consulta($sql, array(self::ESTADO_EN_PROCESO, $tareaId));
        return $resultado['datos'] && (int) $resultado['datos'][0]['contador'] > 0;
    }

    public function hayIncidenciaAbierta(string $mensaje)
    {
        // Si las tareas tienen ya una incidencia sin resolver con ese texto
        $sql = 'SELECT c.id FROM modulo_incidenciat c JOIN modulo_incidencia a ON a.num_incidencia = c.id'
            . ' WHERE c.origen = ? AND c.estado <> ? AND a.mensaje = ? LIMIT 1';
        $resultado = $this->consulta($sql, array('mod_tareas_cron', 'Resuelta', $mensaje));
        return !empty($resultado['datos']);
    }

    public function conexion()
    {
        // La conexión de la base, para las clases que la piden, como las incidencias
        return self::getDbo();
    }

    public function nombreUsuario($idUsuario)
    {
        // El nombre de un usuario, para enseñar quién activó la tarea
        $resultado = $this->consulta('SELECT nombre FROM usuarios WHERE id = ?', array((int) $idUsuario));
        return $resultado['datos'] ? $resultado['datos'][0]['nombre'] : '';
    }

    public function tieneEjecuciones(int $tareaId = 0)
    {
        // Si la tarea tiene alguna entrada en el diario
        $resultado = $this->consulta('SELECT count(id) AS contador FROM diario_cron WHERE tarea_id = ?', array($tareaId));
        return $resultado['datos'] && (int) $resultado['datos'][0]['contador'] > 0;
    }

    public function eliminar($tareaId = 0)
    {
        $sql = 'DELETE FROM  ' . $this->tabla . ' WHERE id=' . $tareaId;
        return $this->consultaDML($sql);
    }

    public function updateEstado($estado = Self::ESTADO_ACTIVO, $id = 0)
    {
        $tareaId = $id != 0 ? $id : $this->tareaCron['id'];
        $sql = 'UPDATE  ' . $this->tabla . ' SET estado=' . $estado . ' WHERE id=' . $tareaId;
        return $this->consultaDML($sql);
    }

    public function updateFechaEjecucion($tareaId, $withEstadoActivo = true)
    {
        $sql = 'UPDATE  ' . $this->tabla . ' SET ultima_ejecucion="' . date(FORMATO_FECHA_MYSQL) . '"';
        if ($withEstadoActivo) {
            $sql .= ', estado=' . Self::ESTADO_ACTIVO;
        }
        $sql .= ' WHERE id=' . $tareaId;

        return $this->consultaDML($sql);
    }
}
