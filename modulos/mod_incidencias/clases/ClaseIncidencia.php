<?php

require_once __DIR__ . '/../../../clases/DB.php';

class ClaseIncidencia
{
	// Los estados, por el valor que envía la ventana: hay que hacer algo, hecha, o en espera de alguien de fuera
	const ESTADOS = array(0 => 'Abierta', 1 => 'Resuelta', 2 => 'En espera');

	// Los documentos que se enlazan desde una incidencia, por su origen y su vista: su nombre y su pantalla
	const DOCUMENTOS = array(
		'mod_compras' => array(
			'albaran' => array('Albarán de proveedor', 'modulos/mod_compras/albaran.php'),
			'pedido' => array('Pedido a proveedor', 'modulos/mod_compras/pedido.php'),
			'factura' => array('Factura de proveedor', 'modulos/mod_compras/factura.php'),
		),
		'mod_ventas' => array(
			'albaran' => array('Albarán de cliente', 'modulos/mod_venta/albaran.php'),
			'pedido' => array('Pedido de cliente', 'modulos/mod_venta/pedido.php'),
			'factura' => array('Factura de cliente', 'modulos/mod_venta/factura.php'),
		),
		'mod_clientes' => array('cliente' => array('Cliente', 'modulos/mod_cliente/cliente.php')),
		'mod_proveedores' => array('proveedor' => array('Proveedor', 'modulos/mod_proveedor/proveedor.php')),
	);

	public $num_incidencia  = 0; // Cuántas incidencias hay: los números distintos de sus anotaciones.
	public $db;          // La conexión
	public $id_usuario;  // El usuario de la sesión

	public function __construct($conexion)
	{
		$this->db = $conexion;

		$sql = 'SELECT COUNT(DISTINCT num_incidencia) as num_reg FROM modulo_incidencia';
		$respuesta = $this->consulta($sql);
		$this->num_incidencia = $respuesta->fetch_object()->num_reg;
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
		usuarios as b on a.id_usuario=b.id where num_incidencia=?';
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
		$respuesta['html'] = $this->htmlModalIncidencia($datos, $dedondeVentana, $configuracion, self::ESTADOS[0], $numIncidencia);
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
			return $permitido ? null : array('error' => 'No tiene permiso para responder incidencias.');
		}
		$permitido = is_object($ClasePermisos) && $ClasePermisos->getAccion('crear', array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php')) == 1;
		return $permitido ? null : array('error' => 'No tiene permiso para crear incidencias.');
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
			if ($numIncidencia > 0) {
				// Una respuesta, solo a una incidencia que existe
				$cabecera = (new DB($db))->pquery('SELECT id FROM modulo_incidenciat WHERE id = ?', array((int) $numIncidencia));
				if (!$cabecera->fetch_assoc()) {
					throw new \RuntimeException('No existe la incidencia nº ' . (int) $numIncidencia . '.');
				}
				$num = (int) $numIncidencia;
			} else {
				// Una incidencia nueva: su cabecera, con el número siguiente al mayor, calculado al guardar; la clave
				// primaria impide que dos altas lo repitan. Los números que pueden faltar van escritos, enteros, o como
				// NULL: la conexión pasa los nulos como texto vacío
				$sql = 'INSERT INTO modulo_incidenciat (id, estado, id_responsable, id_usuario, fecha_creacion, origen, fecha_actividad)'
					. ' SELECT LAST_INSERT_ID(GREATEST((SELECT COALESCE(MAX(id), 0) FROM modulo_incidenciat), (SELECT COALESCE(MAX(num_incidencia), 0) FROM modulo_incidencia)) + 1),'
					. ' ?, ' . ($idAsignado === null ? 'NULL' : (int) $idAsignado) . ', ?, NOW(), ?, NOW()';
				(new DB($db))->execute($sql, array($estado, $usuario, $dedonde));
				$num = (int) $db->insert_id;
			}
			$sql = 'INSERT INTO modulo_incidencia (num_incidencia, fecha_creacion, id_usuario, dedonde, mensaje, datos, estado, id_asignado, vista, id_documento)'
				. ' VALUES (?, NOW(), ?, ?, ?, ?, ?, ' . ($idAsignado === null ? 'NULL' : (int) $idAsignado) . ', ' . ($vista === null ? 'NULL' : '?') . ', '
				. ($idDocumento === null ? 'NULL' : (int) $idDocumento) . ')';
			$valores = array($num, $usuario, $dedonde, $mensaje, $datos, $estado);
			if ($vista !== null) {
				$valores[] = $vista;
			}
			(new DB($db))->execute($sql, $valores);
			$respuesta['id'] = $db->insert_id;
			// La cabecera toma el estado y la fecha de la anotación, y su responsable si lo fija
			$sql = 'UPDATE modulo_incidenciat SET estado = ?, fecha_actividad = NOW()'
				. ($idAsignado === null ? '' : ', id_responsable = ' . (int) $idAsignado) . ' WHERE id = ?';
			(new DB($db))->execute($sql, array($estado, $num));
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
		$dentro = (int) $this->db->query('SELECT @@in_transaction')->fetch_row()[0] === 1;
		if ($dentro) {
			$this->db->query('SAVEPOINT alta_incidencia');
		} else {
			$this->db->begin_transaction();
		}
		return $dentro;
	}

