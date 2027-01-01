<?php
// Archivo de funciones para el modulo de reorganizacion
// modulos/mod_reorganizacion/funciones.php


function descripcionDeCierre($nombre, $producto, $idFamilia)
{
    // @ Objetivo: la descripción de la línea de cierre: el nombre, la familia y, si se calculó, la existencia y el estimado.
    $final = ' CIERRE ID: ' . $idFamilia;
    if (isset($producto['estimado'])) {
        $final .= ' | ' . ClaseComprobacionStockCantidad::comoTexto($producto['stockOn'])
            . ' [' . ClaseComprobacionStockCantidad::comoTexto($producto['estimado']) . ']';
    }
    // Maximo 100 caracters, con el final entero: se recorta por letras, para no dejar media letra con tilde
    return mb_substr($nombre, 0, min(80, 100 - mb_strlen($final, 'UTF-8')), 'UTF-8') . $final;
}

// Obtener datos de productos para albaran de cierre
function obtenerDatosProductoAlbaranCierre($arrayIdsArticulos, $idFamilia = null)
{
    global $CReorganizar;
    $productos = array();
    foreach ($arrayIdsArticulos as $key => $idArticulo) {
        $resultado = $CReorganizar->articulosAlbaranCierre($idArticulo['idArticulo']);
        if (empty($resultado)) {
            continue;
        }
        if ($idFamilia !== null) {
            $resultado['cdetalle'] = descripcionDeCierre($resultado['cdetalle'], $idArticulo, $idFamilia);
        }
        // El guardado de compras pega el nombre y el código de barras entre comillas en la sentencia de las
        // líneas: se le pasan escapados para que unas comillas no la rompan después de mover las existencias
        global $BDTpv;
        $resultado['cdetalle'] = $BDTpv->real_escape_string((string) $resultado['cdetalle']);
        $resultado['ccodbar'] = $BDTpv->real_escape_string((string) $resultado['ccodbar']);
        $cantidad = $idArticulo['stockOn'];
        $unidades = $idArticulo['stockOn'];
        if ($unidades <= 0) {
            // Pasa con su estimado: sin unidades no mueve el stock de este año, y la apertura toma la cantidad
            $cantidad = $idArticulo['estimado'];
            $unidades = 0;
        }
        $datosProducto = [
            'idArticulo' => $idArticulo['idArticulo'],
            'ncant' => -$cantidad,
            'nunidades' => -$unidades,
            'nfila' => $key,
            'ccodbar' => $resultado['ccodbar'],
            'cdetalle' => $resultado['cdetalle'],
            'ultimoCoste' => $resultado['costSiva'],
            'iva' => $resultado['iva'],
            'estado' => 'Activo',
            'cref' => '',
            'ref_prov' => '',
            'idPedido' => 0
        ];
        $productos[] = $datosProducto;
    }
    return $productos;
}

function generarCierreAlbaran($productos, $familia_id = null, $idProveedor = 1, $serieAlbaranCierre = 'C')
{
    $idTienda = $_SESSION['tiendaTpv']['idTienda'];
    $ano = $_SESSION['tiendaTpv']['ano'];
    $idUsuario = $_SESSION['usuarioTpv']['id'];

    $fechaCierre = $ano . '-12-31 00:00:00';

    $totalSinIva = 0;
    $totalIva = 0;
    $basesYivas = array();
    foreach ($productos as $producto) {
        $iva = $producto['iva'];
        $precioSinIva = $producto['ultimoCoste'] * $producto['nunidades'];
        $ivaProducto = $precioSinIva * ($producto['iva'] / 100);
        $totalSinIva += $precioSinIva;
        $totalIva += $ivaProducto;
        if (!isset($basesYivas[$iva])) {
            $basesYivas[$iva] = array('base' => 0, 'iva' => 0);
        }
        $basesYivas[$iva]['base'] += $precioSinIva;
        $basesYivas[$iva]['iva'] += $ivaProducto;
    }

    $datosAlbaran = array(
        'Numalpro' => '',
        'fecha' => $fechaCierre,
        'idTienda' => $idTienda,
        'idUsuario' => $idUsuario,
        'idProveedor' => $idProveedor,
        'estado' => 'Guardado',
        'total_siniva' => $totalSinIva,
        'total' => $totalSinIva + $totalIva,
        'suNumero' => $familia_id !== null ? 'ID-' . $familia_id . '#' . $serieAlbaranCierre : 'SINID#' . $serieAlbaranCierre,
        'formaPago' => '',
        'fechaVenci' => ''
    );

    $datosAlbaran['productos'] = json_encode($productos);
    $datosAlbaran['DatosTotales']['desglose'] = $basesYivas;
    global $BDTpv;
    include_once '../mod_compras/clases/albaranesCompras.php';
    $AlbaranesCompras = new AlbaranesCompras($BDTpv);
    $guardado = $AlbaranesCompras->AddAlbaranGuardado($datosAlbaran, 0);
    if (isset($guardado['error'])) {
        // La recoge el cierre, que deshace la familia entera
        throw new Exception(json_encode($guardado));
    }
}


