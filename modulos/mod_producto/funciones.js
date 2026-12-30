$(function ()
    {
        $(".boton-regularizar").on("click", function (event) {
            event.stopPropagation();
            event.preventDefault();
            var data = $(event.currentTarget).data();
            RegularizarStock(data.idarticulo);
        });
        $("#stockcolocar").keyup(function (event) {
            var stock = $("#stockactual").val();
            var colocar = $("#stockcolocar").val();
            if (!isNaN(colocar)) {
                var final = parseFloat(colocar) - parseFloat(stock);
                $("#stocksumar").val(final);
            }
        });
        $("#stocksumar").keyup(function (event) {
            event.preventDefault();
            var stock = $("#stockactual").val();
            var sumar = $("#stocksumar").val();
            if (!isNaN(sumar)) {
                var final = parseFloat(sumar) + parseFloat(stock);
                $("#stockcolocar").val(final);
            }
        });
        $('#ventanaModal').on('shown.bs.modal', function() {
              //@Objetivo: llamar a la librería autocomplete
            $( ".familias" ).combobox({
                select : function(event, ui){
					var dedonde = $("#ProductoModalDedonde" ).val();
                    var idProducto= $( "#idProductoModal" ).val();

                    if(dedonde==='ListadoProductos'){
						var botonhtml='<button class="btn btn-primary"'
									+' onclick="guardarProductoFamilia('+ui.item.value+', '+idProducto
									+', '+"'"+dedonde+"'"+')">Guardar</button>';
                        $('#botonEnviar2').html(botonhtml);
                    }else{
						var botonhtml='<button class="btn btn-primary"'
									+' onclick="guardarProductoFamilia('+ui.item.value+', '+idProducto
									+')">Guardar</button>';
                         $('#botonEnviar').html(botonhtml);
                    }
                },
            });
            $( ".estados" ).combobox({
                select : function(event, ui){
                    var idProductos= $( "#idProductosModal" ).val();
                    var botonhtml='<button class="btn btn-primary" onclick="modificarEstadoProductos('+"'"+ui.item.value+"'"+', '+"'"+idProductos+"'"+')">Guardar</button>';
                    $('#botonEnviarEstados').html(botonhtml);
                },
            });
        });
        //@Objetivo: llamar a la librería autocomplete
        if( $("select").hasClass("familiasLista")){
            $( ".familiasLista" ).combobox({
                select : function(event, ui){
                    //~ var idProducto= $( "#idProductoModal" ).val();
                     var botonhtml='<a class="btn btn-primary" onclick="buscarProductosFamilia('+ui.item.value+')">Buscar</a>';
                   $('#botonEnviar').html(botonhtml);
                },
            });
            $( ".proveedoresLista" ).combobox({
                select : function(event, ui){
                    //~ var idProducto= $( "#idProductoModal" ).val();
                     var botonhtml='<a class="btn btn-primary" onclick="buscarProductosProveedor('+ui.item.value+')">Buscar</a>';
                   $('#botonEnviarPro').html(botonhtml);
                },
            });
        }
        $( "#toggle" ).on( "click", function()
        {
            $( "#combobox" ).toggle();
        });
    }
);

//recogemos valor de la caja de busqueda que tenemos en Listado tickets o productos
function BuscarProducto (){
	$(document).ready(function()
	{
		// Lo ideal sería identificar palabras..
		// de momento solo una palabra..
		NuevoValorBuscar = $('input[name=buscar').val();
		NuevoValorBuscar = $.trim(NuevoValorBuscar);
		if (NuevoValorBuscar !== ''){
			BProductos= NuevoValorBuscar;
			console.log('Filtro:'+BProductos);
		} else {
			alert (' Debes poner algun texto ');
			BProductos = '';
		}
		return;
	});
}

function BuscarProveedor (dedonde,busqueda=''){
	// @ Objetivo:
	// Obtener caja de busqueda de Proveedor y abrir modal con caja de busqueda de proveedor para añadir un proveedor.
	// @ Parametro:
	// 	 dedonde -> Indicamos quien ejecuta funcion: popup , o productos ( link),
	// 	 busqueda-> Si viene de productos (link) no lo tiene valor, sino si.
	// --  Ahora obtengo un array con los idsProveedores que tiene añadido al producto, ya que hacer falta -- //
	idsProveedores = obtenerIdsProveedores();
	// -- Montamos parametros -- //
	var parametros = {
		"pulsado"    	: 'HtmlCajaBuscarProveedor',
		"dedonde"	 	: dedonde,
		"busqueda"		: busqueda,
		"idsProveedores": idsProveedores
	};
	// -- Enviamos datos por Ajax -- //
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
			console.log('*********  Obteniendo html de cajabuscarproveedor  ****************');
		},
		success    :  function (response) {
			console.log('Repuesta de Obtener HTML de cajabuscarproveedor');
			var resultado =  $.parseJSON(response);
			var titulo = 'Buscar Proveedor Nuevo para este producto'
			var contenido = resultado['html'];
			abrirModal(titulo,contenido);
			focusAlLanzarModal('cajaBusquedaproveedor');
		}
	});
}


function metodoClick(pulsado,adonde){
	// @ Objetivo:
	//  Controlas los click en listadoproductos.
	// @ parametros:
	//     adonde : a donde quiero ir o donde quiero permanecer: ListaTickets, ListaProductos..
	console.log("Inicimos switch de control pulsar");
	switch(pulsado) {
		case 'VerProducto':
			// Cargamos variable global ar checkID = [];
			VerIdSeleccionado ();
			if (checkID.length >1 || checkID.length=== 0) {
				alert ('Que items tienes seleccionados? \n Solo puedes tener uno seleccionado');
				return
			}
			// Ahora redireccionamos
			window.location.href = './'+adonde+'.php?id='+checkID[0];
        break;

		case 'EtiquetasCodBarras':
			// Cargamos variable global ar checkID = [];
			 VerIdSeleccionado ();
			if (checkID.length >1 || checkID.length=== 0) {
				alert ('Que items tienes seleccionados? \n Solo puedes tener uno seleccionado');
				return
			}
			// Ahora redireccionamos
			window.location.href = './../mod_etiquetado/'+adonde+'.php?idProducto='+checkID[0];
        break;

		case 'AgregarProducto':
			console.log('entro en agregar producto');
			window.location.href = './producto.php';
        break;

		case 'NuevaBusqueda':
			// Obtenemos puesto en input de Buscar
			BuscarProducto ();
			// Ahora redireccionamos
			if (BProductos !== ''){
				window.location.href = './'+adonde+'.php?buscar='+BProductos;
			} else {
				// volvemos sin mas..
				return;
			}
        break;
	 }
}

function agregoCodBarrasVacio(contNuevo){
	//ajax
	// @ Objetivo
	//agrego campo codigo barras vacio en html
	var tablaC=document.getElementById("tcodigo");
	var cont=tablaC.childElementCount;

	var parametros = {
		"pulsado"    : 'HtmlCodigoBarrasVacio',
		"filas": cont
	};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
			console.log('*********  Obteniendo html de codBarras vacio  ****************');
		},
		success    :  function (response) {
			console.log('Repuesta de Obtener HTML linea de FUNCION -> agregoCodBarrasVacio');
			var resultado =  $.parseJSON(response);
			var nuevafila = resultado['html'];
			$("#tcodigo").prepend(nuevafila);
		}
	});
}

function controlCodBarras(caja){
	// Objetivo
	// Controlar si el codigo de barras es correcto.
	// De momento solo controlo que si existe hace una advertencia.
	validarEntradaNombre(caja); // Limpiamos codigo de "
	var codb = caja.darValor();
	// Ahora debería comprobar si existe este codigo barras en este producto.
	 $('#tcodigo').find(':input').each(function (id){
		var stringId='codBarras_'+id;
		if ( stringId !== caja.id_input){
			// Evitamos que no repita el mismo codigo barras en el mismo producto.
			if ($('#codBarras_'+id).val() === codb){
				console.log($('#codBarras_'+id).val());
				console.log(codb);
				alert ('No puedes repetir el mismo codbarras en el mismo producto');
				$('#'+caja.id_input).val('');
			}
		}
	});
	var parametros = {
		"pulsado"    : 'ComprobarSiExisteCodbarras',
		"codBarras": codb
	};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
			console.log('*********  Comprobamos si existe ese codbarras en algún producto  ****************');
		},
		success    :  function (response) {
			console.log('Respuesta de comprobación si existe ese codbarras');
			var resultado =  $.parseJSON(response);
			var msj='';
			resultado.Items.forEach(function (item){
				if (item.idArticulo !== producto.idArticulo){
					msj = 'Existe este codbarras en ';
				}
			});
			if  (msj !==''){
				alert(msj+resultado.NItems+ " productos. \n Estas segura que quiere añadirlo.")	;
			}
		}
	});
}


function anular(e) {
    // Objetivo:
    // Evitar recargar el formulario al pulsar intro, ya que sino lo recarga.
    // [NO COMPRENDO]
    // No se porque pero lo hace...
    tecla = (document.all) ? e.keyCode : e.which;
    return (tecla != 13);
}

function recalcularPrecioSegunCosteBeneficio (caja){
	// @ Objetivo
	// Recalcular precio de PVP sin iva y con iva, segun ultimo coste y beneficio.
	// Obtenemos el iva que selecciono.
	console.log('RecalculoPreciosSegunCosteBeneficio');
	var iva = obtenerIva();
	var coste = parseFloat($( "#coste" ).val());
	var beneficio = parseFloat($( "#beneficio" ).val());
	if (beneficio >0 ){
		// No puedo dividir entre 0
		beneficio = beneficio/100;
	}
	var precioSiva = coste+(coste*beneficio);
	var precioCiva = precioSiva+(precioSiva*iva);
	// Ahora cambiamos los datos en input.
	destacarCambioCaja('pvpSiva');
	destacarCambioCaja('pvpCiva');
	$('#pvpSiva').val(precioSiva.toFixed(2));
	$('#pvpCiva').val(precioCiva.toFixed(2));
}

function destacarCambioCaja(idcaja){
	$("#"+idcaja).css("outline-style","solid");
	$("#"+idcaja).css("outline-color","coral");
	$("#"+idcaja).animate({
			"opacity": "0.3"
		 },2000);
	t = setTimeout(volverMostrar,2000,idcaja);
}

function volverMostrar(idcaja){
	console.log('Entro volver mostrar');
	$("#"+idcaja).animate({
			"opacity": "1"
		 },1000);
	$("#"+idcaja).css("outline-color","transparent")
}

function recalcularPvp(dedonde){
	// @ Objetivo:
	// Recalcular precio s/iva y precio c/iva segun los datos que tengan las cjas y de donde venga.
	// @ Parametros:
	//  dedonde = (string) id_input.
	// Obtenemos iva ( deberías ser funcion)
	var iva = obtenerIva();
	if (dedonde === 'pvpSiva'){
		var precioSiva = parseFloat($('#pvpSiva').val(),2);
		var precioCiva = precioSiva+(precioSiva*iva);
		// Ahora destacamos los input que cambiamos.
		destacarCambioCaja('pvpCiva');
	} else {
		var precioCiva = parseFloat($('#pvpCiva').val(),2);
		iva = iva +1;
		var precioSiva = precioCiva/iva;
		// Ahora destacamos los input que cambiamos
		destacarCambioCaja('pvpSiva');
	}
	//~ // Ahora cambiamos los datos en input.
	$('#pvpSiva').val(precioSiva.toFixed(2));
	$('#pvpCiva').val(precioCiva.toFixed(2));
}

function obtenerIva(){
	// @ Objetivo
	// Obtener el iva a aplicar según el que tengamos seleccionado.
	var id_iva=$( "#idIva option:selected" ).val();
	var iva = 0;
	ivas.forEach(function(element){
		if (element.idIva === id_iva){
			iva = parseFloat(element.iva,2);
		}
	});
	if (iva >0){
		// No puedo dividir entre 0
		iva = iva/100;
	}
	return iva;
}

function obtenerIdsProveedores(){
	// Objetivo:
	// Obtener ids de los proveedores que tiene ya asignado el producto o que se añadieron ya...
	// por eso utilizamos los valores de los inputs y no los valores de variable proveedor.
	var idsProveedores= [];
	$('.idProveedor').each(function(){
		idsProveedores.push($(this).val());
	});
	return idsProveedores;
}

