/*
 * @version     0.1
 * @copyright   Copyright (C) 2017 Catalogoproductos - Funciones sincronizar.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @author      Ricardo Carpintero - SolucionesVigo
 * @Descripcion Javascript necesarios para modulo tpv.
 *
 *
 * */
var pulsado = "";
var total = 0;
var avisoFalloCobro = ""; // Aviso que manda el servidor con la ventana de cobrar
var avisoCodigoEntrega = ""; // Lo mismo, para un código de barras leído en la entrega

function cobrarF1() {
  //@Objetivo:
  // Recalcular en php los totales.( Si hay diferencia se informa)
  // Abrir modal de htmlcobrar
  if (productos.length > 0) {
    var parametros = {
      pulsado: "cobrar",
      total: total,
      productos: JSON.stringify(productos),
      configuracion: configuracion,
      //"dedonde" : dedonde
    };
    $.ajax({
      data: parametros,
      url: "tareas.php",
      type: "post",
      beforeSend: function () {
        // console.log('Iniciamos tarea de cobrar');
      },
      success: function (response) {
        // console.log('Respuesta ajax - CobrarF1 ');
        var resultado = $.parseJSON(response);

        var HtmlCobrar = resultado.html; //$resultado['html'] de montaje html
        var titulo = "COBRAR ";
        avisoFalloCobro = resultado.aviso_fallo;
        avisoCodigoEntrega = resultado.aviso_codigo;
        abrirModal(titulo, HtmlCobrar);
        SelectAlLanzarModal("entrega");
      },
    });
  } else {
    alert("No hay productos no podemos cobrar");
  }
}

function resetCampo(campo) {
  // console.log('Entro en resetCampo '+campo);
  document.getElementById(campo).value = "";
  return;
}

function buscarProductos(id_input, campo, busqueda, dedonde) {
  // @ Objetivo:
  //  Buscar productos donde el dato exista en el campo que se busca...
  // @ Parametros:
  //      nombreinput = id caja de donde viene
  //      campo =  campo a buscar
  //      busqueda = valor del input que corresponde.
  //      dedonde  = [tpv] o [popup]
  // @ Respuesta:
  //  1.- Un producto unico.
  //  2.- Un listado de productos.
  //  3.- O nada un error.

  // console.log('FUNCION buscarProductos JS- Para buscar con el campo');
  // console.log('De donde:'+dedonde);

  var parametros = {
    pulsado: "buscarProductos",
    cajaInput: id_input,
    valorCampo: busqueda,
    campo: campo,
    dedonde: dedonde,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // console.log('*********  Envio datos para Buscar Producto  ****************');
    },
    success: function (response) {
      //console.log('Repuesta de FUNCION -> buscarProducto');
      var resultado = $.parseJSON(response);
      console.log("Estado" + resultado["Estado"]);
      if (resultado["Estado"] === undefined) {
        alert("Busco pero viene sin estado, avisar servicio técnico");
      }
      if (resultado["Estado"] === "Correcto") {
        var datos = [];
        datos = resultado.datos[0];
        // console.log('==== Entro en Estado Correcto funcion buscarProducto ->datos (producto) ====');
        // console.log(datos);
        //~ console.log('consulta '+resultado.sql);
        resetCampo(id_input);
        agregarFila(datos);
        return;
      }
      if (
        resultado["Estado"] === "NoSeBusco" &&
        resultado["dedonde"] === "popup"
      ) {
        // console.log('==== Entro en Estado NoSeBusco y de popup ===========');
        $("#cajaBusqueda").focus(); //foco en input caja busqueda del producto
        return;
      }
      // Se ejecuta tanto sea un listado como un error.
      // console.log('===== Entro en Estado Listado de funcion buscarProducto =====');
      var advertencia = resultado.tipo_busqueda;
      if (id_input === "Codbarras" && resultado["dedonde"] !== "popup") {
        // Si venimos de caja Codbarras y no estamos popup.
        // como vamos listar , hacemos una advertencia.
        if (advertencia === 0) {
          // Si llega aquí es que busco por igualdad y encontro mas de un resultado
          sonido_selecionaProducto.play();
        }
        if (advertencia === 1) {
          // Se busco contenga. Es un posible error.
          sonido_alerta.play();
        }
      }
      var busqueda = resultado.listado;
      var HtmlProductos = busqueda.html;
      var titulo = "Listado productos encontrados ";
      // Abrimos modal de productos.
      abrirModal(titulo, HtmlProductos);
      focusAlLanzarModal("cajaBusqueda");
      if (resultado.Nitems > 0) {
        // Quiere decir que hay resultados por eso apuntamos al primero
        // focus a primer producto.
        var d_focus = "N_0";
        ponerFocus(d_focus);
      }
    },
  });
}

