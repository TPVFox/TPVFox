<?php



include_once 'MTareasCron.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class CTareasCron
{

    use MontarAdvertenciaTrait;

    public MTareasCron $tareasCron;

    public $tareaCron;
    protected $logger;

    public function __construct($ruta_datos = '')
    {
        $this->tareasCron = new MTareasCron();
        $this->tareaCron = $this->tareasCron->initTareaCron();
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
            // Solo el nombre de una tarea de la carpeta tareas/: sin barras ni puntos
            $clase = (string) $datos['nombre_clase'];
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $clase) || !file_exists(__DIR__ . '/../tareas/' . $clase . '.php')) {
                $errores['nombre_clase.invalida'] = 'No es una tarea del módulo';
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

        if (mb_strlen((string) $datos['nombre']) > 50) {
            $errores['nombre.max'] = 'Longitud máxima 50';
        }

        if (mb_strlen((string) $datos['nombre_clase']) > 50) {
            $errores['nombre_clase.max'] = 'Longitud máxima 50';
        }

        return $errores;
    }

    public function guardar($datos)
    {
        $tarea = [];
        $erroresValidacion = $this->validar($datos);
        if (count($erroresValidacion) == 0) {
            foreach ($this->tareaCron as $indice => $valor) {
                if (array_key_exists($indice, $datos)) {
                    $this->tareaCron[$indice] = $datos[$indice];
                }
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