function htmlFamilias($busqueda, $dedonde, $idcaja, $familias = array())
{
    // @ Objetivo:
    // Montar el hmtl para mostrar con los proveeodr si los hubiera.
    // @ parametros:
    //      $busqueda -> El valor a buscar,aunque puede venir vacio..
    //      $dedonde  -> Nos indica de donde viene. ()
    $resultado = array();
    $resultado['encontrados'] = count($familias);
    $resultado['html'] = '<label>Busqueda Familia en ' . $dedonde . '</label>'
        . '<input id="cajaBusquedafamilia" name="valorfamilia" placeholder="Buscar"'
        . 'size="13" data-obj="cajaBusquedafamilia" value="' . $busqueda
        . '" onkeydown="controlEventos(event)" type="text">';

    if (count($familias) > 10) {
        $resultado['html'] .= '<span> Se muestra 10 familias de ' . count($familias) . '</span>';
    }
    $resultado['html'] .= '<table class="table table-striped"><thead>'
        . ' <th></th> <th>Id</th><th>Nombre</th><th>Familia Padre</th><th>Beneficio</th></thead><tbody>';
    if (count($familias) > 0) {
        foreach ($familias as $key => $familia) {
            $resultado['html'] .= '<tr id="Fila_' . $key
                . '" class="FilaModal" onclick="buscarFamilia(' . "'" . $dedonde . "'" . ' , '
                . "'id_familia'" . ', ' . $familia['idFamilia'] . ', ' . "'popup'" . ');" >'
                . '<td id="C' . $key . '_Lin" >'
                . '<input id="N_'
                . $key . '" name="filafamilia" '
                . 'data-obj="idN" onkeydown="controlEventos(event)" type="image"  alt="">'
                . '<span  class="glyphicon glyphicon-plus-sign agregar"></span></td>'
                . '<td>' . htmlspecialchars($familia['idFamilia'], ENT_QUOTES) . '</td>'
                . '<td>' . htmlentities($familia['familiaNombre'], ENT_QUOTES) . '</td>'
                . '<td>' . $familia['familiaPadre'] . '</td>'
                . '<td>' . $familia['beneficiomedio'] . '</td>'
                . '</tr>';
            if ($key === 10) {
                // Solo mostramos 10 como máximo.
                break;
            }
        }
    } else {
        // No se encontro nada con esa busqueda.
        $resultado['html'] .= ' <div class="alert alert-warning">No se encontro ninguna familia, para esa busqueda</div> ';
    }
    $resultado['html'] .= '</tbody></table>';
    // Ahora generamos objetos de filas.
    // Objetos queremos controlar.
    return $resultado;
}

function guardarConfiguracionXML($xml, $datos, $seccion)
{
    switch ($seccion) {
        case 'cierre_stock_anual':
            validarXMLCierrreStockAnual($xml, $datos, $seccion);
            break;
        default:
            return false; // Sección no reconocida
    }
}

function validarXMLCierrreStockAnual($xml, $datos, $seccion)
{
    // Validamos que el XML tenga la estructura esperada.
    if (!isset($xml->ajustes_globales)) {
        throw new Exception("El XML no tiene la sección 'ajustes_globales'");
    }
    if (!isset($xml->ajustes_globales->proveedor)) {
        throw new Exception("El XML no tiene la sección 'proveedor' dentro de 'ajustes_globales'");
    }
    if (!isset($xml->ajustes_globales->num_productos)) {
        throw new Exception("El XML no tiene la sección 'num_productos' dentro de 'ajustes_globales'");
    }
    if (!isset($xml->ajustes_globales->reescribir_albaran)) {
        throw new Exception("El XML no tiene la sección 'reescribir_albaran' dentro de 'ajustes_globales'");
    }
    if (!isset($xml->ajustes_globales->serie_albaran)) {
        throw new Exception("El XML no tiene la sección 'serie_albaran' dentro de 'ajustes_globales'");
    }
    if (!isset($xml->ajustes_globales->serie_albaran->apertura) || !isset($xml->ajustes_globales->serie_albaran->cierre)) {
        throw new Exception("El XML no tiene las secciones 'apertura' y 'cierre' dentro de 'serie_albaran'");
    }
    if (!isset($xml->familias_excluidas)) {
        // Si no existe el nodo de familias_excluidas, lo creamos para evitar errores posteriores.
        $xml->addChild('familias_excluidas');
    }

    // Validamos que los datos recibidos tengan la estructura esperada.
    if (!isset($datos['idProveedor']) || !isset($datos['proveedor'])) {
        throw new Exception("Los datos de proveedor deben incluir 'idProveedor' y 'proveedor'");
    }
    if (!isset($datos['reescribirAlbaran'])) {
        throw new Exception("Los datos deben incluir 'reescribirAlbaran'");
    }
    if (!isset($datos['serieApertura']) || !isset($datos['serieCierre'])) {
        throw new Exception("Los datos de serie_albaran deben incluir 'apertura' y 'cierre'");
    }
    if (!isset($datos['numProductos'])) {
        throw new Exception("Los datos deben incluir 'numProductos'");
    }
    if (!isset($datos['familiasExcluidas']) || !is_array($datos['familiasExcluidas'])) {
        throw new Exception("Los datos deben incluir 'familiasExcluidas' como un array");
    }

    // Si todo es correcto, procedemos a guardar la configuración.
    guardarConfiguracionXMLCierreStockAnual($xml, $datos);
}

