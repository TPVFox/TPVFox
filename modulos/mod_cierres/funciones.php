<?php
require_once __DIR__ . '/../../clases/DB.php';

function ticketsPorFechaUsuario($fechaInicio, $BDTpv, $fechaFinal)
{
	// Objetivo:
	// Obtener los ticket cobrados, que son los pendiente para hacer cierre.

	//Inicializo variables.
	$formasPago = array();
	$resultado = array();

	//Obtenemos los ticket Abiertos

	//muestro datos del ticket donde fecha mayor fecha inicio y menor que nueva fecha (fecha+1)
	$sql = 'SELECT * FROM `ticketst` WHERE DATE_FORMAT(`Fecha`,"%Y-%m-%d") BETWEEN ?'
		. ' AND ? and `estado`="Cobrado"';

	$resp = (new DB($BDTpv))->pquery($sql, array($fechaInicio, $fechaFinal));


	if ($resp->num_rows > 0) {
		$i = 0;
		while ($fila = $resp->fetch_assoc()) {
			//~ $resultado['tickets'][] = $fila;
			$usuario = $fila['idUsuario'];
			//monto array Usuarios[idUsuario][tickets en cada usuario][numTickets]
			$resultado['usuarios'][$usuario]['ticket'][$i] = $fila;
			//if no existe total usuario, creamos total, sino se lo sumamos
			//array usuarios[idusuario][total suma de los tickets]
			if (!isset($resultado['usuarios'][$usuario]['total'])) {
				$resultado['usuarios'][$usuario]['total'] = $fila['total'];
			} else {
				$resultado['usuarios'][$usuario]['total'] += $fila['total'];
			}
			//si no existe numInicial lo creamos y el final siempre lo grabamos
			if (!isset($resultado['usuarios'][$usuario]['NumInicial'])) {
				$resultado['usuarios'][$usuario]['NumInicial'] = $fila['Numticket'];
				$resultado['usuarios'][$usuario]['NumFinal'] = $fila['Numticket'];
			} else {
				$resultado['usuarios'][$usuario]['NumFinal'] = $fila['Numticket'];
			}
			$fPago = $fila['formaPago'];
			$formasPago[] = $fPago;
			//si no existe forma de pago cojo la primera, si existe voy sumando sobre ella.
			if (!isset($resultado['usuarios'][$usuario]['formasPago'][$fPago])) {
				$resultado['usuarios'][$usuario]['formasPago'][$fPago] = $fila['total'];
			} else {
				$resultado['usuarios'][$usuario]['formasPago'][$fPago] += $fila['total'];
			}

			//si no existe se crea sino el total de cada ticket de todos los usuarios lo voy sumando
			if (!isset($resultado['totalcaja'])) {
				$resultado['totalcaja'] = $fila['total'];
			} else {
				$resultado['totalcaja'] += $fila['total'];
			}
			//cojo el id ticketst para luego relacionar con ticketstIva con idticketst
			$resultado['rangoTickets'][$i] = $fila['id'];
			$i++;
		}
	} else {
		// Sin tickets cobrados, el resumen va vacío
		$resultado['usuarios'] = array();
		$resultado['totalcaja'] = 0;
		$resultado['rangoTickets'] = array();
	}
	// === Devolvemos tambien los ticketsAbiertos.
	$resultado['tickets_abiertos'] = obtenerTicketAbiertos($BDTpv, $fechaInicio, $fechaFinal);
	$resultado['formasPago'] = array_unique($formasPago);
	$resultado['sql'] = $sql;
	return $resultado;
}

//concretar con fecha..
function nombreUsuario($BDTpv, $idUsuario)
{
	//$sql='SELECT username,nombre FROM `usuarios` WHERE `id`='.$idUsuario;
	$sql = ' SELECT u.username, u.nombre, t.Numticket FROM `usuarios` AS u '
		. 'LEFT JOIN `ticketst` AS t  ON t.idUsuario = u.id WHERE t.idUsuario=?';
	$resp = (new DB($BDTpv))->pquery($sql, array($idUsuario));
	$resultado = array();
	if ($resp->num_rows > 0) {
		while ($fila = $resp->fetch_assoc()) {
			$resultado['datos'] = $fila;
		}
	}
	return $resultado;
}


