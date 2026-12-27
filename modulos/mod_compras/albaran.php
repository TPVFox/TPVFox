<?php
include_once './../../inicial.php';
//Carga de archivos php necesarios
include_once $URLCom . '/modulos/mod_compras/funciones.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once $URLCom . '/clases/Proveedores.php';
include_once $URLCom . '/modulos/mod_compras/clases/albaranesCompras.php';
include_once $URLCom . '/modulos/mod_compras/clases/pedidosCompras.php';
include_once $URLCom . '/controllers/parametros.php';
//Carga de clases necesarias
$ClasesParametros = new ClaseParametros('parametros.xml');
$Cproveedor = new Proveedores($BDTpv);
$CAlb = new AlbaranesCompras($BDTpv);
$Cped = new PedidosCompras($BDTpv);
$Controler = new ControladorComun;
$Controler->loadDbtpv($BDTpv);
//Inicializar las variables
$dedonde = "albaran";
$titulo = "Albarán de proveedor: ";
// Valores por defecto de estado y accion.
// [estado] -> Nuevo,Sin Guardar,Guardado,Facturado.
// [accion] -> editar,ver
$estado = 'Nuevo';
// Si existe accion, variable es $accion , sino es "editar"
$accion = (isset($_GET['accion'])) ? $_GET['accion'] : 'ver';
$fecha = date('d-m-Y');
$idDocumentoTemporal = 0; // idDocumentoTemporal -> idAlbaranTemporal o idPedidoTemporal o idFacturaTemporal
$idDocumento = 0; // idDocumento -> idAlbaran o idPedido o idFactura
$idProveedor = "";
$nombreProveedor = "";
$Datostotales = array();
$errores = array();
$creado_por = array();
$hora = "";
$formaPago = 0;
$suNumero = "";
$fechaVencimiento = "";
$pedido_html_linea_productos = array();
$JS_datos_pedidos = '';
$html_adjuntos = '';
//Cargamos la configuración por defecto y las acciones de las cajas
$parametros = $ClasesParametros->getRoot();
foreach ($parametros->cajas_input->caja_input as $caja) {
    // Ahora cambiamos el parametros por defecto que tiene dedonde = pedido y le ponemos albaran
    $caja->parametros->parametro[0] = $dedonde;
}
$VarJS = $Controler->ObtenerCajasInputParametros($parametros);
$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
$configuracion = $Controler->obtenerConfiguracion($conf_defecto, 'mod_compras', $Usuario['id']);
$configuracionArchivo = array();
foreach ($configuracion['incidencias'] as $config) {
    if (get_object_vars($config)['dedonde'] == $dedonde) {
        array_push($configuracionArchivo, $config);
    }
}
// --------------- Controlamos GET -------------------------  //
// Por GET podemos recibir uno o varios parametros:
//  [id] cuando editamos o vemos un albaran pulsando en listado.
//  [tActual] cuando pulsamos en cuadro albaranes temporales.
//  [accion] cuando indicamos que accion vamos hacer.
$contador_get = count($_GET);
if ($contador_get > 0) {
    // Si existe accion, variable es $accion , sino es "ver"
    if (isset($_GET['accion'])) {
        $accion = $_GET['accion'];
        $contador_get = $contador_get - 1;
    }
    if (isset($_GET['tActual'])) {
        $idDocumentoTemporal = $_GET['tActual']; // Id de albaran temporal
        // Si viene temporal, siempre es la accion es editar
        $accion = 'editar';
        $contador_get = $contador_get - 1;
    }
    if (isset($_GET['id'])) {
        $idDocumento = $_GET['id']; // Id real de albaran
        $contador_get = $contador_get - 1;
    }
}
if ($contador_get > 0) {
    // Hay un parametro get, que no se controlo
    // deberíamos indicarlo.
    array_push(
        $errores,
        $CAlb->montarAdvertencia(
            'warning',
            'Hay parametro get,distinto a tActual,accion,id:' . json_encode($_GET)
        )
    );
}
// Compruebo si accion es editar y tiene permisos
if ($accion == 'editar') {
    if ($ClasePermisos->getAccion("Modificar", array('modulo' => 'mod_compras', 'vista' => 'albaranesListado.php')) == 0) {
        $accion = 'ver';
    }
}

