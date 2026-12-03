<?php

include_once __DIR__ . '/../../../inicial.php';
//include_once 'inicial.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/MTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/CTareasCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/DiarioCron.php';
include_once $URLCom . '/modulos/mod_tareas_cron/clases/ConfiguracionTareas.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
//

class TareasCron
{
    protected $URLCom;

    public function __construct($urlcom)
    {
        $this->URLCom = $urlcom;
    }

    public function horaQueToca(array $tarea, DateTime $ahora): array
    {
        // @ Objetivo:
        // Saber si a una tarea le toca: la última hora a la que le tocaba es su inicio más los periodos
        // enteros que caben hasta ahora. Los días, a la misma hora de cada día; los meses, de calendario.
        // @ Devolvemos:
        // array('antesDeInicio' => bool, 'hora' => DateTime|null, 'siguiente' => DateTime|null, 'toca' => bool)
        $respuesta = array('antesDeInicio' => false, 'hora' => null, 'siguiente' => null, 'toca' => false);
        $inicio = date_create($tarea['inicio_ejecucion']);
        $cantidad = (int) $tarea['cantidad_periodo'];
        if ($inicio > $ahora) {
            $respuesta['antesDeInicio'] = true;
        } elseif ($cantidad <= 0) {
            // Sin periodo le toca en cada pasada
            $respuesta['hora'] = clone $ahora;
            $respuesta['toca'] = true;
        } else {
            switch ((int) $tarea['tipo_periodo']) {
                case MTareasCron::PERIODO_DIAS:
                    $dias = (int) $inicio->diff($ahora)->days;
                    $veces = intdiv($dias, $cantidad) * $cantidad;
                    $hora = (clone $inicio)->modify('+' . $veces . ' days');
                    if ($hora > $ahora) {
                        $veces -= $cantidad;
                        $hora = (clone $inicio)->modify('+' . $veces . ' days');
                    }
                    $siguiente = (clone $inicio)->modify('+' . ($veces + $cantidad) . ' days');
                    break;
                case MTareasCron::PERIODO_MESES:
                    $meses = ((int) $ahora->format('Y') - (int) $inicio->format('Y')) * 12 + (int) $ahora->format('n') - (int) $inicio->format('n');
                    $veces = intdiv($meses, $cantidad) * $cantidad;
                    $hora = $this->sumarMeses($inicio, $veces);
                    if ($hora > $ahora) {
                        $veces -= $cantidad;
                        $hora = $this->sumarMeses($inicio, $veces);
                    }
                    $siguiente = $this->sumarMeses($inicio, $veces + $cantidad);
                    break;
                default:
                    // Minutos y horas; un tipo que no es ninguno de los cuatro, en minutos
                    $segundos = $cantidad * ((int) $tarea['tipo_periodo'] === MTareasCron::PERIODO_HORAS ? 3600 : 60);
                    $transcurridos = $ahora->getTimestamp() - $inicio->getTimestamp();
                    $veces = intdiv($transcurridos, $segundos);
                    $hora = (clone $inicio)->setTimestamp($inicio->getTimestamp() + $veces * $segundos);
                    $siguiente = (clone $inicio)->setTimestamp($inicio->getTimestamp() + ($veces + 1) * $segundos);
            }
            $respuesta['hora'] = $hora;
            $respuesta['siguiente'] = $siguiente;
            $respuesta['toca'] = empty($tarea['ultima_ejecucion']) || date_create($tarea['ultima_ejecucion']) < $hora;
        }
        return $respuesta;
    }

    private function sumarMeses(DateTime $inicio, int $meses): DateTime
    {
        // El mismo día y hora, $meses después; el último día del mes si ese es más corto
        $total = (int) $inicio->format('Y') * 12 + (int) $inicio->format('n') - 1 + $meses;
        $ano = intdiv($total, 12);
        $mes = $total % 12 + 1;
        $dia = min((int) $inicio->format('j'), (int) date('t', mktime(0, 0, 0, $mes, 1, $ano)));
        return (clone $inicio)->setDate($ano, $mes, $dia);
    }

