function catchEvents() {
  $(".ordenar")
    .off("click")
    .on("click", function (event) {
      event.stopPropagation();
      event.preventDefault();

      let urlString = window.location.href; // url actual
      let url = new URL(urlString); // objeto URL con la url actual
      let parametrosURL = url.searchParams; //parametros GET del objeto url

      let campoorden = $(this).data("campo"); // variable array data, elemento campo
      let ordenascendente = true; //$(this).data('sentido');  // variable array data, elemento campo
      let campourl = parametrosURL.get("campoorden");
      let sentidourl = parametrosURL.get("sentidoorden") == "ASC";

      if (campourl && campourl == campoorden) {
        ordenascendente = !sentidourl;
      }

      parametrosURL.set("campoorden", campoorden); // cambiar el valor del parametro de la url campoorden
      // si no existe se asigna y si existe se modifica
      parametrosURL.set("sentidoorden", ordenascendente ? "ASC" : "DESC");

      url.search = parametrosURL.toString(); // actualizar los parametros de la URL

      window.location.href = url.toString(); // cambiar de URL
    });
}

function metodoClick(pulsado) {
  console.log("Inicimos switch de control pulsar");
  switch (pulsado) {
    case "VerProveedor":
      console.log("Entro en proveedor ver");
      // Cargamos variable global ar checkID = [];
      VerIdSeleccionado();
      if (checkID.length > 1 || checkID.length === 0) {
        alert(
          "Que items tienes seleccionados? \n Solo puedes tener uno seleccionado"
        );
        return;
      }
      window.location.href = "./proveedor.php?id=" + checkID[0] + "&accion=ver";
      break;

    case "AgregarProveedor":
      console.log("entro en agregar proveedor");
      window.location.href = "./proveedor.php";
      break;

    case "ListadoProductos":
      console.log("Entro en Listado de productos de un proveedor");
      // Cargamos variable global ar checkID = [];
      VerIdSeleccionado();
      if (checkID.length > 1 || checkID.length === 0) {
        alert(
          "Que items tienes seleccionados? \n Solo puedes tener uno seleccionado"
        );
        return;
      }
      window.location.href =
        "./OtrasVistas/ListadoProductosDeProveedor.php?id=" + checkID[0];
      break;
    case "ResumenAlbaranes":
      console.log("Entro en ResumenAlbaranes");
      // Cargamos variable global ar checkID = [];
      VerIdSeleccionado();
      if (checkID.length > 1 || checkID.length === 0) {
        alert(
          "Que items tienes seleccionados? \n Solo puedes tener uno seleccionado"
        );
        return;
      }
      abrirResumen(checkID[0]);
      break;
  }
}

function abrirResumen(idProveedor, tipoDoc = "") {
  var parametros = "";
  if (tipoDoc != "") {
    parametros = "&tipoDoc=" + tipoDoc;
  }
  window.location.href =
    "./OtrasVistas/resumenAlbaranes.php?id=" + idProveedor + parametros;
}

function buscarProveedor(dedonde, idcaja, valor = "", popup = "") {
  // @ Objetivo
  // Buscar otro proveedor desde el resumen de albaranes, en la ventana de las compras, y abrir el del elegido.
  // @ Parametros
  //      dedonde -> De dónde venimos
  //      idcaja  -> La caja desde la que se busca
  //      valor   -> Lo que se busca o, si viene de la ventana, el número del elegido
  //      popup   -> "popup" si se ha elegido en la ventana
  if (popup === "popup") {
    // Elegido en la ventana: su resumen, con las fechas de la pantalla
    window.location.href =
      "resumenAlbaranes.php?id=" + valor +
      "&fechaIni=" + $("#fechaInicial").val() +
      "&fechaFin=" + $("#fechaFinal").val();
  } else {
    $.ajax({
      data: { pulsado: "buscarProveedor", busqueda: valor, dedonde: dedonde, idcaja: idcaja },
      url: "../../mod_compras/tareas.php",
      type: "post",
      success: function (response) {
        var resultado = $.parseJSON(response);
        abrirModal("Listado Proveedores", resultado.html["html"]);
        if (idcaja !== "cajaBusquedaproveedor") {
          focusAlLanzarModal("cajaBusquedaproveedor");
        } else if (resultado.Nitems > 0) {
          // Se ha buscado en la ventana: al primero de los encontrados
          $("#N_0").focus();
        }
      },
    });
  }
}

function controladorAcciones(caja, accion, tecla) {
  // @ Objetivo
  // Las acciones de las teclas de la ventana de proveedores (parametrosResumen.xml).
  if (accion === "buscarProveedor") {
    buscarProveedor("resumen", caja.id_input, caja.darValor());
  }
}