// ---------- Posible errores o advertencias mostrar     ------------------- //
if ($idDocumento > 0) {
    // Comprobamos si existe temporal del idAlbaran
    $temporales = $CAlb->comprobarTemporalIdAlbpro($idDocumento);
    // Si existe numero albaran, comprobamos cuantos temporales tiene Albaran y si tiene uno obtenemos el numero.
    if (isset($temporales['idTemporal']) && $temporales['idTemporal'] !== null) {
        // Existe un temporal de este pedido por lo que cargo ese temporal.
        $idDocumentoTemporal = $temporales['idTemporal'];
        if ($accion !== 'editar' && $accion !== 'ver') {
            $accion = 'ver';
            // Creo alert
            echo '<script>alert("No se permite editar, ya que alguien esta editandolo, ya que hay un temporal");</script>';
        }
    } else {
        // La comprobación devuelve sus avisos ya montados: se añade cada uno, con su texto
        foreach ($temporales as $avisoTemporal) {
            if (is_array($avisoTemporal) && isset($avisoTemporal['mensaje'])) {
                array_push($errores, $avisoTemporal);
            }
        }
    }
}
if ($idDocumento > 0 && count($errores) === 0) {
    // Si existe id y no hay errores estamos modificando directamente un albaran.
    $datosDocumento = $CAlb->GetAlbaran($_GET['id']);
    if (isset($datosDocumento['error'])) {
        $errores = $datosDocumento['error'];
    } else {
        if (isset($datosDocumento['estado'])) {
            $estado = $datosDocumento['estado'];
            $idDocumento = $datosDocumento['id'];
            if ($estado == 'Facturado') {
                // Cambiamos accion, ya que solo puede ser ver.
                $accion = 'ver';
                // Obtenemos el registro de la relacion de Factura que contiene Albaran, que hace que este facturado.
                $numFactura = $CAlb->NumfacturaDeAlbaran($idDocumento);
                if (isset($numFactura['error'])) {
                    array_push(
                        $errores,
                        $CAlb->montarAdvertencia(
                            'danger',
                            'Error 1.1 en base datos.Consulta:' . json_encode($numFactura['consulta'])
                        )
                    );
                }
            }
        }
    }
}
if ($idDocumentoTemporal > 0 && count($errores) === 0) {
    // Puede entrar cuando :
    //   -Viene de albaran temporal
    //   -Se recargo mientras editamos.
    //   -Cuando pulsamos guardar.
    $datosDocumento = $CAlb->buscarAlbaranTemporal($idDocumentoTemporal);
    if (isset($datosDocumento['error'])) {
        array_push(
            $errores,
            $CAlb->montarAdvertencia(
                'danger',
                'Error 1.1 en base datos.Consulta:' . json_encode($datosDocumento['consulta'])
            )
        );
    } else {
        // Preparamos datos que no viene o que vienen distintos cuando es un temporal.
        $datosDocumento['Productos'] = json_decode($datosDocumento['Productos'], true);
        $idDocumento = $datosDocumento['Numalbpro'];
        $estado = $datosDocumento['estadoAlbPro'];
        $datosDocumento['FechaVencimiento'] = '0000-00-00';
    }
}
if (count($errores) == 0) {
    // Si no hay errores graves continuamos.
    if ($estado == 'Nuevo' && !isset($datosDocumento)) {
        // SI es NUEVO.
        $datosDocumento = array();
        $datosDocumento['Fecha'] = "0000-00-00 00:00:00";
        $datosDocumento['Su_numero'] = '';
        $datosDocumento['idProveedor'] = 0;
        $accion = 'editar';
        $creado_por = $Usuario;
    } else {
        // No es NUEVO
        $idProveedor = $datosDocumento['idProveedor'];
        $proveedor = $Cproveedor->buscarProveedorId($idProveedor);
        $nombreProveedor = $proveedor['nombrecomercial'];
        $productos = $datosDocumento['Productos'];
        $fecha = ($datosDocumento['Fecha'] == "0000-00-00 00:00:00")
            ? date('d-m-Y') : date_format(date_create($datosDocumento['Fecha']), 'd-m-Y');
        $hora = date_format(date_create($datosDocumento['Fecha']), 'H:i');
        $creado_por = $CAlb->obtenerDatosUsuario($datosDocumento['idUsuario']);
        if (empty($creado_por)) {
            // SelectUnResult devuelve [] cuando fetch_assoc() no encuentra fila:
            // el usuario fue eliminado de BD o el documento se guardó con idUsuario=0.
            // Registramos el problema para que no pase desapercibido, y asignamos
            // valores por defecto que evitan PHP Warning en líneas 343 y 488.
            error_log('albaran.php: obtenerDatosUsuario devolvió vacío para idUsuario='
                . $datosDocumento['idUsuario'] . ' en idDocumento=' . $idDocumento);
            array_push($errores, $CAlb->montarAdvertencia(
                'warning',
                'No se encontró el usuario creador (idUsuario: ' . $datosDocumento['idUsuario']
                . '). El usuario puede haber sido eliminado o no se guardó correctamente al crear el documento.'
            ));
            $creado_por = ['id' => 0, 'nombre' => ''];
        }
        $formaPago = (isset($datosDocumento['formaPago'])) ? $datosDocumento['formaPago'] : 0;
        $fechaVencimiento = $datosDocumento['FechaVencimiento'];
        if (isset($datosDocumento['Numalbpro'])) {
            $d = $CAlb->buscarAlbaranNumero($datosDocumento['Numalbpro']);
            $idDocumento = $d['id'];
            // Debemos saber si debemos tener incidencias para ese albaran, ya que el boton incidencia es distinto.
            $incidencias = incidenciasAdjuntas($idDocumento, "mod_compras", $BDTpv, $dedonde);
        }
        if ($datosDocumento['Su_numero'] !== "") {
            $suNumero = $datosDocumento['Su_numero'];
        }
        if (isset($datosDocumento['Pedidos'])) {
            // Un albaran ya viene con pedidos, si tiene. Puede venir JSON si es temporal
            if ($idDocumentoTemporal > 0) {
                // Cuando viene de tActual obtenemos .
                // Solo convertimos $idDocumentoTemporal >0 , ya que es cuando viene json
                $datosDocumento['Pedidos'] = json_decode($datosDocumento['Pedidos'], true);
            }
            if (count($datosDocumento['Pedidos']) > 0) {
                // Ahora obtengo todos los datos de ese pedido.
                foreach ($datosDocumento['Pedidos'] as $key => $pedido) {
                    // Cuando los pedidos adjuntos los cargo con el metodo $CAlb->PedidosAlbaranes
                    // ========             Ahora obtenemos todos los datos         ======== //
                    if (isset($pedido['idPedido'])) {
                        $idPedido = $pedido['idPedido'];
                    } else {
                        // Entra aquí cuando se añadio a albarantemporal un pedido, pero no se guardo, solo creo temporal.
                        $idPedido = $pedido['idAdjunto'];
                        $datosDocumento['Pedidos'][$key]['idPedido'] = $idPedido;
                    }
                    $e = $Cped->datosPedido($idPedido);
                    // El indice 'estado' es el estado del pedido que puede ser "Sin Guardar", "Guardado","Facturado"
                    // Ahora vamos a crear el estado del adjunto, pero teniendo en cuenta
                    // Que si estado_pedido es "Sin Guardar" tenemos que enviar un error.
                    // Si estado_pedido es "Guardado" entonces el estado adjunto es 'Eliminado'.
                    // Si estado_pedido es "Facturado" entonces el estado ajunto es 'activo'.
                    if ($e['estado'] === 'Facturado') {
                        $estado_adjunto = 'activo';
                    } else {
                        $estado_adjunto = 'Eliminado';
                        if ($e['estado'] !== 'Guardado') {
                            // Informo posible error, ya que el estado pedido no es Guardado , ni Facturado..
                            array_push(
                                $errores,
                                // Es un aviso: la página sigue, para poder guardar o cancelar el temporal
                                $CAlb->montarAdvertencia(
                                    'warning',
                                    'Posible error, el pedido con id:' . $idPedido . ' tiene estado ' . $e['estado']
                                )
                            );
                        }
                    }
                    $datosDocumento['Pedidos'][$key]['estado'] = $estado_adjunto;
                    $datosDocumento['Pedidos'][$key]['fecha'] = $e['Fecha'];
                    $datosDocumento['Pedidos'][$key]['totalSiva'] = $e['total_siniva'];
                    $datosDocumento['Pedidos'][$key]['total'] = $e['total'];
                    $datosDocumento['Pedidos'][$key]['NumAdjunto'] = $e['Numpedpro'];
                    $datosDocumento['Pedidos'][$key]['idAdjunto'] = $idPedido;
                    $datosDocumento['Pedidos'][$key]['nfila'] = $key + 1;
                    // ========                 JS_datos_pedidos                    ======== //
                    $JS_datos_pedidos .= 'datos=' . json_encode($datosDocumento['Pedidos'][$key]) . ';'
                        . 'pedidos.push(datos);';
                    // ========               $html_adjuntos                        ======== //
                    $h = lineaAdjunto($datosDocumento['Pedidos'][$key], "albaran", $accion);
                    $html_adjuntos .= $h['html'];
                    // ========  Array para mostrar en lineas productos de adjuntos ======== //
                    $h = htmlDatosAdjuntoProductos($datosDocumento['Pedidos'][$key], $dedonde);
                    $pedido_html_linea_producto[$idPedido] = $h;
                }
            }
        }
    }
    // Cargamos forma pago y ponemos seleccina si tiene.
    $textoFormaPago = htmlFormasVenci($formaPago, $BDTpv); // Generamos ya html.
    if (isset($datosDocumento['Productos'])) {
        // Obtenemos los datos totales ;
        // convertimos el objeto productos en array
        $p = (object) $productos;
        if ($idDocumentoTemporal > 0) {
            $Datostotales = $CAlb->recalculoTotales($p);
        } else {
            // Guardado y sin cambios: sus totales son los que se guardaron
            $Datostotales = $CAlb->totalesGuardados($datosDocumento['total'], $CAlb->IvasAlbaran($idDocumento), $p);
        }
    }
}
//  ---------  Control y procesos para guardar el documento. ------------------ //
if (isset($_POST['Guardar'])) {
    //@Objetivo:
    // Guardar los datos que recibimos.
    // todo fue OK , pero sino mostramos el error.

    if ($_POST['fechaVenci'] === '') {
        $_POST['fechaVenci'] = '0000-00-00';
    }
    $guardar = $CAlb->guardarAlbaran($Datostotales);

    if (count($guardar) == 0) {
        // Si lleva productos con un aplicado abierto, se avisa en el listado para que se anule a la vez
        $CHojasGuardado = new ClaseHojasConteo();
        $aplicadosAbiertos = $CHojasGuardado->productosConAplicadosAbiertos($datosDocumento['Productos'], $Tienda['idTienda']);
        if ($aplicadosAbiertos !== '') {
            $_SESSION['avisoAplicados'] = $aplicadosAbiertos;
        }
        header('Location: albaranesListado.php');
    } else {
        // Hubo errores o advertencias.
        foreach ($guardar as $error) {
            array_push($errores, $error);
        }
    }
}
// ============                 Montamos el titulo                      ==================== //
$html_relacionado = '';
if (isset($numFactura)) {
    $html_relacionado = ' <span style="font-size: 0.55em;vertical-align: middle;" class="label label-default">';
    $html_relacionado .= 'factura:' . $numFactura['idFactura'];
    $html_relacionado .= '</span>';
}
$titulo .= ' ' . $idDocumento . $html_relacionado . ' - ' . $accion;
// ============= Creamos variables de estilos para cada estado y accion =================== //
$estilos = array(
    'readonly'       => '',
    'styleNo'        => 'style="display:none;"',
    'pro_readonly'   => '',
    'pro_eventos'    => ' onkeydown="controlEventos(event)"', // Las cajas del proveedor buscan con Enter, salvo en ver
    'pro_styleNo'    => '',
    'btn_guardar'    => '',
    'btn_cancelar'   => '',
    'input_factur'   => '',
    'select_factur'  => '',
    'evento_cambio'  => ''
);
if (isset($_GET['id']) || isset($_GET['tActual'])) {
    // Quiere decir que ya inicio , ya tuvo que meter proveedor.
    // no se permite cambiar proveedor.
    $estilos['pro_readonly'] = ' readonly';
    $estilos['pro_styleNo'] = ' style="display:none;"';
    $estilos['styleNo'] = '';
    $estilos['evento_cambio'] = 'onchange ="addTemporal(' . "'" . $dedonde . "'" . ')"'; // Lo utilizo para crear temporal cuando cambia valor.

}
if ($accion === 'ver') {
    $estilos['pro_eventos'] = '';
    $estilos['readonly'] = ' readonly';
    $estilos['styleNo'] = ' style="display:none;"';
    $estilos['input_factur'] = ' readonly';
    $estilos['select_factur'] = 'disabled="true"';
}
if ($idDocumentoTemporal === 0) {
    // Solo se muestra cuando el idDocumentoTemporal es 0
    $estilos['btn_guardar'] = 'style="display:none;"';
    // Una vez se cree temporal, con javascript se quita style
}
// Lo que documenta el albarán al editarlo: sus aplicados siguen abiertos hasta guardarlo; con incidencias, quien las
// lleva debe saber que modificarlo o eliminarlo quita su corrección
$avisoDocumenta = '';
if ($accion !== 'ver') {
    $CHojas = new ClaseHojasConteo();
    if ($idDocumentoTemporal > 0 && $CHojas->hayAplicadosEnTemporal(ClaseHojasConteo::TEMPORAL_COMPRAS, $idDocumentoTemporal)) {
        $avisoDocumenta = $CAlb->montarAdvertencia('warning', 'Este albarán documenta aplicados de conteo y aún no está guardado: hasta que lo guardes, esos aplicados siguen abiertos.', 'OK');
    } elseif (isset($incidencias['datos']) && count($incidencias['datos']) > 0) {
        $avisoDocumenta = $CAlb->montarAdvertencia('warning', 'Este albarán tiene incidencias. Si documenta aplicados de conteo, su corrección desaparecería al modificarlo o eliminarlo: avisa a quien las lleva.', 'OK');
    }
}