function modosDeTraspaso()
{
    // @ Objetivo: cómo puede pasar el cierre los productos al año nuevo, con el nombre que se enseña.
    return array(
        'positivos' => 'Solo positivos',
        'estimado_escrito' => 'Positivos, con el estimado escrito',
        'estimados' => 'Positivos y estimados'
    );
}

function modoDeTraspaso($xml)
{
    // @ Objetivo: el modo de la configuración del cierre. Sin él, o con uno que no existe, solo los positivos.
    $modo = (string) $xml->ajustes_globales->modo_traspaso;
    return array_key_exists($modo, modosDeTraspaso()) ? $modo : 'positivos';
}

function guardarConfiguracionXMLCierreStockAnual($xml, $datos)
{
    // Comprobamos si el valor de proveedor ha cambiado, si es así actualizamos el XML.
    if ((string)$xml->ajustes_globales->proveedor['id'] !== (string)$datos['idProveedor']) {
        $xml->ajustes_globales->proveedor['id'] = $datos['idProveedor'];
    }
    if ((string)$xml->ajustes_globales->proveedor !== (string)$datos['proveedor']) {
        $xml->ajustes_globales->proveedor = $datos['proveedor'];
    }
    // Transformar el varlor bool rescribirAlbaran a true o false en el XML para evitar confusiones.
    $reescribirAlbaranValor = $datos['reescribirAlbaran'] ? 'true' : 'false';
    if ((string)$xml->ajustes_globales->reescribir_albaran !== $reescribirAlbaranValor) {
        $xml->ajustes_globales->reescribir_albaran = $reescribirAlbaranValor;
    }
    if ((string)$xml->ajustes_globales->serie_albaran->apertura !== (string)$datos['serieApertura']) {
        $xml->ajustes_globales->serie_albaran->apertura = $datos['serieApertura'];
    }
    if ((string)$xml->ajustes_globales->serie_albaran->cierre !== (string)$datos['serieCierre']) {
        $xml->ajustes_globales->serie_albaran->cierre = $datos['serieCierre'];
    }
    if ((string)$xml->ajustes_globales->num_productos !== (string)$datos['numProductos']) {
        $xml->ajustes_globales->num_productos = $datos['numProductos'];
    }
    if (isset($datos['modoTraspaso'])) {
        $modos = modosDeTraspaso();
        $xml->ajustes_globales->modo_traspaso = isset($modos[$datos['modoTraspaso']]) ? $datos['modoTraspaso'] : 'positivos';
    }
    // Para facilitar el proceso de familias excluidas hacemos unset y creamos el nodo de nuevo con los valores actualizados.
    unset($xml->familias_excluidas);
    $familiasExcluidas = $xml->addChild('familias_excluidas');
    foreach ($datos['familiasExcluidas'] as $familia) {
        $familiaNode = $familiasExcluidas->addChild('familia', $familia['nombre']);
        $familiaNode->addAttribute('id', $familia['id']);
    }
}

