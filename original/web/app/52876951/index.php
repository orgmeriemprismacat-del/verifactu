<?php
  $elements_url = explode("/", $_SERVER["HTTP_REFERER"]);
  if ($elements_url[2] == "s590180285.mialojamiento.es") {
    $acces = true;
  }
?>

<!DOCTYPE html>
<html lang="ca">
<head>
  <title>Regletas</title>
  <!-- Required meta tags -->
  <meta charset="utf-8">
  <!-- Responsive meta tag -->
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <!-- Theme color -->
  <meta name="theme-color" content="#303B5B">
  <!-- Descripció de la pàgina -->
  <meta name="Description" content="Juego de regletas de PrisMa">

  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/font-awesome/4.4.0/css/font-awesome.min.css">
  <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.6.3/css/all.css">
  <!-- Bootstrap core CSS -->
  <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.1.0/css/bootstrap.min.css">
  <!-- Material Design Bootstrap -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/mdbootstrap/4.7.0/css/mdb.min.css">

  <!-- Variables -->
  <link rel="stylesheet" href="css/variables.css">
  <!-- @media > 1200px -->
  <link rel="stylesheet" href="css/media_extra_large_devices.css" media="screen and (min-width:1200px)">
  <!-- @media >992px i < 1200 px -->
  <link rel="stylesheet" href="css/media_large_devices.css" media="screen and (max-width:1200px)">
  <!-- @media <992px > 768 px -->
  <link rel="stylesheet" href="css/media_medium_devices.css" media="screen and (max-width:992px)">
  <!-- @media <768px > 600 px -->
  <link rel="stylesheet" href="css/media_small_devices.css" media="screen and (max-width:768px)">
  <!-- @media <600px >350px -->
  <link rel="stylesheet" href="css/media_extra_small_devices.css" media="screen and (max-width:600px)">
  <!-- @media <350px -->
  <link rel="stylesheet" href="css/media_extra_extra_small_devices.css" media="screen and (max-width: 370px)">
  <!-- Reglets -->
 <link rel="stylesheet" href="css/components.css">
 <!-- Botons per operar el canvas -->
 <link rel="stylesheet" href="css/botons.css">
 <!-- Estructura del lloc web -->
 <link rel="stylesheet" href="css/estructura.css">
 <!-- Alertes -->
 <link rel="stylesheet" href="css/alertes.css">

 <!-- JQuery -->
 <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
 <!-- Browser -->
 <script src="https://cdnjs.cloudflare.com/ajax/libs/bowser/1.9.4/bowser.min.js"></script>

</head>
<body>

