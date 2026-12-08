/**
 * PosstockExport.js — Exportar CSV e imprimir PDF
 *
 * Responsabilidades:
 *   - exportarPOSStockCSV: form POST directo para descarga
 *   - imprimirPOSStockPDF: AJAX → abrir ventana con PDF generado
 *   - _posstockGetArticulosFiltrados: devuelve IDs de filas visibles con filtro badge activo
 */

import { _posstockMostrarError, _posstockGetCasosIncluir } from "./PosstockLoader.js";

function _posstockGetArticulosFiltrados() {
    var states = window._posstockBadgeStates || {};
    var hayFiltro = Object.keys(states).some(function (b) {
        return states[b] !== 0;
    });
    if (!hayFiltro) return "";

    var filas = window._posstockFilasVisibles;
    if (!filas || !filas.length) return "";

    var ids = filas
        .map(function (tr) {
            return tr.getAttribute("data-idarticulo") || "";
        })
        .filter(Boolean);
    return ids.join(",");
}

function exportarPOSStockCSV() {
    var periodo = window.posstockPeriodoActivo;
    if (!periodo) return;

    var params = {
        pulsado: "exportarPOSStockCSV",
        fecha_inicio_movimientos: periodo.fecha_inicio_movimientos,
        fecha_fin_movimientos: periodo.fecha_fin_movimientos,
        fecha_inicio_stock: periodo.fecha_inicio_stock,
        fecha_fin_stock: periodo.fecha_fin_stock,
        casos_incluir: _posstockGetCasosIncluir(
            window.posstockTipoIncidenciaActivo || "",
            true,
        ),
        tipo_periodo: window.posstockTipoActivo || "",
        min_ventas_c5: (periodo && periodo.min_ventas_c5) || 3,
        familias_incluir: (window.posstockFamiliasIncluir || [])
            .map(function (f) {
                return f.id;
            })
            .join(","),
        familias_excluir: (window.posstockFamiliasExcluir || [])
            .map(function (f) {
                return f.id;
            })
            .join(","),
        proveedores_incluir: (window.posstockProveedoresIncluir || [])
            .map(function (p) {
                return p.id;
            })
            .join(","),
        proveedor_todos_productos: window.posstockProveedorTodosProductos
            ? "1"
            : "0",
        articulos_filtrados: _posstockGetArticulosFiltrados(),
    };

    // Los grupos de columnas marcados en el desplegable del botón; sin casillas, el CSV entero
    var casillas = document.querySelectorAll(".posstockColumnaCsv");
    if (casillas.length) {
        var grupos = [];
        casillas.forEach(function (casilla) {
            if (casilla.checked) grupos.push(casilla.value);
        });
        params.columnas_csv = grupos.join(",");
        console.log("POSStock CSV, grupos de columnas: " + params.columnas_csv);
    }

    var form = document.createElement("form");
    form.method = "POST";
    form.action = "tareas.php";
    Object.keys(params).forEach(function (key) {
        var input = document.createElement("input");
        input.type = "hidden";
        input.name = key;
        input.value = params[key];
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}

function imprimirPOSStockPDF() {
    var periodo = window.posstockPeriodoActivo;
    if (!periodo) return;

    var btn = document.getElementById("posstockBtnImprimir");
    if (btn) {
        btn.disabled = true;
        btn.textContent = "Generando PDF…";
    }

    $.ajax({
        data: {
            pulsado: "imprimirPOSStockPDF",
            fecha_inicio_movimientos: periodo.fecha_inicio_movimientos,
            fecha_fin_movimientos: periodo.fecha_fin_movimientos,
            fecha_inicio_stock: periodo.fecha_inicio_stock,
            fecha_fin_stock: periodo.fecha_fin_stock,
            casos_incluir: _posstockGetCasosIncluir(
                window.posstockTipoIncidenciaActivo || "",
                true,
            ),
            tipo_periodo: window.posstockTipoActivo || "",
            min_ventas_c5: (periodo && periodo.min_ventas_c5) || 3,
            familias_incluir: (window.posstockFamiliasIncluir || [])
                .map(function (f) {
                    return f.id;
                })
                .join(","),
            familias_excluir: (window.posstockFamiliasExcluir || [])
                .map(function (f) {
                    return f.id;
                })
                .join(","),
            proveedores_incluir: (window.posstockProveedoresIncluir || [])
                .map(function (p) {
                    return p.id;
                })
                .join(","),
            proveedor_todos_productos: window.posstockProveedorTodosProductos
                ? "1"
                : "0",
            articulos_filtrados: _posstockGetArticulosFiltrados(),
        },
        url: "tareas.php",
        type: "post",
        success: function (response) {
            var resultado = JSON.parse(response);
            if (resultado.error) {
                _posstockMostrarError(
                    "Error al generar PDF: " + resultado.error,
                );
            } else {
                window.open(resultado.url, "_blank");
            }
        },
        error: function () {
            _posstockMostrarError("Error de comunicación al generar el PDF.");
        },
        complete: function () {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML =
                    '<i class="glyphicon glyphicon-print"></i> Imprimir PDF';
            }
        },
    });
}

// ── Crear una hoja de conteo desde POSStock ───────────────────────────────────
//
// Con los productos visibles del informe —cada uno una vez— crea una hoja de conteo en creación, de tipo
// «POSStock», con los avisos de cada producto como su porqué, y la abre para editar. Se imprime desde ella.

function crearHojaConteoPosstock() {
    var filas = window._posstockFilasVisibles;
    if (!filas || !filas.length) {
        _posstockMostrarError("No hay artículos visibles para crear la hoja de conteo.");
        return;
    }

    // Cada producto una vez, con todos sus avisos.
    var ids = [];
    var porQue = {};
    filas.forEach(function (tr) {
        var id = tr.getAttribute("data-idarticulo") || "";
        var aviso = tr.getAttribute("data-tipo") || "";
        if (!id) {
            return;
        }
        if (ids.indexOf(id) === -1) {
            ids.push(id);
            porQue[id] = [];
        }
        if (aviso && porQue[id].indexOf(aviso) === -1) {
            porQue[id].push(aviso);
        }
    });
    Object.keys(porQue).forEach(function (id) { porQue[id] = porQue[id].join(" · "); });
    console.log("POSStock: crear hoja de conteo con " + ids.length + " productos");

    var btn = document.getElementById("posstockBtnConteo");
    if (btn) { btn.disabled = true; btn.textContent = "Creando…"; }

    $.ajax({
        url:  "../mod_producto/tareas.php",
        type: "POST",
        data: {
            pulsado:       "crearHojaConteoDesdeInforme",
            tipo:          "POSStock",
            ids_articulos: ids.join(","),
            por_que:       JSON.stringify(porQue),
        },
        success: function (response) {
            var resultado = JSON.parse(response);
            if (resultado.ok) {
                window.open("../mod_producto/hojaConteo.php?id=" + resultado.id + "&accion=editar", "_blank");
            } else {
                // El rechazo llega compuesto con su formato
                _posstockAvisar("Crear hoja de conteo", resultado.error || _posstockParrafo("No se pudo crear la hoja de conteo."));
            }
        },
        error: function () {
            _posstockAvisar("Crear hoja de conteo", _posstockParrafo("Error de comunicación al crear la hoja de conteo."));
        },
        complete: function () {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="glyphicon glyphicon-list-alt"></i> Crear hoja de conteo';
            }
        },
    });
}

