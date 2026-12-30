<?php
/*
 * @version     0.1
 * @copyright   Copyright (C) 2017 TpvOlalla de Soluciones Vigo.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @author      Ricardo Carpintero ,
 * @Descripcion	Funciones en php para modulo TPV
 * */
include_once './../../inicial.php';
require_once __DIR__ . '/../../clases/DB.php';

function BuscarProductos($idcaja, $campoAbuscar, $busqueda, $BDTpv, $idCliente)
{
	// @ Objetivo:
	// 	Es buscar por Referencia / Codbarras / Descripcion nombre.
	// @ Parametros:
	//		campoAbuscar-> indicamos que campo estamos buscando.
	//		busqueda -- string a buscar, puede contener varias palabras
	//		BDTpv-> conexion a la base datos.
	//		vuelta = 1, para buscar algo identico, si viene con 2 busca con %like% segunda llamada
	$resultado = array();
	$palabras = array();
	$products = array();
	$busqueda = trim($busqueda);
	$palabras = explode(' ', $busqueda); // array de varias palabras, si las hay..
	$resultado['palabras'] = $palabras;
	// El campo de búsqueda es un identificador (columna): se restringe a la
	// lista de columnas permitidas para evitar SQLi.
	$columnasPermitidas = array('a.idArticulo', 'at.crefTienda', 'ac.codBarras', 'a.articulo_name');
	if (!in_array($campoAbuscar, $columnasPermitidas, true)) {
		$resultado['Estado'] = 'CampoNoValido';
		return $resultado;
	}
	$condLike = array();
	$paramsLike = array();
	$condIdentico = array();
	$paramsIdentico = array();
	foreach ($palabras as $palabra) {
		$condLike[] = $campoAbuscar . ' LIKE ?';
		$paramsLike[] = '%' . $palabra . '%';
		$condIdentico[] = $campoAbuscar . ' = ?';
		$paramsIdentico[] = $palabra;
	}
	//si vuelta es distinto de 1 es que entra por 2da vez busca %likes%
	$busquedas = array();
	if ($palabra !== '') {
		if ($idcaja == "cajaBusqueda") {
			$busquedas[] = array('where' => implode(' and ', $condLike), 'params' => $paramsLike);
		} else {
			$busquedas[] = array('where' => implode(' and ', $condIdentico), 'params' => $paramsIdentico);
			$busquedas[] = array('where' => implode(' and ', $condLike), 'params' => $paramsLike);
		}
	}
	$dbl = new DB($BDTpv);
	$i = 0;
	foreach ($busquedas as $buscar) {
		$sql = 'SELECT a.`idArticulo`, a.`articulo_name`, a.estado, a.tipo, a.beneficio,
			ac.`codBarras`, ap.pvpCiva, ap.pvpSiva, acli.pvpCiva as pvpCivaCLI, acli.pvpSiva as pvpSivaCLI, at.crefTienda, a.`iva`
			 FROM `articulos` AS a LEFT JOIN `articulosCodigoBarras` AS ac ON a.idArticulo = ac.idArticulo
			 LEFT JOIN `articulosPrecios` AS ap ON a.idArticulo = ap.idArticulo AND ap.idTienda = 1
			 LEFT JOIN `articulosTiendas` AS at ON a.idArticulo = at.idArticulo AND at.idTienda = 1
			 LEFT JOIN `articulosClientes` AS acli ON a.idArticulo = acli.idArticulo AND acli.idClientes=? WHERE ' . $buscar['where'] . ' GROUP BY a.idArticulo LIMIT 0, 30 ';
		$resultado['sql'] = $sql;
		$res = $dbl->pquery($sql, array_merge(array($idCliente), $buscar['params']));
		$resultado['Nitems'] = 0;
		if (isset($res->num_rows)) {;
			$resultado['Nitems'] = $res->num_rows;
		}
		//si es la 1ª vez que buscamos, y hay muchos resultados, estado correcto y salimos del foreach.
		if ($i === 0) {
			if ($resultado['Nitems'] > 0) {
				$resultado['Estado'] = 'Correcto';
				break;
			}
		}
		//compruebo error en consulta
		if (mysqli_error($BDTpv)) {
			$resultado['consulta'] = $sql;
			$resultado['error'] = $BDTpv->error_list;
			error_log('Error en modulo_ventas/funciones.php -> buscarProductos consulta' . $sql);
			error_log('Busqueda:' . $buscar);
			error_log('Error en modulo_ventas/funciones.php -> buscarProductos error:' . json_encode($res));
			return $resultado;
		}
		$i++;
	}
	//si hay muchos resultados y si es mas de 1, mostrara un listado
	if ($resultado['Nitems'] > 0) {
		if ($res->num_rows > 1) {
			$resultado['Estado'] = 'Listado';
		}
	} else {
		$resultado['Estado'] = 'Noexiste';
	}

	//si hay muchos resultados, recogera los datos para mostrarlos
	if ($resultado['Nitems'] > 0) {
		//fetch_assoc es un boleano..
		while ($fila = $res->fetch_assoc()) {
			$products[] = $fila;
		}
	}
	$resultado['datos'] = $products;
	return $resultado;
}


function cancelarAlbaran($idTemporal, $BDTpv)
{
	$Calbcli = new AlbaranesVentas($BDTpv);
	$Cped = new PedidosVentas($BDTpv);
	$error = array();
	if ($idTemporal > 0) {
		$datosAlbaran = $Calbcli->buscarDatosTemporal($idTemporal);
		if (isset($datosAlbaran['error'])) {
			$error = array(
				'tipo' => 'Danger!',
				'dato' => $datosAlbaran['consulta'],
				'class' => 'alert alert-danger',
				'mensaje' => 'Error de SQL '
			);
		} else {
			if (isset($datosAlbaran['Pedidos'])) {
				$pedidos = json_decode($datosAlbaran['Pedidos'], true);
				foreach ($pedidos as $pedido) {
					$mod = $Cped->ModificarEstadoPedido($pedido['id'], "Guardado");
					if (isset($mod['error'])) {
						$error = array(
							'tipo' => 'Danger!',
							'dato' => $mod['consulta'],
							'class' => 'alert alert-danger',
							'mensaje' => 'Error de SQL '
						);
						break;
					}
				}
			}
			$idAlbaran = 0;
			$eliminarTemporal = $Calbcli->EliminarRegistroTemporal($idTemporal, $idAlbaran);
			if (isset($eliminarTemporal['error'])) {
				$error = array(
					'tipo' => 'Danger!',
					'dato' => $eliminarTemporal['consulta'],
					'class' => 'alert alert-danger',
					'mensaje' => 'Error de SQL '
				);
			}
		}
	} else {
		$error = array(
			'tipo' => 'Info!',
			'dato' => '',
			'class' => 'alert alert-info',
			'mensaje' => 'Sólo se pueden cancelar las facturas Temporales'
		);
	}
	return $error;
}

function cancelarFactura($idTemporal, $BDTpv)
{
	$Calbcli = new AlbaranesVentas($BDTpv);
	$Cfaccli = new FacturasVentas($BDTpv);
	$error  = array();
	if ($idTemporal > 0) {
		$datosFactura = $Cfaccli->buscarDatosTemporal($idTemporal);
		if (isset($datosFactura['error'])) {
			$error = array(
				'tipo' => 'Danger!',
				'dato' => $datosFactura['consulta'],
				'class' => 'alert alert-danger',
				'mensaje' => 'Error de SQL '
			);
		} else {
			$albaranes = json_decode($datosFactura['Albaranes'], true);
			foreach ($albaranes as $albaran) {
				$mod = $Calbcli->ModificarEstadoAlbaran($albaran['NumAdjunto'], "Guardado");
				if (isset($mod['error'])) {
					$error = array(
						'tipo' => 'Danger!',
						'dato' => $mod['consulta'],
						'class' => 'alert alert-danger',
						'mensaje' => 'Error de SQL '
					);
					break;
				}
			}
			$idFactura = 0;
			$eliminarTemporal = $Cfaccli->EliminarRegistroTemporal($idTemporal, $idFactura);
			if (isset($eliminarTemporal['error'])) {
				$error = array(
					'tipo' => 'Danger!',
					'dato'      => $eliminarTemporal['consulta'],
					'class'     => 'alert alert-danger',
					'mensaje'   => 'Error de SQL '
				);
			}
		}
	} else {
		$error = array(
			'tipo' => 'Info!',
			'dato'      => '',
			'class'     => 'alert alert-info',
			'mensaje'   => 'Sólo se pueden cancelar las facturas Temporales'
		);
	}
	return $error;
}

