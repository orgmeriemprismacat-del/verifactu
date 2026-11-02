let modul = '';
let pathLectures = 'https://www.prisma.cat/documents/material/';
let pathVideos = 'https://www.prisma.cat/campus/documents/media/';

function mostrar_modal(url, alter) {
  // Get the modal
  var modal = document.getElementById('myModal');
  var modalImg = document.getElementById('imatge');
  var captionText = document.getElementById('caption');
  var span = document.getElementsByClassName('close')[0];

  // modal.style.display = "flex";
  modalImg.src = url;
  modalImg.alt = alter;
  // captionText.innerHTML = alter;

  // When the user clicks on <span> (x), close the modal
  // span.onclick = function() {
  //   modal.style.display = "none";
  // }

  $("#myModal").modal('show');

  $('#modalErrors').on('click', function() {
    $("#myModal").modal('hide');
  });
}

$('body').on('click', '.youtube-btn', function() {
  var videoSrc = $(this).parent().parent().find("iframe")[0].src;
  console.log("video" + videoSrc);
  videoSrc = videoSrc.replace("autoplay=0", "autoplay=1");
  console.log("video" + videoSrc);
  $(this).parent().prev().remove();
  $(this).parent().prev().remove();
  $(this).parent().parent().find("iframe")[0].src = videoSrc;
  $(this).remove();
});

$('.url-biblio').each(function() {
  var cnt = $(this).html();
  $(this).next().html(cnt);
  $(this).find('a').html('aquí');
  console.log('hola: '+$(this).html());
  var cntAnt = $(this).html().replace("Disponible a", "Disponible");
  $(this).html(cntAnt);
});

