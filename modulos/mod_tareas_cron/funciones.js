function botonEjecutarCron(boton) {
  var tareaid = boton.data("tareaid");

  var parametros = {
    tareaid: tareaid,
  };

  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      if (response) {
        var resultado = typeof response === "string" ? $.parseJSON(response) : response;

        console.log(resultado);
        avisoEjecucion(resultado);
        //$('#contactoModal').modal('hide');
      }
    },
    error: function (request, textStatus, error) {
      // Sin permiso o con la petición fallida: el motivo, en la lista
      var errores = request.responseJSON;
      var mensaje = errores && errores.error ? errores.error : "AJAX error: " + textStatus + " : " + error;
      avisoEjecucion({ error: 1, mensaje: mensaje });
    },
  });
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

function eliminarTarea(objeto) {
  var boton = $(objeto);
  let tareaid = boton.data("tareaid");
  let tareanombre = boton.data("tarea-nombre");
  let url = boton.data("url");

  if (confirm("Eliminar tarea " + tareaid + ": " + tareanombre)) {
    // El borrado va por POST: una simple dirección no borra nada
    console.log("Eliminar tarea por POST: " + tareaid);
    var formulario = $("<form>", { method: "post", action: url });
    formulario.append($("<input>", { type: "hidden", name: "accion", value: "eliminar" }));
    formulario.append($("<input>", { type: "hidden", name: "tareaid", value: tareaid }));
    $("body").append(formulario);
    formulario.submit();
  }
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
  switch (pulsado) {
    case "volver":
      var boton = $(objeto);
      window.location.href = boton.data("url");
      break;
    case "btn-ejecutar-cron":
      // Cargamos variable global ar checkID = [];
      var boton = $(objeto);
      botonEjecutarCron(boton);
      break;
    case "btn-eliminar":
      eliminarTarea(objeto);
      break;
    case "nueva-clave":
      // La clave nueva la trae el botón; queda guardada al pulsar Guardar
      console.log("Nueva clave de la dirección");
      $("#clave").val($(objeto).data("clave"));
      break;
  }
}