function fechaMaxMinTickets($BDTpv)
{
	//Objetivo:
	//conseguir fecha min y max del primer y ultimo ticket cobrado
	// 1447431666 devuelve el valor del argumento como segundos desde '1970-01-01 00:00:00'UTC. UNIX TIMESTAMP c/hora
	$respuesta = array();
	$sql = 'SELECT UNIX_TIMESTAMP(min(`Fecha`)) as fechaMin, UNIX_TIMESTAMP(max(`Fecha`)) as fechaMax '
		. ' FROM `ticketst` WHERE `estado` = "Cobrado" ';
	$resp = (new DB($BDTpv))->pquery($sql);
	while ($fila = $resp->fetch_assoc()) {
		$respuesta['fechas'] = $fila;
	}

	$respuesta['sql'] = $sql;
	return $respuesta;
}

function InsertarProceso1Cierres($BDTpv, $datosCierre)
{
	// Objetivos :
	// 	Proceso 1
	// 		1.1- Insert las tabla cierres
	// 		1.2- Update de ticket cambiando el estado Cerrado
	//		1.3- Obtener el num_cierre para poder hacer los demas inserts.
	//  Proceso 2
	// 		2.1- Insert en tabla Ivas
	// 	Proceso 3
	// 		3.1- Insert en tabla usuarios
	$resultado = array();
	$respuesta = array(); // Lo que vamos a devolver...

	$tabla = 'cierres';

	$idTienda = $datosCierre['tienda'];
	$idUsuario = $datosCierre['idUsuarioLogin'];
	$total = $datosCierre['totalcaja'];
	$rangoTickets = '(' . implode(',', $datosCierre['rangoTickets']) . ')'; // Montamos string con rango tickets
	$fechaCierre = $datosCierre['fechaCierre'];	//('d-m-Y ');
	$fechaCreacion = $datosCierre['fechaCreacion']; //('d-m-Y H:i:s');
	// El tratamiento de fechas de inicio y final si las hacemos con UNIX y mucho mas comodo.
	$FI_unix = $datosCierre['FI_unix'];
	$FF_unix = $datosCierre['FF_unix'];
	// --------------  Revisar, cambiar codigo y se puede eliminar   ------------- //
	// Mantengo estas lineas ya no cambie el código.
	$fecha_dmYHora = '%d-%m-%Y %H:%i:%s';
	$fecha_dmY = '%d-%m-%Y';
	$FechaInicio = $datosCierre['fechaInicio_tickets'];	//('d-m-Y H:i:s');
	$FechaFinal = $datosCierre['fechaFinal_tickets'];	//('d-m-Y H:i:s');
	$fInicSinHora = $datosCierre['FinicioSINhora'];
	$fFinalSinHora = $datosCierre['FfinalSINhora'];
	//en mysql formato fecha es 'Y-m-d' y aqui trabajamos con 'd-m-Y'
	//convierto fecha a string para insertar en cierres, formateo fecha para insertar sql
	$formateoFechaInicio = ' STR_TO_DATE(?,"' . $fecha_dmYHora . '") ';
	$formateoFechaFinal = ' STR_TO_DATE(?,"' . $fecha_dmYHora . '")  ';
	$formateoFechaCierre = ' STR_TO_DATE(?,"' . $fecha_dmY . '") '; //fecha sin hora
	$formateoFechaCreacion = ' STR_TO_DATE(?,"' . $fecha_dmYHora . '") '; //fecha sin hora

	// Las lineas anteriores su revisamos el código es innecesario.
	// --------------  Fin bloque que se puede eliminar una vez revisado codigo.   ------------- //



	$estadoCierre = 'Cerrado';
	// $rangoTickets ya viene como '(id,id,...)' con ids numericos (implode de rangoTickets).
	// IN (...) no es ligable con un unico ?, asi que saneamos cada id a int.
	// Nota: (lista IN con ids saneados a int; el resto de valores van por ?)
	$rangoTicketsInts = array_map('intval', $datosCierre['rangoTickets']);
	$rangoTickets = '(' . implode(',', $rangoTicketsInts) . ')';
	$insertCierre = 'INSERT INTO ' . $tabla . ' (idTienda, idUsuario, FechaInicio, FechaFinal, Total, FechaCierre, FechaCreacion) VALUES (?'
		. ' , ? ,  ' . $formateoFechaInicio . ' , ' . $formateoFechaFinal . ' , '
		. ' ? , ' . $formateoFechaCierre . ' , ' . $formateoFechaCreacion . ' )';
	error_log($insertCierre);
	//Cambiamos estado de tickets estado  lo pasamao a Cerrado
	$updateEstado = 'UPDATE ticketst SET `estado`= ? WHERE `estado` = "Cobrado"'
		. ' AND DATE_FORMAT(`Fecha`,"%Y-%m-%d") BETWEEN ?'
		. ' AND ? AND id IN ' . $rangoTickets;
	//Comprobamos que los tickets estan en estado cobrado
	$selectEstado = 'SELECT count(*) as num_tickets FROM ticketst WHERE `estado` = "Cobrado"'
		. 'AND id IN ' . $rangoTickets;
	$resultado_comprobacion = (new DB($BDTpv))->pquery($selectEstado);
	$row_comprobacion = $resultado_comprobacion->fetch_assoc();
	//error_log(json_encode($selectEstado));
	error_log('Entro' . json_encode($row_comprobacion));
	//Este update creo que le sobra intervalo de fechas , ya que ponemos rangotickets que son los tickets.
	if ($row_comprobacion['num_tickets'] > 0) {
		if ((new DB($BDTpv))->execute($insertCierre, array($idTienda, $idUsuario, $FechaInicio, $FechaFinal, $total, $fechaCierre, $fechaCreacion)) > 0) {
			$idCierre = $BDTpv->insert_id; //crea id en bbddd
			$resultado['insertarCierre'] = 'Correcto';
			$resultado['idCierre'] = $idCierre;
		} else {
			// Quiere decir que hubo error en insertar en cierres
			$resultado['error'] = 'Error en Insert de CIERRES Numero error:' . $BDTpv->errno;
		}
	} else {
		$resultado['error'] = 'No tienes tiquets para cerrar';
	}
	if (!isset($resultado['error'])) {
		// Realizamo UPDATE de ticketst
		$nAfectadosUpdate = (new DB($BDTpv))->execute($updateEstado, array($estadoCierre, strftime("%Y-%m-%d", $FI_unix), strftime("%Y-%m-%d", $FF_unix)));
		if ($nAfectadosUpdate >= 0) {
			//actualizacion hecha
			$resultado['Nafectados_CambioEstado_tickets'] = $nAfectadosUpdate;
			$resultado['update_estado'] = 'Correcto';
		} else {
			// Quiere decir que hubo error en insertar en cierres
			$resultado['error'] = 'Error en Update de ticketst-> Numero error:' . $BDTpv->errno;
		}
		$resultado['insertCierres'] = $insertCierre;
		$resultado['updateTicketst'] = $updateEstado;
		$respuesta['Proceso1'] = $resultado;

		//Insertamos en la tabla cierres_ivas

		$insertarIvas = insertarCierre_IVAS($BDTpv, $datosCierre, $idCierre);
		$respuesta['Proceso2'] = $insertarIvas;
		// Deberíasmo comprobar que realmente lo hace... y si da error advertirlo

		//Insertamos en la tabla cierres_usuarios_tickets
		$insertarUsuarios = insertarUsuariosCierre($BDTpv, $datosCierre, $idCierre);
		$respuesta['Proceso3'] = $insertarUsuarios;
		// Deberíasmo comprobar que realmente lo hace... y si da error advertirlo
	} else {
		$respuesta['Proceso1'] = $resultado;
	}
	//debug
	//~ $resultado['datos'] = $datosCierre;
	return $respuesta;
}

