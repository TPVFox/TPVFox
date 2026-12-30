<?php

include_once $RutaServidor . $HostNombre . '/clases/ClaseTFModelo.php';
require_once($RutaServidor . $HostNombre . '/plugins/plugins.php');
include_once $URLCom . '/modulos/mod_usuario/clases/claseUsuarios.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseReorganizar extends TFModelo
{
    use MontarAdvertenciaTrait;

    public $plugins; // (array) de objectos que son los plugins que vamos tener para este modulo.
    public $idTiendaWeb = 0;
    public function __construct()
    {
        // Cargamos plugin si hay para este modulo.
        $this->view = str_replace($_SERVER['DOCUMENT_ROOT'], '', $_SERVER['PHP_SELF']);
        $plugins = new ClasePlugins('mod_reorganizacion', $this->view);
        $this->plugins = $plugins->GetParametrosPlugins();
    }
    public function ocuparCierre()
    {
        // @ Objetivo: que dos cierres vayan uno detrás de otro. Espera al otro hasta treinta segundos.
        // @ Devolvemos: (bool) false si el otro no ha terminado.
        $bloqueo = $this->consulta("SELECT GET_LOCK(CONCAT('cierre stock ', DATABASE()), 30) AS libre");
        return $bloqueo['datos'][0]['libre'] == 1;
    }

    public function soltarCierre()
    {
        // @ Objetivo: dejar paso al siguiente cierre.
        $this->consultaDML("DO RELEASE_LOCK(CONCAT('cierre stock ', DATABASE()))");
    }

    private function tiendaDelCierre()
    {
        // @ Objetivo: la tienda cuyas existencias se cierran, la de la sesión
        $idTienda = 1;
        if (isset($_SESSION['tiendaTpv']['idTienda'])) {
            $idTienda = (int) $_SESSION['tiendaTpv']['idTienda'];
        }
        return $idTienda;
    }

    private function listaDeNumeros($ids)
    {
        // @ Objetivo: una lista de números para un IN, con cada valor convertido en entero
        return implode(',', array_map('intval', $ids));
    }

    public function SetPlugin($nombre_plugin)
    {
        // @ Objetivo
        // Devolver el Object del plugin en cuestion.
        // @ nombre_plugin -> (string) Es el nombre del plugin que hay parametros de este.
        // Devuelve:
        // Puede devolcer Objeto  o boreano false.
        $Obj = false;
        if (count($this->plugins) > 0) {
            foreach ($this->plugins as $plugin) {
                if ($plugin['datos_generales']['nombre_fichero_clase'] === $nombre_plugin) {
                    $Obj = $plugin['clase'];
                }
            }
        }
        return $Obj;
    }

    public function contar($tipo = '')
    {
        // Contar articulos de web o de tpv
        if ($tipo === 'web') {
            $tabla = ' articulosTiendas where idTienda=' . $this->idTiendaWeb; // espacios es importante.
        } else {
            $tabla = ' articulos ';
        }
        $sql = 'SELECT COUNT(idArticulo) AS contador '
            . 'FROM' . $tabla;
        $resultado = $this->consulta($sql);
        return $resultado['datos'][0]['contador'];
    }

    public function setIdTiendaWeb($id)
    {
        $this->idTiendaWeb = $id;
    }

    public function obtenerIdsWeb($inicio, $cantidad)
    {

        $sql = 'SELECT T.idArticulo, T.idVirtuemart, (' .
            'SELECT IFNULL( stockOn, 0 ) ' .
            'FROM articulosStocks ' .
            'WHERE T.idArticulo = idArticulo ' .
            ') as stockOn, ( ' .
            'SELECT pvpSiva ' .
            'FROM `articulosPrecios` ' .
            'WHERE T.idArticulo = idArticulo ) as pvpSiva ' .
            'FROM `articulosTiendas` AS T ' .
            'WHERE T.idTienda = ' . $this->idTiendaWeb .
            ' LIMIT ' . $inicio . ',' . $cantidad;

        $resultado = $this->consulta($sql);
        return $resultado;
    }
    public function obtenerUsuarios()
    {
        // @ Objetivo:
        // Obtener todos los usuarios
        $BDTpv = parent::getDbo();
        $CUsuario = new ClaseUsuarios($BDTpv);
        $usuarios = $CUsuario->todosUsuarios();
        $respuesta = array();
        $respuesta = $usuarios['datos']; // array con los datos usuario.
        return $respuesta;
    }

    public function contarFamilias($idsFamiliasCierreStock = array())
    {
        $filtroFamilias = '';
        if (count($idsFamiliasCierreStock) > 0) {
            $filtroFamilias = ' AND s.idArticulo NOT IN (SELECT idArticulo FROM articulosFamilias WHERE idFamilia IN (' . $this->listaDeNumeros($idsFamiliasCierreStock) . ')) ';
        }
        $sql = 'SELECT
                    DISTINCT v.idN1
                FROM articulosStocks s
                JOIN articulosFamilias f ON s.idArticulo = f.idArticulo
                JOIN vw_jerarquias_familias v ON v.idFamilia = f.idFamilia
                WHERE s.stockOn > 0
                AND s.idTienda = ' . $this->tiendaDelCierre() . '
                ' . $filtroFamilias . '
                ORDER BY v.idN1;';
        $resultado = $this->consulta($sql);
        // Devolver array de los ids familias
        $familias = array();
        foreach ($resultado['datos'] as $fila) {
            $familias[] = $fila['idN1'];
        }
        return $familias;
    }

    public function contarProductosSubfamilias($idFamilia = '', $familiasExcluidas = array())
    {
        // @ Objetivo:
        // Contar el número de productos que hay en cada subfamilia (idN2) de una familia principal (idN1)
        // Esto es importante para el cierre automatico y agrupar por albaranes adaptadado a num_productos.
        $filtroExcluidas = '';
        if (count($familiasExcluidas) > 0) {
            $filtroExcluidas = ' AND s.idArticulo NOT IN (SELECT idArticulo FROM articulosFamilias WHERE idFamilia IN (' . $this->listaDeNumeros($familiasExcluidas) . ')) ';
        }
        $sql = 'SELECT
                    v.idN2,
                    COUNT(*) AS total_articulos
                FROM articulosStocks s
                JOIN articulosFamilias f ON s.idArticulo = f.idArticulo
                JOIN vw_jerarquias_familias v ON v.idFamilia = f.idFamilia
                WHERE v.idN1 = ' . (int) $idFamilia . '
                ' . $filtroExcluidas . '
                AND s.stockOn > 0
                AND s.idTienda = ' . $this->tiendaDelCierre() . '
                GROUP BY v.idN2
                ORDER BY total_articulos DESC;';
        $resultado = $this->consulta($sql);
        // Devolver el array de subfamilias y total articulos
        $subfamilias = array();
        //Si hay resultados
        if (isset($resultado['datos']) && count($resultado['datos']) > 0) {
            foreach ($resultado['datos'] as $fila) {
                $subfamilias[] = array(
                    'idN2' => $fila['idN2'],
                    'total_articulos' => $fila['total_articulos']
                );
            }
        }
        return $subfamilias;
    }

    public function obtenerProductosPorFamilia($idFamilia, $subfamiliasProcesar = array(), $familiasExcluidas = array())
    {
        $filtroSubfamilias = '';
        if (count($subfamiliasProcesar) > 0) {
            $filtroSubfamilias = ' AND (v.idN2 IS NULL OR v.idN2 NOT IN (' . $this->listaDeNumeros($subfamiliasProcesar) . ')) ';
        }
        $filtroExcluidas = '';
        if (count($familiasExcluidas) > 0) {
            $filtroExcluidas = ' AND s.idArticulo NOT IN (SELECT idArticulo FROM articulosFamilias WHERE idFamilia IN (' . $this->listaDeNumeros($familiasExcluidas) . ')) ';
        }
        $sql = 'SELECT
                    s.idArticulo,
                    s.stockOn
                FROM articulosStocks s
                JOIN articulosFamilias f ON s.idArticulo = f.idArticulo
                JOIN vw_jerarquias_familias v ON v.idFamilia = f.idFamilia
                WHERE v.idN1 = ' . (int) $idFamilia . '
                ' . $filtroSubfamilias . '
                ' . $filtroExcluidas . '
                AND s.stockOn > 0
                AND s.idTienda = ' . $this->tiendaDelCierre() . ';';
        $resultado = $this->consulta($sql);
        // Devolver array de ids articulos
        $articulos = array();
        if (isset($resultado['datos']) && count($resultado['datos']) > 0) {
            foreach ($resultado['datos'] as $fila) {
                $articulos[] = array(
                    'idArticulo' => $fila['idArticulo'],
                    'stockOn' => $fila['stockOn']
                );
            }
        }
        return $articulos;
    }
    // Obtener los productos de un una familia concreta
    public function obtenerProductosPorIdFamilia($idFamilia, $familiasExcluidas = array())
    {
        $filtroExcluidas = '';
        if (count($familiasExcluidas) > 0) {
            $filtroExcluidas = ' AND s.idArticulo NOT IN (SELECT idArticulo FROM articulosFamilias WHERE idFamilia IN (' . $this->listaDeNumeros($familiasExcluidas) . ')) ';
        }
        $sql = 'SELECT
                    s.idArticulo,
                    s.stockOn
                FROM articulosStocks s
                JOIN articulosFamilias f ON s.idArticulo = f.idArticulo
                JOIN vw_jerarquias_familias v ON v.idFamilia = f.idFamilia
                WHERE v.idFamilia = ' . (int) $idFamilia . '
                ' . $filtroExcluidas . '
                AND s.stockOn > 0
                AND s.idTienda = ' . $this->tiendaDelCierre() . ';';
        $resultado = $this->consulta($sql);
        // Devolver array de ids articulos
        $articulos = array();
        if (isset($resultado['datos']) && count($resultado['datos']) > 0) {
            foreach ($resultado['datos'] as $fila) {
                $articulos[] = array(
                    'idArticulo' => $fila['idArticulo'],
                    'stockOn' => $fila['stockOn']
                );
            }
        }
        return $articulos;
    }

    // Obtener los productos restantes:
    public function obtenerProductosPendientesCierre($familiasExcluidas = array())
    {
        $filtroExcluidas = '';
        if (count($familiasExcluidas) > 0) {
            $filtroExcluidas = ' AND s.idArticulo NOT IN (SELECT idArticulo FROM articulosFamilias WHERE idFamilia IN (' . $this->listaDeNumeros($familiasExcluidas) . ')) ';
        }
        $sql = 'SELECT
                    s.idArticulo,
                    s.stockOn
                FROM articulosStocks s
                WHERE s.stockOn > 0
                ' . $filtroExcluidas . '
                AND s.idTienda = ' . $this->tiendaDelCierre() . ';';
        $resultado = $this->consulta($sql);
        // Devolver array de ids articulos
        $articulos = array();
        if (isset($resultado['datos']) && count($resultado['datos']) > 0) {
            foreach ($resultado['datos'] as $fila) {
                $articulos[] = array(
                    'idArticulo' => $fila['idArticulo'],
                    'stockOn' => $fila['stockOn']
                );
            }
        }
        return $articulos;
    }

    public function obtenerProductosPorSubfamilia($idSubfamilia, $familiasExcluidas = array())
    {
        $filtroExcluidas = '';
        if (count($familiasExcluidas) > 0) {
            $filtroExcluidas = ' AND s.idArticulo NOT IN (SELECT idArticulo FROM articulosFamilias WHERE idFamilia IN (' . $this->listaDeNumeros($familiasExcluidas) . ')) ';
        }
        $sql = 'SELECT
                    s.idArticulo,
                    s.stockOn
                FROM articulosStocks s
                JOIN articulosFamilias f ON s.idArticulo = f.idArticulo
                JOIN vw_jerarquias_familias v ON v.idFamilia = f.idFamilia
                WHERE v.idN2 = ' . (int) $idSubfamilia . '
                ' . $filtroExcluidas . '
                AND s.stockOn > 0
                AND s.idTienda = ' . $this->tiendaDelCierre() . ';';
        $resultado = $this->consulta($sql);
        // Devolver array de ids articulos
        $articulos = array();
        if (isset($resultado['datos']) && count($resultado['datos']) > 0) {
            foreach ($resultado['datos'] as $fila) {
                $articulos[] = array(
                    'idArticulo' => $fila['idArticulo'],
                    'stockOn' => $fila['stockOn']
                );
            }
        }
        return $articulos;
    }

    public function obtenerNivelFamilia($idFamilia)
    {
        $sql = 'SELECT nivel FROM vw_jerarquias_familias WHERE idFamilia = ' . (int) $idFamilia;
        $resultado = $this->consulta($sql);
        if (isset($resultado['datos'][0])) {
            return $resultado['datos'][0]['nivel'];
        } else {
            return null;
        }
    }

    public function articulosAlbaranCierre($idArticulo)
    {
        $sql = 'SELECT acb.codBarras AS ccodbar, a.articulo_name AS cdetalle, a.ultimoCoste AS costSiva, a.iva AS iva
                FROM articulos a
                    LEFT JOIN articulosCodigoBarras acb ON a.idArticulo = acb.idArticulo
                WHERE a.idArticulo = ' . (int) $idArticulo;;
        $resultado = $this->consulta($sql);
        if (isset($resultado['datos'][0])) {
            return $resultado['datos'][0];
        } else {
            return array();
        }
    }

    public function buscarFamiliaId($idFamilia)
    {
        $sql = 'SELECT * from familias where idFamilia=' . (int) $idFamilia;
        $smt = $this->consulta($sql);
        if (isset($smt['error'])) {
            $respuesta['error'] = $smt['error'];
            $respuesta['consulta'] = $smt['consulta'];
        } else {
            $respuesta = $smt['datos'][0];
        }
        return $respuesta;
    }
}