function imprimirResumen(dedonde, id, fechaInicial, fechaFinal) {
  var parametros = {
    pulsado: "imprimirResumenAlbaran",
    idProveedor: id,
    fechaInicial: fechaInicial,
    fechaFinal: fechaFinal,
  };
  $.ajax({
    data: parametros,
    url: "./../tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      console.log(resultado);
      window.open(resultado);
    },
  });
}
function filtroEstado(input, id) {
  // @ Objetivo
  // Ocultar o mostrar Row con estado tal.
  if (input.value == "1") {
    // Ocultamos
    $(input).val("0");
    var x = document.getElementsByClassName("Row_" + id);

    for (var i = 0; i < x.length; i++) {
      x[i].style.display = "none";
    }
  } else {
    // Mostramos
    $(input).val("1");
    var x = document.getElementsByClassName("Row_" + id);
    for (var i = 0; i < x.length; i++) {
      x[i].removeAttribute("style");
    }
  }
}

function filtroFamilias(input, id) {
  if (input.value == "1") {
    // Ocultamos
    $(input).val("0");
    $(".Padre_" + id).val("0");
    $(".Padre_" + id).prop("checked", false);
    var x = document.getElementsByClassName("Familia_" + id);
    for (var i = 0; i < x.length; i++) {
      x[i].style.display = "none";
    }

    var y = document.getElementsByClassName("FamiliaPadre_" + id);

    for (var i = 0; i < y.length; i++) {
      y[i].style.display = "none";
    }
  } else {
    // Mostramos
    $(input).val("1");
    $(".Padre_" + id).val("1");

    var x = document.getElementsByClassName("Familia_" + id);
    $(".Padre_" + id).prop("checked", true);
    for (var i = 0; i < x.length; i++) {
      x[i].removeAttribute("style");
    }
    var y = document.getElementsByClassName("FamiliaPadre_" + id);
    for (var i = 0; i < y.length; i++) {
      y[i].removeAttribute("style");
    }
  }
}

function SeleccionarTodos() {
  var checkGeneral = $("#chekArticuloAll").val();
  if (checkGeneral == 0) {
    $(".table tbody input").prop("checked", true);
    $("#chekArticuloAll").val("1");
  } else {
    $(".table tbody input").prop("checked", false);
    $("#chekArticuloAll").val("0");
  }
}

function imprimirSeleccion(id) {
  // Solo se imprime lo que se ve: lo que el filtro esconde se desmarca antes
  $(".table tbody tr:hidden input").prop("checked", false);
  if ($(".table tbody input").is(":checked")) {
    var idProductos = TfObtenerCheck("chekArticulo");
    var parametros = {
      pulsado: "imprimirListadoProductos",
      productos: idProductos,
      idProveedor: id,
    };
    $.ajax({
      data: parametros,
      url: "./../tareas.php",
      type: "post",
      beforeSend: function () {
        console.log("*********  Imprimir listado de productos  **************");
      },
      success: function (response) {
        console.log("Respuesta de imprimir listado de productos ");
        var resultado = $.parseJSON(response);
        console.log(resultado);
        window.open(resultado);
      },
    });
  } else {
    alert("No has seleccionado ningún articulo");
  }
}
function eliminarRefProveedorArticulo(idArticulo, idProveedor, nombreArticulo) {
  if (!confirm('¿Eliminar la asociación de este proveedor con el artículo "' + nombreArticulo + '"?\n\nEsto no elimina el artículo, solo la referencia de coste de este proveedor.')) {
    return;
  }
  $.ajax({
    data: { pulsado: 'eliminarRefProveedorArticulo', idArticulo: idArticulo, idProveedor: idProveedor },
    url: '../tareas.php',
    type: 'post',
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        alert('Error al eliminar: ' + resultado.error);
      } else {
        $('#fila_articulo_' + idArticulo).fadeOut(400, function () { $(this).remove(); });
      }
    },
    error: function () {
      alert('Error de conexión al intentar eliminar la referencia.');
    }
  });
}

function obtenerEstadoProductoWeb(ids_productos, id_tiendaWeb) {
  // Objetivo es obtener el estado de los productos que enviemos a la web.
  // @ Parametros:
  //      ids_productos = (array) ids de la los productos de tpv.
  //      id_web = (int) con el id de la tienda web.
  var parametros = {
    pulsado: "obtenerEstadoProductoWeb",
    ids_productos: ids_productos,
    id_tiendaWeb: id_tiendaWeb,
  };
  $.ajax({
    data: parametros,
    url: "../tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "*********  Obteniendo Estado de productos de la web  ****************"
      );
    },
    success: function (response) {
      console.log("Respuesta de Obtener Estado de productos de la web");
      var resultado = $.parseJSON(response);
      resultado.forEach(function (producto) {
        // Los estado 0 son sin publicar.
        if (producto.estado === "1") {
          $("#idProducto_estadoWeb_" + producto.idArticulo).removeClass(
            "icono_web despublicado"
          );
          //~ console.log(producto.idArticulo);
        }
        if (producto.estado === "Error") {
          $("#idProducto_estadoWeb_" + producto.idArticulo)
            .removeClass("icono_web despublicado")
            .addClass("icono_web error_estadoWeb");
        }
      });
    },
  });
}

