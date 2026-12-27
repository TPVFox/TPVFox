<?php

include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_venta/funciones.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once($URLCom . '/controllers/parametros.php');
include_once $URLCom . '/modulos/mod_cliente/clases/ClaseCliente.php';
include_once $URLCom . '/modulos/mod_venta/clases/albaranesVentas.php';
include_once $URLCom . '/modulos/mod_venta/clases/pedidosVentas.php';
include_once $URLCom . '/modulos/mod_producto/clases/ClaseHojasConteo.php';
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';

$ClasesParametros = new ClaseParametros('parametros.xml');
$Ccliente = new ClaseCliente();
$CalbAl = new AlbaranesVentas($BDTpv);
$Cped = new PedidosVentas($BDTpv);
$Controler = new ControladorComun;
$Controler->loadDbtpv($BDTpv);
// -- Valores por defecto -- //
$idTemporal = 0;
$idAlbaran = 0;
$idCliente = 0;
$titulo = "Albarán De Cliente ";
$accion     = '';
$estado     = 'Nuevo';
$fecha = date('d-m-Y');
$pedidos  = array();
$dedonde = "albaran";
$empleado   = $Usuario; // Por defecto ponemos el usuario
$errores    = array();
// Un guardado que fallo y se deshizo entero: se avisa, y el documento sigue como estaba.
$guardadoDeshecho = false;
$parametros = $ClasesParametros->getRoot();
$inciden = "";
foreach ($parametros->cajas_input->caja_input as $caja) {
    $caja->parametros->parametro[0] = "albaran";
}
$VarJS = $Controler->ObtenerCajasInputParametros($parametros);
$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
$configuracion = $Controler->obtenerConfiguracion($conf_defecto, 'mod_ventas', $Usuario['id']);
$configuracionArchivo = array();
foreach ($configuracion['incidencias'] as $config) {
    if (get_object_vars($config)['dedonde'] == $dedonde) {
        array_push($configuracionArchivo, $config);
    }
}
// Comprobamos:
// $_GET['tActual] -> No comprobamos nada, solo asignamos valor idTemporal
// $_GET['id'] -> Si trae accion y si existe temporal. Si exite temporal advertimos y no dejamos editar.
if (isset($_GET['tActual'])) {
    $idTemporal = $_GET['tActual'];
} else {
    if (isset($_GET['id'])) {
        $idAlbaran = $_GET['id'];
        if (isset($_GET['accion'])) {
            if ($_GET['accion'] == 'editar') {
                $accion = $_GET['accion'];
            }
        }
        if ($accion != 'editar') {
            // Cuando trae GET['id'] y no trae accion es 'ver' siempre.
            $accion = 'ver';
        }
        if ($accion != 'ver') {
            // Comprobamos temporales para ese idAlbaran y obtenemos idTemporal si tiene.
            $t = $CalbAl->TodosTemporal($idAlbaran);
            if (count($t) > 0) {
                // Existe temporal o temporales convertimos accion en ver
                $accion = 'ver';
                if (count($t) > 1) {
                    // Si hay mas de un temporal ejecutamos comprobaciones para informar del error.
                    $errores[] = $CalbAl->montarAdvertencia(
                        'danger',
                        '<strong>Existen varios temporales de esta Albaran !! </strong>  <br> '
                    );
                } else {
                    $errores[] = $CalbAl->montarAdvertencia(
                        'warning',
                        '<strong>Existe un temporal</strong> no permitimos editarlo desde aquí, si quieres editarlo haz <a href="albaran.php?tActual=' . $t['0']['id'] . '">clic en el temporal</a> '
                    );
                }
            }
        }
    }
}
// --------------- MONTAMOS DATOS DE NUEVO,TEMPORAL,FACTURA CREADA   -------------   //
// --- NUEVO --- /
if ($idTemporal == 0 && $idAlbaran == 0) {
    $datosCliente = array(
        'idClientes' => '',
        'Nombre'     => '',
    );
    $productos = array();
}

