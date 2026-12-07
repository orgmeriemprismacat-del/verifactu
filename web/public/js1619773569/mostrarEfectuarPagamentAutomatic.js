var marginTop, path = window.location.origin + '/';

function mostrarHeaderFooter() {
	$.ajax({
		async: !0,
		url: path + "ajax/mostrar_header_2.php",
		cache: !0,
		type: "GET",
		success: function(pagina) {
			$("header").html(pagina);
			$('.closebtn').css('display', 'none');
			if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
				$('.navbar-nav > li').addClass('mobile');
			} else {
				$('.navbar-nav > li').addClass('computer');
			}
			$('.prisma-header').on('focus', '.form-control', function() {
				$(this).next().next().addClass('active');
			});
			$('.prisma-header').on('blur', '.form-control', function() {
				if ($(this).val().trim() == '')
					$(this).next().next().removeClass('active');
			});
		}
	});
	$.ajax({
		async: !0,
		url: path + "ajax/mostrar_footer_2.php",
		cache: !0,
		type: "GET",
		success: function(pagina) {
			$("footer").html(pagina);
			if (/^pay(?:-dev|-test|-pre)?\.prisma\.cat$/.test(window.location.hostname)) $(".form-footer").remove();

			$('.form-footer').on('focus', '.form-control', function() {
				$('.form-footer label').hide();
			});
			$('.form-footer').on('blur', '.form-control', function() {
				if ($('#adreca-electronica').val().trim() == '')
					$('.form-footer label').show();
			});

			function mostrarErrorButlleti(missatgeError) {
				$('#modalErrorBody').html(missatgeError);
				$('#modalError').modal('show')
			}

			function mostrarSuccessButlleti(missatgeSuccess) {
				$('#modalOkBody').html(missatgeSuccess);
				$('#modalOK').modal('show');
			}

			function validacioCorreuButlleti() {
	var email = $.trim($('#adreca-electronica').val() || '');
	if (email === '') return 'Cal omplir el camp';
	if (email.length > 254 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || /[<>()\[\],;:\r\n"]/.test(email) || email.includes(String.fromCharCode(92))) return 'El correu electrònic no és vàlid';
	return '';
}

			$('.form-footer').on('click', '#news', function() {
				if (validacioCorreuButlleti() != '') {
					var missatgeError = "<p>Cal omplir el camp de l'adreça electrònica.</p>";
					mostrarErrorButlleti(missatgeError);
				} else {
					var correu = $.trim($('#adreca-electronica').val() || '');
					var comprovaSpam = $.trim($("#butlletiSpam").val() || '');
					$.ajax({error:function(){mostrarErrorButlleti("<p>No s'ha pogut tramitar la sol·licitud. Torna-ho a provar més tard.</p>");},data:{correu:correu,comprova:comprovaSpam},
						url: path + "ajax/mailingNou.php",
						cache: !1,
						type: "POST",
						success: function(message) {
							if (message == "ok") {
								var missatgeConsultaOK = "<p>Sol·licitud registrada; la subscripció queda pendent de confirmació.</p>";
								missatgeConsultaOK += "<p>La sol·licitud requereix confirmació. Revisa el correu ";
								missatgeConsultaOK += "<strong><span class='correu_consulta'>" + correu + "</span></strong>.</p>";
								missatgeConsultaOK += "<p>Si el missatge no arriba en 15 minuts, revisa la carpeta del correu brossa. ";
								missatgeConsultaOK += "<p>Gr&agrave;cies per confiar en PrisMa!</p>";
								mostrarSuccessButlleti(missatgeConsultaOK)
							} else {
								mostrarErrorButlleti(message)
							}
						}
					})
				}
			});

			function checkAcceptCookies() {
				if (localStorage.getItem("acceptCookies") == 'true') {
					$('#cntCookies').hide();
				}
			}
			$('#cntCookies').remove();
		}
	})
}

function acceptCookies() { $('#cntCookies').hide(); }
mostrarHeaderFooter();
var urlPagina = window.location.pathname.split('?')[0];
if (urlPagina.substr(-1) == "/") urlPagina = urlPagina.substr(0, urlPagina.length - 1);
var dispositiu;
if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
	dispositiu = "mobil";
	$('#boto-tancar').css('display', 'none');
	$('#top-menu').remove()
} else {
	dispositiu = "ordinador"
}