function insertarCierre_IVAS($BDTpv, $datosCierre, $idCierre)
{
	//Objetivo:
	//insertar por cada iva, importe_base, importe_iva, idTienda, idCierre
	$resultado = array();
	$idTienda = $datosCierre['tienda'];
	$idUsuario = $datosCierre['idUsuarioLogin'];
	$sumasIvasBases = $datosCierre['sumasIvas'];

	$i = 0;
	foreach ($sumasIvasBases as $key => $sumaBaseIva) {
		$iva[$key] = $sumaBaseIva['iva'];
		$sumaBase[$key] = $sumaBaseIva['importeBase'];
		$sumaIva[$key] = $sumaBaseIva['importeIva'];

		//~ //inserto por cada iva, su sumaBase y su sumaIva
		$sql[$i] = 'INSERT INTO `cierres_ivas`(`idCierre`, `idTienda`, `tipo_iva`, `importe_base`, `importe_iva`) '
			. ' VALUES (?, ?, ?, ?, ?)';
		if ((new DB($BDTpv))->execute($sql[$i], array($idCierre, $idTienda, $iva[$key], $sumaBase[$key], $sumaIva[$key])) > 0) {
			$resultado['insertar_ivas_cierre'] = 'Correcto';
		} else {
			// Quiere decir que hubo error en insertar en cierresIvas
			$resultado['error'] = 'Error en Insert de cierres IVAS->' . $i . ' Numero error:' . $BDTpv->errno;
		}
		$resultado['InsertsIvas'][$i] = $sql;
		$i++;
	}
	return $resultado;
}

