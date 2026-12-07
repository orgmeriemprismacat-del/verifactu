/*
	Mostrarà el botó per eliminar l'element
*/
function mostrarEliminarElement() {
	$(this).html("<div id=\"remove_"+$(this).attr("id")+"\" class=\"remove_element\"><img src=\"./img/remove.png\" style=\"height: 15px;\"></div>");
}

/*
	Amagarà el botó per eliminar l'element
*/
function amagarEliminarElement() {
	$(this).html("");
}