function agregarFila(datos, campo = "") {
  // @ Objetivo
  //  Añadir producto a productos (JS) y ademas obtener htmlLinea para mostrar
  // Voy a crear objeto producto nuevo..
  // @ parametro
  //  campo ->  String que indica al campo donde enfocar.
  // console.log('Function agregarFila');
  productos.push(new ObjProducto(datos));
  var num_item = productos.length - 1; // Obtenemos cual es el ultimo ( recuerda que empieza contado 0)
  // Ahora por Ajax montamos el html fila.
  var parametros = {
    pulsado: "HtmlLineaTicket",
    producto: productos[num_item],
    num_item: num_item,
    CONF_campoPeso: configuracion.campo_peso,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // console.log('*********  Obteniendo html de linea ticket  ****************');
    },
    success: function (response) {
      // console.log('Repuesta de Obtener HTML linea de FUNCION -> agregarFila');

      var resultado = $.parseJSON(response);
      var nuevafila = resultado["html"];
      $("#tabla").prepend(nuevafila);
      // console.log('algun campo:'+typeof campo);
      if (campo === "") {
        // Si no viene dato campo, por lo que focus por defectoe de configuracion
        $("#" + configuracion.input_pordefecto).focus();
      } else {
        // Ponemos focus el campo que le indicamos en parametro campo.
        $(campo).focus();
      }
      grabarTicketsTemporal();
    },
  });
}

//Sera funcion que agrega o elimina linea.
function eliminarFila(num_item) {
  var line;
  line = "#Row" + productos[num_item].nfila;
  // Nueva Objeto de productos.
  productos[num_item].estado = "Eliminado";
  $(line).addClass("tachado");
  $(line + "> .eliminar").html(
    '<a onclick="retornarFila(' +
      num_item +
      ');"><span class="glyphicon glyphicon-export"></span></a>',
  );
  $("#Unidad_Fila_" + productos[num_item].nfila).prop("disabled", true);
  grabarTicketsTemporal();
}

function retornarFila(num_item) {
  // @Objetivo :
  // Es pasar un producto eliminado a activo.
  var line;
  line = "#Row" + productos[num_item].nfila;
  // Nueva Objeto de productos.
  productos[num_item].estado = "Activo";
  $(line).removeClass("tachado");
  $(line + "> .eliminar").html(
    '<a onclick="eliminarFila(' +
      num_item +
      ');"><span class="glyphicon glyphicon-trash"></span></a>',
  );
  if (productos[num_item].unidad == 0) {
    // Nueva Objeto de productos.
    //~ productos[nfila].unidad= 1;
    // Antiguo array productos.
    productos[num_item].unidad = 1;
    recalculoImporte(productos[num_item].unidad, num_item);
  }
  $("#Unidad_Fila_" + productos[num_item].nfila).val(
    productos[num_item].unidad,
  );
  $("#Unidad_Fila_" + productos[num_item].nfila).prop("disabled", false);
  grabarTicketsTemporal();
}
//~ //fin funcion que agrega o elimina linea
//************************************************************

function escribirProductoSeleccionado(
  campo,
  cref,
  cdetalle,
  ctipoIva,
  ccodebar,
  npconiva,
  id,
  tipo,
) {
  // @ Objetivo:
  //   Realizamos cuando venimos popUp de Productos.
  // @ Parametros:
  //   Caja -> Indica la caja queremos que ponga focus
  //   datos -> Es el array que vamos enviar para añadir fila.
  // console.log( '--- FUNCION escribirProductoSeleccionado  --- ');
  var datos = [];
  datos["idArticulo"] = id;
  datos["crefTienda"] = cref;
  datos["articulo_name"] = cdetalle;
  datos["pvpCiva"] = npconiva;
  datos["iva"] = ctipoIva;
  datos["codBarras"] = ccodebar;
  datos["tipo"] = tipo;

  cerrarPopUp();
  agregarFila(datos);
  // Eliminamos contenido de cja destino y ponemos focus.
  resetCampo(campo);
}

function grabarTicketsTemporal() {
  // @ Objetivo
  // Grabar cabeceras y productos, amabas variables globales en tabla de ticket temporal.
  // console.log('grabarTicketTemporal - Grabamos en BD');
  var i = 0;
  // Para poder mandar objectos de productos ...
  var parametros = {
    pulsado: "grabarTickes",
    productos: JSON.stringify(productos), //
    idCliente: cabecera.idCliente,
    idTienda: cabecera.idTienda,
    idUsuario: cabecera.idUsuario,
    estadoTicket: cabecera.estadoTicket,
    numTicket: cabecera.numTicket,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // console.log('******** Voy a grabar****************');
    },
    success: function (response) {
      // console.log('Respuesta de grabar');
      var resultado = $.parseJSON(response);
      if (typeof resultado.error === "string") {
        // Al cerrar el aviso se vuelve a un ticket nuevo
        var ventana = abrirModalConTitulo("Ticket ya cobrado", resultado.error);
        $("#" + ventana).on("hidden.bs.modal", function () {
          document.location.href = "tpv.php";
        });
      } else {
        // Cambiamos el estado :
        cabecera.estadoTicket = resultado.estadoTicket;
        cabecera.numTicket = resultado.NumeroTicket;
        $("#EstadoTicket").html(resultado.estadoTicket);
        $("#EstadoTicket").css("background-color", "red");
        $("#EstadoTicket").css("color", "white");
        $("#NTicket").html("0/" + resultado.NumeroTicket);
        //objetivo cuando esta en ticket actual ,
        //en el navegador ponga ?tActual para que no afecte F5 SIN RECARGAR pagina
        if (productos.length === 1) {
          history.pushState(null, "", "?tActual=" + resultado.NumeroTicket);
        }
        // Limpiamos los valores ivas y bases.
        $(".totalImporte").html("");
        $("#tabla-iva tbody tr").slice(0).remove();
        // Quiere decir que hay datos a mostrar en pie.
        total = parseFloat(resultado.total); // varible global.
        $(".totalImporte").html(total.toFixed(2));
        $("#tabla-iva").prepend(resultado.html);
      }
    },
  });
}