function insertarUsuariosCierre($BDTpv, $datosCierre, $idCierre)
{
	//necesitamos: idCierre, idUsuario, idTienda, Importe, Num_ticket_inicial, Num_ticket_final
	//Insertamos datos por cada usuario
	$resultado = array();
	$idTienda = $datosCierre['tienda'];
	$usuarios = $datosCierre['usuarios'];
	$modoPago = $datosCierre['modoPago'];

	$x = 0;
	foreach ($usuarios as $idUsuario => $usuario) {
		$num_ticket_inicial =	$usuario['NumInicial'];
		$num_ticket_final = $usuario['NumFinal'];
		$usuarioFpago = $modoPago[$idUsuario];
		$formasPago = $usuarioFpago['formasPago']; //array

		//******** Inicio insertar por usuario FormasPago ***********//
		//si es correcto insertamos formas de pago en otra tabla
		$resultado['ArrayFormasPago'] = $formasPago;

		foreach ($formasPago as $nombre => $importe) {
			$importe = str_replace(",", "", $importe);
			//inserto en FormasPago
			//x es contador por cada usuario, nombre= nombreFpago
			$sqlFpagoCierres[$x][$nombre] = 'INSERT INTO `cierres_usuariosFormasPago` '
				. ' ( `idCierre`, `idTienda`, `idUsuario`, `FormasPago`, `importe`) '
				. ' VALUES (?, ?, ?, ?, ?)';

			$resultado['sqlFormaPago'][$x] = $sqlFpagoCierres[$x][$nombre];

			if ((new DB($BDTpv))->execute($sqlFpagoCierres[$x][$nombre], array($idCierre, $idTienda, $idUsuario, $nombre, $importe)) > 0) {
				$resultado['insertar_FpagoCierres'] = 'Correcto';
			} else {
				// Quiere decir que hubo error en insertar en cierresIvas
				$resultado['error'] = 'Error en Insert de Formas pago error:' . $BDTpv->errno;
			}
			//cogemos sumaImportes por usuario para insertar en cierres_usuarios_tickets
			$importe = str_replace(",", "", $importe);
			if (!isset($sumaImporte[$idUsuario])) {
				$sumaImporte[$idUsuario] = $importe;
			} else {
				$sumaImporte[$idUsuario] = $sumaImporte[$idUsuario] + $importe;
			}
		}

		//$resultado['pr']=$sumaImporte[$idUsuario];
		$sqlUsuariosCierre[$x] = 'INSERT INTO `cierres_usuarios_tickets` '
			. ' ( `idCierre`, `idUsuario`, `idTienda`, `Importe`, `Num_ticket_inicial`, `Num_ticket_final`) '
			. ' VALUES (?, ?, ?, ?, ?, ?)';
		$resultado['sqlUsuarios'][$x] = $sqlUsuariosCierre[$x];
		if ((new DB($BDTpv))->execute($sqlUsuariosCierre[$x], array($idCierre, $idUsuario, $idTienda, $sumaImporte[$idUsuario], $num_ticket_inicial, $num_ticket_final)) > 0) {
			$resultado['insertarTickets_usuarios'] = 'Correcto';
		} else {
			// Quiere decir que hubo error en insertar en cierresIvas
			$resultado['error'] = 'Error en Insert de cierres USUARIOS tickets Numero error:' . $BDTpv->errno;
		}

		//******** fin insertar por usuario FormasPago ***********//
		$x++;
	}

	return $resultado;
}

