<?php

/**
 * Calcula las fechas y etiquetas de un periodo POSStock.
 *
 * @param string $tipo    'semana' | 'quincena' | 'mes' | 'trimestre' | 'cuatrimestre' | 'semestre' | 'anual' | 'estacional'
 * @param int    $numero  Número del periodo dentro del año:
 *                        semana        : 1–52/53 anclado al 01-Ene (sem 1: 01-Ene → primer dom).
 *                        quincena      : 1–24 (impar = 1ª quincena del mes, par = 2ª quincena).
 *                                        Ej: 1=1ªEne, 2=2ªEne, 3=1ªFeb, 4=2ªFeb …
 *                        mes           : 1–12
 *                        trimestre     : 1–4  (T1=Ene-Mar, T2=Abr-Jun, T3=Jul-Sep, T4=Oct-Dic)
 *                        cuatrimestre  : 1–3  (C1=Ene-Abr, C2=May-Ago, C3=Sep-Dic)
 *                        semestre      : 1–2  (S1=Ene-Jun, S2=Jul-Dic)
 *                        anual         : siempre 1 (01-Ene → 31-Dic)
 *                        estacional    : 1–5  (Invierno=01Ene–20Mar, Primavera=21Mar–20Jun,
 *                                              Verano=21Jun–22Sep, Otoño=23Sep–30Nov, Navidad=01Dic–31Dic)
 * @param int    $anio    Año del ejercicio
 *
 * @return array|null  Con las claves:
 *   fecha_inicio_movimientos, fecha_fin_movimientos,
 *   fecha_inicio_stock (siempre 01-Ene del ejercicio),
 *   fecha_fin_stock    (día anterior al inicio de movimientos),
 *   label_movimientos, label_stock, total_periodos
 */
