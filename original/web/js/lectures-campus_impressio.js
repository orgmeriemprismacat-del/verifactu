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

$('body').on('click', '.descarregar-pdf-lectura', function() {
  var nomFitxer;
  if ( $(this).hasClass('m1') ) nomFitxer = "lectura-m1.pdf";
  if ( $(this).hasClass('m2') ) nomFitxer = "lectura-m2.pdf";
  if ( $(this).hasClass('m3') ) nomFitxer = "lectura-m3.pdf";

  // var link = document.createElement('a');
  // link.href = "https://www.prisma.cat/documents/material/eines/" + nomFitxer + "?ver=4.1";
  // link.download = nomFitxer;
  // link.click();

  var doc = new jsPDF();
  var elementHTML = "<div class='print'>" + $('#contentPage').html() + "</div>";
  console.log(elementHTML);
  var specialElementHandlers = {
      '#elementH1': function (element, renderer) {
          return true;
      }
  };
  doc.fromHTML(elementHTML, 15, 15, {
      'width': 170,
      'elementHandlers': specialElementHandlers
  });

  // Save the PDF
  doc.save(nomFitxer + '.pdf');
});
$('body').on('click', '.descarregar-pdf-imatges', function() {
  var nomFitxer;
  if ( $(this).hasClass('m1') ) nomFitxer = "lectura-m1.pdf";
  if ( $(this).hasClass('m2') ) nomFitxer = "lectura-m2.pdf";
  if ( $(this).hasClass('m3') ) nomFitxer = "lectura-m3.pdf";

  console.log('descarrega'+nomFitxer);

  // var link = document.createElement('a');
  // link.href = "https://www.prisma.cat/documents/material/eines/" + nomFitxer + "?ver=4.1";
  // link.download = nomFitxer;
  // link.click();

  var doc = new jsPDF('landscape');
  var elementHTML = $('#contentImg')[0];
  doc.fromHTML(elementHTML, 15, 15, {
      'width': 180
  });

  // Save the PDF
  doc.save('annex-' + nomFitxer + '.pdf');
});

$('.embed-videos').each(function() {
  var id = $(this).attr('id').split('-')[1];
  var val = $(this).attr('src');
  var val = "https://www.prisma.cat/documents/material/eines/" + window.location.href.split('/')[window.location.href.split('/').length-1] + "#" + $(this).attr('id');
  var textPortada = $(this).prev().prev().prev();
  textPortada = textPortada.find("p").html();
  console.log(val);
  if (val) {
    $('#qr-' + id).qrcode(val);
    $('#qr-' + id).append( "<p class='llegenda text-center mt-2'><span>Vídeo " + id + ".</span> " + textPortada + "</p>" );
  } else {
    console.log("No s'ha trobat cap URL per generar del video " + $(this).attr('id'));
  }
});

$('.url-biblio').each(function() {
  var cnt = $(this).html();
  $(this).next().html(cnt);
  $(this).find('a').html('aquí');
  var cntAnt = $(this).html().replace("Disponible", "Disponible a");
  $(this).html(cntAnt);
});

let cntImg = '';


$(document).ready(function(){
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

    $("img.imatge").each(function() {
    	cntImg += "<img id = '" + $(this).attr('id') + "' src='" + $(this).attr('src') + "'  class='" + $(this).attr('class') + "' />";
    	var llegenda = $(this).next();
    	cntImg += "<p   class='" + llegenda.attr('class') + "'>" + llegenda.html() + "</p>";
    });

    $('.annex-imatges').html(cntImg);

});