$(document).ready(function(){
  let nomCurs = $('body').attr('id');
  $('.pujar').click(function() {
    $('body, html').animate({
      scrollTop: '0px'
    }, 300);
  });

  $(window).scroll(function(){
		if( $(this).scrollTop() > 0 ){
			$('.pujar').slideDown(300);
		} else {
			$('.pujar').slideUp(300);
		}
	});

  //mirem quin mòdul és
  if ( $('body').hasClass('m1') ) modul = 'm1';
  else if ( $('body').hasClass('m2') ) modul = 'm2';
  else if ( $('body').hasClass('m3') ) modul = 'm3';
  else if ( $('body').hasClass('m4') ) modul = 'm4';
  else if ( $('body').hasClass('m5') ) modul = 'm5';
  else if ( $('body').hasClass('m6') ) modul = 'm6';

  $('body').on('click', '.descarregar-pdf-lectura', function() {
    var nomFitxer;
    if ( $(this).hasClass('m1') ) nomFitxer = "lectura-m1.pdf";
    if ( $(this).hasClass('m2') ) nomFitxer = "lectura-m2.pdf";
    if ( $(this).hasClass('m3') ) nomFitxer = "lectura-m3.pdf";
    nomFitxer = "lectura-" + modul + ".pdf";

    console.log('descarrega'+nomFitxer);

    var link = document.createElement('a');
    link.href = pathLectures + nomCurs + "/" + nomFitxer + "?ver=5.0";
    link.download = nomFitxer;
    link.click();
  });

  $('body').on('click', '.descarregar-pdf-imatges', function() {
    var nomFitxer;
    if ( $(this).hasClass('m1') ) nomFitxer = "annex-imatges-m1.pdf";
    if ( $(this).hasClass('m2') ) nomFitxer = "annex-imatges-m2.pdf";
    if ( $(this).hasClass('m3') ) nomFitxer = "annex-imatges-m3.pdf";
    nomFitxer = "annex-imatges-" + modul + ".pdf";

    console.log('descarrega'+nomFitxer);

    var link = document.createElement('a');
    link.href = pathLectures + nomCurs + "/" + nomFitxer + "?ver=5.0";
    link.download = nomFitxer;
    link.click();
  });

  $('body').on('click', '.descarregar-pdf-lectura-suport', function() {
    var nomFitxer;
    if ( $(this).hasClass('m1') ) nomFitxer = "lectura-m1.pdf";
    if ( $(this).hasClass('m2') ) nomFitxer = "lectura-m2.pdf";
    if ( $(this).hasClass('m3') ) nomFitxer = "lectura-m3.pdf";
    nomFitxer = "lectura-" + modul + ".pdf";
    console.log('descarrega'+nomFitxer);

    let mywindow = window.open('', 'PRINT', 'height=650,width=1100,top=100,left=150');
    mywindow.document.write("<html><head><title>Lectura</title>");
    mywindow.document.write("<link rel='stylesheet' href='https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css' />");
    mywindow.document.write("<link href='https://fonts.googleapis.com/css?family=Roboto:100,100i,300,300i,400,400i,500,500i,700,700i,900,900i' rel='stylesheet' type='text/css'>");
    mywindow.document.write("<link rel='stylesheet' type='text/css' href='https://www.prisma.cat/css/campus/lectures/estil_lectures.css?ver=10.1'>");
    mywindow.document.write("<link rel='stylesheet' type='text/css' href='https://www.prisma.cat/css/campus/lectures/estil_lectures_print.css?ver10.1'>");
    mywindow.document.write("<link rel='stylesheet' type='text/css' href='https://www.prisma.cat/css/campus/lectures/eines/estil_lectura_m1.css?ver=10.1'>");
    mywindow.document.write("<style>");
    mywindow.document.write(".url-biblio-print, .impresa, .annex-imatges{ display: block !important;}");
    mywindow.document.write("img { page-break-inside: avoid; }");
    mywindow.document.write("@page {size: A4 portrait; }");
    mywindow.document.write(".portada-annex {display: flex !important;}");
    mywindow.document.write("</style>");
    mywindow.document.write("</head><body>");
    mywindow.document.write(document.getElementById("contentPage").innerHTML);
    mywindow.document.write('</body></html>');
  });

  $('body').on('click', '.descarregar-pdf-imatges-suport', function() {
    var nomFitxer;
    if ( $(this).hasClass('m1') ) nomFitxer = "annex-imatges-m1.pdf";
    if ( $(this).hasClass('m2') ) nomFitxer = "annex-imatges-m2.pdf";
    if ( $(this).hasClass('m3') ) nomFitxer = "annex-imatges-m3.pdf";
    nomFitxer = "annex-imatges-" + modul + ".pdf";

    console.log('descarrega'+nomFitxer);

    //versió en horitzontal separades centrades
    let mywindow = window.open('', 'PRINT', 'height=650,width=1100,top=100,left=150');
    mywindow.document.write("<html><head><title>Annex. Imatges</title>");
    mywindow.document.write("<link rel='stylesheet' href='https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css' />");
    mywindow.document.write("<link href='https://fonts.googleapis.com/css?family=Roboto:100,100i,300,300i,400,400i,500,500i,700,700i,900,900i' rel='stylesheet' type='text/css'>");
    mywindow.document.write("<link rel='stylesheet' type='text/css' href='https://www.prisma.cat/css/campus/lectures/estil_lectures.css?ver=10.1'>");
    mywindow.document.write("<link rel='stylesheet' type='text/css' href='https://www.prisma.cat/css/campus/lectures/estil_lectures_print.css?ver10.1'>");
    mywindow.document.write("<link rel='stylesheet' type='text/css' href='https://www.prisma.cat/css/campus/lectures/eines/estil_lectura_m1.css?ver=10.1'>");
    mywindow.document.write("<style>");
    mywindow.document.write(".url-biblio-print, .impresa, .annex-imatges{ display: block !important;}");
    mywindow.document.write("img { page-break-inside: avoid; }");
    mywindow.document.write("@page {size: A4 landscape; }");
    mywindow.document.write(".portada-annex {display: flex !important;}");
    mywindow.document.write("</style>");
    mywindow.document.write("</head><body>");
    mywindow.document.write(document.getElementById("contentImg").innerHTML);
    mywindow.document.write('</body></html>');

  });

  $('.embed-videos').each(function() {
    var idVideo  = $(this).attr('id');
    var id = idVideo.split('-')[1];


    var pathVideo = pathVideos + nomCurs + "/" + modul + "/" + idVideo + "";

    var textPortada = $(this).prev().prev().prev();
    textPortada = textPortada.find("p").html();
    console.log(pathVideo);

    if ( $(this).attr('src') ) {
      $('#qr-' + id).qrcode(pathVideo);
      $('#qr-' + id).append( "<p class='llegenda text-center mt-2'><span>Vídeo " + id + ".</span> " + textPortada + "</p>" );
    } else {
      console.log("No s'ha trobat cap URL per generar del video " + $(this).attr('id'));
    }
  });

  var cntImg = '';

  $("img.imatge").each(function() {
    cntImg += "<div class='cnt-img h-100 d-flex flex-column justify-content-center align-items-center'>";
    cntImg += "<img id = '" + $(this).attr('id') + "' src='" + $(this).attr('src') + "'  class='" + $(this).attr('class') + "' />";
    var llegenda = $(this).next();
    cntImg += "<p class='" + llegenda.attr('class') + "'>" + llegenda.html() + "</p>";
    cntImg += "</div>";
  });

  $('.annex-imatges').html(cntImg);

});