// ── Hacer el pedido desde el punto de pedido ─────────────────────────────────
//
// Con un solo proveedor en el filtro, lleva las filas marcadas del punto de pedido a su pedido en compras.
// Nada se envía sin estar marcado en la lista:
//  1. Pregunta a compras por el pedido abierto del proveedor: sus productos se marcan y se bloquean —se quitan en
//     compras—; la primera vez se avisa y se espera.
//  2. Sin nada marcado, pregunta por las críticas y altas: si se acepta, las marca y espera a que se revisen.
//  3. Con filas marcadas, si falta alguna crítica del proveedor principal, una ventana la nombra y deja marcarla,
//     enviar sin ella o volver; si no falta ninguna, envía. Compras añade solo lo que el pedido no tiene.

function _posstockCasillasPedido() {
    return Array.from(document.querySelectorAll("#posstockTablaWrap .posstockPedir"));
}

function _posstockDelProveedorPrincipal(casilla, severidades) {
    return severidades.indexOf(casilla.getAttribute("data-severidad")) !== -1 && casilla.getAttribute("data-principal") === "1";
}

function _posstockParrafo(texto) {
    return "<p>" + $("<span>").text(texto).html() + "</p>";
}

function _posstockAvisar(titulo, html) {
    // Los avisos de crear la hoja y de hacer el pedido, en una ventana: la tabla y sus marcas se quedan
    abrirModal(titulo, html);
}