function obtenerCierreUnico($BDTpv, $idCierre)
{
	// consulta sql join para obtener los datos de un cierre concreto
	// montar bien array para mostrarlos luego en html
	$resultado = array();

	//consultamos cierres_usuarios_tickets y usuarios para poder mostrar nombre del usuario
	$sqlUsuarioTickets = 'SELECT usuarioTicket.*, nombreUsu.username '
		. ' FROM cierres_usuarios_tickets as usuarioTicket '
		. ' LEFT JOIN usuarios as nombreUsu ON nombreUsu.id = usuarioTicket.idUsuario '
		. 'WHERE usuarioTicket.idCierre = ?';


	//consultamos cierres_usuariosFormasPago
	$consultaFpago = ' SELECT fpago.*, u.username FROM cierres_usuariosFormasPago as fpago '
		. ' LEFT JOIN usuarios AS u ON fpago.idUsuario = u.id '
		. ' WHERE fpago.idCierre = ?';

	//ataco cierres y cierres_ivas
	$consulta =	' SELECT cierre.*, ivas.* '
		. ' FROM `cierres` as cierre '
		. ' INNER JOIN `cierres_ivas` as ivas ON cierre.idCierre = ivas.idCierre '
		. ' WHERE cierre.idCierre =  ?';
	//montaje de cierres segun el idCierre y los ivas segun idCierre y tipos de ivas
	$Resql = (new DB($BDTpv))->pquery($consulta, array($idCierre));
	$i = 0;
	while ($datos = $Resql->fetch_assoc()) {
		$resultado['cierres'][$idCierre]['FechaCierre'] = $datos['FechaCierre'];
		$resultado['cierres'][$idCierre]['idTienda'] = $datos['idTienda'];
		$resultado['cierres'][$idCierre]['idUsuario'] = $datos['idUsuario'];
		$resultado['cierres'][$idCierre]['FechaInicio'] = $datos['FechaInicio'];
		$resultado['cierres'][$idCierre]['FechaFinal'] = $datos['FechaFinal'];
		$resultado['cierres'][$idCierre]['FechaCreacion'] = $datos['FechaCreacion'];
		$resultado['cierres'][$idCierre]['Total'] = $datos['Total'];

		$resultado['ivas'][$idCierre][$i]['tipo_iva'] = $datos['tipo_iva'];
		$resultado['ivas'][$idCierre][$i]['importe_base'] = $datos['importe_base'];
		$resultado['ivas'][$idCierre][$i]['importe_iva'] = $datos['importe_iva'];

		$i++;
	}

	//montaje de array fpago, por usuarios
	$sqlFpago = (new DB($BDTpv))->pquery($consultaFpago, array($idCierre));

	while ($fpago = $sqlFpago->fetch_assoc()) {
		$idUsuario = $fpago['idUsuario'];
		$resultado['fpago'][$idUsuario]['nombre'] = $fpago['username'];
		$resultado['fpago'][$idUsuario]['idUsuario'] = $fpago['idUsuario'];
		$formaPago = $fpago['FormasPago'];
		$formasPago[] = $formaPago;
		$resultado['fpago'][$idUsuario]['formas'][$formaPago] = $fpago['importe'];
	}

	//montaje de array de usuarios tickets cierres
	$sqlUsuario = (new DB($BDTpv))->pquery($sqlUsuarioTickets, array($idCierre));
	$z = 0;
	while ($usuarios = $sqlUsuario->fetch_assoc()) {
		$resultado['usuario'][$z]['nombreUsuario'] = $usuarios['username'];
		$resultado['usuario'][$z]['idUsuario'] = $usuarios['idUsuario'];
		$resultado['usuario'][$z]['Importe'] = $usuarios['Importe'];
		$resultado['usuario'][$z]['Num_ticket_inicial'] = $usuarios['Num_ticket_inicial'];
		$resultado['usuario'][$z]['Num_ticket_final'] = $usuarios['Num_ticket_final'];
		$z++;
	}

	//$resultado ['sql'] = $sqlUsuarioTickets;
	return $resultado;
}


function ArrayFechaUnix($Unix, $nombre)
{
	// @ Objetivo
	// Recibir una fecha Unix y montar array con los distintos formatos y maquetados.
	// @ Parametros
	// 		$Unix: Fecha en sistema Unix
	//		$nombre: Nombre asociativo del array
	// Devuelve un string

	// Obtenemos date_parse ( un array con los datos).
	$resultado = array();
	$fecha_dmYHora = '%d-%m-%Y %H:%M:%S';
	$fecha_dmY = '%d-%m-%Y';
	$fecha_Ymd = '%Y-%m-%d';

	$resultado[$nombre]['Epoch-Unix'] = $Unix;
	$resultado[$nombre]['String_d-m-y_hora'] = strftime($fecha_dmYHora, $Unix);
	$resultado[$nombre]['String_d-m-y'] = strftime($fecha_dmY, $Unix);
	$resultado[$nombre]['String_y-m-d'] = strftime($fecha_Ymd, $Unix);

	$resultado[$nombre]['date'] = date_parse($resultado[$nombre]['String_d-m-y_hora']);

	return $resultado;
}


