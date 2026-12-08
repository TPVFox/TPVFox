<?php
// Lo que compone el módulo de tareas para sus pantallas.

function proximaVez($planificador, $tarea, $ahora)
{
    // @ Objetivo:
    // Cuándo le toca a la tarea, con la regla del planificador: solo para las activas.
    // @ Devolvemos:
    // (string) La fecha y hora, «En la próxima pasada» o «—».
    $respuesta = '—';
    if ((int) $tarea['estado'] === MTareasCron::ESTADO_ACTIVO) {
        $toca = $planificador->horaQueToca($tarea, $ahora);
        if ($toca['antesDeInicio']) {
            $respuesta = date_format(date_create($tarea['inicio_ejecucion']), 'd/m/Y H:i');
        } elseif ($toca['toca']) {
            $respuesta = 'En la próxima pasada';
        } elseif ($toca['siguiente']) {
            $respuesta = $toca['siguiente']->format('d/m/Y H:i');
        }
    }
    return $respuesta;
}

function nombreDeLaTarea($clase)
{
    // @ Objetivo:
    // El nombre de una tarea para enseñarlo, a partir de su clase: partido por mayúsculas, sin «Tarea» al final
    // y en minúsculas desde la segunda palabra. AvisosPorFechaTarea → Avisos por fecha.
    $base = preg_replace('/Tarea$/', '', (string) $clase);
    $palabras = preg_split('/(?=[A-Z])/', $base, -1, PREG_SPLIT_NO_EMPTY);
    $respuesta = (string) $clase;
    if ($base !== '' && count($palabras) > 0) {
        $respuesta = array_shift($palabras);
        foreach ($palabras as $palabra) {
            $respuesta .= ' ' . strtolower($palabra);
        }
    }
    return $respuesta;
}

function htmlCampoTarea($clase, $campo, $valor, $usuarios)
{
    // @ Objetivo:
    // El HTML de un campo propio de una tarea, según su tipo, con su etiqueta.
    // @ Parametros:
    // $clase -> (string) La clase de la tarea: los campos se envían como parametros[clase][nombre].
    // $campo -> (array) nombre, etiqueta, tipo, y opciones si es una lista.
    // $valor -> El valor guardado, o el de defecto.
    // $usuarios -> (array) Los usuarios activos, para el tipo usuario.
    // @ Devolvemos:
    // (string) El HTML del campo.
    $nombre = 'parametros[' . $clase . '][' . $campo['nombre'] . ']';
    $id = 'campo_' . $clase . '_' . $campo['nombre'];
    $etiqueta = '<label for="' . escapar($id) . '">' . escapar($campo['etiqueta']) . ':</label> ';
    $opciones = isset($campo['opciones']) ? $campo['opciones'] : array();
    switch ($campo['tipo']) {
        case 'casilla':
            $html = '<label><input type="checkbox" id="' . escapar($id) . '" name="' . escapar($nombre) . '" value="1" ' . (!empty($valor) ? 'checked' : '') . ' /> ' . escapar($campo['etiqueta']) . '</label>';
            break;
        case 'lista':
            $html = $etiqueta . '<select class="form-control" id="' . escapar($id) . '" name="' . escapar($nombre) . '">';
            foreach ($opciones as $opcion) {
                $html .= '<option value="' . escapar($opcion) . '" ' . ((string) $opcion === (string) $valor ? 'selected' : '') . '>' . escapar($opcion) . '</option>';
            }
            $html .= '</select>';
            break;
        case 'varios':
            $html = $etiqueta;
            $elegidos = array();
            if (is_array($valor)) {
                foreach ($valor as $elegido) {
                    $elegidos[] = (string) $elegido;
                }
            }
            foreach ($opciones as $opcion) {
                $html .= '<label><input type="checkbox" name="' . escapar($nombre) . '[]" value="' . escapar($opcion) . '" ' . (in_array((string) $opcion, $elegidos, true) ? 'checked' : '') . ' /> ' . escapar($opcion) . '</label> ';
            }
            break;
        case 'usuario':
            // Sin asignar, la incidencia la ven todos, como con el responsable de la configuración de tareas
            $sinAsignar = '';
            if ((string) $valor === '0') {
                $sinAsignar = 'selected';
            }
            $html = $etiqueta . '<select class="form-control" id="' . escapar($id) . '" name="' . escapar($nombre) . '">';
            $html .= '<option value="0" ' . $sinAsignar . '>Sin asignar: la ven todos</option>';
            foreach ($usuarios as $usuario) {
                $html .= '<option value="' . (int) $usuario['id'] . '" ' . ((string) $usuario['id'] === (string) $valor ? 'selected' : '') . '>' . escapar($usuario['nombre']) . '</option>';
            }
            $html .= '</select>';
            break;
        case 'numero':
            $html = $etiqueta . '<input type="number" class="form-control" id="' . escapar($id) . '" name="' . escapar($nombre) . '" value="' . escapar($valor) . '" />';
            break;
        case 'textolargo':
            // Un texto que no cabe en una línea, como el de «Caducar aplicados»
            $html = $etiqueta . '<textarea class="form-control" id="' . escapar($id) . '" name="' . escapar($nombre) . '" rows="5">' . escapar($valor) . '</textarea>';
            break;
        case 'fecha':
            $html = $etiqueta . '<input type="date" class="form-control" id="' . escapar($id) . '" name="' . escapar($nombre) . '" value="' . escapar($valor) . '" />';
            break;
        default:
            $html = $etiqueta . '<input type="text" class="form-control" id="' . escapar($id) . '" name="' . escapar($nombre) . '" value="' . escapar($valor) . '" />';
    }
    return '<div class="form-group">' . $html . '</div>';
}