function cerrarTicket() {
  //@ Objetivo:
  // Enviar datos del ticket (cabecera y caja de cobrar)
  // para guaardar como Cobrado en tablas ticket y temporal de ticket se cambia estado a COBRADO

  var entregado = $("#entrega").val();
  var cambio = $("#cambio").val();
  // console.log('Numero caracteres de entregado:'+entregado.length);
  if (entregado.length === 0) {
    // Quiere decir que no puso correcto la entrega... por lo que el cambio tampoco es correcto
    // genera un warning en servirdor.
    // Entonces ponemos entregado total.
    entregado = total;
    cambio = "0";
  }
  var formaPago = $("#modoPago").val();
  //podemos obtener el valor de la propiedad checked, true o false
  var checkimprimir = $("input[name=checkimprimir]").prop("checked");
  var ruta_impresora = configuracion["impresora_ticket"];
  // console.log(ruta_impresora);
  //parche desactivar boton aceptar, no hay impresora de tickets
  $("button[id=CobrarAceptar]").prop("disabled", true);
  // Ahora ejecutamos ajax para guardar ticket
  var parametros = {
    pulsado: "CerrarTicket",
    idCliente: cabecera.idCliente,
    idTienda: cabecera.idTienda,
    idUsuario: cabecera.idUsuario,
    estadoTicket: cabecera.estadoTicket,
    numTickTemporal: cabecera.numTicket,
    total: total,
    entregado: entregado,
    cambio: cambio,
    formaPago: formaPago,
    checkimprimir: checkimprimir, //true o false
    ruta_impresora: ruta_impresora,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // console.log('******** Voy guardar ticket (CERRAdo) ****************');
    },
    success: function (response) {
      // console.log('Respuesta de Guardar ticket Cerrado');
      var resultado = $.parseJSON(response);
      if (typeof resultado.error === "string") {
        // Al cerrar el aviso se vuelve a un ticket nuevo
        $("#ventanaModal").on("hidden.bs.modal", function () {
          document.location.href = "tpv.php";
        });
        abrirModal("Ticket ya cobrado", resultado.error);
      } else {
        // console.log(' ********  TERMIANOS DE GRABAR TICKET CERRADO *********** ')
        // Comprobamos que no hubo un error en el ticket
        if (typeof resultado.error !== "undefined") {
          console.log("Entro en error");
          // Puede haber varios errores, lo recorremos.
          for (var i in resultado.error) {
            objerror = resultado.error[i];
            // console.log(objerror);
            for (var i in objerror) {
              console.log(objerror[i]);
              console.log(objerror[i].tipo);
              errorString = "Error_" + i + "tipo = " + objerror[i].tipo + "\n";
              errorString += "mensaje = " + objerror[i].mensaje + "\n";
            }
          }
          alert("Hubo un error:" + errorString);
          console.log(resultado.error);
        }
        if (typeof resultado.error_impresora == "string") {
          alert(
            "Impresora de ticket apagada o no es correcta configuracion , NO SE PUEDE IMPRIMIR !!",
          );
        }
        // Redireccion para volver a empezar un ticket
        document.location.href = "tpv.php";
      }
    },
    error: function (peticion) {
      // Con la sesión caducada (401) la página ya se recarga para pedir el usuario
      if (peticion.status !== 401) {
        // Al cerrar el aviso se vuelve a un ticket nuevo
        $("#ventanaModal").on("hidden.bs.modal", function () {
          document.location.href = "tpv.php";
        });
        abrirModal("Fallo al cobrar", avisoFalloCobro);
      }
    },
  });
}

// ========== SWITCH ver Tickets Cerrados cobrados e IMPRIMIR ticket ========
function metodoClick(pulsado) {
  // console.log("Inicimos switch de control pulsar");
  VerIdSeleccionado();
  switch (pulsado) {
    case "VerTicket":
      // console.log('Entro en Ver Ticket Cobrado');
      // Cargamos variable global ar checkID = [];
      //Funcion global en jquery
      if (checkID.length > 1 || checkID.length === 0) {
        alert(
          "Que items tienes seleccionados? \n Solo puedes tener uno seleccionado",
        );
        return;
      }
      window.location.href = "./ticketCobrado.php?id=" + checkID[0];
      break;

    case "imprimirTicket":
      // console.log('entro en imprimir ticket');
      if (checkID.length > 1 || checkID.length === 0) {
        alert(
          "Que items tienes seleccionados? \n Solo puedes tener uno seleccionado",
        );
        return;
      }
      //Solo permitimos imprimir un ticket, no varios
      alert("Ticket cerrado, opc imprimir" + checkID[0]);
      imprimirTicketCerrado(checkID[0]);
      break;

    case "pdfTicket":
      // El PDF, solo de un ticket marcado
      if (checkID.length > 1 || checkID.length === 0) {
        abrirModal("Elegir uno", "Que items tienes seleccionados? Solo puedes tener uno seleccionado");
      } else {
        pdfTicketCerrado(checkID[0], "ListaTickets.php");
      }
      break;

    case "descontarStockWeb":
      alert("Ticket cerrado enviar Sctok a Web");
      // Pediente por realizar
      break;

    case "cambiarFechaItemsSeleccionado":
      htmlFechaNueva(checkID);
      break;
  }
}
function imprimirTicketCerrado(idTicketst) {
  // Objetivo es imprimir un ticket cerrado.
  // console.log('Imprimir ticket cerrado');
  var parametros = {
    pulsado: "ImprimirTicketCerrados",
    idTicketst: idTicketst,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // console.log('******** Imprimiento ticket cerrado . Idticketst '+ idTicketst +'  ****************');
    },
    success: function (response) {
      var resultado = $.parseJSON(response);
      console.log("Respuesta de reimprimir el ticket " + idTicketst);
      // El rechazo de la petición o el aviso de la impresora, en la ventana de avisos
      if (resultado.error) {
        abrirModal("Imprimir ticket", resultado.error);
      } else if (resultado.aviso) {
        abrirModal("Imprimir ticket", resultado.aviso);
      }
    },
  });
}

