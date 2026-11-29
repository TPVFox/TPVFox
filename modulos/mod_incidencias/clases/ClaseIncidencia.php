<?php

require_once __DIR__ . '/../../../clases/DB.php';

class ClaseIncidencia
{
	public $num_incidencia  = 0; // El num_incidencia que vamos.
	public $db;          // La conexión
	public $id_usuario;  // El usuario de la sesión

	public function __construct($conexion)
	{
		$this->db = $conexion;

		$sql = 'SELECT MAX(num_incidencia)  as num_reg FROM modulo_incidencia';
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
		$respuesta['html'] = $this->htmlModalIncidencia($datos, $dedondeVentana, $configuracion, 'No resuelto', $numIncidencia);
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
		return $this->addIncidencia($dedonde, $datos, $mensaje, $estado, $numIncidencia);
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

	public function addIncidencia($dedonde, $datos, $mensaje, $estado, $numIncidencia)
	{
		// Objetivo es añadir una nueva incidencia o la respuesta de una incidencia.
		$db = $this->db;
		$this->obtenerUsuarioActual();
		$usuario = $this->id_usuario;
		switch ($estado) {
			case '0':
				$estado = "No resuelto";
				break;
			case '1':
				$estado = "Resuelto";
				break;
			case '2':
				$estado = "Pendiente";
				break;
			default:
				$estado = "No resuelto";
				break;
		}
		if ($numIncidencia > 0) {
			$num = $numIncidencia;
		} else {
			$num = $this->num_incidencia + 1;
			$this->num_incidencia = $num;
		}
		$sql = 'INSERT INTO modulo_incidencia (num_incidencia, fecha_creacion, id_usuario, dedonde, mensaje, datos, estado)'
			. ' VALUES (?, NOW(), ?, ?, ?, ?, ?)';
		try {
			(new DB($db))->execute($sql, array($num, $usuario, $dedonde, $mensaje, $datos, $estado));
			$respuesta['id'] = $db->insert_id;
		} catch (\Throwable $e) {
			$respuesta['error'] = array(
				'tipo' => 'danger',
				'mensaje' => 'Error al insertar la incidencia: ' . $e->getMessage()
			);
		}
		// La sentencia no va en la respuesta: llega al navegador
		return $respuesta;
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
			// Solo se marca el estado que se propone: el que recibe la ventana, o «No resuelto»
			$estados = array(0 => 'No resuelto', 1 => 'Resuelto', 2 => 'Pendiente');
			$propuesto = in_array($estado, $estados, true) ? $estado : 'No resuelto';
			$html .= '<select name="inci_estado" id="inci_estado">';
			foreach ($estados as $valor => $nombre) {
				$html .= '<option value=' . $valor . ($nombre === $propuesto ? ' selected' : '') . '>' . $nombre . '</option>';
			}
			$html .= '</select>';
		} else {
			$html .= '<input type="text" name="inci_estado" id="inci_estado" value="' . htmlspecialchars((string) $estado, ENT_QUOTES) . '" readonly="">';
		}
		$html .= '</div>'
			. '<div class="col-md-6">';
		if ($select == "Si") {
			$html .= '<label>Seleccionar usuario que envias:</label>'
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
			. '<textarea  rows="4" cols="60" name="inci_mensaje" id="inci_mensaje"></textarea>'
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
		$sql = 'SELECT * FROM `modulo_incidencia` WHERE `dedonde`=? and datos like ?';
		$like = '%"vista":"' . $vista . '","idReal":"' . $idReal . '"%';
		$smt = $this->consulta($sql, array($dedonde, $like));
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
		$sql = 'SELECT * from modulo_incidencia where id_usuario=? and estado="No resuelto"';
		$smt = $this->consulta($sql, array($idUsuario));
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
}