function cancelarPedido($idTemporal, $BDTpv)
{
	$Cped = new PedidosVentas($BDTpv);
	$error = array();
	if ($idTemporal > 0) {
		$idPedido = 0;
		$eliminarTemporal = $Cped->EliminarRegistroTemporal($idTemporal, $idPedido);
		if (isset($eliminarTemporal['error'])) {
			$error = array(
				'tipo' => 'Danger!',
				'dato' => $eliminarTemporal['consulta'],
				'class' => 'alert alert-danger',
				'mensaje' => 'Error de SQL '
			);
		}
	} else {
		$error = array(
			'tipo' => 'Info!',
			'dato'      => '',
			'class'     => 'alert alert-info',
			'mensaje'   => 'Sólo se pueden cancelar las facturas Temporales'
		);
	}
	return $error;
}

function fechaVencimiento($fecha, $dias)
{
	// @Objetivo
	// Añadirle a fecha los dias que le indicamos.
	// $Respuesta fecha o fecha actual.
	$nuevafecha = date('Y-m-d');
	if ($fecha > 0) {
		$string     = " +" . $dias . " day ";
		$fecha      = date($fecha);
		$nuevafecha = strtotime($fecha . $string);
		$nuevafecha = date('Y-m-d', $nuevafecha);
	}
	return $nuevafecha;
}


function htmlClientes($busqueda, $dedonde, $idcaja, $clientes)
{
	// @ Objetivo:
	// Montar el hmtl para mostrar con los clientes si los hubiera.
	// @ parametros:
	// 		$busqueda -> El valor a buscar,aunque puede venir vacio..
	//		$dedonde  -> Nos indica de donde viene. (tpv,cerrados,cobrados)
	$resultado = array();
	$n_dedonde = 0;
	$resultado['encontrados'] = count($clientes);
	$resultado['html'] = '<label>Busqueda Cliente en ' . $dedonde . '</label>';
	$resultado['html'] .= '<input id="cajaBusquedacliente" name="valorCliente" placeholder="Buscar"' .
		'size="13" data-obj="cajaBusquedacliente" value="' . $busqueda . '" onkeydown="controlEventos(event)" type="text">';

	if (count($clientes) > 10) {
		$resultado['html'] .= '<span> Se muestra 12 clientes de ' . count($clientes) . '</span>';
	}
	$resultado['html'] .= '<table class="table table-striped"><thead>';
	$resultado['html'] .= ' <th></th>'; //cabecera blanca para boton agregar
	$resultado['html'] .= ' <th>Nombre</th>';
	$resultado['html'] .= ' <th>Razon social</th>';
	$resultado['html'] .= ' <th>NIF</th>';
	$resultado['html'] .= '</thead><tbody>';
	if (count($clientes) > 0) {
		$contador_inactivo = 0;
		foreach ($clientes as $key => $cliente) {
			$clase_inactiva = '';
			if ($cliente['estado'] !== 'Activo') {
				$clase_inactiva = ' danger';
				$contador_inactivo++;
			}
			$razonsocial_nombre = $cliente['Nombre'] . ' - ' . $cliente['razonsocial'];
			$datos = 	"'" . $cliente['idClientes'] . "','" . addslashes(htmlentities($razonsocial_nombre, ENT_COMPAT)) . "'";
			$resultado['html'] .= '<tr id="Fila_' . $key . '" '
				. 'class="FilaModal' . $clase_inactiva . '" '
				. 'onclick="buscarClientes(' . "'" . $dedonde . "','id_cliente'," . $cliente['idClientes'] . ');">';

			$resultado['html'] .= '<td id="C' . $key . '_Lin" >';
			$resultado['html'] .= '<input id="N_' . $key . '" name="filacliente" data-obj="idN"'
				. 'onkeydown="controlEventos(event)" type="image" value=' . $cliente['idClientes'] . ' alt="">';
			$resultado['html'] .= '<span  class="glyphicon glyphicon-plus-sign agregar"></span></td>';
			$resultado['html'] .= '<td>' . htmlspecialchars($cliente['Nombre'], ENT_QUOTES) . '</td>';
			$resultado['html'] .= '<td>' . htmlentities($cliente['razonsocial'], ENT_QUOTES) . '</td>';
			$resultado['html'] .= '<td>' . $cliente['nif'] . '</td>';
			$resultado['html'] .= '</tr>';
			if ($key === 11) {
				break;
			}
		}
		if ($contador_inactivo > 0) {
			$resultado['html'] .=	' <div class="alert alert-danger">'
				. 'Recuerda que los clientes INACTIVOS están Rojo, no se puede añadir</div> ';
		}
	}
	$resultado['html'] .= '</tbody></table>';
	// Ahora generamos objetos de filas.
	// Objetos queremos controlar.
	return $resultado;
}

function htmlLineaAdjunto($adjunto, $dedonde, $accion = 'ver')
{
	// @ Objectivo
	// Añadir una linea adjunto, si viene $accion de editar, muestro bottones retornar o eliminar fila.
	$html = "";
	$btnELiminar_Retornar = '';
	$classtr = '';
	if ($accion !== 'ver') {
		if ($adjunto['estado'] == "Activo") {
			$funcOnclick = ' eliminarAdjunto(' . $adjunto['NumAdjunto'] . ' , ' . "'" . $dedonde . "'" . ' , ' . $adjunto['nfila'] . ');';
			$btnELiminar_Retornar = '<td class="eliminar"><a onclick="' . $funcOnclick . '"><span class="glyphicon glyphicon-trash"></span></a></td>';
		} else {
			$classtr = ' class="tachado" ';
			$funcOnclick = ' retornarAdjunto(' . $adjunto['NumAdjunto'] . ', ' . "'" . $dedonde . "'" . ', ' . $adjunto['nfila'] . ');';
			$btnELiminar_Retornar = '<td class="eliminar"><a onclick="' . $funcOnclick . '"><span class="glyphicon glyphicon-export"></span></a></td>';
		}
	}
	$html .= '<tr id="lineaP' . ($adjunto['nfila']) . '" ' . $classtr . '>';
	$html .= '<td>' . $adjunto['NumAdjunto'] . '</td>';
	$html .= '<td>' . $adjunto['fecha'] . '</td>';
	$html .= '<td>' . $adjunto['total'] . '</td>';
	$html .= $btnELiminar_Retornar;
	$html .= '</tr>';
	return $html;
}