function pdfTicketCerrado(idTicketst, vista) {
  // @ Objetivo:
  // Abrir en una pestaña el ticket cobrado en PDF, con la forma del ticket.
  // vista -> la pantalla desde la que se pide, por su permiso de imprimir.
  var parametros = {
    pulsado: "pdfTicketCerrado",
    idTicketst: idTicketst,
    vista: vista,
  };
  console.log("Pedimos el PDF del ticket " + idTicketst);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        abrirModal("PDF del ticket", resultado.error);
      } else {
        window.open(resultado.ruta);
      }
    },
  });
}

function htmlFechaNueva(tickets) {
  // Obtenemos el html de obtencion de fecha nueva para tickets.
  var parametros = {
    pulsado: "htmlFechaNueva",
    Tickets: tickets,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // console.log('******** Obteniendo html con formulario de fecha nueva para cambia a los siguiente tickets  ***********');
    },
    success: function (response) {
      console.log(" Respuesta de htmlFechaNueva");
      var resultado = $.parseJSON(response);
      var HtmlFechaNueva = resultado.html; //$resultado['html'] de montaje html
      var titulo = "Cambio de Fecha de tickets ";
      abrirModal(titulo, HtmlFechaNueva);
      // console.log(HtmlFechaNueva);
    },
  });
}

function activar_btn_cambiar() {
  // Activar el btn de cambiar fecha.
  $("#btn_cambiar").prop("disabled", false);
}

function cambioFechaTickets() {
  // Enviamos los tickets seleccionados y la fecha seleccionada para cambiar la fecha.
  // la variable checkID es global por la que podemos obtenerla.
  var fecha = $("#fechaNueva").val();
  console.log(fecha);
  // Obtenemos el html de obtencion de fecha nueva para tickets.
  var parametros = {
    pulsado: "cambiarFechaTicketsSeleccionados",
    Tickets: checkID,
    FechaNueva: fecha,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // console.log('******** Cambiamos las fechas de los tickets seleccionados. ***********');
    },
    success: function (response) {
      // console.log(' Respuesta de cambiarFechaTicketsSeleccionados');
      var resultado = $.parseJSON(response);
      // console.log(resultado);
    },
  });
}

// =========================== OBJETOS  ===================================
function ObjProducto(datos) {
  console.log("Estoy creando objeto producto");
  this.id = datos.idArticulo;
  this.cref = datos.crefTienda;
  this.cdetalle = datos.articulo_name;
  this.pvpconiva = parseFloat(datos.pvpCiva).toFixed(2);
  this.ccodebar = datos.codBarras;
  this.ctipoiva = datos.iva;
  if (datos.unidad === undefined) {
    this.unidad = 1; // Valor por defecto.
  } else {
    this.unidad = datos.unidad;
  }
  if (datos.estado === undefined) {
    this.estado = "Activo"; // Valor por defecto.
  } else {
    this.estado = datos.estado;
  }
  this.tipo = datos.tipo;
  this.nfila = productos.length + 1;
  this.importe = parseFloat(this.pvpconiva) * this.unidad;
}

// =========================  FUNCIONES COMUNES EN MODULOS TPV Y CIERRES ===================== //
function buscarClientes(pantalla, valor = "") {
  // @ Objetivo:
  //  Abrir modal con lista clientes, que permitar buscar en caja modal.
  //  Ejecutamos Ajax para obtener el html que vamos mostrar.
  // @ parametros :
  //  valor -> Sería el valor caja del propio modal
  //  pantalla -> puede ser tpv o popup
  var parametros = {
    pulsado: "buscarClientes",
    busqueda: valor,
    dedonde: pantalla,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log("******** estoy en buscar clientes JS****************");
    },
    success: function (response) {
      console.log("Ojo:Abrimos modal de busqueda o buscamos en caja.");
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        alert("ERROR DE SQL: " + resultado.consulta);
      } else {
        if (resultado.Nitems == 1 && resultado.html == null) {
          // Resultado de un solo cliente, añadimos directamente caja.
          $("#id_cliente").val(resultado.id);
          $("#Cliente").val(resultado.nombre);

          // Cerramos modal  y le indicamos destino focus.
          cerrarPopUp(); // Destino no indicamo ya que no sabes...
          console.log(resultado);
          if (pantalla == "Linea_cobrados" || pantalla == "cobrados") {
            // Solo para cuando estamos en tickets cobrados
            $("#cambioCliente").show();
          }
          if (pantalla == "tpv" || pantalla == "Linea_tpv") {
            // Cambiamos el id del cliente.
            cabecera.idCliente = resultado.id;
            if (productos.length > 0) {
              // No grabamos un temporal sino tiene productos no tiene sentido.
              // [issue 139] Comentario comment-1316689923
              grabarTicketsTemporal();
            }
            // Ponemos focus por defecto.
            ponerFocus("Codbarras");
          }
        } else {
          // Resultado de varios clientes, mostramos popup
          var HtmlClientes = resultado.html; //$resultado['html'] de montaje html
          var titulo = "Listado clientes ";
          abrirModal(titulo, HtmlClientes);
          focusAlLanzarModal("cajaBusquedacliente");
          // Asignamos focus a caja buscar cliente.
          // Asignamos focus
          if (resultado.Nitems > 0) {
            // Enfocamos el primer item.
            mover_down(0);
            $("#N_0").focus();
          }
        }
      }
    },
  });
}

