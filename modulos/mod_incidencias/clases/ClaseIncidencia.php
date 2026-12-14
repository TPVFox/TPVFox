<?php

require_once __DIR__ . '/../../../clases/DB.php';
require_once __DIR__ . '/../../../clases/traits/MontarAdvertenciaTrait.php';

class ClaseIncidencia
{
	use MontarAdvertenciaTrait;

	// Los estados, por el valor que envía la ventana: hay que hacer algo, hecha, o en espera de alguien de fuera
	const ESTADOS = array(0 => 'Abierta', 1 => 'Resuelta', 2 => 'En espera');

	// El color de cada estado en la ficha, como etiqueta de Bootstrap; un estado de antes, label-default
	const ETIQUETAS_ESTADO = array('Abierta' => 'label-warning', 'Resuelta' => 'label-success', 'En espera' => 'label-info');

	// Los documentos que una incidencia enlaza, por origen y vista: su nombre, su pantalla, la tabla y la clave por
	// las que se leen, la columna de su número y la de su proveedor o cliente, y cuál de los dos es. Las fichas de
	// proveedor y de cliente no tienen número: se nombran por su nombre.
	const DOCUMENTOS = array(
		'mod_compras' => array(
			'albaran' => array('nombre' => 'Albarán de proveedor', 'enlace' => 'modulos/mod_compras/albaran.php', 'tabla' => 'albprot', 'clave' => 'id', 'numero' => 'Numalbpro', 'columnaTercero' => 'idProveedor', 'tercero' => 'idProveedor'),
			'pedido' => array('nombre' => 'Pedido a proveedor', 'enlace' => 'modulos/mod_compras/pedido.php', 'tabla' => 'pedprot', 'clave' => 'id', 'numero' => 'Numpedpro', 'columnaTercero' => 'idProveedor', 'tercero' => 'idProveedor'),
			'factura' => array('nombre' => 'Factura de proveedor', 'enlace' => 'modulos/mod_compras/factura.php', 'tabla' => 'facprot', 'clave' => 'id', 'numero' => 'Numfacpro', 'columnaTercero' => 'idProveedor', 'tercero' => 'idProveedor'),
		),
		'mod_ventas' => array(
			'albaran' => array('nombre' => 'Albarán de cliente', 'enlace' => 'modulos/mod_venta/albaran.php', 'tabla' => 'albclit', 'clave' => 'id', 'numero' => 'Numalbcli', 'columnaTercero' => 'idCliente', 'tercero' => 'idCliente'),
			'pedido' => array('nombre' => 'Pedido de cliente', 'enlace' => 'modulos/mod_venta/pedido.php', 'tabla' => 'pedclit', 'clave' => 'id', 'numero' => 'Numpedcli', 'columnaTercero' => 'idCliente', 'tercero' => 'idCliente'),
			'factura' => array('nombre' => 'Factura de cliente', 'enlace' => 'modulos/mod_venta/factura.php', 'tabla' => 'facclit', 'clave' => 'id', 'numero' => 'Numfaccli', 'columnaTercero' => 'idCliente', 'tercero' => 'idCliente'),
		),
		'mod_clientes' => array(
			'cliente' => array('nombre' => 'Cliente', 'enlace' => 'modulos/mod_cliente/cliente.php', 'tabla' => 'clientes', 'clave' => 'idClientes', 'numero' => null, 'columnaTercero' => 'idClientes', 'tercero' => 'idCliente'),
		),
		// El stock: un producto y una hoja de conteo no tienen proveedor ni cliente; el producto se nombra por su nombre y la hoja, por su número
		'mod_producto' => array(
			'producto' => array('nombre' => 'Producto', 'enlace' => 'modulos/mod_producto/producto.php', 'tabla' => 'articulos', 'clave' => 'idArticulo', 'numero' => null, 'columnaTercero' => null, 'tercero' => null, 'columnaNombre' => 'd.articulo_name'),
			'hoja' => array('nombre' => 'Hoja de conteo', 'enlace' => 'modulos/mod_producto/hojaConteo.php', 'tabla' => 'stocksRegularizaciont', 'clave' => 'id', 'numero' => 'id', 'columnaTercero' => null, 'tercero' => null, 'columnaNombre' => "''"),
			// Un aplicado: su enlace abre la lista de aplicados en su fila, o dice su estado si ya no está abierto
			'aplicado' => array('nombre' => 'Aplicado', 'enlace' => 'modulos/mod_producto/ListaArticulosRegularizacion.php', 'tabla' => 'stocksRegularizacion', 'clave' => 'id', 'numero' => 'id', 'columnaTercero' => null, 'tercero' => null, 'columnaNombre' => "''"),
		),
		'mod_proveedores' => array(
			'proveedor' => array('nombre' => 'Proveedor', 'enlace' => 'modulos/mod_proveedor/proveedor.php', 'tabla' => 'proveedores', 'clave' => 'idProveedor', 'numero' => null, 'columnaTercero' => 'idProveedor', 'tercero' => 'idProveedor'),
		),
	);

	// De qué documentos viene cada uno, por la tabla que los enlaza al recibir un pedido o al facturar un albarán
	const ANTERIORES = array(
		'mod_compras' => array(
			'albaran' => array(array('vista' => 'pedido', 'tabla' => 'pedproAlb', 'columna' => 'idAlbaran', 'anterior' => 'idPedido')),
			'factura' => array(array('vista' => 'albaran', 'tabla' => 'albprofac', 'columna' => 'idFactura', 'anterior' => 'idAlbaran')),
		),
		'mod_ventas' => array(
			'albaran' => array(array('vista' => 'pedido', 'tabla' => 'pedcliAlb', 'columna' => 'idAlbaran', 'anterior' => 'idPedido')),
			'factura' => array(array('vista' => 'albaran', 'tabla' => 'albclifac', 'columna' => 'idFactura', 'anterior' => 'idAlbaran')),
		),
	);

	// De dónde sale el nombre de un proveedor o de un cliente
	const TERCEROS = array(
		'idProveedor' => array('tabla' => 'proveedores', 'clave' => 'idProveedor', 'nombre' => "COALESCE(NULLIF(t.nombrecomercial, ''), t.razonsocial)", 'ficha' => array('mod_proveedores', 'proveedor'), 'titulo' => 'De este proveedor'),
		'idCliente' => array('tabla' => 'clientes', 'clave' => 'idClientes', 'nombre' => 't.Nombre', 'ficha' => array('mod_clientes', 'cliente'), 'titulo' => 'De este cliente'),
	);

	public $num_incidencia  = 0; // Cuántas incidencias hay: los números distintos de sus anotaciones.
	public $db;          // La conexión
	public $id_usuario;  // El usuario de la sesión

	public function __construct($conexion)
	{
		$this->db = $conexion;
	}