	private function terminarTransaccion($dentro, $confirmar)
	{
		// @ Objetivo
		// Confirmar o deshacer el alta, como se empezó.
		if ($dentro) {
			$this->db->query($confirmar ? 'RELEASE SAVEPOINT alta_incidencia' : 'ROLLBACK TO SAVEPOINT alta_incidencia');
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


	public function htmlModalIncidencia($datos, $dedonde, $configuracion, $estado, $numIncidencia)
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
		} else {
			$html .= '<input type="text" name="inci_estado" id="inci_estado" value="' . htmlspecialchars((string) $estado, ENT_QUOTES) . '" readonly="">';
		}
		// Desde un documento, añadirlo a una incidencia abierta en lugar de crear otra
		$datosDocumento = json_decode((string) $datos, true);
		$documento = is_array($datosDocumento) && isset($datosDocumento['idReal']) && (int) $datosDocumento['idReal'] > 0;
		if ($numIncidencia <= 0 && $documento) {
			$html .= '<div class="col-md-12">'
				. '<label>Añadir a:</label>'
				. '<select id="anadirAIncidencia" onchange="elegirIncidenciaParaAnadir(this)">'
				. '<option value="0" data-estado="">Una nueva</option>';
			foreach ($this->incidenciasAbiertas() as $abierta) {
				$html .= '<option value="' . (int) $abierta['id'] . '" data-estado="' . (int) $abierta['valorEstado'] . '">nº ' . (int) $abierta['id']
					. ' — ' . htmlspecialchars(mb_substr((string) $abierta['asunto'], 0, 60), ENT_QUOTES) . '</option>';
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
			. '<div class="col-md-12">'
			. '<label>Datos:</label>'
			. '<textarea  rows="4" cols="60" name="inci_datos"  readonly id="inci_datos">' . htmlspecialchars((string) $datos, ENT_QUOTES) . '</textarea>'
			. '</div>'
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
			$id = (int) $fila['id_documento'];
			if (isset(self::DOCUMENTOS[$fila['dedonde']][$fila['vista']])) {
				$documento = self::DOCUMENTOS[$fila['dedonde']][$fila['vista']];
				$documentos[] = array('nombre' => $documento[0] . ' nº ' . $id, 'enlace' => $documento[1] . '?id=' . $id);
			} else {
				$documentos[] = array('nombre' => $fila['vista'] . ' nº ' . $id, 'enlace' => null);
			}
		}
		return $documentos;
	}

	public function incidenciasAbiertas()
	{
		// @ Objetivo
		// Las incidencias abiertas o en espera, para añadirles un documento: número, de qué va y el valor de su
		// estado en la ventana. Las más recientes primero.
		$sql = 'SELECT c.id, c.estado, (SELECT p.mensaje FROM modulo_incidencia p WHERE p.num_incidencia = c.id ORDER BY p.id LIMIT 1) AS asunto'
			. ' FROM modulo_incidenciat c WHERE c.estado <> ? ORDER BY c.id DESC LIMIT 100';
		$smt = $this->consulta($sql, array(self::ESTADOS[1]));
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
		// días. La vista elige cuáles: las mías sin resolver, las sin asignar sin resolver, las creadas por mí, o todas.
		$condicion = '';
		$params = array();
		if ($vista === 'mias') {
			$condicion = ' WHERE c.id_responsable = ? AND c.estado <> ?';
			$params = array((int) $idUsuario, self::ESTADOS[1]);
		} elseif ($vista === 'sinasignar') {
			$condicion = ' WHERE c.id IS NOT NULL AND c.id_responsable IS NULL AND c.estado <> ?';
			$params = array(self::ESTADOS[1]);
		} elseif ($vista === 'creadas') {
			$condicion = ' WHERE p.id_usuario = ?';
			$params = array((int) $idUsuario);
		}
		return '(SELECT n.num AS num_incidencia, p.fecha_creacion AS fecha, p.mensaje AS asunto, p.dedonde,'
			. ' r.nombre AS responsable, COALESCE(c.estado, u.estado) AS estado,'
			. ' TIMESTAMPDIFF(DAY, p.fecha_creacion, NOW()) AS dias, n.anotaciones'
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
