<?php

require_once __DIR__ . '/../../../clases/DB.php';

class ClaseIncidencia
{
	// Los estados, por el valor que envía la ventana: hay que hacer algo, hecha, o en espera de alguien de fuera
	const ESTADOS = array(0 => 'Abierta', 1 => 'Resuelta', 2 => 'En espera');

	// Los documentos que se enlazan desde una incidencia, por su origen y su vista: su nombre y su pantalla
	// Los documentos que una incidencia enlaza, por origen y vista: su nombre, su enlace y de dónde se leen su
	// número y su proveedor o cliente —la tabla, su clave, la columna del número y la del tercero—. Las fichas de
	// proveedor y de cliente no tienen número: se nombran por su nombre.
	const DOCUMENTOS = array(
		'mod_compras' => array(
			'albaran' => array('Albarán de proveedor', 'modulos/mod_compras/albaran.php', 'albprot', 'id', 'Numalbpro', 'idProveedor'),
			'pedido' => array('Pedido a proveedor', 'modulos/mod_compras/pedido.php', 'pedprot', 'id', 'Numpedpro', 'idProveedor'),
			'factura' => array('Factura de proveedor', 'modulos/mod_compras/factura.php', 'facprot', 'id', 'Numfacpro', 'idProveedor'),
		),
		'mod_ventas' => array(
			'albaran' => array('Albarán de cliente', 'modulos/mod_venta/albaran.php', 'albclit', 'id', 'Numalbcli', 'idCliente'),
			'pedido' => array('Pedido de cliente', 'modulos/mod_venta/pedido.php', 'pedclit', 'id', 'Numpedcli', 'idCliente'),
			'factura' => array('Factura de cliente', 'modulos/mod_venta/factura.php', 'facclit', 'id', 'Numfaccli', 'idCliente'),
		),
		'mod_clientes' => array('cliente' => array('Cliente', 'modulos/mod_cliente/cliente.php', 'clientes', 'idClientes', null, 'idClientes')),
		'mod_proveedores' => array('proveedor' => array('Proveedor', 'modulos/mod_proveedor/proveedor.php', 'proveedores', 'idProveedor', null, 'idProveedor')),
	);

	// De qué documentos viene cada uno, por la tabla que los enlaza al recibir un pedido o al facturar un albarán:
	// la vista del anterior, la tabla, la columna del documento y la del anterior
	const ANTERIORES = array(
		'mod_compras' => array(
			'albaran' => array(array('pedido', 'pedproAlb', 'idAlbaran', 'idPedido')),
			'factura' => array(array('albaran', 'albprofac', 'idFactura', 'idAlbaran')),
		),
		'mod_ventas' => array(
			'albaran' => array(array('pedido', 'pedcliAlb', 'idAlbaran', 'idPedido')),
			'factura' => array(array('albaran', 'albclifac', 'idFactura', 'idAlbaran')),
		),
	);

	// El nombre de un proveedor o de un cliente, por la columna que lo enlaza
	const TERCEROS = array(
		'idProveedor' => array('proveedores', 'idProveedor', "COALESCE(NULLIF(t.nombrecomercial, ''), t.razonsocial)"),
		'idCliente' => array('clientes', 'idClientes', 't.Nombre'),
		'idClientes' => array('clientes', 'idClientes', 't.Nombre'),
	);

	public $num_incidencia  = 0; // Cuántas incidencias hay: los números distintos de sus anotaciones.
	public $db;          // La conexión
	public $id_usuario;  // El usuario de la sesión

	public function __construct($conexion)
	{
		$this->db = $conexion;
	}
	public function consulta($sql, $params = [])
	{
		try {
			return (new DB($this->db))->pquery($sql, $params);
		} catch (\Throwable $e) {
			return array('consulta' => $sql, 'error' => $e->getMessage());
		}
	}

	public function GetNumRows()
	{
		// @ Objetivo
		// Cuántas incidencias hay: los números distintos de sus anotaciones.
		$respuesta = $this->consulta('SELECT COUNT(DISTINCT num_incidencia) as num_reg FROM modulo_incidencia');
		$this->num_incidencia = (int) $respuesta->fetch_object()->num_reg;
		return $this->num_incidencia;
	}
	public function todasIncidenciasLimite($limite, $params = [])
	{
		//@Objetivo :
		//Listar todas las incidencias con el límite del páginado
		//Devuelve errores en caso de que el sql muestre un error
		$respuesta = array();
		$db = $this->db;
		$sql = 'SELECT a.id as id , a.`num_incidencia` as num_incidencia ,
		 a.fecha_creacion as fecha , a.dedonde as dedonde,
		 a.estado as estado, b.nombre as nombre , a.mensaje as mensaje
		 from modulo_incidencia as a INNER JOIN usuarios as b
		 on a.id_usuario=b.id  where a.id in  (select max(id)
		 from modulo_incidencia GROUP by num_incidencia) ' . $limite;
		$smt = $this->consulta($sql, $params);
		if (gettype($smt) === 'array') {
			$respuesta['error'] = $smt['error'];
			$respuesta['consulta'] = $sql;
		} else {
			while ($result = $smt->fetch_assoc()) {
				$respuesta['NItems'][] = $result;
			}
		}
		$respuesta['consulta'] = $sql;
		return $respuesta;
	}
	public function datosIncidencia($idIncidencia)
	{
		//Objetivo:
		//Mostrar los datos de un id de incidencia
		//Muestra los errores de sql
		$db = $this->db;
		$sql = 'select * from modulo_incidencia where id=?';
		$smt = $this->consulta($sql, array($idIncidencia));
		if (gettype($smt) === 'array') {
			$respuesta['error'] = $smt['error'];
			$respuesta['consulta'] = $smt['consulta'];
			return $respuesta;
		} else {
			if ($result = $smt->fetch_assoc()) {
				$incidencia = $result;
			}
			return $incidencia;
		}
	}
	public function incidenciasNumero($numeroIncidencia)
	{
		// @ Objetivo
		// Mostrar todos los registro de una misma incidencia, ya que un num_inciencia pruede tener varios registros
		$db = $this->db;
		$sql = 'select a.* ,  b.username from modulo_incidencia as a inner JOIN
		usuarios as b on a.id_usuario=b.id where num_incidencia=? ORDER BY a.id';
		$smt = $this->consulta($sql, array($numeroIncidencia));
		if (gettype($smt) === 'array') {
			$respuesta['error'] = $smt['error'];
			$respuesta['consulta'] = $smt['consulta'];
			return $respuesta;
		} else {
			$incidenciaPrincipal = array();
			while ($result = $smt->fetch_assoc()) {
				array_push($incidenciaPrincipal, $result);
			}
			return $incidenciaPrincipal;
		}
	}

