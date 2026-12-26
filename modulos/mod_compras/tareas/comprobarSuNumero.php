<?php
// El aviso de que el número del proveedor ya está en otro albarán suyo. Corre en el ámbito de tareas.php.
$respuesta['html'] = $CAlb->avisoSuNumeroRepetido($_POST['suNumero'], $_POST['idProveedor'], $_POST['idReal']);