function AnhadirCodbarras(){
	// @ Objetivo
	// Añadir una caja de codbarras, pero solo si las que hay tiene valor, sino no añade.
	// Contamos los tr que hay body tcodigo
	var num_tr = $('#tcodigo>tbody>tr').length;
	var vacio = 'No';
	var trComprobar;
	for (i = 0; i <= num_tr; i++) {
		// Comprobamos que input codbarras tenga valor, sino tiene no creamos tr con input.
		trComprobar =document.getElementById("codBarras_"+i);
		if (document.body.contains(trComprobar)){
			var valor = $('#codBarras_'+i).val() ;
			if ( valor.length === 0){
				vacio = 'Si';
			}
		}
	}
	// Solo continuamos si vacio es No, ya que sino hay una caja codBarras vacio.
	if (vacio === 'No'){
		var parametros = {
		"pulsado"    : 'HtmlLineaCodigoBarras',
		"fila": num_tr
		};
		$.ajax({
			data       : parametros,
			url        : 'tareas.php',
			type       : 'post',
			beforeSend : function () {
				console.log('*********  Obteniendo html linea de codBarras  ****************');
			},
			success    :  function (response) {
				console.log('******  Respuesta de html lineas de codBarras *********');
				var resultado =  $.parseJSON(response);
				var nuevafila = resultado['html'];
				$("#tcodigo>tbody").prepend(nuevafila);
			}
		});
	}
}

function GuardarConfiguracion(obj){
	// Si llega aquí es porque cambio el valor de check impresion...
	// tenemos que tomar los valores configuracion para enviarlos y cambiarlos.
	if ($(obj).val() === 'Si'){
		$(obj).val('No');
	} else {
		$(obj).val('Si');
	}
	var valor= $(obj).val();
	var nombre = $(obj).attr("name");
	CambiarConfiguracionMostrarLista(valor,nombre); // Cambiamos el valor de la configuracion
	// Ahora ejecutamos el guardar la configuracion.. pero esperamos un segundo por si tarda en hacer CambiarConfiguracionMostrarListado.
	setTimeout(AjaxGuardarConfiguracion,500);
	// Recuerda que refrescar tiene que ser despues del cambio configuracion... asi ponemos 1000
	setTimeout(refresh,1000);
}
function AjaxGuardarConfiguracion(){
	// Objetivo:
	// Guardar configuracion de usuario y modulo.
	var parametros = {
		"pulsado"    		: 'Grabar_configuracion',
		"configuracion"		: configuracion,
	};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
		console.log('*********  Grabando configuracion **************');
		},
		success    :  function (response) {
				console.log('Respuesta de grabar configuracion');
				// var resultado = $.parseJSON(response);
				var resultado = response;
				return resultado ;
			}
    });
}

function CambiarConfiguracionMostrarLista(valor,nombre){
	// Ahora cambiamos el valor configuracion.
	console.log(valor,nombre)
	configuracion.mostrar_lista.forEach(function(element) {
		if (element.nombre === nombre){
			element.valor=valor;
		}
	});
}

function CambiarConfiguracionBuscar_default(nombre){
	// Ahora cambiamos el valor configuracion.
	configuracion.mostrar_lista.forEach(function(element) {
		if (element.nombre === nombre){
			// Creo propiedad buscar_default.
			element.buscar_default='Si';
		} else {
			// A todos los demas elimino propiedad
			delete element.buscar_default;
		}
	});
}


function GuardarBusqueda(event){
	// @ Objetivo :
	// Guardar el campo el que se busca en la configuracion del usuario y del modulo.
	// @ Parametro:
	// 		event-> Es select....
	var campo =  event.target.value;
	CambiarConfiguracionBuscar_default(campo);
	// Ahora ejecutamos el guardar la configuracion.. pero esperamos un segundo por si tarda en hacer CambiarConfiguracionBuscar_default.
	var respuesta = setTimeout(AjaxGuardarConfiguracion,500);
	// Limpiamo la cja de busqueda, ya que cambiamos la  busqueda.
	$('input:text[name=buscar]').val("");
}

function GuardarFiltroEstado(event){
	// @ Objetivo :
	// Guardar el campo el que se busca en la configuracion del usuario y del modulo.
	// @ Parametro:
	// 		event-> Es select....
	console.log("GuardarFiltroEstado");
    if (event.target.value !== 'Sin Filtrar'){
        configuracion.estado_filtro = event.target.value;
    } else {
        delete configuracion.estado_filtro;
    }
    // Ahora creamos grabamos configuracion en usuario
    AjaxGuardarConfiguracion();
    // Redireccionamos
    setTimeout(refresh,500);
}

function refresh() {
	// Funcion para recargar pagina.
	location.reload(true);
}

function desActivarCoste(event){
	// Objetivo:
	// Activar o Desactivar input de ultimo coste, para poder recalcular precio.
	// Cambiamo el nombre de la caja para no cambiar el coste_ultimo en post.
	console.log(event.target);
	$('#coste').removeAttr('readonly', '');
}

function desActivarCajasProveedor(obj){
	// Objetivo:
	// Activar o Desactivar cjas de input proveedores coste.
	// Obtenemos el id del proveedor.
	var idInput= obj.id;
	var id_prov = idInput.substr(15, 4);
	// Cambiamos
	$('#prov_coste_'+ id_prov).removeAttr('readonly', '');
	$('#prov_cref_'+ id_prov).removeAttr('readonly', '');
	// Añadimos funcion a input de control de datos.
	$('#prov_coste_'+ id_prov).attr('onkeydown',"controlEventos(event)");
	$('#check_pro_'+ id_prov).removeAttr('disabled', '');
	$('#check_pro_'+ id_prov).removeAttr('readonly', '');
	$('#check_pro_'+ id_prov).attr('onclick', "cambioEstadoProvPrincipal(this)");
}
function bloquearCajaProveedor(caja){
	// Objetivo es poner solo lecturar la cja input
	console.log('Poner solo lectura '+caja.name_cja);
	$('#'+ caja.name_cja).attr('readonly', "true");
}

function cambioEstadoProvPrincipal(obj){
	// Objetivo:
	// Comprobar si cambio estado check de proveedor, si lo marco , desmarca el resto proveedores.
	// Solo puede haber un proveedor principal.
	var check = $('#'+obj.id).prop('checked')

	if (check === true){
		// Comprobamos si hay alguno marcado , entonces lo desmarcamos.
		var checks_pro = $("input:checkbox[name=check_pro]:checkbox");
		console.log(checks_pro.length);
		for (i = 0; i < checks_pro.length; i++) {
			if ( obj.id !== checks_pro[i].id ){
				console.log(checks_pro[i].id+$("#"+checks_pro[i].id).prop('checked'));
				$('#'+checks_pro[i].id).removeAttr('checked', '');
			}
		}
	}
}


function comprobarNumero(valor){
	// Objetivo validar un numero decimal tanto positivo , como negativo.
	var RE = /^\-?\d*\.?\d*$/;
    if (RE.test(valor)) {
        return true;
    } else {
        return false;
    }
}

function mensajeImprimir(id, dedonde){
	var mensaje = confirm("¿Quieres imprimir los precios?");
	if (mensaje) {
		imprimir(id, dedonde);
    } else {
        // Volvemos a albaranes,ya que se ejecuto desde ahi.
		location.href="../mod_compras/albaranesListado.php";
    }
}
function imprimir(id, dedonde){
	var mensaje = 'KO';
	if (typeof comunicacionBalanzas !== 'undefined'){
		mensaje = comunicacionBalanzas;
	};
	var parametros = {
		"pulsado"    		: 'imprimir',
		"dedonde"			:dedonde,
		"id"				:id,
		"mensaje"			:mensaje
	};
		$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
		console.log('*********  Modificando imprimir   **************');
		},
		success    :  function (response) {
				console.log('Respuesta de eliminar costes ');
				 var resultado = $.parseJSON(response);
				 window.open(resultado.fichero);
				// Volvemos a albaranes ya que se ejecuto desde ahi.
				location.href="../mod_compras/albaranesListado.php";

		}
	});
}

function imprimirEtiquetas(dedonde){
	var idProductos =TfObtenerCheck('checkSelect'); // funcion de lib/js/tpvfox.js
    var tamano=$("#tamanhos option:selected").val();
	var teclaOReferencia = $("#teclaOReferencia option:selected").val();
    var inputs_cantidades = TfObtenerObjetos('cantidadEtiquetas');
    var productos = [];
    // Ahora mostamos productos con id y valores de cantidad de etiquetas.
    inputs_cantidades.each(function(){
        var idArticulo = this.dataset.idarticulo;
        var index = idProductos.findIndex(id => id === idArticulo);
        if (index >=0 ){
            // Es que existe ese idArticulo en idProductos (esta seleccionado), por lo que montamos array
            console.log(idArticulo+' '+this.value);
            var producto = new Object();
            producto.idArticulo = idArticulo;
            producto.numEtiquetas =this.value;
            productos.push(producto);
        }
    });
    console.log(productos);

	var parametros = {
		"pulsado"    		: 'imprimirEtiquetas',
		"dedonde"			:dedonde,
		"tamano"			:tamano,
		"teclaOReferencia"	:teclaOReferencia,
		"productos"			:JSON.stringify(productos)
	};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
		console.log('*********  Modificando eliminar costes  **************');
		},
		success    :  function (response) {
				console.log('Respuesta de eliminar costes ');
				 var resultado = $.parseJSON(response);
				 console.log(resultado);
				 window.open(resultado['fichero']);

		}
	});
}

function validarEntradaNombre(caja){
	// Objetivo:
	// Eliminar caracteres extraños para evitar errores
	cadena = caja.darValor();
	cadena = cadena.replace('"', '');
	$('#'+caja.id_input).val(cadena);
}

function seleccionProveedor(dedonde,idproveedor){
	if (dedonde === 'hojaConteo') {
		// Desde la hoja de conteo, el proveedor elegido añade sus productos a la hoja.
		cerrarPopUp();
		anadirProveedorHojaConteo(idproveedor);
		return;
	}
	console.log('Estoy en seleccionar nuevo proveedor para producto:'+producto.idArticulo);
	var parametros = {
		"pulsado" 		: 'obtenerCostesProveedor',
		"idProveedor"	: idproveedor,
		"idProducto"	: producto.idArticulo
	}
	$.ajax({
		data 		: parametros,
		url 		: 'tareas.php',
		type 		: 'post',
		beforeSend	:function () {
		console.log('*********  Obtener datos de proveedor y coste  **************');
		},
		success    :  function (response) {
				console.log('Respuesta de eObtener datos de proveedor y coste ');
				// Cerramos modal..
				cerrarPopUp();
				var resultado = $.parseJSON(response);
				if (resultado.error){
					alert (' Hubo un error al obtener los datos del proveedor ');
				} else {
					var nuevo_proveedor = resultado.htmlFilaProveedor;
					$("#tproveedor").prepend(nuevo_proveedor);
				}
		}
	});
}

function selecionarItemProducto(id, dedonde="", seleccionar=""){
	// @ Objetivo:
	// 		Al seleccionar un check comprueba si existes productos_seleccionado de session.
	//	si existe lo elimina y si no lo añade.
	//  [NOTA] : Se utiliza en varias vistas (listadoproductos y listado etiquetas
	// @ Parametros:
	// 		id -> (int) Id producto
	//		dedonde-> la vista Listaproductos o Lista etiquetas.
	// @ Devuelve:
	// 		El numero de productos que tiene seleccionados
	// En la vista LISTAETIQUETAS sino quedan productos seleccionado , lleva LISTAPRODUCTOS.
	var parametros = {
		"pulsado"    	: 'productosSesion',
		"id"			:id,
        "seleccionar": seleccionar
	};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
		console.log('********* Añado o Elimino de producto_seleccionado a session  **************');
		},
		success    :  function (response) {
				console.log('Respuesta de añadir o eliminad productos seleccionados');
				var resultado = $.parseJSON(response);
				if(resultado.Nitems===0){
					if(dedonde=="listaProductos"){
						$(".productos_seleccionados").css("display", "none");
						location.href="ListaProductos.php";
					}
                }else{
					if(dedonde=="listaProductos"){
						$(".productos_seleccionados").css("display", "block");
						$(".textoCantidad").html(resultado.Nitems);
					}else{
                        if(seleccionar==""){
                            location.href=dedonde+".php";
                        }
					}
				}
                $("#checkSeleccion").prop( "checked", false );
        }
	});
}