function escribirClienteSeleccionado(id, nombre, dedonde = "") {
  // @ Objetivo:
  //   Escribir el nombre y id cliente en pantalla principal.
  //  id -> Del cliente
  //  nombre ->  Nombre cliente
  //  dedonde -> tpv
  //             cobrados
  // mostrarlos en cajas se son las mismas para las dos.
  $("#id_cliente").val(id);
  $("#Cliente").val(nombre);
  // Cerramos modal  y le indicamos destino focus.
  cerrarPopUp(); // Destino no indicamo ya que no sabes...
  if (dedonde == "cobrados") {
    $("#cambioCliente").show();
  }
  if (dedonde == "tpv") {
    // Cambiamos el id del cliente.
    cabecera.idCliente = id;
    if (productos.length > 0) {
      // Si hay productos lo guardamos , sino no.
      grabarTicketsTemporal();
    }
    // Ponemos focus por defecto.
    ponerFocus("Codbarras");
  }
}

function controladorAcciones(caja, accion) {
  // @ Objetivo es obtener datos si fuera necesario y ejecutar accion despues de pulsar una tecla.
  //  Es Controlador de acciones a pulsar una tecla que llamamos desde teclado.js
  // @ Parametros:
  //      caja -> Objeto que aparte de los datos que le ponemos en variables globales de cada input
  //              tiene funciones que podemos necesitar como:
  //                      darValor -> donde obtiene el valor input

  switch (accion) {
    case "buscarClientes":
      // Esta funcion necesita el valor.
      buscarClientes(caja.darParametro("dedonde"), caja.darValor());
      break;

    case "buscarProductos":
      // Esta funcion necesita el valor.
      // console.log('Entro en acciones buscar Productos');
      buscarProductos(
        caja.name_cja,
        caja.darParametro("campo"),
        caja.darValor(),
        caja.darParametro("dedonde"),
      );
      break;

    case "recalcular_ticket":
      var n_producto = parseInt(caja.fila) - 1;
      // Comprobamos que el valor puesto sea un numero decimal y que sea inferior a 9999
      if (comprobarNumero(caja.darValor()) && caja.darValor() < 9999) {
        // recuerda que lo productos empizan 0 y las filas 1
        //var n_producto = parseInt(caja.fila)-1;
        productos[n_producto].unidad = caja.darValor();
        recalculoImporte(productos[n_producto].unidad, n_producto);
      } else {
        alert("Incorrecto la cantidad en " + productos[n_producto].cdetalle);
        console.log("Cantidad incorrecta, cambio pongo 1");
        $("#" + caja.id_input).val("1");
      }
      break;

    case "mover_down":
      // Controlamos si numero fila es correcto.
      var nueva_fila = 0;
      if (isNaN(caja.fila) === false) {
        nueva_fila = parseInt(caja.fila) + 1;
      }
      // console.log('mover_down:'+nueva_fila);
      mover_down(nueva_fila, caja.darParametro("prefijo"));
      break;

    case "mover_up":
      console.log("Accion subir 1 desde fila" + caja.fila);
      var nueva_fila = 0;
      if (isNaN(caja.fila) === false) {
        nueva_fila = parseInt(caja.fila) - 1;
      }
      mover_up(nueva_fila, caja.darParametro("prefijo"));
      break;

    case "saltar_Referencia":
      var dato = caja.darValor();
      if (dato.length === 0) {
        // Si esta vacio, sino permitimos saltar.
        var d_focus = "Referencia";
        ponerFocus(d_focus);
      }
      break;

    case "saltar_Descripcion":
      var dato = caja.darValor();
      if (dato.length === 0) {
        // Si esta vacio, sino permitimos saltar.
        var d_focus = "Descripcion";
        ponerFocus(d_focus);
      }
      break;

    case "saltar_CodBarras":
      // console.log('Saltar_Codbarras');
      var dato = caja.darValor();
      if (dato.length === 0) {
        // Si esta vacio, sino permitimos saltar.
        var d_focus = "Codbarras";
        ponerFocus(d_focus);
      }
      break;

    case "saltar_esc":
      // console.log('Saltar_Esc');
      $("#" + configuracion.input_pordefecto).focus();
      break;

    case "saltar_productos":
      if (productos.length > 0) {
        // Debería añadir al caja N cuantos hay
        console.log("Entro en saltar a producto que hay " + productos.length);
        ponerSelect("Unidad_Fila_" + productos.length);
      } else {
        console.log(" No nos movemos ya que no hay productos");
      }
      break;

    case "cobrar":
      // console.log( ' Entro en accion cobrar');
      cobrarF1();
      break;

    case "poner_entrega":
      // Se admite la coma como decimal
      var entregado = caja.darValor().trim().replace(",", ".");
      if (entregado >= 100000) {
        // Es un código de barras, no un importe
        $("#avisoEntrega").html(avisoCodigoEntrega);
        $("#entrega").val("");
      } else if (entregado !== "" && !isNaN(entregado) && (entregado >= 0 || total < 0)) {
        // Un importe negativo solo vale si se devuelve más de lo que se compra
        $("#avisoEntrega").html("");
        var cambio = parseFloat(entregado) - total;
        console.log(cambio);
        if (cambio < 0) {
          $("#cambio").css("color", "red");
        } else {
          $("#cambio").css("color", "grey");
        }
        $("#cambio").val(cambio.toFixed(2));
        // Ponemos como focus el btn de aceptar
        ponerFocus("CobrarAceptar");
      } else {
        alert("Pon bien lo entregado..!!!");
        $("#entrega").val("");
      }
      break;

    case "cerrar_ticket":
      console.log(" Entro en contralador de acciones, cerrar ticket");
      // Se admite la coma como decimal
      var entregado = $("#entrega").val().trim().replace(",", ".");
      if (entregado >= 100000) {
        // Es un código de barras, no un importe
        $("#avisoEntrega").html(avisoCodigoEntrega);
        $("#entrega").val("");
        ponerFocus("entrega");
      } else if (entregado !== "" && !isNaN(entregado) && (entregado >= 0 || total < 0)) {
        // Se cobra con el mismo número que se comprobó
        $("#entrega").val(entregado);
        CobrarAceptar.parametros.pulsado_intro = "Si";
        // Ahora grabamos y cerramos ticket
        cerrarTicket();
      } else {
        alert("Algo no esta bien, lo entregado..!!!");
        $("#entrega").val("");
        ponerFocus("entrega");
      }
      break;

    case "focus_entrega":
      ponerFocus("entrega");
      break;

    case "focus_modoPago":
      ponerFocus("modoPago");
      break;

    case "CambiarPrecioProducto":
      // Lo primero comprobamos si es correcto el dato.
      if (comprobarNumero(caja.darValor())) {
        // Es correcto, un numero decimal..
        // Ahora ahora obtengo numero fila y le resto uno simplemente para saber cambiar el precio.
        n_producto = caja.id_input.slice(11) - 1;
        // Cambiamos el precio.
        productos[n_producto].pvpconiva = caja.darValor();
        recalculoImporte(productos[n_producto].unidad, n_producto);
        // Ahora desactivo caja
        bloquearCajaProveedor(caja);
        // Ahora volvemos a codbarras ( aunque esto debería se un parametro... )
        ponerFocus("Codbarras");
      } else {
        alert(" No es correcto el numero");
      }
      break;

    case "CerrarModal":
      console.log("CerrarModal por pulsar ESC");
      ponerFocus(caja.name_cja);
      break;

    default:
      console.log("Accion no encontrada " + accion);
  }
}

