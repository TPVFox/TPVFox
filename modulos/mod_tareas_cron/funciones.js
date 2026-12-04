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
      // Sin permiso o sin testigo, tareas.php responde con su aviso; si no llegó a responder, el motivo
      var resultado = request.responseJSON;
      if (!resultado) {
        resultado = { error: 1, mensaje: "AJAX error: " + textStatus + " : " + error };
      }
      avisoEjecucion(resultado);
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
  //  Enseñar en la lista cómo acabó la ejecución pedida: el aviso que monta tareas.php o, si la petición no llegó a
  //  responder, su mensaje en el recuadro de la lista.
  console.log("Resultado de la ejecución: " + resultado.mensaje);
  $("#avisoEjecucion").attr("hidden", true);
  $("#falloEjecucion").attr("hidden", true);
  if (resultado.aviso) {
    $("#avisoEjecucion").html(resultado.aviso).removeAttr("hidden");
  } else {
    $("#falloEjecucion").text(resultado.mensaje ? resultado.mensaje : "No se encontró la tarea.").removeAttr("hidden");
  }
}

function eliminarTarea(tareaid, tareanombre) {
  // @ Objetivo:
  //  Pedir confirmación del borrado en la ventana de avisos; el borrado lo envía su botón.
  console.log("Confirmar el borrado de la tarea: " + tareaid);
  $("#eliminarTareaid").val(tareaid);
  $("#confirmarBorrado .nombreTarea").text(tareaid + ": " + tareanombre);
  abrirModal("Eliminar tarea", $("#confirmarBorrado").html());
}

function enviarBorrado() {
  // @ Objetivo:
  //  Enviar el borrado confirmado, por POST y con el testigo de la lista: una simple dirección no borra nada.
  console.log("Eliminar tarea por POST: " + $("#eliminarTareaid").val());
  $("#eliminarTestigo").val($("#testigoLista").val());
  $("#formEliminar").submit();
}

function tareaMarcada() {
  // @ Objetivo:
  //  La tarea marcada en la lista: una sola. Si no hay una, avisa y devuelve null.
  var checkID = leerChecked("Check");
  var respuesta = null;
  if (checkID.length > 1 || checkID.length === 0) {
    abrirModal("Tareas", $("#textoUnaTarea").html());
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
  //  Se pregunta en la ventana de avisos; su botón vuelve a enviar la ficha ya confirmada.
  var selector = $("#nombre_clase");
  var formulario = $('form[name="formTareaCron"]');
  var respuesta = true;
  if (formulario.data("confirmado") != 1 && selector.length && selector.data("con-valores") == 1 && selector.val() !== String(selector.data("guardada"))) {
    console.log("Cambio de tarea: se pide confirmación");
    abrirModal("Guardar la tarea", $("#confirmarCambioDeTarea").html());
    respuesta = false;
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
          abrirModal("Ejecutar", $("#textoSoloActivas").html());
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
    case "confirmarEliminar":
      enviarBorrado();
      break;
    case "guardarIgualmente":
      // Confirmado en la ventana de avisos: se guarda la ficha aunque cambió la tarea
      $('form[name="formTareaCron"]').data("confirmado", 1).submit();
      break;
    case "nueva-clave":
      // La clave nueva la trae el botón; queda guardada al pulsar Guardar
      console.log("Nueva clave de la dirección");
      $("#clave").val($(objeto).data("clave"));
      break;
  }
}
