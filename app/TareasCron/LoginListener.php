<?php

//namespace App\TareasCron;

class LoginListener
{
    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Al iniciar sesión: deja en la sesión una pasada de las tareas pendiente, que pedirá la primera
     * página (head.php) si el disparo al iniciar sesión está activo.
     *
     * @return void
     */
    public function execute()
    {
        $_SESSION['tareasAlIniciarSesion'] = true;
    }

    /**
     * Para la primera página tras iniciar sesión: consume la marca y, si el disparo al iniciar sesión
     * está activo en la configuración, devuelve el script que pide la pasada en segundo plano, sin
     * esperarla. Si no, devuelve ''.
     *
     * @param string $HostNombre La dirección de TPVFox.
     * @return string
     */
    public static function scriptPendiente($HostNombre)
    {
        $script = '';
        if (!empty($_SESSION['tareasAlIniciarSesion'])) {
            unset($_SESSION['tareasAlIniciarSesion']);
            $configuracion = (new ConfiguracionTareas())->leer();
            if ($configuracion['disparo_sesion'] === 'Si') {
                $url = $HostNombre . '/modulos/mod_tareas_cron/lazy.php';
                $script = '<script>fetch(' . json_encode($url, JSON_UNESCAPED_SLASHES) . ', {method: "POST", credentials: "same-origin", keepalive: true}).catch(function () {});</script>';
            }
        }
        return $script;
    }
}