function validarDatosXML($xml, $seccion)
{
    // @ Objetivo:
    // Validar que los datos que puedan ser inconsistente del XML sigan vigentes y que no se hayan eliminado o modificado por error.
    // @ Retorno:
    // Un array con el resultado de la validación indicando si es correcto o no y un mensaje descriptivo en caso de que no sea correcto.
    $respuesta = ['error' => false, 'mensaje' => ''];
    switch ($seccion) {
        case 'cierre_stock_anual':
            // Validamos que el idProveedro exista en nuestra base de datos de proveedores.
            $proveedorId = (string)$xml->ajustes_globales->proveedor['id'];
            $proveedorNombre = (string)$xml->ajustes_globales->proveedor;
            $proveedorValido = validarProveedor($proveedorId, $proveedorNombre);
            if (!$proveedorValido) {
                $respuesta['error'] = true;
                $respuesta['mensaje'] .= "El proveedor con ID: {$proveedorId} y Nombre: {$proveedorNombre} no es válido. Por favor revise la configuración. \n";
            }
            // Validamos que las familias excluidas existan en nuestra base de datos de familias.
            $familiasExcluidas = [];
            foreach ($xml->familias_excluidas->familia as $familia) {
                $familiasExcluidas[] = [
                    'id' => (string)$familia['id'],
                    'nombre' => (string)$familia
                ];
            }
            foreach ($familiasExcluidas as $familia) {
                $familiaValida = validarFamilia($familia['id'], $familia['nombre']);
                if (!$familiaValida) {
                    $respuesta['error'] = true;
                    $respuesta['mensaje'] .= "La familia excluida con ID: {$familia['id']} y Nombre: {$familia['nombre']} no es válida. Por favor revise la configuración. \n";
                }
            }
            // Si todo es correcto, retornamos que la validación es exitosa.
            if (!isset($respuesta['error']) || $respuesta['error'] === false) {
                $respuesta['error'] = false;
                $respuesta['mensaje'] .= "La configuración XML es válida.";
            }
            return $respuesta;
        default:
            $respuesta['error'] = true;
            $respuesta['mensaje'] .= "Sección no reconocida para validación.";
            return $respuesta;
    }
}

function validarDatosFormulario($datos, $seccion)
{
    // @ Objetivo:
    // Validar que los datos recibidos del formulario sean correctos antes de generar el XML.
    // @ Retorno:
    // Un array con el resultado de la validación indicando si es correcto o no y un mensaje descriptivo en caso de que no sea correcto.
    $respuesta = ['error' => false, 'mensaje' => ''];
    switch ($seccion) {
        case 'cierre_stock_anual':
            // Validamos que el proveedor seleccionado sea válido. $datosi['idProveedor'] y $datos['proveedor'].
            $proveedorId = (string)$datos['idProveedor'];
            $proveedorNombre = (string)$datos['proveedor'];
            $proveedorValido = validarProveedor($proveedorId, $proveedorNombre);
            if (!$proveedorValido) {
                $respuesta['error'] = true;
                $respuesta['mensaje'] .= "El proveedor seleccionado con ID: {$proveedorId} y Nombre: {$proveedorNombre} no es válido. Por favor revise la selección. \n";
            }
            // Validamos que la familia seleccionada sea valida. $datos['idFamilia'] y $datos['familia'].
            $familiaId = (string)$datos['idFamilia'];
            $familiaNombre = (string)$datos['familia'];
            if ($familiaId == '' && $familiaNombre == '') {
                // Si no se ha seleccionado ninguna familia es un error no se puede continuar
                $respuesta['error'] = true;
                $respuesta['mensaje'] .= "No se ha seleccionado ninguna familia. Por favor seleccione una familia para continuar. \n";
            }
            if (!empty($familiaId) && !empty($familiaNombre)) {
                $familiaValida = validarFamilia($familiaId, $familiaNombre);
                if (!$familiaValida) {
                    $respuesta['error'] = true;
                    $respuesta['mensaje'] .= "La familia seleccionada con ID: {$familiaId} y Nombre: {$familiaNombre} no es válida. Por favor revise la selección. \n";
                }
            }
            // Si todo es correcto, retornamos que la validación es exitosa.
            if (!isset($respuesta['error']) || $respuesta['error'] === false) {
                $respuesta['error'] = false;
                $respuesta['mensaje'] .= "Los datos del formulario son válidos.";
            }
            return $respuesta;
        default:
            $respuesta['error'] = true;
            $respuesta['mensaje'] .= "Sección no reconocida para validación.";
            return $respuesta;
    }
}

function validarProveedor($idProveedor, $nombreProveedor)
{
    global $URLCom, $BDTpv;
    // Comprobar en la base de datos que el proveedor con ese ID existe y que su nombre coincide con el configurado en el XML.
    include_once $URLCom . '/clases/Proveedores.php';
    // Buscamos el proveedor por ID
    $Proveedores = new Proveedores($BDTpv);
    $proveedor = $Proveedores->buscarProveedorId($idProveedor);
    if (isset($proveedor['error']) || empty($proveedor)) {
        return false;
    }
    // Comprobamos que el nombre del proveedor coincide
    if ($proveedor['nombrecomercial'] !== $nombreProveedor) {
        return false;
    }
    return true;
}