// --- TEMPORAL --- /
if ($idTemporal > 0 && $accion == '') {
    // Temporal
    $datosAlbaran = $CalbAl->buscarDatosTemporal($idTemporal);
    if (!isset($datosAlbaran['id'])) {
        // El temporal ya no existe (se canceló o lo borró otro): se avisa y la pantalla queda vacía y para ver.
        $errores[] = $CalbAl->montarAdvertencia(
            'warning',
            'El temporal ' . intval($idTemporal) . ' ya no existe. <a href="albaranesListado.php">Volver al listado</a>'
        );
        unset($datosAlbaran);
        $idTemporal = 0;
        $datosCliente = array(
            'idClientes' => '',
            'Nombre'     => '',
        );
        $productos = array();
    }
    if (isset($datosAlbaran['Numalbcli'])) {
        $idAlbaran = $datosAlbaran['Numalbcli'];
    }
}

// ---- ALBARAN YA CREADO  -------  //
// Entra tanto cuando al id de Albaran , como viene de temporal y esta tiene idAlbaran.
if ($idAlbaran > 0) {
    $datosAlbaran_guardada              = $CalbAl->datosAlbaran($idAlbaran);
    $productosAlbaran                   = $CalbAl->ProductosAlbaran($idAlbaran);
    $productosMod                = modificarArrayProductos($productosAlbaran);
    $datosAlbaran_guardada['Productos'] = json_encode($productosMod);
    $pedisAlbaran_creada                = $CalbAl->obtenerPedidosAlbaran($idAlbaran);
    $datosAlbaran_guardada['Pedidos'] = json_encode($pedisAlbaran_creada['Items']);
    $incidenciasAdjuntas                = incidenciasAdjuntas($idAlbaran, "mod_ventas", $BDTpv, "albaran");
    $inciden                            = count($incidenciasAdjuntas['datos']);
    $existe_doc_procesado            = $CalbAl->NumFacturaDeAlbaran($idAlbaran);
    if ($idTemporal == 0) {
        // Si no es temporal, entonces tenemos crear $datosAlbaran.
        $datosAlbaran = $datosAlbaran_guardada;
        $estado = $datosAlbaran['estado'];
    }
    if ($estado == 'Procesado') {
        if (count($existe_doc_procesado) == 0) {
            // Hay un error, ya que esta procesado y no hay factura relacionada.
            $existe_doc_procesado = array('numFactura' => '???');
            $errores[] = $CalbAl->montarAdvertencia(
                'danger',
                'El estado albaran es <strong> "Procesado"</strong> pero no existe relacion de ninguna factura. '
            );
        }
    } else {
        if (count($existe_doc_procesado) > 0) {
            // Si hay resultado y el estado no es Procesado, algo esta mal fijo.
            $errores[] = $CalbAl->montarAdvertencia(
                'danger',
                'El estado albaran es <strong> "' . $estado . '"</strong> cuando debería ser PROCESADO ya que tiene un numero Factura.'
            );
        }
    }
}
if (isset($datosAlbaran)) {
    // Esto es lo comun cuando es temporal o cuando es albaran existente.
    $idCliente = $datosAlbaran['idCliente'];
    $pedidos = json_decode($datosAlbaran['Pedidos'], true);
    $productos = json_decode($datosAlbaran['Productos']);
    if ($idTemporal > 0) {
        $Datostotales = recalculoTotales($productos); // Necesita un array de objetos.
    } else {
        // Guardado y sin cambios: sus totales son los que se guardaron
        $Datostotales = totalesGuardados($datosAlbaran['total'], $CalbAl->IvasAlbaran($idAlbaran), $productos);
    }
    $productos = json_decode($datosAlbaran['Productos'], true); // Convertimos en array de arrays
    $fecha = date_format(date_create($datosAlbaran['Fecha']), 'd-m-Y');

    $usuario = $CalbAl->obtenerDatosUsuario($datosAlbaran['idUsuario']);
    $empleado = $usuario;
}

// ---- Compromamos si existe la albaran que el estado sea Sin guardar --- //
if ($idAlbaran > 0) {

    $estado = $CalbAl->getEstado($idAlbaran);
    if ($idTemporal > 0 &&  $estado != 'Sin guardar') {
        // Hay un error, hay que informarlo
        $errores[] = $CalbAl->montarAdvertencia(
            'danger',
            'Existe un temporal y su albaran, pero el <strong>estado de albaran NO es "Sin guardar"</strong>. Avisa al administrador del sistema.'
        );
        //[DEBUG]
        // Si se produce este error
        // Habría que saber porque fallo.
        // Para que permita guardar debemos comentar estas if, ya no muestra el btn y te deja Guardarlo de Nuevo, aunque primero:
        // Se debería comprobar que no si existe el numero de ese documento que lo puedes ver el temporal, creado.
        // Recuerda que hay varias tablas.
    }
}