	public function abrirDesde($origen, $post, $ClasePermisos)
	{
		// @ Objetivo
		// Abrir la ventana de incidencia desde cualquier módulo: cada uno da su origen y lo que envía su pantalla.
		// El propio módulo de incidencias da 'mod_incidencia': su ventana no lleva documento.
		$numIncidencia = isset($post['numIncidencia']) ? (int) $post['numIncidencia'] : 0;
		$rechazo = $this->rechazoSinPermiso($numIncidencia, $ClasePermisos);
		if ($rechazo !== null) {
			return $rechazo;
		}
		$vista = isset($post['dedonde']) ? $post['dedonde'] : '';
		// La configuración llega como una lista; si no llega, vacía
		$configuracion = (isset($post['configuracion']) && is_array($post['configuracion'])) ? $post['configuracion'] : array();
		if ($origen === 'mod_incidencia') {
			$datos = json_encode(array('vista' => $vista));
			$dedondeVentana = $origen;
		} else {
			// El documento, tal como llega: las adjuntas lo buscan así
			$idReal = isset($post['idReal']) ? $post['idReal'] : 0;
			$datos = json_encode(array('vista' => $vista, 'idReal' => $idReal));
			$dedondeVentana = $vista;
		}
		$respuesta = array();
		// El documento del que sale, por su nombre
		$nombreDocumento = '';
		if ($origen !== 'mod_incidencia' && (int) $idReal > 0) {
			$nombreDocumento = $this->nombreDocumento($origen, $vista, $idReal)['nombre'];
		}
		// «Añadir a» ofrece todas a quien puede verlas; al resto, aquellas en las que puede escribir
		$this->obtenerUsuarioActual();
		$abiertasDe = $this->puedeVerTodas($ClasePermisos) ? 0 : (int) $this->id_usuario;
		// Las incidencias del proveedor o cliente del documento, para ofrecerlas primero
		$deSuTercero = array();
		if ($origen !== 'mod_incidencia' && (int) $idReal > 0) {
			$tercero = $this->terceroDe($origen, $vista, $idReal);
			if (!empty($tercero)) {
				$titulo = $tercero[0] === 'idProveedor' ? 'De este proveedor' : 'De este cliente';
				$deSuTercero = array('titulo' => $titulo, 'numeros' => $this->incidenciasDeTercero($tercero[0], $tercero[1]));
			}
		}
		$respuesta['html'] = $this->htmlModalIncidencia($datos, $dedondeVentana, $configuracion, self::ESTADOS[0], $numIncidencia, $nombreDocumento, $abiertasDe, $deSuTercero);
		$respuesta['datos'] = $datos;
		return $respuesta;
	}

	public function guardarDesde($origen, $post, $ClasePermisos)
	{
		// @ Objetivo
		// Guardar la incidencia o la respuesta desde cualquier módulo, con su origen. El propio módulo de
		// incidencias guarda el origen que envía su ventana. Sin mensaje no se guarda nada.
		$numIncidencia = isset($post['numIncidencia']) ? (int) $post['numIncidencia'] : 0;
		$rechazo = $this->rechazoSinPermiso($numIncidencia, $ClasePermisos);
		if ($rechazo !== null) {
			return $rechazo;
		}
		$mensaje = isset($post['mensaje']) ? (string) $post['mensaje'] : '';
		if ($mensaje === '') {
			return array();
		}
		$datos = isset($post['datos']) ? $post['datos'] : '{}';
		$usuarioSelect = isset($post['usuarioSelec']) ? (int) $post['usuarioSelec'] : 0;
		if ($usuarioSelect > 0) {
			// El usuario elegido en la ventana va en los datos, como texto
			$objeto = json_decode($datos);
			if (is_object($objeto)) {
				$objeto->usuarioSelec = (string) $post['usuarioSelec'];
				$datos = json_encode($objeto);
			}
		}
		$dedonde = $origen === 'mod_incidencia' ? (isset($post['dedonde']) ? $post['dedonde'] : '') : $origen;
		$estado = isset($post['estado']) ? $post['estado'] : '0';
		// Toda incidencia tiene responsable: sin usuario elegido, quien la crea
		return $this->addIncidencia($dedonde, $datos, $mensaje, $estado, $numIncidencia, true);
	}