function validarFamilia($idFamilia, $nombreFamilia)
{
    // Comprobar en la base de datos que la familia con ese ID existe y que su nombre coincide con el configurado en el XML.
    global $URLCom, $BDTpv;
    include_once $URLCom . '/modulos/mod_reorganizacion/clases/ClaseReorganizar.php';
    $CReorganizar = new ClaseReorganizar($BDTpv);
    $familia = $CReorganizar->buscarFamiliaId($idFamilia);
    if (isset($familia['error']) || empty($familia)) {
        return false;
    }
    // Comprobamos que el nombre de la familia coincide
    if ($familia['familiaNombre'] !== $nombreFamilia) {
        return false;
    }
    return true;
}


function normalizarProductos($idsProductos)
{
    $idsProductosUnicos = [];

    foreach ($idsProductos as $idsProducto) {
        if (!isset($idsProductosUnicos[$idsProducto['idArticulo']])) {
            $idsProductosUnicos[$idsProducto['idArticulo']] = $idsProducto;
        }
    }
    return array_values($idsProductosUnicos);
}

function registrarFalloComprobacionStock($accion, Throwable $error)
{
    // @ Objetivo
    // Dejar constancia recuperable de un fallo que no es un rechazo. Lo que se
    // muestra en pantalla es un texto fijo, porque el mensaje del motor nombra rutas
    // del servidor y consultas y quien opera no puede hacer nada con él; pero quien
    // mantiene el sistema sí, y sin esto un fallo no dejaría ningún rastro que seguir.
    //
    // Escribe donde el servidor ya escribe sus errores: el módulo no elige destino ni
    // abre un registro propio.
    // @ Parametros
    //      $accion -> string, cuál de las acciones del módulo falló.
    //      $error -> Throwable, tal cual se capturó.
    error_log(
        'mod_reorganizacion/' . $accion . ': ' . get_class($error) . ' — ' . $error->getMessage()
        . ' [' . $error->getFile() . ':' . $error->getLine() . ']'
    );
}

function htmlAvisoComprobacionStock($mensaje)
{
    // @ Objetivo
    // Dar una advertencia que no impide seguir, ya montada. Se distingue del aviso de
    // que algo no se pudo hacer porque lo que anuncia no es un fallo: el resultado que
    // acompaña es correcto y completo, y lo que se advierte es una consecuencia que
    // aparecerá más tarde si no se hace nada.
    // @ Parametros
    //      $mensaje -> string, la advertencia.
    // @ Devolvemos
    //      string, la advertencia montada.
    return '<div class="alert alert-warning">' . htmlspecialchars($mensaje) . '</div>';
}

function htmlAlertaComprobacionStock($mensaje)
{
    // @ Objetivo
    // Dar el aviso de que la comprobación no se pudo hacer, ya montado. Se compone
    // aquí y no en el navegador porque el motivo puede venir de un fichero que sube
    // el operador, y ahí tiene que escaparse antes de llegar a la pantalla.
    // @ Parametros
    //      $mensaje -> string, el motivo tal cual lo da quien no pudo continuar.
    // @ Devolvemos
    //      string, el aviso montado.
    return '<div class="alert alert-danger">' . htmlspecialchars($mensaje) . '</div>';
}

function htmlTablaComprobacionStock($composicion, $rama)
{
    // @ Objetivo
    // Dar la tabla de resultados de la comprobación a quien la pida. La plantilla
    // es la misma para los dos ejercicios y devuelve lo que monta; esta función
    // solo la localiza, para que las tareas no dependan de dónde esté ni de desde
    // qué directorio se las llame.
    // @ Parametros
    //      $composicion -> array, la salida de ClaseComprobacionStockEmision::componer().
    //      $rama -> string, 'vigente' o 'anterior'.
    // @ Devolvemos
    //      string, la tabla montada.
    return include __DIR__ . '/template/view_comprobacion_stock.php';
}

function segurosParaHojaConteo($composicion)
{
    // @ Objetivo: los productos seguros del resultado, para llevarlos a una hoja de conteo del año siguiente.
    // @ Parametros: $composicion -> (array) la del año anterior, de ClaseComprobacionStockEmision::componer().
    // @ Devolvemos: (array) 'cuantos', 'ids', separados por comas, y 'motivo', de dónde salen.
    $ids = array();
    foreach ($composicion['filas'] as $fila) {
        if ($fila['estado'] === 'seguro') {
            $ids[] = (int) $fila['idArticulo'];
        }
    }
    $cuantos = count($ids);
    $ano = (int) $composicion['contexto']['ano'];
    $motivo = 'Seguros de la comparación ' . $ano . '-' . ($ano + 1) . ' del '
        . date('d-m-Y', strtotime($composicion['contexto']['momento'])) . ': '
        . $cuantos . ($cuantos === 1 ? ' producto' : ' productos');
    return array('cuantos' => $cuantos, 'ids' => implode(',', $ids), 'motivo' => $motivo);
}

