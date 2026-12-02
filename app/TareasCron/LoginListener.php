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

    public function execute()
    {
        // @ Objetivo:
        // Al iniciar sesión, dejar en la sesión una pasada de las tareas pendiente, que pedirá la primera página
        // (head.php) si el disparo al iniciar sesión está activo.
        $_SESSION['tareasAlIniciarSesion'] = true;
    }

    public static function scriptPendiente($HostNombre)
    {
        // @ Objetivo:
        // Para la primera página tras iniciar sesión: consumir la marca y, si el disparo al iniciar sesión está
        // activo en la configuración, dar el script que pide la pasada en segundo plano, sin esperarla.
        // @ Parametros:
        // $HostNombre -> (string) La dirección de TPVFox.
        // @ Devolvemos:
        // (string) El script, o vacío.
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