	public function consulta($sql, $params = array())
	{
		// @ Objetivo:
		// Lanzar una consulta preparada.
		// @ Parametros:
		// $sql -> (string) La sentencia, con un ? por valor.
		// $params -> (array) Los valores.
		// @ Devolvemos:
		// El resultado de la consulta o, si falla, array con 'error' y 'consulta'.
		try {
			$respuesta = (new DB($this->db))->pquery($sql, $params);
		} catch (\Throwable $e) {
			error_log('ClaseIncidencia: ' . $e->getMessage() . ' — ' . $sql);
			$respuesta = array('consulta' => $sql, 'error' => $e->getMessage());
		}
		return $respuesta;
	}

	public function GetNumRows()
	{
		// @ Objetivo:
		// Cuántas incidencias hay: los números distintos de sus anotaciones.
		// @ Devolvemos:
		// (int) El número, que queda también en $this->num_incidencia.
		$respuesta = $this->consulta('SELECT COUNT(DISTINCT num_incidencia) as num_reg FROM modulo_incidencia');
		$this->num_incidencia = (int) $respuesta->fetch_object()->num_reg;
		return $this->num_incidencia;
	}

	public function todasIncidenciasLimite($limite, $params = array())
	{
		// @ Objetivo:
		// La última anotación de cada incidencia, con el límite del paginado.
		// @ Parametros:
		// $limite -> (string) El LIMIT del paginado.
		// $params -> (array) Sus valores.
		// @ Devolvemos:
		// array con 'NItems' y 'consulta', o con 'error' si falla.
		$respuesta = array();
		$sql = 'SELECT a.id as id , a.`num_incidencia` as num_incidencia ,
		 a.fecha_creacion as fecha , a.dedonde as dedonde,
		 a.estado as estado, b.nombre as nombre , a.mensaje as mensaje
		 from modulo_incidencia as a INNER JOIN usuarios as b
		 on a.id_usuario=b.id  where a.id in  (select max(id)
		 from modulo_incidencia GROUP by num_incidencia) ' . $limite;
		$smt = $this->consulta($sql, $params);
		if (gettype($smt) === 'array') {
			$respuesta['error'] = $smt['error'];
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
		// @ Objetivo:
		// Una anotación, por su identificador.
		// @ Parametros:
		// $idIncidencia -> (int) El identificador de la anotación.
		// @ Devolvemos:
		// array con la anotación; null si no existe; con 'error' y 'consulta' si falla.
		$respuesta = null;
		$smt = $this->consulta('select * from modulo_incidencia where id=?', array($idIncidencia));
		if (gettype($smt) === 'array') {
			$respuesta = array('error' => $smt['error'], 'consulta' => $smt['consulta']);
		} elseif ($result = $smt->fetch_assoc()) {
			$respuesta = $result;
		}
		return $respuesta;
	}

	public function incidenciasNumero($numeroIncidencia)
	{
		// @ Objetivo:
		// Las anotaciones de una incidencia, en su orden, con el usuario que escribió cada una.
		// @ Parametros:
		// $numeroIncidencia -> (int) El número de la incidencia.
		// @ Devolvemos:
		// array de anotaciones, o con 'error' y 'consulta' si falla.
		$sql = 'select a.* ,  b.username from modulo_incidencia as a inner JOIN
		usuarios as b on a.id_usuario=b.id where num_incidencia=? ORDER BY a.id';
		$smt = $this->consulta($sql, array($numeroIncidencia));
		$respuesta = array();
		if (gettype($smt) === 'array') {
			$respuesta = array('error' => $smt['error'], 'consulta' => $smt['consulta']);
		} else {
			while ($result = $smt->fetch_assoc()) {
				$respuesta[] = $result;
			}
		}
		return $respuesta;
	}

	public function pasosDe($anotaciones)
	{
		// @ Objetivo:
		// Cada anotación es un paso: los días que la tuvo su responsable —hasta el paso siguiente o, el último, hasta
		// ahora—, su documento y a quién la pasa.
		// @ Parametros:
		// $anotaciones -> (array) Las anotaciones de la incidencia, de incidenciasNumero().
		// @ Devolvemos:
		// array con cada anotación y además 'dias', 'documento' (nombre y enlace, o null) y 'pasaA' (el usuario, o
		// array vacío).
		$respuesta = array();
		$anotaciones = array_values($anotaciones);
		$ahora = $this->consulta('SELECT NOW()');
		$ahoraBase = gettype($ahora) === 'array' ? date('Y-m-d H:i:s') : $ahora->fetch_row()[0];
		foreach ($anotaciones as $numeroPaso => $paso) {
			$hasta = $ahoraBase;
			if (isset($anotaciones[$numeroPaso + 1])) {
				$hasta = $anotaciones[$numeroPaso + 1]['fecha_creacion'];
			}
			$paso['dias'] = (int) floor((strtotime($hasta) - strtotime($paso['fecha_creacion'])) / 86400);
			$paso['documento'] = null;
			if (!empty($paso['id_documento'])) {
				$paso['documento'] = $this->nombreDocumento($paso['dedonde'], $paso['vista'], $paso['id_documento']);
			}
			// El responsable que fija esta anotación: de su columna o, en una de antes, de sus datos
			$idAsignado = 0;
			$datos = json_decode((string) $paso['datos']);
			if (!empty($paso['id_asignado'])) {
				$idAsignado = (int) $paso['id_asignado'];
			} elseif (isset($datos->usuarioSelec)) {
				$idAsignado = (int) $datos->usuarioSelec;
			}
			$paso['pasaA'] = array();
			if ($idAsignado > 0) {
				$smt = $this->consulta('select * from usuarios where id=?', array($idAsignado));
				if (gettype($smt) !== 'array' && $usuario = $smt->fetch_assoc()) {
					$paso['pasaA'] = $usuario;
				}
			}
			$respuesta[] = $paso;
		}
		return $respuesta;
	}

	public function abrirDesde($origen, $post, $ClasePermisos)
	{
		// @ Objetivo:
		// Abrir la ventana de incidencia desde cualquier módulo, con lo que envía su pantalla. El propio módulo de
		// incidencias da 'mod_incidencia': su ventana no lleva documento.
		// @ Parametros:
		// $origen -> (string) El módulo que la abre.
		// $post -> (array) Lo que envía la pantalla: dedonde, idReal, numIncidencia y configuracion.
		// $ClasePermisos -> (object) Los permisos del usuario.
		// @ Devolvemos:
		// array con 'html' y 'datos', o con 'error' si no tiene permiso.
		$numIncidencia = isset($post['numIncidencia']) ? (int) $post['numIncidencia'] : 0;
		$respuesta = $this->rechazoSinPermiso($numIncidencia, $ClasePermisos);
		if ($respuesta === null) {
			$vista = isset($post['dedonde']) ? $post['dedonde'] : '';
			$configuracion = array();
			if (isset($post['configuracion']) && is_array($post['configuracion'])) {
				$configuracion = $post['configuracion'];
			}
			$idReal = 0;
			$nombreDocumento = '';
			$deSuTercero = array();
			if ($origen === 'mod_incidencia') {
				$datos = json_encode(array('vista' => $vista));
				$dedondeVentana = $origen;
			} else {
				// El documento, tal como llega: las adjuntas lo buscan así
				$idReal = isset($post['idReal']) ? $post['idReal'] : 0;
				$datos = json_encode(array('vista' => $vista, 'idReal' => $idReal));
				$dedondeVentana = $vista;
			}
			if ((int) $idReal > 0) {
				$nombreDocumento = $this->nombreDocumento($origen, $vista, $idReal)['nombre'];
				// Las incidencias de su proveedor o cliente, para ofrecerlas primero
				$tercero = $this->terceroDe($origen, $vista, $idReal);
				if (!empty($tercero)) {
					$deSuTercero = array('titulo' => self::TERCEROS[$tercero[0]]['titulo'], 'numeros' => $this->incidenciasDeTercero($tercero[0], $tercero[1]));
				}
			}
			// «Añadir a» ofrece todas a quien puede verlas; al resto, aquellas en las que puede escribir
			$this->obtenerUsuarioActual();
			$abiertasDe = (int) $this->id_usuario;
			if ($this->puedeVerTodas($ClasePermisos)) {
				$abiertasDe = 0;
			}
			$respuesta = array(
				'html' => $this->htmlModalIncidencia($datos, $dedondeVentana, $configuracion, self::ESTADOS[0], $numIncidencia, $nombreDocumento, $abiertasDe, $deSuTercero),
				'datos' => $datos,
			);
		}
		return $respuesta;
	}

	public function guardarDesde($origen, $post, $ClasePermisos)
	{
		// @ Objetivo:
		// Guardar la incidencia o la respuesta desde cualquier módulo. Sin mensaje no se guarda nada.
		// @ Parametros:
		// $origen -> (string) El módulo que la guarda; el de incidencias guarda el origen que envía su ventana.
		// $post -> (array) Lo que envía la ventana: mensaje, datos, estado, numIncidencia, usuarioSelec y dedonde.
		// $ClasePermisos -> (object) Los permisos del usuario.
		// @ Devolvemos:
		// array con el 'id' de la anotación; vacío sin mensaje; con 'error' si no se guarda.
		$numIncidencia = isset($post['numIncidencia']) ? (int) $post['numIncidencia'] : 0;
		$respuesta = $this->rechazoSinPermiso($numIncidencia, $ClasePermisos);
		if ($respuesta === null) {
			$mensaje = isset($post['mensaje']) ? (string) $post['mensaje'] : '';
			$respuesta = array();
			if ($mensaje !== '') {
				$datos = isset($post['datos']) ? $post['datos'] : '{}';
				$usuarioSelect = isset($post['usuarioSelec']) ? (int) $post['usuarioSelec'] : 0;
				$sinAsignar = isset($post['usuarioSelec']) && (string) $post['usuarioSelec'] === '0';
				if ($usuarioSelect > 0 || $sinAsignar) {
					// El usuario elegido en la ventana va en los datos, como texto; «Sin asignar», como 0
					$objeto = json_decode($datos);
					if (is_object($objeto)) {
						$objeto->usuarioSelec = (string) $post['usuarioSelec'];
						$datos = json_encode($objeto);
					}
				}
				$dedonde = $origen;
				if ($origen === 'mod_incidencia') {
					$dedonde = isset($post['dedonde']) ? $post['dedonde'] : '';
				}
				$estado = isset($post['estado']) ? $post['estado'] : '0';
				// Sin usuario elegido, la tiene quien la crea; con «Sin asignar», nadie
				$respuesta = $this->addIncidencia($dedonde, $datos, $mensaje, $estado, $numIncidencia, true);
			}
		}
		return $respuesta;
	}

	private function rechazoSinPermiso($numIncidencia, $ClasePermisos)
	{
		// @ Objetivo:
		// Una incidencia nueva pide el permiso de crear; una respuesta, el de responder y poder escribir en ella.
		// @ Parametros:
		// $numIncidencia -> (int) El número al que responde, o 0 si es nueva.
		// $ClasePermisos -> (object) Los permisos del usuario.
		// @ Devolvemos:
		// null si puede; array con 'error' si no.
		$respuesta = null;
		if ($numIncidencia > 0) {
			$this->obtenerUsuarioActual();
			if (!is_object($ClasePermisos) || $ClasePermisos->getAccion('responder', array('modulo' => 'mod_incidencias', 'vista' => 'incidencia.php')) != 1) {
				$respuesta = array('error' => 'No tiene permiso para responder incidencias.');
			} elseif (!$this->puedeEscribir($numIncidencia, $this->id_usuario, $ClasePermisos)) {
				$respuesta = array('error' => 'Solo su responsable, quien la creó o quien puede ver todas escribe en esta incidencia.');
			}
		} elseif (!is_object($ClasePermisos) || $ClasePermisos->getAccion('crear', array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php')) != 1) {
			$respuesta = array('error' => 'No tiene permiso para crear incidencias.');
		}
		return $respuesta;
	}

	public function puedeVerTodas($ClasePermisos)
	{
		// @ Objetivo:
		// Si el usuario ve todas las incidencias: la acción VerTodas del listado. El administrador la tiene siempre.
		// @ Parametros:
		// $ClasePermisos -> (object) Los permisos del usuario.
		// @ Devolvemos:
		// (bool)
		return is_object($ClasePermisos) && $ClasePermisos->getAccion('VerTodas', array('modulo' => 'mod_incidencias', 'vista' => 'ListadoIncidencias.php')) == 1;
	}

	public function sinAsignar($numero)
	{
		// @ Objetivo:
		// Si una incidencia está sin asignar: sin responsable, o con uno que ya no está activo. La ven y la responden
		// todos los que pueden ver incidencias, hasta que alguien se la asigna.
		// @ Parametros:
		// $numero -> (int) El número de la incidencia.
		// @ Devolvemos:
		// (bool)
		$respuesta = false;
		$sql = 'SELECT 1 FROM modulo_incidenciat c LEFT JOIN usuarios r ON r.id = c.id_responsable'
			. ' WHERE c.id = ? AND (c.id_responsable IS NULL OR COALESCE(r.estado, \'\') <> \'activo\')';
		$smt = $this->consulta($sql, array((int) $numero));
		if (gettype($smt) !== 'array') {
			$respuesta = $smt->fetch_row() !== null;
		}
		return $respuesta;
	}

	public function esSuya($numero, $idUsuario)
	{
		// @ Objetivo:
		// Si una incidencia es del usuario: es su responsable, la creó, o escribió o se la pasaron en alguno de sus pasos.
		// @ Parametros:
		// $numero -> (int) El número de la incidencia.
		// $idUsuario -> (int) El usuario.
		// @ Devolvemos:
		// (bool)
		$respuesta = false;
		$sql = 'SELECT 1 FROM modulo_incidenciat WHERE id = ? AND (id_responsable = ? OR id_usuario = ?)'
			. ' UNION SELECT 1 FROM modulo_incidencia WHERE num_incidencia = ? AND (id_usuario = ? OR id_asignado = ?)';
		$smt = $this->consulta($sql, array((int) $numero, (int) $idUsuario, (int) $idUsuario, (int) $numero, (int) $idUsuario, (int) $idUsuario));
		if (gettype($smt) !== 'array') {
			$respuesta = $smt->fetch_row() !== null;
		}
		return $respuesta;
	}

	public function puedeEscribir($numero, $idUsuario, $ClasePermisos)
	{
		// @ Objetivo:
		// Si el usuario puede escribir en una incidencia —responder, pasarla, resolverla, añadirle un documento—: con
		// el permiso de responder, y siendo su responsable, quien la creó o quien puede ver todas; una sin asignar, cualquiera.
		// @ Parametros:
		// $numero -> (int) El número de la incidencia.
		// $idUsuario -> (int) El usuario.
		// $ClasePermisos -> (object) Los permisos del usuario.
		// @ Devolvemos:
		// (bool)
		$respuesta = false;
		if (is_object($ClasePermisos) && $ClasePermisos->getAccion('responder', array('modulo' => 'mod_incidencias', 'vista' => 'incidencia.php')) == 1) {
			if ($this->puedeVerTodas($ClasePermisos)) {
				$respuesta = true;
			} else {
				$cabecera = $this->cabecera($numero);
				if (!empty($cabecera)) {
					$respuesta = (int) $cabecera['id_responsable'] === (int) $idUsuario || (int) $cabecera['id_usuario'] === (int) $idUsuario
						|| $this->sinAsignar($numero);
				}
			}
		}
		return $respuesta;
	}

	public function addIncidencia($dedonde, $datos, $mensaje, $estado, $numIncidencia, $responsablePorDefecto = false, $idAutor = null)
	{
		// @ Objetivo:
		// Añadir una incidencia nueva, con su cabecera, o una anotación a una que existe.
		// @ Parametros:
		// $dedonde -> (string) El origen.
		// $datos -> (string) JSON con la vista, el documento (idReal) y el usuario elegido (usuarioSelec).
		// $mensaje -> (string) Lo que se escribe.
		// $estado -> (string) El valor del estado en la ventana: '0', '1' o '2'; otro, abierta.
		// $numIncidencia -> (int) El número al que responde, o 0 si es nueva.
		// $responsablePorDefecto -> (bool) Si una nueva sin usuario elegido la tiene quien la crea.
		// $idAutor -> (int|null) Quien firma, cuando no hay sesión (una tarea programada); sin él, el de la sesión.
		// @ Devolvemos:
		// array con el 'id' de la anotación, o con 'error' si no se guarda.
		$db = $this->db;
		if ($idAutor !== null) {
			$this->id_usuario = (int) $idAutor;
		} else {
			$this->obtenerUsuarioActual();
		}
		$usuario = $this->id_usuario;
		$nombreEstado = self::ESTADOS[0];
		if (in_array((string) $estado, array('0', '1', '2'), true)) {
			$nombreEstado = self::ESTADOS[(int) $estado];
		}
		// El documento, solo si el identificador es un número mayor que cero; el responsable, el usuario elegido
		$objeto = json_decode((string) $datos, true);
		$vista = null;
		$idDocumento = null;
		$idAsignado = null;
		$sinAsignar = false;
		if (is_array($objeto)) {
			if (isset($objeto['idReal'], $objeto['vista']) && preg_match('/^[0-9]+$/', (string) $objeto['idReal']) && (int) $objeto['idReal'] > 0) {
				$vista = (string) $objeto['vista'];
				$idDocumento = (int) $objeto['idReal'];
			}
			if (isset($objeto['usuarioSelec']) && preg_match('/^[0-9]+$/', (string) $objeto['usuarioSelec']) && (int) $objeto['usuarioSelec'] > 0) {
				$idAsignado = (int) $objeto['usuarioSelec'];
			}
			// «Sin asignar», elegido: sin responsable, también al responder
			if (isset($objeto['usuarioSelec']) && (string) $objeto['usuarioSelec'] === '0') {
				$sinAsignar = true;
			}
		}
		if ($responsablePorDefecto && !$sinAsignar && $idAsignado === null && (int) $numIncidencia <= 0) {
			$idAsignado = (int) $usuario;
		}
		$respuesta = array();
		// Solo se asigna a un usuario que existe y está activo, lo pida quien lo pida
		$responsableActivo = true;
		if ($idAsignado !== null) {
			$smt = $this->consulta('SELECT 1 FROM usuarios WHERE id = ? AND estado = "activo"', array($idAsignado));
			$responsableActivo = gettype($smt) !== 'array' && $smt->fetch_row() !== null;
		}
		if (!$responsableActivo) {
			$respuesta = array('error' => $this->montarAdvertencia('warning', 'El responsable elegido no existe o no está activo. No se ha guardado la incidencia.'));
		} else {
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
					// Una nueva, con el número siguiente al mayor: la clave primaria rechaza la segunda de dos altas que
					// lo repitan
					$num = (int) (new DB($db))->pquery('SELECT GREATEST((SELECT COALESCE(MAX(id), 0) FROM modulo_incidenciat), (SELECT COALESCE(MAX(num_incidencia), 0) FROM modulo_incidencia)) + 1')->fetch_row()[0];
					// La capa de datos escribe un null como texto: lo que falta va como NULL en la sentencia
					$sql = 'INSERT INTO modulo_incidenciat (id, estado, id_usuario, fecha_creacion, origen, fecha_actividad, id_responsable)'
						. ' VALUES (?, ?, ?, ?, ?, ?, ' . ($idAsignado === null ? 'NULL' : '?') . ')';
					$valores = array($num, $nombreEstado, $usuario, $ahora, $dedonde, $ahora);
					if ($idAsignado !== null) {
						$valores[] = $idAsignado;
					}
					(new DB($db))->execute($sql, $valores);
					if ($db->errno !== 0) {
						throw new \RuntimeException($db->error);
					}
				}
				$sql = 'INSERT INTO modulo_incidencia (num_incidencia, fecha_creacion, id_usuario, dedonde, mensaje, datos, estado, id_asignado, vista, id_documento)'
					. ' VALUES (?, ?, ?, ?, ?, ?, ?, ' . ($idAsignado === null ? 'NULL' : '?') . ', ' . ($vista === null ? 'NULL' : '?') . ', '
					. ($idDocumento === null ? 'NULL' : '?') . ')';
				$valores = array($num, $ahora, $usuario, $dedonde, $mensaje, $datos, $nombreEstado);
				if ($idAsignado !== null) {
					$valores[] = $idAsignado;
				}
				if ($vista !== null) {
					$valores[] = $vista;
				}
				if ($idDocumento !== null) {
					$valores[] = $idDocumento;
				}
				(new DB($db))->execute($sql, $valores);
				if ($db->errno !== 0) {
					throw new \RuntimeException($db->error);
				}
				$respuesta['id'] = (int) $db->insert_id;
				// La cabecera toma el estado y la fecha de la anotación, y su responsable si lo fija
				$cambios = array('estado' => $nombreEstado, 'fecha_actividad' => $ahora);
				if ($idAsignado !== null) {
					$cambios['id_responsable'] = $idAsignado;
				}
				(new DB($db))->update('modulo_incidenciat', $cambios, array('id' => $num));
				if ($sinAsignar) {
					// La capa de datos escribe un null como texto: el responsable se quita aparte
					(new DB($db))->execute('UPDATE modulo_incidenciat SET id_responsable = NULL WHERE id = ?', array($num));
				}
				$this->terminarTransaccion($dentro, true);
			} catch (\Throwable $e) {
				$this->terminarTransaccion($dentro, false);
				error_log('ClaseIncidencia: ' . $e->getMessage());
				// La sentencia no va en la respuesta: llega al navegador
				$respuesta = array('error' => $this->montarAdvertencia('danger', 'Error al insertar la incidencia: ' . $e->getMessage()));
			}
		}
		return $respuesta;
	}