function htmlCambiosCierre($cambios, $resumen)
{
    // @ Objetivo: la lista de lo que cambia en el cierre, o que no cambia nada.
    global $CReorganizar;
    $html = $CReorganizar->montarAdvertencia('info', 'El cierre está al día: no hay nada que cambiar.', 'OK');
    if (count($cambios) > 0) {
        $html = include __DIR__ . '/template/view_cambiosCierre.php';
    }
    return $html;
}

function htmlCierreAlDia($aplicados, $fichero)
{
    // @ Objetivo: lo que se ha hecho, con el fichero de los cambios.
    global $CReorganizar;
    $html = $CReorganizar->montarAdvertencia('success', 'Cierre al día. Productos cambiados: ' . $aplicados . '.', 'OK');
    if ($fichero !== null) {
        $html .= '<p>Si el año nuevo ya está abierto, descarga los cambios para llevarlos allí:</p>' . htmlDescargaCambiosCierre($fichero);
    }
    return $html;
}

function htmlDescargaCambiosCierre($fichero)
{
    // @ Objetivo: el botón que descarga un fichero de cambios.
    return '<form action="./tareas.php" method="post" target="_blank">'
        . '<input type="hidden" name="pulsado" value="descargarCambiosCierre">'
        . '<input type="hidden" name="fichero" value="' . htmlspecialchars($fichero, ENT_QUOTES) . '">'
        . '<button type="submit" class="btn btn-default btn-sm"><i class="glyphicon glyphicon-download-alt"></i> ' . htmlspecialchars($fichero, ENT_QUOTES) . '</button></form>';
}

function generarAlbaranesConLimite(array $productos, string $identificador, int $limite, int $idProveedor, string $serieAlbaranCierre)
{
    global $CReorganizar;
    $total = count($productos);
    if ($total > 0 && $CReorganizar->yaEstaCerrada($identificador)) {
        // No se repite un número: lo que falta entra al poner al día el cierre
        $total = 0;
    }
    if ($total > $limite) {
        $partes = ceil($total / $limite);

        // Calcular tamaño aproximado de cada parte para distribuir los productos de manera uniforme
        $tamanoBase = floor($total / $partes);
        $resto = $total % $partes;

        $offset = 0;
        for ($i = 0; $i < $partes; $i++) {
            // Distribuimos el resto 1 a 1 en los primeros albaranes
            $tamanoActual = $tamanoBase + ($i < $resto ? 1 : 0);
            $productosParte = array_slice($productos, $offset, $tamanoActual);
            $idParte = $identificador . '-P' . ($i + 1);
            generarCierreAlbaran($productosParte, $idParte, $idProveedor, $serieAlbaranCierre);
            $offset += $tamanoActual;
        }
    } elseif ($total > 0) {
        generarCierreAlbaran($productos, $identificador, $idProveedor, $serieAlbaranCierre);
    }
}


function respuestasSinMovimientos($datos)
{
    // @ Objetivo:
    // Leer lo que se respondió en la pantalla de los que no tienen movimientos; lo que falta, sin tocar nada.
    // @ Parametros:
    // $datos -> (array) Los de la petición.
    // @ Devolvemos:
    // (array) tipo, sinIndicativo, conIndicativo, conMovimientos, indicativo y nuevoIndicativo.
    $respuestas = array(
        'tipo' => 'productos',
        'sinIndicativo' => 'nada',
        'conIndicativo' => 'nada',
        'conMovimientos' => 'dejar',
        'indicativo' => '',
        'nuevoIndicativo' => '',
    );
    foreach ($respuestas as $campo => $valor) {
        if (isset($datos[$campo]) && is_string($datos[$campo])) {
            $respuestas[$campo] = trim($datos[$campo]);
        }
    }

    return $respuestas;
}

function empezarBusquedaSinMovimientos($respuestas, $filas)
{
    // @ Objetivo:
    // Guardar en la sesión una búsqueda nueva: lo respondido, lo que se enseña que se hará a cada uno y los que
    // salen marcados. Sustituye a la que hubiera.
    // @ Parametros:
    // $filas -> (array) Las de ClaseSinMovimientos::buscar().
    // @ Devolvemos:
    // (string) El número de la búsqueda.
    $ofrecidos = array();
    $marcados = array();
    foreach ($filas as $fila) {
        if ($fila['accion'] !== 'nada') {
            $ofrecidos[$fila['id']] = array('accion' => $fila['accion'], 'nombre' => $fila['nombre']);
        }
        if ($fila['marcado']) {
            $marcados[$fila['id']] = true;
        }
    }
    $_SESSION['sinMovimientos'] = array(
        'busqueda' => uniqid(),
        'respuestas' => $respuestas,
        'ofrecidos' => $ofrecidos,
        'marcados' => $marcados,
    );

    return $_SESSION['sinMovimientos']['busqueda'];
}