function UnProductoClick(id){
	// @ Objetivo:
	// Hizo click en id o Nombre de producto, por lo que lo mostramos.
	window.location.href = './producto.php?id='+id;
}

function filtrarSeleccionProductos(){
	// @Objetivo:
	// Hizo click en filtrar productos seleccionados por lo que
	configuracion.filtro.valor='Si';
	AjaxGuardarConfiguracion();
	//location.href="ListaProductos.php";
	setTimeout(refresh,500);
}

function mover_up(fila,prefijo){
	var d_focus = prefijo+fila;
	ponerSelect(d_focus);
}

function mover_down(fila,prefijo){
	var d_focus = prefijo+fila;
	ponerSelect(d_focus);
}

function ponerSelect (destino_focus){
	// @ Objetivo:
	// 	Poner focus a donde nos indique el parametro, que debe ser id queremos apuntar.
	setTimeout(function() {   //pongo un tiempo de focus ya que sino no funciona correctamente
		jQuery('#'+destino_focus.toString()).select();
	}, 50);
}

function comprobarReferencia(){
		var referencia=$("#referencia").val();
		var parametros = {
		"pulsado"    	: 'comprobarReferencia',
		"referencia"	: referencia
		};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
        type       : 'post',
		beforeSend : function () {
		console.log('*********  Envio para comprobar la referencia escrita en el producto  **************');
		},
		success    :  function (response) {
				console.log('Respuesta de comprobar la referencia escrita en el producto ');
				var resultado = $.parseJSON(response);
				if(resultado.error){
					alert("Error de SQL: "+resultado.error+" "+resultado.consulta);
				}else{
					if(resultado!=""){
						alert("Ojo Esa referencia de producto ya está registrada");
                    }
				}
		}
	});
}

function RegularizarStock(idarticulo) {
    var parametros = {
		"pulsado"    	: 'datosRegularizar',
		"idarticulo"	: idarticulo
		};
    $.ajax({
		data       : parametros,
		url        : 'tareas.php',
        type       : 'post',
		beforeSend : function () {
		console.log('*********  Envio para obtener html para modal de regularizacion  **************');
		},
        success    :  function (response) {
				console.log('Respuesta de obtner html formulario de regularizacion ');
				var resultado = JSON.parse(response);
				if(resultado.error){
					alert("Error fue imposible obtener html para mostral modal");
				}else{
                    var titulo = 'Regularizacion de Stock ';
                    abrirModal(titulo,resultado.html);
				}
		}
    });
}

function grabarRegularizacion() {
    // Cerrar modal
    var parametros = {
		"pulsado"    	: 'grabarRegularizacion',
		"idarticulo"	: $('#articuloid').val(),
        "stockReal"     : $('#stockcolocar').val()
		};
    $.ajax({
		data       : parametros,
		url        : 'tareas.php',
        type       : 'post',
		beforeSend : function () {
            console.log('*********  Envio para grabar regularizacion  **************');
		},
        success    :  function (response) {
			console.log('Respuesta de comprobar la referencia escrita en el producto ');
			var resultado = JSON.parse(response);
			if(resultado.error){
				alert("Error al grabar regularizacion");
			}else{
                var titulo = 'Respuesta grabar regularizacion';
                abrirModal(titulo,resultado.html);
                // Al cerrar ventana, recargamos.
                $('#ventanaModal').on('hidden.bs.modal', function (e) {
                      location.reload();
                    })
			}
		}
    });
}

function modalFamiliaProducto(idProducto,dedonde=''){
    // @ Objetivo:
    // Abril modal con combox autocomplete para seleccionar familia y luego poder guardar esa familia
    // en uno o varios productos.
    // @ parametros:
    // idproducto -> 0 , puede ser nuevo o los producto que tengamos seleccionado en Session.
	// dedonde-> No indica si viene de listado o ficha de producto.

    var parametros = {
        pulsado: 'modalFamiliaProducto',
        idProducto: idProducto,
		dedonde: dedonde
    }
    $.ajax({
		data       : parametros,
		url        : 'tareas.php',
        type       : 'post',
		beforeSend : function () {
		console.log('********* envio para mostrar el modal de añadir familia **************');
		},
		success    :  function (response) {
				console.log('Respuesta de mostrar modal de añadir producto a familia ');
				var resultado = $.parseJSON(response);
				if (dedonde==='ListadoProductos'){
					var titulo = 'Añadir familia a todos los seleccionados';
				}else {
					var titulo = 'Añadir familia '+idProducto;
				}
                abrirModal(titulo,resultado.html);
				setTimeout(function(){
                        $( ".custom-combobox-input" ).focus();

                },3000);
		}
	});
}
function modalEstadoProductos(){
     var parametros = {
        pulsado: 'modalEstadoProductos'
    }
      $.ajax({
		data       : parametros,
		url        : 'tareas.php',
        type       : 'post',
		beforeSend : function () {
		console.log('********* envio para mostrar el modal de modificar estado productos **************');
		},
		success    :  function (response) {
				console.log('Respuesta de mostrar modal de modificar estado productos ');
				var resultado = $.parseJSON(response);
				var titulo = 'Cambio de estado de productos';
                abrirModal(titulo,resultado.html);
                $( ".custom-combobox-input" ).focus();
		}
	});
}

function modificarEstadoProductos(estado, productos){
    var parametros = {
        pulsado: 'cambiarEstadoProductos',
        estado: estado,
        productos:productos
    }
    $.ajax({
		data       : parametros,
		url        : 'tareas.php',
        type       : 'post',
		beforeSend : function () {
		console.log('********* envio para cambiar el estado a los productos de sesion **************');
		},
		success    :  function (response) {
				console.log('Respuesta de cambiar el estado a los productos de sesion ');
				var resultado = $.parseJSON(response);
				console.log(resultado);
                if(resultado['consulta']['Consulta']['error']){
                    alert(resultado['consulta']['Consulta']['consulta']);
                }else{
                    cerrarPopUp();
                    location.reload(true);
                }
		}
	});
}

function guardarProductoFamilia(idfamilia, idProducto,dedonde=''){
    var parametros = {
        pulsado: 'guardarFamiliaProductos',
        idfamilia:idfamilia,
        idProducto:idProducto,
		dedonde:dedonde
    }
    $.ajax({
		data       : parametros,
		url        : 'tareas.php',
        type       : 'post',
		beforeSend : function () {
		console.log('********* envio para guardar el registro de productos familia **************');
		},
		success    :  function (response) {
				console.log('Respuesta de guardar el registro de productos familia');
                var resultado = $.parseJSON(response);
				console.log(resultado);
                if(dedonde=='ListadoProductos'){
                    if(resultado.productosEnFamilia.length>0){
                       alert("Producto que YA ESTABAN : "+JSON.stringify(resultado.productosEnFamilia));
                    }
                    if(resultado.error){
                        alert(resultado.error);
                    }
                    alert("Productos guardados en familia: "+resultado.contadorProductos );
                    cerrarPopUp();
                    // No hace falta que utilicemos evento modal para recargar.
                    location.reload();
                }else{
                    if(resultado.error==1){
                        alert("No puedes añadir esa familia al producto ya que ya está añadida");
                    }else{
                          cerrarPopUp();
                          var nuevafila = resultado['html'];
                        $("#tfamilias").prepend(nuevafila);
                    }
                }
		}
	});
}
function buscarProductosFamilia(idFamilia){

        var parametros = {
            pulsado: 'buscarProductosDeFamilia',
            idfamilia:idFamilia
        }
        $.ajax({
            data       : parametros,
            url        : 'tareas.php',
            type       : 'post',
            beforeSend : function () {
            console.log('********* envio para buscar los productos de las familias **************');
            },
            success    :  function (response) {
                    console.log('Respuesta de buscar productos de la familia');
                    var resultado = $.parseJSON(response);
                    productos=resultado['Productos'];
                    console.log(productos.length);
                    if (productos.length > 0){
                       for(i=0;i<productos.length; i++){
                           selecionarItemProducto(productos[i], "listaProductos");
                           $("#botonEnviar").hide();
                       }
                    } else {
                        alert('Esta familia no tiene productos, busca en los hijos, si tiene');
                        refresh();
                    }
            }
        });
}

function buscarProductosProveedor(idProveedor){
      var parametros = {
            pulsado: 'buscarProductosProveedor',
            idProveedor:idProveedor
        }
        $.ajax({
            data       : parametros,
            url        : 'tareas.php',
            type       : 'post',
            beforeSend : function () {
            console.log('********* envio para buscar los productos de un proveedor **************');
            },
            success    :  function (response) {
                    console.log('Respuesta de buscar productos de un proveedor');
                    var resultado = $.parseJSON(response);
                    productos=resultado['Productos'];
                    if (productos.length > 0){
                       for(i=0;i<productos.length; i++){
                           selecionarItemProducto(productos[i], "listaProductos");
                       }
                    } else {
                        alert('Esta proveedor no tiene productos, busca en los hijos, si tiene');
                        refresh();
                    }
            }
        });
}

function EliminarHistorico(idHistorico, e){
   var mensaje = confirm("¿Estás seguro que quieres eliminar este registro de historico?");
	if (mensaje) {
        var parametros = {
            pulsado: 'eliminarHistorico',
            idHistorico:idHistorico
        }
        $.ajax({
                data       : parametros,
                url        : 'tareas.php',
                type       : 'post',
                beforeSend : function () {
                   console.log('********* eliminar registro indicado de historico precio **************');
                },
                success    :  function (response)
                {
                   console.log('Respuesta de eliminar historico precio');

                   var resultado = $.parseJSON(response);
                   console.log (resultado);
                   //QUEDA ELIMINAR LINEA
                   if(resultado.error==0){
                       alert("Error de sql: "+resultado.consulta);
                   }else{
                            eliminarTR(e);

                   }
                }
            });
    }
}
function EliminarRefProveedor(e){
    // Informamos de los que vamos hacer
    var opcion =confirm("Vas eliminar la referencia del proveedor "+e.id.substring(16)+" del producto con id:"+producto.idArticulo);
    if (opcion == true) {
        // Solo ejecutamos si el usuario pulsa aceptar
        var parametros = {
            pulsado: 'eliminarRefProveedor',
            idProveedor:e.id.substring(16),
            idArticulo:producto.idArticulo
        }
        $.ajax({
            data       : parametros,
            url        : 'tareas.php',
            type       : 'post',
            beforeSend : function () {
            console.log('********* Eliminar referencia de un proveedor en la tabla articulosProveedores **************');
            },
            success    :  function (response) {
               console.log('Respuesta de eliminar referencia proveedor de un articulo');
               var resultado = $.parseJSON(response);
               console.log (resultado);
               //QUEDA ELIMINAR LINEA
               if(resultado.error==0){
                   alert("Error de sql: "+resultado.consulta);
               }else{
                    eliminarTR(e);
               }
            }
        });
	}
}

function EliminarReferenciaTienda(idCruce,e){
    var mensaje = confirm("¿Estás seguro que quieres eliminar este la relacion de este producto entre  esta tienda?");
	if (mensaje) {
    var parametros = {
        pulsado: 'eliminarReferenciaTienda',
        idCruce:idCruce
    }
     $.ajax({
            data       : parametros,
            url        : 'tareas.php',
            type       : 'post',
            beforeSend : function () {
            console.log('********* eliminar registro indicado de historico precio **************');
            },
            success    :  function (response) {
                    console.log('Respuesta de eliminar historico precio');
                    var resultado = $.parseJSON(response);
                   //QUEDA ELIMINAR LINEA
                   if(resultado.error==0){
                       alert("Error de sql: "+resultado.consulta);
                   }else{
                        eliminarTR(e);

                   }
            }
        });
    }
}
function EliminarReferenciaBalanza(id,e){
    var mensaje = confirm("¿Estás seguro que quieres eliminar la referencia de la balanza a este producto?");
	if (mensaje) {
    var parametros = {
        pulsado: 'eliminarReferenciaBalanza',
        id:id
    }
     $.ajax({
            data       : parametros,
            url        : 'tareas.php',
            type       : 'post',
            beforeSend : function () {
            console.log('********* eliminar registro indicado de Referencia Balanza **************');
            },
            success    :  function (response) {
                    console.log('Respuesta de eliminar Referencia Balanza');
                    var resultado = $.parseJSON(response);
                   //QUEDA ELIMINAR LINEA
                   if(resultado.error==0){
                       alert("Error de sql: "+resultado.consulta);
                   }else{
                        eliminarTR(e);

                   }
            }
        });
    }
}

