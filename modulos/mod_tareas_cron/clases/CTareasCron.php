<?php



include_once 'MTareasCron.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class CTareasCron
{

    use MontarAdvertenciaTrait;

    public MTareasCron $tareasCron;

    protected $carpetaTareas; // La carpeta de las clases de las tareas

    public $tareaCron;
    protected $logger;

    public function __construct($ruta_datos = '')
    {
        $this->tareasCron = new MTareasCron();
        $this->tareaCron = $this->tareasCron->initTareaCron();
        $this->carpetaTareas = __DIR__ . '/../tareas';
    }

    public function setCarpetaTareas($carpeta)
    {
        $this->carpetaTareas = $carpeta;
    }

    public function tareasDisponibles()
    {
        // @ Objetivo:
        // Las tareas que se pueden elegir: las clases de la carpeta de tareas que declaran su descripción, con sus
        // campos. Se leen los ficheros sin ejecutar ninguna tarea.
        // @ Devolvemos:
        // array(clase => array('descripcion' => string, 'campos' => array)), ordenado por clase.
        $respuesta = array();
        $ficheros = glob($this->carpetaTareas . '/*.php');
        foreach ($ficheros ?: array() as $fichero) {
            $clase = basename($fichero, '.php');
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $clase)) {
                continue;
            }
            include_once $fichero;
            if (class_exists($clase, false) && defined($clase . '::DESCRIPCION')) {
                $campos = defined($clase . '::CAMPOS') ? constant($clase . '::CAMPOS') : array();
                $respuesta[$clase] = array('descripcion' => (string) constant($clase . '::DESCRIPCION'), 'campos' => is_array($campos) ? $campos : array());
            }
        }
        ksort($respuesta);
        return $respuesta;
    }

    protected function valoresDeLaTarea($clase, $recibidos, &$errores)
    {
        // @ Objetivo:
        // Los valores de los campos de la tarea elegida, validados según su tipo. Los de otras tareas no se miran.
        // @ Devolvemos:
        // array(nombre => valor), o null si la clase no está entre las disponibles; los errores, en $errores.
        $valores = null;
        $disponibles = $this->tareasDisponibles();
        if (isset($disponibles[$clase])) {
            $valores = array();
            foreach ($disponibles[$clase]['campos'] as $campo) {
                $nombre = $campo['nombre'];
                $valor = null;
                if (isset($recibidos[$nombre])) {
                    $valor = $recibidos[$nombre];
                } elseif (isset($campo['defecto'])) {
                    $valor = $campo['defecto'];
                }
                $opciones = array();
                if (isset($campo['opciones'])) {
                    foreach ($campo['opciones'] as $opcion) {
                        $opciones[] = (string) $opcion;
                    }
                }
                switch ($campo['tipo']) {
                    case 'numero':
                    case 'usuario':
                        if ($valor === null || $valor === '') {
                            $valor = null;
                        } elseif (!preg_match('/^-?[0-9]+$/', (string) $valor)) {
                            $errores['parametros.' . $nombre] = $campo['etiqueta'] . ': sólo números, por favor';
                        } else {
                            $valor = (int) $valor;
                        }
                        break;
                    case 'casilla':
                        $valor = !empty($valor);
                        break;
                    case 'fecha':
                        if ($valor !== null && $valor !== '' && !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', (string) $valor)) {
                            $errores['parametros.' . $nombre] = $campo['etiqueta'] . ': fecha no válida';
                        }
                        break;
                    case 'lista':
                        if ($valor !== null && $valor !== '' && !in_array((string) $valor, $opciones, true)) {
                            $errores['parametros.' . $nombre] = $campo['etiqueta'] . ': no es una de las opciones';
                        }
                        break;
                    case 'varios':
                        $valor = is_array($valor) ? array_values($valor) : array();
                        foreach ($valor as $elegido) {
                            if (!in_array((string) $elegido, $opciones, true)) {
                                $errores['parametros.' . $nombre] = $campo['etiqueta'] . ': no es una de las opciones';
                            }
                        }
                        break;
                    default:
                        $valor = $valor === null ? '' : (string) $valor;
                }
                $valores[$nombre] = $valor;
            }
        }
        return $valores;
    }

    public function list()
    {
        return $this->tareasCron->getTareas();
    }

    public function leer($tareaid = 0)
    {
        return $this->tareasCron->leer((int) $tareaid);
    }

    public function edit(int $tareaid = 0)
    {
        $this->tareaCron = $this->tareasCron->find($tareaid);
    }

    public function crear(): void
    {
        $this->tareaCron = $this->tareasCron->initTareaCron();
    }

    protected function validar($datos): array
    {
        $errores = [];
        if (empty($datos['nombre'])) {
            $errores['nombre.empty'] = 'No puede ser vacío';
        }
        if (empty($datos['nombre_clase'])) {
            $errores['nombre_clase.empty'] = 'No puede ser vacío';
        } else {
            // Solo un nombre de clase, sin barras ni puntos: no puede salir de la carpeta tareas/
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $datos['nombre_clase'])) {
                $errores['nombre_clase.invalida'] = 'Sólo el nombre de una tarea, sin barras ni puntos';
            }
        }

        // El periodo, un entero mayor que cero; su tipo, uno de los cuatro
        if (!preg_match('/^[0-9]+$/', (string) $datos['cantidad_periodo']) || (int) $datos['cantidad_periodo'] <= 0) {
            $errores['periodo'] = 'Sólo números mayores que cero, por favor';
        }
        $tipos = array(MTareasCron::PERIODO_MINUTOS, MTareasCron::PERIODO_HORAS, MTareasCron::PERIODO_DIAS, MTareasCron::PERIODO_MESES);
        if (!is_numeric($datos['tipo_periodo']) || !in_array((int) $datos['tipo_periodo'], $tipos, true)) {
            $errores['periodo'] = 'Sólo valores del rango válido, por favor';
        }

        // El tiempo máximo, si llega, un entero mayor que cero
        if (isset($datos['tiempo_maximo']) && (!preg_match('/^[0-9]+$/', (string) $datos['tiempo_maximo']) || (int) $datos['tiempo_maximo'] <= 0)) {
            $errores['tiempo_maximo'] = 'Sólo minutos mayores que cero, por favor';
        }

        // La fecha de inicio, con hora (de la caja: aaaa-mm-ddThh:mm) o sin ella
        if (!empty($datos['inicio_ejecucion']) && !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}([ T][0-9]{2}:[0-9]{2}(:[0-9]{2})?)?$/', (string) $datos['inicio_ejecucion'])) {
            $errores['inicio_ejecucion'] = 'Fecha y hora no válidas';
        }

        if (mb_strlen((string) $datos['nombre']) > 50) {
            $errores['nombre.max'] = 'Longitud máxima 50';
        }

        if (mb_strlen((string) $datos['nombre_clase']) > 50) {
            $errores['nombre_clase.max'] = 'Longitud máxima 50';
        }

        return $errores;
    }

    public function guardar($datos, $idUsuario = 0)
    {
        // @ Objetivo:
        // Dar de alta o modificar una tarea. Lo que la ficha no envía se conserva: el estado, si no se
        // marca Activo ni Baja. Al quedar activa una tarea que no lo estaba, la activa quien la guarda.
        $tarea = [];
        $erroresValidacion = $this->validar($datos);
        // Los campos propios de la tarea elegida, en JSON; los de otras tareas que lleguen se descartan
        if (count($erroresValidacion) == 0 && !empty($datos['nombre_clase'])) {
            $recibidos = isset($datos['parametros'][$datos['nombre_clase']]) && is_array($datos['parametros'][$datos['nombre_clase']]) ? $datos['parametros'][$datos['nombre_clase']] : array();
            $valores = $this->valoresDeLaTarea($datos['nombre_clase'], $recibidos, $erroresValidacion);
            $datos['parametros'] = $valores === null ? null : json_encode($valores);
        }
        if (count($erroresValidacion) == 0) {
            // «Sin cambiar» en el estado: como si no llegara
            if (isset($datos['estado']) && $datos['estado'] === '') {
                unset($datos['estado']);
            }
            $guardada = !empty($datos['id']) ? $this->tareasCron->leer((int) $datos['id']) : null;
            if ($guardada) {
                foreach (array('estado', 'tiempo_maximo') as $campo) {
                    if (!isset($datos[$campo])) {
                        $datos[$campo] = $guardada[$campo];
                    }
                }
            }
            if (!empty($datos['inicio_ejecucion'])) {
                $datos['inicio_ejecucion'] = str_replace('T', ' ', (string) $datos['inicio_ejecucion']);
            }
            foreach ($this->tareaCron as $indice => $valor) {
                if (array_key_exists($indice, $datos)) {
                    $this->tareaCron[$indice] = $datos[$indice];
                }
            }
            $estadoAntes = $guardada ? (int) $guardada['estado'] : null;
            if ((int) $this->tareaCron['estado'] === MTareasCron::ESTADO_ACTIVO && $estadoAntes !== MTareasCron::ESTADO_ACTIVO) {
                $this->tareaCron['id_usuario_activa'] = (int) $idUsuario > 0 ? (int) $idUsuario : null;
                $this->tareaCron['fecha_activacion'] = date(FORMATO_FECHA_MYSQL);
            }
            if ($datos['id']) {
                if ($this->tareasCron->existe($datos['id'])) {
                    $tarea = $this->tareasCron->actualizar($this->tareaCron);
                } else {
                    $erroresValidacion['id.notfound'] = 'Tarea no encontrada';
                }
            } else {
                $this->tareaCron['id'] = null;
                $tarea = $this->tareasCron->crear($this->tareaCron);
            }
        }
        return [$tarea, $erroresValidacion];
    }

    public function eliminar(int $tareaId = 0)
    {
        $erroresValidacion = [];

        if ($this->tareasCron->existe($tareaId)) {
            // El diario guarda sus ejecuciones: una tarea que ya se ejecutó se da de baja, no se borra
            if ($this->tareasCron->tieneEjecuciones($tareaId)) {
                $erroresValidacion['tarea.ejecuciones'] = 'No se puede eliminar: tiene ejecuciones en el diario. Dala de baja en su ficha.';
            } else {
                $tarea = $this->tareasCron->eliminar($tareaId);
                if ($tarea === false) {
                    $erroresValidacion['tarea.eliminar'] = 'No se pudo eliminar la tarea.';
                }
            }
        } else {
            $erroresValidacion['id.notfound'] = 'Tarea no encontrada';
        }

        return [$erroresValidacion];
    }

    // public function modificar($tareaid, $datos)
    // {
    //     $tarea = [];
    //     $erroresValidacion = $this->validar($datos);
    //     if (count($erroresValidacion) == 0) {
    //         foreach ($this->tareaCron as $indice => $valor) {
    //             if (array_key_exists($indice, $datos)) {
    //                 $this->tareaCron[$indice] = $datos[$indice];
    //             }
    //         }

    //         $tarea = $this->tareasCron->actualizar($this->tareaCron);
    //     }
    //     return [$tarea, $erroresValidacion];
    // }

    public function tareasCron(): MTareasCron
    {
        return $this->tareasCron;
    }
}