function marcarSinMovimientos($busqueda, $ids, $marcar)
{
    // @ Objetivo:
    // Marcar o desmarcar unos cuantos de la búsqueda que está en la sesión.
    // @ Parametros:
    // $busqueda -> (string) El número de la búsqueda de la pantalla.
    // $ids -> (array) Sus números; los que la búsqueda no ofreció no se marcan.
    // $marcar -> (bool) Marcar o desmarcar.
    // @ Devolvemos:
    // (array) 'ok' y 'Nitems', cuántos quedan marcados, o 'motivo'.
    if (isset($_SESSION['sinMovimientos']) && $_SESSION['sinMovimientos']['busqueda'] === $busqueda) {
        foreach ($ids as $id) {
            unset($_SESSION['sinMovimientos']['marcados'][intval($id)]);
            if ($marcar && isset($_SESSION['sinMovimientos']['ofrecidos'][intval($id)])) {
                $_SESSION['sinMovimientos']['marcados'][intval($id)] = true;
            }
        }
        $respuesta = array('ok' => true, 'Nitems' => count($_SESSION['sinMovimientos']['marcados']));
    } else {
        $respuesta = array('ok' => false, 'motivo' => 'Esta lista ya no vale: vuelve a buscar.');
    }

    return $respuesta;
}

function htmlRecetasQueAlcanzan($opciones)
{
    // @ Objetivo:
    // Los botones para elegir, al aplicar una relación, de qué receta salió un producto que pueden dar varias.
    // @ Parametros:
    // $opciones -> (array) Por receta, numRelacion, nombre, cantidad (como se teclea) y unidad.
    // @ Devolvemos:
    // (string) El html, un botón por receta.
    $html = '';
    foreach ($opciones as $opcion) {
        $html .= '<button type="button" class="btn btn-default btn-xs elegirReceta" data-num="' . intval($opcion['numRelacion']) . '" data-cantidad="'
            . htmlspecialchars($opcion['cantidad']) . '">' . htmlspecialchars($opcion['cantidad'] . ' ' . $opcion['unidad'] . ' en «' . $opcion['nombre'] . '»') . '</button> ';
    }

    return $html;
}

function peticionDeAjuste($post, $entradasAnteriores)
{
    // @ Objetivo:
    // La petición para ajustar el despiece de una entrada, con lo que se eligió en la pantalla para calcular el periodo.
    // @ Parametros:
    // $post -> (array) Lo recibido.
    // $entradasAnteriores -> (int) Las de la configuración.
    // @ Devolvemos:
    // (array) La petición de RelacionesAplicacion::ajusteDeLaEntrada().
    $peticion = array('precios' => array(), 'ajustePeso' => '', 'ajusteValor' => '', 'cantidad' => '', 'hermanas' => array(), 'porEntradas' => '',
        'cantidades' => '', 'entradasAnteriores' => $entradasAnteriores);
    foreach (array('idProveedor', 'numRelacion', 'tipoPeriodo', 'periodo', 'version', 'idProveedorTraspaso', 'entrada') as $campo) {
        $peticion[$campo] = '';
        if (isset($post[$campo])) {
            $peticion[$campo] = (string) $post[$campo];
        }
    }

    return $peticion;
}

function htmlAjusteDeLaFila($fila, $puedePreparar)
{
    // @ Objetivo:
    // Lo que lleva al final la fila de una entrada: el botón de ajustar su despiece, o por qué no se puede; y si está
    // sin guardar en compras, el enlace para abrirlo en otra pestaña.
    // @ Parametros:
    // $fila -> (array) La de RelacionesAplicacion, con numero, ajustable, motivo y documentos.
    // $puedePreparar -> (bool) Si el usuario tiene el permiso: sin él no hay botón.
    // @ Devolvemos:
    // (string) El html; vacío si no hay nada que ajustar.
    $html = htmlspecialchars($fila['motivo']);
    if ($fila['ajustable'] && $puedePreparar) {
        $html = '<button type="button" class="btn btn-default btn-xs" onclick="verAjusteAplicacion(' . intval($fila['numero']) . ')">Ajustar</button>';
    }
    foreach ($fila['documentos'] as $documento) {
        if ($documento['idTemporal'] > 0) {
            $html .= ' <a href="../mod_compras/albaran.php?tActual=' . intval($documento['idTemporal']) . '" target="_blank">Abrir en compras</a>';
        }
    }

    return $html;
}

