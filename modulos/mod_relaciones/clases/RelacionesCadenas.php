<?php

include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesModelo.php';
include_once $URLCom . '/modulos/mod_relaciones/clases/RelacionesAplicacion.php';

// @ Objetivo
// La cadena guardada de una relación: con qué proveedor, qué versión, qué recetas añadidas y qué
// proporción de peso y valor se aplica, para no repetirlo cada mes. Una por relación. No guarda
// cantidades ni precios, y no cambia las relaciones.
class RelacionesCadenas extends RelacionesModelo
{
    public function leer($numRelacion, $hermanas)
    {
        // @ Objetivo
        // La cadena guardada de una relación, con las recetas que hoy se pueden aplicar; las demás,
        // de baja o que ya no cuelgan de ella, aparte y por su nombre.
        // @ Parametros
        //      $numRelacion -> (int) la relación.
        //      $hermanas -> lo que devuelve RelacionesAplicacion::hermanas() de ella.
        // @ Devolvemos
        //      ['datos'] con idProveedor, version, porEntradas ('1' o ''), ajustePeso, recetas
        //      (numRelacion y ajustePeso) y noValen (nombres); null si no hay cadena o falta la
        //      tabla; o ['error'].
        $instalada = $this->instalada();
        if (isset($instalada['error']) || !$instalada['datos']) {
            return isset($instalada['error']) ? $instalada : array('datos' => null);
        }
        $filas = $this->consultaPreparada('SELECT * FROM relacionesCadenas WHERE numRelacion = ?', array((int) $numRelacion));
        if (isset($filas['error']) || count($filas['datos']) === 0) {
            return isset($filas['error']) ? $filas : array('datos' => null);
        }
        $fila = $filas['datos'][0];
        $guardadas = json_decode((string) $fila['recetas'], true);
        if (!is_array($guardadas)) {
            $guardadas = array();
        }
        $cuelgan = $this->lasQueCuelgan($guardadas, $hermanas);
        $recetas = array();
        $noValen = array();
        foreach ($guardadas as $receta) {
            if (isset($cuelgan[(int) $receta['numRelacion']])) {
                $recetas[] = $receta;
            } else {
                $noValen[] = $this->nombreDeLaRelacion((int) $receta['numRelacion']);
            }
        }

        return array('datos' => array(
            'idProveedor' => (int) $fila['idProveedor'],
            'version' => $fila['version'],
            'porEntradas' => (int) $fila['porEntradas'] === 1 ? '1' : '',
            'ajustePeso' => (string) (float) $fila['ajustePeso'],
            'recetas' => $recetas,
            'noValen' => $noValen,
        ));
    }

