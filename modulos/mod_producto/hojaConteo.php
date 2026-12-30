<?php
// @ Objetivo
// La hoja de conteo, como un albarán: se abre para ver o para editar (?id=&accion=ver|editar; sin accion, ver).
// Se edita en creación con Crear y en conteo con Contar; si no, se ve. Una hoja en conteo se abre para contar
// también con ver, con Contar. Al editar, según su estado:
//   En creación -> se añaden productos de uno en uno con la fila de entrada, o en bloque por identificadores,
//                  familia o proveedor; se quitan con la papelera. El conteo empieza con «Iniciar conteo» o con
//                  tarjetas; aquí no se imprime.
//   En conteo   -> se pone lo contado de cada producto («No queda» es 0) y la hora de fin; Guardar y
//                  «Dar por terminada». Se imprime; sin nada contado, imprimir vuelve a tomar el inicio.
// Contada o anulada, solo se ve. En creación, en conteo o contada, se puede anular.
// Prepara los datos; el HTML está en template/view_hojaConteo.php.
include_once './../../inicial.php';
include_once $URLCom . '/modulos/mod_producto/funciones.php';
include_once $URLCom . '/controllers/Controladores.php';
include_once $URLCom . '/controllers/parametros.php';
include_once './clases/ClaseHojasConteo.php';
$Controler = new ControladorComun;
$CHojas = new ClaseHojasConteo();
$idHoja = 0;
if (isset($_GET['id'])) {
    $idHoja = (int) $_GET['id'];
}
// Si la base no deja leer la hoja, sus productos o sus aplicados, se enseña el aviso en lugar de la hoja.
$avisoLectura = '';
$hoja = $CHojas->hoja($idHoja);
$productos = array();
$conAplicados = false;
$alDia = array();
if ($hoja !== null && !isset($hoja['error'])) {
    if ($hoja['estado'] === ClaseHojasConteo::HOJA_CONTADA) {
        $alDia = $CHojas->ponerAlDiaHoja($idHoja, $Usuario['id']);
    }
    $productos = $CHojas->productos($idHoja);
    $conAplicados = $CHojas->tieneAplicados((int) $hoja['id']);
}
foreach (array($hoja, $productos, $conAplicados) as $lectura) {
    if (is_array($lectura) && isset($lectura['error'])) {
        $avisoLectura = $lectura['error'];
    }
}
if ($avisoLectura !== '') {
    $hoja = null;
    $productos = array();
} elseif (isset($alDia['error'])) {
    $avisoLectura = $alDia['error'];
}
$vistaHoja = array('modulo' => 'mod_producto', 'vista' => 'hojaConteo.php');
$puedeCrear = isset($ClasePermisos) && $ClasePermisos->getAccion('Crear', $vistaHoja) == 1;
$puedeContar = isset($ClasePermisos) && $ClasePermisos->getAccion('Contar', $vistaHoja) == 1;
$puedeAnular = isset($ClasePermisos) && $ClasePermisos->getAccion('Anular', $vistaHoja) == 1;
// Aplicar un conteo al stock es regularizar: el mismo permiso que el de la ficha del producto.
$puedeAplicar = isset($ClasePermisos) && $ClasePermisos->getAccion('regularizar', array('modulo' => 'mod_producto', 'vista' => 'ListaProductos.php')) == 1;
$enCreacion = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CREACION;
$enConteo = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_EN_CONTEO;
$aplicar = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_CONTADA && $puedeAplicar;
// Una hoja con aplicados abiertos o documentados no se anula: su corrección del stock se quedaría sin su conteo
$anulable = $hoja !== null && in_array($hoja['estado'], array(ClaseHojasConteo::HOJA_EN_CREACION, ClaseHojasConteo::HOJA_EN_CONTEO, ClaseHojasConteo::HOJA_CONTADA), true)
    && !$conAplicados;