function htmlAjusteDeLaEntrada($ajuste)
{
    // @ Objetivo:
    // La ventana con lo que cambiaría en el albarán del despiece de una entrada.
    // @ Parametros:
    // $ajuste -> (array) Los datos de RelacionesAplicacion::ajusteDeLaEntrada().
    // @ Devolvemos:
    // (string) El html.
    $fila = $ajuste['fila'];
    $cual = 'sin guardar';
    if ($ajuste['documento']['numero'] > 0) {
        $cual = $ajuste['documento']['numero'];
    }
    $enNegativo = array();
    $filas = '';
    foreach ($ajuste['lineas'] as $linea) {
        $clase = '';
        if ($linea['quedaria'] < -0.01) {
            $clase = ' class="text-danger"';
            $enNegativo[$linea['idArticulo']] = $linea['articulo'];
        }
        $filas .= '<tr><td>' . htmlspecialchars($linea['articulo']) . '</td>';
        foreach (array('tiene', 'tendria') as $campo) {
            $filas .= '<td>' . cantidadDelAjuste($linea[$campo], $linea['unidad']) . '</td>';
        }
        $filas .= '<td' . $clase . '>' . cantidadDelAjuste($linea['quedaria'], $linea['unidad']) . '</td></tr>';
    }
    $html = '<p>Albarán ' . $cual . ', de la entrada ' . intval($fila['numero']) . ' del ' . date('d-m-Y', strtotime($fila['fecha'])) . ': se despiezaron '
        . cantidadDelAjuste($fila['despiezado'], $fila['unidad']) . ' y le tocan ' . cantidadDelAjuste($fila['toca'], $fila['unidad']) . '.</p>';
    if (count($enNegativo) > 0) {
        $html .= '<div class="alert alert-warning">Quedaría en negativo: ' . htmlspecialchars(implode(', ', $enNegativo)) . '.</div>';
    }
    $html .= '<table class="table table-bordered table-hover"><thead><tr><th>Producto</th><th>Tiene</th><th>Tendría</th><th>Quedaría en el periodo</th></tr></thead>'
        . '<tbody>' . $filas . '</tbody></table>';
    $html .= '<p class="help-block">Queda abierto en compras, y se abre desde su fila. Hasta que lo guardes allí, no cambia nada.</p>';
    $html .= '<button type="button" class="btn btn-primary" onclick="ajustarDespieceAplicacion(' . intval($fila['numero']) . ', \'' . $ajuste['huella'] . '\')">Ajustar</button>';

    return $html;
}

function cantidadDelAjuste($cantidad, $unidad)
{
    // @ Objetivo:
    // Una cantidad como se enseña en la ventana del ajuste.
    return str_replace('.', ',', (string) round($cantidad, 3)) . ' ' . $unidad;
}

function entradasAnterioresDeAplicar($raizXml)
{
    // @ Objetivo:
    // De cuántas entradas anteriores se resta una venta al aplicar una relación, según la configuración.
    // @ Parametros:
    // $raizXml -> (SimpleXMLElement) La raíz de parametros.xml.
    // @ Devolvemos:
    // (int) De 1 a 12; 3 si falta o no vale.
    $escrito = (string) $raizXml->configuracion->aplicar_relacion->entradas_anteriores;
    $anteriores = 3;
    if (ctype_digit($escrito) && (int) $escrito >= 1 && (int) $escrito <= 12) {
        $anteriores = (int) $escrito;
    }

    return $anteriores;
}

function guardarEntradasAnterioresDeAplicar($raizXml, $datos)
{
    // @ Objetivo:
    // Poner en la configuración de cuántas entradas anteriores se resta una venta. No escribe el fichero.
    // @ Parametros:
    // $raizXml -> (SimpleXMLElement) La raíz de parametros.xml, que puede ser una copia sin esa sección.
    // $datos -> (array) entradasAnteriores, como se escribió.
    // @ Devolvemos:
    // (array) ok y, si no vale, motivo.
    $escrito = '';
    if (isset($datos['entradasAnteriores'])) {
        $escrito = trim((string) $datos['entradasAnteriores']);
    }
    $respuesta = array('ok' => false, 'motivo' => 'Escribe un número entero de 1 a 12.');
    if (ctype_digit($escrito) && (int) $escrito >= 1 && (int) $escrito <= 12) {
        if (!isset($raizXml->configuracion->aplicar_relacion)) {
            $raizXml->configuracion->addChild('aplicar_relacion');
        }
        $raizXml->configuracion->aplicar_relacion->entradas_anteriores = $escrito;
        $respuesta = array('ok' => true);
    }

    return $respuesta;
}