function cambiarEstadoRecalculo(idArticulo, dedonde, id, tipo, fila, accion){
    //~ Con esta funcion cambiamos estado en la tabal historico_precios,
    //~ segun desea la persona recalcula, es decir eliminar o retornar la lineas
    //~ accion puede ser eliminar o retorno
	var parametros = {
		"pulsado"    		: 'cambiarEstadoRecalculo',
		"idArticulo"		: idArticulo,
		"dedonde"			:dedonde,
		"id"				:id,
		"tipo"				:tipo,
        "accion"            :accion
	};

	console.log(parametros);
		$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
		console.log('*********  Modificando eliminar costes  **************');
		},
		success    :  function (response) {
				console.log('Respuesta de eliminar costes ');
                var resultado = $.parseJSON(response);
                if (resultado.accion == 'eliminar'){
                    var accion= 'retorno';
                    var icono = 'glyphicon-export';
                    $('#Row'+ fila).addClass("tachado");

                } else  {
                    var accion= 'eliminar';
                    var icono = 'glyphicon-trash';
                    $("#Row" + fila).removeClass('tachado');
                }
                $("#Row" + fila + " > .eliminar").html(`
                      <a onclick="cambiarEstadoRecalculo(${idArticulo}, '${dedonde}', ${id}, '${tipo}', ${fila}, '${accion}');">
                        <span class="glyphicon ${icono}"></span>
                      </a>
                    `);
		}
	});
}

function eliminarSeleccionProductos(){
	// @ Objetivo :
	// Eliminar todos los productos seleccionados. ( al pulsar ELiminar productos).
	console.log(configuracion);
		var parametros = {
		"pulsado"    	: 'eliminarSeleccion'
		};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
		console.log('*********  Eliminar seleccion de productos  **************');
		},
		success    :  function (response) {
				console.log('Respuesta de eliminar seleccion de productos ');
				// La configuracion la cambiamos ya que si esta como si filtrar , ya no .
				configuracion.filtro.valor='No';
				AjaxGuardarConfiguracion();
				location.href="ListaProductos.php";
        }
	});
}


function eliminarProductos(idTiendaWeb=0){
    // @ Objetivo:
    // Eliminar los productos seleccionados.
     var mensaje = confirm("¿Estás seguro que quieres eliminar los productos seleccionado?");
	if (mensaje) {
        // Muestra icono de mostrar rueda giratoria.
        $('.loader').show();
         var parametros = {
             idTiendaWeb: idTiendaWeb,
            pulsado: 'eliminarProductos'
        }
          $.ajax({
            data       : parametros,
            url        : 'tareas.php',
            type       : 'post',
            beforeSend : function () {
                console.log('********* eliminar productos **************');
            },
            success    :  function (response) {
                    console.log('Respuesta de eliminar productos');

                    var resultado = $.parseJSON(response);
                    // Oculta icono de mostrar rueda giratoria.
                    $('.loader').hide();
                    titulo = 'Resultado de eliminar productos';
                    abrirModal(titulo,resultado.html);
                    // En https://getbootstrap.com/docs/4.0/components/modal/#events
                    // indica que este evento se activa cuando el modal ha terminado de ocultarse al usuario
                    $('#ventanaModal').on('hidden.bs.modal', function (e) {
                      location.reload();
                    })
            }
        });
    }
}

function eliminarTR(e){
    // @ Objetivo :
    // Eliminar el código de barras . Busca los elementos a eliminar mediante DOM
    // Cuando encuentra el elemento TBODY elimina el hijo que le indicamos
	var padre=e.parentNode;
	var abuelo=padre.parentNode;
	var bisa=abuelo.parentNode;
	bisa.removeChild(abuelo);
}


function eliminarFamiliaProducto(e){
    eliminarTR(e);
}

function eliminarCodBarras(e){
    eliminarTR(e);

}

function obtenerEstadoProductoWeb(ids_productos,id_tiendaWeb){
    // Objetivo es obtener el estado de los productos que enviemos a la web.
    // @ Parametros:
    //      ids_productos = (array) ids de la los productos de tpv.
    //      id_web = (int) con el id de la tienda web.
	var parametros = {
		"pulsado"       : 'obtenerEstadoProductoWeb',
		"ids_productos" : ids_productos,
        "id_tiendaWeb"  : id_tiendaWeb
	};
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
			console.log('*********  Obteniendo Estado de productos de la web  ****************');
		},
		success    :  function (response) {
			console.log('Respuesta de Obtener Estado de productos de la web');
			var resultado =  $.parseJSON(response);
			resultado.forEach(function(producto) {
                // Los estado 0 son sin publicar.
                if (producto.estado === "1"){
                    $("#idProducto_estadoWeb_"+producto.idArticulo).removeClass( "icono_web despublicado" );
                    //~ console.log(producto.idArticulo);
                }
                if (producto.estado === "Error"){
                    $("#idProducto_estadoWeb_"+producto.idArticulo).removeClass('icono_web despublicado')
                    .addClass('icono_web error_estadoWeb') ;
                }
            });
		}
	});
}

function seleccionarTodo(){
    console.log("entre en seleccionar todo");
   for (i=1;i<41;i++){
       if($("#checkUsu"+i).val()>0){
            if( $("#checkUsuTodos").prop('checked') ) {
                $("#checkUsu"+i).prop( "checked", true );
                selecionarItemProducto($("#checkUsu"+i).val(), "listaProductos", "seleccionar");
            }else{
                selecionarItemProducto($("#checkUsu"+i).val(), "listaProductos", "NoSeleccionar");
                $("#checkUsu"+i).prop( "checked", false );
            }
        }
   }
}

function seleccionProductos(){
    if( $("#checkSeleccion").prop('checked') ) {
        filtrarSeleccionProductos();
        $("#checkSeleccion").prop( "checked", true );
    }else{
        console.log('Va entrar en buscar si check');
        configuracion.filtro.valor='No';
        AjaxGuardarConfiguracion();
        $("#checkSeleccion").prop( "checked", false );
    }
}

function obtenerFechas(){
    // Objetivo :
    // Obtener las fechas de inicio y final que hay en cajas de las vistas mayor
    // Devuelve fechas en array
    if ( $("#fecha_inicio").val() > $("#fecha_final").val()){
        alert("La fecha inicio no puede ser mayor que la fecha final");
        return;
    }
    Fechas = [ $("#fecha_inicio").val(), $("#fecha_final").val()];
    console.log(Fechas);
    return Fechas;

}

function redirecionarMayor(idArticulo,adonde){
    // Objetivo:
    // El objetivo es redireccionar a la vista de Mayor o generar el informe
    // Obtenemos Fechas de cajas:
    Fechas = obtenerFechas();
    stock = $("#stkini"+idArticulo).val();
    if (adonde === 'DetalleMayor'){
        var href ="./DetalleMayor.php?idArticulo="+idArticulo+"&fecha_inicial="+Fechas[0]+"&fecha_final="+Fechas[1]+'&stock='+stock;
        window.open(href,'_blank')
    }

}

// ---------------------------------------------------------------------------
// La hoja de conteo
// ---------------------------------------------------------------------------

var peticionHojaConteoEnCurso = false;

function peticionHojaConteo(parametros, alTerminar) {
	// @ Objetivo: enviar una orden de la hoja de conteo y, si va bien, seguir; si no, decir por qué
	// Mientras una orden está en camino no se manda otra: un doble clic no repite el guardado
	if (peticionHojaConteoEnCurso) {
		console.log('Hoja de conteo: hay una orden en camino, se ignora ' + parametros.pulsado);
		return;
	}
	peticionHojaConteoEnCurso = true;
	console.log('Hoja de conteo: ' + parametros.pulsado);
	$.ajax({
		data: parametros,
		url: 'tareas.php',
		type: 'post',
		success: function (response) {
			peticionHojaConteoEnCurso = false;
			var resultado;
			try {
				resultado = JSON.parse(response);
			} catch (e) {
				avisarHojaConteo('avisoRespuestaNoValida', 'avisoHojaConteo');
				return;
			}
			if (!resultado.ok) {
				$('#avisoHojaConteo').html(resultado.error);
				return;
			}
			alTerminar(resultado);
		},
		error: function () {
			peticionHojaConteoEnCurso = false;
			avisarHojaConteo('avisoSinComunicacion', 'avisoHojaConteo');
		}
	});
}

// Lo que una pregunta abierta en la ventana necesita al aceptarla: la hoja, la línea, el motivo...
var preguntaHojaConteo = {};

function avisarHojaConteo(plantilla, donde, texto) {
	// @ Objetivo: poner en la pantalla un aviso de la vista, ya compuesto en el servidor
	// @ Parametros: plantilla -> el id de su <template>; donde -> el id del sitio; texto -> si lo hay, lo que va en su hueco
	console.log('Hoja de conteo: aviso ' + plantilla + ' en ' + donde);
	$('#' + donde).html($('#' + plantilla).html());
	if (texto !== undefined) {
		$('#' + donde + ' .textoAviso').text(texto);
	}
}

function preguntarHojaConteo(titulo, plantilla, textos) {
	// @ Objetivo: abrir la ventana con una pregunta o un formulario de la vista; cada texto va al hueco de su clase
	console.log('Hoja de conteo: ventana ' + plantilla);
	abrirModal(titulo, $('#' + plantilla).html());
	for (var clase in textos) {
		$('.modal-body .' + clase).text(textos[clase]);
	}
}

function resultadoHojaConteo(titulo, aviso) {
	// @ Objetivo: enseñar en la ventana lo que dijo el servidor al terminar una orden; «Ver la hoja» recarga con lo nuevo
	console.log('Hoja de conteo: resultado de ' + titulo);
	abrirModal(titulo, $('#resultadoHojaConteo').html());
	$('.modal-body .avisoResultado').html(aviso);
}

function abrirIncidenciasHojaConteo(id) {
	// @ Objetivo: ver las incidencias de una hoja de conteo, como las del albarán
	console.log('Hoja de conteo: incidencias adjuntas');
	$.ajax({
		data: { pulsado: 'abrirIncidenciasAdjuntas', id: id },
		url: 'tareas.php',
		type: 'post',
		success: function (response) {
			var resultado = JSON.parse(response);
			if (resultado.error) {
				$('#avisoHojaConteo').html(resultado.error);
				return;
			}
			abrirModal('Listado de incidencias', resultado.html);
		}
	});
}

function crearHojaConteo() {
	// @ Objetivo: crear una hoja de conteo con los productos seleccionados del listado, y abrirla
	console.log('Hoja de conteo: crear con los seleccionados');
	peticionHojaConteo({ pulsado: 'crearHojaConteo' }, function (resultado) {
		window.location.href = 'hojaConteo.php?id=' + resultado.id + '&accion=editar';
	});
}

function quitarProductoHojaConteo(idHoja, idLinea) {
	console.log('Hoja de conteo: quitar la línea ' + idLinea + ' de la hoja ' + idHoja);
	peticionHojaConteo({ pulsado: 'quitarProductoHojaConteo', id: idHoja, idLinea: idLinea }, function () {
		location.reload();
	});
}

function anularConteoHoja(idHoja, idLinea) {
	// @ Objetivo: anular el conteo de un producto de una hoja contada; se deshace con el icono que queda en su sitio
	console.log('Hoja de conteo: anular el conteo de la línea ' + idLinea + ' de la hoja ' + idHoja);
	peticionHojaConteo({ pulsado: 'anularConteoHoja', id: idHoja, idLinea: idLinea }, function () {
		location.reload();
	});
}

function reactivarConteoHoja(idHoja, idLinea) {
	// @ Objetivo: reactivar el conteo anulado de un producto
	console.log('Hoja de conteo: reactivar el conteo de la línea ' + idLinea + ' de la hoja ' + idHoja);
	peticionHojaConteo({ pulsado: 'reactivarConteoHoja', id: idHoja, idLinea: idLinea }, function () {
		location.reload();
	});
}

function noQuedaHojaConteo(idLinea) {
	console.log('Hoja de conteo: no queda en la línea ' + idLinea);
	$('input[data-linea="' + idLinea + '"]').val('0');
}