function htmlLineaProductos($producto, $dedonde, $accion = 'ver')
{
	// @ Objetivo
	// Montar la tr (linea) de producto.
	// @ Parametros
	// $producto -> Array de producto, con estadoLinea, aparte del estado del producto.
	// $dedonde  -> string que indica si es pedido, albaran o factura.
	// $accion   -> indica si permitimos interactuar con linea, ver : no permite ,editar : permite cambiarlo.
	// @ Resultado
	// Enviar array resultado con $html.
	$respuesta = array();
	// Valores calculados
	// Una línea que quedó sin cantidad se enseña con 0
	$unidades = floatval($producto['nunidades']);
	$importe = $producto['pvpSiva'] * $unidades;
	$importe = number_format(round($importe, 8), 2);
	$cant = number_format($unidades, 2, '.', '');
	$btnELiminar_Retornar = '';
	$estadoInput = 'disabled';
	$classtr = ' ';
	// ---  Obtenemos el numero del adjunto del producto para montar --- //
	$numAdjunto    = "";
	$td_numAdjunto = '';
	if ($dedonde == "albaran") {
		if (isset($producto['NumpedCli'])) {
			if ($producto['NumpedCli'] > 0) {
				$numAdjunto = $producto['NumpedCli'];
			}
		} else if (isset($producto['Numpedcli'])) {
			$numAdjunto = $producto['Numpedcli'];
		}
		$td_numAdjunto = '<td>' . $numAdjunto . '</td>';
	}
	if ($dedonde == "factura") {
		if (isset($producto['Numalbcli'])) {
			if ($producto['Numalbcli'] > 0) {
				$numAdjunto = $producto['Numalbcli'];
			}
		} else {
			if (isset($producto['NumalbCli'])) {
				$numAdjunto = $producto['NumalbCli'];
			}
		}
		$td_numAdjunto = '<td>' . $numAdjunto . '</td>';
	}
	// --   Creamos btnEliminar_Retornar y estadoInput para los input     --//
	// Si la accion es distinto 'ver' y si numAdjunto existe  y dedonde es distinto Albaran bloqueamos input y no mostramos btn -- //
	if ($accion !== 'ver') {
		$Control_btn_input = 'OK'; // Control de btnEliminar_Retornar y disabled input
		if (strval($numAdjunto) > 0) {
			if ($dedonde !== "albaran") {
				$Control_btn_input = 'KO'; // No permitimos editar input y no mostramos btnEliminar_Retornar
			}
		}
		if ($Control_btn_input == 'OK') {
			if ($producto['estadoLinea'] !== 'Activo') {
				$classtr = ' class="tachado" ';
				$funcOnclick = ' retornarFila(' . $producto['nfila'] . ', ' . "'" . $dedonde . "'" . ');';
				$btnELiminar_Retornar = '<td class="eliminar"><a onclick="' . $funcOnclick . '"><span class="glyphicon glyphicon-export"></span></a></td>';
			} else {
				$funcOnclick = ' eliminarFila(' . $producto['nfila'] . ' , ' . "'" . $dedonde . "'" . ');';
				$btnELiminar_Retornar = '<td class="eliminar"><a onclick="' . $funcOnclick . '"><span class="glyphicon glyphicon-trash"></span></a></td>';
				$estadoInput = '';
			}
		}
	}
	$codBarras = "";
	if (isset($producto['ccodbar'])) {
		$codBarras = $producto['ccodbar'];
	}
	$html = '';
	$html .= '<tr id="Row' . ($producto['nfila']) . '" ' . $classtr . '>';

	$html .= '<td class="linea">' . $producto['nfila'] . '</td>';
	$html .= $td_numAdjunto;
	$html .= '<td class="idArticulo">' . $producto['idArticulo'] . '</td>';
	$html .= '<td class="referencia">' . $producto['cref'] . '</td>';
	$html .= '<td class="codbarras">' . $codBarras . '</td>';
	if ($dedonde == "pedido") {
		// En el pedido la descripción se puede cambiar, como en el pedido de proveedor
		$html .= '<td><input id="Descripcion_Fila_' . $producto['nfila'] . '" type="text" data-obj="Descripcion_Fila" name="descripcion" value="' . htmlspecialchars((string) $producto['cdetalle'], ENT_QUOTES) . '" size="40" ' . $estadoInput . ' onkeydown="controlEventos(event)" onBlur="controlEventos(event)"></td>';
	} else {
		$html .= '<td class="detalle">' . $producto['cdetalle'] . '</td>';
	}
	$html .= '<td><input class="unidad" id="Unidad_Fila_' . $producto['nfila'] . '" type="text" data-obj="Unidad_Fila" pattern="[-+]?[0-9]*[.]?[0-9]+" name="unidad" placeholder="unidad" size="3"  value="' . $cant . '"  ' . $estadoInput . ' onkeydown="controlEventos(event)" onBlur="controlEventos(event)"></td>';
	//$html .='<td class="pvp">'.$producto['precioCiva'].'</td>';
	$html .= '<td><input class="pvp" id="precioCiva_Fila_' . $producto['nfila'] . '" type="text" data-obj="precioCiva_Fila" pattern="[-+]?[0-9]*[.]?[0-9]+" name="precioCiva" placeholder="Precio CON Iva" size="5"  value="' . $producto['precioCiva'] . '"  ' . $estadoInput . ' onkeydown="controlEventos(event)" onBlur="controlEventos(event)"></td>';
	$html .= '<td id="pvpSiva_' . $producto['nfila'] . '">' . $producto['pvpSiva'] . '</td>';
	$html .= '<td class="tipoiva">' . $producto['iva'] . '%</td>';
	$html .= '<td id="N' . $producto['nfila'] . '_Importe" class="importe" >' . $importe . '</td>';
	$html .= $btnELiminar_Retornar;
	$html .= '</tr>';

	$respuesta['html'] = $html;
	return $respuesta['html'];
}

function htmlOptions($opciones, $opcionSeleccionada = 0)
{
	$html = '';
	foreach ($opciones as $f) {
		$select = '';
		if ($f['id'] == $opcionSeleccionada) {
			$select = ' selected="selected"';
		}
		$html .= '<option value= "' . $f['id'] . '"' . $select . '>' . $f['descripcion'] . '</option>';
	}
	return $html;
}

function htmlListadoProductos($productos, $id_input, $campoAbuscar, $busqueda, $dedonde, $BDTpv, $idCliente)
{
	// @ Objetivo
	// Obtener listado de produtos despues de busqueda.
	$resultado = array();

	$resultado['encontrados'] = count($productos);
	$resultado['html'] = "<script type='text/javascript'>
					// Ahora debemos añadir parametro campo a objeto de cajaBusquedaProductos" .
		"cajaBusquedaproductos.parametros.campo.__defineSetter__ =" . "'" . $campoAbuscar . "';
						idN.parametros.campo.__defineSetter__ =" . "'" . $campoAbuscar . "';
						</script>";
	$resultado['html'] .= '<label>Busqueda por ' . $id_input . '</label>';
	// Utilizo el metodo onkeydown ya que encuentro que onKeyup no funciona en igual con todas las teclas.

	$resultado['html'] .= '<input id="cajaBusqueda" name="' . $id_input . '" placeholder="Buscar" data-obj="cajaBusquedaproductos" size="13" value="'
		. $busqueda . '" onkeydown="controlEventos(event)" type="text">';
	if (count($productos) > 15) {
		$resultado['html'] .= '<span>15 productos de ' . count($productos) . '</span>';
	}
	if ($resultado['encontrados'] === 0) {
		// Hay que tener en cuenta tambien si la caja tiene datos ya que sino no es lo mismo.
		if (strlen($busqueda) === 0) {
			// Si no encontro resultados, entonces debemos porne una alert y incluso sonorá era guay...
			$resultado['html'] .= '<div class="alert alert-info">';
			$resultado['html'] .= ' <strong>Buscar!</strong> Pon las palabras para buscar productos que consideres.</div>';
		} else {
			// Si no encontro resultados, entonces debemos porne una alert y incluso sonorá era guay...
			$resultado['html'] .= '<div class="alert alert-warning">';
			$resultado['html'] .= ' <strong>Error!</strong> No se encontrado nada con esa busqueda.</div>';
		}
	} else {

		$resultado['html'] .= '<table class="table table-striped"><thead>';
		$resultado['html'] .= ' <th></th>';
		$resultado['html'] .= '</thead><tbody>';
		$contad = 0;
		foreach ($productos as $producto) {
			// Ahora comprobamos si tiene precio en tarifa.
			if ($producto['pvpCivaCLI'] !== null) {
				$pvpCiva = number_format($producto['pvpCivaCLI'], 2, '.', '');
				$pvptachado = '<strike>' . number_format($producto['pvpCiva'], 2) . '</strike>';
			} else {
				$pvpCiva = number_format($producto['pvpCiva'], 2, '.', '');
				$pvptachado = '';
			}
			$datos = 	"'" . $id_input . "'," .
				"'" . addslashes(htmlspecialchars($producto['crefTienda'], ENT_COMPAT)) . "','"
				. addslashes(htmlentities($producto['articulo_name'], ENT_COMPAT)) . "','"
				. number_format($producto['iva'], 2) . "','" . $producto['codBarras'] . "',"
				. $pvpCiva . "," . $producto['idArticulo'] .
				" , '" . $dedonde . "'";
			$resultado['html'] .= '<tr id="Fila_' . $contad . '" data-obj= "idN" class="FilaModal"'
				. 'onclick="buscarProductos(' . "'" . 'idArticulo' . "'" . ', ' . "'" . 'a.idArticulo' . "'" . ', ' . "'" . 'idArticulo' .
				"'" . ', ' . $producto['idArticulo'] . ', ' . "'" . $dedonde . "'" . ');">'
				. '<td id="C' . $contad . '_Lin" >'
				. '<input id="N_' . $contad . '" name="filaproducto" data-obj="idN"'
				. ' onkeydown="controlEventos(event)" type="image" value=' . $producto['idArticulo'] . ' alt="">'
				. '<span  class="glyphicon glyphicon-plus-sign agregar"></span></td>'
				. '<td>' . htmlspecialchars($producto['crefTienda'], ENT_QUOTES) . '</td>'
				. '<td>' . htmlspecialchars($producto['articulo_name'], ENT_QUOTES) . '</td>'
				. '<td>' . $pvpCiva . '</td>'
				. '<td>' . $pvptachado . '</td>';

			$resultado['html'] .= '</tr>';
			$contad = $contad + 1;
			if ($contad === 15) {
				break;
			}
		}
		$resultado['html'] .= '</tbody></table>';
	}
	$resultado['campo'] = $campoAbuscar;
	return $resultado;
}