    public function guardar($cadena, $idUsuario)
    {
        // @ Objetivo
        // Guardar la cadena de una relación; si ya tenía una, la sustituye. Comprueba que se pueda
        // aplicar: el proveedor es «Especial», y las recetas son de las que se ofrecen con la
        // relación, sin repetir y colgando de ella.
        // @ Parametros
        //      $cadena -> (array) numRelacion, idProveedor, version, porEntradas, ajustePeso y recetas
        //                 —por receta, numRelacion y ajustePeso; false si la lista llegó mal—.
        //      $idUsuario -> (int) usuario de sesión.
        // @ Devolvemos
        //      ['datos'] con la cadena, como la devuelve leer(); o ['error'].
        $CAplicacion = new RelacionesAplicacion();
        $instalada = $this->instalada();
        if (isset($instalada['error'])) {
            return $instalada;
        }
        if (!$instalada['datos']) {
            return array('error' => $this->montarAdvertencia('danger', 'Falta la tabla de las cadenas guardadas: avisa al administrador.'));
        }
        if (!ctype_digit($cadena['numRelacion']) || !ctype_digit($cadena['idProveedor'])) {
            return array('error' => $this->montarAdvertencia('warning', 'Elige el proveedor y la relación antes de guardar.'));
        }
        $proveedor = $CAplicacion->proveedorEspecial((int) $cadena['idProveedor']);
        if (isset($proveedor['error'])) {
            return $proveedor;
        }
        $hermanas = $CAplicacion->hermanas((int) $cadena['numRelacion']);
        if (isset($hermanas['error'])) {
            return $hermanas;
        }
        $valida = in_array($cadena['version'], array('periodo', 'vigente'), true) && $this->ajusteValido($cadena['ajustePeso']) && is_array($cadena['recetas']);
        $recetas = array();
        if ($valida) {
            foreach ($cadena['recetas'] as $receta) {
                if (!is_array($receta) || !isset($receta['numRelacion']) || !ctype_digit((string) $receta['numRelacion'])
                    || !isset($receta['ajustePeso']) || !$this->ajusteValido($receta['ajustePeso'])) {
                    $valida = false;
                } else {
                    $recetas[(int) $receta['numRelacion']] = array('numRelacion' => (int) $receta['numRelacion'], 'ajustePeso' => (string) $receta['ajustePeso']);
                }
            }
            // Una repetida o una que no cuelga deja menos recetas que las que llegaron.
            $valida = $valida && count($this->lasQueCuelgan($recetas, $hermanas)) === count($cadena['recetas']);
        }
        if (!$valida) {
            return array('error' => $this->montarAdvertencia('warning', 'La cadena no se puede guardar: quita las recetas que no partan de un producto suyo y vuelve a guardarla.'));
        }
        $sql = 'INSERT INTO relacionesCadenas (numRelacion, idProveedor, version, porEntradas, ajustePeso, recetas, idUsuario, fechaModificacion)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE idProveedor = VALUES(idProveedor), version = VALUES(version),'
            . ' porEntradas = VALUES(porEntradas), ajustePeso = VALUES(ajustePeso), recetas = VALUES(recetas), idUsuario = VALUES(idUsuario),'
            . ' fechaModificacion = VALUES(fechaModificacion)';
        $guardada = $this->consultaPreparada($sql, array((int) $cadena['numRelacion'], (int) $cadena['idProveedor'], $cadena['version'],
            $cadena['porEntradas'] === '1' ? 1 : 0, $cadena['ajustePeso'], json_encode(array_values($recetas)), (int) $idUsuario, date('Y-m-d H:i:s')));
        if (isset($guardada['error'])) {
            return $guardada;
        }

        return $this->leer((int) $cadena['numRelacion'], $hermanas);
    }

    private function instalada()
    {
        // @ Objetivo
        // Si la tabla de las cadenas está en esta instalación.
        $tabla = $this->consultaPreparada("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name = 'relacionesCadenas'");
        if (isset($tabla['error'])) {
            return $tabla;
        }

        return array('datos' => (int) $tabla['datos'][0]['n'] === 1);
    }

    private function lasQueCuelgan($recetas, $hermanas)
    {
        // @ Objetivo
        // Qué recetas de una lista se pueden aplicar juntas: las que se ofrecen con la relación y
        // parten de su producto, o de uno que sale de ella o de otra receta de la lista.
        // @ Devolvemos
        //      (array) sus números, como claves.
        $ofrecidas = array_column($hermanas['datos'], null, 'numRelacion');
        $enElArbol = array_merge(array($hermanas['elegida']['idEntrada']), $hermanas['elegida']['salidas']);
        $cuelgan = array();
        $hayCambio = true;
        while ($hayCambio) {
            $hayCambio = false;
            foreach ($recetas as $receta) {
                $numero = (int) $receta['numRelacion'];
                if (!isset($cuelgan[$numero]) && isset($ofrecidas[$numero]) && in_array($ofrecidas[$numero]['idEntrada'], $enElArbol)) {
                    $cuelgan[$numero] = true;
                    $enElArbol = array_merge($enElArbol, $ofrecidas[$numero]['salidas']);
                    $hayCambio = true;
                }
            }
        }

        return $cuelgan;
    }

    private function ajusteValido($ajuste)
    {
        return is_numeric($ajuste) && $ajuste >= RelacionesAplicacion::AJUSTE_MINIMO && $ajuste <= RelacionesAplicacion::AJUSTE_MAXIMO;
    }

    private function nombreDeLaRelacion($numRelacion)
    {
        // @ Objetivo
        // El nombre de la última versión de una relación, para nombrarla; sin nombre, su número.
        $filas = $this->consultaPreparada('SELECT nombre FROM relaciones WHERE numRelacion = ? ORDER BY id DESC LIMIT 1', array($numRelacion));
        if (isset($filas['datos'][0]['nombre']) && $filas['datos'][0]['nombre'] !== '') {
            return $filas['datos'][0]['nombre'];
        }

        return 'Relación ' . $numRelacion;
    }
}