// Como en el albarán: se pide editar, y si la hoja o el permiso no lo dejan, se ve.
$accion = 'ver';
if (isset($_GET['accion']) && $_GET['accion'] === 'editar') {
    $accion = 'editar';
}
// Una hoja en conteo se abre siempre para contar, a quien puede contar
if ($enConteo && $puedeContar) {
    $accion = 'editar';
}
if ($accion === 'editar' && !(($enCreacion && $puedeCrear) || ($enConteo && $puedeContar))) {
    $accion = 'ver';
}
$editar = $accion === 'editar';
$anadir = $editar && $enCreacion;
$contar = $editar && $enConteo;
// «Ahora» con el reloj del servidor, el que comprueba que la hora de fin no sea posterior a este momento.
// Si no se puede leer, el aviso en lugar de la hoja, como con las demás lecturas.
$horaServidor = '';
if ($contar) {
    $horaServidor = $CHojas->horaServidor();
    if (is_array($horaServidor)) {
        $avisoLectura = $horaServidor['error'];
        $horaServidor = '';
        $hoja = null;
        $productos = array();
    }
}
// Sin hoja, solo su aviso
$avisoPagina = $avisoLectura;
if ($hoja === null && $avisoPagina === '') {
    $avisoPagina = $CHojas->montarAdvertencia('warning', 'No existe esa hoja de conteo.', 'OK');
}
// Las incidencias de la hoja: si no tiene ninguna, no hay botón, como en el albarán
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
$incidenciasHoja = false;
if ($hoja !== null) {
    $CIncidencia = new ClaseIncidencia($BDTpv);
    $datosIncidencias = $CIncidencia->incidenciasDelDocumento((int) $hoja['id'], 'mod_producto', 'hoja');
    $incidenciasHoja = !isset($datosIncidencias['error']) && count($datosIncidencias) > 0;
}
// Las familias, en el árbol que usa el filtro del listado de productos.
$arbolFamilias = array();
if ($anadir) {
    $arbolFamilias = selectFamilias(0, '', array(), $BDTpv);
}
// Las cajas de la hoja y sus teclas, con los nombres de las de los documentos de compras.
$ClasesParametros = new ClaseParametros('parametrosHojaConteo.xml');
$VarJS = $Controler->ObtenerCajasInputParametros($ClasesParametros->getRoot());
// El resumen del pie: cuántos productos, contados y sin contar, y cuánto falta y sobra.
$resumen = array('productos' => count($productos), 'contados' => 0, 'anulados' => 0, 'faltan' => 0, 'sobran' => 0);
// Lo que queda por aplicar —contado, con diferencia y sin aplicado— y sus aplicados abiertos.
$quedaPorAplicar = false;
$aplicadosAbiertosHoja = 0;
// El estado de cada línea y sus iconos, solo cuando ya se terminó de contar
$verEstado = $hoja !== null && in_array($hoja['estado'], array(ClaseHojasConteo::HOJA_CONTADA, ClaseHojasConteo::HOJA_ANULADA), true);
$cambiarConteos = $hoja !== null && $hoja['estado'] === ClaseHojasConteo::HOJA_CONTADA && $puedeAnular;
// Cada línea, con lo que enseña ya preparado
$lineasHoja = array();
$idsProductosHoja = array();
foreach ($productos as $producto) {
    $idsProductosHoja[] = (int) $producto['idArticulo'];
    $producto['anulado'] = $producto['estado'] === K_STOCKREGULARIZACION_ESTADO_ANULADO;
    if ($producto['anulado']) {
        $resumen['anulados']++;
    } elseif ($producto['stockFinal'] !== null) {
        $resumen['contados']++;
        if ($producto['stockActual'] !== null) {
            $diferencia = (float) $producto['stockFinal'] - (float) $producto['stockActual'];
            if ($diferencia < 0) {
                $resumen['faltan'] -= $diferencia;
            } else {
                $resumen['sobran'] += $diferencia;
            }
        }
    }
    // Sin aplicado, o con el último anulado entero, un conteo contado con diferencia se puede aplicar
    $sinAplicado = (int) $producto['aplicado'] === 0 || $producto['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ANULADO;
    $producto['sePuedeAplicar'] = $sinAplicado
        && $producto['estado'] === K_STOCKREGULARIZACION_ESTADO_CONTADO
        && abs((float) $producto['stockFinal'] - (float) $producto['stockActual']) >= 0.0005;
    $producto['sePuedeAnular'] = $cambiarConteos && $sinAplicado && $producto['estado'] === K_STOCKREGULARIZACION_ESTADO_CONTADO;
    if ($producto['sePuedeAplicar']) {
        $quedaPorAplicar = true;
    }
    if ($producto['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ACTIVO) {
        $aplicadosAbiertosHoja++;
    }
    $producto['textoStock'] = '';
    if ($producto['stockActual'] !== null) {
        $producto['textoStock'] = number_format((float) $producto['stockActual'], 2, ',', '');
    }
    $producto['textoContado'] = '';
    $producto['valorContado'] = '';
    if ($producto['stockFinal'] !== null) {
        $producto['textoContado'] = number_format((float) $producto['stockFinal'], 2, ',', '');
        $producto['valorContado'] = (string) (float) $producto['stockFinal'];
    }
    $producto['textoDiferencia'] = textoDiferenciaHojaConteo($producto['stockModif']);
    // El aplicado: abierto, a su fila de la lista, donde se resuelve; documentado o anulado, a su incidencia, donde
    // quedan el albarán y qué pasó; sin incidencia, solo el texto
    $producto['textoAplicado'] = '';
    $producto['enlaceAplicado'] = '';
    $producto['ayudaAplicado'] = '';
    if ($producto['anulado']) {
        $producto['textoAplicado'] = 'Conteo anulado';
    } elseif ((int) $producto['aplicado'] > 0) {
        if ($producto['estadoAplicado'] === K_STOCKREGULARIZACION_ESTADO_ACTIVO) {
            $producto['ayudaAplicado'] = ' title="Para anular este conteo, anula antes su aplicado"';
            $producto['textoAplicado'] = 'Aplicado: abierto';
            $producto['enlaceAplicado'] = 'ListaArticulosRegularizacion.php?id=' . (int) $producto['idAplicado'];
        } else {
            $producto['textoAplicado'] = 'Aplicado: ' . mb_strtolower((string) $producto['estadoAplicado']);
            if (!empty($producto['incidenciaAplicado'])) {
                $producto['enlaceAplicado'] = '../mod_incidencias/incidencia.php?id=' . (int) $producto['incidenciaAplicado'];
            }
        }
    }
    $lineasHoja[] = $producto;
}
$resumen['sinContar'] = $resumen['productos'] - $resumen['contados'] - $resumen['anulados'];
$resumen['textoFaltan'] = cantidadHojaConteo($resumen['faltan']);
$resumen['textoSobran'] = cantidadHojaConteo($resumen['sobran']);
// Los botones del documento
$titulo = 'Hoja de conteo';
$puedeIniciar = false;
$conTarjetas = false;
$imprimible = false;
$argsImprimir = '';
$aplicarHoja = false;
$anular = false;
$deshacerAnulacion = false;
$valorFechaFinal = '';
if ($hoja !== null) {
    $titulo = 'Hoja de conteo nº ' . (int) $hoja['id'] . ' - ' . $accion;
    $puedeIniciar = $enCreacion && $puedeContar && count($productos) > 0;
    $conTarjetas = ($enCreacion || $enConteo) && $puedeContar;
    // Un botón que imprime ciega, para contar; «Con el stock», en su desplegable. En conteo, con Contar, imprimir vuelve
    // a tomar el inicio si no hay nada contado
    $imprimible = !$enCreacion && count($productos) > 0;
    $reiniciaAlImprimir = 'false';
    if ($enConteo && $puedeContar) {
        $reiniciaAlImprimir = 'true';
    }
    $argsImprimir = "idsProductosHojaConteo, 'Hoja de conteo nº " . (int) $hoja['id'] . "', " . (int) $hoja['id'] . ', false, ' . $reiniciaAlImprimir;
    $aplicarHoja = $aplicar && $quedaPorAplicar;
    $anular = $anulable && $puedeAnular;
    // Una hoja anulada vuelve a su estado con una razón, que reabre su incidencia
    $deshacerAnulacion = $hoja['estado'] === ClaseHojasConteo::HOJA_ANULADA && $puedeAnular;
    if ($hoja['fechaFinal'] !== null) {
        $valorFechaFinal = str_replace(' ', 'T', substr($hoja['fechaFinal'], 0, 16));
    }
}
$idsProductosHoja = implode(',', $idsProductosHoja);
$origenesAplicado = ClaseHojasConteo::ORIGENES_APLICADO;

include __DIR__ . '/template/view_hojaConteo.php';