function htmlTotales($Datostotales)
{
	$totalBase = 0;
	$totaliva = 0;
	$htmlIvas['html'] = '';
	if (isset($Datostotales['desglose'])) {
		foreach ($Datostotales['desglose'] as  $key => $basesYivas) {
			$key = intval($key);
			$htmlIvas['html'] .= '<tr id="line' . $key . '">';
			$htmlIvas['html'] .= '<td id="tipo' . $key . '"> ' . $key . '%</td>';
			$htmlIvas['html'] .= '<td id="base' . $key . '"> ' . $basesYivas['base'] . '</td>';
			$htmlIvas['html'] .= '<td id="iva' . $key . '">' . $basesYivas['iva'] . '</td>';
			$htmlIvas['html'] .= '</tr>';

			$totalBase = $totalBase + $basesYivas['base'];
			$totaliva = $totaliva + $basesYivas['iva'];
		}
		$htmlIvas['html'] .= '<tr>'
			. '<td> Totales </td>'
			. '<td>' . $totalBase . '</td>'
			. '<td>' . $totaliva . '</td>'
			. '</tr>';
		return $htmlIvas;
	}
}

function incidenciasAdjuntas($id, $dedonde, $BDTpv, $vista)
{
	include_once('../mod_incidencias/clases/ClaseIncidencia.php');
	$Cindicencia = new ClaseIncidencia($BDTpv);
	// Las del documento y las de los documentos de los que viene
	$incidenciasAdjuntas = $Cindicencia->incidenciasDelDocumento($id, $dedonde, $vista);
	if (isset($incidenciasAdjuntas['error'])) {
		$respuesta['error'] = $incidenciasAdjuntas['error'];
		$respuesta['consulta'] = $incidenciasAdjuntas['consulta'];
	} else {

		$respuesta['datos'] = $incidenciasAdjuntas;
	}
	return $respuesta;
}


function modalAdjunto($adjuntos, $onclick, $dedonde)
{
	$respuesta = array();
	if (count($adjuntos) > 0) {
		$html = '<p>Mostramos 15 de ' . count($adjuntos) . '</p>';
		$html .= '<table class="table table-striped"><thead>';
		$html .= '<th>';
		$html .= '<td>Número </td>';
		$html .= '<td>Fecha</td>';
		$html .= '<td>Total</td>';
		$html .= '</th>';
		$html .= '</thead><tbody>';
		foreach ($adjuntos as $i => $adjunto) {
			$num = $adjunto['NumAdjunto'];
			$fecha = $adjunto['fecha'];

			$html .= '<tr id="Fila_' . $i . '" class="FilaModal" onclick="' . $onclick . "('" . $dedonde . "'," . $num . ')";>'
				. '<td id="C' . $i . '_Lin" >'
				. '<input id="N_' . $i . '" name="filapedido" data-obj="idN" '
				. ' onkeydown="controlEventos(event)" type="image"  alt="">'
				. '<span  class="glyphicon glyphicon-plus-sign agregar"></span>'
				. '</td>'
				. '<td>' . $num . '</td>'
				. '<td>' . $fecha . '</td>'
				. '<td>' . $adjunto['total'] . '</td>'
				. '</tr>';
			if ($i === 15) {
				break;
			}
		}
		$html .= '</tbody></table>';
	} else {
		$html = '<div class="alert alert-warning">No se encontro ningun albaran de ese cliente con estado guardado</div>';
	}
	$respuesta['html'] = $html;
	return $respuesta;
}

function modificarArrayPedidos($pedidos, $BDTpv)
{
	$respuesta = array();
	$i = 1;
	foreach ($pedidos as $pedido) {
		$datosPedido = (new DB($BDTpv))->pquery('SELECT * FROM pedclit WHERE id= ?', array($pedido['idPedido']));
		while ($fila = $datosPedido->fetch_assoc()) {
			$ped = $fila;
		}
		$numPedido = $pedido['Numpedcli'];
		if ($pedido['numPedido']) {
			$numPedido = $pedido['numPedido'];
		}
		$res['Numpedcli'] = $numPedido;
		$res['idPedido'] = $ped['id'];
		$res['fecha'] = $ped['Fecha'];
		$res['idPedCli'] = $ped['id'];
		$res['total'] = $ped['total'];
		$res['estado'] = "Activo";
		$res['nfila'] = $i;
		array_push($respuesta, $res);
		$i++;
	}
	return $respuesta;
}

function modalIncidenciasAdjuntas($datos)
{
	// Las incidencias del documento, una fila por incidencia: la forma, de la clase de incidencias
	include_once __DIR__ . '/../mod_incidencias/clases/ClaseIncidencia.php';
	return (new ClaseIncidencia(null))->htmlAdjuntas($datos);
}

function modificarArrayProductos($productos)
{
	$respuesta = array();
	foreach ($productos as $producto) {
		// Cada línea, solo con lo suyo: las claves que no trae no pasan de la anterior
		$product = array();
		$sinIva = 0;
		$product['idArticulo'] = $producto['idArticulo'];
		$product['cref'] = $producto['cref'];
		$product['cdetalle'] = $producto['cdetalle'];
		$product['precioCiva'] = $producto['precioCiva'];
		if (isset($producto['pvpSiva'])) {
			$sinIva = number_format($producto['pvpSiva'], 2, '.', '');
		} else {
			$iva = $producto['iva'] / 100;
			$op1 = $producto['precioCiva'] * $iva;
			$sinIva = $producto['precioCiva'] - $op1;
			$sinIva = number_format($sinIva, 2, '.', '');
		}
		$product['pvpSiva'] = $sinIva;
		$product['iva'] = $producto['iva'];
		$product['ccodbar'] = $producto['ccodbar'];
		$product['nfila'] = $producto['nfila'];
		$product['estadoLinea'] = $producto['estadoLinea'];
		$product['ncant'] = $producto['ncant'];
		$product['nunidades'] = $producto['nunidades'];
		if (isset($producto['NumalbCli'])) {
			$product['NumalbCli'] = $producto['NumalbCli'];
		}
		if (isset($producto['Numalbcli'])) {
			$product['NumalbCli'] = $producto['Numalbcli'];
		}
		if (isset($producto['NumpedCli'])) {
			$product['NumpedCli'] = $producto['NumpedCli'];
		}
		if (isset($producto['Numpedcli'])) {
			$product['Numpedcli'] = $producto['Numpedcli'];
		}
		$product['importe'] = $sinIva * $producto['nunidades'];
		array_push($respuesta, $product);
	}
	return $respuesta;
}