// Si el número del proveedor ya está en otro albarán suyo, se avisa también al abrirlo
$avisoSuNumero = '';
$claseSuNumero = '';
if ($accion !== 'ver') {
    $avisoSuNumero = $CAlb->avisoSuNumeroRepetido($suNumero, $idProveedor, $idDocumento);
    if ($avisoSuNumero !== '') {
        $claseSuNumero = ' class="bg-warning"';
    }
}

// Si alguna línea sin quitar tiene el coste cambiado, se avisa también al abrirlo
$estiloAvisoCostes = 'style="display:none;"';
foreach ($productos ?? [] as $producto) {
    if (((array) $producto)['estado'] === 'Activo' && tieneCosteCambiado($producto)) {
        $estiloAvisoCostes = '';
    }
}

?>

<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo $HostNombre; ?>/modulos/mod_compras/css/mod_compras.css?v=<?php echo filemtime(__DIR__ . '/css/mod_compras.css'); ?>">

    <script type="text/javascript">
        // Esta variable global la necesita para montar la lineas.
        // En configuracion podemos definir SI / NO
        <?php echo 'var configuracion=' . json_encode($configuracionArchivo) . ';'; ?>
        var cabecera = []; // Donde guardamos idCliente, idUsuario,idTienda,FechaInicio,FechaFinal.
        cabecera['idUsuario'] = <?php echo $creado_por['id']; ?>; // Tuve que adelantar la carga, sino funcionaria js.
        cabecera['idTienda'] = <?php echo $Tienda['idTienda']; ?>;
        cabecera['estado'] = '<?php echo $estado; ?>'; // Si no hay datos GET es 'Nuevo'
        cabecera['idTemporal'] = '<?php echo $idDocumentoTemporal; ?>';
        cabecera['idReal'] = '<?php echo $idDocumento; ?>';
        cabecera['idProveedor'] = '<?php echo $idProveedor; ?>';
        cabecera['fecha'] = '<?php echo $fecha; ?>';
        cabecera['hora'] = '<?php echo $hora; ?>';
        cabecera['suNumero'] = '<?php echo textoParaJs($suNumero); ?>';
        var productos = []; // No hace definir tipo variables, excepto cuando intentamos añadir con push, que ya debe ser un array
        var pedidos = [];
        var salto_linea = 'ReferenciaPro'; // Valor por defecto
        <?php
        if (isset($idDocumentoTemporal) || isset($idDocumento)) {
            if (isset($productos)) {
                foreach ($productos as $k => $product) {
        ?>
                    datos = <?php echo json_encode($product); ?>;
                    productos.push(datos);
        <?php
                    // --- Creo que esto no hace falta ya , pienso que es un codigo innecesario ---
                    // cambiamos estado y cantidad de producto creado si fuera necesario.
                    // if ($product['estado'] !== 'Activo') {
                    //    echo 'productos['.$k.'].estado = '.'"' . $product['estado'] . '";';
                    //}
                }
            }
            if (isset($datosDocumento['Pedidos'])) {
                if ($JS_datos_pedidos != '') {
                    echo $JS_datos_pedidos;
                }
            }
        }
        ?>
    </script>