<?php
if($acces)
{
?>

<div id="app" class="container text-center" style="display: none; margin-top: 15px; margin-bottom: 15px; height: 80%; width: 100%;">
  <div class="row content" style="height: 100%;">
	<div class="col-sm-4 col-md-5 col-lg-4 sidenav" style="padding-left: 0px;">
	  <div class="well no-seleccionable" id="containet_regletes">
		<div id="tipus_1" class="regleta tipus_1"></div>
		<div id="tipus_2" class="regleta tipus_2"></div>
		<div id="tipus_3" class="regleta tipus_3"></div>
		<div id="tipus_4" class="regleta tipus_4"></div>
		<div id="tipus_5" class="regleta tipus_5"></div>
		<div id="tipus_6" class="regleta tipus_6"></div>
		<div id="tipus_7" class="regleta tipus_7"></div>
		<div id="tipus_8" class="regleta tipus_8"></div>
		<div id="tipus_9" class="regleta tipus_9"></div>
		<div id="tipus_10" class="regleta tipus_10"></div>
	  </div>
	  <div class="well no-seleccionable" id="botons_mes_gran_1200">
		<button id="rotate_left_U" class="btn btn-primary" aria-label="Rotate_left" type="button" data-toggle="tooltip" data-html="true" title="Gira la regleta marcada 45º hacia la izquierda"><i class="fas fa-undo-alt"></i></button>
		<button id="rotate_right_U" class="btn btn-primary" aria-label="Rotate_right" type="button" data-toggle="tooltip" data-html="true" title="Gira la regleta marcada 45º hacia la derecha"><i class="fas fa-redo-alt"></i></button>
		<button id="trash_U" class="btn btn-primary" aria-label="Trash" type="button" data-toggle="tooltip" data-html="true" title="Elimina la regleta marcada"><i class="fas fa-times"></i></button>
		<button id="bring_front_U" class="btn btn-primary" aria-label="Bring Under" type="button" data-toggle="tooltip" data-html="true" title="Pasa la regleta delante de todas las demás"><img alt="boto_bring_under" src="https://camo.githubusercontent.com/8ffd4c6d2da6624ddd477387fc85dcbd2da0ad4c/68747470733a2f2f662e636c6f75642e6769746875622e636f6d2f6173736574732f3831393434362f3934393139342f63363131396566362d303337382d313165332d393538392d6633383931313335386132622e706e67" style="margin-top: -4px;"></button>
		<button id="bring_under_U" class="btn btn-primary" aria-label="Bring Front" type="button" data-toggle="tooltip" data-html="true" title="Pasa la regleta detrás de todas las demás"><img alt="boto_bring_front" src="https://camo.githubusercontent.com/2aa7e01edeebcaf694cd496f91c51bb30a66cc3a/68747470733a2f2f662e636c6f75642e6769746875622e636f6d2f6173736574732f3831393434362f3934393139352f63363431633234382d303337382d313165332d383962352d3132656333326564313431652e706e67" style="margin-top: -4px;"></button>
		<div style="clear: both;"></div>
		<a id="download_U" aria-label="Download"><button id="download_b" class="btn btn-primary" aria-label="Download" type="button" data-toggle="tooltip" data-html="true" title="Descarga una imagen del espacio de trabajo" data-placement='bottom'><i class="fas fa-download"></i></button></a>
		<button id="write_U" class="btn btn-primary" aria-label="Write" type="button" data-toggle="tooltip" data-html="true" title="Añade un texto al espacio de trabajo" data-placement='bottom'><i class="fas  fa-font"></i></button>
		<span data-toggle="modal" data-target="#modal_eliminar_tot"><button id="trash_all_U" class="btn btn-primary" aria-label="Trash All" type="button" data-toggle="tooltip" data-html="true" title="Elimina todo el contenido del espacio de trabajo" data-target="#modal_eliminar_tot" data-placement='bottom'><i class="fas fa-trash"></i></button></span>
		<span data-toggle="modal" data-target="#modal_help"><button id="help_U" class="btn btn-primary" aria-label="Help" type="button" data-toggle="tooltip" data-html="true" title="Explicación de los componentes y funcionamiento de la aplicación" data-placement='bottom'><i class="fas fa-question" style="font-size: 1.1rem;"></i></button>
	  </div>
	  <div class="well no-seleccionable" id="botons_1200">
		<button id="rotate_left_L" class="btn btn-primary" aria-label="Rotate_left" type="button" data-toggle="tooltip" data-html="true" title="Gira la regleta marcada 45º hacia la izquierda"><i class="fas fa-undo-alt"></i></button>
		<button id="rotate_right_L" class="btn btn-primary" aria-label="Rotate_right" type="button" data-toggle="tooltip" data-html="true" title="Gira la regleta marcada 45º hacia la derecha"><i class="fas fa-redo-alt"></i></button>
		<button id="trash_L" class="btn btn-primary" aria-label="Trash" type="button" data-toggle="tooltip" data-html="true" title="Elimina la regleta marcada"><i class="fas fa-times"></i></button>
		<button id="bring_front_L" class="btn btn-primary" aria-label="Bring Under" type="button" data-toggle="tooltip" data-html="true" title="Pasa la regleta delante de todas las demás"><img alt="boto_bring_under" src="https://camo.githubusercontent.com/8ffd4c6d2da6624ddd477387fc85dcbd2da0ad4c/68747470733a2f2f662e636c6f75642e6769746875622e636f6d2f6173736574732f3831393434362f3934393139342f63363131396566362d303337382d313165332d393538392d6633383931313335386132622e706e67" style="margin-top: -4px;"></button>
		<button id="bring_under_L" class="btn btn-primary" aria-label="Bring Front" type="button" data-toggle="tooltip" data-html="true" title="Pasa la regleta detrás de todas las demás"><img alt="boto_bring_front" src="https://camo.githubusercontent.com/2aa7e01edeebcaf694cd496f91c51bb30a66cc3a/68747470733a2f2f662e636c6f75642e6769746875622e636f6d2f6173736574732f3831393434362f3934393139352f63363431633234382d303337382d313165332d383962352d3132656333326564313431652e706e67" style="margin-top: -4px;"></button>
		<div style="clear: both;"></div>
		<a id="download_L" aria-label="Download"><button id="download_b" class="btn btn-primary" aria-label="Download" type="button" data-toggle="tooltip" data-html="true" title="Descarga una imagen del espacio de trabajo" data-placement='bottom'><i class="fas fa-download"></i></button></a>
		<button id="write_L" class="btn btn-primary" aria-label="Write" type="button" data-toggle="tooltip" data-html="true" title="Añade un texto al espacio de trabajo" data-placement='bottom'><i class="fas  fa-font"></i></button>
		<span data-toggle="modal" data-target="#modal_eliminar_tot"><button id="trash_all_L" class="btn btn-primary" aria-label="Trash All" type="button" data-toggle="tooltip" data-html="true" title="Elimina todo el contenido del espacio de trabajo" data-target="#modal_eliminar_tot" data-placement='bottom'><i class="fas fa-trash"></i></button></span>
		<span data-toggle="modal" data-target="#modal_help"><button id="help_L" class="btn btn-primary" aria-label="Help" type="button" data-toggle="tooltip" data-html="true" title="Explicación de lis componentes y funcionamiento de la aplicación" data-placement='bottom'><i class="fas fa-question" style="font-size: 1.1rem;"></i></button>
	  </div>
	  <div id="exclusivitat_prisma">
		<p id="text-exclusiu">Esta aplicación es de uso exclusivo para el Campus Virtual</p>
		<div style="clear: both;"></div>
	  </div>
	  <div id="contenidor_alertes_mes_gran_1200" class="no-seleccionable">
	  </div>
	</div>

	<div id="container_canvas" class="col-sm-8 col-md-7 col-lg-8 text-left content_canvas">
	</div>
	<div id="contenidor_alertes_1200">
	 </div>
  </div>

  <!-- Modal: Estàs segur d'eliminar-ho tot?-->
  <div class="modal fade" id="modal_eliminar_tot" role="dialog">
	<div class="modal-dialog">
	  <div class="modal-content">
		<div class="modal-header">
			<h5 class="modal-title modal-warining" id="exampleModalLabel">¡Alerta!</h5>
			<button type="button" class="close" data-dismiss="modal" aria-label="Close">
			  <span aria-hidden="true">&times;</span>
			</button>
		</div>
		<div class="modal-body">
		  <p>¿Estás seguro de que quieres eliminar todo el espacio de trabajo?</p>
		</div>
		<div class="modal-footer">
		  <button id="trash_correct" type="button" class="btn btn-primary" data-dismiss="modal" onClick="trash_all()">Sí</button>
		  <button id="trash_ignore" type="button" class="btn btn-close-warning" data-dismiss="modal">No</button>
		</div>
	  </div>
	</div>
  </div>
  <!-- Fi Modal: Estàs segur d'eliminar-ho tot? -->

  <!-- Modal: Ajuda-->
  <div class="modal fade" id="modal_help" role="dialog">
	<div class="modal-dialog modal-lg">
	  <div class="modal-content">
		<div class="modal-header">
			<h5 class="modal-title modal-warining" id="exampleModalLabel">Ayuda</h5>
			<button type="button" class="close" data-dismiss="modal" aria-label="Close">
			  <span aria-hidden="true">&times;</span>
			</button>
		</div>
		<div class="modal-body">
		  <ul class="nav nav-tabs">
			<li><a class="active show" href="#estructura">Estructura</a></li>
			<li><a href="#components">Botones</a></li>
			<li><a href="#funcionament">Funcionamiento</a></li>
		  </ul>

		  <div class="tab-content">
			<div id="estructura" class="help_section tab-pane fade in active">
				<p>La estructura de la aplicación se divide en tres bloques:</p>
				<ul class="fa-ul">
					<li><i  class="fas fa-caret-right"></i>Las regletas.</li>
					<li><i  class="fas fa-caret-right"></i>El espacio de trabajo.</li>
					<li><i  class="fas fa-caret-right"></i>Los botones para poder trabajar en el espacio de trabajo.</li>
				</ul>

				<h5>Regletas</h5>
				<p>En este bloque hay las diferentes regletas con las que se puede trabajar.</p>
				<p>Haciendo doble clic sobre una regleta, esta se añadirá en el espacio de trabajo.</p>
				<p style="text-align: center;"><img class="screen_width_all" src="img/imatge_marc_bloc_reglets.jpg" alt="Imagen en la que se destaca el bloque de las regletas en la aplicación web" /></p>

				<h5>Espacio de trabajo</h5>
				<p>Este bloque corresponde al marco donde se podrán manipular las regletas.</p>
				<p style="text-align: center;"><img class="screen_width_all"  src="img/imatge_marc_bloc_espai_treball.jpg" alt="Imagen en la que se destaca el bloque del espacio de trabajo en la aplicación web" /></p>

				<h5>Botones</h5>
				<p>En este bloque hay diferentes botones con los que se puede trabajar.</p>
				<p>Para realizar cualquier acción, antes de clicar el botón es necesario tener marcada una regleta (en la pestaña «Funcionamiento» se explica cómo hacerlo).</p>
				<p style="text-align: center;"><img src="img/botons_sobre_reglets.jpg" alt="Botones que necesitan tener una regleta marcada" /></p>
				<p>Se puede ver la descripción de las acciones de cada botón al pasar el cursor por encima.</p>
				<p style="text-align: center;"><img src="img/boto_tooltip.jpg" alt="Imagen que indica como se visualiza la breve descripción de un botón" /></p>
				<p style="text-align: center;"><img  class="screen_width_all" src="img/imatge_marc_bloc_botons.jpg" alt="Imagen en la que se destaca el bloque de las regletas en la aplicación web" /></p>
			</div>
			<div id="components" class="help_section tab-pane fade">
				<div id="taula_explicacio_botons" class="table-responsive">
					<table class="table help_section">
					<tbody>
						<tr>
							<th scope="row"><i class="fas fa-undo-alt"></i></th>
							<td>Se gira hacia la izquierda 45º la regleta marcada.</td>
							<th scope="row"><i class="fas fa-download"></i></th>
							<td>Se descarga una imagen del espacio de trabajo.</td>
						</tr>
						<tr>
							<th scope="row"><i class="fas fa-redo-alt"></i></th>
							<td>Se gira hacia la derecha 45º la regleta marcada.</td>
							<th scope="row"><i class="fas fa-font"></i></th>
							<td>Se inserta un campo de texto en el espacio de trabajo.</td>
						</tr>
						<tr>
							<th scope="row"><i class="fas fa-times"></i></th>
							<td>Se elimina la regleta marcada.</td>
							<th scope="row"><i class="fas fa-trash"></i></th>
							<td>Se elimina todo el contenido del espacio de trebajo.</td>
						</tr>
						<tr>
							<th scope="row"><img src="img/bring_front.jpg" /></th>
							<td>Se pasa la regleta marcada a primer plano, delante de todas las demás regletas del espacio de trabajo.</td>
							<th scope="row"><i class="fas fa-search-plus"></i></th>
							<td>Se amplía la representación visualizada del espacio de trabajo.</td>
						</tr>
						<tr>
							<th><img src='img/bring_front.jpg' /></th>
							<td>Se pasa la regleta marcada al fondo, detrás de todas las demás regletas del espacio de trabajo.</td>
							<th scope="row"><i class="fas fa-search-minus"></i></th>
							<td>Se reduce la representación visualizada del espacio de trabajo.</td>
						</tr>
					</tbody>
					</table>
				</div>
			</div>
			<div id="funcionament" class="help_section tab-pane fade">
				<p>Para añadir una regleta al espacio de trabajo, antes se debe seleccionar del bloque de regletas haciendo doble clic encima.</p>
				<p>Al clicar encima de una regleta del espacio de trabajo, aparece un recuadro enmarcándola y, en la parte superior de este marco, un pequeño cuadro que permite girar libremente a la regleta (para hacerlo solo se debe clicar y, manteniendo apretado el botón del ratón, moverlo libremente).</p>
				<p>Para aplicar las acciones de los botones en una regleta del espacio de trabajo, antes se debe seleccionar haciendo doble clic encima. Cuando se quiera deseleccionar, solo se le deberá volver a hacer doble clic.</p>
				<p align="center"><img src="img/regleta.jpg" alt="Imagen de una regleta" /><img src="img/regleta_enmarcat.jpg" alt="Imagen de una regleta con el marco de rotación"  /><img src="img/regleta_rotacio.jpg" alt="Imagen de una regleta girada" /></p>
				<p>Las acciones que se pueden realizar en las regletas marcadas son las siguientes:</p>
				<ul>
					<li>Girar la regleta 45º hacia la derecha.</li>
					<li>Girar la regleta 45º hacia la izquierda.</li>
					<li>Eliminar una regleta.</li>
					<li>Pasar la regleta a primer plano, delante de todas las regletas.</li>
                          <li>Pasar la regleta al fondo, detrás de todas las regletas.</li>
				</ul>
				<p>Con el botón <button id="write_U" class="btn btn-primary"><i class="fas  fa-font"></i></button> se añade un texto predefinido en el espacio de trabajo. Para editar este texto, debe hacerse doble clic. Para salir de la edición es necesario apretar la tecla <em>Intro</em> para validar los cambios o bien la tecla <em>Escape</em> para cancelarlos. Cuando se guarde el primer cambio, también se modificará el color del texto.</p>
				<p align="center"><img class="text_canvas" src="img/text.jpg" alt="Imagen de un texto insertado en el espacio de trabajo" /><img class="text_canvas" src="img/text_editat.jpg" alt="Imagen de un cambio de texto"  /><img class="text_canvas" src="img/text_modificat.jpg" alt="Imagen de un texto con el cambio de texto realizado" /></p>

				<p>Mantener presionado el botón izquierdo del ratón permite moverse por el espacio de trabajo.</p>
			</div>
			<div id="audiovisual" class="tab-pane fade embed-container">
			  <iframe src='https://www.youtube.com/embed/MBgLsceUHKo' frameborder='0' allowfullscreen></iframe>
			</div>
		  </div>
		</div>
	  </div>
	</div>
  </div>
  <!-- Fi Modal: Ajuda -->


  <div id="num_elements_marc_treball" style="display: none;">
	<div id="num_tipus_1">0</div>
	<div id="num_tipus_2">0</div>
	<div id="num_tipus_3">0</div>
	<div id="num_tipus_4">0</div>
	<div id="num_tipus_5">0</div>
	<div id="num_tipus_6">0</div>
	<div id="num_tipus_7">0</div>
	<div id="num_tipus_8">0</div>
	<div id="num_tipus_9">0</div>
	<div id="num_tipus_10">0</div>

	<div id="num_texts_marc">0</div>
  </div>

  <div id="proporcio_mida_actual_elements" style="display: none;">1</div>
  </div>

 <script>
	$('#app').css('display','initial');
 </script>

  <!-- Bootstrap tooltips -->
  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.4/umd/popper.min.js"></script>
  <!-- Bootstrap core JavaScript -->
  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.2.1/js/bootstrap.min.js"></script>
  <!-- MDB core JavaScript -->
  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/mdbootstrap/4.7.0/js/mdb.min.js"></script>

  <!-- Inici JS -->
  <script type="text/javascript"  src="js/inici.js"></script>

  <!-- Html2canvas JS (Capturar pantalla)-->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/0.4.1/html2canvas.min.js"></script>
  <!-- Konva -->
  <script src="https://unpkg.com/konva@2.4.2/konva.min.js"></script>

  <!-- Canvas JS -->
  <script type="text/javascript"  src="js/canvas.js"></script>
  <!-- Reglets JS -->
  <script type="text/javascript" src="js/regletes.js"></script>
  <!-- Botons JS -->
  <script type="text/javascript" src="js/botons.js"></script>

<?php
}
else {
  echo "<div class='no-session container text-center' style=\"display: initial; margin-top: 10%; margin-bottom: 10%; padding-top: 10%; height: 65%; border: 1px solid var(--border-gray-clar); font-size: 18px;background: #f5f5f5;font-family: 'Arial'\">";
  echo "<p>No es posible acceder a la aplicación</p>";
  echo "<p>Para poder acceder al juego de Regletas, primero debes iniciar sesión en el Campus Virtual.</p></div>";
}
?>


</body>
</html>
