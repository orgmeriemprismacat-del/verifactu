let urlPagina = window.location.pathname.split('?')[0];
let path = "/ajax/";

/* Consulta el codi del main */
var requestMain = $.Deferred().resolve().promise();

/* Mostrem el main */
requestMain.done(function( message ) {
		

		//quan es clica a qualsevol lloc fora del select, amago el desplegable
		$(window).click(function() {
			//amago el desplegable
			$('.select .select-list').hide();
			//retorno el triangle com esta per defecte
			var triangle = $('.select').find("i");
			triangle.removeClass("fa-angle-up").addClass("fa-angle-down");
		});

		$(".select").click(function(e) {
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


		/* ### FUNCIONALITATS PUJADA GTAF ### */
		$('#modalActualitzarCertificat').on('hide.bs.modal', function (e) {
			window.location.reload();
		})
		$("#pujar-gtaf .select").on("click", "li", function(e) {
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
			if ($(this).parent().prev().html() == '' || $(this).parent().prev().html().toLowerCase().includes("no assignat"))
				$(this).parent().parent().removeClass('element-cercat-marcat');
			else
				$(this).parent().parent().addClass('element-cercat-marcat');

			$(this).parent().parent().prev().remove();
		});

        $("#pujar-gtaf").on("click", "#confirmar-pujada-gtaf", function(e) {
            e.preventDefault();
            if (!tePermisEdicio) { mostrarModalNoTensPermisos(); return; }
            const button = $(this);
            if (button.prop('disabled')) return;
            const changes = [];
            $('#pujar-gtaf .select .element-selected').each(function() {
                const cert = $(this).text().trim();
                const id = ($(this).parent().attr('id') || '').split('-')[2];
                if (/^\d+$/.test(id || '') && ['PUJAT','NO TROBAT','DIGITAL','ESTUDIANT','DEMANAT','ALTA','GTAF'].includes(cert)) changes.push({id, certificat: cert});
            });
            if (!changes.length) {
                afegirHeaderModalError('Alerta'); afegirTextModalError('No has marcat cap canvi'); mostrarModalError(); return;
            }
            button.prop('disabled', true);
            const body = $('#modalActualitzarCertificat .modal-body').empty();
            let pending = changes.length;
            changes.forEach(function(change) {
                $.ajax({url: path + 'inici/actualitzaCertificatInscripcions.php', method: 'POST',
                    headers: {'X-CSRF-Token': $('meta[name="gtaf-csrf"]').attr('content')}, data: change, dataType: 'text'})
                    .done(function(result) {
                        $('<p>').text((result.trim() === 'OK' ? 'Certificat actualitzat: ' : 'Error: ') + change.id + ' — ' + change.certificat).appendTo(body);
                    }).fail(function() {
                        $('<p>').text('No s’ha actualitzat el registre ' + change.id).appendTo(body);
                    }).always(function() {
                        if (--pending === 0) {
                            button.prop('disabled', false);
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalActualitzarCertificat')).show();
                        }
                    });
            });
        });

});

requestMain.fail(function( jqXHR, textStatus, errorThrown ) {
	errorFunction( jqXHR, textStatus, errorThrown, "Hi ha hagut un error en el request Main: " );
});