function hacerPedidoPosstock() {
    var proveedores = window.posstockProveedoresIncluir || [];
    if (proveedores.length !== 1) {
        _posstockAvisar("Hacer pedido", _posstockParrafo("Para hacer el pedido, elige un solo proveedor en el filtro de proveedores."));
        return;
    }
    var proveedor = proveedores[0];
    console.log("POSStock: hacer pedido del proveedor " + proveedor.id + ", busco su pedido abierto");
    $.ajax({
        url:  "../mod_compras/tareas.php",
        type: "POST",
        data: { pulsado: "pedidoAbiertoProveedor", idProveedor: proveedor.id },
        success: function (response) {
            var resultado = JSON.parse(response);
            if (resultado.error) {
                // El rechazo llega compuesto con su formato
                _posstockAvisar("Hacer pedido", resultado.error);
                return;
            }
            // Lo que ya va en el pedido, marcado y bloqueado: no se quita desde aquí
            var enPedido = resultado.abierto ? (resultado.idsArticulos || []).map(String) : [];
            _posstockCasillasPedido().forEach(function (casilla) {
                if (enPedido.indexOf(casilla.getAttribute("data-idarticulo")) !== -1) {
                    casilla.checked = true;
                    casilla.disabled = true;
                    casilla.title = "Ya en el pedido: se quita en compras";
                }
            });
            var visto = proveedor.id + ":" + resultado.numero;
            if (resultado.abierto && window._posstockPedidoComprobado !== visto) {
                window._posstockPedidoComprobado = visto;
                console.log("POSStock: pedido abierto nº " + resultado.numero + " con " + enPedido.length + " productos");
                _posstockAvisar("Hacer pedido", _posstockParrafo("El pedido nº " + resultado.numero + " de este proveedor ya lleva los productos marcados en gris: "
                    + "se quitan en compras. Marca los que faltan y pulsa otra vez «Hacer pedido»."));
                return;
            }
            _posstockSeguirPedido(proveedor);
        },
        error: function () {
            _posstockAvisar("Hacer pedido", _posstockParrafo("Error de comunicación al buscar el pedido del proveedor."));
        },
    });
}

function _posstockSeguirPedido(proveedor) {
    var libres = _posstockCasillasPedido().filter(function (casilla) { return !casilla.disabled; });
    var marcadas = libres.filter(function (casilla) { return casilla.checked; });
    if (marcadas.length === 0) {
        // Sin nada marcado: las críticas y altas se marcan para revisarlas; no se envía nada
        var aMarcar = libres.filter(function (casilla) { return _posstockDelProveedorPrincipal(casilla, ["CRITICA", "ALTA"]); });
        if (aMarcar.length === 0) {
            _posstockAvisar("Hacer pedido", _posstockParrafo("No hay críticas ni altas de este proveedor por marcar."));
            return;
        }
        window._posstockCriticasYAltas = aMarcar;
        _posstockAvisar("Hacer pedido", _posstockParrafo("¿Quieres añadir todas las críticas y altas?")
            + '<p><button type="button" class="btn btn-primary" onclick="posstockMarcarCriticasYAltas()">Marcar las críticas y altas</button> '
            + '<button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button></p>');
        return;
    }
    var faltan = libres.filter(function (casilla) {
        return !casilla.checked && _posstockDelProveedorPrincipal(casilla, ["CRITICA"]);
    });
    if (faltan.length > 0) {
        _posstockAvisarCriticasSinMarcar(proveedor, faltan);
        return;
    }
    _posstockEnviarPedido(proveedor.id);
}

function _posstockAvisarCriticasSinMarcar(proveedor, faltan) {
    // Una ventana con botones que dicen lo que hacen: marcarlas, enviar sin ellas o volver
    window._posstockCriticasSinMarcar = { proveedor: proveedor, casillas: faltan };
    var nombres = faltan.map(function (casilla) { return $("<span>").text(casilla.getAttribute("data-nombre") || casilla.getAttribute("data-idarticulo")).html(); });
    console.log("POSStock: faltan " + faltan.length + " críticas sin marcar");
    abrirModal("Faltan productos críticos en el pedido",
        "<p>Estos " + faltan.length + " productos críticos de <strong>" + $("<span>").text(proveedor.nombre || "").html()
        + "</strong> no están marcados ni en el pedido:</p><p>" + nombres.join(" · ") + "</p>"
        + '<p><button type="button" class="btn btn-primary" onclick="posstockMarcarCriticasSinMarcar()">Marcarlos y revisar</button> '
        + '<button type="button" class="btn btn-default" onclick="posstockEnviarSinCriticas()">Enviar sin ellos</button> '
        + '<button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button></p>');
}

function posstockMarcarCriticasYAltas() {
    // El aviso cambia el texto de la ventana abierta: cerrarla y abrirla otra vez durante su animación deja la
    // pantalla en negro
    var aMarcar = window._posstockCriticasYAltas;
    if (!aMarcar) {
        cerrarPopUp();
        return;
    }
    aMarcar.forEach(function (casilla) { casilla.checked = true; });
    window._posstockCriticasYAltas = undefined;
    console.log("POSStock: marcadas " + aMarcar.length + " críticas y altas para revisar");
    _posstockAvisar("Hacer pedido", _posstockParrafo("Marcadas las críticas y altas. Revisa la lista y pulsa otra vez «Hacer pedido»."));
}