function descargarFacturasCsv(id) {
  // @ Objetivo:
  // Descargar en CSV todas las facturas del proveedor: envía a tareas.php un formulario oculto, porque
  // una descarga no puede llegar por la petición de siempre.
  // @ Parametros:
  // id -> (int) Número del proveedor.
  console.log("Descargamos en CSV las facturas del proveedor " + id);
  var form = document.createElement("form");
  form.method = "POST";
  form.action = "tareas.php";
  var orden = document.createElement("input");
  orden.type = "hidden";
  orden.name = "pulsado";
  orden.value = "exportarFacturasCsv";
  form.appendChild(orden);
  var numero = document.createElement("input");
  numero.type = "hidden";
  numero.name = "idProveedor";
  numero.value = id;
  form.appendChild(numero);
  document.body.appendChild(form);
  form.submit();
  document.body.removeChild(form);
}

function comprobarLimpiezaProveedor(idProveedor) {
  // @ Objetivo
  // Limpiar un proveedor: pedir lo que se quitaría, enseñarlo y, si se confirma, pedir la limpieza.
  $.ajax({
    data: { pulsado: "comprobarLimpiezaProveedor", idProveedor: idProveedor },
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      console.log(resultado);
      if (resultado.error) {
        alert(resultado.error);
        return;
      }
      var texto = "Se va a limpiar el proveedor " + idProveedor + ":\n\n"
        + "- Deja de ser el proveedor principal de " + resultado.principales + " productos.\n"
        + "- Se quitan sus costes y referencias, también de " + resultado.asociados + " productos de los que solo es asociado.\n"
        + "- Sus datos se vacían y queda inactivo, «Baja», «Hueco disponible».\n\n"
        + "Los productos no se borran. Esto no se puede deshacer desde el programa. ¿Seguir?";
      if (!confirm(texto)) {
        return;
      }
      limpiarProveedor(idProveedor);
    },
  });
}

function limpiarProveedor(idProveedor) {
  // @ Objetivo
  // Pedir la limpieza ya confirmada y decir lo que pasó.
  $.ajax({
    data: { pulsado: "limpiarProveedor", idProveedor: idProveedor },
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      console.log(resultado);
      if (resultado.error) {
        alert(resultado.error);
        return;
      }
      alert(resultado.mensaje);
      window.location.href = "proveedor.php?id=" + idProveedor;
    },
  });
}

function descargarProductosCsv(id) {
  // @ Objetivo:
  // Descargar en CSV todos los productos del proveedor: envía a tareas.php un formulario oculto, como la
  // descarga de las facturas.
  // @ Parametros:
  // id -> (int) Número del proveedor.
  console.log("Descargamos en CSV los productos del proveedor " + id);
  var form = document.createElement("form");
  form.method = "POST";
  form.action = "../tareas.php";
  var orden = document.createElement("input");
  orden.type = "hidden";
  orden.name = "pulsado";
  orden.value = "exportarProductosCsv";
  form.appendChild(orden);
  var numero = document.createElement("input");
  numero.type = "hidden";
  numero.name = "idProveedor";
  numero.value = id;
  form.appendChild(numero);
  document.body.appendChild(form);
  form.submit();
  document.body.removeChild(form);
}

function abrirIncidenciasAdjuntas(id, modulo, dedonde){
	// @ Objetivo:
	// Abrir la ventana con las incidencias de la ficha y las de sus documentos, como en los documentos de compras y
	// ventas.
	var parametros = {
		"pulsado"   : 'abrirIncidenciasAdjuntas',
		"id"        : id,
		"modulo"    : modulo,
		"dedonde"   : dedonde
	};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
			console.log('*********  Pido las incidencias adjuntas de la ficha  ****************');
		},
		success    :  function (response) {
			console.log('Respuesta de las incidencias adjuntas');
			var resultado =  $.parseJSON(response);
			console.log(resultado);
			if(resultado.error){
				alert(resultado.error);
			}else{
				var titulo = 'Listado de incidencias ';
				abrirModal(titulo,resultado.html);
			}
		}
	});
}