	private function empezarTransaccion()
	{
		// @ Objetivo:
		// Empezar el alta. Dentro de la transacción de quien llama, con un punto de guardado, para no confirmarla;
		// si no, con una propia.
		// @ Devolvemos:
		// (bool) Si ya estaba dentro de una transacción.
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
		// @ Objetivo:
		// Confirmar o deshacer el alta, como se empezó.
		// @ Parametros:
		// $dentro -> (bool) Si se empezó dentro de otra transacción.
		// $confirmar -> (bool) Confirmar o deshacer.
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
		// @ Objetivo:
		// El usuario de la sesión, que queda también en $this->id_usuario.
		// @ Devolvemos:
		// (array) El usuario de la sesión.
		$Usuario = $_SESSION['usuarioTpv'];
		$this->id_usuario = $Usuario['id'];
		return $Usuario;
	}

	public function htmlModalIncidencia($datos, $dedonde, $configuracion, $estado, $numIncidencia, $nombreDocumento = '', $abiertasDe = 0, $deSuTercero = array())
	{
		// @ Objetivo:
		// El contenido de la ventana de incidencia.
		// @ Parametros:
		// $datos -> (string) JSON con la vista y el documento, que viaja oculto.
		// $dedonde -> (string) De dónde se abre.
		// $configuracion -> (array) mostrar_Select y usuario_Defecto.
		// $estado -> (string) El estado que se propone.
		// $numIncidencia -> (int) El número al que se responde, o 0.
		// $nombreDocumento -> (string) El documento del que sale, por su nombre.
		// $abiertasDe -> (int) El usuario cuyas incidencias ofrece «Añadir a»; 0, todas.
		// $deSuTercero -> (array) 'titulo' y 'numeros' de las incidencias del proveedor o cliente del documento.
		// @ Devolvemos:
		// (string) El HTML.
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
			// Una sin asignar sigue así si quien responde no elige a nadie
			if ($this->sinAsignar($numIncidencia)) {
				$usuDeft = 0;
			}
			if (!empty($cabecera['estado'])) {
				$estado = $cabecera['estado'];
			}
		}
		$usuariosSelect = array();
		if ($select == "Si") {
			// Solo los activos, la misma regla que el inicio de sesión
			$smt = $this->consulta('select * from usuarios where estado="activo"');
			if (gettype($smt) !== 'array') {
				while ($result = $smt->fetch_assoc()) {
					$usuariosSelect[] = $result;
				}
			}
		}
		$html = '<div class="col-md-12">'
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
			// Se marca el estado que se propone: el que recibe la ventana, o abierta
			$propuesto = self::ESTADOS[0];
			if (in_array($estado, self::ESTADOS, true)) {
				$propuesto = $estado;
			}
			$html .= '<select name="inci_estado" id="inci_estado">';
			foreach (self::ESTADOS as $valor => $nombre) {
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
		// Desde un documento, añadirlo a una incidencia abierta en lugar de crear otra; primero, en su grupo, las de
		// su proveedor o cliente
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
			if ((int) $usuDeft === 0) {
				$html .= '<option value=0 selected>Sin asignar</option>';
			} else {
				$html .= '<option value=0>Sin asignar</option>';
			}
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
			. '</div>';
		if ($nombreDocumento !== '') {
			$html .= '<div class="col-md-12"><label>Documento:</label> ' . htmlspecialchars($nombreDocumento, ENT_QUOTES) . '</div>';
		}
		// Los datos viajan ocultos: el documento y la vista de la que sale
		$html .= '<input type="hidden" name="inci_datos" id="inci_datos" value="' . htmlspecialchars((string) $datos, ENT_QUOTES) . '">'
			. '<div class="text-right">'
			. '<a class="btn btn-primary" onclick="enviarIncidencia();" >Guardar</a>'
			. '<input type="hidden" name="numIncidencia" id="numIncidencia" value=' . $numIncidencia . '>'
			. '<input type="hidden" name="inci_usuario" id="inci_usuario" value="' . htmlspecialchars((string) $usuario, ENT_QUOTES) . '">'
			. '</div>';
		return $html;
	}