	private function rechazoSinPermiso($numIncidencia, $ClasePermisos)
	{
		// @ Objetivo
		// Una incidencia nueva pide el permiso de crear; una respuesta, el de responder.
		if ($numIncidencia > 0) {
			$permitido = is_object($ClasePermisos) && $ClasePermisos->getAccion('responder', array('modulo' => 'mod_incidencias', 'vista' => 'incidencia.php')) == 1;
			if (!$permitido) {
				return array('error' => 'No tiene permiso para responder incidencias.');
			}
			// Y escribe en ella su responsable, quien la creó o quien puede ver todas
			$this->obtenerUsuarioActual();
			if (!$this->puedeEscribir($numIncidencia, $this->id_usuario, $ClasePermisos)) {
				return array('error' => 'Solo su responsable, quien la creó o quien puede ver todas escribe en esta incidencia.');
			}
			return null;
		}
		$permitido = is_object($ClasePermisos) && $ClasePermisos->getAccion('crear', array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php')) == 1;
		return $permitido ? null : array('error' => 'No tiene permiso para crear incidencias.');
	}

	public function puedeVerTodas($ClasePermisos)
	{
		// @ Objetivo
		// Si el usuario ve todas las incidencias: la acción VerTodas del listado. El administrador la tiene siempre.
		return is_object($ClasePermisos) && $ClasePermisos->getAccion('VerTodas', array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php')) == 1;
	}

	public function esSuya($numero, $idUsuario)
	{
		// @ Objetivo
		// Si una incidencia es del usuario: es su responsable, la creó, o escribió o se la pasaron en alguno de sus pasos.
		$sql = 'SELECT 1 FROM modulo_incidenciat WHERE id = ? AND (id_responsable = ? OR id_usuario = ?)'
			. ' UNION SELECT 1 FROM modulo_incidencia WHERE num_incidencia = ? AND (id_usuario = ? OR id_asignado = ?)';
		$smt = $this->consulta($sql, array((int) $numero, (int) $idUsuario, (int) $idUsuario, (int) $numero, (int) $idUsuario, (int) $idUsuario));
		if (gettype($smt) === 'array') {
			return false;
		}
		return $smt->fetch_row() !== null;
	}

	public function puedeEscribir($numero, $idUsuario, $ClasePermisos)
	{
		// @ Objetivo
		// Si el usuario puede escribir en una incidencia —responder, pasarla, resolverla, añadirle un documento—: con
		// el permiso de responder, y siendo su responsable, quien la creó o quien puede ver todas.
		if (!is_object($ClasePermisos) || $ClasePermisos->getAccion('responder', array('modulo' => 'mod_incidencias', 'vista' => 'incidencia.php')) != 1) {
			return false;
		}
		if ($this->puedeVerTodas($ClasePermisos)) {
			return true;
		}
		$cabecera = $this->cabecera($numero);
		if (empty($cabecera)) {
			return false;
		}
		return (int) $cabecera['id_responsable'] === (int) $idUsuario || (int) $cabecera['id_usuario'] === (int) $idUsuario;
	}

	public function addIncidencia($dedonde, $datos, $mensaje, $estado, $numIncidencia, $responsablePorDefecto = false)
	{
		// Objetivo es añadir una nueva incidencia o la respuesta de una incidencia.
		$db = $this->db;
		$this->obtenerUsuarioActual();
		$usuario = $this->id_usuario;
		// El estado por su nombre; otro valor, abierta
		$estado = (in_array((string) $estado, array('0', '1', '2'), true)) ? self::ESTADOS[(int) $estado] : self::ESTADOS[0];
		// El documento y el responsable de la anotación, desde sus datos: el documento solo si el identificador es un
		// número mayor que cero; el responsable, el usuario elegido en la ventana, si lo hay.
		$objeto = json_decode((string) $datos, true);
		$vista = null;
		$idDocumento = null;
		$idAsignado = null;
		if (is_array($objeto)) {
			if (isset($objeto['idReal'], $objeto['vista']) && preg_match('/^[0-9]+$/', (string) $objeto['idReal']) && (int) $objeto['idReal'] > 0) {
				$vista = (string) $objeto['vista'];
				$idDocumento = (int) $objeto['idReal'];
			}
			if (isset($objeto['usuarioSelec']) && preg_match('/^[0-9]+$/', (string) $objeto['usuarioSelec']) && (int) $objeto['usuarioSelec'] > 0) {
				$idAsignado = (int) $objeto['usuarioSelec'];
			}
		}
		if ($responsablePorDefecto && $idAsignado === null && (int) $numIncidencia <= 0) {
			$idAsignado = (int) $usuario;
		}
		$respuesta = array();
		// Todo o nada: la cabecera y la anotación juntas
		$dentro = $this->empezarTransaccion();
		try {
			// La hora de la base, la misma para la cabecera y la anotación
			$ahora = (new DB($db))->pquery('SELECT NOW()')->fetch_row()[0];
			if ($numIncidencia > 0) {
				// Una respuesta, solo a una incidencia que existe
				$cabecera = (new DB($db))->pquery('SELECT id FROM modulo_incidenciat WHERE id = ?', array((int) $numIncidencia));
				if (!$cabecera->fetch_assoc()) {
					throw new \RuntimeException('No existe la incidencia nº ' . (int) $numIncidencia . '.');
				}
				$num = (int) $numIncidencia;
			} else {
				// Una incidencia nueva: su cabecera, con el número siguiente al mayor; la clave primaria impide que dos
				// altas lo repitan: la segunda se rechaza y no se mezclan
				$num = (int) (new DB($db))->pquery('SELECT GREATEST((SELECT COALESCE(MAX(id), 0) FROM modulo_incidenciat), (SELECT COALESCE(MAX(num_incidencia), 0) FROM modulo_incidencia)) + 1')->fetch_row()[0];
				(new DB($db))->insert('modulo_incidenciat', array(
					'id' => $num, 'estado' => $estado, 'id_responsable' => $idAsignado, 'id_usuario' => $usuario,
					'fecha_creacion' => $ahora, 'origen' => $dedonde, 'fecha_actividad' => $ahora,
				));
			}
			// La anotación, con su documento y su responsable; lo que falta va como NULL
			$respuesta['id'] = (new DB($db))->insert('modulo_incidencia', array(
				'num_incidencia' => $num, 'fecha_creacion' => $ahora, 'id_usuario' => $usuario, 'dedonde' => $dedonde,
				'mensaje' => $mensaje, 'datos' => $datos, 'estado' => $estado,
				'id_asignado' => $idAsignado, 'vista' => $vista, 'id_documento' => $idDocumento,
			));
			// La cabecera toma el estado y la fecha de la anotación, y su responsable si lo fija
			$cambios = array('estado' => $estado, 'fecha_actividad' => $ahora);
			if ($idAsignado !== null) {
				$cambios['id_responsable'] = $idAsignado;
			}
			(new DB($db))->update('modulo_incidenciat', $cambios, array('id' => $num));
			$this->terminarTransaccion($dentro, true);
		} catch (\Throwable $e) {
			$this->terminarTransaccion($dentro, false);
			$respuesta = array();
			$respuesta['error'] = array(
				'tipo' => 'danger',
				'mensaje' => 'Error al insertar la incidencia: ' . $e->getMessage()
			);
		}
		// La sentencia no va en la respuesta: llega al navegador
		return $respuesta;
	}

	private function empezarTransaccion()
	{
		// @ Objetivo
		// Empezar el alta. Si la conexión ya está dentro de una transacción, con un punto de guardado, para no
		// confirmar la de quien llama; si no, con una propia. Devuelve si ya estaba dentro.
		$dentro = (int) (new DB($this->db))->pquery('SELECT @@in_transaction')->fetch_row()[0] === 1;
		if ($dentro) {
			$this->db->savepoint('alta_incidencia');
		} else {
			$this->db->begin_transaction();
		}
		return $dentro;
	}

	private function terminarTransaccion($dentro, $confirmar)
	{
		// @ Objetivo
		// Confirmar o deshacer el alta, como se empezó.
		if ($dentro && $confirmar) {
			$this->db->release_savepoint('alta_incidencia');
		} elseif ($dentro) {
			(new DB($this->db))->execute('ROLLBACK TO SAVEPOINT alta_incidencia');
		} elseif ($confirmar) {
			$this->db->commit();
		} else {
			$this->db->rollback();
		}
	}

	public function obtenerUsuarioActual()
	{
		// Objetivo:
		// Obtener el usuario actual y guardar en el objeto la propiedad id_usuario.
		$Usuario = $_SESSION['usuarioTpv'];
		$this->id_usuario = $Usuario['id'];
		return $Usuario;
	}


	public function htmlModalIncidencia($datos, $dedonde, $configuracion, $estado, $numIncidencia, $nombreDocumento = '', $abiertasDe = 0, $deSuTercero = array())
	{
		// @ Objetivo
		// 	Mostrar el contenido del modal de incidencias
		$db = $this->db;
		$this->obtenerUsuarioActual();
		$usuario = $this->id_usuario;
		$select = "Si";
		$usuDeft = 1;
		foreach ($configuracion as $config) {
			switch ($config['descripcion']) {
				case 'mostrar_Select':
					$select = $config['valor'];
					break;
				case 'usuario_Defecto':
					$usuDeft = $config['valor'];
					break;
			}
		}
		// Al responder, el responsable y el estado de ahora: pasarla a otro es una decisión
		if ($numIncidencia > 0) {
			$cabecera = $this->cabecera($numIncidencia);
			if (!empty($cabecera['id_responsable'])) {
				$usuDeft = (int) $cabecera['id_responsable'];
			}
			if (!empty($cabecera['estado'])) {
				$estado = $cabecera['estado'];
			}
		}
		if ($select == "Si") {
			// Los usuarios del selector: solo los activos, la misma regla que el inicio de sesión
			$sql = 'select * from usuarios where estado="activo"';
			$smt = $this->consulta($sql);
			$usuariosSelect = array();
			while ($result = $smt->fetch_assoc()) {
				array_push($usuariosSelect, $result);
			}
		}
		$datosPrincipales = json_decode($datos);
		$html = "";
		$html .= '<div class="col-md-12">'
			. '<div class="col-md-6">'
			. '<label>Fecha:</label>'
			. '<input type="date" name="inci_fecha" id="inci_fecha" value="' . date("Y-m-d") . '" readonly="">'
			. '</div>'
			. '<div class="col-md-6">'
			. '<label>Dedonde:</label>'
			. '<input type="text" name="inci_dedonde" id="inci_dedonde" value="' . htmlspecialchars((string) $dedonde, ENT_QUOTES) . '" readonly="">'
			. '</div>'
			. '</div>'
			. '<div class="col-md-12">'

			. '<div class="col-md-6">'
			. '<label>Estado:</label>';
		$datosDocumento = json_decode((string) $datos, true);
		$documento = is_array($datosDocumento) && isset($datosDocumento['idReal']) && (int) $datosDocumento['idReal'] > 0;
		if ($numIncidencia > 0) {
			// Si hay numero incidencia se puede cambiar estado...
			// Solo se marca el estado que se propone: el que recibe la ventana, o abierta
			$estados = self::ESTADOS;
			$propuesto = in_array($estado, $estados, true) ? $estado : self::ESTADOS[0];
			$html .= '<select name="inci_estado" id="inci_estado">';
			foreach ($estados as $valor => $nombre) {
				$html .= '<option value=' . $valor . ($nombre === $propuesto ? ' selected' : '') . '>' . $nombre . '</option>';
			}
			$html .= '</select>';
		} elseif ($documento) {
			// Desde un documento, el estado se elige al añadirlo a una incidencia: con una nueva, fijo en abierta
			$html .= '<select name="inci_estado" id="inci_estado" disabled>';
			foreach (self::ESTADOS as $valor => $nombre) {
				$html .= '<option value=' . $valor . ($valor === 0 ? ' selected' : '') . '>' . $nombre . '</option>';
			}
			$html .= '</select>';
		} else {
			$html .= '<input type="text" name="inci_estado" id="inci_estado" value="' . htmlspecialchars((string) $estado, ENT_QUOTES) . '" readonly="">';
		}
		// Desde un documento, añadirlo a una incidencia abierta en lugar de crear otra; primero, las de su proveedor o
		// cliente, en su grupo
		if ($numIncidencia <= 0 && $documento) {
			$numerosDelTercero = isset($deSuTercero['numeros']) ? $deSuTercero['numeros'] : array();
			$delTercero = '';
			$otras = '';
			foreach ($this->incidenciasAbiertas($abiertasDe, $numerosDelTercero) as $abierta) {
				$opcion = '<option value="' . (int) $abierta['id'] . '" data-estado="' . (int) $abierta['valorEstado'] . '">nº ' . (int) $abierta['id']
					. ' — ' . htmlspecialchars(mb_substr((string) $abierta['asunto'], 0, 60), ENT_QUOTES) . '</option>';
				if (in_array((int) $abierta['id'], $numerosDelTercero, true)) {
					$delTercero .= $opcion;
				} else {
					$otras .= $opcion;
				}
			}
			$html .= '<div class="col-md-12">'
				. '<label>Añadir a:</label>'
				. '<select id="anadirAIncidencia" onchange="elegirIncidenciaParaAnadir(this)">'
				. '<option value="0" data-estado="">Una nueva</option>';
			if ($delTercero !== '') {
				$html .= '<optgroup label="' . htmlspecialchars($deSuTercero['titulo'], ENT_QUOTES) . '">' . $delTercero . '</optgroup>'
					. '<optgroup label="Otras">' . $otras . '</optgroup>';
			} else {
				$html .= $otras;
			}
			$html .= '</select>'
				. '</div>';
		}
		$html .= '</div>'
			. '<div class="col-md-6">';
		if ($select == "Si") {
			$html .= '<label>Responsable:</label>'
				. '<select name="usuarioSelec" id="usuarioSelec">';
			foreach ($usuariosSelect as $usu) {
				if ($usu['id'] == $usuDeft) {
					$html .= '<option value=' . $usu['id'] . ' selected>' . htmlspecialchars((string) $usu['username'], ENT_QUOTES) . '</option>';
				} else {
					$html .= '<option value=' . $usu['id'] . ' >' . htmlspecialchars((string) $usu['username'], ENT_QUOTES) . '</option>';
				}
			}
			$html .= '</select>';
		}
		$html .= '</div>'
			. '</div>'
			. '<div class="col-md-12">'
			. '<label>Mensaje:</label>'
			. '<textarea  rows="4" cols="60" maxlength="2000" name="inci_mensaje" id="inci_mensaje"></textarea>'
			. '</div>'
			. ($nombreDocumento !== '' ? '<div class="col-md-12"><label>Documento:</label> ' . htmlspecialchars($nombreDocumento, ENT_QUOTES) . '</div>' : '')
			// Los datos viajan ocultos: el documento y la vista de la que sale
			. '<input type="hidden" name="inci_datos" id="inci_datos" value="' . htmlspecialchars((string) $datos, ENT_QUOTES) . '">'
			. '<div class="text-right">'
			. '<a class="btn btn-primary" onclick="enviarIncidencia();" >Guardar</a>'
			. '<input type="hidden" name="numIncidencia" id="numIncidencia" value=' . $numIncidencia . '>'
			. '<input type="hidden" name="inci_usuario" id="inci_usuario" value="' . htmlspecialchars((string) $usuario, ENT_QUOTES) . '">'
			. '</div>';
		return $html;
	}
	public function incidenciasAdjuntas($idReal, $dedonde, $vista)
	{
		//OBjetivo: cargar las incidencias adjuntas de un documento (compras : albaranes, pedidos y facturas , ventas :
		//albaranes, pedidos y facturas)
		//Parametros:
		//idReal: id del documento
		//dedonde: el módulo del documento ej: compras, ventas ...
		//vista: vista del documento ej albaran, pedidos , facturas
		$db = $this->db;
		// Por las columnas del documento, comparadas como valores; una anotación sin documento en sus columnas —lo
		// que el parche no pudo convertir—, por el texto de los datos, como antes
		$sql = 'SELECT a.*, c.estado AS estadoActual, r.nombre AS responsable FROM `modulo_incidencia` a'
			. ' LEFT JOIN modulo_incidenciat c ON c.id = a.num_incidencia LEFT JOIN usuarios r ON r.id = c.id_responsable'
			. ' WHERE a.`dedonde` = ?'
			. ' AND ((a.`vista` = ? AND a.`id_documento` = ?) OR (a.`id_documento` IS NULL AND a.datos LIKE ?))';
		$like = '%"vista":"' . $vista . '","idReal":"' . $idReal . '"%';
		$smt = $this->consulta($sql, array($dedonde, $vista, (int) $idReal, $like));
		if (gettype($smt) === 'array') {
			$respuesta['error'] = $smt['error'];
			$respuesta['consulta'] = $sql;
			return $respuesta;
		} else {
			$incidenciaPrincipal = array();
			while ($result = $smt->fetch_assoc()) {

				array_push($incidenciaPrincipal, $result);
			}
			return $incidenciaPrincipal;
		}
	}
	public function incidenciasSinResolverUsuario($idUsuario)
	{
		// @ Objetivo
		// Las incidencias asignadas a un usuario que no están resueltas, por su estado actual: el número, la fecha y
		// el origen de la cabecera, y de qué va —el primer mensaje—.
		$sql = 'SELECT c.id AS num_incidencia, c.fecha_creacion, c.origen AS dedonde, c.estado,'
			. ' (SELECT p.mensaje FROM modulo_incidencia p WHERE p.num_incidencia = c.id ORDER BY p.id LIMIT 1) AS mensaje'
			. ' FROM modulo_incidenciat c WHERE c.id_responsable = ? AND c.estado <> ? ORDER BY c.fecha_creacion';
		$smt = $this->consulta($sql, array((int) $idUsuario, self::ESTADOS[1]));
		if (gettype($smt) === 'array') {
			return array('error' => $smt['error'], 'consulta' => $smt['consulta']);
		}
		$incidencias = array();
		while ($fila = $smt->fetch_assoc()) {
			$incidencias[] = $fila;
		}
		return $incidencias;
	}

	public function cuantasSinResolverDe($idUsuario)
	{
		// @ Objetivo
		// Cuántas incidencias tiene asignadas un usuario sin resolver, para el aviso del menú. Si la consulta falla,
		// ninguna: el menú sale igual.
		try {
			$smt = (new DB($this->db))->pquery('SELECT COUNT(*) FROM modulo_incidenciat WHERE id_responsable = ? AND estado <> ?', array((int) $idUsuario, self::ESTADOS[1]));
			return (int) $smt->fetch_row()[0];
		} catch (\Throwable $e) {
			return 0;
		}
	}

	public function nombreDocumento($origen, $vista, $id)
	{
		// @ Objetivo
		// El nombre y el enlace de un documento: su número y su proveedor o cliente —una ficha, su nombre—. Uno que
		// no está en la base, o sin número, lo dice, sin enlace; uno que no está en la lista, con su vista, sin enlace.
		if (!isset(self::DOCUMENTOS[$origen][$vista])) {
			return array('nombre' => $vista . ' nº ' . (int) $id, 'enlace' => null);
		}
		$documento = self::DOCUMENTOS[$origen][$vista];
		$enlace = $documento[1] . '?id=' . (int) $id;
		// Su número y su proveedor o cliente, por su clave
		$tercero = self::TERCEROS[$documento[5]];
		$columnaNumero = $documento[4] === null ? 'NULL' : 'd.' . $documento[4];
		$sql = 'SELECT ' . $columnaNumero . ' AS numero, ' . $tercero[2] . ' AS tercero FROM ' . $documento[2] . ' d'
			. ' LEFT JOIN ' . $tercero[0] . ' t ON t.' . $tercero[1] . ' = d.' . $documento[5]
			. ' WHERE d.' . $documento[3] . ' = ?';
		$smt = $this->consulta($sql, array((int) $id));
		$fila = gettype($smt) === 'array' ? null : $smt->fetch_assoc();
		if ($documento[4] === null && $fila && (string) $fila['tercero'] !== '') {
			// Una ficha, por su nombre
			return array('nombre' => $documento[0] . ' ' . $fila['tercero'], 'enlace' => $enlace);
		}
		if ($documento[4] !== null && $fila && $fila['numero'] !== null) {
			$nombre = $documento[0] . ' nº ' . $fila['numero'];
			if ((string) $fila['tercero'] !== '') {
				$nombre .= ' — ' . $fila['tercero'];
			}
			return array('nombre' => $nombre, 'enlace' => $enlace);
		}
		// Uno que ya no está, o sin número, dicho así y sin enlace: con el año nuevo los identificadores vuelven a
		// empezar, y el suyo llevaría a otro documento
		return array('nombre' => $documento[0] . ' que ya no está (id ' . (int) $id . ')', 'enlace' => null);
	}

	public function terceroDe($origen, $vista, $id)
	{
		// @ Objetivo
		// El proveedor o el cliente de un documento: la columna que lo enlaza ('idProveedor' o 'idCliente') y su
		// identificador. Vacío si el documento no está en la lista o en la base.
		if (!isset(self::DOCUMENTOS[$origen][$vista])) {
			return array();
		}
		$documento = self::DOCUMENTOS[$origen][$vista];
		$smt = $this->consulta('SELECT ' . $documento[5] . ' FROM ' . $documento[2] . ' WHERE ' . $documento[3] . ' = ?', array((int) $id));
		$fila = gettype($smt) === 'array' ? null : $smt->fetch_row();
		if (!$fila || (int) $fila[0] <= 0) {
			return array();
		}
		// La ficha de un cliente lo enlaza por su clave, que se llama distinto
		$columna = $documento[5] === 'idClientes' ? 'idCliente' : $documento[5];
		return array($columna, (int) $fila[0]);
	}

	public function incidenciasDeTercero($columna, $id)
	{
		// @ Objetivo
		// Los números de las incidencias con alguna anotación en un documento de ese proveedor o cliente, o en su
		// ficha: una consulta por cada clase de documento de la lista que lo enlaza.
		$numeros = array();
		foreach (self::DOCUMENTOS as $origen => $vistas) {
			foreach ($vistas as $vista => $documento) {
				$columnaDocumento = $documento[5] === 'idClientes' ? 'idCliente' : $documento[5];
				if ($columnaDocumento !== $columna) {
					continue;
				}
				$sql = 'SELECT DISTINCT a.num_incidencia FROM modulo_incidencia a JOIN ' . $documento[2] . ' d ON d.' . $documento[3] . ' = a.id_documento'
					. ' WHERE a.dedonde = ? AND a.vista = ? AND d.' . $documento[5] . ' = ?';
				$smt = $this->consulta($sql, array($origen, $vista, (int) $id));
				if (gettype($smt) === 'array') {
					continue;
				}
				while ($fila = $smt->fetch_row()) {
					$numeros[(int) $fila[0]] = (int) $fila[0];
				}
			}
		}
		return array_values($numeros);
	}

	public function incidenciasDeLaFicha($columna, $id)
	{
		// @ Objetivo
		// Las incidencias de la ficha de un proveedor o de un cliente: las de la ficha y las de todos sus documentos,
		// por su primera anotación —de qué va—; y las antiguas de la ficha sin el documento en sus columnas, como sus
		// adjuntas. Una fila por incidencia, en orden de número.
		$porNumero = array();
		$numeros = $this->incidenciasDeTercero($columna, $id);
		if (!empty($numeros)) {
			$sql = 'SELECT a.*, c.estado AS estadoActual, r.nombre AS responsable FROM modulo_incidencia a'
				. ' JOIN (SELECT num_incidencia, MIN(id) AS primera FROM modulo_incidencia WHERE num_incidencia IN (' . implode(',', array_map('intval', $numeros)) . ') GROUP BY num_incidencia) p ON p.primera = a.id'
				. ' LEFT JOIN modulo_incidenciat c ON c.id = a.num_incidencia LEFT JOIN usuarios r ON r.id = c.id_responsable';
			$smt = $this->consulta($sql);
			if (gettype($smt) !== 'array') {
				while ($fila = $smt->fetch_assoc()) {
					$porNumero[(int) $fila['num_incidencia']] = $fila;
				}
			}
		}
		$ficha = $columna === 'idProveedor' ? array('mod_proveedores', 'proveedor') : array('mod_clientes', 'cliente');
		$adjuntas = $this->incidenciasAdjuntas($id, $ficha[0], $ficha[1]);
		if (!isset($adjuntas['error'])) {
			foreach ($adjuntas as $fila) {
				if (!isset($porNumero[(int) $fila['num_incidencia']])) {
					$porNumero[(int) $fila['num_incidencia']] = $fila;
				}
			}
		}
		ksort($porNumero);
		return array_values($porNumero);
	}

	public function documentosDe($numero)
	{
		// @ Objetivo
		// Los documentos de una incidencia —los distintos de sus anotaciones—, con su nombre y su enlace; uno que no
		// está en la lista, con su vista y su número, sin enlace.
		$smt = $this->consulta('SELECT dedonde, vista, id_documento, MIN(id) AS primera FROM modulo_incidencia'
			. ' WHERE num_incidencia = ? AND id_documento IS NOT NULL GROUP BY dedonde, vista, id_documento ORDER BY primera', array((int) $numero));
		$documentos = array();
		if (gettype($smt) === 'array') {
			return $documentos;
		}
		while ($fila = $smt->fetch_assoc()) {
			$documentos[] = $this->nombreDocumento($fila['dedonde'], $fila['vista'], $fila['id_documento']);
		}
		return $documentos;
	}

	public function incidenciasDelDocumento($idReal, $dedonde, $vista)
	{
		// @ Objetivo
		// Las incidencias de un documento y las de los documentos de los que viene: un albarán, las de sus pedidos;
		// una factura, las de sus albaranes y las de los pedidos de esos albaranes.
		$filas = $this->incidenciasAdjuntas($idReal, $dedonde, $vista);
		if (isset($filas['error'])) {
			return $filas;
		}
		if (!isset(self::ANTERIORES[$dedonde][$vista])) {
			return $filas;
		}
		foreach (self::ANTERIORES[$dedonde][$vista] as $anterior) {
			$smt = $this->consulta('SELECT DISTINCT ' . $anterior[3] . ' FROM ' . $anterior[1] . ' WHERE ' . $anterior[2] . ' = ? AND ' . $anterior[3] . ' > 0', array((int) $idReal));
			if (gettype($smt) === 'array') {
				continue;
			}
			while ($fila = $smt->fetch_row()) {
				// El anterior, con los suyos
				$delAnterior = $this->incidenciasDelDocumento((int) $fila[0], $dedonde, $anterior[0]);
				if (!isset($delAnterior['error'])) {
					$filas = array_merge($filas, $delAnterior);
				}
			}
		}
		return $filas;
	}

	public function htmlAdjuntas($filas)
	{
		// @ Objetivo
		// Las incidencias de un documento, una fila por incidencia: su número enlazado a la ficha, de qué va —su
		// primera anotación— con su fecha, su estado y su responsable. Solo da forma a las filas que recibe.
		$incidencias = array();
		foreach ($filas as $n => $fila) {
			$clave = isset($fila['num_incidencia']) ? 'n' . (int) $fila['num_incidencia'] : 'f' . $n;
			if (!isset($incidencias[$clave])) {
				$incidencias[$clave] = $fila;
			}
		}
		if (empty($incidencias)) {
			// Sin incidencias, nada: el documento no enseña la ventana
			return '';
		}
		$html = '<table class="table table-striped">'
			. '<thead><tr><th>Nº</th><th>Fecha</th><th>De qué va</th><th>Estado</th><th>Responsable</th></tr></thead><tbody>';
		foreach ($incidencias as $fila) {
			$numero = isset($fila['num_incidencia']) ? (int) $fila['num_incidencia'] : 0;
			$estado = isset($fila['estadoActual']) ? $fila['estadoActual'] : (isset($fila['estado']) ? $fila['estado'] : '');
			$html .= '<tr class="incidenciaAdjunta">'
				. '<td>' . ($numero > 0 ? '<a href="../mod_incidencias/incidencia.php?id=' . $numero . '">nº ' . $numero . '</a>' : '') . '</td>'
				. '<td>' . htmlspecialchars((string) (isset($fila['fecha_creacion']) ? $fila['fecha_creacion'] : ''), ENT_QUOTES) . '</td>'
				. '<td>' . htmlspecialchars((string) (isset($fila['mensaje']) ? $fila['mensaje'] : ''), ENT_QUOTES) . '</td>'
				. '<td>' . htmlspecialchars((string) $estado, ENT_QUOTES) . '</td>'
				. '<td>' . htmlspecialchars((string) (isset($fila['responsable']) ? $fila['responsable'] : ''), ENT_QUOTES) . '</td>'
				. '</tr>';
		}
		$html .= '</tbody></table>';
		return $html;
	}

	public function htmlIncidenciasFicha($filas)
	{
		// @ Objetivo
		// Las incidencias de la ficha de un proveedor o de un cliente, detrás de un botón: sale con alguna activa
		// —abierta o en espera— y dice cuántas; la tabla, con todas, queda oculta hasta pulsarlo. Sin ninguna
		// activa, nada.
		$activas = array();
		foreach ($filas as $fila) {
			$estado = isset($fila['estadoActual']) ? $fila['estadoActual'] : (isset($fila['estado']) ? $fila['estado'] : '');
			if ($estado !== self::ESTADOS[1] && isset($fila['num_incidencia'])) {
				$activas[(int) $fila['num_incidencia']] = true;
			}
		}
		if (empty($activas)) {
			return '';
		}
		return '<a class="btn btn-info" onclick="mostrarIncidenciasFicha()">Mostrar incidencias (' . count($activas) . ' activas)</a>'
			. '<div id="incidenciasFicha" hidden>' . $this->htmlAdjuntas($filas) . '</div>';
	}

	public function incidenciasAbiertas($idUsuario = 0, $primeras = array())
	{
		// @ Objetivo
		// Las incidencias abiertas o en espera, para añadirles un documento: número, de qué va y el valor de su
		// estado en la ventana. Las más recientes primero; las que se piden, antes. Con usuario, solo aquellas en las
		// que puede escribir: de las que es responsable o que creó.
		$sql = 'SELECT c.id, c.estado, (SELECT p.mensaje FROM modulo_incidencia p WHERE p.num_incidencia = c.id ORDER BY p.id LIMIT 1) AS asunto'
			. ' FROM modulo_incidenciat c WHERE c.estado <> ?';
		$params = array(self::ESTADOS[1]);
		if ((int) $idUsuario > 0) {
			$sql .= ' AND (c.id_responsable = ? OR c.id_usuario = ?)';
			$params[] = (int) $idUsuario;
			$params[] = (int) $idUsuario;
		}
		// Las que se piden primero, aunque sean antiguas, para que no se queden fuera del límite
		$orden = ' ORDER BY c.id DESC';
		if (!empty($primeras)) {
			$orden = ' ORDER BY c.id IN (' . implode(',', array_map('intval', $primeras)) . ') DESC, c.id DESC';
		}
		$sql .= $orden . ' LIMIT 100';
		$smt = $this->consulta($sql, $params);
		$abiertas = array();
		if (gettype($smt) === 'array') {
			return $abiertas;
		}
		while ($fila = $smt->fetch_assoc()) {
			$fila['valorEstado'] = (int) array_search($fila['estado'], self::ESTADOS, true);
			$abiertas[] = $fila;
		}
		return $abiertas;
	}

	public function cabecera($numero)
	{
		// @ Objetivo
		// La cabecera de una incidencia, con el nombre de su responsable y de quien la abrió; vacía si no la tiene.
		$sql = 'SELECT c.*, r.nombre AS responsable, u.nombre AS creadaPor FROM modulo_incidenciat c'
			. ' LEFT JOIN usuarios r ON r.id = c.id_responsable LEFT JOIN usuarios u ON u.id = c.id_usuario WHERE c.id = ?';
		$smt = $this->consulta($sql, array((int) $numero));
		if (gettype($smt) === 'array') {
			return array();
		}
		$fila = $smt->fetch_assoc();
		return $fila ? $fila : array();
	}

	private function sqlListado($vista, $idUsuario, &$params)
	{
		// @ Objetivo
		// La consulta del listado, como tabla derivada para que el buscador y el filtro se le apliquen por fuera:
		// una fila por número —también las que no tienen cabecera—, con de qué va, el responsable, el estado y los
		// días. La vista elige cuáles: las mías sin resolver, las sin asignar sin resolver, las creadas por mí, todas las
		// mías, o todas.
		$condicion = '';
		$params = array();
		if ($vista === 'mias') {
			$condicion = ' WHERE c.id_responsable = ? AND c.estado <> ?';
			$params = array((int) $idUsuario, self::ESTADOS[1]);
		} elseif ($vista === 'sinasignar') {
			$condicion = ' WHERE c.id IS NOT NULL AND (c.id_responsable IS NULL OR r.estado <> \'activo\') AND c.estado <> ?';
			$params = array(self::ESTADOS[1]);
		} elseif ($vista === 'creadas') {
			$condicion = ' WHERE p.id_usuario = ?';
			$params = array((int) $idUsuario);
		} elseif ($vista === 'suyas') {
			// Todas las suyas, también resueltas: las que tiene, las que creó y aquellas en las que dio un paso
			$condicion = ' WHERE c.id_responsable = ? OR c.id_usuario = ? OR p.id_usuario = ?'
				. ' OR EXISTS (SELECT 1 FROM modulo_incidencia s WHERE s.num_incidencia = n.num AND (s.id_usuario = ? OR s.id_asignado = ?))';
			$params = array((int) $idUsuario, (int) $idUsuario, (int) $idUsuario, (int) $idUsuario, (int) $idUsuario);
		}
		return '(SELECT n.num AS num_incidencia, p.fecha_creacion AS fecha, p.mensaje AS asunto, p.dedonde,'
			. ' r.nombre AS responsable, COALESCE(c.estado, u.estado) AS estado,'
			. ' TIMESTAMPDIFF(DAY, p.fecha_creacion, NOW()) AS dias, n.anotaciones,'
			. ' TIMESTAMPDIFF(DAY, COALESCE((SELECT MAX(x.fecha_creacion) FROM modulo_incidencia x WHERE x.num_incidencia = n.num AND x.id_asignado IS NOT NULL), p.fecha_creacion), NOW()) AS diasConEl'
			. ' FROM (SELECT num_incidencia AS num, MIN(id) AS primera, MAX(id) AS ultima, COUNT(*) AS anotaciones FROM modulo_incidencia GROUP BY num_incidencia) n'
			. ' JOIN modulo_incidencia p ON p.id = n.primera JOIN modulo_incidencia u ON u.id = n.ultima'
			. ' LEFT JOIN modulo_incidenciat c ON c.id = n.num LEFT JOIN usuarios r ON r.id = c.id_responsable'
			. $condicion . ') t';
	}

	public function listado($vista, $idUsuario, $filtro, $filtroParams, $limite = '')
	{
		// @ Objetivo
		// Las incidencias del listado en la vista pedida, con el filtro y el orden del paginado.
		$params = array();
		$sql = 'SELECT * FROM ' . $this->sqlListado($vista, $idUsuario, $params) . ' ' . $filtro . ' ' . $limite;
		$smt = $this->consulta($sql, array_merge($params, $filtroParams));
		$filas = array();
		if (gettype($smt) === 'array') {
			return array('error' => $smt['error'], 'consulta' => $sql, 'NItems' => $filas);
		}
		while ($fila = $smt->fetch_assoc()) {
			$filas[] = $fila;
		}
		return array('NItems' => $filas);
	}

	public function contarListado($vista, $idUsuario, $filtroSinOrden, $filtroParams)
	{
		// @ Objetivo
		// Cuántas incidencias hay en la vista pedida, con el filtro.
		$params = array();
		$smt = $this->consulta('SELECT COUNT(*) FROM ' . $this->sqlListado($vista, $idUsuario, $params) . ' ' . $filtroSinOrden, array_merge($params, $filtroParams));
		return gettype($smt) === 'array' ? 0 : (int) $smt->fetch_row()[0];
	}
}