function montarHTMLimprimir($id, $BDTpv, $dedonde, $datosTienda)
{
	$Ccliente = new Cliente($BDTpv);
	$imprimir = array(
		'cabecera' => "",
		'html' => ""
	);
	$datosCliente = array(
		'Clientes' => ""
	);
	if ($dedonde == 'pedido') {
		$Cpedido = new PedidosVentas($BDTpv);
		$datos = $Cpedido->datosPedido($id);
		$datosCliente = $Ccliente->DatosClientePorId($datos['idCliente']);
		$textoCabecera = "Pedido de cliente";
		$numero = $datos['Numpedcli'];
		$productos = $Cpedido->ProductosPedido($id);
		$ivas = $Cpedido->IvasPedidos($id);
	}
	if ($dedonde == 'albaran') {
		$Calbaran = new AlbaranesVentas($BDTpv);
		$datos = $Calbaran->datosAlbaran($id);
		$datosCliente = $Ccliente->DatosClientePorId($datos['idCliente']);
		$textoCabecera = "Albarán de Cliente";
		$numero = $datos['Numalbcli'];
		$productos = $Calbaran->ProductosAlbaran($id);
		$ivas = $Calbaran->IvasAlbaran($id);
	}
	if ($dedonde == 'factura') {
		$Cfaccli = new FacturasVentas($BDTpv);
		$datos = $Cfaccli->datosFactura($id);
		$datosCliente = $Ccliente->DatosClientePorId($datos['idCliente']);
		$textoCabecera = "Factura de Cliente";
		$numero = $datos['Numfaccli'];
		$productos = $Cfaccli->ProductosFactura($id);
		$ivas = $Cfaccli->IvasFactura($id);
		$albaranes = $Cfaccli->obtenerAlbaranesFactura($id);
		$alb_html = [];
		if (count($albaranes['Items']) > 0) {
			foreach ($albaranes['Items'] as $adjunto) {
				$total = 0;
				$fecha1 = "";
				if (isset($adjunto['total'])) {
					$total = $adjunto['total'];
				}
				if (isset($adjunto['Fecha'])) {
					$fecha1 = date_create($adjunto['Fecha']);
					$fecha1 = date_format($fecha1, 'd-m-Y');
				}
				// La cabecera de cada albarán, por su número: así se empareja con sus líneas
				$alb_html[$adjunto['NumalbCli']] = '<tr><td colspan="2"><b><font size="9">Nun Alb:' . $adjunto['NumalbCli'] . '</font></b></td><td><b><font size="9">' . $fecha1 . '</font></b></td>
				<td colspan="2"><b><font size="9">Total  : ' . $total . '€</font></b></td></tr>';
			}
		}
	}
	// Valores comunes
	$idCliente = $datos['idCliente'];
	$productosMod = modificarArrayProductos($productos);
	$prod_paraTotales = json_decode(json_encode($productosMod));
	$Datostotales = totalesGuardados($datos['total'], $ivas, $prod_paraTotales);
	$date = date_create($datos['Fecha']);

	$fecha = "";
	if (isset($date)) {
		$fecha = date_format($date, 'd-m-Y');
	}
	$direccion =  ucwords(strtolower($datosCliente['direccion']));
	$imprimir['cabecera'] =  '<table>'
		. '<tr>'
		. '<td><font size="20">' . $textoCabecera . '</font></td>'
		. '<td><font size="9"><b>Número:</b>' . $numero . '<b><br>Fecha:</b>' . $fecha . '</font></td>'
		. '</tr>'
		. '</table>'
		. '<hr style="color:black ; cap:0;join:0;dash:1;phase:0;"/>';

	$imprimir['cabecera'] .= '<table>'
		. '<tr>'
		. '<td>'
		. '<font size="12">' . $datosTienda['NombreComercial'] . '</font><br>'
		. '<font size="9">' . $datosTienda['razonsocial'] . '</font><br>'
		. '<font size="9"><b>Direccion:</b>' . $datosTienda['direccion'] . '</font><br>'
		. '<font size="9"><b>NIF: </b>' . $datosTienda['nif'] . '</font><br>'
		. '<font size="9"><b>Teléfono: </b>' . $datosTienda['telefono'] . '</font><br>'
		. '<font size="7"><b>IDRef.: </b>' . $idCliente . '</font><br>'
		. '</td>'
		. '<td>'
		. '<font size="9"><b>Datos de Cliente:</b></font><br>'
		. '<font size="12">' . $datosCliente['Nombre'] . '</font><br>'
		. '<font size="9">' . $datosCliente['razonsocial'] . '</font><br>'
		. '<font size="9"><b>Direccion:</b>' . $direccion . '</font><br>'
		. '<font size="9"><b>NIF: </b>' . $datosCliente['nif'] . '</font><br>'
		. '<font size="9"><b>Teléfono: </b>' . $datosCliente['telefono'] . '</font><br>'
		. '</td>'
		. '</tr>'
		. '</table>';


	$imprimir['cabecera'] .= <<<EOD

<table WIDTH="100%" border="1px" ALIGN="center">
<tr>
<td WIDTH="5%"><font size="9"><b>Linea</b></font></td>
<td WIDTH="10%"><font size="9"><b>IdArticulo</b></font></td>
<td WIDTH="56%"><font size="9"><b>Descripción del producto</b></font></td>
<td WIDTH="8%"><b><font size="9">Cant.</font></b></td>
<td WIDTH="8%"><b><font size="9">Precio</font></b></td>
<td WIDTH="8%"><b><font size="9">Importe</font></b></td>
<td WIDTH="5%"><b><font size="9">IVA</font></b></td>
</tr>
</table>
EOD;
	$imprimir['html'] .= '<table>';
	$numAdjunto = 0;
	$albaranesPintados = array();
	foreach ($productos as $producto) {
		if ($dedonde == "factura") {
			$numAdjuntoProd = $producto['NumalbCli'];
			if ($numAdjuntoProd <> $numAdjunto) {
				// Cambia el albarán de las líneas: su cabecera, si la factura lo tiene
				if (isset($alb_html[$numAdjuntoProd])) {
					$imprimir['html'] .= $alb_html[$numAdjuntoProd];
					$albaranesPintados[] = $numAdjuntoProd;
				}
				$numAdjunto = $numAdjuntoProd;
			}
		}
		$importe = $producto['pvpSiva'] * $producto['nunidades'];
		$importe = number_format(round($importe, 8), 2);
		// La cantidad, con dos decimales, y el tercero cuando lo hay
		$cantidad = number_format($producto['nunidades'], 3);
		if (substr($cantidad, -1) === '0') {
			$cantidad = substr($cantidad, 0, -1);
		}
		$imprimir['html']   .= '<tr>'
			. '<td WIDTH="5%"><font size="8">' . $producto['nfila'] . '</font></td>'
			. '<td WIDTH="10%"><font size="8">&nbsp;&nbsp;' . $producto['idArticulo'] . '</font></td>'
			. '<td WIDTH="56%" ><font size="8">&nbsp;&nbsp;' . $producto['cdetalle'] . '</font></td>'
			. '<td ALIGN="right" WIDTH="8%"><font size="8">' . $cantidad . ' &nbsp;&nbsp;</font></td>'
			. '<td ALIGN="right" WIDTH="8%"><font size="8">' . number_format($producto['pvpSiva'], 2) . ' &nbsp;&nbsp;</font></td>'
			. '<td ALIGN="right" WIDTH="8%"><font size="8">' . $importe . '</font></td>'
			. '<td ALIGN="right" WIDTH="5%"><font size="8">' . number_format($producto['iva'], 0) . '% &nbsp;&nbsp;</font></td>'
			. '</tr>';
	}
	if ($dedonde == "factura") {
		// Los albaranes de la factura que no tienen líneas, con su cabecera sola al final
		foreach ($alb_html as $numAlbaran => $cabeceraAlbaran) {
			if (!in_array($numAlbaran, $albaranesPintados)) {
				$imprimir['html'] .= $cabeceraAlbaran;
			}
		}
	}
	$imprimir['html'] .= '</table>';
	$imprimir['html'] .= <<<EOD
<table WIDTH="70%" border="1px"><tr><th ALIGN="center">Tipo</th><th ALIGN="center">Base</th><th ALIGN="center">Importe de IVA</th></tr>
EOD;
	if (isset($Datostotales)) {
		// Montamos ivas y bases en orden numérico fijo (ascendente) para que siempre salgan en el mismo orden
		if (isset($Datostotales['desglose']) && is_array($Datostotales['desglose'])) {
			$ivas = array_keys($Datostotales['desglose']);
			sort($ivas, SORT_NUMERIC);
			foreach ($ivas as $iva) {
				$basesYivas = $Datostotales['desglose'][$iva];
				$base = number_format($basesYivas['base'], 2);
				$importe_iva = number_format($basesYivas['iva'], 2);
				$imprimir['html'] .= <<<EOD
<tr><td ALIGN="right">$iva % &nbsp;</td><td ALIGN="right">$base &nbsp;</td><td ALIGN="right">$importe_iva &nbsp;</td></tr>
EOD;
			}
		}
	}
	$imprimir['html'] .= '</table>';
	$imprimir['html'] .= '<p align="right"> TOTAL: ';
	$imprimir['html'] .= (isset($Datostotales['total']) ? '<font size="20">' . number_format($Datostotales['total'], 2) . '</font>' : '');
	$imprimir['html'] .= '</p>';
	return $imprimir;
}

function margenCuerpoImpreso($cabecera)
{
	// @ Objetivo:
	// Decir a qué altura empieza el cuerpo de un impreso, para que no se monte sobre su cabecera.
	// La cabecera se pinta en un PDF de prueba, como la pinta clases/imprimir.php, y se mira dónde termina.
	// @ Parametros:
	// 	$cabecera -> (string) El html de la cabecera, el de montarHTMLimprimir().
	// @ Devolvemos:
	// 	(int) Los milímetros del margen superior: 56, el de siempre, o uno por debajo de la cabecera si es más larga.
	$medida = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
	$medida->setPrintHeader(false);
	$medida->setPrintFooter(false);
	$medida->SetMargins(20, 3, 20);
	$medida->AddPage();
	$medida->writeHTMLCell(0, 0, '', 3, $cabecera, 0, 1);
	$finCabecera = $medida->GetY();
	$margen = 56;
	if ($finCabecera >= $margen) {
		$margen = ceil($finCabecera) + 1;
	}
	return $margen;
}