	public function incidenciasAdjuntas($idReal, $dedonde, $vista)
	{
		// @ Objetivo:
		// Las anotaciones de un documento, con el estado y el responsable de ahora de su incidencia.
		// @ Parametros:
		// $idReal -> (int) El identificador del documento.
		// $dedonde -> (string) Su origen: mod_compras, mod_ventas...
		// $vista -> (string) Su vista: albaran, pedido, factura...
		// @ Devolvemos:
		// array de anotaciones, o con 'error' y 'consulta' si falla.
		// Por las columnas del documento; una anotación sin documento en sus columnas —lo que el parche no pudo
		// convertir—, por el texto de los datos, como antes
		$sql = 'SELECT a.*, c.estado AS estadoActual, r.nombre AS responsable FROM `modulo_incidencia` a'
			. ' LEFT JOIN modulo_incidenciat c ON c.id = a.num_incidencia LEFT JOIN usuarios r ON r.id = c.id_responsable'
			. ' WHERE a.`dedonde` = ?'
			. ' AND ((a.`vista` = ? AND a.`id_documento` = ?) OR (a.`id_documento` IS NULL AND a.datos LIKE ?))';
		$like = '%"vista":"' . $vista . '","idReal":"' . $idReal . '"%';
		$smt = $this->consulta($sql, array($dedonde, $vista, (int) $idReal, $like));
		$respuesta = array();
		if (gettype($smt) === 'array') {
			$respuesta = array('error' => $smt['error'], 'consulta' => $sql);
		} else {
			while ($result = $smt->fetch_assoc()) {
				$respuesta[] = $result;
			}
		}
		return $respuesta;
	}

