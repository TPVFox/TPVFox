<?php
// Tareas de las copias de seguridad.
$pulsado = $_POST['pulsado'];

include_once './../../inicial.php';
require_once $URLCom . '/clases/exigirSesion.php';
exigirSesion();

include_once $URLCom . '/modulos/mod_copia_seguridad/clases/ClaseParchesBase.php';

$respuesta = array();
switch ($pulsado) {
    case 'aplicarParches':
        $CParches = new ClaseParchesBase();
        if ($ClasePermisos->getAccion('AplicarParches', array('modulo' => 'mod_copia_seguridad', 'vista' => 'CopiaSeguridad.php')) != 1) {
            $respuesta = array('ok' => false, 'error' => $CParches->montarAdvertencia('warning', 'No tienes permiso para aplicar los parches: pídeselo al administrador.', 'OK'));
        } elseif (!isset($_POST['copia']) || $_POST['copia'] != 1) {
            $respuesta = array('ok' => false, 'error' => $CParches->montarAdvertencia('warning', 'Marca que ya tienes la copia de hoy.', 'OK'));
        } else {
            // Un parche puede tardar: no se corta por tiempo ni al cerrar la ventana, y no deja esperando a otra pestaña
            session_write_close();
            set_time_limit(0);
            ignore_user_abort(true);
            $respuesta = $CParches->aplicar($URLCom . '/BD/Update/', $Usuario['id']);
            if ($respuesta['ok']) {
                $respuesta['html'] = $CParches->montarAdvertencia('success', 'La base está al día. Parches aplicados: ' . count($respuesta['aplicados']) . '.', 'OK');
            } elseif (isset($respuesta['motivo'])) {
                $respuesta['error'] = $CParches->montarAdvertencia('warning', htmlspecialchars($respuesta['motivo'], ENT_QUOTES), 'OK');
            }
        }
        break;
}
echo json_encode($respuesta);
return $respuesta;
