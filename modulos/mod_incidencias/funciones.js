function enviarIncidencia(){
	var datos=$("#inci_datos").val();
	var dedonde=$("#inci_dedonde").val();
	var estado=$("#inci_estado").val();
	var mensaje=$("#inci_mensaje").val();
	var numIncidencia=$("#numIncidencia").val();
	var usuarioSelec=$("#usuarioSelec").val();
	var parametros = {
		'pulsado':'nuevaIncidencia',
		'datos':datos,
		'dedonde':dedonde,
		'estado':estado,
		'mensaje':mensaje,
		'numIncidencia':numIncidencia,
		'usuarioSelec':usuarioSelec
	};
	console.log(parametros);
	$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
			console.log('********* Insertar una incidencia  ****************');
		},
		success    :  function (response) {
			console.log('Respuesta de añadir una incidencia');
			var resultado =  $.parseJSON(response);
			if(resultado.error){
				// El error llega como texto (un rechazo) o con su mensaje dentro (un alta que falla)
				alert(resultado.error.mensaje ? resultado.error.mensaje : resultado.error);
			}else{
				$('#ventanaModal').modal('hide');
				if(dedonde=="incidencia"){
					location.reload(true);
				}
			}
			console.log(resultado);
			
		},
		error      : function () {
			// La petición no llegó a guardarse: se avisa y la ventana sigue abierta con lo escrito
			alert('No se pudo guardar la incidencia: no hay respuesta del servidor.');
		}
	});	
	
}
function metodoClick(pulsado,adonde){
	console.log("Inicimos switch de control pulsar");
	switch(pulsado) {
		case 'Ver':
			console.log('Entro en Ver pedido');
			// Cargamos variable global ar checkID = [];
			VerIdSeleccionado ();
			if (checkID.length >1 || checkID.length=== 0) {
				alert ('Que items tienes seleccionados? \n Solo puedes tener uno seleccionado');
				return
			}
			// Ahora redireccionamos 
			window.location.href = './'+adonde+'.php?id='+checkID[0];
			//window.location.href = './producto.php?id='+checkID[0];
			break;
		
		
	 }
} 
function abrirModalIndicencia(dedonde, configuracion,numIncidencia=0, numReal){
	// @ Objetivo 
	// 	Preparar el html para mostrar modal de incidencia.
	// @ Parametros:
	// 	dedonde -> indica el modulo desde donde se ejecuta.
	//  configuracion-> Objecto que obtenermos parametros del modulo 
	//					mostrar_select ->donde indica si mostramos select asignar usuarios
	//					usuario_Defecto-> indica al select que usuario tiene por defecto.
	// 	numIncidencia -> Si trae valor es que se esta respondiendo, por lo que estado debería permitir seleccionarlo.
	
	console.log(dedonde);
	
	var parametros = {
		"pulsado"    : 'abririncidencia',
		"dedonde" : dedonde,
		"numIncidencia":numIncidencia,
		"configuracion":configuracion,
		"idReal":numReal
	};
	console.log(configuracion);
		$.ajax({
		data       : parametros,
		url        : 'tareas.php',
		type       : 'post',
		beforeSend : function () {
			console.log('*********  Añadiendo incidencia tanto nueva como respuesta a una   ***********');
		},
		success    :  function (response) {
			console.log('Respuesta de abrir incidencias');
			var resultado =  $.parseJSON(response);
			if (numIncidencia > 0){
				titulo="Respuesta a incidencia nº "+numIncidencia;
			} else {
				titulo="Crear incidencia";
			}
			html=resultado.html;
			abrirModal(titulo, html);
		}
	});
}


function elegirIncidenciaParaAnadir(desplegable){
	// @ Objetivo:
	// Al elegir en «Añadir a» una incidencia abierta, la ventana guarda como respuesta a ella, con su estado de
	// ahora propuesto y el desplegable activo para cambiarlo; con «Una nueva», crea una incidencia abierta.
	var numero = $(desplegable).val();
	var estado = $(desplegable).find(':selected').data('estado');
	console.log('Añadir a la incidencia: ' + numero);
	$('#numIncidencia').val(numero);
	// Con una incidencia, su estado de ahora, que se puede cambiar —también a resuelta—; con una nueva, abierta
	$('#inci_estado').val(numero > 0 ? estado : 0);
	$('#inci_estado').prop('disabled', !(numero > 0));
}

function mostrarIncidenciasFicha(){
	// @ Objetivo:
	// En la ficha de un proveedor o de un cliente, enseñar sus incidencias si están ocultas, u ocultarlas si se ven.
	var oculto = $('#incidenciasFicha').prop('hidden');
	console.log('Incidencias de la ficha, ' + (oculto ? 'se enseñan' : 'se ocultan'));
	$('#incidenciasFicha').prop('hidden', !oculto);
}