	public function incidenciasSinResolverUsuario($idUsuario)
	{
		// @ Objetivo:
		// Las incidencias de las que un usuario es responsable sin resolver: el número, la fecha y el origen de la
		// cabecera, y de qué va —el primer mensaje—.
		// @ Parametros:
		// $idUsuario -> (int) El usuario.
		// @ Devolvemos:
		// array de incidencias, o con 'error' y 'consulta' si falla.
		$sql = 'SELECT c.id AS num_incidencia, c.fecha_creacion, c.origen AS dedonde, c.estado,'
			. ' (SELECT p.mensaje FROM modulo_incidencia p WHERE p.num_incidencia = c.id ORDER BY p.id LIMIT 1) AS mensaje'
			. ' FROM modulo_incidenciat c WHERE c.id_responsable = ? AND c.estado <> ? ORDER BY c.fecha_creacion';
		$smt = $this->consulta($sql, array((int) $idUsuario, self::ESTADOS[1]));
		$respuesta = array();
		if (gettype($smt) === 'array') {
			$respuesta = array('error' => $smt['error'], 'consulta' => $smt['consulta']);
		} else {
			while ($fila = $smt->fetch_assoc()) {
				$respuesta[] = $fila;
			}
		}
		return $respuesta;
	}

	public function cuantasSinResolverDe($idUsuario)
	{
		// @ Objetivo:
		// Cuántas incidencias tiene un usuario sin resolver, para el aviso del menú.
		// @ Parametros:
		// $idUsuario -> (int) El usuario.
		// @ Devolvemos:
		// (int) Cuántas; 0 si la consulta falla: el menú sale igual.
		$respuesta = 0;
		$smt = $this->consulta('SELECT COUNT(*) FROM modulo_incidenciat WHERE id_responsable = ? AND estado <> ?', array((int) $idUsuario, self::ESTADOS[1]));
		if (gettype($smt) !== 'array') {
			$respuesta = (int) $smt->fetch_row()[0];
		}
		return $respuesta;
	}

