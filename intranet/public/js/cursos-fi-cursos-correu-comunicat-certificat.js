let urlPagina = window.location.pathname.split('?')[0];
let path = "/ajax/";

// El loading es controla només en les consultes de certificats.

/* Consulta el codi del main */
// La pàgina inicial ja està renderitzada pel servidor.

/* Mostrem el main */
$(function() {

		//quan es clica a qualsevol lloc fora del select, amago el desplegable
		$(window).click(function() {
			//amago el desplegable
			$('.select .select-list').hide();
			//retorno el triangle com esta per defecte
			var triangle = $('.select').find("i");
			triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
		});

		//quan estas focus en el camp, elimino el marcatge de l'input
		$('#cursos').on('focus', '.form-control', function() {
			$(this).parent().removeClass('element-cercat-marcat');
		});

		//marco el input de la cerca quan s'ha escrit alguna cosa en el camp
		$('#cursos').on('blur', '.form-control', function() {
			if ($(this).val().trim() == '')
				$(this).removeClass('element-cercat-marcat');
			else
				$(this).addClass('element-cercat-marcat');
		});

		$("#cursos .select").click(function(e) {
			e.stopPropagation();
			var lista = $(this).find("ul"),
				triangle = $(this).find("i");
			e.preventDefault();
			$(this).find("ul").toggle();
			if (lista.is(":hidden")) {
				triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
			} else {
				triangle.removeClass("fa-angle-down").addClass("fa-angle-up");
			}
		});

		$("#cursos .select").on("click", "li", function(e) {
			var texto = $(this).text(),
				element = $(this).parent().prev(),
				lista = $(this).closest("ul"),
				triangle = $(this).parent().next(),
				id = $(this).attr('id');
			e.preventDefault();
			e.stopPropagation();
			element.text(texto);
			lista.hide();
			triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
			$(this).parent().parent().prev().addClass('active');
			//marco el select de la cerca quan s'ha escrit alguna cosa en el camp
			if ($(this).parent().prev().html() == '' || $(this).parent().prev().html().toLowerCase().includes("qualsevol"))
				$(this).parent().parent().removeClass('element-cercat-marcat');
			else
				$(this).parent().parent().addClass('element-cercat-marcat');
		});

		$( "#cursos" ).keyup(function(evObject){
			if (evObject.keyCode == 13)
				$('#cercar-cursos').click();
		});

		$('#cursos').on('click', '#cercar-cursos', function() {
			const anyCercat = $('#anys-dispo .element-selected').html().trim();
			const mesCercat = $('#mesos-dispo .element-selected').html().trim();
			const horaCercada = $('#hores-dispo .element-selected').html().trim();

			if ( anyCercat == '' || mesCercat == '' || horaCercada == '' || horaCercada == 'Qualsevol' ) {
				afegirHeaderModalError("Oops...!");
				afegirTextModalError("Has d'omplir els camps de l'ANY, el MES i les HORES per poder fer la cerca! ");
				mostrarModalError();
			}
			else {
				mostrarAlumnesEnviarCertificat(anyCercat, mesCercat, horaCercada, 'codi', 1);
			}
		});
});



function mostrarAlumnesEnviarCertificat(any, mes, hores, orderBy, asc) {
	$('#resultats-cerca').off();
	$('.table-order').off();

	/* Consulta cursos a partir d'un any i un mes */
	mostrarModalLoading();
	var reqCursos = $.ajax({
		url: path + "cursos/buscarAlumnesEnviarCertficat.php",
		method: "GET",
		data: {
			any : any,
			mes : mes,
			hores : hores,
			orderBy: orderBy,
			asc: asc
		},
		dataType: "html"
	});

	reqCursos.done(function( res ) {
			$('#resultats-cerca').html(res);
			$('#resultats-cerca').show();
			amagarLoadingModal();

			$("#resultats-cerca").on("click", ".avisar-alumne", function(e) {
				if ( $(this).hasClass("lightGreen") ) {
					$(this).addClass('lightRed');
					$(this).removeClass('lightGreen');
					$(this).html('NO ENVIAR');
				}
				else if ( $(this).hasClass("lightRed") ) {
					$(this).addClass('lightGreen');
					$(this).removeClass('lightRed');
					$(this).html('ENVIAR');
				}
			});

			$("#resultats-cerca").on("click", ".sendAvis", function(e) {
                e.preventDefault();
                afegirHeaderModalError("Enviament no disponible");
                afegirTextModalError("Pendent de validar el circuit de correu.");
                mostrarModalError();
            });

	});

	reqCursos.fail(function( jqXHR, textStatus, errorThrown ) {
		rerrorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error a l'hora de buscar els cursos: " );
	});
}

function mostrarAlumnesEnviarCertificatCurs(any, mes, curs, aula) {
	$('#resultats-cerca').off();
	$('.table-order').off();

	/* Consulta cursos a partir d'un any i un mes */
	mostrarModalLoading();
	var reqCursos = $.ajax({
		url: path + "cursos/buscarAlumnesEnviarCertficatCurs.php",
		method: "GET",
		data: {
			any : any,
			mes : mes,
			curs: curs,
			aula: aula
		},
		dataType: "html"
	});

	reqCursos.done(function( res ) {
			$('#resultats-cerca').html(res);
			$('#resultats-cerca').show();
			amagarLoadingModal();

			$("#resultats-cerca").on("click", ".avisar-alumne", function(e) {
				if ( $(this).hasClass("lightGreen") ) {
					$(this).addClass('lightRed');
					$(this).removeClass('lightGreen');
					$(this).html('NO ENVIAR');
				}
				else if ( $(this).hasClass("lightRed") ) {
					$(this).addClass('lightGreen');
					$(this).removeClass('lightRed');
					$(this).html('ENVIAR');
				}
			});

			$("#resultats-cerca").on("click", ".sendAvis", function(e) {
                e.preventDefault();
                afegirHeaderModalError("Enviament no disponible");
                afegirTextModalError("Pendent de validar el circuit de correu.");
                mostrarModalError();
            });

	});

	reqCursos.fail(function( jqXHR, textStatus, errorThrown ) {
		rerrorFunction( jqXHR, textStatus, errorThrown,
			"Hi ha hagut algun error a l'hora de buscar els cursos: " );
	});
}