function obtenerTicketAbiertos($BDTpv, $fechaInicio, $fechaFinal)
{
	// Objetivo:
	// Es obtener cantidad de tickets abiertos agrupados por usuarios en el intervalo de fecha que le enviamos,
	// necesarios este proceso para evitar hacer cierre si hay tickets abiertos.
	// @ Parametros
	// 		$fechaInicio -> fecha formato d-m-y_hora
	// 		$fechaFinal -> fecha formato d-m-y_hora
	$resultado = array();
	$sqlAbiertos = 'SELECT count(t.`numticket`) as suma, t.`idUsuario`, u.username as username '
		. ' FROM `ticketstemporales` as t '
		. ' LEFT JOIN usuarios as u ON u.id=t.idUsuario'
		. ' WHERE  t.`estadoTicket`="Abierto" GROUP BY `idUsuario` ';

	$respAbiertos = (new DB($BDTpv))->pquery($sqlAbiertos);
	if ($respAbiertos->num_rows > 0) {
		while ($row = $respAbiertos->fetch_assoc()) {
			$resultado[] = $row;
		}
	}
	//~ $resultado[] =$sqlAbiertos;
	return $resultado;
}



function obtenerRangoTicketsUsuarioCierre($BDTpv, $idUsuario, $idCierre, $idTienda)
{
	// @ Objetivo :
	// Obtener el ticke inicial y final para un cierre de un usuario
	$resultado = array();
	$sqlUsuarioTickets = 'SELECT Num_ticket_inicial,Num_ticket_final FROM `cierres_usuarios_tickets` WHERE idCierre = ? AND `idUsuario`= ? AND idTienda = ?';

	//~ error_log($sqlUsuarioTickets);

	$rangoTickets = (new DB($BDTpv))->pquery($sqlUsuarioTickets, array($idCierre, $idUsuario, $idTienda));

	if ($BDTpv->error !== true) {
		if ($rangoTickets->num_rows === 1) {
			// Solo podemos obtener una fila.
			$rango = $rangoTickets->fetch_assoc();
			$resultado = $rango;
		} else {
			$resultado['error'] = ' No hay registros o hay mas de un registro';
			$resultado['consulta'] = $sqlUsuarioTickets;
		}
	} else {
		// Quiere decir que hubo un error.
		$resultado['error'] = 'La consulta o conexion dio un error';
		$resultado['consulta'] = $sqlUsuarioTickets;
	}
	return $resultado;
}



function verSelec($BDTpv, $idSelec, $tabla, $idTienda)
{
	//ver seleccionado en check listado
	// Obtener datos de un id de usuario.
	// $tabla es un IDENTIFICADOR (no ligable con ?): se valida con DB::ident(),
	// que sólo admite [A-Za-z_][A-Za-z0-9_]* y lo entrecomilla con backticks.
	$consulta = ' SELECT l.* , t.*, c.`idClientes`, u.`username`, c.`razonsocial`, c.`Nombre` '
		. 'FROM ' . DB::ident($tabla) . ' AS t '
		. 'LEFT JOIN `ticketslinea` AS l ON l.`idticketst` = t.`id` '
		. 'LEFT JOIN `clientes` AS c '
		. 'ON c.`idClientes` = t.`idCliente` '
		. 'LEFT JOIN `usuarios` AS u '
		. 'ON u.`id` = t.`idUsuario` '
		. 'WHERE `idTienda` =? AND t.`id` = ?';

	$resultsql = (new DB($BDTpv))->pquery($consulta, array($idTienda, $idSelec));
	if (mysqli_error($BDTpv)) {
		$fila['error'] = 'Error en la consulta ' . $BDTpv->errno;
	} else {
		if (!$resultsql->num_rows > 0) {
			$fila['error'] = ' No se a encontrado ticket cobrado';
		}
	}
	if ($resultsql = (new DB($BDTpv))->pquery($consulta, array($idTienda, $idSelec))) {
		while ($datos = $resultsql->fetch_assoc()) {
			$fila[] = $datos;
		}
	}

	//$fila['Nrow']= $resultsql->num_rows;
	//$fila['sql'] = $consulta;
	return $fila;
}

/* ******************************************************************************
 *  			FUNCIONES REPETIDAS Y COMUNES EN MODULOS CIERRES Y TPV	 		*
 * ****************************************************************************** */