	public function cuantasSinAsignar()
	{
		// @ Objetivo:
		// Cuántas incidencias hay sin asignar y sin resolver, para el aviso del menú.
		// @ Devolvemos:
		// (int) Cuántas; 0 si la consulta falla: el menú sale igual.
		$respuesta = 0;
		$smt = $this->consulta('SELECT COUNT(*) FROM modulo_incidenciat c LEFT JOIN usuarios r ON r.id = c.id_responsable'
			. ' WHERE (c.id_responsable IS NULL OR COALESCE(r.estado, \'\') <> \'activo\') AND c.estado <> ?', array(self::ESTADOS[1]));
		if (gettype($smt) !== 'array') {
			$respuesta = (int) $smt->fetch_row()[0];
		}
		return $respuesta;
	}

	public function nombreDocumento($origen, $vista, $id)
	{
		// @ Objetivo:
		// El nombre y el enlace de un documento: su número y su proveedor o cliente; una ficha, su nombre.
		// @ Parametros:
		// $origen -> (string) Su origen.
		// $vista -> (string) Su vista.
		// $id -> (int) Su identificador.
		// @ Devolvemos:
		// array con 'nombre' y 'enlace'. Uno que no está en la base, o sin número, lo dice, sin enlace; uno que no
		// está en la lista, con su vista, sin enlace.
		if (!isset(self::DOCUMENTOS[$origen][$vista])) {
			$respuesta = array('nombre' => $vista . ' nº ' . (int) $id, 'enlace' => null);
		} else {
			$documento = self::DOCUMENTOS[$origen][$vista];
			$columnaNumero = 'NULL';
			if ($documento['numero'] !== null) {
				$columnaNumero = 'd.' . $documento['numero'];
			}
			if ($documento['tercero'] === null) {
				// Sin proveedor ni cliente: lo que se nombra es la propia fila
				$sql = 'SELECT ' . $columnaNumero . ' AS numero, ' . $documento['columnaNombre'] . ' AS tercero FROM ' . $documento['tabla'] . ' d'
					. ' WHERE d.' . $documento['clave'] . ' = ?';
			} else {
				$tercero = self::TERCEROS[$documento['tercero']];
				$sql = 'SELECT ' . $columnaNumero . ' AS numero, ' . $tercero['nombre'] . ' AS tercero FROM ' . $documento['tabla'] . ' d'
					. ' LEFT JOIN ' . $tercero['tabla'] . ' t ON t.' . $tercero['clave'] . ' = d.' . $documento['columnaTercero']
					. ' WHERE d.' . $documento['clave'] . ' = ?';
			}
			$smt = $this->consulta($sql, array((int) $id));
			$fila = null;
			if (gettype($smt) !== 'array') {
				$fila = $smt->fetch_assoc();
			}
			$enlace = $documento['enlace'] . '?id=' . (int) $id;
			if ($documento['numero'] === null && $fila && (string) $fila['tercero'] !== '') {
				$respuesta = array('nombre' => $documento['nombre'] . ' ' . $fila['tercero'], 'enlace' => $enlace);
			} elseif ($documento['numero'] !== null && $fila && $fila['numero'] !== null) {
				$nombre = $documento['nombre'] . ' nº ' . $fila['numero'];
				if ((string) $fila['tercero'] !== '') {
					$nombre .= ' — ' . $fila['tercero'];
				}
				$respuesta = array('nombre' => $nombre, 'enlace' => $enlace);
			} else {
				// Sin enlace: con el año nuevo los identificadores vuelven a empezar, y el suyo llevaría a otro documento
				$respuesta = array('nombre' => $documento['nombre'] . ' que ya no está (id ' . (int) $id . ')', 'enlace' => null);
			}
		}
		return $respuesta;
	}

	public function terceroDe($origen, $vista, $id)
	{
		// @ Objetivo:
		// El proveedor o el cliente de un documento.
		// @ Parametros:
		// $origen -> (string) Su origen.
		// $vista -> (string) Su vista.
		// $id -> (int) Su identificador.
		// @ Devolvemos:
		// array con cuál es ('idProveedor' o 'idCliente') y su identificador; vacío si el documento no está en la
		// lista o en la base.
		$respuesta = array();
		if (isset(self::DOCUMENTOS[$origen][$vista]) && self::DOCUMENTOS[$origen][$vista]['tercero'] !== null) {
			$documento = self::DOCUMENTOS[$origen][$vista];
			$smt = $this->consulta('SELECT ' . $documento['columnaTercero'] . ' FROM ' . $documento['tabla'] . ' WHERE ' . $documento['clave'] . ' = ?', array((int) $id));
			if (gettype($smt) !== 'array') {
				$fila = $smt->fetch_row();
				if ($fila && (int) $fila[0] > 0) {
					$respuesta = array($documento['tercero'], (int) $fila[0]);
				}
			}
		}
		return $respuesta;
	}

	public function incidenciasDeTercero($tercero, $id)
	{
		// @ Objetivo:
		// Las incidencias con alguna anotación en un documento de un proveedor o de un cliente, o en su ficha: una
		// consulta por cada clase de documento suyo.
		// @ Parametros:
		// $tercero -> (string) 'idProveedor' o 'idCliente'.
		// $id -> (int) Su identificador.
		// @ Devolvemos:
		// array con los números.
		$numeros = array();
		foreach (self::DOCUMENTOS as $origen => $vistas) {
			foreach ($vistas as $vista => $documento) {
				if ($documento['tercero'] === $tercero) {
					$sql = 'SELECT DISTINCT a.num_incidencia FROM modulo_incidencia a JOIN ' . $documento['tabla'] . ' d ON d.' . $documento['clave'] . ' = a.id_documento'
						. ' WHERE a.dedonde = ? AND a.vista = ? AND d.' . $documento['columnaTercero'] . ' = ?';
					$smt = $this->consulta($sql, array($origen, $vista, (int) $id));
					if (gettype($smt) !== 'array') {
						while ($fila = $smt->fetch_row()) {
							$numeros[(int) $fila[0]] = (int) $fila[0];
						}
					}
				}
			}
		}
		return array_values($numeros);
	}