function efectuarPagament() {
	var codiCurs = $("#codiCurs").html().trim(),
		 titol = $("#titol").html().trim(),
		 dni = $("#dni").html().trim(),
		 nomTit = $("#nom-titular").html().trim(),
		 importPag = $("#import").html().trim(),
		 importPagat = $("#importPagat").html().trim(),
		 frac = $("#frac").html().trim(),
		 email = $("#email").html().trim();

 	if (frac=='0') preu=importPag;
	else preu=importPagat;

	if (codiCurs!='' && titol!='' && dni!='' && nomTit!='' && importPag!='') {
		$("#form_enviar_dades").click(function(e) {
					$('#frm').submit();
		});
		$("#form_cancelar_dades").click(function(e) {
			var pagina = '<h1>Pagament ajornat</h1>';
			pagina += "<div class='d-flex flex-column tota-pagina'> ";
			pagina += "<div class='container'><div class='row'>";
			pagina += "<div class='d-flex flex-column sense-border align-items-center w-100 mb-4'>";
			pagina += "<p>Quan vulguis efectuar el pagament, podràs fer-ho mitjançant ";
			pagina += "l’enllaç que has rebut en el missatge de confirmació de la ";
			pagina += "inscripció a	l'adreça <span class='font-weight-bold email'>"
			pagina += email+"</span>. </p>";
			pagina += "<p>Si no trobes el missatge ni a la safata d'entrada ni al ";
			pagina += "correu brossa (<em>spam</em>), contacta amb nosaltres al ";
			pagina += "telèfon 972 21 75 65 o a ";
			pagina += "<span class='font-weight-bold email'>secretaria@prisma.cat</span>. </p>";
			pagina += "</div></div></div></div>";

			$('#cnt-pagament').html(pagina);
		});
	}
	else {
		$.ajax({
			url: path + "ajax/mostrarErrorEfectuarPagamentAutomatic.php",
			cache: false,
			type: "GET",
			success: function(pagina) {
				$('#cnt-pagament').html(pagina);
			}
		});
	}


}
efectuarPagament();

function adjustStyle() {
	screenWidth = parseInt($(this).width());
	//footer
	if (screenWidth < 425) {
		$('.sense-format > .panel').css('display', 'none');
		$('.accordion-footer').removeClass('active');
		$('.accordion-footer').click(function() {
			this.classList.toggle("active");
			var panel = this.nextElementSibling;
			if (panel.style.display === "block") {
				panel.style.display = "none";
				panel.style.maxHeight = null
			} else {
				panel.style.display = "block";
				panel.style.maxHeight = panel.scrollHeight + "px"
			}
		})
	} else {
		$('.accordion-footer').unbind();
		$('.accordion-footer').removeClass('active');
		$('.sense-format > .panel').css('display', 'block')
	}
}

$(function() {
	adjustStyle();

	$(window).resize(function() {
		adjustStyle();
	});
});

function openNav() {
	$(".navbarPrisma").css('width', '270px');
	$('.closebtn').css('display', 'block');
	$('.navBarPrisma').addClass('width-100');
	$("#pagina").addClass('sideNavBarPrismaObert');
	$("#pagina > .container").addClass('sideNavBarContainerPrismaObert');
	$('body').css('overflow-y', 'hidden')
}

function closeNav() {
	$(".navbarPrisma").css('width', '0');
	$('.closebtn').css('display', 'none');
	$('.navBarPrisma').removeClass('width-100');
	$("#pagina").removeClass('sideNavBarPrismaObert');
	$("#pagina > .container").removeClass('sideNavBarContainerPrismaObert');
	$('body').css('overflow-y', 'auto')
}
window.onscroll = function() {
	noPerdreHeader()
};

function noPerdreHeader() {
	if (document.body.scrollTop > 0 || document.documentElement.scrollTop > 0) {
		$('#top-menu').css('display', 'none');
		$('#nav-header').css('position', 'fixed');
		$('#nav-header').css('top', '0')
	} else {
		if (!(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)))
			$('#top-menu').css('display', 'block');
		$('#nav-header').css('position', 'inherit')
	}
}