function prepararCaberaAdjuntoTemporal($adjunto, $dedonde)
{
	//@ Objetivo
	//  Preparar adjunto para añadir al temporal.
	//  Lo que hacemos es cambiar indices del array para que el adjunto sea estandar en todas las vistas.
	//  aparte añadimos o modificamos el estado, ya que el estado del adjunto son activo o eliminado, solamente.
	//@ Devolvemos
	//  adjunto si fue modificado, sino devolvemos array() vacio.
	$respuesta = array();
	if ($dedonde == 'factura') {
		$respuesta['id']        = $adjunto['id'];
		$respuesta['NumAdjunto'] = $adjunto['NumalbCli'];
		$respuesta['fecha']     = $adjunto['Fecha'];
		$respuesta['total']     = $adjunto['total'];
		$respuesta['estado']    = "Activo";
	} else {
		$respuesta['id']        = $adjunto['id'];
		$respuesta['NumAdjunto'] = $adjunto['Numpedcli'];
		$respuesta['fecha']     = $adjunto['Fecha'];
		$respuesta['total']     = $adjunto['total'];
		$respuesta['estado']    = "Activo";
	}
	return $respuesta;
}

function prepararAdjuntos($adjuntos, $dedonde, $accion = 'ver')
{
	//@ Objetivo
	//  Preparar adjuntos para añadir al temporal.
	//  Lo que hacemos es cambiar indices del array para que el adjunto sea ESTANDAR en todas las vistas.
	//  aparte añadimos estado y nfila, esta ultima lo hacemos en esta funcion, ya que prepararCabeceraAdjuntoTemporal
	//  la utilizamos en BuscarAdjunto y el numerofila no lo podemos poner.
	//  Los estados de los adjuntos son activos o eliminados, solamente.
	//@ Devolvemos
	//  respuesta = array( html-> Que el html de los adjuntos
	//                      adjuntos-> array con los adjuntos);
	$respuesta = array(
		'html' => '',
		'adjuntos' => array()
	);
	$html_adjuntos = '';
	foreach ($adjuntos as $k => $adjunto) {
		// Ahora comprobamos que no esta preparado.
		if (!isset($adjunto['NumAdjunto'])) {
			// Ya que enviamos a esta funcion tanto cuando es factura como temporal que este ya esta preparado
			$adjunto = prepararCaberaAdjuntoTemporal($adjunto, $dedonde);
		}
		$adjunto['nfila'] = intval($k) + 1; // Sumamos uno ya que empieza en 0
		array_push($respuesta['adjuntos'], $adjunto);
		$html_adjuntos .= htmlLineaAdjunto($adjunto, $dedonde, $accion);
	}
	$respuesta['html'] = $html_adjuntos;
	return $respuesta;
}

function recalculoTotales($productos)
{
	// @ Objetivo recalcular los totales y desglose de los productos recibidos, igual que en compras:
	// cada línea sin IVA a céntimos, base por tipo, IVA una vez por tipo y total, la suma del desglose.
	// @ Parametro:
	// 	$productos (array) de objetos.
	$respuesta = array();
	$desglose = array();
	$subivas = 0;
	$subtotal = 0;
	foreach ($productos as $product) {
		// Si la linea esta eliminada, no se pone.
		if ($product->estadoLinea === 'Activo') {
			// Primero a 8 decimales: la multiplicación puede dejar un medio céntimo un poco por debajo
			$importe = round(round((float) $product->importe, 8), 2);
			$desglose[$product->iva]['base'] = ($desglose[$product->iva]['base'] ?? 0) + $importe;
		}
	}

	foreach ($desglose as $tipoIva => $des) {
		$base  = round($des['base'], 2);
		$cuota = round($base * (float) $tipoIva / 100, 2);
		$desglose[$tipoIva]['base']     = number_format($base, 2, '.', '');
		$desglose[$tipoIva]['iva']      = number_format($cuota, 2, '.', '');
		$desglose[$tipoIva]['BaseYiva'] = number_format($base + $cuota, 2, '.', '');
		$subivas  += $cuota;
		$subtotal += $base + $cuota;
	}

	$respuesta['desglose'] = $desglose;
	$respuesta['subivas'] = number_format($subivas, 2, '.', '');
	$respuesta['total'] = number_format($subtotal, 2, '.', '');
	return $respuesta;
}

function totalesGuardados($total, $ivas, $productos)
{
	// @ Objetivo:
	// Los totales de un documento guardado, tal como se guardaron, sin recalcularlos.
	// @ Parametros:
	// 	$total -> El total de su cabecera.
	// 	$ivas -> (array) Las filas de su tabla de IVA.
	// 	$productos -> Sus líneas, como en recalculoTotales(): solo se usan si no tiene desglose.
	// @ Devolvemos: lo mismo que recalculoTotales()
	if (count($ivas) === 0 || isset($ivas['error'])) {
		$respuesta = recalculoTotales($productos);
	} else {
		$respuesta = array('desglose' => array());
		$subivas = 0;
		foreach ($ivas as $fila) {
			$respuesta['desglose'][number_format($fila['iva'], 2, '.', '')] = array(
				'base'     => $fila['totalbase'],
				'iva'      => $fila['importeIva'],
				'BaseYiva' => number_format($fila['totalbase'] + $fila['importeIva'], 2, '.', '')
			);
			$subivas += $fila['importeIva'];
		}
		$respuesta['subivas'] = number_format($subivas, 2, '.', '');
		$respuesta['total'] = number_format($total, 2, '.', '');
	}
	return $respuesta;
}

function htmlElegirTicketAlbaran($idAlbaran)
{
	// @ Objetivo:
	// La ventana para elegir cómo se imprime un albarán por la impresora de tickets.
	// @ Parametros:
	// 	$idAlbaran -> (int) El id del albarán.
	// @ Devolvemos:
	// 	(string) El html de la ventana.
	$id = intval($idAlbaran);
	$html = '<p>¿Cómo quieres imprimir el albarán?</p>'
		. '<p><button class="btn btn-default" onclick="imprimirTicketAlbaran(' . $id . ", 'ticket')" . '">Como ticket</button> '
		. 'Con precios, desglose de IVA y total, como el ticket de caja.</p>'
		. '<p><button class="btn btn-default" onclick="imprimirTicketAlbaran(' . $id . ", 'entrega')" . '">Hoja de entrega</button> '
		. 'Solo los productos y las cantidades, sin precios: para acompañar la mercancía.</p>';
	return $html;
}

function prepararAlbaranParaTicket($idAlbaran, $BDTpv, $tienda, $modelo)
{
	// @ Objetivo:
	// Montar el albarán con las partes del ticket de caja, para imprimirlo con mod_tpv/tareas/impresoraTicket.php.
	// @ Parametros:
	// 	$idAlbaran -> (int) El id del albarán.
	// 	$tienda -> (array) La tienda de la sesión.
	// 	$modelo -> (string) 'ticket', con precios, desglose y total; 'entrega', solo productos y cantidades.
	// @ Devolvemos:
	// 	(array) Las partes del ticket, o 'error' si no se encuentra el albarán.
	$respuesta = array();
	$Calbaran = new AlbaranesVentas($BDTpv);
	$datos = $Calbaran->datosAlbaran(intval($idAlbaran));
	if (!isset($datos['id'])) {
		$respuesta['error'] = 'No se encuentra el albarán.';
	} else {
		$Ccliente = new Cliente($BDTpv);
		$cliente = $Ccliente->DatosClientePorId($datos['idCliente']);
		$titulo = ($modelo === 'entrega') ? 'HOJA DE ENTREGA' : 'ALBARAN';
		$respuesta['cabecera1'] = $tienda['NombreComercial'] . "\n";
		$respuesta['cabecera1-datos'] = $tienda['direccion'];
		$respuesta['cabecera2'] = "\nTeléfono:" . $tienda['telefono'] . "\n"
			. str_repeat("=", 24) . "\n" . $titulo . "\n" . str_repeat("=", 24) . "\n";
		$nombreCliente = isset($cliente['Nombre']) ? $cliente['Nombre'] : '';
		$respuesta['cabecera2-datos'] = " id:" . $datos['idCliente'] . ' ' . $nombreCliente . "\n"
			. 'Fecha:' . date_format(date_create($datos['Fecha']), 'd-m-Y') . ' Numero:' . $datos['Numalbcli'] . "\n"
			. str_repeat("-", 42) . "\n";
		$body = '';
		foreach ($Calbaran->ProductosAlbaran($datos['id']) as $linea) {
			if ($linea['estadoLinea'] === 'Activo') {
				$body .= ' (id:' . $linea['idArticulo'] . ') ' . substr($linea['cdetalle'], 0, 36) . "\n";
				if ($modelo === 'entrega') {
					$body .= '     Cantidad: ' . number_format($linea['nunidades'], 3) . "\n";
				} else {
					$importe = $linea['nunidades'] * $linea['precioCiva'];
					$body .= str_pad(number_format($linea['nunidades'], 3), 10, ' ', STR_PAD_LEFT) . ' X '
						. str_pad(number_format($linea['precioCiva'], 2), 10, ' ', STR_PAD_LEFT) . ' = '
						. str_pad(number_format($importe, 2), 10, ' ', STR_PAD_LEFT) . ' (' . sprintf("%' 2d", $linea['iva']) . ')' . "\n";
				}
			}
		}
		$respuesta['body'] = $body;
		$respuesta['pie-datos'] = str_repeat("-", 42) . "\n";
		if ($modelo !== 'entrega') {
			foreach ($Calbaran->IvasAlbaran($datos['id']) as $iva) {
				$respuesta['pie-datos'] .= $iva['totalbase'] . '  -> ' . $iva['iva'] . '%' . '  -> ' . $iva['importeIva'] . "\n";
			}
			$respuesta['pie-datos'] .= str_repeat("-", 42) . "\n";
			$respuesta['pie-total'] = number_format($datos['total'], 2);
		}
		$respuesta['pie-datos2'] = "\n" . $tienda['razonsocial'] . " - CIF: " . $tienda['nif'] . "\n" . "\n" . "\n";
	}
	return $respuesta;
}