function baseIva($BDTpv, $idticketst)
{
	//@ tabla : ticketstIva
	//@ campo : idticketst
	//@ Objetivo:
	//Agrupamos por iva, para obtener sumIva, sumBase

	//se le pasa idtickets, e iva, para recoger sum(importeIva) y suma(totalbase)
	//seria idtickets de ticketstIva es la relacion de id de ticketst, porque 2 usuarios pueden tener mismo NumTicket.


	// Nota: ($idticketst llega como lista separada por comas para un IN (...);
	// IN no es ligable con un unico ?, asi que saneamos cada id a int.)
	$idticketstInts = implode(',', array_map('intval', explode(',', (string) $idticketst)));
	$sql = 'SELECT SUM(`importeIva`) AS importeIva, SUM(`totalbase`) AS importeBase, iva '
		. ' FROM `ticketstIva` '
		. ' WHERE `idticketst` IN (' . $idticketstInts . ') GROUP BY `iva`';
	$resp = (new DB($BDTpv))->pquery($sql);
	$resultado = array();
	if ($resp->num_rows > 0) {
		$i = 0;
		while ($fila = $resp->fetch_assoc()) {
			$resultado['items'][$i] = $fila;
			$i++;
		}
		$resultado['sql'] = $sql;
	} else {
		$resultado = 0;
	}

	return $resultado;
}


function BusquedaClientes($busqueda, $BDTpv, $tabla)
{
	// @ Objetivo es buscar los clientes
	// @ Parametros
	// 	$busqueda --> Lo que vamos a buscar
	// 	$BDTpv--> Conexion
	//	$tabla--> tabla donde buscar.
	// Buscamos en los tres campos... Nombre, razon social, nif
	$resultado = array();
	$buscar1 = 'Nombre';
	$buscar2 = 'razonsocial';
	$buscar3 = 'nif';
	// $tabla es un IDENTIFICADOR: se valida con DB::ident(). $buscar1/2/3 son
	// constantes (nombres de columna) y los valores van ligados con ?.
	$sql = 'SELECT idClientes, nombre, razonsocial, nif  FROM ' . DB::ident($tabla) . ' WHERE ' . $buscar1 . ' LIKE ? OR '
		. $buscar2 . ' LIKE ? OR ' . $buscar3 . ' LIKE ?';
	$res = (new DB($BDTpv))->pquery($sql, array('%' . $busqueda . '%', '%' . $busqueda . '%', '%' . $busqueda . '%'));

	//compruebo error en consulta
	if (mysqli_error($BDTpv)) {
		$resultado['consulta'] = $sql;
		$resultado['error'] = $BDTpv->error_list;
		return $resultado;
	}

	$arr = array();
	$i = 0;
	//fetch_assoc es un boleano..
	while ($fila = $res->fetch_assoc()) {
		$arr[$i] = $fila;

		$resultado['datos'][0] = $fila;
		$resultado['datos'] = $arr;
		$i++;
	}
	return $resultado;
}