function guardarHojaConteo(idHoja, terminar) {
	// @ Objetivo: guardar lo contado y la hora de fin; con «Dar por terminada», después terminarla. Si no guardó algún
	// producto porque otra persona lo está contando, lo dice en la ventana y la hoja no se da por terminada
	// Solo lo que esta persona ha cambiado desde que abrió la hoja: las cajas que no tocó se quedan como las dejó quien las contó
	console.log('Hoja de conteo: guardar la hoja ' + idHoja + ', terminar ' + terminar);
	var contado = {};
	$('.contadoHojaConteo').each(function () {
		if (this.value !== this.defaultValue) {
			contado[$(this).data('linea')] = $(this).val();
		}
	});
	var fechaFinal = String($('#fechaFinalHojaConteo').val() || '').replace('T', ' ');
	peticionHojaConteo({ pulsado: 'guardarHojaConteo', id: idHoja, fechaFinal: fechaFinal, contado: contado }, function (resultado) {
		if (resultado.aviso) {
			resultadoHojaConteo('Guardar la hoja', resultado.aviso);
			return;
		}
		if (!terminar) {
			location.reload();
			return;
		}
		peticionHojaConteo({ pulsado: 'terminarHojaConteo', id: idHoja }, function () {
			location.reload();
		});
	});
}

function darPorTerminadaHojaConteo(idHoja) {
	// @ Objetivo: «Dar por terminada»: pregunta en la ventana antes de guardar y terminar
	console.log('Hoja de conteo: dar por terminada la hoja ' + idHoja);
	preguntaHojaConteo = { idHoja: idHoja };
	preguntarHojaConteo('Dar por terminada', 'preguntaTerminarHoja', {});
}

function darPorTerminadaHojaConteoConfirmada() {
	// @ Objetivo: aceptada la ventana, guarda lo contado y da la hoja por terminada
	console.log('Hoja de conteo: terminar aceptado, hoja ' + preguntaHojaConteo.idHoja);
	cerrarPopUp();
	guardarHojaConteo(preguntaHojaConteo.idHoja, true);
}

function nuevaHojaConteo() {
	// @ Objetivo: crear una hoja de conteo vacía, como un albarán nuevo, y abrirla
	console.log('Hoja de conteo: crear una vacía');
	peticionHojaConteo({ pulsado: 'nuevaHojaConteo' }, function (resultado) {
		window.location.href = 'hojaConteo.php?id=' + resultado.id + '&accion=editar';
	});
}

function anadirProductosHojaConteo(metodo) {
	// @ Objetivo: añadir a la hoja en bloque, como la hoja de conteo de informes: los productos de unos
	// identificadores (metodo 'ids') o de una familia (metodo 'familia')
	console.log('Hoja de conteo: añadir en bloque por ' + metodo);
	var soloActivos = '0';
	if ($('#soloActivosHojaConteo').is(':checked')) {
		soloActivos = '1';
	}
	var parametros = { pulsado: 'anadirProductosHojaConteo', id: idHojaConteo, solo_activos: soloActivos };
	if (metodo === 'familia') {
		parametros.id_familia = $('#familiaHojaConteo').val();
	} else {
		parametros.ids_articulos = $('#idsHojaConteo').val();
	}
	peticionHojaConteo(parametros, function () {
		location.reload();
	});
}

function anadirProveedorHojaConteo(idProveedor) {
	// @ Objetivo: añadir a la hoja los productos de un proveedor
	console.log('Hoja de conteo: productos del proveedor ' + idProveedor);
	var soloActivos = '0';
	if ($('#soloActivosHojaConteo').is(':checked')) {
		soloActivos = '1';
	}
	peticionHojaConteo({ pulsado: 'anadirProductosHojaConteo', id: idHojaConteo, id_proveedor: idProveedor, solo_activos: soloActivos }, function () {
		location.reload();
	});
}

function anadirUnProductoHojaConteo(idArticulo) {
	// @ Objetivo: añadir a la hoja el producto encontrado con la fila de entrada
	console.log('Hoja de conteo: añadir el producto ' + idArticulo);
	peticionHojaConteo({
		pulsado: 'anadirProductosHojaConteo',
		id: idHojaConteo,
		ids_articulos: idArticulo,
		solo_activos: '0'
	}, function () {
		location.reload();
	});
}

function escribirProductoSeleccionado(campo, cref, cdetalle, ctipoIva, ccodebar, ultimoCoste, id) {
	// @ Objetivo: el producto elegido en el modal «Listado productos encontrados», que es el de los
	// documentos de compras; en la hoja de conteo se añade a la hoja
	console.log('Hoja de conteo: elegido en el listado el producto ' + id);
	cerrarPopUp();
	anadirUnProductoHojaConteo(id);
}

function elegirQuePaso() {
	// @ Objetivo: con un «qué pasó» predefinido que lleva su causa, el desplegable de causa se pone en ella y se bloquea;
	// con uno sin causa, o con «Otro», se elige. El servidor toma la causa de la opción, no de la petición.
	console.log('Hoja de conteo: qué pasó elegido ' + $('#quePasoDocumentar').val());
	var elegida = $('#quePasoDocumentar option:selected');
	if (elegida.length === 0) {
		return;
	}
	var causa = elegida.attr('data-causa');
	if (causa) {
		$('#causaDocumentar').val(causa).prop('disabled', true);
	} else {
		$('#causaDocumentar').prop('disabled', false);
	}
}

function documentarAplicados() {
	// @ Objetivo: llevar los aplicados marcados al albarán Especial de la causa elegida y del día del conteo
	var marcados = leerChecked('check_aplicado');
	if (marcados.length === 0) {
		avisarHojaConteo('avisoMarcaAplicado', 'avisoHojaConteo');
		return;
	}
	var ids = [];
	var vistos = [];
	for (var i = 0; i < marcados.length; i++) {
		ids.push(marcados[i].value);
		vistos.push($('#quedaAplicado' + marcados[i].value).val());
	}
	var causa = $('#causaDocumentar').val();
	var texto = $('#textoDocumentar').val();
	var opcion = $('#quePasoDocumentar').length ? $('#quePasoDocumentar').val() : 0;
	console.log('documentarAplicados', ids.join(','), causa, opcion);
	enviarDocumentarAplicados({ pulsado: 'documentarAplicados', ids: ids.join(','), causa: causa, texto: texto, opcion: opcion, vistos: vistos.join(',') });
}

function enviarDocumentarAplicados(parametros) {
	// @ Objetivo: mandar los aplicados a documentar; si van a corregir la apertura, el servidor devuelve la pregunta y no
	// hace nada hasta que se acepta en la ventana. Si ya no queda lo que se veía, tampoco: lo dice, con un botón que recarga
	peticionHojaConteo(parametros, function (resultado) {
		if (resultado.cambiado) {
			preguntarHojaConteo('La diferencia ha cambiado', 'avisoDiferenciaCambiada', { diferenciaCambiada: resultado.cambiado });
			return;
		}
		if (resultado.pregunta) {
			preguntaHojaConteo = parametros;
			preguntaHojaConteo.confirmado = resultado.pregunta;
			preguntarHojaConteo('¿Corregir la apertura?', 'preguntaCorregirApertura', { productosApertura: resultado.pregunta });
			return;
		}
		location.reload();
	});
}

function corregirAperturaConfirmado() {
	// @ Objetivo: aceptada la ventana, repite la orden con la pregunta aceptada
	console.log('Hoja de conteo: corregir la apertura aceptado');
	cerrarPopUp();
	enviarDocumentarAplicados(preguntaHojaConteo);
}

function anularAplicado(idLinea) {
	// @ Objetivo: abrir la ventana para eliminar un aplicado abierto; el botón no se activa hasta que se escribe qué pasó
	console.log('Hoja de conteo: eliminar el aplicado ' + idLinea);
	preguntaHojaConteo = { idLinea: idLinea };
	preguntarHojaConteo('Eliminar el aplicado', 'formAnularAplicado', {});
}

function confirmarAnularAplicado() {
	// @ Objetivo: eliminar el aplicado de la ventana con lo escrito en ella
	var idLinea = preguntaHojaConteo.idLinea;
	var texto = String($('#textoAnular').val()).trim();
	if (texto === '') {
		avisarHojaConteo('avisoEscribeQuePaso', 'avisoVentanaHojaConteo');
		return;
	}
	console.log('confirmarAnularAplicado', idLinea);
	peticionHojaConteo({ pulsado: 'anularAplicado', idLinea: idLinea, texto: texto }, function () {
		cerrarPopUp();
		location.reload();
	});
}

function editarAplicado(idLinea, contado, hora) {
	// @ Objetivo: abrir la ventana para corregir lo que se contó; dice lo contado y la hora del conteo
	console.log('Hoja de conteo: editar el aplicado ' + idLinea + ', contado ' + contado);
	preguntaHojaConteo = { idLinea: idLinea };
	preguntarHojaConteo('Editar el aplicado', 'formEditarAplicado', { contadoEditar: contado, horaEditar: hora });
}

function confirmarEditarAplicado() {
	// @ Objetivo: guardar lo que había al contar, escrito en la ventana
	var idLinea = preguntaHojaConteo.idLinea;
	var cantidad = String($('#cantidadEditar').val()).trim().replace(',', '.');
	if (cantidad === '' || isNaN(cantidad) || Number(cantidad) < 0) {
		avisarHojaConteo('avisoCuantoHabia', 'avisoVentanaHojaConteo');
		return;
	}
	console.log('confirmarEditarAplicado', idLinea, cantidad);
	peticionHojaConteo({ pulsado: 'editarAplicado', idLinea: idLinea, cantidad: cantidad }, function () {
		cerrarPopUp();
		location.reload();
	});
}

function aplicarConteoHoja(idLinea) {
	// @ Objetivo: aplicar al stock la diferencia contada de un producto, con el motivo elegido: pregunta en la ventana
	var origen = $('#origenAplicado').val();
	console.log('aplicarConteoHoja', idLinea, origen);
	preguntaHojaConteo = { idLinea: idLinea, origen: origen };
	preguntarHojaConteo('Aplicar al stock', 'preguntaAplicarProducto', { origenPregunta: origen });
}

function aplicarConteoHojaConfirmado() {
	// @ Objetivo: aceptada la ventana, aplica el producto con su motivo
	console.log('Hoja de conteo: aplicar aceptado, línea ' + preguntaHojaConteo.idLinea);
	cerrarPopUp();
	peticionHojaConteo({ pulsado: 'aplicarConteoHoja', idLinea: preguntaHojaConteo.idLinea, origen: preguntaHojaConteo.origen }, function () {
		location.reload();
	});
}

function aplicarHojaConteo(id) {
	// @ Objetivo: aplicar al stock cada producto de la hoja con diferencia, uno a uno; los que no se pueden se saltan.
	// Pregunta en la ventana
	var origen = $('#origenAplicado').val();
	console.log('aplicarHojaConteo', id, origen);
	preguntaHojaConteo = { id: id, origen: origen };
	preguntarHojaConteo('Aplicar al stock', 'preguntaAplicarHoja', { origenPregunta: origen });
}

function aplicarHojaConteoConfirmado() {
	// @ Objetivo: aceptada la ventana, aplica la hoja y enseña en la ventana cuántos aplicó y cuántos saltó, y por qué
	console.log('Hoja de conteo: aplicar la hoja aceptado, hoja ' + preguntaHojaConteo.id);
	cerrarPopUp();
	peticionHojaConteo({ pulsado: 'aplicarHojaConteo', id: preguntaHojaConteo.id, origen: preguntaHojaConteo.origen }, function (respuesta) {
		resultadoHojaConteo('Aplicar la hoja', respuesta.aviso);
	});
}

function guardarMotivoHojaConteo(id) {
	// @ Objetivo: guardar el motivo de la hoja de conteo al cambiarlo, con la hoja en creación
	console.log('Hoja de conteo: guardar el motivo de la hoja ' + id);
	peticionHojaConteo({ pulsado: 'guardarMotivoHojaConteo', id: id, motivo: $('#motivoHojaConteo').val() }, function () {
		console.log('Hoja de conteo: motivo guardado');
	});
}

function anularHojaConteo(id) {
	// @ Objetivo: anular una hoja de conteo, desde la hoja o desde la lista: pregunta en la ventana
	console.log('Hoja de conteo: anular la hoja ' + id);
	preguntaHojaConteo = { id: id };
	preguntarHojaConteo('Anular la hoja', 'preguntaAnularHoja', {});
}