if ($idCliente > 0) {
    $datosCliente = $Ccliente->getCliente($idCliente);
    if (isset($datosCliente['datos'])) {
        $datosCliente  = $datosCliente['datos']['0'];
        // Como en tabla en clientes idCliente es idCLientes (algo que está muy mal.. :-) lo tenemos crear.
        $idCliente = $datosCliente['idClientes'];
    } else {
        $errores[] = $CalbAl->montarAdvertencia(
            'danger',
            'No se encuentra datos del cliente de la albaran con id' . $idCliente . '</br/>'
                . json_encode($datosCliente)
        );
    }
}
// ---  Pulso Guardar --- //
if (isset($_POST['Guardar'])) {
    if (count($errores) == 0) {
        if ($accion != 'ver' && $idTemporal > 0) {
            // Si entramos aquí es porque existe temporal y pulso guardar.
            // ---- Comprobamos fechas antes guardar --- //
            $f = explode('-', $_POST['fecha']);
            $validar_fecha = checkdate($f['1'], $f['0'], $f['2']);

            if ($validar_fecha == true) {
                $fecha_post = $f['2'] . '-' . $f['1'] . '-' . $f['0'];
            } else {
                // Si la fecha no es correcta.
                $errores[] = $CalbAl->montarAdvertencia(
                    'warning',
                    'La fecha que envia POST no es correcta.Fecha:' . $_POST['fecha']
                );
            }
            // Quien creo el documento y cuando no cambian al volver a guardarlo: se toman del que
            // ya existe. Guardar es borrar y reescribir, de modo que hay que llevarlos a mano.
            $creador = !empty($datosAlbaran_guardada['idUsuario']) ? $datosAlbaran_guardada['idUsuario'] : $Usuario['id'];
            $datos = array(
                'Numtemp_albcli' => $idTemporal,
                'Fecha' => $fecha_post,
                'idTienda' => $Tienda['idTienda'],
                'idUsuario' => $creador,
                'idCliente' => $idCliente,
                'estado' => "Guardado",
                'total' => $Datostotales['total'],
                'DatosTotales' => $Datostotales,
                'productos' => $datosAlbaran['Productos'],
                'pedidos' => $datosAlbaran['Pedidos']
            );

            // El guardado es borrar el albarán anterior, reescribirlo y borrar el documento en curso:
            // se completa entero o no deja rastro.
            $BDTpv->begin_transaction();
            try {
                if (count($errores) == 0) {
                    if ($datosAlbaran['Numalbcli'] > 0) {
                        $idAlbaran = $datosAlbaran['Numalbcli'];
                        $eliminarTablasPrincipal = $CalbAl->eliminarAlbaranTablas($idAlbaran);
                        if (isset($eliminarTablasPrincipal['error'])) {
                            $errores[] = $CalbAl->montarAdvertencia(
                                'danger',
                                'ERROR EN LA BASE DE DATOS AL BORRAR albaran!' . '<br/> Consulta:' . $eliminarTablasPrincipal['consulta']
                                    . '<br/>Error:' . $eliminarTablasPrincipal['error'] . '<br/>'
                            );
                        }
                    }
                }
                if (count($errores) == 0) {
                    $addNuevo = $CalbAl->AddAlbaranGuardado($datos, $idAlbaran);
                    if (isset($addNuevo['errores'])) {
                        foreach ($addNuevo['errores'] as $error) {
                            $errores[] = $CalbAl->montarAdvertencia(
                                'Danger!',
                                'Error al añadir Albaran y guardarla.<br/>'
                                    . 'Error:' . $error['error'] . '<br/>'
                                    . 'Consulta:' . $error['consulta'] . '<br/>'
                            );
                        }
                    } else {
                        // Lo que documenta es guardar: los aplicados de conteo de este temporal pasan a documentados
                        $idGuardado = $idAlbaran;
                        if (isset($addNuevo['id'])) {
                            $idGuardado = $addNuevo['id'];
                        }
                        $anteriorConexion = ModeloP::usarConexion($BDTpv);
                        try {
                            $CHojasDocumentar = new ClaseHojasConteo();
                            if (!$CHojasDocumentar->documentarPorTemporal(ClaseHojasConteo::TEMPORAL_VENTAS, $idTemporal, $idGuardado, $Usuario['id'])) {
                                $errores[] = $CalbAl->montarAdvertencia('danger', 'Error al documentar los aplicados del albarán.');
                            }
                        } finally {
                            ModeloP::usarConexion($anteriorConexion);
                        }
                        $eliminarTemporal = $CalbAl->EliminarRegistroTemporal($idTemporal, $idAlbaran);
                        if (isset($eliminarTemporal['error'])) {
                            $errores[] = $CalbAl->montarAdvertencia(
                                'danger',
                                'Error al eliminar temporal:' . $idTemporal
                                    . 'Error: ' . $eliminarTemporal['error'] . '<br/>'
                                    . 'Consulta:' . $eliminarTemporal['consulta'] . '<br/>'
                            );
                        }
                    }
                }
                if (count($errores) == 0) {
                    $BDTpv->commit();
                } else {
                    $BDTpv->rollback();
                }
            } catch (\Throwable $e) {
                // Primero se apunta el fallo entero, con su traza; después se deshace y se avisa.
                $momento = date('Y-m-d H:i:s');
                error_log('Guardado de albaran deshecho (' . $momento . '): ' . $e);
                try {
                    $BDTpv->rollback();
                } catch (\Throwable $alDeshacer) {
                    error_log('No se pudo deshacer el guardado: ' . $alDeshacer->getMessage());
                }
                $guardadoDeshecho = true;
                $errores[] = $CalbAl->montarAdvertencia(
                    'danger',
                    'No se ha podido guardar el albarán. No se ha cambiado nada y tu trabajo sigue en esta pantalla.<br/>'
                        . 'Vuelve a pulsar Guardar. Si se repite, avisa al administrador e indícale esta hora: ' . $momento
                );
            }
            if (count($errores) == 0) {
                // Si lleva productos con un aplicado abierto, se avisa en el listado para que se anule a la vez
                $CHojasGuardado = new ClaseHojasConteo();
                $aplicadosAbiertos = $CHojasGuardado->productosConAplicadosAbiertos(json_decode($datosAlbaran['Productos']), $Tienda['idTienda']);
                if ($aplicadosAbiertos !== '') {
                    $_SESSION['avisoAplicados'] = $aplicadosAbiertos;
                }
                //  Redireccionamos a listado facturas una vez guardado correctamente.
                header('Location: albaranesListado.php');
            } elseif (!$guardadoDeshecho) {
                // Si hay error es una de las 3 consultas que hace para eliminar datos de la factura de varias tablas.
                // devuelve un array con error y consulta. Entonces hay que ver cual elimino o no .

                // --- Ahora pongo valores post, para crear temporal --/
                // Esto debería se una funcion, para poder reutilizar en en debug.
                $_POST['idTemporal']    = 0; // Ya queremos sea un temporal nuevo.
                $_POST['idUsuario']     = $Usuario['id'];
                $_POST['idTienda']      = $Tienda['idTienda'];
                $_POST['idReal']        = $datosAlbaran['Numalbcli'];
                $_POST['productos']     = $datosAlbaran_guardada['Productos'];
                $_POST['idCliente']     = $datosAlbaran_guardada['idCliente'];
                $_POST['dedonde']       = $dedonde;
                // Los albaranes de factura directa hay que prepararlos para ser un adjunto
                $pAdjuntos = prepararAdjuntos(json_decode($datosAlbaran_guardada['Pedidos'], true), $dedonde, $accion);
                $_POST['pedidos']     = $pAdjuntos['adjuntos'];
                // Para añadir el temporal de copia de los datos si hubo error.
                include_once $URLCom . '/modulos/mod_venta/tareas/AddTemporal.php';
                $errores[] = $CalbAl->montarAdvertencia(
                    'danger',
                    'HUBO ERROR AL GRABAR !! <br/>'
                        . 'El error, es el o los anteriores.</br>'
                        . 'Creamos un temporal nuevo con los datos factura guardada para recuperarlos, idTemporal:' . $respuesta['id']
                        . '<br/> Avisa al administrador de sistema, no cierres pantalla.'
                );
            }
        }
    } else {
        // Pulso guardar, pero hay errores anteriores.
        $errores[] = $CalbAl->montarAdvertencia(
            'warning',
            'Pulsaste GUARDAR, pero hay errores anteriores que hace que no ejecutemos.'
        );
    }
}