function calcularPeriodoPosstock($tipo, $numero, $anio)
{
    $anio   = (int)$anio;
    $numero = (int)$numero;

    // Un número fuera de los periodos del tipo no da periodo (la semana se comprueba al final,
    // porque su total depende del año)
    $periodos_del_tipo = ['quincena' => 24, 'mes' => 12, 'trimestre' => 4, 'cuatrimestre' => 3, 'semestre' => 2];
    if (isset($periodos_del_tipo[$tipo]) && ($numero < 1 || $numero > $periodos_del_tipo[$tipo])) {
        return null;
    }
    if ($tipo === 'semana' && $numero < 1) {
        return null;
    }

    $meses_cortos = [
        '',
        'Ene',
        'Feb',
        'Mar',
        'Abr',
        'May',
        'Jun',
        'Jul',
        'Ago',
        'Sep',
        'Oct',
        'Nov',
        'Dic'
    ];
    $meses_largos = [
        '',
        'Enero',
        'Febrero',
        'Marzo',
        'Abril',
        'Mayo',
        'Junio',
        'Julio',
        'Agosto',
        'Septiembre',
        'Octubre',
        'Noviembre',
        'Diciembre'
    ];

    switch ($tipo) {

        case 'semana':
            // Semana anclada al 01-Ene del ejercicio (sistema POS anual).
            // Semana 1: 01-Ene → primer domingo del año.
            // Semanas 2+: lunes → domingo (o 31-Dic para la última, posiblemente corta).
            $jan1 = new DateTime(sprintf('%04d-01-01', $anio));
            $dow  = (int)$jan1->format('N'); // 1=lun … 7=dom

            // Fin de semana 1: el domingo de la semana que contiene Jan 1
            $fin_sem1 = clone $jan1;
            if ($dow !== 7) {
                $fin_sem1->modify('+' . (7 - $dow) . ' days');
            }

            $dec31 = new DateTime(sprintf('%04d-12-31', $anio));

            if ($numero === 1) {
                $inicio = clone $jan1;
                $fin    = clone $fin_sem1;
            } else {
                $inicio = clone $fin_sem1;
                $inicio->modify('+' . (($numero - 1) * 7 - 6) . ' days');
                $fin = clone $inicio;
                $fin->modify('+6 days');
                if ($fin > $dec31) $fin = clone $dec31; // truncar al 31-Dic
            }

            // Total de semanas del año con este sistema
            $dias_restantes = (int)$fin_sem1->diff($dec31)->days;
            $total_periodos = 1 + (int)ceil($dias_restantes / 7);
            if ($numero > $total_periodos) return null;

            $label_mov = 'Semana ' . $numero . ' ('
                . $inicio->format('d ') . $meses_cortos[(int)$inicio->format('n')]
                . ' – '
                . $fin->format('d ') . $meses_cortos[(int)$fin->format('n')]
                . ' ' . $anio . ')';
            break;

        case 'quincena':
            // numero 1–24: impar = 1ª quincena del mes, par = 2ª quincena
            $mes   = (int)ceil($numero / 2);
            $mitad = ($numero % 2 === 1) ? 1 : 2;

            if ($mitad === 1) {
                $inicio = new DateTime(sprintf('%04d-%02d-01', $anio, $mes));
                $fin    = new DateTime(sprintf('%04d-%02d-15', $anio, $mes));
            } else {
                $inicio = new DateTime(sprintf('%04d-%02d-16', $anio, $mes));
                $fin    = new DateTime(sprintf('%04d-%02d-01', $anio, $mes));
                $fin->modify('last day of this month'); // último día del mes
            }

            $total_periodos = 24;
            $label_mov = ($mitad === 1 ? '1ª' : '2ª') . ' quincena '
                . $meses_cortos[$mes] . ' ' . $anio;
            break;

        case 'mes':
            $inicio = new DateTime(sprintf('%04d-%02d-01', $anio, $numero));
            $fin    = clone $inicio;
            $fin->modify('last day of this month'); // último día del mes

            $total_periodos = 12;
            $label_mov = $meses_largos[$numero] . ' ' . $anio;
            break;

        case 'trimestre':
            $mes_ini = ($numero - 1) * 3 + 1;
            $mes_fin = $mes_ini + 2;
            $inicio  = new DateTime(sprintf('%04d-%02d-01', $anio, $mes_ini));
            $fin     = new DateTime(sprintf('%04d-%02d-01', $anio, $mes_fin));
            $fin->modify('last day of this month');

            $total_periodos = 4;
            $label_mov = 'T' . $numero . ' ' . $anio;
            break;

        case 'cuatrimestre':
            $mes_ini = ($numero - 1) * 4 + 1;
            $mes_fin = $mes_ini + 3;
            $inicio  = new DateTime(sprintf('%04d-%02d-01', $anio, $mes_ini));
            $fin     = new DateTime(sprintf('%04d-%02d-01', $anio, $mes_fin));
            $fin->modify('last day of this month');

            $total_periodos = 3;
            $label_mov = 'C' . $numero . ' ' . $anio
                . ' (' . $meses_cortos[$mes_ini] . '–' . $meses_cortos[$mes_fin] . ')';
            break;

        case 'semestre':
            $mes_ini = ($numero - 1) * 6 + 1;
            $mes_fin = $mes_ini + 5;
            $inicio  = new DateTime(sprintf('%04d-%02d-01', $anio, $mes_ini));
            $fin     = new DateTime(sprintf('%04d-%02d-01', $anio, $mes_fin));
            $fin->modify('last day of this month');

            $total_periodos = 2;
            $label_mov = ($numero === 1 ? '1er' : '2º') . ' semestre ' . $anio
                . ' (' . $meses_cortos[$mes_ini] . '–' . $meses_cortos[$mes_fin] . ')';
            break;

        case 'anual':
            $inicio = new DateTime(sprintf('%04d-01-01', $anio));
            $fin    = new DateTime(sprintf('%04d-12-31', $anio));

            $total_periodos = 1;
            $label_mov = 'Año ' . $anio;
            break;

        case 'estacional':
            // 5 estaciones dentro del año natural (sin cruzar frontera ene/dic)
            // 1=Invierno  01-Ene – 20-Mar
            // 2=Primavera 21-Mar – 20-Jun
            // 3=Verano    21-Jun – 22-Sep
            // 4=Otoño     23-Sep – 30-Nov
            // 5=Navidad   01-Dic – 31-Dic
            $estaciones = [
                1 => ['01-01', '03-20', 'Invierno'],
                2 => ['03-21', '06-20', 'Primavera'],
                3 => ['06-21', '09-22', 'Verano'],
                4 => ['09-23', '11-30', 'Otoño'],
                5 => ['12-01', '12-31', 'Navidad'],
            ];
            if (!isset($estaciones[$numero])) return null;
            [$md_ini, $md_fin, $nombre_est] = $estaciones[$numero];
            $inicio = new DateTime(sprintf('%04d-%s', $anio, $md_ini));
            $fin    = new DateTime(sprintf('%04d-%s', $anio, $md_fin));

            $total_periodos = 5;
            $label_mov = $nombre_est . ' ' . $anio;
            break;

        default:
            return null;
    }

    // ── Stock base ────────────────────────────────────────────────────────────
    //
    // Regla general: stock base = movimientos desde 01-Ene del ejercicio
    //                hasta el día anterior al inicio del periodo.
    //
    // Caso especial — primer periodo del año (inicio = 01-Ene):
    //   Jan 1 es festivo con importación de stock de apertura.
    //   Algunos sistemas registran la apertura el 31-Dic del año anterior;
    //   otros el 01-Ene. Para capturar ambos casos:
    //   · stock base: 31-Dic anterior → 01-Ene (ambos inclusive)
    //   · movimientos: arrancan desde Jan 2

    $fecha_inicio_mov_dt = clone $inicio;
    $fi_stock_dt         = new DateTime(sprintf('%04d-01-01', $anio));

    if ($inicio->format('m-d') === '01-01') {
        $fi_stock_dt = new DateTime(sprintf('%04d-12-31', $anio - 1));
        $fecha_inicio_mov_dt->modify('+1 day'); // movimientos desde Jan 2
    }

    $fecha_fin_stock_dt = clone $fecha_inicio_mov_dt;
    $fecha_fin_stock_dt->modify('-1 day'); // día anterior al inicio real de movimientos

    $label_stock = 'Stock base: '
        . $fi_stock_dt->format('d ')
        . $meses_cortos[(int)$fi_stock_dt->format('n')]
        . ' ' . $fi_stock_dt->format('Y') . ' – '
        . $fecha_fin_stock_dt->format('d ')
        . $meses_cortos[(int)$fecha_fin_stock_dt->format('n')]
        . ' ' . $fecha_fin_stock_dt->format('Y');

    // Mínimo de ventas necesario para calcular C5 según la granularidad del periodo.
    // Centralizado aquí para no duplicar lógica en el frontend.
    $min_ventas_c5_por_tipo = [
        'semana'       => 4,
        'quincena'     => 5,
        'mes'          => 7,
        'trimestre'    => 10,
        'estacional'   => 12,
        'cuatrimestre' => 15,
        'semestre'     => 21,
        'anual'        => 30,
    ];

    return [
        'fecha_inicio_movimientos' => $fecha_inicio_mov_dt->format('Y-m-d'),
        'fecha_fin_movimientos'    => $fin->format('Y-m-d'),
        'fecha_inicio_stock'       => $fi_stock_dt->format('Y-m-d'),
        'fecha_fin_stock'          => $fecha_fin_stock_dt->format('Y-m-d'),
        'fecha_inicio_periodo'     => $inicio->format('Y-m-d'),
        'label_movimientos'        => $label_mov,
        'label_stock'              => $label_stock,
        'total_periodos'           => $total_periodos,
        'min_ventas_c5'            => $min_ventas_c5_por_tipo[$tipo] ?? 3,
    ];
}