function before_constructor(caja) {
  // @ Objetivo :
  //  Ejecutar procesos para obtener datos despues del construtor de caja.
  //  Estos procesos los indicamos en parametro before_constructor, si hay
  console.log("Entro en before");
  if (caja.id_input === "cajaBusqueda") {
    caja.parametros.dedonde = "popup";
    if (caja.name_cja === "Codbarras") {
      caja.parametros.campo = cajaCodBarras.parametros.campo;
    }
    if (caja.name_cja === "Referencia") {
      caja.parametros.campo = cajaReferencia.parametros.campo;
    }
    if (caja.name_cja === "Descripcion") {
      caja.parametros.campo = cajaDescripcion.parametros.campo;
    }
  }

  if (caja.id_input.indexOf("N_") > -1) {
    console.log(" Entro en Before:");
    caja.fila = caja.id_input.slice(2);
  }

  if (caja.id_input.indexOf("Unidad_Fila") > -1) {
    caja.parametros.item_max = productos.length;
    caja.fila = caja.id_input.slice(12);
  }

  return caja;
}

function after_constructor(padre_caja, event) {
  // @ Objetivo:
  // Ejecuta procesos ANTES ( mi ingles-- :-) de construir el obj. caja.
  // Traemos
  //      (objeto) padre_caja -> Que es objeto el padre del objeto que vamos a crear
  //      (objeto) event -> Es la accion que hizo, que trae todos los datos input,button , check.
  if (padre_caja.id_input.indexOf("N_") > -1) {
    padre_caja.id_input = event.target.id;
  }
  if (padre_caja.id_input.indexOf("Unidad_Fila") > -1) {
    padre_caja.id_input = event.target.id;
  }
  if (padre_caja.id_input === "precioCIva") {
    padre_caja.id_input = event.target.id;
    prueba = event.target;
  }

  return padre_caja;
}

function listadofamilia(idFamilia) {
  console.log("FUNCION listado familia JS-AJAX");
  var parametros = {
    pulsado: "listadoFamilia",
    idFamilia: idFamilia,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log("******** estoy en buscar clientes JS****************");
    },
    success: function (response) {
      console.log("Ojo:Abrimos modal de Listado Familia.");
      var resultado = $.parseJSON(response);
      var HtmlListadoFamilia = resultado.html; //$resultado['html'] de montaje html
      var titulo = "Listado por familia ";
      abrirModal(titulo, HtmlListadoFamilia);
    },
  });
}

// ===================  FUNCIONES DE PINTAR BONITO y MOVIMIENTOS =========================