</head>

<body>
    <script src="<?php echo $HostNombre; ?>/controllers/global.js?v=1.3.1.171"></script>
    <script src="<?php echo $HostNombre; ?>/lib/js/teclado.js?v=1.3.1.171"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_compras/js/AccionesDirectas.js?v=<?php echo filemtime(__DIR__ . '/js/AccionesDirectas.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_compras/funciones.js?v=<?php echo filemtime(__DIR__ . '/funciones.js'); ?>"></script>
    <script src="<?php echo $HostNombre; ?>/modulos/mod_incidencias/funciones.js?v=<?php echo filemtime($URLCom . '/modulos/mod_incidencias/funciones.js'); ?>"></script>
    <?php
    include_once $URLCom . '/modulos/mod_menu/menu.php';
    ?>
    <script type="text/javascript">
        <?php
        if (isset($_POST['Cancelar'])) {
        ?>
            mensajeCancelar(<?php echo $idDocumentoTemporal; ?>, <?php echo "'" . $dedonde . "'"; ?>);
        <?php
        }
        echo $VarJS;
        ?>

        function anular(e) {
            tecla = (document.all) ? e.keyCode : e.which;
            return (tecla != 13);
        }
    </script>
    <div class="container">
        <?php
        if (isset($errores)) {
            foreach ($errores as $comprobaciones) {
                echo $CAlb->montarAdvertencia($comprobaciones['tipo'], $comprobaciones['mensaje'], 'OK');
                if ($comprobaciones['tipo'] === 'danger') {
                    exit; // No continuo.
                }
            }
        }
        ?>
        <form action="" method="post" name="formProducto" onkeypress="return anular(event)">
            <?php
            echo '<h3 class="text-center">' . $titulo . '</h3>';
            // Botones avanzar y retroceder, como en la factura: solo al ver un albarán
            if ($idDocumento > 0 && $accion != "editar") {
                $numeroAlbaran = isset($datosDocumento['Numalbpro']) ? intval($datosDocumento['Numalbpro']) : 0;
                $botones = '';
                if ($numeroAlbaran > 0) {
                    $botones .= enlaceFlechaAlbaran($CAlb, $numeroAlbaran, 0, 'anterior', 'Albarán Anterior', 'glyphicon-step-backward');
                    $botones .= ' Global ';
                    $botones .= enlaceFlechaAlbaran($CAlb, $numeroAlbaran, 0, 'siguiente', 'Albarán Siguiente', 'glyphicon-step-forward');
                    $botones .= ' |';
                    $botones .= enlaceFlechaAlbaran($CAlb, $numeroAlbaran, $idProveedor, 'anterior', 'Albarán Anterior de este proveedor', 'glyphicon-backward');
                    $botones .= ' Proveedor ';
                    $botones .= enlaceFlechaAlbaran($CAlb, $numeroAlbaran, $idProveedor, 'siguiente', 'Albarán Siguiente de este proveedor', 'glyphicon-forward');
                }
                if ($botones !== '') {
                    echo '<div class="text-center" style="margin-top:6px;"><div style="display:inline-block;">'
                        . $botones
                        . '</div></div>';
                }
            }
            ?>

            <?php echo $avisoDocumenta; ?>
            <div class="col-md-12">
                <div class="col-md-8">
                    <?php echo $Controler->getHtmlLinkVolver('Volver');
                    // Botones de incidencias.
                    if ($idDocumento > 0) {
                        echo '<input class="btn btn-warning" size="12" onclick="abrirModalIndicencia(' . "'" . $dedonde
                            . "'" . ' , configuracion, 0 ,' . $idDocumento
                            . ');" value="Añadir incidencia " name="addIncidencia" id="addIncidencia">';
                    }
                    if (isset($incidencias) && count($incidencias) > 0) {
                        echo ' <input class="btn btn-info" size="15" onclick="abrirIncidenciasAdjuntas('
                            . $idDocumento . " ,'mod_compras', '" . $dedonde . "'"
                            . ')" value="Incidencias Adjuntas " name="incidenciasAdj" id="incidenciasAdj">';
                    }
                    if ($estado != "Facturado" && $accion != "ver") {
                        // El btn guardar solo se crea si el estado es "Nuevo","Sin Guardar","Guardado"
                        echo '<input class="btn btn-primary" ' . $estilos['btn_guardar']
                            . ' type="submit" value="Guardar  (Alt+G)" name="Guardar" id="bGuardar" accesskey="G" onclick="return esperarTemporal(this)">';
                    }
                    ?>
                </div>
                <div class="col-md-4 text-right">
                    <?php
                    if ($estado != "Facturado" || $accion != "ver") {
                        // Mostramos input temporal
                        echo ' temporal:' . '<input type="text" readonly size ="4" name="idTemporal" value="' . $idDocumentoTemporal . '">';
                    }



                    if ($estado === "Nuevo") {
                        // El btn cancelar solo se crea si el estado es "Nuevo"
                        // pero solo se muestra cuando hay un temporal, ya que no tiene sentido mostrarlo si no hay temporal
                        echo '<input type="submit" class="btn btn-danger" value="Borrar Temporal" ' . $estilos['btn_cancelar'] . ' name="Cancelar" id="bCancelar">';
                    }
                    ?>
                </div>
            </div>
            <div class="row">
                <div class="col-md-7">

                    <div class="col-md-12">
                        <div class="col-md-3">
                            <label>Fecha albarán:</label>
                            <?php $pattern_numerico = ' pattern="[0-9]{2}-[0-9]{2}-[0-9]{4}" ';
                            $title_fecha = ' placeholder="dd-mm-yyyy" title=" Formato de entrada dd-mm-yyyy"';
                            echo '<input type="text" name="fecha" id="fecha" size="8" data-obj= "cajaFecha" '
                                . $estilos['input_factur'] . ' value="' . $fecha . '" ' . $estilos['evento_cambio'] . ' onkeydown="controlEventos(event)" '
                                . $pattern_numerico . $title_fecha . (($estado === "Nuevo") ? '  autofocus' : '') . ' />';
                            ?>
                        </div>
                        <div class="col-md-3">
                            <label>Hora de entrega:</label>
                            <?php
                            echo '<input type="time" id="hora" ' . $estilos['input_factur'] . ' value="' . $hora . '" '
                                . ' data-obj= "cajaHora" ' . $estilos['evento_cambio'] . ' onkeydown="controlEventos(event)"  name="hora" size="5"'
                                . ' max="24:00" min="00:00" '
                                . $pattern_numerico . ' placeholder="HH:MM" title=" Formato de entrada HH:MM">';
                            ?>
                        </div>
                        <div class="col-md-3">
                            <label>Estado:</label>
                            <input type="text" id="estado" name="estado" size="9" value="<?php echo $estado; ?>"
                                readonly>
                        </div>
                        <div class="col-md-3">
                            <label>Creado por:</label>
                            <input type="text" id="Usuario" name="Usuario" value="<?php echo $creado_por['nombre']; ?>"
                                size="8" readonly>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <label class="text-center">Proveedor</label>
                        <?php
                        echo '<div class="col-md-2">
                                                <input type="text" id="id_proveedor" name="id_proveedor" data-obj= "cajaIdProveedor" value="'
                            . $idProveedor . '" ' . $estilos['pro_readonly'] . ' size="2"' . $estilos['pro_eventos'] . ' placeholder="id">
                                            </div>';
                        echo '<div class="col-md-10">
                                                <input type="text" id="Proveedor" name="Proveedor" data-obj= "cajaProveedor" '
                            . 'placeholder="Nombre de proveedor (Alt+P)"' . $estilos['pro_eventos'] . ' value="'
                            . htmlspecialchars((string) $nombreProveedor, ENT_QUOTES) . '" ' . $estilos['pro_readonly'] . ' size="60" accesskey="P" />'
                            . ' <a id="buscar" ' . $estilos['pro_styleNo'] . ' class="btn glyphicon glyphicon-search buscar"'
                            . ' onclick="buscarProveedor(' . "'" . $dedonde . "'" . ',Proveedor.value)"></a>
                                            </div>';
                        ?>
                    </div>

                    <div class="col-md-12">
                        <div class="col-md-4">
                            <label>Su número:</label>
                            <input type="text" id="suNumero" name="suNumero" value="<?php echo htmlspecialchars((string) $suNumero, ENT_QUOTES); ?>" size="10"
                                <?php echo $estilos['evento_cambio']; ?> onkeydown="controlEventos(event)"
                                data-obj="CajaSuNumero" <?php echo $estilos['input_factur'] . $claseSuNumero; ?> onblur="comprobarSuNumero()" />
                        </div>
                        <div class="col-md-4">
                            <label>Fecha vencimiento:</label>
                            <?php
                            echo '<input type="date" name="fechaVenci" id="fechaVenci" size="8" data-obj= "cajafechaVenci"'
                                . $estilos['input_factur'] . ' value="' . $fechaVencimiento . '" onkeydown="controlEventos(event)" '
                                . $pattern_numerico . $title_fecha . '>';
                            ?>
                        </div>
                        <div class="col-md-4">
                            <label>Forma de pago:</label>
                            <div id="formaspago">
                                <select name='formaVenci' id='formaVenci' <?php echo   $estilos['select_factur']; ?>>
                                    <?php
                                    if (isset($textoFormaPago)) {
                                        echo $textoFormaPago['html'];
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-5 bg-success div_adjunto">
                    <?php
                    if ($accion !== 'ver') {
                    ?>
                        <label id="numPedidoT">Número del pedido:</label>
                        <input type="text" id="numPedido" name="numPedido" value="" size="5" placeholder='Num'
                            data-obj="numPedido" onkeydown="controlEventos(event)" <?php echo $estilos['input_factur']; ?>>
                        <a id="buscarPedido" class="glyphicon glyphicon-search buscar"
                            onclick="buscarAdjunto('albaran')"></a>
                    <?php
                    } ?>
                    <table class="table" id="tablaPedidos">
                        <thead>
                            <tr>
                                <td><b>Número</b></td>
                                <td><b>Fecha</b></td>
                                <td><b>Sin Iva</b></td>
                                <td><b>Total</b></td>
                                <td></td>
                            </tr>
                        </thead>
                        <?php
                        if (isset($datosDocumento['Pedidos'])) {
                            if ($html_adjuntos != '') {
                                echo  $html_adjuntos;
                            }
                        }
                        ?>
                    </table>
                </div>
                <!-- Tabla de lineas de productos -->
                <div class="col-md-12">
                    <div class="aviso-linea" id="avisoNumero" style="display:none;"><?php echo $CAlb->montarAdvertencia('warning', 'No es un número correcto. Se deja el que había.', 'OK'); ?></div>
                    <div class="aviso-linea" id="avisoCosteSinIntro" style="display:none;"><?php echo $CAlb->montarAdvertencia('warning', 'El coste no se ha cambiado: pulsa Intro para cambiarlo.', 'OK'); ?></div>
                    <div class="aviso-linea" id="avisoDecimales" style="display:none;"><?php echo $CAlb->montarAdvertencia('warning', 'Producto de unidad con decimales: comprueba la cantidad o su ficha.', 'OK'); ?></div>
                    <div class="aviso-linea" id="avisoSuNumero"><?php echo $avisoSuNumero; ?></div>
                    <div class="aviso-linea" id="avisoCostes" <?php echo $estiloAvisoCostes; ?>><?php echo $CAlb->montarAdvertencia('warning', 'Hay costes cambiados: comprueba que el producto es el correcto.', 'OK'); ?></div>
                    <div class="col-md-12 form-inline bg-success" id="Row0" <?php echo $estilos['styleNo']; ?>>
                        <div class="form-group">
                            <input id="idArticulo" type="text" name="idArticulo" placeholder="idArticulo"
                                data-obj="cajaidArticulo" size="4" value="" onkeydown="controlEventos(event)">
                        </div>
                        <div class="form-group">
                            <input id="Referencia" type="text" name="Referencia" placeholder="Referencia"
                                data-obj="cajaReferencia" size="8" value="" onkeydown="controlEventos(event)">
                        </div>
                        <div class="form-group">
                            <input id="ReferenciaPro" type="text" name="ReferenciaPro" placeholder="Ref_proveedor"
                                data-obj="cajaReferenciaPro" size="10" value="" onkeydown="controlEventos(event)"
                                <?php echo (($estado != "Nuevo") ? '  autofocus' : ''); ?>>
                        </div>
                        <div class="form-group">
                            <input id="Codbarras" type="text" name="Codbarras" placeholder="Codbarras"
                                data-obj="cajaCodBarras" size="12" value="" data-objeto="cajaCodBarras"
                                onkeydown="controlEventos(event)">
                        </div>
                        <div class="form-group">
                            <input id="Descripcion" type="text" name="Descripcion" placeholder="Descripcion"
                                data-obj="cajaDescripcion" size="17" value="" onkeydown="controlEventos(event)">
                        </div>
                    </div>
                    <div class="col-lg-9">
                        <table id="tabla" class="table table-striped">
                            <thead>
                                <tr>
                                    <th>L</th>
                                    <th>Num<span class="glyphicon glyphicon-info-sign" title="Numero de adjunto"></span>
                                    </th>
                                    <th>Id Articulo</th>
                                    <th>Referencia</th>
                                    <th>Referencia Proveedor</th>
                                    <th>Cod Barras</th>
                                    <th>Descripcion</th>
                                    <th>Unid</th>
                                    <th>Coste</th>
                                    <th>Iva</th>
                                    <th>Importe</th>
                                    <th><a onclick="ocultarcolumnaImporteIva()"><span
                                                class="glyphicon glyphicon glyphicon-eye-open ocultar"></span></a></th>
                                    <th></th>
                                </tr>

                            </thead>
                            <tbody>
                                <?php
                                //Recorremos los productos y vamos escribiendo las lineas.
                                if (isset($productos)) {
                                    $id_pedido_anterior = '0';
                                    foreach (array_reverse($productos) as $producto) {
                                        // Ahora tengo que controlar si son lineas de adjunto, para añadir linea de adjunto.
                                        if (isset($producto['idpedpro']) && $producto['idpedpro'] !== $id_pedido_anterior) {
                                            // Si numero pedido es distinto a $id_pedido_anterior,
                                            // entonces debemos obtener linea de adjunto para poner en productos.
                                            echo $pedido_html_linea_producto[$producto['idpedpro']];
                                        }
                                        // Si existe index Numpedpro entonces lo pongo como valor, sino dejo 0;
                                        $id_pedido_anterior = (isset($producto['idpedpro'])) ? $producto['idpedpro'] : '0';

                                        $html = htmlLineaProducto($producto, $dedonde, $estilos['readonly']);
                                        echo $html['html'];
                                    }
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="col-lg-3 pie-ticket">
                        <table id="tabla-pie" class="table">
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th>Base</th>
                                    <th>IVA</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if (isset($Datostotales)) {
                                    $htmlIvas = htmlTotales($Datostotales);
                                    echo $htmlIvas['html'];
                                }
                                ?>

                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </form>
    </div>
    <?php // Incluimos paginas modales
    echo '<script src="' . $HostNombre . '/plugins/modal/func_modal.js?v=1.3.1.171"></script>';
    include $RutaServidor . '/' . $HostNombre . '/plugins/modal/ventanaModal.php';
    ?>
</body>

</html>
