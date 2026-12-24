let urlPagina = window.location.pathname.split('?')[0];
let path = "/ajax/";

/* Cada vegada que es faci una crida d'un ajax, s'executarà la funció mostrarModalLoading().
Cada vegada que finalitza la crida d'un ajax, s'executarà la funció amagarLoadingModal(). */
$(document).bind("ajaxSend", function(){
	mostrarModalLoading();
}).bind("ajaxComplete", function(){
	amagarLoadingModal();
});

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

		$('#resultats-cerca').on('click', '.btn-action', function() {
			var idForumPost = $(this).attr('id').split('_')[2];
			link = "https://campus.prisma.cat/mod/forum/discuss.php?d=" + idForumPost;
			window.open(link, '_blank');
		});

		$('#resultats-cerca').on('click', '.changeAct ', function() {
			if ( $(this).hasClass('lightGreen') ) {
				$(this).addClass('lightRed');
				$(this).removeClass('lightGreen');
				$(this).html('NO CANVIAR');
			}
			else {
				$(this).addClass('lightGreen');
				$(this).removeClass('lightRed');
				$(this).html('CANVIAR');
			}
		});


		$('#resultats-cerca').on('click', '#canviarForumsPreg', function() {
			canviarForumsPreg();
		});
});

requestMain.fail(function( jqXHR, textStatus, errorThrown ) {
	errorFunction( jqXHR, textStatus, errorThrown, "Hi ha hagut un error en el request Main: " );
});


function canviarForumsPreg() {
    const selected = $("#resultats-cerca .changeAct.lightGreen");
    if (!selected.length) {
        amagarLoadingModal();
        afegirHeaderModalError("Oops...!");
        afegirTextModalError("Has de marcar com a mínim una pregunta!");
        mostrarModalError();
        return;
    }
    const button = $('#canviarForumsPreg');
    if (button.prop('disabled')) return;
    button.prop('disabled', true);
    mostrarModalLoading();
    let pending = selected.length, errors = 0;
    selected.each(function () {
        const ids = this.id.split('-');
        $.ajax({
            url: path + "cursos/updateCanvisForumsPreguntesRespostes.php",
            global: false,
            method: "POST",
            headers: {"X-CSRF-Token": $('meta[name="forums-csrf"]').attr('content')},
            data: {idCurs: ids[2], idForum: ids[1]},
            dataType: "html"
        }).done(function (msg) {
            if (msg.toLowerCase().includes('error')) errors++;
        }).fail(function () { errors++; }).always(function () {
            if (--pending !== 0) return;
            button.prop('disabled', false);
            amagarLoadingModal();
            if (errors) {
                afegirHeaderModalError("Alerta!");
                afegirTextModalError("Operacions no confirmades: " + errors);
                mostrarModalError();
            } else {
                afegirHeaderModalSuccess("Canvis aplicats!");
                afegirTextModalSuccess();
                mostrarModalSuccess();
            }
        });
    });
}