// --- Montamos html_adjuntos y variable adjunto que utilizamos para montar variable JS --- //
$html_adjuntos = '';
$adjuntos = array();
if ($idTemporal > 0) {
    // No hay accion , por lo que tenemos editar
    $accion = 'editar';
} else {
    // Es Nuevo o ya existe pero no tiene temporal.
    if ($estado === 'Procesado' && $accion != 'ver') {
        // No permitimos editarlo
        $accion = 'ver';
        // Informamos
        $errores[] = $CalbAl->montarAdvertencia(
            'warning',
            'INTENTAS EDITAR UN ALBARAN YA FACTURADO !! <br/>'
        );
    }
}
$pAdjuntos = prepararAdjuntos($pedidos, $dedonde, $accion);
$adjuntos = $pAdjuntos['adjuntos'];
$html_adjuntos = $pAdjuntos['html'];

// ---  Controlamos cuando poner solo lectura o display none los campos --- //
if (count($errores) > 0 && !$guardadoDeshecho) {
    // No permito modificar si hubo algun error. Tras un guardado deshecho si: no se ha escrito nada.
    $accion = 'ver';
}
$display = '';
$readonly = '';
$readonly_cliente = '';
// Las cajas del cliente buscan con Enter, salvo en ver: con la búsqueda se volvía a poder añadir productos
$eventos_cliente = ' onkeydown="controlEventos(event)"';
if ($accion == 'ver') {
    $eventos_cliente = '';
}
if ($accion == 'ver') {
    $display = 'style="display:none"';
    $readonly = 'readonly';
    $readonly_cliente = 'readonly';
}
if ($estado == 'Nuevo' && $idTemporal == 0) {
    $display = 'style="display:none"';
}
$display_btn_guardar_cancelar = $display;
if ($idTemporal == 0) {
    $display_btn_guardar_cancelar = 'style="display:none"';
}
if ($idAlbaran > 0) {
    $readonly_cliente = 'readonly';
}
// --- html de titulo --- /
$html_procesado = '';
if (isset($existe_doc_procesado) && count($existe_doc_procesado) > 0) {
    $num_adjunto = $existe_doc_procesado['numFactura'];
    if ($existe_doc_procesado['numFactura'] > 0) {
        $label = 'label-default';
    } else {
        // Hay error porque esta estado Procesado, pero no hay relacion de factura.
        $label = 'label-danger';
    }
    $html_procesado = ' <span style="font-size: 0.55em;vertical-align: middle;" class="label ' . $label . '">';
    $html_procesado .= 'factura:' . $num_adjunto;
    $html_procesado .= '</span>';
}
$n = 'Sin Guardar';
if ($idAlbaran > 0) {
    $n = $idAlbaran;
}
$html_numero = '<span>' . $n . '</span>';
if ($idTemporal > 0) {
    $a = 'TEMPORAL' . '<span class="glyphicon glyphicon-info-sign" title="Numero temporal:' . $idTemporal . '"></span><input type="text" style="display:none;" name="idAlbaran" value="' . $idTemporal . '">';
    $readonly_cliente = 'readonly';
} else {
    $a = $accion;
}
$html_accion = '<span>' . $a . '</span>';
// Un albarán con incidencias: si documenta aplicados de conteo, su corrección desaparecería al modificarlo
$avisoAlbaranConIncidencias = '';
if ($idAlbaran > 0 && $accion !== 'ver' && !isset($incidenciasAdjuntas['error']) && count($incidenciasAdjuntas['datos']) > 0) {
    $avisoAlbaranConIncidencias = $CalbAl->montarAdvertencia('warning', 'Este albarán tiene incidencias. Si documenta aplicados de conteo, su corrección desaparecería al modificarlo o eliminarlo: avisa a quien las lleva.', 'OK');
}
?>
<!DOCTYPE html>
<html>