function mover_down(fila, prefijo) {
  var d_focus = prefijo + fila;
  // Segun prefijo de la caja seleccionamos o pones focus.
  if (prefijo === "Unidad_Fila_") {
    // Seleccionamos
    ponerSelect(d_focus);
  } else {
    ponerFocus(d_focus);
  }
}

function mover_up(fila, prefijo) {
  var d_focus = prefijo + fila;
  // Segun prefijo de la caja seleccionamos o pones focus.
  if (prefijo === "Unidad_Fila_") {
    // Seleccionamos
    ponerSelect(d_focus);
  } else {
    ponerFocus(d_focus);
  }
}

function ponerFocus(destino_focus) {
  // @ Objetivo:
  //  Poner focus a donde nos indique el parametro, que debe ser id queremos apuntar.
  // console.log('Entro en enviar focus de :'+destino_focus);
  setTimeout(function () {
    //pongo un tiempo de focus ya que sino no funciona correctamente
    jQuery("#" + destino_focus.toString()).focus();
  }, 5);
}
function ponerSelect(destino_focus) {
  // @ Objetivo:
  //  Poner focus a donde nos indique el parametro, que debe ser id queremos apuntar.
  // console.log('Entro en ponerselects de :'+destino_focus);
  setTimeout(function () {
    //pongo un tiempo de focus ya que sino no funciona correctamente
    jQuery("#" + destino_focus.toString()).select();
  }, 5);
}

function recalculoImporte(cantidad, num_item) {
  // @ Objetivo:
  // Recalcular el importe de la fila, si la cantidad cambia.
  // @ Parametros:
  //  cantidad -> Valor ( numerico) de input unidades.
  //  num_item -> El numero que indica el producto que modificamos.
  // console.log('Estoy en recalculoImporte');
  if (productos[num_item].unidad == 0 && cantidad != 0) {
    retornarFila(num_item);
  } else if (cantidad == 0) {
    eliminarFila(num_item);
  }
  productos[num_item].unidad = cantidad;
  var importe = cantidad * productos[num_item].pvpconiva;
  var id = "#N" + productos[num_item].nfila + "_Importe";
  importe = importe.toFixed(2);
  $(id).html(importe);
  grabarTicketsTemporal();
}

function PrepararEnviarStockWeb(idTicket) {
  // @ Objetivo:
  //  Enviar URl de servidor productos para cambiar stock
  //  [OJO]
  //  Esta es funcion provisional, ya que ponemos por defecto valor web = 2 ,
  //  deberíamos saber con configuracion a que web queremos cambiar el stock

  //  Inicializamos Variables:
  var tienda_web = [];
  //  Obtenemos productos del ticket en cuestion.
  var parametros = {
    pulsado: "ObtenerRefTiendaWeb",
    idTicket: idTicket,
    web: "2",
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      // Debería tener un sitio para meter barra proceso, ya que puede tardar..
      // Este proceso no,pero el siguiente si..
      // De momento utilizo alert
      // console.log('*********  Preparando Obtener Referencias tienda web ****************');
    },
    success: function (response) {
      // console.log('**********  Respuesta de Obtener Referencias tienda web **************');

      var resultado = $.parseJSON(response);
      console.log(resultado);
      // Ponemos datos de tienda_web en variable
      tienda_web = resultado.tienda;
      // Recuerda que el repción de los datos no es el mismo que envio, por debemos asociar key con valor.
      productos_enviar = resultado["productos"];
      console.log(
        " Ahora recorremos los productos y comprobamos que tiene idVirtuemart",
      );
      for (x = 0; x < productos_enviar.length; x++) {
        console.log("Cantidad de productos:" + productos_enviar.length);
        console.log(
          "tipo dato idvrituemart para producto[" +
            x +
            "]:" +
            typeof productos_enviar[x].idVirtuemart,
        );
        if (productos_enviar[x].idVirtuemart == undefined) {
          alert(
            "Este producto:" +
              productos_enviar[x].cdetalle +
              " \n No tiene relacion con en la web de momento no continuamos",
          );
          delete productos_enviar[x]; // Eliminamos ese producto ya que no tiene virtuemart.
          return;
        }
        // Ahota borramos datos que no necesitamos enviar
        // Evitar errores al enviar post y por curl
        delete productos_enviar[x].cdetalle;
        delete productos_enviar[x].estadoLinea;
        delete productos_enviar[x].cdetalle;
        delete productos_enviar[x].ccodbar;
      }
      // Ahora aquellos productos que tiene idVirtuemart
      console.log("Voy a ir a enviar Stock");
      console.log(productos_enviar);
      enviarStockWeb(tienda_web, productos_enviar, idTicket);

      // Buscamos key en producto que no tenga virtuemart no los mandamos.
    },
  });
}

function RegistrarRestarStockTicket(id_ticketst, estado, datos) {
  $("#DescontarStock").prop("disabled", true);
  // Ejecutar en servidor local (tpv) registro de que ya se resto stock.
  console.log("entre en registrar restar stock ticket");
  var parametros = {
    pulsado: "RegistrarRestaStock",
    id_ticketst: id_ticketst,
    estado: estado,
    datos: datos,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "*********  Registros de stock en tpv de aquellos tickests que se resto en servidor **************",
      );
    },
    success: function (response) {
      console.log("Respuesta de registro resta de stock en tpv");
      var resultado = response;
    },
  });
}