function anularHojaConteoConfirmada() {
	// @ Objetivo: aceptada la ventana, anula la hoja y recarga
	console.log('Hoja de conteo: anular aceptado, hoja ' + preguntaHojaConteo.id);
	cerrarPopUp();
	peticionHojaConteo({ pulsado: 'anularHojaConteo', id: preguntaHojaConteo.id }, function () {
		location.reload();
	});
}

function verHojaConteoMarcada(accion) {
	// @ Objetivo: en la lista de hojas, abrir la marcada para ver o para editar, como Ver y Modificar en la
	// lista de albaranes
	console.log('Hoja de conteo: abrir la marcada para ' + accion);
	var marcadas = leerChecked('check_hoja');
	if (marcadas.length !== 1) {
		avisarHojaConteo('avisoUnaHoja', 'avisoHojaConteo');
		return;
	}
	window.location.href = './hojaConteo.php?id=' + marcadas[0].value + '&accion=' + accion;
}

function horaDeAhoraHojaConteo(horaServidor, transcurrido) {
	// @ Objetivo: la hora de ahora en el reloj del servidor —la de la página al cargarla más lo transcurrido—, al minuto,
	// como la pide la caja de la hora de fin ('AAAA-MM-DDTHH:MM'). Se cuenta en UTC para no mover la hora por la zona.
	console.log('Hoja de conteo: hora de ahora desde ' + horaServidor + ' y ' + transcurrido + ' ms');
	var textos = String(horaServidor).split(/[- :]/);
	var partes = [];
	for (var i = 0; i < textos.length; i++) {
		partes.push(Number(textos[i]));
	}
	var segundos = 0;
	if (partes[5]) {
		segundos = partes[5];
	}
	var ahora = new Date(Date.UTC(partes[0], partes[1] - 1, partes[2], partes[3], partes[4], segundos) + transcurrido);
	return ahora.getUTCFullYear() + '-' + dosCifrasHojaConteo(ahora.getUTCMonth() + 1) + '-' + dosCifrasHojaConteo(ahora.getUTCDate())
		+ 'T' + dosCifrasHojaConteo(ahora.getUTCHours()) + ':' + dosCifrasHojaConteo(ahora.getUTCMinutes());
}

function dosCifrasHojaConteo(numero) {
	// @ Objetivo: un número de la hora con dos cifras: 7 -> '07'
	var texto = String(numero);
	if (numero < 10) {
		texto = '0' + numero;
	}
	return texto;
}

function ponerAhoraHojaConteo() {
	// @ Objetivo: «Ahora» junto a la hora de fin: escribe la hora de ahora del servidor
	console.log('Hoja de conteo: poner la hora de ahora');
	$('#fechaFinalHojaConteo').val(horaDeAhoraHojaConteo(horaServidorHojaConteo, Date.now() - cargadaHojaConteo));
}

function deshacerAnulacionHojaConteo(idHoja) {
	// @ Objetivo: deshacer la anulación de la hoja: la ventana pide la razón, obligatoria, que reabre su incidencia
	console.log('Hoja de conteo: deshacer la anulación de la hoja ' + idHoja);
	preguntaHojaConteo = { idHoja: idHoja };
	preguntarHojaConteo('Deshacer la anulación', 'preguntaDeshacerAnulacion', {});
}

function deshacerAnulacionHojaConteoConfirmada() {
	// @ Objetivo: con la razón escrita, la hoja vuelve al estado en que estaba y se recarga; sin ella, lo dice en la ventana
	console.log('Hoja de conteo: deshacer la anulación aceptado, hoja ' + preguntaHojaConteo.idHoja);
	var razon = String($('#razonDeshacer').val()).trim();
	if (razon === '') {
		avisarHojaConteo('avisoEscribeRazon', 'avisoVentanaHojaConteo');
		return;
	}
	cerrarPopUp();
	peticionHojaConteo({ pulsado: 'deshacerAnulacionHojaConteo', id: preguntaHojaConteo.idHoja, razon: razon }, function () {
		location.reload();
	});
}

function reconteoHojasConteo() {
	// @ Objetivo: «Reconteo» de la lista de hojas: una ventana que dice qué se va a recontar.
	// Sin hojas marcadas, las diferencias de los últimos días, hasta unos productos, con los valores de la
	// configuración del local (reconteoHojaConteo); con hojas marcadas, elegir entre sus diferencias y las hojas enteras.
	console.log('Hoja de conteo: reconteo');
	var marcadas = leerChecked('check_hoja');
	var ids = [];
	for (var i = 0; i < marcadas.length; i++) {
		ids.push(marcadas[i].value);
	}
	var hojas = ids.join(',');
	preguntaHojaConteo = { hojas: hojas };
	if (hojas === '') {
		preguntarHojaConteo('Reconteo', 'formReconteoDiferencias', {});
		$('#diasReconteo').val(parseInt(reconteoHojaConteo.dias, 10));
		$('#productosReconteo').val(parseInt(reconteoHojaConteo.productos, 10));
	} else {
		preguntarHojaConteo('Reconteo', 'formReconteoHojas', {});
	}
}

function enviarReconteoHojasConteo() {
	// @ Objetivo: «Crear la hoja de reconteo» de la ventana: manda lo elegido y abre la hoja creada para editarla
	console.log('Hoja de conteo: crear el reconteo de las hojas «' + preguntaHojaConteo.hojas + '»');
	var hojas = preguntaHojaConteo.hojas;
	var parametros = { pulsado: 'reconteoHojaConteo', hojas: hojas };
	if (hojas === '') {
		parametros.modo = 'diferencias';
		parametros.dias = $('#diasReconteo').val();
		parametros.productos = $('#productosReconteo').val();
	} else {
		parametros.modo = $('input[name="modoReconteo"]:checked').val();
	}
	cerrarPopUp();
	peticionHojaConteo(parametros, function (resultado) {
		window.location.href = 'hojaConteo.php?id=' + resultado.id + '&accion=editar';
	});
}

function anularHojasConteoMarcadas() {
	// @ Objetivo: en la lista de hojas, anular las marcadas: pregunta en la ventana, con cuántas son
	console.log('Hoja de conteo: anular las marcadas');
	var marcadas = leerChecked('check_hoja');
	if (marcadas.length === 0) {
		avisarHojaConteo('avisoMarcaHojas', 'avisoHojaConteo');
		return;
	}
	var ids = [];
	for (var i = 0; i < marcadas.length; i++) {
		ids.push(marcadas[i].value);
	}
	preguntaHojaConteo = { ids: ids };
	preguntarHojaConteo('Anular las hojas', 'preguntaAnularMarcadas', { numeroPregunta: marcadas.length });
}

function anularHojasConteoMarcadasConfirmada() {
	// @ Objetivo: aceptada la ventana, anula las marcadas una tras otra; al acabar, recarga la lista
	console.log('Hoja de conteo: anular las marcadas aceptado, ' + preguntaHojaConteo.ids.length + ' hojas');
	cerrarPopUp();
	anularSiguienteHojaConteo(preguntaHojaConteo.ids, 0);
}

function anularSiguienteHojaConteo(ids, indice) {
	// @ Objetivo: anular la hoja de ids que toca y, al terminar, la siguiente; después de la última, recargar la lista
	console.log('Hoja de conteo: anular la marcada ' + (indice + 1) + ' de ' + ids.length);
	if (indice >= ids.length) {
		location.reload();
	} else {
		peticionHojaConteo({ pulsado: 'anularHojaConteo', id: ids[indice] }, function () {
			anularSiguienteHojaConteo(ids, indice + 1);
		});
	}
}

function verConteosMayor() {
	// @ Objetivo: en el mayor, enseñar u ocultar las líneas de conteo según la casilla «Ver conteos»; las anuladas, solo
	// si además está marcada «Ver anulados»
	var ver = $('#verConteos').is(':checked');
	console.log('Mayor: ver conteos ' + ver);
	if (ver) {
		$('.filaConteo').show();
	} else {
		$('.filaConteo').hide();
	}
	if (!$('#verAnulados').is(':checked')) {
		$('.filaConteoAnulado').hide();
	}
}

function iniciarConteoHojaConteo(idHoja) {
	// @ Objetivo: «Iniciar conteo» de una hoja en creación: pregunta en la ventana, que avisa de lo que guarda
	console.log('Hoja de conteo: iniciar el conteo de la hoja ' + idHoja);
	preguntaHojaConteo = { idHoja: idHoja };
	preguntarHojaConteo('Iniciar el conteo', 'preguntaIniciarConteo', {});
}

function iniciarConteoHojaConteoConfirmado() {
	// @ Objetivo: aceptada la ventana, guarda la hora y el stock de cada producto, pasa la hoja a conteo y la abre para
	// poner lo contado
	console.log('Hoja de conteo: iniciar aceptado, hoja ' + preguntaHojaConteo.idHoja);
	var idHoja = preguntaHojaConteo.idHoja;
	cerrarPopUp();
	peticionHojaConteo({ pulsado: 'empezarHojaConteo', id: idHoja, desde: 'hoja' }, function () {
		window.location.href = 'hojaConteo.php?id=' + idHoja + '&accion=editar';
	});
}

function imprimirHojaConteo(modo, ids, titulo, idHoja, enCreacion, enConteo) {
	// @ Objetivo: imprimir la hoja para contar en papel, con la hoja de conteo impresa de informes, desde la hoja
	// o desde la lista: «Para contar» (modo 'ciega') o «Con el stock» (modo 'normal'); ids son los productos de la
	// hoja, titulo su nombre e idHoja su número, que lleva su tipo y su motivo a la cabecera.
	// Desde la lista, una hoja en creación (enCreacion) se imprime para contarla ya: pregunta en la ventana y, aceptada,
	// primero se empieza el conteo —hora y stock de cada producto— y, al tener el PDF, se recarga para ver la hoja en conteo.
	// Desde la hoja en conteo (enConteo), primero se pide volver a tomar el inicio, que solo se hace sin nada contado;
	// si se tomó, al tener el PDF se recarga con el stock nuevo.
	console.log('Hoja de conteo: imprimir ' + modo + ' la hoja ' + idHoja + ', en creación ' + enCreacion + ', en conteo ' + enConteo);
	if (enConteo) {
		peticionHojaConteo({ pulsado: 'reimprimirHojaConteo', id: idHoja }, function (resultado) {
			// Si volvió a tomar el inicio, al tener el PDF se recarga con el stock nuevo
			if (resultado.tomado) {
				enviarImpresionHojaConteo(modo, ids, titulo, idHoja, function () {
					location.reload();
				});
			} else {
				enviarImpresionHojaConteo(modo, ids, titulo, idHoja);
			}
		});
		return;
	}
	if (enCreacion) {
		preguntaHojaConteo = { modo: modo, ids: ids, titulo: titulo, idHoja: idHoja };
		preguntarHojaConteo('Imprimir la hoja', 'preguntaImprimirEnCreacion', {});
		return;
	}
	enviarImpresionHojaConteo(modo, ids, titulo, idHoja);
}

function imprimirHojaConteoConfirmado() {
	// @ Objetivo: aceptada la ventana, empieza el conteo de la hoja en creación, la imprime y, con el PDF, recarga
	console.log('Hoja de conteo: imprimir aceptado, hoja ' + preguntaHojaConteo.idHoja);
	var impresion = preguntaHojaConteo;
	cerrarPopUp();
	peticionHojaConteo({ pulsado: 'empezarHojaConteo', id: impresion.idHoja }, function () {
		enviarImpresionHojaConteo(impresion.modo, impresion.ids, impresion.titulo, impresion.idHoja, function () {
			location.reload();
		});
	});
}

function enviarImpresionHojaConteo(modo, ids, titulo, idHoja, alTerminar) {
	// @ Objetivo: pedir el PDF de la hoja y abrirlo; si va bien y hay alTerminar, seguir con él
	console.log('Hoja de conteo: imprimir ' + modo + ' la hoja ' + idHoja);
	var mostrarStock = '1';
	if (modo === 'ciega') {
		mostrarStock = '0';
	}
	$.post('../mod_informes/tareas.php', {
		pulsado: 'imprimirHojaRapidaConteoPDF',
		ids_articulos: ids,
		solo_activos: '0',
		titulo: titulo,
		id_hoja: idHoja,
		mostrar_stock: mostrarStock
	}, function (resp) {
		if (resp.error) {
			avisarHojaConteo('avisoConTexto', 'avisoHojaConteo', resp.error);
		} else if (resp.url) {
			window.open(resp.url, '_blank');
			if (alTerminar) {
				alTerminar();
			}
		}
	}, 'json');
}