function impresoraTicketDelUsuario($BDTpv, $idUsuario)
{
	// @ Objetivo:
	// La impresora de tickets que el usuario tiene en la configuración del TPV.
	// @ Parametros:
	// 	$BDTpv -> La conexión.
	// 	$idUsuario -> (int) El usuario de la sesión.
	// @ Devolvemos:
	// 	(array) La configuración del TPV del usuario: impresora_ticket, corte_tickets...
	global $URLCom;
	include_once $URLCom . '/controllers/Controladores.php';
	include_once $URLCom . '/controllers/parametros.php';
	$Controler = new ControladorComun;
	$Controler->loadDbtpv($BDTpv);
	$ClasesParametros = new ClaseParametros($URLCom . '/modulos/mod_tpv/parametros.xml');
	$conf_defecto = $ClasesParametros->ArrayElementos('configuracion');
	$respuesta = $Controler->obtenerConfiguracion($conf_defecto, 'mod_tpv', $idUsuario);
	return $respuesta;
}

function htmlLineasFactura($productos, $adjuntos, $accion)
{
	// @ Objetivo:
	// Las líneas de la factura, de la última a la primera, con la cabecera de cada albarán antes de sus líneas,
	// como en la factura de proveedor; los albaranes sin líneas, con su cabecera sola al final.
	// @ Parametros:
	// 	$productos -> (array) Las líneas de la factura.
	// 	$adjuntos -> (array) Los albaranes, como los deja prepararAdjuntos(): id, NumAdjunto, fecha y total.
	// 	$accion -> (string) ver o editar, para htmlLineaProductos().
	// @ Devolvemos:
	// 	(string) El html de las filas.
	$cabeceras = array();
	foreach ($adjuntos as $adjunto) {
		$cabeceras[$adjunto['NumAdjunto']] = htmlCabeceraAlbaranFactura($adjunto);
	}
	$html = '';
	$numAdjunto = 0;
	$pintadas = array();
	foreach (array_reverse($productos) as $producto) {
		$numAdjuntoProducto = isset($producto['NumalbCli']) ? $producto['NumalbCli'] : 0;
		if ($numAdjuntoProducto != $numAdjunto && isset($cabeceras[$numAdjuntoProducto])) {
			$html .= $cabeceras[$numAdjuntoProducto];
			$pintadas[] = $numAdjuntoProducto;
		}
		$numAdjunto = $numAdjuntoProducto;
		$html .= htmlLineaProductos($producto, "factura", $accion);
	}
	foreach ($cabeceras as $num => $cabecera) {
		if (!in_array($num, $pintadas)) {
			$html .= $cabecera;
		}
	}
	return $html;
}

function htmlCabeceraAlbaranFactura($adjunto)
{
	// @ Objetivo:
	// La fila de cabecera de un albarán entre las líneas de la factura: su número con su enlace, su fecha y su total.
	// @ Parametros:
	// 	$adjunto -> (array) El albarán adjunto a la factura.
	// @ Devolvemos:
	// 	(string) El html de la fila.
	$fecha = '';
	if (!empty($adjunto['fecha'])) {
		$fecha = date_format(date_create($adjunto['fecha']), 'd-m-Y');
	}
	$respuesta = '<tr class="success">'
		. '<td colspan="2"><strong>NºAlbaran: <a href="./albaran.php?id=' . intval($adjunto['id']) . '&estado=ver">'
		. htmlspecialchars($adjunto['NumAdjunto'], ENT_QUOTES, 'UTF-8') . '</a></strong></td>'
		. '<td colspan="4"><strong>Fecha: ' . $fecha . '</strong></td>'
		. '<td colspan="6"><strong>Total: ' . htmlspecialchars($adjunto['total'], ENT_QUOTES, 'UTF-8') . '</strong></td>'
		. '</tr>';
	return $respuesta;
}

function correoClienteDocumento($dedonde, $idDocumento, $BDTpv)
{
	// @ Objetivo:
	// El correo del cliente de un pedido, un albarán o una factura: el de su ficha.
	// @ Parametros:
	// 	$dedonde -> (string) pedido, albaran o factura.
	// 	$idDocumento -> (int) El id del documento.
	// @ Devolvemos:
	// 	(string) El correo, o '' si el documento no está o su cliente no tiene.
	$respuesta = '';
	$documento = array();
	if ($dedonde === 'pedido') {
		$documento = (new PedidosVentas($BDTpv))->datosPedido(intval($idDocumento));
	} elseif ($dedonde === 'albaran') {
		$documento = (new AlbaranesVentas($BDTpv))->datosAlbaran(intval($idDocumento));
	} elseif ($dedonde === 'factura') {
		$documento = (new FacturasVentas($BDTpv))->datosFactura(intval($idDocumento));
	}
	if (isset($documento['idCliente'])) {
		$cliente = (new Cliente($BDTpv))->DatosClientePorId($documento['idCliente']);
		if (isset($cliente['email'])) {
			$respuesta = trim($cliente['email']);
		}
	}
	return $respuesta;
}

function numeroDocumentoVenta($dedonde, $idDocumento, $BDTpv)
{
	// @ Objetivo:
	// El número de un pedido, un albarán o una factura, para el asunto del correo.
	// @ Parametros:
	// 	$dedonde -> (string) pedido, albaran o factura.
	// 	$idDocumento -> (int) Su identificador.
	// 	$BDTpv -> La conexión.
	// @ Devolvemos:
	// 	(string) El número, o vacío si no está.
	$respuesta = '';
	if ($dedonde === 'pedido') {
		$documento = (new PedidosVentas($BDTpv))->datosPedido(intval($idDocumento));
		$respuesta = isset($documento['Numpedcli']) ? $documento['Numpedcli'] : '';
	} elseif ($dedonde === 'albaran') {
		$documento = (new AlbaranesVentas($BDTpv))->datosAlbaran(intval($idDocumento));
		$respuesta = isset($documento['Numalbcli']) ? $documento['Numalbcli'] : '';
	} elseif ($dedonde === 'factura') {
		$documento = (new FacturasVentas($BDTpv))->datosFactura(intval($idDocumento));
		$respuesta = isset($documento['Numfaccli']) ? $documento['Numfaccli'] : '';
	}
	return $respuesta;
}

function textosCorreoDocumento($conf_defecto, $dedonde, $numero)
{
	// @ Objetivo:
	// El asunto y el texto predefinidos del correo de un documento, de parametros.xml, con su número en el asunto.
	// @ Parametros:
	// 	$conf_defecto -> (array) La configuración de parametros.xml.
	// 	$dedonde -> (string) pedido, albaran o factura.
	// 	$numero -> (string) El número del documento.
	// @ Devolvemos:
	// 	(array) asunto y body.
	$respuesta = array('asunto' => '', 'body' => '');
	if (isset($conf_defecto['email'])) {
		foreach ($conf_defecto['email'] as $texto) {
			if ($texto->dedonde === $dedonde) {
				if ($texto->descripcion === 'asunto') {
					$respuesta['asunto'] = str_replace('%', $numero, $texto->valor);
				} else {
					$respuesta['body'] = $texto->valor;
				}
			}
		}
	}
	return $respuesta;
}