function posstockMarcarCriticasSinMarcar() {
    var pendiente = window._posstockCriticasSinMarcar;
    cerrarPopUp();
    if (!pendiente) {
        return;
    }
    pendiente.casillas.forEach(function (casilla) { casilla.checked = true; });
    window._posstockCriticasSinMarcar = undefined;
    console.log("POSStock: marcadas las críticas que faltaban; se revisa y se pulsa otra vez");
}

function posstockEnviarSinCriticas() {
    // La misma ventana dice que se está pasando al pedido, sin sus botones, hasta que llega el resultado: cerrarla
    // y abrirla otra vez con una respuesta rápida deja la pantalla en negro
    var pendiente = window._posstockCriticasSinMarcar;
    if (!pendiente) {
        cerrarPopUp();
        return;
    }
    window._posstockCriticasSinMarcar = undefined;
    _posstockAvisar("Hacer pedido", _posstockParrafo("Pasando los productos al pedido…"));
    _posstockEnviarPedido(pendiente.proveedor.id);
}

function posstockAbrirPedido() {
    var url = window._posstockUrlPedido;
    cerrarPopUp();
    if (!url) {
        return;
    }
    window._posstockUrlPedido = undefined;
    window.open(url, "_blank");
}

function _posstockEnviarPedido(idProveedor) {
    var lineas = _posstockCasillasPedido().filter(function (casilla) {
        return casilla.checked && !casilla.disabled;
    }).map(function (casilla) {
        return {
            idArticulo: parseInt(casilla.getAttribute("data-idarticulo"), 10),
            unidades:   parseFloat(casilla.getAttribute("data-cantidad")) || 0,
        };
    });
    console.log("POSStock: envío " + lineas.length + " productos al pedido del proveedor " + idProveedor);
    $.ajax({
        url:  "../mod_compras/tareas.php",
        type: "POST",
        data: { pulsado: "pedidoDesdePosstock", idProveedor: idProveedor, lineas: JSON.stringify(lineas) },
        success: function (response) {
            var resultado = JSON.parse(response);
            if (resultado.error) {
                // El rechazo llega compuesto con su formato
                _posstockAvisar("Hacer pedido", resultado.error);
                return;
            }
            window._posstockPedidoComprobado = undefined;
            var aviso = _posstockParrafo("Añadidos al pedido: " + ((resultado.anadidos || []).join(", ") || "ninguno") + ".");
            if ((resultado.yaEstaban || []).length) {
                aviso += _posstockParrafo("Ya estaban, sin cambiar: " + resultado.yaEstaban.join(", ") + ".");
            }
            if ((resultado.bajas || []).length) {
                aviso += _posstockParrafo("De baja, añadidos tachados: " + resultado.bajas.join(", ") + ".");
            }
            aviso += _posstockParrafo("Si tenías el pedido abierto en otra pestaña, ciérrala sin tocarlo: se abre de nuevo con lo añadido.");
            // El pedido se abre al pulsar: abierto con la respuesta, la pestaña sale a la vez que el resumen y no deja leerlo
            window._posstockUrlPedido = "../mod_compras/" + resultado.url;
            aviso += '<p><button type="button" class="btn btn-primary" onclick="posstockAbrirPedido()">Abrir el pedido</button></p>';
            _posstockAvisar("Pedido hecho", aviso);
        },
        error: function () {
            _posstockAvisar("Hacer pedido", _posstockParrafo("Error de comunicación al hacer el pedido."));
        },
    });
}

window.exportarPOSStockCSV              = exportarPOSStockCSV;
window.imprimirPOSStockPDF              = imprimirPOSStockPDF;
window.crearHojaConteoPosstock          = crearHojaConteoPosstock;
window.hacerPedidoPosstock              = hacerPedidoPosstock;
window.posstockMarcarCriticasYAltas     = posstockMarcarCriticasYAltas;
window.posstockMarcarCriticasSinMarcar  = posstockMarcarCriticasSinMarcar;
window.posstockEnviarSinCriticas        = posstockEnviarSinCriticas;
window.posstockAbrirPedido              = posstockAbrirPedido;

export {
    _posstockGetArticulosFiltrados,
    exportarPOSStockCSV,
    imprimirPOSStockPDF,
    crearHojaConteoPosstock,
    hacerPedidoPosstock,
    posstockMarcarCriticasYAltas,
    posstockMarcarCriticasSinMarcar,
    posstockEnviarSinCriticas,
    posstockAbrirPedido,
};