function htmlClientes($busqueda, $dedonde, $clientes = array())
{
	// @ Objetivo:
	// Montar el hmtl para mostrar con los clientes si los hubiera.
	// @ parametros:
	// 		$busqueda -> El valor a buscar,aunque puede venir vacio..
	//		$dedonde  -> Nos indica de donde viene. (tpv,cerrados,cobrados)
	$resultado = array();
	$n_dedonde = 0;
	if ($dedonde === 'cerrados') {
		$n_dedonde = 1;
	}
	if ($dedonde === 'cobrados') {
		$n_dedonde = 2;
	}
	$resultado['encontrados'] = count($clientes);
	// Creamos objeto en javascript de caja busqeuda.

	$resultado['html'] = '<label>Busqueda Cliente</label>'
		. '<input id="cajaBusquedacliente" name="valorCliente" placeholder="Buscar"'
		. 'size="13" data-obj="cajaBusquedacliente" value="'
		. $busqueda . '" onkeydown="controlEventos(event,' . "'" . 'cajaBusquedacliente' . "'" . ')" type="text">';

	if (count($clientes) > 10) {
		$resultado['html'] .= '<span>10 productos de ' . count($clientes) . '</span>';
	}
	$resultado['html'] .= '<table class="table table-striped"><thead>';
	$resultado['html'] .= ' <th></th>'; //cabecera blanca para boton agregar
	$resultado['html'] .= ' <th>Nombre</th>';
	$resultado['html'] .= ' <th>Razon social</th>';
	$resultado['html'] .= ' <th>NIF</th>';
	$resultado['html'] .= '</thead><tbody>';
	if (count($clientes) > 0) {
		$contad = 0;
		foreach ($clientes as $cliente) {
			$razonsocial_nombre = $cliente['nombre'] . ' - ' . $cliente['razonsocial'];
			$datos = 	"'" . $cliente['idClientes'] . "','" . addslashes(htmlentities($razonsocial_nombre, ENT_COMPAT)) . "'";
			$resultado['html'] .= '<tr id="Fila_' . $contad . '" class="FilaModal" onclick="cerrarModalClientes('
				. $datos . ',' . $n_dedonde . ');">'
				. '<td id="C' . $contad . '_Lin" >'
				. '<input id="N_' . $contad
				. '" class="FilaModal" name="filacliente" data-obj="idN" onkeydown="controlEventos(event,'
				. "'" . 'N_' . $contad . "'" . ')"  type="image"  alt="">'
				. '<span  class="glyphicon glyphicon-plus-sign agregar"></span></td>'
				. '<td>' . htmlspecialchars($cliente['nombre'], ENT_QUOTES) . '</td>'
				. '<td>' . htmlentities($cliente['razonsocial'], ENT_QUOTES) . '</td>'
				. '<td>' . $cliente['nif'] . '</td>'
				. '</tr>';
			$contad = $contad + 1;
			if ($contad === 10) {
				break;
			}
		}
	}
	$resultado['html'] .= '</tbody></table>';

	return $resultado;
}
// Busca los tipos de iva
function tiposIva($BDTpv, $tabla)
{
	// $tabla es un IDENTIFICADOR: se valida con DB::ident(). No hay valores que ligar.
	$sql = 'SELECT iva FROM ' . DB::ident($tabla);
	if ($ResConsulta = (new DB($BDTpv))->pquery($sql)) {
		while ($fila = $ResConsulta->fetch_assoc()) {
			$resultado[] = $fila;
		}
	}
	return $resultado;
}
//Suma el importe base y el importe iva de un determinado iva
function sumDatosIva($BDTpv, $iva, $filtro = '', $filtroParams = [])
{
	// @ Objetivo
	// Sumar bases de un iva de cierres indicados
	// @ Parametros:
	// 		$BDTvp -> (objeto) Conexion.
	// 		$iva -> El iva buscar.
	// 		$filtro-> Puede venir vacio, o el intervalo de fechas.
	if ($filtro !== '') {
		$filtro = ' AND ( c.' . $filtro . ')';
	}
	// $filtro es una condición sobre c.<columna> con placeholders (?); sus
	// valores llegan en $filtroParams (el llamante no concatena valores).
	$sql = 'SELECT c.FechaCierre,SUM(importe_base) AS base , SUM(importe_iva) AS iva from cierres_ivas as ci LEFT JOIN cierres as c ON ci.idCierre= c.idCierre where (ci.tipo_iva=?)' . $filtro;
	$ResConsulta = (new DB($BDTpv))->pquery($sql, array_merge(array($iva), $filtroParams));
	if ($ResConsulta) {
		while ($fila = $ResConsulta->fetch_assoc()) {
			$resultado = $fila;
		}
	} else {
		$resultado['consulta'] = $sql;
		$resultado['error'] = $BDTpv->error;
	}
	return $resultado;
}
// Devuelve la cantidad que facturo cada usuario en total entre uno cierres


function UsuariosCierre($BDTpv, $fecha1, $fecha2)
{
	$sql = 'select idUsuario, sum(importe) AS importe from cierres_usuarios_tickets where idUsuario in (select id from usuarios) and idCierre in (select idCierre from cierres where FechaCierre BETWEEN ? and ?) group by idUsuario ';
	if ($ResConsulta = (new DB($BDTpv))->pquery($sql, array($fecha1, $fecha2))) {
		while ($fila = $ResConsulta->fetch_assoc()) {
			$resultado[] = $fila;
		}
	}

	return $resultado;
}
//Según el id del usuario mostrar todos sus datos
function datosUsuario($BDTpv, $idUsuario)
{
	$sql = 'Select nombre from usuarios where id=?';
	$ResConsulta = (new DB($BDTpv))->pquery($sql, array($idUsuario));
	$fila = $ResConsulta->fetch_assoc();
	$resultado = $fila;
	return $resultado;
}
//MUestra todos las formasd de pago y el total de veces que se cobro con esa forma de pago en un intervalo de fechas
function cantMOdPago($BDTpv, $fecha1, $fecha2)
{
	$sql = 'select FormasPago, COUNT(FormasPago) as total, sum(importe) as importe from cierres_usuariosFormasPago where idCierre in (select idCierre from cierres where FechaCierre BETWEEN ? and ?) group by FormasPago';
	if ($ResConsulta = (new DB($BDTpv))->pquery($sql, array($fecha1, $fecha2))) {
		while ($fila = $ResConsulta->fetch_assoc()) {
			$resultado[] = $fila;
		}
	}

	return $resultado;
}