    public function execute(): void
    {
        $tareaCron = new MTareasCron();
        $ahora = date_create(date(FORMATO_FECHA_MYSQL));
        DiarioCron::log('Empezamos');
        // Las que llevan en proceso más que su tiempo máximo se dan por colgadas
        foreach ($tareaCron->colgadas($ahora->format(FORMATO_FECHA_MYSQL)) as $colgada) {
            $tareaCron->terminar((int) $colgada['id'], MTareasCron::ESTADO_ERROR_EN_PROCESO);
            $motivo = $colgada['inicio_proceso'] === null ? 'está en proceso sin hora de reserva' : 'lleva en proceso más de ' . $colgada['tiempo_maximo'] . ' minutos';
            DiarioCron::log('Tarea ' . $colgada['nombre'] . ' colgada: ' . $motivo, (int) $colgada['id'], 'error');
            $this->avisarFallo($tareaCron, (int) $colgada['id'], 'La tarea ' . $colgada['nombre'] . ' se ha quedado colgada: ' . $motivo);
        }
        $tareas = $tareaCron->getTareasActivas();
        if ($tareas) {
            DiarioCron::log('Hay tareas');
            foreach ($tareas as $tarea) {
                $id = (int) $tarea['id'];
                // Un nombre con barras o puntos saldría de la carpeta de tareas: no se forma la ruta
                if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $tarea['nombre_clase'])) {
                    $tareaCron->updateEstado(MTareasCron::ESTADO_FICHERO_NO_ENCONTRADO, $id);
                    DiarioCron::log('No ejecuta tarea: el nombre de la clase no es válido', $id);
                    continue;
                }
                $ruta = $this->URLCom . '/modulos/mod_tareas_cron/tareas/' . $tarea['nombre_clase'] . '.php';
                if (!file_exists($ruta)) {
                    $tareaCron->updateEstado(MTareasCron::ESTADO_FICHERO_NO_ENCONTRADO, $id);
                    error_log('fichero no encontrado-->' . $ruta);
                    DiarioCron::log('No ejecuta tarea ' . $tarea['nombre'] . ': no se encuentra su fichero', $id, 'error');
                    $this->avisarFallo($tareaCron, $id, 'La tarea ' . $tarea['nombre'] . ' no se puede lanzar: no se encuentra su fichero');
                    continue;
                }
                $toca = $this->horaQueToca($tarea, $ahora);
                if ($toca['antesDeInicio']) {
                    DiarioCron::log('No ejecuta tarea ' . $tarea['nombre'] . ':fecha inicio no ha pasado', $id);
                    continue;
                }
                if (!$toca['toca']) {
                    DiarioCron::log('No le toca hasta el ' . $toca['siguiente']->format('d-m-Y H:i'), $id);
                    continue;
                }
                // La reserva: solo si sigue activa, si todavía le toca y si no corre otra de su clase
                $antesDe = (int) $tarea['cantidad_periodo'] > 0 ? $toca['hora']->format(FORMATO_FECHA_MYSQL) : null;
                if (!$tareaCron->reservar($id, $ahora->format(FORMATO_FECHA_MYSQL), true, $antesDe)) {
                    DiarioCron::log('No ejecuta tarea ' . $tarea['nombre'] . ': ya se lanzó o corre otra de su clase', $id);
                    continue;
                }
                DiarioCron::log('ejecutar', $id);
                DiarioCron::log('estoy:' . $ruta, $id);
                DiarioCron::log('Ejecuta tarea ' . $tarea['nombre'], $id);
                $resultado = $this->lanzar($tareaCron, $tarea, $ruta, MTareasCron::ESTADO_ACTIVO, $ahora->format(FORMATO_FECHA_MYSQL));
                if ($resultado['resultado'] === 'error') {
                    $this->avisarFallo($tareaCron, $id, 'La tarea ' . $tarea['nombre'] . ' ha fallado: ' . $resultado['mensaje']);
                }
            }
        }
    }

    public function avisarFallo(MTareasCron $tareaCron, int $idTarea, string $mensaje): void
    {
        // @ Objetivo:
        // Crear la incidencia de una tarea que pasa a error: para el responsable de las tareas, firmada por quien
        // la activó. Con las tareas «Sin asignar» (0), o el responsable de baja, queda sin asignar; si quien la
        // activó ya no está activo, firma el administrador (usuario 1). Si no se puede crear, se anota en el diario
        // y la pasada sigue.
        try {
            $configuracion = (new ConfiguracionTareas())->leer();
            $responsable = (int) $configuracion['responsable'];
            if (!$tareaCron->usuarioActivo($responsable)) {
                $responsable = 0;
            }
            $tarea = $tareaCron->leer($idTarea);
            $firma = $tarea && !empty($tarea['id_usuario_activa']) ? (int) $tarea['id_usuario_activa'] : 1;
            if (!$tareaCron->usuarioActivo($firma)) {
                $firma = 1;
            }
            $incidencia = new ClaseIncidencia($tareaCron->conexion());
            $alta = $incidencia->addIncidencia('mod_tareas_cron', json_encode(array('usuarioSelec' => (string) $responsable)), $mensaje, '0', 0, false, $firma);
            if (isset($alta['error'])) {
                DiarioCron::log('No se pudo crear la incidencia del fallo', $idTarea, 'error');
            }
        } catch (\Throwable $e) {
            error_log('TareasCron: incidencia: ' . $e->getMessage());
            DiarioCron::log('No se pudo crear la incidencia del fallo', $idTarea, 'error');
        }
    }

    public function ejecutarUna(int $id): array
    {
        // @ Objetivo:
        // Correr una tarea pedida a mano, como lo hace el proceso aparte (executeWithCron.php --tarea=N): con la
        // reserva por clase, aunque esté de baja (sigue de baja), y su resultado en el diario.
        // @ Devolvemos:
        // array('mensaje' => string, 'error' => 0|1|3|4|5), o array('data' => null, 'error' => 2) si no existe.
        $tareaCron = new MTareasCron();
        $tarea = $tareaCron->leer($id);
        if (!$tarea) {
            $respuesta = array('data' => null, 'error' => 2);
        } else {
            $clase = (string) $tarea['nombre_clase'];
            $ruta = $this->URLCom . '/modulos/mod_tareas_cron/tareas/' . $clase . '.php';
            $nombreRuta = './tareas/' . $clase . '.php';
            $ahora = date(FORMATO_FECHA_MYSQL);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $clase)) {
                // Un nombre con barras o puntos saldría de la carpeta de tareas: no se forma la ruta
                $respuesta = array('mensaje' => 'NO ejecutable ---> el nombre de la clase no es válido', 'error' => 1);
            } elseif (!file_exists($ruta)) {
                $tareaCron->updateEstado(MTareasCron::ESTADO_FICHERO_NO_ENCONTRADO, $id);
                $respuesta = array('mensaje' => 'NO ejecutable --->' . $nombreRuta, 'error' => 1);
            } elseif (!$tareaCron->reservar($id, $ahora, false)) {
                // En proceso, o corre otra de su clase: no se lanza otra vez
                $respuesta = array('mensaje' => 'NO ejecutable ---> la tarea, u otra de su clase, está en proceso', 'error' => 5);
            } else {
                // Una de baja lanzada a mano sigue de baja; las demás quedan activas si terminan bien
                $estadoFinal = (int) $tarea['estado'] === MTareasCron::ESTADO_BAJA ? MTareasCron::ESTADO_BAJA : MTareasCron::ESTADO_ACTIVO;
                $resultado = $this->lanzar($tareaCron, $tarea, $ruta, $estadoFinal, $ahora);
                if ($resultado['error'] === 0) {
                    $respuesta = array('mensaje' => 'ejecutado --->' . $nombreRuta, 'error' => 0);
                } elseif ($resultado['error'] === 3) {
                    $respuesta = array('mensaje' => 'NO ejecutable ---> ' . $resultado['mensaje'], 'error' => 3);
                } else {
                    $respuesta = array('mensaje' => 'La tarea ha fallado: ' . $resultado['mensaje'], 'error' => 4);
                }
            }
            // Cómo acabó la ejecución manual, en el diario de la tarea
            DiarioCron::log('Ejecución manual: ' . $respuesta['mensaje'], $id, $respuesta['error'] === 0 ? 'ok' : 'error');
            // Si falta el fichero, no carga o falla, el responsable se entera como en el planificador
            if ($respuesta['error'] === 3 || $respuesta['error'] === 4 || ($respuesta['error'] === 1 && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $clase))) {
                $this->avisarFallo($tareaCron, $id, 'La tarea ' . $tarea['nombre'] . ' ejecutada a mano no se pudo ejecutar: ' . $respuesta['mensaje']);
            }
        }
        return $respuesta;
    }

    public function lanzarAparte(int $idTarea = 0): array
    {
        // @ Objetivo:
        // Lanzar en segundo plano, con prioridad baja, el planificador de la línea de órdenes: la pasada, o solo
        // la tarea indicada. Quien lo pide no espera. Si no se puede lanzar, se anota en el diario y el
        // responsable de las tareas recibe una incidencia, si no tiene ya una abierta por lo mismo.
        // @ Devolvemos:
        // array('lanzada' => bool, 'mensaje' => string)
        $interprete = (new ConfiguracionTareas())->interprete();
        $desactivadas = array();
        foreach (explode(',', (string) ini_get('disable_functions')) as $funcion) {
            $desactivadas[] = trim($funcion);
        }
        $motivo = '';
        if (!function_exists('exec') || in_array('exec', $desactivadas, true)) {
            $motivo = 'el servidor no permite lanzar procesos';
        } elseif (!is_file($interprete) || !is_executable($interprete)) {
            $motivo = 'el intérprete ' . $interprete . ' no existe o no se puede ejecutar';
        }
        if ($motivo !== '') {
            $mensaje = 'No se pueden lanzar las tareas: ' . $motivo;
            DiarioCron::log($mensaje, $idTarea, 'error');
            $tareaCron = new MTareasCron();
            if (!$tareaCron->hayIncidenciaAbierta($mensaje)) {
                $this->avisarFallo($tareaCron, $idTarea, $mensaje);
            }
            $respuesta = array('lanzada' => false, 'mensaje' => $mensaje);
        } else {
            $orden = 'nice -n 19 ' . escapeshellarg($interprete) . ' ' . escapeshellarg($this->URLCom . '/app/executeWithCron.php');
            if ($idTarea > 0) {
                $orden .= ' --tarea=' . $idTarea;
            }
            exec($orden . ' > /dev/null 2>&1 &');
            $respuesta = array('lanzada' => true, 'mensaje' => 'Lanzada');
        }
        return $respuesta;
    }

    public function lanzar(MTareasCron $tareaCron, array $tarea, string $ruta, int $estadoFinal, string $lanzada): array
    {
        // @ Objetivo:
        // Ejecutar una tarea ya reservada y dejar constancia de cómo acabó: bien, vuelve a $estadoFinal con
        // su ejecución; si falla, a error. Si la propia tarea se puso en error, se respeta.
        // @ Devolvemos:
        // array('resultado' => 'ok'|'error', 'mensaje' => string, 'error' => 0|3|4)
        $id = (int) $tarea['id'];
        $clase = (string) $tarea['nombre_clase'];
        include_once $ruta;
        if (!class_exists($clase, false)) {
            error_log('No carga la clase: ' . $clase);
            $respuesta = array('resultado' => 'error', 'mensaje' => 'el fichero no declara la clase ' . $clase, 'error' => 3);
        } else {
            try {
                $objeto = new $clase($id);
                $objeto->execute();
                $respuesta = array('resultado' => 'ok', 'mensaje' => 'ok', 'error' => 0);
                if ((int) $tareaCron->leerEstado($id) === MTareasCron::ESTADO_ERROR_EN_PROCESO) {
                    $respuesta = array('resultado' => 'error', 'mensaje' => 'la tarea terminó en error', 'error' => 4);
                }
            } catch (\Throwable $e) {
                error_log('TareasCron: ' . $clase . ': ' . $e->getMessage());
                $respuesta = array('resultado' => 'error', 'mensaje' => $e->getMessage(), 'error' => 4);
            }
        }
        if ($respuesta['resultado'] === 'ok') {
            $tareaCron->terminar($id, $estadoFinal, $lanzada);
            DiarioCron::log('Termina tarea ' . $tarea['nombre'] . ': ok', $id, 'ok');
        } else {
            $tareaCron->terminar($id, MTareasCron::ESTADO_ERROR_EN_PROCESO);
            DiarioCron::log('Termina tarea ' . $tarea['nombre'] . ': error: ' . $respuesta['mensaje'], $id, 'error');
        }
        return $respuesta;
    }
}
