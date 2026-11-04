// S'envia la id de l'element arrastrat juntament amb l'event
function arrastrar_regleta (ev) {
	ev.dataTransfer.setData("Text", ev.target.id);
	$("#" + ev.target.id).addClass("moureElement");
}

/*
	Si deixes anar un element i està fora de rang, t'apareixerà un error i no s'inserirà
	Altrament,
		Si la id que conté les dades de l'event ev conté la paraula «tipus» i el seu pare de l'element és el contenidor de les regletes,
		llavors es tracta d'una regleta que volem afegir en el marc de treball:
			- Afegim una regleta centrada en el lloc indicat per el ratolí amb la mida corresponent al zoom indicat.
			- Incrementem el nombre d'elements del tipus de la regleta
		Si la id que conté les dades de l'event ev conté la paraula «tipus», però el seu pare de l'element no és el contenidor de les regletes,
		llavors es tracta d'una regleta que ja està en el marc de treball i la volem canviar de lloc:
			- Col·loquem la regleta en el lloc indicat per el ratolí
		Si la id conté la paraula «texts_marc», es tracta d'un input de tipus text
			- Col·loquem el text en el lloc indicat per el ratolí
*/
function drop_element (ev){
	ev.preventDefault(); //prevé que el navegador faci la funció per defecte

	var data, contingut_data, num_elements, id_nou, nou_node, att1, att2;

	data = ev.dataTransfer.getData("Text"); //obtens el contingut Text de l'element arrastrat

	$("#" + data).removeClass("moureElement");

	var width_pare = parseInt($("#container_marc_de_treball").width());
	var height_pare = parseInt($("#container_marc_de_treball").height());

	//Si l'element quedarà fora de rang, t'apareix un error i no s'inserei l'element
	//if ((event.clientY - ev.target.getBoundingClientRect().top - $("#" + data).height()/2)>=0 && (event.clientX - ev.target.getBoundingClientRect().left - $("#" + data).width()/2 >=0) && (event.clientY - ev.target.getBoundingClientRect().top + $("#" + data).height() <=height_pare) && (event.clientX - ev.target.getBoundingClientRect().left + $("#" + data).width() <= width_pare))
	if ((event.clientY - ev.target.getBoundingClientRect().top - $("#" + data).height()/2)>=0 && (event.clientX - ev.target.getBoundingClientRect().left - $("#" + data).width()/2 >=0))
	{
		/*Si la id conté la paraula tipus, es tracta del div d'una regleta i el seu pare és el contenidor de les regletes,
		incrementem el nombre d'elements*/
		if (data.toLowerCase().indexOf("tipus") >= 0 && $("#"+data).parent().attr("id")=="container_regletes") {

			//obtenim el contingut de l'element arrastrat (regleta)
			contingut_data = document.getElementById(data).innerHTML;

			//incrementem el nombre de elements que hi ha del tipus
			num_elements = parseInt($("#num_"+data).html())+1;
			$("#num_" + data).html(num_elements);

			//id del nou element a inserir
			id_nou = data + "_" + num_elements;

			nou_node = document.createElement("DIV");

			att1 = document.createAttribute("class");
			att1.value = 'regleta ' + data;
			att2 = document.createAttribute("id");
			att2.value = id_nou;

			nou_node.setAttributeNode(att1);
			nou_node.setAttributeNode(att2);
			nou_node.setAttribute('draggable', true);
			nou_node.setAttribute('ondragstart', 'arrastrar_regleta(event)');
			nou_node.setAttribute('onmouseover', 'mostrarEliminarElement()');
			nou_node.setAttribute('onmouseout', 'amagarEliminarElement()');

			//fem una còpia del tipus de la regleta i l'afegim en el marc de treball
			ev.target.appendChild(nou_node);

			//col·loquem la nova regleta en el lloc indicat per el ratolí
			$("#" + id_nou).css("top",event.clientY - ev.target.getBoundingClientRect().top - $("#" + id_nou).height()/2 + 'px');
			$("#" + id_nou).css("left",event.clientX - ev.target.getBoundingClientRect().left - $("#" + id_nou).width()/2+ 'px');
			$("#" + id_nou).css("position", "absolute");

			//calculem la mida a partir de la mida predefinida del tipus de regleta * per la proporció del zoom actual
			$("#" + id_nou).width(parseFloat($("#" + data).width()) * parseFloat($("#proporcio_mida_actual_elements").html()));
			$("#" + id_nou).height(parseFloat($("#" + data).height()) * parseFloat($("#proporcio_mida_actual_elements").html()));

			$("#" + id_nou).on("ondragstart","arrastrar_regleta(event)");

		}
		else if (data.toLowerCase().indexOf("tipus") >= 0 && $("#"+data).parent().attr("id")!="container_regletes") {
			//col·loquem la regleta en el lloc indicat per el ratolí
			$("#" + data).css("top",event.clientY - ev.target.getBoundingClientRect().top - $("#" + data).height()/2 + 'px');
			$("#" + data).css("left",event.clientX - ev.target.getBoundingClientRect().left - $("#" + data).width()/2+ 'px');
		}
		//Si la id conté la paraula texts_marc, es tracta d'un input text
		else if (data.toLowerCase().indexOf("texts_marc") >= 0) {
			//col·loquem el text en el lloc indicat per el ratolí
			$("#" + data).css("top",event.clientY - ev.target.getBoundingClientRect().top - $("#" + data).height()/2 + 'px');
			$("#" + data).css("left",event.clientX - ev.target.getBoundingClientRect().left - $("#" + data).width()/2+ 'px');
		}
	}
	else {
		console.log("EVENT.clientY: "+event.clientY);
		console.log("EV.target.getBoundingClientRect().top: "+ev.target.getBoundingClientRect().top);
		console.log("DATA.height/2: "+$("#" + data).height()/2);

		console.log("EVENT.clientX: "+event.clientX);
		console.log("EV.target.getBoundingClientRect().left: "+ev.target.getBoundingClientRect().left);
		console.log("DATA.width/2: "+$("#" + data).width()/2);

		/* console.log("EVENT.clientY: "+event.clientY);
		console.log("EV.target.getBoundingClientRect().top: "+ev.target.getBoundingClientRect().top);
		console.log("DATA.height: "+$("#" + data).height());
		console.log("height pare: "+height_pare);

		console.log("EVENT.clientX: "+event.clientX);
		console.log("EV.target.getBoundingClientRect().top: "+ev.target.getBoundingClientRect().left);
		console.log("DATA.width: "+$("#" + data).width());
		console.log("width pare: "+width_pare); */


		//alerta d'un element fora de rang
		if($("#alert_fora_de_rang").length == 0)
			$("#container_marc_de_treball").append("<div id=\"alert_fora_de_rang\" class=\"alert alert-warning alert-dismissable fade in\"><a href=\"#\" class=\"close\" data-dismiss=\"alert\" aria-label=\"close\">&times;</a><strong>¡Aviso!</strong> El elemento está fuera del marco de trabajo</div>");
	}
}

//Permet que es pogui deixar anar elements.
function permetre_drag (ev){
	//prevé que el navegador faci la funció per defecte
	ev.preventDefault();
}