function htmlFormularioEmail($destinatario, $conf_email, $id, $dedonde)
{
	// @ Objetivo:
	// La ventana para enviar un documento por correo, como la de compras: el destinatario fijo, y el asunto y el texto
	// predefinidos, que se pueden cambiar.
	// @ Parametros:
	// 	$destinatario -> (string) El correo de la ficha del cliente.
	// 	$conf_email -> (array) asunto y body.
	// 	$id, $dedonde -> El documento.
	// @ Devolvemos:
	// 	(string) El html de la ventana.
	$html = '   <div class="row">'
		. '        <div class="col-md-12">'
		. '            <div class="well well-sm">'
		. '                 <form class="form-horizontal" id="FormEmail"  method="post">'
		. '                    <fieldset>'
		. '                        <div class="form-group">'
		. '                            <span class="col-md-1 col-md-offset-2 text-center"><i class="glyphicon glyphicon-user"></i></span>'
		. '                            <div class="col-md-8">'
		. '                                <input id="email" name="destinatario" type="text" class="form-control" value ="' . htmlspecialchars($destinatario, ENT_QUOTES) . '" readonly>'
		. '                            </div>'
		. '                        </div>'
		. '                        <div class="form-group">'
		. '                            <span class="col-md-1 col-md-offset-2 text-center"><i class="glyphicon glyphicon-pencil"></i></span>'
		. '                            <div class="col-md-12">'
		. '                                <input id="asunto" name="asunto" type="text"  class="form-control" value="' . htmlspecialchars($conf_email['asunto'], ENT_QUOTES) . '">'
		. '                            </div>'
		. '                        </div>'
		. '                        <div class="form-group">'
		. '                            <span class="col-md-1 col-md-offset-2 text-center"><i class="glyphicon glyphicon-pencil"></i></span>'
		. '                            <div class="col-md-12">'
		. '                                <textarea class="form-control" id="message" name="message" rows="7">' . htmlspecialchars($conf_email['body'], ENT_QUOTES) . '</textarea>'
		. '                            </div>'
		. '                       </div>'
		. '                        <div class="form-group">'
		. '                            <div class="col-md-12 text-center">'
		. '                               <input name="id" type="hidden" value="' . intval($id) . '">'
		. '                               <input name="dedonde" type="hidden" value="' . htmlspecialchars($dedonde, ENT_QUOTES) . '">'
		. '                               <input name="pulsado" type="hidden" value="enviarEmail">'
		. '                               <input type="button" class="btn btn-primary btn-lg" id="botonenviar" onclick="enviarCorreo()"  value="Enviar">'
		. '                            </div>'
		. '                        </div>'
		. '                    </fieldset>'
		. '                 </form>'
		. '            </div>'
		. '        </div>'
		. '   </div>';
	return $html;
}

function htmlCambioEstado($dedonde)
{
	// @ Objetivo:
	// La ventana de «Cambiar estado» de los listados, como la de compras: el nuevo estado y el botón Cambiar.
	// Sirve para reparar un estado que un proceso dejó mal: ofrece todos los estados del documento.
	// @ Parametros:
	// dedonde -> pedido, albaran o factura.
	// «Sin guardar» con minúscula: la grafía que escribe la pantalla al editar y que comprueban sus tres pantallas
	$estados = array('Guardado', 'Sin guardar', 'Procesado');
	$options = '';
	foreach ($estados as $estado) {
		$options .= '<option value="' . $estado . '">' . $estado . '</option>';
	}
	$html = ' <div>
            <label>Nuevo estado: </label>
            <select id="Nuevo_estado_documentos" class="estados">
                <option value=""></option>'
		. $options .
		'
            </select>
            <button class="btn btn-primary" onclick="cambiarEstadoDocumentos(' . "'" . $dedonde . "'" . ')">Cambiar</button>
            <p id="avisoCambioEstado" class="text-danger" hidden>Elige el nuevo estado.</p>
            </div>';
	return $html;
}

function htmlPreguntaTemporales($ClaseVentas, $dedonde, $temporales)
{
	// @ Objetivo:
	// La pregunta antes de cambiar el estado de documentos que se están editando, con su botón para cambiarlo igualmente.
	// @ Parametros:
	// 	$ClaseVentas -> La clase de ventas que monta el aviso.
	// 	$dedonde -> (string) pedido, albaran o factura.
	// 	$temporales -> (array) Los documentos con un temporal abierto.
	// @ Devolvemos:
	// 	(string) El html de la pregunta.
	$html = $ClaseVentas->montarAdvertencia('warning', 'Se están editando (tienen un temporal abierto): ' . implode(', ', $temporales) . '. ¿Cambiar también su estado?', 'OK')
		. '<button type="button" class="btn btn-primary" onclick="cambiarEstadoDocumentos(' . "'" . $dedonde . "'" . ', 1)">Cambiar igualmente</button> '
		. '<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>';
	return $html;
}

function htmlAvisoBajasRepetir($ClaseVentas, $bajas, $idTemporal)
{
	// @ Objetivo:
	// El aviso de los productos de baja que entran desactivados al repetir un pedido, con el botón que abre el pedido.
	// @ Parametros:
	// 	$ClaseVentas -> La clase de ventas que monta el aviso.
	// 	$bajas -> (array) Los nombres de los productos de baja.
	// 	$idTemporal -> (int) El temporal del pedido repetido.
	// @ Devolvemos:
	// 	(string) El html del aviso.
	$nombres = array();
	foreach ($bajas as $baja) {
		$nombres[] = htmlspecialchars($baja);
	}
	$html = $ClaseVentas->montarAdvertencia('warning', 'Estos productos están dados de baja y se han copiado desactivados:<br/>' . implode('<br/>', $nombres), 'OK')
		. '<a class="btn btn-primary" href="./pedido.php?tActual=' . intval($idTemporal) . '">Abrir el pedido</a>';
	return $html;
}

function productosParaRepetirPedido($lineas, $idCliente, $BDTpv)
{
	// @ Objetivo:
	// Los productos de un pedido que se repite: de cada línea activa, solo el producto y las unidades, buscado para el
	// cliente como al añadirlo a mano, con su precio vigente —la tarifa del cliente o el PVP—. Un producto de baja entra
	// eliminado.
	// @ Parametros:
	// 	$lineas -> (array) Las líneas del pedido, de ProductosPedido().
	// 	$idCliente -> (int) El cliente del pedido.
	// @ Devolvemos:
	// 	(array) 'productos', las líneas del temporal; 'bajas', los nombres de los productos de baja.
	$respuesta = array('productos' => array(), 'bajas' => array());
	foreach ($lineas as $linea) {
		if ($linea['estadoLinea'] !== 'Activo') {
			continue;
		}
		$buscado = BuscarProductos('idArticulo', 'a.idArticulo', $linea['idArticulo'], $BDTpv, $idCliente);
		if (!isset($buscado['datos'][0])) {
			continue;
		}
		$datos = $buscado['datos'][0];
		// El precio de la tarifa del cliente, si la tiene; si no, el PVP
		$precioCiva = floatval($datos['pvpCiva']);
		$pvpSiva = floatval($datos['pvpSiva']);
		if ($datos['pvpCivaCLI'] !== null) {
			$precioCiva = floatval($datos['pvpCivaCLI']);
			$pvpSiva = floatval($datos['pvpSivaCLI']);
		}
		$estado = 'Activo';
		if ($datos['estado'] === 'Baja') {
			$estado = 'Eliminado';
			$respuesta['bajas'][] = $datos['articulo_name'];
		}
		$respuesta['productos'][] = array(
			'NumalbCli' => 0,
			'Numpedcli' => 0,
			'ccodbar' => $datos['codBarras'],
			'cdetalle' => $datos['articulo_name'],
			'cref' => $datos['crefTienda'],
			'estadoLinea' => $estado,
			'idArticulo' => $datos['idArticulo'],
			'idpedcli' => 0,
			'iva' => $datos['iva'],
			'ncant' => $linea['nunidades'],
			'nfila' => count($respuesta['productos']) + 1,
			'nunidades' => $linea['nunidades'],
			'precioCiva' => number_format($precioCiva, 2, '.', ''),
			'pvpSiva' => number_format($pvpSiva, 2, '.', ''),
			'importe' => number_format(round($pvpSiva * floatval($linea['nunidades']), 8), 2, '.', '')
		);
	}
	return $respuesta;
}
