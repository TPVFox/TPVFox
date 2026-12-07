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
            if (!resultado.ok) {
                alert(resultado.motivo || "No se pudo crear la hoja de conteo.");
                return;
            }
            window.open("../mod_producto/hojaConteo.php?id=" + resultado.id + "&accion=editar", "_blank");
        },
        error: function () {
            alert("Error de comunicación al crear la hoja de conteo.");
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
// Con un solo proveedor en el filtro, lleva las filas del punto de pedido a su pedido en compras
// (TQT/CC-2026-014). Primero pregunta a compras por el pedido abierto del proveedor: si lo hay y no se ha
// visto, marca sus productos en las casillas y espera a que se termine de marcar. Después envía lo marcado
// —o, sin nada marcado y si se acepta, las críticas y altas de las que el proveedor es el principal— y abre
// el pedido. Compras añade solo lo que el pedido no tiene; POSStock nunca lo guarda.

function _posstockCasillasPedido() {
    return Array.from(document.querySelectorAll("#posstockTablaWrap .posstockPedir"));
}

function _posstockLineaPedido(casilla) {
    return {
        idArticulo: parseInt(casilla.getAttribute("data-idarticulo"), 10),
        unidades:   parseFloat(casilla.getAttribute("data-cantidad")) || 0,
    };
}

function _posstockCriticasYAltas() {
    return _posstockCasillasPedido().filter(function (casilla) {
        var severidad = casilla.getAttribute("data-severidad");
        return (severidad === "CRITICA" || severidad === "ALTA") && casilla.getAttribute("data-principal") === "1";
    });
}

function _posstockTextoDeAviso(aviso) {
    return $("<div>").html(String(aviso)).text().trim();
}

function hacerPedidoPosstock() {
    var proveedores = window.posstockProveedoresIncluir || [];
    if (proveedores.length !== 1) {
        alert("Para hacer el pedido, elige un solo proveedor en el filtro de proveedores.");
        return;
    }
    var idProveedor = proveedores[0].id;
    console.log("POSStock: hacer pedido del proveedor " + idProveedor + ", busco su pedido abierto");
    $.ajax({
        url:  "../mod_compras/tareas.php",
        type: "POST",
        data: { pulsado: "pedidoAbiertoProveedor", idProveedor: idProveedor },
        success: function (response) {
            var resultado = JSON.parse(response);
            if (resultado.error) {
                alert(_posstockTextoDeAviso(resultado.error));
                return;
            }
            var visto = idProveedor + ":" + resultado.numero;
            if (resultado.abierto && window._posstockPedidoComprobado !== visto) {
                // Sus productos, marcados: se termina de marcar y se pulsa otra vez
                var enPedido = (resultado.idsArticulos || []).map(String);
                _posstockCasillasPedido().forEach(function (casilla) {
                    if (enPedido.indexOf(casilla.getAttribute("data-idarticulo")) !== -1) {
                        casilla.checked = true;
                    }
                });
                window._posstockPedidoComprobado = visto;
                console.log("POSStock: pedido abierto nº " + resultado.numero + " con " + enPedido.length + " productos");
                alert("El pedido nº " + resultado.numero + " de este proveedor ya lleva los productos marcados. "
                    + "Marca los que faltan y pulsa otra vez «Hacer pedido».");
                return;
            }
            _posstockEnviarPedido(idProveedor);
        },
        error: function () {
            alert("Error de comunicación al buscar el pedido del proveedor.");
        },
    });
}

function _posstockEnviarPedido(idProveedor) {
    var marcadas = _posstockCasillasPedido().filter(function (casilla) { return casilla.checked; });
    var casillas;
    if (marcadas.length === 0) {
        if (!confirm("¿Quieres añadir todas las críticas y altas?")) {
            return;
        }
        casillas = _posstockCriticasYAltas();
    } else {
        casillas = marcadas;
        if (confirm("¿Añadir también las críticas y altas de las que este proveedor es el principal?")) {
            _posstockCriticasYAltas().forEach(function (casilla) {
                if (casillas.indexOf(casilla) === -1) {
                    casillas.push(casilla);
                }
            });
        }
    }
    if (casillas.length === 0) {
        alert("No hay productos para el pedido.");
        return;
    }
    var lineas = casillas.map(_posstockLineaPedido);
    console.log("POSStock: envío " + lineas.length + " productos al pedido del proveedor " + idProveedor);
    $.ajax({
        url:  "../mod_compras/tareas.php",
        type: "POST",
        data: { pulsado: "pedidoDesdePosstock", idProveedor: idProveedor, lineas: JSON.stringify(lineas) },
        success: function (response) {
            var resultado = JSON.parse(response);
            if (resultado.error) {
                alert(_posstockTextoDeAviso(resultado.error));
                return;
            }
            window._posstockPedidoComprobado = undefined;
            var aviso = "Añadidos al pedido: " + ((resultado.anadidos || []).join(", ") || "ninguno") + ".";
            if ((resultado.yaEstaban || []).length) {
                aviso += "\nYa estaban, sin cambiar: " + resultado.yaEstaban.join(", ") + ".";
            }
            if ((resultado.bajas || []).length) {
                aviso += "\nDe baja, añadidos tachados: " + resultado.bajas.join(", ") + ".";
            }
            aviso += "\nSi tenías el pedido abierto en otra pestaña, ciérrala sin tocarlo: se abre de nuevo con lo añadido.";
            alert(aviso);
            window.open("../mod_compras/" + resultado.url, "_blank");
        },
        error: function () {
            alert("Error de comunicación al hacer el pedido.");
        },
    });
}

window.exportarPOSStockCSV              = exportarPOSStockCSV;
window.imprimirPOSStockPDF              = imprimirPOSStockPDF;
window.crearHojaConteoPosstock          = crearHojaConteoPosstock;
window.hacerPedidoPosstock              = hacerPedidoPosstock;

export {
    _posstockGetArticulosFiltrados,
    exportarPOSStockCSV,
    imprimirPOSStockPDF,
    crearHojaConteoPosstock,
    hacerPedidoPosstock,
};