// ---- Contar desde el móvil, producto a producto: una tarjeta por producto ----
// La tarjeta guarda lo contado en cuanto se pulsa «Guardar y siguiente»; el stock y la hora los pone el servidor.
// Deslizar a la izquierda salta el producto y a la derecha vuelve al anterior; ningún gesto guarda.

var conteoMovil = { idHoja: 0, linea: null, vistos: [], enCurso: false, imagenes: {}, precargadas: [], precargando: false, precargaDetenida: false, primeraPedida: false, totalCarga: 0, hechosCarga: 0 };

function peticionConteoMovil(parametros, alTerminar) {
	// @ Objetivo: enviar una orden de la tarjeta y entregar la respuesta; si no se puede comunicar o la respuesta no
	// es válida, avisar. Mientras una orden de la tarjeta está en camino no se manda otra: un doble toque no guarda
	// ni salta dos veces. La imagen es una ayuda aparte y no bloquea.
	var esImagen = parametros.pulsado === 'imagenConteoMovil';
	if (!esImagen) {
		if (conteoMovil.enCurso) {
			console.log('Conteo móvil: hay una orden en camino, se ignora ' + parametros.pulsado);
			return;
		}
		conteoMovil.enCurso = true;
	}
	console.log('Conteo móvil: ' + parametros.pulsado);
	$.ajax({
		data: parametros,
		url: 'tareas.php',
		type: 'post',
		success: function (response) {
			if (!esImagen) {
				conteoMovil.enCurso = false;
			}
			var respuesta;
			try {
				respuesta = $.parseJSON(response);
			} catch (e) {
				if (!esImagen) {
					colocarTarjetaConteoMovil();
					avisarHojaConteo('avisoRespuestaNoValidaMovil', 'avisoHojaConteo');
				}
				return;
			}
			if (!esImagen && !respuesta.ok) {
				colocarTarjetaConteoMovil();
			}
			alTerminar(respuesta);
		},
		error: function () {
			if (!esImagen) {
				conteoMovil.enCurso = false;
				colocarTarjetaConteoMovil();
				avisarHojaConteo('avisoSinComunicacionMovil', 'avisoHojaConteo');
			}
		}
	});
}

function siguienteConteoMovil(idHoja, despuesDe) {
	// @ Objetivo: pedir el siguiente producto sin contar de la hoja, en el orden de la hoja impresa, y enseñarlo
	console.log('Conteo móvil: siguiente de la hoja ' + idHoja + ' después de ' + despuesDe);
	conteoMovil.idHoja = idHoja;
	var parametros = { pulsado: 'siguienteConteoMovil', id: idHoja };
	if (despuesDe) {
		parametros.despuesDe = despuesDe;
	}
	peticionConteoMovil(parametros, function (respuesta) {
		if (!respuesta.ok) {
			$('#avisoHojaConteo').html(respuesta.error);
			return;
		}
		if (respuesta.linea === null) {
			conteoMovil.linea = null;
			colocarTarjetaConteoMovil();
			$('#tarjetaMovil').html($('#avisoNoQuedanMovil').html());
			return;
		}
		if (conteoMovil.linea !== null) {
			conteoMovil.vistos.push(conteoMovil.linea);
		}
		pintarTarjetaConteoMovil(respuesta.linea);
		pedirImagenConteoMovil(respuesta.linea);
	});
}

function pintarTarjetaConteoMovil(linea) {
	// @ Objetivo: enseñar la tarjeta del producto, la de la vista: su nombre y su código de barras, sin el stock del
	// programa. El aviso de la tarjeta anterior se quita
	console.log('Conteo móvil: tarjeta de la línea ' + linea.id);
	conteoMovil.linea = linea;
	$('#avisoHojaConteo').html('');
	$('#tarjetaMovil').html($('#tarjetaConteoMovil').html());
	$('#nombreMovil').text(linea.articulo_name);
	$('#eanMovil').text(linea.codBarras);
	var contado = '';
	if (linea.contado !== undefined) {
		contado = linea.contado;
	}
	$('#cantidadMovil').val(contado);
	entrarTarjetaConteoMovil();
}

function pedirImagenConteoMovil(linea) {
	// @ Objetivo: la imagen de la tarjeta. Si la precarga ya la trajo —también si no tiene— se usa sin pedir nada; si no,
	// se pide aparte, como siempre, y se guarda. Es una ayuda: si no llega la tarjeta funciona igual
	console.log('Conteo móvil: imagen del producto ' + linea.idArticulo);
	if (conteoMovil.imagenes.hasOwnProperty(linea.idArticulo)) {
		mostrarImagenConteoMovil(linea.idArticulo, conteoMovil.imagenes[linea.idArticulo]);
		return;
	}
	peticionConteoMovil({ pulsado: 'imagenConteoMovil', idArticulo: linea.idArticulo }, function (respuesta) {
		if (respuesta.ok) {
			conteoMovil.imagenes[linea.idArticulo] = respuesta.imagen || '';
			mostrarImagenConteoMovil(linea.idArticulo, respuesta.imagen);
		}
	});
}

function mostrarImagenConteoMovil(idArticulo, imagen) {
	// @ Objetivo: poner la imagen en la tarjeta si sigue siendo la de ese producto
	console.log('Conteo móvil: poner la imagen del producto ' + idArticulo);
	if (imagen && conteoMovil.linea !== null && conteoMovil.linea.idArticulo === idArticulo) {
		$('#imagenMovil').attr('src', imagen);
		$('#imagenMovil').show();
	}
}

function entrarConteoMovil(idHoja) {
	// @ Objetivo: la entrada al modo tarjetas. No se pide la primera tarjeta: se lanza la precarga de las imágenes y,
	// si hay algo que esperar, se enseña la espera con su avance; la primera tarjeta sale al terminar, o antes si la
	// persona pulsa «Empezar sin esperar». Una sola precarga a la vez
	console.log('Conteo móvil: entrar en la hoja ' + idHoja);
	if (conteoMovil.precargando) {
		return;
	}
	conteoMovil.idHoja = idHoja;
	conteoMovil.precargando = true;
	conteoMovil.precargaDetenida = false;
	conteoMovil.primeraPedida = false;
	precargarImagenesConteoMovil(idHoja, true);
}

function primeraTarjetaConteoMovil() {
	// @ Objetivo: pedir la primera tarjeta, una sola vez por entrada
	console.log('Conteo móvil: primera tarjeta');
	if (conteoMovil.primeraPedida) {
		return;
	}
	conteoMovil.primeraPedida = true;
	siguienteConteoMovil(conteoMovil.idHoja);
}

function finPrecargaConteoMovil() {
	// @ Objetivo: la precarga de la entrada terminó, o falló: se libera y sale la primera tarjeta
	console.log('Conteo móvil: fin de la precarga');
	conteoMovil.precargando = false;
	primeraTarjetaConteoMovil();
}

function empezarSinEsperarConteoMovil() {
	// @ Objetivo: «Empezar sin esperar»: la precarga se detiene (no se pide ninguna tanda más, porque las peticiones de
	// la misma persona esperan unas a otras y la tarjeta no respondería) y sale la primera tarjeta; cada tarjeta pide
	// su imagen como siempre
	console.log('Conteo móvil: empezar sin esperar');
	conteoMovil.precargaDetenida = true;
	finPrecargaConteoMovil();
}

function mostrarEsperaConteoMovil(total) {
	console.log('Conteo móvil: espera de ' + total + ' imágenes');
	$('#tarjetaMovil').html($('#esperaConteoMovil').html());
	$('#avanceCargaMovil').text('0 de ' + total);
}

function precargarImagenesConteoMovil(idHoja, entrando) {
	// @ Objetivo: al entrar en el modo tarjetas, pedir la lista de productos de la hoja en el orden de las tarjetas y
	// después sus imágenes por tandas de 10, una tanda cada vez, y precargarlas en el navegador. Nunca avisa: ante
	// cualquier fallo se detiene y la tarjeta pide su imagen como siempre. Con entrando, además espera: si hay
	// imágenes que cargar enseña el avance, y al terminar o fallar (también la lista) sale la primera tarjeta
	console.log('Conteo móvil: precarga de la hoja ' + idHoja + ', entrando ' + entrando);
	$.ajax({
		data: { pulsado: 'imagenesConteoMovil', id: idHoja },
		url: 'tareas.php',
		type: 'post',
		success: function (response) {
			var respuesta;
			try {
				respuesta = $.parseJSON(response);
			} catch (e) {
				console.log('Conteo móvil: la lista de la precarga no es válida');
				respuesta = { ok: false };
			}
			if (respuesta.ok && respuesta.productos) {
				if (entrando) {
					var faltan = 0;
					for (var i = 0; i < respuesta.productos.length; i++) {
						if (!conteoMovil.imagenes.hasOwnProperty(respuesta.productos[i])) {
							faltan++;
						}
					}
					if (respuesta.conImagenes === false) {
						finPrecargaConteoMovil();
						return;
					}
					if (faltan > 0) {
						conteoMovil.totalCarga = faltan;
						conteoMovil.hechosCarga = 0;
						mostrarEsperaConteoMovil(faltan);
					}
				}
				precargarTandaImagenesConteoMovil(idHoja, respuesta.productos, entrando);
			} else if (entrando) {
				finPrecargaConteoMovil();
			}
		},
		error: function () {
			if (entrando) {
				finPrecargaConteoMovil();
			}
		}
	});
}

function precargarTandaImagenesConteoMovil(idHoja, pendientes, entrando) {
	// @ Objetivo: pedir la siguiente tanda de imágenes, guardarlas por producto y precargarlas; las que ya se tienen
	// no se piden otra vez. Con entrando, cuenta el avance y, al acabar o fallar, deja salir la primera tarjeta
	console.log('Conteo móvil: tanda de la precarga, pendientes ' + pendientes.length);
	if (conteoMovil.precargaDetenida) {
		return;
	}
	var tanda = [];
	while (pendientes.length > 0 && tanda.length < 10) {
		var idArticulo = pendientes.shift();
		if (!conteoMovil.imagenes.hasOwnProperty(idArticulo)) {
			tanda.push(idArticulo);
		}
	}
	if (tanda.length === 0) {
		if (entrando) {
			finPrecargaConteoMovil();
		}
		return;
	}
	$.ajax({
		data: { pulsado: 'imagenesConteoMovil', id: idHoja, ids: tanda.join(',') },
		url: 'tareas.php',
		type: 'post',
		success: function (response) {
			var respuesta;
			try {
				respuesta = $.parseJSON(response);
			} catch (e) {
				console.log('Conteo móvil: una tanda de la precarga no es válida');
				respuesta = { ok: false };
			}
			if (!respuesta.ok) {
				if (entrando) {
					finPrecargaConteoMovil();
				}
				return;
			}
			for (var idProducto in respuesta.imagenes) {
				var imagen = respuesta.imagenes[idProducto];
				if (!conteoMovil.imagenes.hasOwnProperty(idProducto)) {
					conteoMovil.imagenes[idProducto] = imagen;
				}
				if (imagen) {
					var precargada = new Image();
					precargada.src = imagen;
					conteoMovil.precargadas.push(precargada);
				}
				if (conteoMovil.linea !== null && String(conteoMovil.linea.idArticulo) === String(idProducto)) {
					mostrarImagenConteoMovil(conteoMovil.linea.idArticulo, imagen);
				}
			}
			if (entrando && !conteoMovil.precargaDetenida && !conteoMovil.primeraPedida) {
				conteoMovil.hechosCarga += tanda.length;
				$('#avanceCargaMovil').text(conteoMovil.hechosCarga + ' de ' + conteoMovil.totalCarga);
			}
			precargarTandaImagenesConteoMovil(idHoja, pendientes, entrando);
		},
		error: function () {
			if (entrando) {
				finPrecargaConteoMovil();
			}
		}
	});
}

