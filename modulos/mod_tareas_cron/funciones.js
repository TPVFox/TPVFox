function botonEjecutarCron(tareaid) {

  var parametros = {
    tareaid: tareaid,
  };

  $.ajax({
    data: parametros,
    // El testigo de la lista, en la cabecera X-Testigo: lo gasta tareas.php, que devuelve uno nuevo en la suya
    headers: { "X-Testigo": $("#testigoLista").val() },
    url: "tareas.php",
    type: "post",
    success: function (response, textStatus, request) {
      guardarTestigo(request);
      if (response) {
        var resultado = typeof response === "string" ? $.parseJSON(response) : response;

        console.log(resultado);
        avisoEjecucion(resultado);
        //$('#contactoModal').modal('hide');
      }
    },
    error: function (request, textStatus, error) {
      guardarTestigo(request);
      // Sin permiso o con la petición fallida: el motivo, en la lista
      var errores = request.responseJSON;
      var mensaje = errores && errores.error ? errores.error : "AJAX error: " + textStatus + " : " + error;
      avisoEjecucion({ error: 1, mensaje: mensaje });
    },
  });
}

function guardarTestigo(request) {
  // @ Objetivo:
  //  Guardar en la lista el testigo nuevo que devuelve tareas.php, para la petición siguiente.
  var nuevo = request.getResponseHeader("X-Testigo");
  if (nuevo) {
    console.log("Testigo nuevo de la lista");
    $("#testigoLista").val(nuevo);
  }
}

function avisoEjecucion(resultado) {
  // @ Objetivo:
  //  Enseñar en la lista cómo acabó la ejecución pedida: el mensaje de tareas.php, en rojo si es un error.
  var mensaje = resultado.mensaje ? resultado.mensaje : "No se encontró la tarea.";
  var tipo = resultado.error === 0 ? "success" : "danger";
  console.log("Resultado de la ejecución: " + mensaje);
  $("#avisoEjecucion").remove();
  var aviso = $("<div>", { id: "avisoEjecucion", class: "alert alert-" + tipo });
  aviso.text(mensaje);
  $(".container").first().prepend(aviso);
}

function eliminarTarea(tareaid, tareanombre) {
  if (confirm("Eliminar tarea " + tareaid + ": " + tareanombre)) {
    // El borrado va por POST: una simple dirección no borra nada
    console.log("Eliminar tarea por POST: " + tareaid);
    var formulario = $("<form>", { method: "post", action: "ListaTareasCron.php" });
    formulario.append($("<input>", { type: "hidden", name: "accion", value: "eliminar" }));
    formulario.append($("<input>", { type: "hidden", name: "tareaid", value: tareaid }));
    formulario.append($("<input>", { type: "hidden", name: "testigo", value: $("#testigoLista").val() }));
    $("body").append(formulario);
    formulario.submit();
  }
}

function tareaMarcada() {
  // @ Objetivo:
  //  La tarea marcada en la lista: una sola. Si no hay una, avisa y devuelve null.
  var checkID = leerChecked("Check");
  var respuesta = null;
  if (checkID.length > 1 || checkID.length === 0) {
    alert("Que tarea tienes seleccionada? \n Solo puedes tener una seleccionada");
  } else {
    respuesta = $(checkID[0]);
  }
  return respuesta;
}

function elegirTarea() {
  // @ Objetivo:
  //  Al elegir otra tarea en la ficha, enseñar lo que hace y sus campos.
  var clase = $("#nombre_clase").val();
  console.log("Tarea elegida: " + clase);
  $("#descripcion_tarea").text($("#nombre_clase option:selected").data("descripcion") || "");
  $(".camposTarea").attr("hidden", true);
  $('.camposTarea[data-clase="' + clase + '"]').removeAttr("hidden");
}

function confirmarCambioDeTarea() {
  // @ Objetivo:
  //  Avisar antes de guardar si se cambió la tarea de una ficha que ya tenía datos: los de la anterior se descartan.
  var selector = $("#nombre_clase");
  var respuesta = true;
  if (selector.length && selector.data("con-valores") == 1 && selector.val() !== String(selector.data("guardada"))) {
    respuesta = confirm("Ha cambiado la tarea: los datos de la anterior se descartarán. ¿Guardar igualmente?");
  }
  return respuesta;
}

$(function () {
  $("#nombre_clase").on("change", elegirTarea);
  $('form[name="formTareaCron"]').on("submit", confirmarCambioDeTarea);
});

function metodoClick(pulsado, objeto) {
  // @ Objetivo:
  //  Controlas los click en listadoproductos.
  // @ parametros:
  //     adonde : a donde quiero ir o donde quiero permanecer: ListaTickets, ListaProductos..
  console.log("Inicimos switch de control pulsar");
  var marcada;
  switch (pulsado) {
    case "volver":
      var boton = $(objeto);
      window.location.href = boton.data("url");
      break;
    case "Ver":
    case "Modificar":
      // Abren la tarea marcada: «Ver» sin formulario, «Modificar» con la ficha
      marcada = tareaMarcada();
      if (marcada) {
        var accion = pulsado == "Ver" ? "ver" : "modificar";
        window.location.href = "./TareaCron.php?accion=" + accion + "&tarea=" + marcada.val();
      }
      break;
    case "Ejecutar":
      // Solo las activas, como la lista hacía con el botón de cada fila
      marcada = tareaMarcada();
      if (marcada) {
        if (marcada.data("estado") != 1) {
          alert("Solo se pueden ejecutar las tareas activas.");
        } else {
          botonEjecutarCron(marcada.val());
        }
      }
      break;
    case "Eliminar":
      marcada = tareaMarcada();
      if (marcada) {
        eliminarTarea(marcada.val(), marcada.data("nombre"));
      }
      break;
    case "nueva-clave":
      // La clave nueva la trae el botón; queda guardada al pulsar Guardar
      console.log("Nueva clave de la dirección");
      $("#clave").val($(objeto).data("clave"));
      break;
  }
}