	public function incidenciasDeLaFicha($tercero, $id)
	{
		// @ Objetivo:
		// Las incidencias de la ficha de un proveedor o de un cliente: las de la ficha y las de todos sus documentos,
		// por su primera anotación —de qué va—, y las antiguas de la ficha sin el documento en sus columnas.
		// @ Parametros:
		// $tercero -> (string) 'idProveedor' o 'idCliente'.
		// $id -> (int) Su identificador.
		// @ Devolvemos:
		// array con una fila por incidencia, en orden de número, o con 'error' y 'consulta' si falla.
		$respuesta = array();
		$porNumero = array();
		$numeros = $this->incidenciasDeTercero($tercero, $id);
		if (!empty($numeros)) {
			$marcas = array();
			foreach ($numeros as $numero) {
				$marcas[] = '?';
			}
			$sql = 'SELECT a.*, c.estado AS estadoActual, r.nombre AS responsable FROM modulo_incidencia a'
				. ' JOIN (SELECT num_incidencia, MIN(id) AS primera FROM modulo_incidencia WHERE num_incidencia IN (' . implode(',', $marcas) . ') GROUP BY num_incidencia) p ON p.primera = a.id'
				. ' LEFT JOIN modulo_incidenciat c ON c.id = a.num_incidencia LEFT JOIN usuarios r ON r.id = c.id_responsable';
			$smt = $this->consulta($sql, $numeros);
			if (gettype($smt) === 'array') {
				$respuesta = $smt;
			} else {
				while ($fila = $smt->fetch_assoc()) {
					$porNumero[(int) $fila['num_incidencia']] = $fila;
				}
			}
		}
		if (!isset($respuesta['error'])) {
			$ficha = self::TERCEROS[$tercero]['ficha'];
			$adjuntas = $this->incidenciasAdjuntas($id, $ficha[0], $ficha[1]);
			if (isset($adjuntas['error'])) {
				$respuesta = $adjuntas;
			} else {
				foreach ($adjuntas as $fila) {
					if (!isset($porNumero[(int) $fila['num_incidencia']])) {
						$porNumero[(int) $fila['num_incidencia']] = $fila;
					}
				}
				ksort($porNumero);
				$respuesta = array_values($porNumero);
			}
		}
		return $respuesta;
	}

	public function documentosDe($numero)
	{
		// @ Objetivo:
		// Los documentos de una incidencia —los distintos de sus anotaciones—, con su nombre y su enlace.
		// @ Parametros:
		// $numero -> (int) El número de la incidencia.
		// @ Devolvemos:
		// array de documentos, de nombreDocumento(); vacío si la consulta falla.
		$respuesta = array();
		$smt = $this->consulta('SELECT dedonde, vista, id_documento, MIN(id) AS primera FROM modulo_incidencia'
			. ' WHERE num_incidencia = ? AND id_documento IS NOT NULL GROUP BY dedonde, vista, id_documento ORDER BY primera', array((int) $numero));
		if (gettype($smt) !== 'array') {
			while ($fila = $smt->fetch_assoc()) {
				$respuesta[] = $this->nombreDocumento($fila['dedonde'], $fila['vista'], $fila['id_documento']);
			}
		}
		return $respuesta;
	}

	public function incidenciasDelDocumento($idReal, $dedonde, $vista)
	{
		// @ Objetivo:
		// Las incidencias de un documento y las de los documentos de los que viene: un albarán, las de sus pedidos;
		// una factura, las de sus albaranes y las de los pedidos de esos albaranes.
		// @ Parametros:
		// $idReal -> (int) El identificador del documento.
		// $dedonde -> (string) Su origen.
		// $vista -> (string) Su vista.
		// @ Devolvemos:
		// array de anotaciones, o con 'error' y 'consulta' si falla la del documento.
		$respuesta = $this->incidenciasAdjuntas($idReal, $dedonde, $vista);
		if (!isset($respuesta['error']) && isset(self::ANTERIORES[$dedonde][$vista])) {
			foreach (self::ANTERIORES[$dedonde][$vista] as $anterior) {
				$sql = 'SELECT DISTINCT ' . $anterior['anterior'] . ' FROM ' . $anterior['tabla'] . ' WHERE ' . $anterior['columna'] . ' = ? AND ' . $anterior['anterior'] . ' > 0';
				$smt = $this->consulta($sql, array((int) $idReal));
				if (gettype($smt) !== 'array') {
					while ($fila = $smt->fetch_row()) {
						// El anterior, con los suyos
						$delAnterior = $this->incidenciasDelDocumento((int) $fila[0], $dedonde, $anterior['vista']);
						if (!isset($delAnterior['error'])) {
							$respuesta = array_merge($respuesta, $delAnterior);
						}
					}
				}
			}
		}
		return $respuesta;
	}

	public function htmlAdjuntas($filas)
	{
		// @ Objetivo:
		// La tabla de las incidencias de un documento, una fila por incidencia: su número enlazado a la ficha, de
		// qué va —su primera anotación— con su fecha, su estado y su responsable.
		// @ Parametros:
		// $filas -> (array) Las anotaciones, de incidenciasDelDocumento() o incidenciasDeLaFicha().
		// @ Devolvemos:
		// (string) El HTML; vacío sin incidencias.
		$incidencias = array();
		foreach ($filas as $n => $fila) {
			$clave = 'f' . $n;
			if (isset($fila['num_incidencia'])) {
				$clave = 'n' . (int) $fila['num_incidencia'];
			}
			if (!isset($incidencias[$clave])) {
				$incidencias[$clave] = $fila;
			}
		}
		$html = '';
		if (!empty($incidencias)) {
			$html = '<table class="table table-striped">'
				. '<thead><tr><th>Nº</th><th>Fecha</th><th>De qué va</th><th>Estado</th><th>Responsable</th></tr></thead><tbody>';
			foreach ($incidencias as $fila) {
				$numero = isset($fila['num_incidencia']) ? (int) $fila['num_incidencia'] : 0;
				$enlace = '';
				if ($numero > 0) {
					$enlace = '<a href="../mod_incidencias/incidencia.php?id=' . $numero . '">nº ' . $numero . '</a>';
				}
				// El estado de ahora de la incidencia; si la fila no lo trae, el de la anotación
				$estado = '';
				if (isset($fila['estadoActual'])) {
					$estado = $fila['estadoActual'];
				} elseif (isset($fila['estado'])) {
					$estado = $fila['estado'];
				}
				$fecha = isset($fila['fecha_creacion']) ? $fila['fecha_creacion'] : '';
				$mensaje = isset($fila['mensaje']) ? $fila['mensaje'] : '';
				$responsable = isset($fila['responsable']) ? $fila['responsable'] : '';
				$html .= '<tr class="incidenciaAdjunta">'
					. '<td>' . $enlace . '</td>'
					. '<td>' . htmlspecialchars((string) $fecha, ENT_QUOTES) . '</td>'
					. '<td>' . htmlspecialchars((string) $mensaje, ENT_QUOTES) . '</td>'
					. '<td>' . htmlspecialchars((string) $estado, ENT_QUOTES) . '</td>'
					. '<td>' . htmlspecialchars((string) $responsable, ENT_QUOTES) . '</td>'
					. '</tr>';
			}
			$html .= '</tbody></table>';
		}
		return $html;
	}