function htmlScriptsInformes($URLCom, $HostNombre)
{
    // @ Objetivo:
    // Lo que una página del módulo escribe para cargar su JavaScript, de modo que el navegador pida de
    // nuevo cada fichero que cambia: un mapa con cada fichero que se importa y su fecha, y detrás el
    // fichero de entrada con la suya.
    // @ Parametros:
    // $URLCom -> (string) Ruta de TPVFox en el servidor.
    // $HostNombre -> (string) Dirección de TPVFox para el navegador.
    // @ Devolvemos:
    // (string) El html del mapa y de la etiqueta del fichero de entrada.
    $ficheros = glob($URLCom . '/modulos/mod_informes/informes/*/*.js');
    $ficheros[] = $URLCom . '/lib/js/tpvfox.js';
    $mapa = array();
    foreach ($ficheros as $fichero) {
        $direccion = $HostNombre . substr($fichero, strlen($URLCom));
        $mapa[$direccion] = $direccion . '?v=' . filemtime($fichero);
    }
    $entrada = '/modulos/mod_informes/funciones.js';
    $html = '<script type="importmap">' . json_encode(array('imports' => $mapa), JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    $html .= '    <script src="' . $HostNombre . $entrada . '?v=' . filemtime($URLCom . $entrada) . '" type="module"></script>';
    return $html;
}

function getHtmlTitulo($cabecera)
{
    $html = '<h1>' . htmlspecialchars($cabecera['titulo_informe'], ENT_QUOTES) . '</h1>';
    return $html;
}
function getRangoFechas($cabecera)
{
    $html = 'Listado entre las fechas :' . $cabecera['Fecha_Inicio'] . '-----' . $cabecera['Fecha_Final'];
    return $html;
}

// ── La hoja de conteo impresa: «Para contar» y «Con el stock» ─────────────────────────────────────────
// Funciones que no leen la base: reciben las familias y los productos, y componen la hoja.


function arbolFamiliasConteo($familias)
{
    // @ Objetivo
    // El árbol de las familias en el orden en que se recorre: cada familia antes que sus subfamilias, y las
    // hermanas por nombre.
    // @ Parametros
    // $familias -> array de filas con idFamilia, familiaNombre y familiaPadre.
    // @ Devolvemos
    // array idFamilia => nombre, ruta (de la de arriba a ella, «Verdura › Hoja»), nivel (0 la de arriba) y orden
    // (su puesto al recorrer el árbol).
    $hijos = array();
    $existe = array();
    foreach ($familias as $familia) {
        $existe[(int) $familia['idFamilia']] = true;
    }
    foreach ($familias as $familia) {
        $padre = isset($existe[(int) $familia['familiaPadre']]) ? (int) $familia['familiaPadre'] : 0;
        $hijos[$padre][] = $familia;
    }
    $arbol = array();
    $recorrer = function ($padre, $nivel, $rutaPadre) use (&$recorrer, &$arbol, $hijos) {
        if (!isset($hijos[$padre])) {
            return;
        }
        $hermanas = $hijos[$padre];
        usort($hermanas, function ($a, $b) {
            return strcmp(mb_strtolower($a['familiaNombre']), mb_strtolower($b['familiaNombre']));
        });
        foreach ($hermanas as $familia) {
            $id = (int) $familia['idFamilia'];
            $ruta = $rutaPadre === '' ? $familia['familiaNombre'] : $rutaPadre . ' › ' . $familia['familiaNombre'];
            $arbol[$id] = array('nombre' => $familia['familiaNombre'], 'ruta' => $ruta, 'nivel' => $nivel, 'orden' => count($arbol));
            $recorrer($id, $nivel + 1, $ruta);
        }
    };
    $recorrer(0, 0, '');
    return $arbol;
}

function familiaDeConteo($idsFamilias, $arbol)
{
    // @ Objetivo
    // La familia en la que sale un producto en la hoja: la más concreta de las suyas —la de más nivel— y, entre
    // varias del mismo nivel, la primera del árbol. Sin ninguna que exista, null.
    $elegida = null;
    foreach ($idsFamilias as $id) {
        $id = (int) $id;
        if (!isset($arbol[$id])) {
            continue;
        }
        if ($elegida === null
            || $arbol[$id]['nivel'] > $arbol[$elegida]['nivel']
            || ($arbol[$id]['nivel'] === $arbol[$elegida]['nivel'] && $arbol[$id]['orden'] < $arbol[$elegida]['orden'])) {
            $elegida = $id;
        }
    }
    return $elegida;
}

function agruparProductosConteo($productos, $arbol)
{
    // @ Objetivo
    // Los productos de la hoja, en grupos por familia: cada producto una vez, en su familia más concreta; los
    // grupos en el orden del árbol, los productos por nombre, y los que no tienen familia al final.
    // @ Parametros
    // $productos -> array de filas con idArticulo, articulo_name y familias (sus idFamilia).
    // @ Devolvemos
    // array de grupos: familia (su ruta, «Verdura › Hoja», o «Sin familia») y productos.
    $porFamilia = array();
    $sinFamilia = array();
    foreach ($productos as $producto) {
        $id = familiaDeConteo($producto['familias'], $arbol);
        if ($id === null) {
            $sinFamilia[] = $producto;
        } else {
            $porFamilia[$id][] = $producto;
        }
    }
    $porNombre = function ($a, $b) {
        return strcmp(mb_strtolower($a['articulo_name']), mb_strtolower($b['articulo_name']));
    };
    uksort($porFamilia, function ($a, $b) use ($arbol) {
        return $arbol[$a]['orden'] - $arbol[$b]['orden'];
    });
    $grupos = array();
    foreach ($porFamilia as $id => $lista) {
        usort($lista, $porNombre);
        $grupos[] = array('familia' => $arbol[$id]['ruta'], 'productos' => $lista);
    }
    if (count($sinFamilia) > 0) {
        usort($sinFamilia, $porNombre);
        $grupos[] = array('familia' => 'Sin familia', 'productos' => $sinFamilia);
    }
    return $grupos;
}

function cantidadConteoImpresa($valor, $tipo)
{
    // @ Objetivo
    // El stock con los decimales de su tipo: ninguno por unidades, tres al peso.
    return number_format((float) $valor, $tipo === 'peso' ? 3 : 0, ',', '');
}

function htmlHojaConteoImpresa($grupos, $conStock, $cabecera)
{
    // @ Objetivo
    // El HTML de la hoja impresa. Arriba, el protocolo para contar, que es lo primero que lee quien cuenta; luego
    // la cabecera, con la fecha y la hora de inicio ya puestas y sitio para corregirlas; una línea por producto, en
    // grupos por familia; y la firma. Nada se destaca: lo destacado se toma por algo que no hay que rellenar.
    // «Para contar» ($conStock false) no lleva el stock.
    // @ Parametros
    // $grupos   -> los de agruparProductosConteo, con referencia, stock y tipo en cada producto.
    // $cabecera -> titulo y total; fecha y horaInicio, si se saben; numero, tipo y motivo si sale de una hoja.
    $modelo = $conStock ? 'Con el stock' : 'Para contar';
    $html = '<table border="1" cellpadding="5" cellspacing="0" width="100%"><tr><td>'
        . '<font size="10"><b>Cómo contar</b></font><br/><font size="9">'
        . '1. Escribe tu nombre en «Contado por».<br/>'
        . '2. Comprueba la fecha y la hora de inicio. Si están bien, pon NA en «Corregida»; si no, escribe en «Corregida» la fecha y la hora reales.<br/>'
        . '3. Cuenta los productos en el orden de la hoja, uno a uno, sin mirar la pantalla.<br/>'
        . '4. En «Cuenta», apunta lo que vas sumando (3 + 4 + 2). En «Total», cuántos hay al final.<br/>'
        . '5. Si no hay ninguno, pon 0 en «Total». Si no puedes contar un producto (por ejemplo, uno de peso) o no te da tiempo, pon NA. No dejes nada en blanco.<br/>'
        . '6. Si te equivocas, tacha con una sola raya, que se pueda leer, escribe al lado el número bueno y pon tus iniciales.<br/>'
        . '7. Al terminar, apunta la hora de fin y firma.<br/>'
        . '8. Entrega la hoja al encargado.'
        . '</font></td></tr></table><br/>';

    $html .= '<table border="0" cellpadding="2" cellspacing="0" width="100%"><tr>'
        . '<td width="70%"><font size="13"><b>' . htmlspecialchars($cabecera['titulo']) . '</b></font></td>'
        . '<td width="30%" align="right"><font size="10"><b>' . $modelo . '</b></font></td></tr><tr><td colspan="2"><font size="9">';
    if (isset($cabecera['numero'])) {
        $html .= 'Tipo: ' . htmlspecialchars((string) $cabecera['tipo']) . ' &nbsp;·&nbsp; Motivo: ' . htmlspecialchars((string) $cabecera['motivo']) . ' &nbsp;·&nbsp; ';
    }
    $html .= (int) $cabecera['total'] . ' productos</font></td></tr></table><br/>';

    // La fecha y la hora de inicio, ya puestas, con su hueco para corregirlas; la hora de fin, para rellenar.
    $fecha = isset($cabecera['fecha']) ? htmlspecialchars($cabecera['fecha']) : '__/__/____';
    $horaInicio = isset($cabecera['horaInicio']) ? htmlspecialchars($cabecera['horaInicio']) : '__:__';
    $html .= '<table border="1" cellpadding="6" cellspacing="0" width="100%"><tr>'
        . '<td width="28%"><font size="9">Contado por:</font></td>'
        . '<td width="26%"><font size="9">Fecha: <b>' . $fecha . '</b><br/>Corregida: ________</font></td>'
        . '<td width="26%"><font size="9">Hora de inicio: <b>' . $horaInicio . '</b><br/>Corregida: &nbsp;__:__</font></td>'
        . '<td width="20%"><font size="9">Hora de fin: &nbsp;__:__</font></td>'
        . '</tr></table><br/>';

    // Las columnas, con la misma anchura en el encabezado y en cada fila. La referencia, solo si algún producto la
    // tiene; sin ella, y sin el stock, el producto se queda con su anchura.
    $conReferencia = false;
    foreach ($grupos as $grupo) {
        foreach ($grupo['productos'] as $producto) {
            if (trim((string) $producto['referencia']) !== '') {
                $conReferencia = true;
            }
        }
    }
    $anchos = array('numero' => 5, 'id' => 8, 'referencia' => $conReferencia ? 12 : 0, 'stock' => $conStock ? 10 : 0, 'cuenta' => 16, 'total' => 10);
    $anchos['producto'] = 100 - array_sum($anchos);

    // Filas de unos 7,5 mm: sitio para escribir a mano, y unas 23 en la primera página y 33 en las demás.
    $html .= '<table border="1" cellpadding="4" cellspacing="0" width="100%"><thead><tr bgcolor="#000000">'
        . '<th width="' . $anchos['numero'] . '%" align="center"><font color="#ffffff" size="8"><b>Nº</b></font></th>'
        . '<th width="' . $anchos['id'] . '%" align="center"><font color="#ffffff" size="8"><b>ID</b></font></th>';
    if ($conReferencia) {
        $html .= '<th width="' . $anchos['referencia'] . '%"><font color="#ffffff" size="8"><b>Referencia</b></font></th>';
    }
    $html .= '<th width="' . $anchos['producto'] . '%"><font color="#ffffff" size="8"><b>Producto</b></font></th>';
    if ($conStock) {
        $html .= '<th width="' . $anchos['stock'] . '%" align="center"><font color="#ffffff" size="8"><b>Stock</b></font></th>';
    }
    // La cuenta en sucio y el total: el total es lo que se pasa al programa.
    $html .= '<th width="' . $anchos['cuenta'] . '%" align="center"><font color="#ffffff" size="8"><b>Cuenta</b></font></th>'
        . '<th width="' . $anchos['total'] . '%" align="center"><font color="#ffffff" size="8"><b>Total</b></font></th>'
        . '</tr></thead><tbody>';
    $columnas = 5 + ($conReferencia ? 1 : 0) + ($conStock ? 1 : 0);
    $numero = 0;
    foreach ($grupos as $grupo) {
        $html .= '<tr nobr="true"><td colspan="' . $columnas . '" width="100%"><font size="10"><b>'
            . htmlspecialchars($grupo['familia']) . '</b></font></td></tr>';
        foreach ($grupo['productos'] as $producto) {
            $numero++;
            $html .= '<tr nobr="true" bgcolor="#ffffff">'
                . '<td width="' . $anchos['numero'] . '%" style="text-align:center;"><font size="9">' . $numero . '</font></td>'
                . '<td width="' . $anchos['id'] . '%" style="text-align:center;"><font size="9">' . (int) $producto['idArticulo'] . '</font></td>';
            if ($conReferencia) {
                $referencia = trim((string) $producto['referencia']);
                $html .= '<td width="' . $anchos['referencia'] . '%"><font size="9">' . ($referencia === '' ? '—' : htmlspecialchars($referencia)) . '</font></td>';
            }
            $html .= '<td width="' . $anchos['producto'] . '%"><font size="10">' . htmlspecialchars((string) $producto['articulo_name']) . '</font></td>';
            if ($conStock) {
                $html .= '<td width="' . $anchos['stock'] . '%" style="text-align:center;"><font size="10">' . cantidadConteoImpresa($producto['stock'], $producto['tipo']) . '</font></td>';
            }
            $html .= '<td width="' . $anchos['cuenta'] . '%"></td>'
                . '<td width="' . $anchos['total'] . '%"></td>'
                . '</tr>';
        }
    }
    $html .= '</tbody></table><br/><br/>';

    $html .= '<table border="0" cellpadding="4" cellspacing="0" width="100%"><tr>'
        . '<td width="60%"></td><td width="40%" style="border-top:1px solid #000000;"><font size="9">Firma de quien contó</font></td>'
        . '</tr></table>';
    return $html;
}