function htmlTareaDeLaFicha($disponibles, $claseElegida, $valoresGuardados, $usuarios)
{
    // @ Objetivo:
    // El selector de la tarea, con la descripción de la elegida, y los campos de cada tarea: se ven solo los de la
    // elegida, y al elegir otra se ven los suyos.
    // @ Parametros:
    // $disponibles -> (array) Las tareas que se pueden elegir (CTareasCron::tareasDisponibles()).
    // $claseElegida -> (string) La clase guardada, o '' en una tarea nueva.
    // $valoresGuardados -> (array) Los valores guardados de la tarea elegida.
    // $usuarios -> (array) Los usuarios activos.
    // @ Devolvemos:
    // (string) El HTML.
    $conValores = count($valoresGuardados) > 0 ? '1' : '0';
    $html = '<label for="nombre_clase">Tarea:</label> ';
    $html .= '<select class="form-control" name="nombre_clase" id="nombre_clase" data-guardada="' . escapar($claseElegida) . '" data-con-valores="' . $conValores . '">';
    if ($claseElegida === '') {
        $html .= '<option value="" data-descripcion="">Elija una tarea</option>';
    } elseif (!isset($disponibles[$claseElegida])) {
        // Una clase guardada que ya no está entre las disponibles se conserva
        $html .= '<option value="' . escapar($claseElegida) . '" data-descripcion="Esta tarea ya no está en el programa." selected>' . escapar($claseElegida) . '</option>';
    }
    foreach ($disponibles as $clase => $tarea) {
        $html .= '<option value="' . escapar($clase) . '" data-descripcion="' . escapar($tarea['descripcion']) . '" ' . ($clase === $claseElegida ? 'selected' : '') . '>' . escapar(nombreDeLaTarea($clase)) . '</option>';
    }
    $html .= '</select>';
    $descripcion = '';
    if (isset($disponibles[$claseElegida])) {
        $descripcion = $disponibles[$claseElegida]['descripcion'];
    } elseif ($claseElegida !== '') {
        $descripcion = 'Esta tarea ya no está en el programa.';
    }
    $html .= '<p id="descripcion_tarea" class="help-block">' . escapar($descripcion) . '</p>';
    foreach ($disponibles as $clase => $tarea) {
        $html .= '<div class="camposTarea" data-clase="' . escapar($clase) . '" ' . ($clase === $claseElegida ? '' : 'hidden') . '>';
        foreach ($tarea['campos'] as $campo) {
            $valor = '';
            if ($clase === $claseElegida && array_key_exists($campo['nombre'], $valoresGuardados)) {
                $valor = $valoresGuardados[$campo['nombre']];
            } elseif (isset($campo['defecto'])) {
                $valor = $campo['defecto'];
            }
            $html .= htmlCampoTarea($clase, $campo, $valor, $usuarios);
        }
        $html .= '</div>';
    }
    return $html;
}

function textoValorCampo($campo, $valor, $usuarios)
{
    // @ Objetivo:
    // El valor de un campo de la tarea, como texto, para «Ver».
    // @ Devolvemos:
    // (string) El texto.
    $respuesta = is_array($valor) ? implode(', ', $valor) : (string) $valor;
    if ($campo['tipo'] === 'casilla') {
        $respuesta = !empty($valor) ? 'Sí' : 'No';
    } elseif ($campo['tipo'] === 'usuario') {
        if ((string) $valor === '0') {
            $respuesta = 'Sin asignar';
        }
        foreach ($usuarios as $usuario) {
            if ((string) $usuario['id'] === (string) $valor) {
                $respuesta = $usuario['nombre'];
            }
        }
    }
    return $respuesta;
}