	public function incidenciasAbiertas($idUsuario = 0, $primeras = array())
	{
		// @ Objetivo:
		// Las incidencias abiertas o en espera, para añadirles un documento. Las más recientes primero; las pedidas,
		// antes, aunque sean antiguas, para que no se queden fuera del límite.
		// @ Parametros:
		// $idUsuario -> (int) Con usuario, solo aquellas en las que puede escribir: es su responsable, la creó o está
		// sin asignar.
		// $primeras -> (array) Los números que van primero.
		// @ Devolvemos:
		// array con el número, de qué va (asunto) y el valor de su estado en la ventana (valorEstado); vacío si la
		// consulta falla.
		$sql = 'SELECT c.id, c.estado, (SELECT p.mensaje FROM modulo_incidencia p WHERE p.num_incidencia = c.id ORDER BY p.id LIMIT 1) AS asunto'
			. ' FROM modulo_incidenciat c WHERE c.estado <> ?';
		$params = array(self::ESTADOS[1]);
		if ((int) $idUsuario > 0) {
			$sql .= ' AND (c.id_responsable = ? OR c.id_usuario = ? OR c.id_responsable IS NULL'
				. ' OR NOT EXISTS (SELECT 1 FROM usuarios r WHERE r.id = c.id_responsable AND r.estado = \'activo\'))';
			$params[] = (int) $idUsuario;
			$params[] = (int) $idUsuario;
		}
		if (empty($primeras)) {
			$sql .= ' ORDER BY c.id DESC';
		} else {
			$marcas = array();
			foreach ($primeras as $numero) {
				$marcas[] = '?';
				$params[] = (int) $numero;
			}
			$sql .= ' ORDER BY c.id IN (' . implode(',', $marcas) . ') DESC, c.id DESC';
		}
		$sql .= ' LIMIT 100';
		$smt = $this->consulta($sql, $params);
		$respuesta = array();
		if (gettype($smt) !== 'array') {
			while ($fila = $smt->fetch_assoc()) {
				$fila['valorEstado'] = (int) array_search($fila['estado'], self::ESTADOS, true);
				$respuesta[] = $fila;
			}
		}
		return $respuesta;
	}

	public function cabecera($numero)
	{
		// @ Objetivo:
		// La cabecera de una incidencia, con el nombre de su responsable y de quien la abrió.
		// @ Parametros:
		// $numero -> (int) El número de la incidencia.
		// @ Devolvemos:
		// array con la cabecera; vacío si no la tiene o si la consulta falla.
		$sql = 'SELECT c.*, r.nombre AS responsable, u.nombre AS creadaPor FROM modulo_incidenciat c'
			. ' LEFT JOIN usuarios r ON r.id = c.id_responsable LEFT JOIN usuarios u ON u.id = c.id_usuario WHERE c.id = ?';
		$smt = $this->consulta($sql, array((int) $numero));
		$respuesta = array();
		if (gettype($smt) !== 'array') {
			$fila = $smt->fetch_assoc();
			if ($fila) {
				$respuesta = $fila;
			}
		}
		return $respuesta;
	}

	private function sqlListado($vista, $idUsuario, &$params)
	{
		// @ Objetivo:
		// La consulta del listado, como tabla derivada para que el buscador y el filtro se le apliquen por fuera: una
		// fila por número —también las que no tienen cabecera—, con de qué va, el responsable, el estado y los días.
		// @ Parametros:
		// $vista -> (string) mias (sin resolver, también las sin asignar), sinasignar (sin resolver), creadas, suyas
		// (todas las mías), o
		// cualquier otra: todas.
		// $idUsuario -> (int) El usuario.
		// $params -> (array) Recibe los valores de la consulta.
		// @ Devolvemos:
		// (string) La tabla derivada.
		$condicion = '';
		$params = array();
		if ($vista === 'mias') {
			// Las suyas y las sin asignar: sin responsable, o con uno que ya no está activo
			$condicion = ' WHERE c.id IS NOT NULL AND (c.id_responsable = ? OR c.id_responsable IS NULL OR COALESCE(r.estado, \'\') <> \'activo\') AND c.estado <> ?';
			$params = array((int) $idUsuario, self::ESTADOS[1]);
		} elseif ($vista === 'sinasignar') {
			$condicion = ' WHERE c.id IS NOT NULL AND (c.id_responsable IS NULL OR r.estado <> \'activo\') AND c.estado <> ?';
			$params = array(self::ESTADOS[1]);
		} elseif ($vista === 'creadas') {
			$condicion = ' WHERE p.id_usuario = ?';
			$params = array((int) $idUsuario);
		} elseif ($vista === 'suyas') {
			// También resueltas: las que tiene, las que creó y aquellas en las que dio un paso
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
		// @ Objetivo:
		// Las incidencias del listado en la vista pedida, con el filtro y el orden del paginado.
		// @ Parametros:
		// $vista -> (string) La vista, como en sqlListado().
		// $idUsuario -> (int) El usuario.
		// $filtro -> (string) El WHERE y el orden del paginado.
		// $filtroParams -> (array) Sus valores.
		// $limite -> (string) El LIMIT del paginado.
		// @ Devolvemos:
		// array con 'NItems'; con 'error' y 'consulta' si falla.
		$params = array();
		$sql = 'SELECT * FROM ' . $this->sqlListado($vista, $idUsuario, $params) . ' ' . $filtro . ' ' . $limite;
		$smt = $this->consulta($sql, array_merge($params, $filtroParams));
		$filas = array();
		if (gettype($smt) === 'array') {
			$respuesta = array('error' => $smt['error'], 'consulta' => $sql, 'NItems' => $filas);
		} else {
			while ($fila = $smt->fetch_assoc()) {
				$filas[] = $fila;
			}
			$respuesta = array('NItems' => $filas);
		}
		return $respuesta;
	}

	public function contarListado($vista, $idUsuario, $filtroSinOrden, $filtroParams)
	{
		// @ Objetivo:
		// Cuántas incidencias hay en la vista pedida, con el filtro.
		// @ Parametros:
		// $vista -> (string) La vista, como en sqlListado().
		// $idUsuario -> (int) El usuario.
		// $filtroSinOrden -> (string) El WHERE del paginado.
		// $filtroParams -> (array) Sus valores.
		// @ Devolvemos:
		// (int) Cuántas; 0 si la consulta falla.
		$params = array();
		$respuesta = 0;
		$smt = $this->consulta('SELECT COUNT(*) FROM ' . $this->sqlListado($vista, $idUsuario, $params) . ' ' . $filtroSinOrden, array_merge($params, $filtroParams));
		if (gettype($smt) !== 'array') {
			$respuesta = (int) $smt->fetch_row()[0];
		}
		return $respuesta;
	}
}