<head>
    <?php include $URLCom . '/head.php'; ?>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_venta/funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_venta/js/AccionesDirectas.js?v=<?php echo filemtime(__DIR__ . '/js/AccionesDirectas.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js"></script>
    <script src="<?php echo $HostNombre; ?>/lib/js/teclado.js"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_incidencias/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_incidencias/funciones.js'); ?>"></script>
    <script type="text/javascript">
        // Esta variable global la necesita para montar la lineas.
        // En configuracion podemos definir SI / NO
        <?php echo 'var configuracion=' . json_encode($configuracionArchivo) . ';'; ?>
        var CONF_campoPeso = "<?php echo $CONF_campoPeso; ?>";
        // Cabecera - Donde guardamos idCliente, idUsuario,idTienda,FechaInicio,FechaFinal.
        var cabecera = [];
        cabecera['idUsuario'] = <?php echo $Usuario['id']; ?>;
        cabecera['idTienda'] = <?php echo $Tienda['idTienda']; ?>;
        cabecera['estado'] = '<?php echo $estado; ?>';
        cabecera['accion'] = '<?php echo $accion; ?>';
        cabecera['idTemporal'] = <?php echo $idTemporal; ?>;
        cabecera['idReal'] = <?php echo $idAlbaran; ?>;
        cabecera['fecha'] = '<?php echo $fecha; ?>';
        cabecera['idCliente'] = <?php echo $idCliente; ?>;
        var productos = [];
        var adjuntos = [];
        <?php
        if ($idTemporal > 0 || $idAlbaran > 0) { ?>
            <?php
            //Introducimos los productos a la cabecera productos

            if (isset($productos)) {
                foreach ($productos as $i => $product) { ?>
                    datos = <?php echo json_encode($product); ?>;
                    productos.push(datos);
                <?php
                }
            }
            if (isset($adjuntos)) {
                foreach ($adjuntos as $adjunto) { ?>
                    datos = <?php echo json_encode($adjunto); ?>;
                    adjuntos.push(datos);
            <?php
                }
            }
        }
        if (isset($_POST['Cancelar'])) {
            ?>
            cancelarTemporal(<?php echo $idTemporal; ?>, <?php echo "'" . $dedonde . "'"; ?>);
        <?php
        }
        echo $VarJS; ?>

        function anular(e) {
            tecla = (document.all) ? e.keyCode : e.which;
            return (tecla != 13);
        }
    </script>

</head>

<body>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    ?>

    <div class="container">
        <?php
        if (count($errores) > 0) {
            foreach ($errores as $error) {
                echo '<div class="alert alert-' . $error['tipo'] . '">'
                    . '<strong>' . $error['tipo'] . ' </strong> <br/>' . $error['mensaje'] . '</div>';
                // Controlamos si hay un danger, no permito cancelar. Tras un guardado deshecho si.
                if ($error['tipo'] == 'danger' && !$guardadoDeshecho) {
                    $display_btn_guardar_cancelar = 'style="display:none"';
                }
            }
        }
        ?>
        <?php
        // Montamos html de titulo
        echo '<h2 class="text-center">' . $titulo . $html_numero . '-' . $html_accion . $html_procesado . '</h2>';
        // Botones avanzar y retroceder, como en la factura: solo al ver un albarán
        if ($idAlbaran > 0 && $accion == 'ver' && isset($datosAlbaran_guardada['Numalbcli'])) {
            $numeroAlbaran = intval($datosAlbaran_guardada['Numalbcli']);
            $botones = '';
            $anteriorA = $CalbAl->getAlbaranAnteriorSiguiente($numeroAlbaran, 0, 'anterior');
            if (!is_array($anteriorA) && $anteriorA > 0) {
                $botones .= ' <a class="nohistory" href="albaran.php?id=' . intval($anteriorA) . '&accion=ver" title="Albarán Anterior">'
                    . '<span class="glyphicon glyphicon-step-backward"></span></a> ';
            }
            $botones .= ' Global ';
            $siguienteA = $CalbAl->getAlbaranAnteriorSiguiente($numeroAlbaran, 0, 'siguiente');
            if (!is_array($siguienteA) && $siguienteA > 0) {
                $botones .= ' <a class="nohistory" href="albaran.php?id=' . intval($siguienteA) . '&accion=ver" title="Albarán Siguiente">'
                    . '<span class="glyphicon glyphicon-step-forward"></span></a> ';
            }
            $botones .= ' | ';
            $anteriorC = $CalbAl->getAlbaranAnteriorSiguiente($numeroAlbaran, $idCliente, 'anterior');
            if (!is_array($anteriorC) && $anteriorC > 0) {
                $botones .= ' <a class="nohistory" href="albaran.php?id=' . intval($anteriorC) . '&accion=ver" title="Albarán Anterior de este cliente">'
                    . '<span class="glyphicon glyphicon-backward"></span></a> ';
            }
            $botones .= ' Cliente ';
            $siguienteC = $CalbAl->getAlbaranAnteriorSiguiente($numeroAlbaran, $idCliente, 'siguiente');
            if (!is_array($siguienteC) && $siguienteC > 0) {
                $botones .= ' <a class="nohistory" href="albaran.php?id=' . intval($siguienteC) . '&accion=ver" title="Albarán Siguiente de este cliente">'
                    . '<span class="glyphicon glyphicon-forward"></span></a> ';
            }
            echo '<div class="text-center" style="margin-top:6px;"><div style="display:inline-block;">'
                . $botones
                . '</div></div>';
        }
        ?>
        <?php
        echo $avisoAlbaranConIncidencias;
        ?>
        <form action="" method="post" name="formProducto" onkeypress="return anular(event)">
            <div class="col-md-12">
                <div class="col-md-8">
                    <?php echo $Controler->getHtmlLinkVolver('Volver'); ?>
                    <?php
                    if ($idAlbaran > 0) {
                    ?>
                        <input class="btn btn-warning" size="12" onclick="abrirModalIndicencia('<?php echo $dedonde; ?>' , configuracion, 0,<?php echo $idAlbaran; ?>);" value="Añadir incidencia " name="addIncidencia" id="addIncidencia">

                    <?php
                    }
                    if ($inciden > 0) {
                    ?>
                        <input class="btn btn-info" size="15" onclick="abrirIncidenciasAdjuntas(<?php echo $idAlbaran; ?>, 'mod_ventas', 'albaran')" value="Incidencias Adjuntas " name="incidenciasAdj" id="incidenciasAdj">
                    <?php
                    }
                    if ($idAlbaran > 0 && $ClasePermisos->getAccion('ImprimirTicket', array('modulo' => 'mod_venta', 'vista' => 'albaranesListado.php')) == 1) {
                    ?>
                        <input class="btn btn-default" type="button" onclick="abrirImprimirTicket(<?php echo intval($idAlbaran); ?>);" value="Imprimir ticket" name="imprimirTicket" id="imprimirTicket">
                    <?php
                    }
                    ?>
                    <input type="submit" class="btn btn-primary" <?php echo $display_btn_guardar_cancelar; ?> value="Guardar" id="Guardar" name="Guardar" onclick="return esperarTemporal(this)">
                </div>
                <div class="col-md-4 text-right">
                    <span class="glyphicon glyphicon-cog" title="Escoje casilla de salto"></span>
                    <select title="Escoje casilla de salto" id="salto" onchange="campoPredeterminado(this.value);" name="salto">
                        <option value="0">Seleccionar</option>
                        <option value="1">Id Articulo</option>
                        <option value="2">Referencia</option>
                        <option value="3">Cod Barras</option>
                        <option value="4">Descripción</option>
                    </select>
                    <input type="submit" class="btn btn-danger" <?php echo $display_btn_guardar_cancelar; ?> value="Cancelar Temporal" id="Cancelar" name="Cancelar">
                </div>
            </div>
            <div class="col-md-12">
                <div class="col-md-8">
                    <div class="col-md-12">
                        <div class="col-md-2">
                            <strong>Fecha Alb:</strong><br>
                            <input type="text" name="fecha" id="fecha" size="10" data-obj="cajaFecha" value="<?php echo $fecha; ?>" onkeydown="controlEventos(event)" pattern="[0-9]{2}-[0-9]{2}-[0-9]{4}" placeholder='dd-mm-yyyy' <?php echo $readonly; ?> title=" Formato de entrada dd-mm-yyyy">
                        </div>
                        <div class="col-md-2">
                            <strong>Estado:</strong><br>

                            <span id="Estado"> <input type="text" id="estado" name="estado" value="<?php echo $estado; ?>" size="10" readonly></span><br>
                        </div>

                        <div class="col-md-2">
                            <strong>Empleado:</strong><br>
                            <input type="text" id="Usuario" name="Usuario" value="<?php echo $empleado['nombre']; ?>" size="10" readonly>
                        </div>

                    </div>
                    <div class="form-group">
                        <label>Cliente:</label>
                        <input type="text" id="id_cliente" name="id_cliente" data-obj="cajaIdCliente" <?php echo $readonly_cliente; ?> value="<?php echo $datosCliente['idClientes']; ?>" size="2"<?php echo $eventos_cliente; ?> placeholder='id'>
                        <input type="text" id="Cliente" name="Cliente" data-obj="cajaCliente" placeholder="Nombre de cliente"<?php echo $eventos_cliente; ?> value="<?php echo $datosCliente['Nombre']; ?>" <?php echo $readonly_cliente; ?> size="60">
                        <?php if ($readonly_cliente == '') { ?>
                            <a id="buscar" class="glyphicon glyphicon-search buscar" onclick="buscarClientes('albaran')"></a>
                        <?php } ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div style="margin-top:0;" id="tablaAl">
                        <label>Número del pedido:</label>
                        <input type="text" id="numAdjunto" name="numAdjunto" value="" size="5" placeholder='Num' <?php echo $readonly; ?> data-obj="numAdjunto" onkeydown="controlEventos(event)">
                        <a id="buscarAdjunto" class="glyphicon glyphicon-search buscar" onclick="buscarAdjunto('albaran')"></a>
                        <table class="col-md-12" id="tablaAdjunto">
                            <thead>

                                <td><b>Número</b></td>
                                <td><b>Fecha</b></td>
                                <td><b>Total</b></td>

                            </thead>
                            <?php echo $html_adjuntos; ?>
                        </table>
                    </div>
                </div>
            </div>
            <!-- Tabla de lineas de productos -->
            <div>
                <table id="tabla" class="table table-striped">
                    <thead>
                        <tr>
                            <th>L</th>
                            <th>Num<span class="glyphicon glyphicon-info-sign" title="Numero de adjunto"></span></th>
                            <th>Id Articulo</th>
                            <th>Referencia</th>
                            <th>Cod Barras</th>
                            <th>Descripcion</th>
                            <th>Unid</th>
                            <th>PVP</th>
                            <th>Pv sin iva</th>
                            <th>Iva</th>
                            <th>Importe</th>
                            <th></th>
                        </tr>
                        <tr id="Row0" <?php echo $display; ?>>
                            <td id="C0_Linea"></td>
                            <td></td>
                            <td><input id="idArticulo" type="text" name="idArticulo" placeholder="idArticulo" data-obj="cajaidArticulo" size="6" value="" onkeydown="controlEventos(event)"></td>
                            <td><input id="Referencia" type="text" name="Referencia" placeholder="Referencia" data-obj="cajaReferencia" size="13" value="" onkeydown="controlEventos(event)"></td>
                            <td><input id="Codbarras" type="text" name="Codbarras" placeholder="Codbarras" data-obj="cajaCodBarras" size="12" value="" onkeydown="controlEventos(event)"></td>
                            <td><input id="Descripcion" type="text" name="Descripcion" placeholder="Descripcion" data-obj="cajaDescripcion" size="17" value="" onkeydown="controlEventos(event)"></td>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        //Si el albarán ya tiene productos
                        if (isset($productos)) {
                            foreach (array_reverse($productos) as $producto) {
                                $html = htmlLineaProductos($producto, "albaran", $accion);
                                echo $html;
                            }
                        }
                        ?>
                    </tbody>
                </table>
            </div>
            <?php
            if (isset($Datostotales)) {
            ?>

                <script type="text/javascript">
                    total = <?php echo $Datostotales['total']; ?>;
                </script>

            <?php
            }
            ?>
            <div class="col-md-10 col-md-offset-2 pie-ticket">
                <table id="tabla-pie" class="col-md-6">
                    <thead>
                        <tr>
                            <th>Tipo</th>
                            <th>Base</th>
                            <th>IVA</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if (isset($Datostotales) && count($Datostotales) > 0) {
                            $htmlIvas = htmlTotales($Datostotales);
                            echo $htmlIvas['html'];
                        }
                        ?>
                    </tbody>
                </table>
                <div class="col-md-6">
                    <div class="col-md-4">
                        <h3>TOTAL</h3>
                    </div>
                    <div class="col-md-8 text-rigth totalImporte" style="font-size: 3em;">
                        <?php echo (isset($Datostotales['total']) ? $Datostotales['total'] : ''); ?>
                    </div>
                </div>
            </div>
        </form>
    </div>
    <?php // Incluimos paginas modales
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js"></script>';
    include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
    ?>
</body>

</html>