function guardarConteoMovil(confirmar) {
	// @ Objetivo: guardar lo contado de la tarjeta. Solo se guarda lo que la persona anotó: con el campo vacío no se
	// guarda ni se avanza; el 0 se digita o lo pone «No queda». Si el producto ya constaba, se pregunta en la ventana
	// antes de pisarlo.
	console.log('Conteo móvil: guardar, confirmar ' + confirmar);
	var cantidad = $('#cantidadMovil').val();
	if (conteoMovil.linea === null || String(cantidad).trim() === '') {
		avisarHojaConteo('avisoAnotaContado', 'avisoHojaConteo');
		return;
	}
	var linea = conteoMovil.linea;
	var pisar = 0;
	if (confirmar) {
		pisar = 1;
	}
	peticionConteoMovil({ pulsado: 'guardarConteoMovil', id: conteoMovil.idHoja, idLinea: linea.id, cantidad: cantidad, confirmar: pisar }, function (respuesta) {
		if (respuesta.ok) {
			linea.contado = cantidad;
			siguienteConteoMovil(conteoMovil.idHoja, linea.id);
			return;
		}
		if (respuesta.yaConstaba) {
			var aviso = respuesta.yaConstaba;
			preguntarHojaConteo('Ya estaba contado', 'preguntaYaConstaba', { quienYaConstaba: aviso.quien, cuandoYaConstaba: aviso.cuando, cantidadYaConstaba: aviso.cantidad });
			return;
		}
		$('#avisoHojaConteo').html(respuesta.error);
	});
}

function noQuedaConteoMovil() {
	// @ Objetivo: «No queda» solo pone el 0 en el campo; se guarda con «Guardar y siguiente», para que un toque sin
	// querer no registre nada
	console.log('Conteo móvil: no queda');
	$('#cantidadMovil').val('0');
}

function saltarConteoMovil() {
	// @ Objetivo: saltar el producto: se libera y queda sin contar; se ofrecerá al terminar la vuelta
	console.log('Conteo móvil: saltar');
	if (conteoMovil.linea === null) {
		return;
	}
	var linea = conteoMovil.linea;
	peticionConteoMovil({ pulsado: 'saltarConteoMovil', id: conteoMovil.idHoja, idLinea: linea.id }, function (respuesta) {
		if (!respuesta.ok) {
			$('#avisoHojaConteo').html(respuesta.error);
			return;
		}
		siguienteConteoMovil(conteoMovil.idHoja, linea.id);
	});
}

function volverConteoMovil() {
	// @ Objetivo: volver a la tarjeta anterior, sin pedir nada al servidor; si ya estaba guardada, guardarla de nuevo avisa
	console.log('Conteo móvil: volver, vistas ' + conteoMovil.vistos.length);
	if (conteoMovil.vistos.length === 0) {
		return;
	}
	var anterior = conteoMovil.vistos.pop();
	pintarTarjetaConteoMovil(anterior);
	// La imagen vuelve a ponerse: la precarga ya la tiene guardada y no se pide otra vez
	pedirImagenConteoMovil(anterior);
}

function decidirGestoConteoMovil(dx, dy, hayAnterior) {
	// @ Objetivo: qué hace un arrastre: 60 píxeles o más a la izquierda salta; a la derecha vuelve si hay tarjeta
	// anterior; uno más vertical que horizontal (desplazar la página) o más corto no hace nada
	console.log('Conteo móvil: decidir el gesto ' + dx + ', ' + dy);
	if (Math.abs(dy) > Math.abs(dx)) {
		return 'nada';
	}
	if (dx <= -60) {
		return 'saltar';
	}
	if (dx >= 60 && hayAnterior) {
		return 'volver';
	}
	return 'nada';
}

function deslizarConteoMovil(desplazamiento) {
	// @ Objetivo: el gesto de la tarjeta; a la izquierda salta, a la derecha vuelve; uno corto no hace nada y ninguno guarda
	console.log('Conteo móvil: deslizar ' + desplazamiento);
	var gesto = decidirGestoConteoMovil(desplazamiento, 0, true);
	if (gesto === 'saltar') {
		saltarConteoMovil();
	} else if (gesto === 'volver') {
		volverConteoMovil();
	}
}

// El movimiento del gesto es una capa sobre lo anterior: ocupado = hay un gesto saliendo o una
// tarjeta entrando; entra = el lado por el que entrará la tarjeta nueva
var gestoConteoMovil = { activo: false, ocupado: false, x0: 0, y0: 0, entra: 0, numero: 0 };

function estiloConteoMovil(estilos) {
	// @ Objetivo: poner el estilo de la tarjeta; si falla, la orden del gesto se ejecuta igual
	try {
		$('#tarjetaMovil').css(estilos);
	} catch (error) {
		console.log('Conteo móvil: el movimiento no se pudo aplicar');
	}
}

function etiquetaGestoConteoMovil(texto) {
	// @ Objetivo: lo que hará el gesto, sobre la tarjeta. Se llama en cada movimiento del dedo: sin console.log
	$('#etiquetaGestoMovil').text(texto);
}

function sinMovimientoConteoMovil() {
	// @ Objetivo: si el aparato pide menos movimiento, no hay transiciones
	return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
}

function colocarTarjetaConteoMovil() {
	// @ Objetivo: la tarjeta en su sitio, sin giro y con la etiqueta vacía; se libera el gesto
	console.log('Conteo móvil: tarjeta a su sitio');
	estiloConteoMovil({ transition: 'transform 200ms ease-out', transform: '' });
	etiquetaGestoConteoMovil('');
	gestoConteoMovil.activo = false;
	gestoConteoMovil.ocupado = false;
	gestoConteoMovil.entra = 0;
}

function empezarGestoConteoMovil(x, y, objetivo) {
	// @ Objetivo: empieza el arrastre, salvo sobre el campo, los selectores o los enlaces, o si hay otro gesto en curso.
	// Sobre los botones sí: ocupan casi toda la tarjeta y un toque sin arrastrar sigue pulsándolos
	console.log('Conteo móvil: empieza el gesto en ' + x + ', ' + y);
	if (gestoConteoMovil.ocupado) {
		return;
	}
	for (var elemento = objetivo; elemento; elemento = elemento.parentNode) {
		if (/^(INPUT|SELECT|TEXTAREA|A)$/.test(elemento.tagName)) {
			return;
		}
	}
	gestoConteoMovil.activo = true;
	gestoConteoMovil.x0 = x;
	gestoConteoMovil.y0 = y;
	if (!sinMovimientoConteoMovil()) {
		estiloConteoMovil({ transition: 'none' });
	}
}

function moverGestoConteoMovil(x, y) {
	// @ Objetivo: la tarjeta sigue al dedo en horizontal, con un giro, y enseña lo que hará; un arrastre vertical no la mueve
	if (!gestoConteoMovil.activo || sinMovimientoConteoMovil()) {
		return;
	}
	var dx = x - gestoConteoMovil.x0;
	var dy = y - gestoConteoMovil.y0;
	if (Math.abs(dy) > Math.abs(dx)) {
		return;
	}
	estiloConteoMovil({ transform: 'translateX(' + dx + 'px) rotate(' + (dx / 20) + 'deg)' });
	var etiqueta = '';
	if (dx < 0 && conteoMovil.linea !== null) {
		etiqueta = 'Saltar';
	} else if (dx > 0 && conteoMovil.vistos.length > 0) {
		etiqueta = 'Volver';
	}
	etiquetaGestoConteoMovil(etiqueta);
}

function soltarGestoConteoMovil(x, y) {
	// @ Objetivo: al soltar, un gesto corto devuelve la tarjeta a su sitio; uno largo la saca por su lado y, tras la
	// salida, ejecuta saltar o volver (las órdenes de los botones); la tarjeta nueva entra por el lado contrario
	console.log('Conteo móvil: suelta el gesto en ' + x + ', ' + y);
	if (!gestoConteoMovil.activo) {
		return;
	}
	var dx = x - gestoConteoMovil.x0;
	var gesto = decidirGestoConteoMovil(dx, y - gestoConteoMovil.y0, conteoMovil.vistos.length > 0);
	gestoConteoMovil.activo = false;
	if (sinMovimientoConteoMovil()) {
		var desplazamiento = 0;
		if (gesto === 'saltar') {
			desplazamiento = -60;
		} else if (gesto === 'volver') {
			desplazamiento = 60;
		}
		deslizarConteoMovil(desplazamiento);
		return;
	}
	// Sin tarjeta («No quedan productos», «Preparando las imágenes…») no hay nada que saltar: la pantalla no sale
	if (gesto === 'nada' || conteoMovil.enCurso || (gesto === 'saltar' && conteoMovil.linea === null)) {
		colocarTarjetaConteoMovil();
		return;
	}
	var lado = dx < 0 ? -1 : 1;
	gestoConteoMovil.ocupado = true;
	gestoConteoMovil.entra = -lado;
	estiloConteoMovil({ transition: 'transform 200ms ease-in', transform: 'translateX(' + (lado * 110) + '%) rotate(' + (lado * 8) + 'deg)' });
	setTimeout(function () {
		if (gesto === 'saltar') {
			saltarConteoMovil();
		} else {
			volverConteoMovil();
		}
	}, 200);
	// La tarjeta que salió espera fuera a la nueva, por lenta que sea la red: si volviera a su sitio a los 400 ms, se
	// vería entrar la vieja por la izquierda. Si la orden falla se coloca al fallar; este plazo largo es la última
	// salvaguarda —no depende del aviso de fin de la transición— y solo vale para este gesto
	gestoConteoMovil.numero++;
	var numero = gestoConteoMovil.numero;
	setTimeout(function () {
		if (gestoConteoMovil.numero === numero && gestoConteoMovil.ocupado) {
			colocarTarjetaConteoMovil();
		}
	}, 10000);
}

function cancelarGestoConteoMovil() {
	// @ Objetivo: el sistema cancela el toque: la tarjeta vuelve a su sitio sin ejecutar nada
	console.log('Conteo móvil: gesto cancelado');
	if (gestoConteoMovil.activo) {
		colocarTarjetaConteoMovil();
	}
}

function tocarTarjetaConteoMovil(evento) {
	// @ Objetivo: el dedo toca la tarjeta: empieza el gesto donde toca
	console.log('Conteo móvil: toca la tarjeta');
	empezarGestoConteoMovil(evento.changedTouches[0].clientX, evento.changedTouches[0].clientY, evento.target);
}

function arrastrarTarjetaConteoMovil(evento) {
	// @ Objetivo: el dedo se mueve sobre la tarjeta
	moverGestoConteoMovil(evento.changedTouches[0].clientX, evento.changedTouches[0].clientY);
}

function soltarTarjetaConteoMovil(evento) {
	// @ Objetivo: el dedo deja la tarjeta: el gesto se mide de un extremo a otro
	console.log('Conteo móvil: deja la tarjeta');
	soltarGestoConteoMovil(evento.changedTouches[0].clientX, evento.changedTouches[0].clientY);
}

function iniciarGestosConteoMovil() {
	// @ Objetivo: los oyentes del arrastre de la tarjeta, al entrar en la página. La tarjeta sigue al dedo y ningún gesto guarda
	console.log('Conteo móvil: se ponen los gestos de la tarjeta');
	var tarjeta = document.getElementById('tarjetaMovil');
	tarjeta.addEventListener('touchstart', tocarTarjetaConteoMovil);
	tarjeta.addEventListener('touchmove', arrastrarTarjetaConteoMovil);
	tarjeta.addEventListener('touchend', soltarTarjetaConteoMovil);
	tarjeta.addEventListener('touchcancel', cancelarGestoConteoMovil);
}

function entrarTarjetaConteoMovil() {
	// @ Objetivo: la tarjeta nueva entra por el lado contrario al de la salida
	console.log('Conteo móvil: entra la tarjeta por el lado ' + gestoConteoMovil.entra);
	var lado = gestoConteoMovil.entra;
	if (lado === 0) {
		return;
	}
	estiloConteoMovil({ transition: 'none', transform: 'translateX(' + (lado * 110) + '%)' });
	// Sin leer la posición el navegador no llega a pintar el punto de partida y la tarjeta se desliza desde donde salió la anterior
	try {
		void document.getElementById('tarjetaMovil').offsetWidth;
	} catch (error) {
		console.log('Conteo móvil: no se pudo fijar el punto de entrada');
	}
	setTimeout(function () {
		estiloConteoMovil({ transition: 'transform 200ms ease-out', transform: '' });
	}, 0);
	// Cuando la tarjeta ha entrado se libera el gesto
	gestoConteoMovil.numero++;
	var numero = gestoConteoMovil.numero;
	setTimeout(function () {
		if (gestoConteoMovil.numero === numero) {
			colocarTarjetaConteoMovil();
		}
	}, 250);
}
