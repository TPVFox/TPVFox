<?php

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/controllers/parametros.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ConfiguracionTareas extends TFModelo
{
    use MontarAdvertenciaTrait;

    // La configuración es de la instalación, no de un usuario: se guarda con el usuario 0
    const USUARIO_INSTALACION = 0;
    const MODULO = 'mod_tareas_cron';

    public function __construct()
    {
        $this->tabla = 'modulos_configuracion';
    }

    public function porDefecto()
    {
        // @ Objetivo:
        // Los valores por defecto del módulo, de su parametros.xml.
        // @ Devolvemos:
        // array('disparo_sesion' => 'Si'|'No', 'disparo_direccion' => 'Si'|'No', 'clave' => string, 'responsable' => string,
        // 'interprete' => string)
        $ClaseParametros = new ClaseParametros(__DIR__ . '/../parametros.xml');
        $elementos = json_decode(json_encode($ClaseParametros->ArrayElementos('configuracion')), true);
        $respuesta = array();
        foreach ($elementos['tareas'] as $elemento) {
            $respuesta[$elemento['descripcion']] = isset($elemento['valor']) && !is_array($elemento['valor']) ? (string) $elemento['valor'] : '';
        }
        return $respuesta;
    }

    public function leer()
    {
        // @ Objetivo:
        // La configuración de la instalación: lo guardado sobre los valores por defecto.
        $respuesta = $this->porDefecto();
        $resultado = $this->consulta('SELECT configuracion FROM modulos_configuracion WHERE idusuario = ? AND nombre_modulo = ?', array(self::USUARIO_INSTALACION, self::MODULO));
        if ($resultado['datos']) {
            $guardada = json_decode($resultado['datos'][0]['configuracion'], true);
            if (is_array($guardada)) {
                foreach ($respuesta as $clave => $valor) {
                    if (isset($guardada[$clave])) {
                        $respuesta[$clave] = (string) $guardada[$clave];
                    }
                }
            }
        }
        return $respuesta;
    }

    public function guardar(array $configuracion)
    {
        // @ Objetivo:
        // Guardar la configuración de la instalación: solo los datos que el módulo conoce.
        // El intérprete, una ruta completa o vacío: va a una orden del sistema
        $respuesta = false;
        $interprete = isset($configuracion['interprete']) ? (string) $configuracion['interprete'] : '';
        if ($interprete === '' || preg_match('/^\/[A-Za-z0-9._\/+-]+$/', $interprete)) {
            $datos = array();
            foreach ($this->porDefecto() as $clave => $valor) {
                $datos[$clave] = isset($configuracion[$clave]) ? (string) $configuracion[$clave] : $valor;
            }
            $existe = $this->consulta('SELECT idusuario FROM modulos_configuracion WHERE idusuario = ? AND nombre_modulo = ?', array(self::USUARIO_INSTALACION, self::MODULO));
            if ($existe['datos']) {
                $sql = 'UPDATE modulos_configuracion SET configuracion = ?, fecha = NOW() WHERE idusuario = ? AND nombre_modulo = ?';
                $params = array(json_encode($datos), self::USUARIO_INSTALACION, self::MODULO);
            } else {
                $sql = 'INSERT INTO modulos_configuracion (idusuario, nombre_modulo, configuracion, fecha) VALUES (?, ?, ?, NOW())';
                $params = array(self::USUARIO_INSTALACION, self::MODULO, json_encode($datos));
            }
            $respuesta = $this->consultaDML($sql, $params);
        }
        return $respuesta;
    }

    public function interprete()
    {
        // El intérprete de PHP de las tareas que se lanzan aparte: el de la configuración o, vacío, el de la
        // instalación
        $guardado = (string) $this->leer()['interprete'];
        return $guardado !== '' ? $guardado : $this->interpretePorDefecto();
    }

    public function interpretePorDefecto()
    {
        return PHP_BINDIR . '/php';
    }

    public function nuevaClave()
    {
        // Una clave aleatoria de 32 caracteres hexadecimales
        return bin2hex(random_bytes(16));
    }

    public function usuariosActivos()
    {
        // Los que pueden ser responsables de las tareas
        $resultado = $this->consulta('SELECT id, nombre FROM usuarios WHERE estado = "activo" ORDER BY nombre');
        return $resultado['datos'] ?? array();
    }
}
