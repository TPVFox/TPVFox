<?php
// El testigo de un solo uso de las peticiones que cambian datos: la pantalla lo lleva y la petición lo gasta, de
// modo que una petición que no sale de la pantalla no cambia nada.

class ClaseTestigo
{
    // Los testigos que se guardan por formulario, para que valgan varias pestañas abiertas
    const MAXIMO = 20;

    public function crear($formulario)
    {
        // @ Objetivo:
        // Un testigo nuevo para el formulario, guardado en la sesión.
        // @ Parametros:
        // $formulario -> (string) El formulario al que pertenece.
        // @ Devolvemos:
        // (string) El testigo, 32 caracteres hexadecimales.
        $testigo = bin2hex(random_bytes(16));
        if (!isset($_SESSION['testigos'][$formulario]) || !is_array($_SESSION['testigos'][$formulario])) {
            $_SESSION['testigos'][$formulario] = array();
        }
        $_SESSION['testigos'][$formulario][] = $testigo;
        while (count($_SESSION['testigos'][$formulario]) > self::MAXIMO) {
            array_shift($_SESSION['testigos'][$formulario]);
        }
        return $testigo;
    }

    public function gastar($formulario, $testigo)
    {
        // @ Objetivo:
        // Comprobar que el testigo es uno de los del formulario y borrarlo: vale una sola vez.
        // @ Parametros:
        // $formulario -> (string) El formulario.
        // $testigo -> (string) El testigo recibido.
        // @ Devolvemos:
        // (bool) Si valía.
        $respuesta = false;
        if (is_string($testigo) && $testigo !== '' && isset($_SESSION['testigos'][$formulario]) && is_array($_SESSION['testigos'][$formulario])) {
            foreach ($_SESSION['testigos'][$formulario] as $indice => $guardado) {
                if (hash_equals((string) $guardado, $testigo)) {
                    unset($_SESSION['testigos'][$formulario][$indice]);
                    $_SESSION['testigos'][$formulario] = array_values($_SESSION['testigos'][$formulario]);
                    $respuesta = true;
                    break;
                }
            }
        }
        return $respuesta;
    }
}
