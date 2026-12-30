// Funciones de las copias de seguridad.

function modalAplicarParches() {
  // @ Objetivo :
  // Abrir la ventana de confirmar. Al cerrarla se vuelve a leer cómo está la base.
  var idVentana = abrirModalConTitulo("Aplicar los parches", $("#plantillaModalParches").html());
  $("#" + idVentana).on("hidden.bs.modal", function () {
    location.reload();
  });
}

function aplicarParches() {
  // @ Objetivo :
  // Pedir que se apliquen los parches y poner en la ventana lo que responde el servidor.
  var parametros = {
    pulsado: "aplicarParches",
    copia: $("#copiaDeHoy").is(":checked") ? 1 : 0,
  };
  $("#btnAplicarParches").prop("disabled", true);
  $.ajax({
    data: parametros,
    url: "./tareas.php",
    type: "post",
    success: function (response) {
      // Si no se entiende la respuesta, queda el aviso de la página: el servidor puede haberlos aplicado
      var aviso = $("#avisoParchesSinRespuesta").html();
      try {
        var resultado = $.parseJSON(response);
        aviso = resultado.ok ? resultado.html : resultado.error;
      } catch (e) {
        console.log(e.message);
      }
      $("#resultadoAplicarParches").html(aviso);
      $("#btnAplicarParches").prop("disabled", false);
    },
    error: function (request, textStatus, error) {
      console.log(textStatus);
      $("#resultadoAplicarParches").html($("#avisoParchesSinRespuesta").html());
      $("#btnAplicarParches").prop("disabled", false);
    },
  });
}