function CambiarConfiguracion(e) {
  // @ Objetivo:
  // Cambiar el valor configuracion de impresion.
  console.log(e.name);
  var name = e.name;
  if (configuracion[name] === "Si") {
    configuracion[name] = "No";
  } else {
    configuracion[name] = "Si";
  }
  GuardarConfiguracion();
}

function CambiarSaltoCampo() {
  // @ Objetivo:
  // Cambiar el valor configuracion de impresion.
  var campo_seleccionado = document.getElementById("salto").value;
  configuracion.input_pordefecto = campo_seleccionado;

  GuardarConfiguracion();
}

function GuardarConfiguracion() {
  // Si llega aquí es porque cambio el valor de check impresion...
  // por lo que cambiamos el valor en configuracion.
  alert("Grabar configuracion");

  var parametros = {
    pulsado: "Grabar_configuracion",
    configuracion: configuracion,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log("*********  Grabando configuracion **************");
    },
    success: function (response) {
      console.log("Respuesta de grabar configuracion");
      var resultado = response;
    },
  });
}

function ActivarPrecioCIva(event, nfila) {
  // Objetivo:
  // Activar o Desactivar input de ultimo coste, para poder recalcular precio.
  // Cambiamo el nombre de la caja para no cambiar el coste_ultimo en post.
  console.log(event.target);
  $("#precioCIva_" + nfila).removeAttr("readonly", "");
}
function bloquearCajaProveedor(caja) {
  // Objetivo es poner solo lecturar la cja input
  console.log("Poner solo lectura " + caja.name_cja);
  $("#" + caja.name_cja).attr("readonly", "true");
}

function comprobarNumero(valor) {
  // Objetivo validar un numero decimal tanto positivo , como negativo.
  var RE = /^\-?\d*\.?\d*$/;
  console.log(typeof valor);
  if (typeof valor === "string") {
    if (valor.substr(-10, 1) === "0") {
      if (valor.substr(-10, 2) !== "0.") {
        // Comprobamos que el siguiente numero es . sino genera un error.
        return false;
      }
    }
  }
  if (RE.test(valor)) {
    return true;
  } else {
    return false;
  }
}

function cambioCliente(idTicket) {
  var id = $("#id_cliente").val();
  var parametros = {
    pulsado: "cambiarClienteTicketGuardado",
    id_ticketst: idTicket,
    idCliente: id,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "*********  MOdificar datos cliente en el tickets seleccionado **************",
      );
    },
    success: function (response) {
      console.log("Respuesta de modificar datos de clientes");
      var resultado = $.parseJSON(response);
      alert(resultado.mensaje);
    },
  });
}

function cambioFormaPago(idTicket) {
  var formaPago = $("#modoPago").val();
  var parametros = {
    pulsado: "cambiarFormaPagoTicketGuardado",
    id_ticketst: idTicket,
    formaPago: formaPago,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "*********  MOdificar datos cliente en el tickets seleccionado **************",
      );
    },
    success: function (response) {
      console.log("Respuesta de modificar datos de clientes");
      var resultado = $.parseJSON(response);
      alert(resultado.mensaje);
    },
  });
}

function mostrarCambioFormaPago() {
  // Mostramos en ticket cerrado la opcion cambiar forma pago
  $("#cambioFormaPago").show();
}

function configuracionBase() {
  // Abrimos modal de configuracion base para todos los usuarios.
  var parametros = {
    pulsado: "configuracionBase",
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log("******** estoy en configuracion base JS****************");
    },
    success: function (response) {
      console.log("Ojo:Abrimos modal de configuracion base.");
      var resultado = $.parseJSON(response);
      var HtmlConfiguracionBase = resultado.html; //$resultado['html'] de montaje html
      var titulo = "Configuracion Base ";
      abrirModal(titulo, HtmlConfiguracionBase);
    },
  });
}

function guardarXML() {
  // @Objetivo:
  // Guardar en un fichero XML los datos de configuración base de esta vista.
  // Los obtenemos a partir del id de cada input, que coincide con el nombre de la variable de configuración.
  // Dispositivos
  var impresion_ticket = $("#impresion_ticket").val();
  var impresora_ticket = $("#impresora_ticket").val();
  var corte_tickets = $("#corte_tickets").val();
  // Comportamiento
  var input_pordefecto = $("#input_pordefecto").val();
  var campo_peso = $("#campo_peso").val();
  var btn_familias = $("#btn_familias").val();

  // Incidencias
  var incidencias_mostrar_Select = $("#incidencias_mostrar_Select").val();
  var incidencias_usuario_Defecto = $("#incidencias_usuario_Defecto").val();

  $datos = {
    impresion_ticket: impresion_ticket,
    impresora_ticket: impresora_ticket,
    corte_tickets: corte_tickets,
    input_pordefecto: input_pordefecto,
    campo_peso: campo_peso,
    btn_familias: btn_familias,
    incidencias_mostrar_Select: incidencias_mostrar_Select,
    incidencias_usuario_Defecto: incidencias_usuario_Defecto,
  };

  var parametros = {
    pulsado: "guardarXML",
    datos: $datos,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "******** estoy en guardar XML de configuracion base JS****************",
      );
    },
    success: function (response) {
      console.log("Ojo:Respuesta de guardar XML de configuracion base.");
      var resultado = $.parseJSON(response);
      alert(resultado.mensaje);
      cerrarPopUp();
    },
  });
}
