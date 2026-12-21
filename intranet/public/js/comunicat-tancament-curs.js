/**
 * Comunicats de tancament de curs.
 */
 // Control del procés de registre de comunicats.
let registreEnCurs = false;

// Bloqueig temporal fins a validar el backend.
const REGISTRE_COMUNICATS_HABILITAT = false;

var urlPagina = window.location.pathname.split("?")[0];
let path = "/ajax/", hashUrl = null;
window.location.hash.split("#")[1] && (hashUrl = window.location.hash.split("#")[1].split("/")[1]);
let any = "", mes = "", hores = "", idCursosProv = [], idCursosCercats = [], primeraCerca = 1, numElemntCerc = 0, numResCerc = 0;
var requestMain = $.ajax({ url: path + "mostrarMain.php", method: "GET", data: { url: urlPagina }, dataType: "html" });

/** Inicialitza els filtres i els controls de cerca. */
function activaFuncions() { $(window).click((function () { $(".select .select-list").hide(); $(".select").find("i").removeClass("fa-angle-up").addClass("fa-angle-down"); })); $("#comunicats").on("focus", ".form-control", (function () { $(this).parent().removeClass("element-cercat-marcat"); })); $("#comunicats").on("blur", ".form-control", (function () { "" == $(this).val().trim() ? $(this).removeClass("element-cercat-marcat") : $(this).addClass("element-cercat-marcat"); })); $("#comunicats .select").click((function (a) { a.stopPropagation(); var t = $(this).find("ul"), e = $(this).find("i"); a.preventDefault(); $(this).find("ul").toggle(); t.is(":hidden") ? e.removeClass("fa-angle-up").addClass("fa-angle-down") : e.removeClass("fa-angle-down").addClass("fa-angle-up"); })); $("#comunicats .select").on("click", "li", (function (a) { $("#modalComunicate .error").removeClass("error"); var t = $(this).text(), e = $(this).parent().prev(), r = $(this).closest("ul"), o = $(this).parent().next(); $(this).attr("id"); a.preventDefault(); a.stopPropagation(); e.text(t); r.hide(); o.removeClass("fa-angle-up").addClass("fa-angle-down"); $(this).parent().parent().prev().addClass("active"); "" == $(this).parent().prev().html() || $(this).parent().prev().html().toLowerCase().includes("qualsevol") ? $(this).parent().parent().removeClass("element-cercat-marcat") : $(this).parent().parent().addClass("element-cercat-marcat"); })); $("#comunicats").keyup((function (a) { 13 == a.keyCode && $("#cercar-cursos").click(); })); $("#cercar-cursos").on("click", (function () { any = $("#anys-dispo .element-selected").html().trim(); mes = $("#mesos-dispo .element-selected").html().trim(); hores = $("#hores-dispo .element-selected").html().trim(); "" == any || "" == mes || "" == hores ? (afegirHeaderModalError("Omple els camps per poder fer la cerca"), mostrarModalError()) : (mostrarModalLoading(), showMeContainerComunicate(any, mes, hores)); })); }

/** Registra l’ordenació de la taula sense duplicar esdeveniments. */
function activeOrderBy(a, t, e) {
    $(".table-order")
        .off("click.tancament", ".sorting")
        .on("click.tancament", ".sorting", function () {
        var r = $(this).attr("id").substr(3);
        showMeTableCourses(a, t, e, r, $(this).hasClass("asc") ? 0 : 1);
    });
}

/** Obre la previsualització del comunicat seleccionat. */
function activeButtonViewComunicate() {
    $("#cnt-comunicats")
        .off("click.tancament", ".view-comunicate")
        .on("click.tancament", ".view-comunicate", function () {
        var id = $(this).attr("id").split("-");
        viewComunicate(id[1], id[2]);
    });
}

/** Registra els accessos al curs de Moodle. */
function activeButtonViewCourseMdl() {
    $("#cnt-comunicats")
        .off("click.tancament", ".urlCurs")
        .on("click.tancament", ".urlCurs", function () {
        viewCourse($(this).attr("id"));
    });
}

/** Registra el botó de comunicats. Pendent de validar el servidor. */
function activeButtonSend() {
    $("#cnt-comunicats")
        .off("click.tancament", "#send-comunicate")
        .on("click.tancament", "#send-comunicate", function () {
        sendComunicate();
    });
}

/** Alterna la selecció dels comunicats. */
function activaMarcatge() {
    $("#cnt-comunicats")
        .off("click.tancament", ".marcat")
        .on("click.tancament", ".marcat", function () {
        $(this)
            .html("NO <i class='material-icons mx-1' title='envia'>sentiment_very_dissatisfied</i>")
            .addClass("no_marcat lightRed")
            .removeClass("marcat lightGreen");
    });
    $("#cnt-comunicats")
        .off("click.tancament", ".no_marcat")
        .on("click.tancament", ".no_marcat", function () {
        $(this)
            .html("SÍ <i class='material-icons mx-1' title='envia'>sentiment_very_satisfied</i>")
            .addClass("marcat lightGreen")
            .removeClass("no_marcat lightRed");
    });
}

/** Carrega els resultats segons any, mes i hores. */
function showMeContainerComunicate(a, t, e) { $(".table-order").off(".tancament"); mostrarModalLoading(); var r = $.ajax({ url: path + "cursos/showMeContainerComunicateTancament.php", method: "GET", data: { any: a, mes: t, hores: e }, dataType: "html" }); r.done((function (r) { $("#resultats-cerca").html(r); amagarLoadingModal(); $("#resultats-cerca").show(); activeOrderBy(a, t, e); activaMarcatge(); activeButtonViewComunicate(); activeButtonViewCourseMdl(); activeButtonSend(); })); r.fail((function (a, t, e) { rerrorFunction(a, t, e, "Hi ha hagut algun error a l'hora de mostrar taula de cursos: "); })); }

/** Actualitza la taula mantenint els filtres i el criteri d’ordenació. */
function showMeTableCourses(a, t, e, r, o) { $(".table-order").off(".tancament"); mostrarModalLoading(); var n = $.ajax({ url: path + "cursos/showMeTableComunicateTancament.php", method: "GET", data: { any: a, mes: t, hores: e, orderBy: r, asc: o }, dataType: "html" }); n.done((function (r) { $("#resultats-cerca .table-order").html(r); amagarLoadingModal(); activeOrderBy(a, t, e); activaMarcatge(); activeButtonViewComunicate(); activeButtonViewCourseMdl(); })); n.fail((function (a, t, e) { rerrorFunction(a, t, e, "Hi ha hagut algun error a l'hora de mostrar taula de cursos: "); })); }

/** Demana al servidor la previsualització del comunicat. */
function viewComunicate(a, t) { mostrarModalLoading(); var e = $.ajax({ url: path + "cursos/viewModalComunicate_Tancament.php", method: "GET", data: { idCurs: a, aula: t }, dataType: "html" }); e.done((function (a) { a.toLowerCase().includes("error") ? (afegirHeaderModalError("Alerta!"), afegirTextModalError(a), amagarLoadingModal(), mostrarModalError(), $("#modalErrors").on("click", ".btn-danger", (function () { amagarModalError(); })), $("#modalErrors").on("click", ".close", (function () { amagarModalError(); }))) : (amagarLoadingModal(), $("#modalViewComunicate .modal-body").html(a), bootstrap.Modal.getOrCreateInstance(document.getElementById("modalViewComunicate")).show(), $("#modalViewComunicate").on("click", ".close", (function () { bootstrap.Modal.getInstance(document.getElementById("modalViewComunicate")).hide(); }))); })); e.fail((function (a, t, e) { rerrorFunction(a, t, e, "Hi ha hagut algun error a l'hora de mstrar el comunicat': "); })); }

/** Obre el campus vigent després de validar l’identificador. */
function viewCourse(a) {
    var idCurs = a.split("-")[2];
    if (!idCurs || !/^\d+$/.test(idCurs)) {
        afegirHeaderModalError("Alerta!");
        afegirTextModalError("Identificador de curs no vàlid");
        mostrarModalError();
        return;
    }
    window.open("https://campus.prisma.cat/course/view.php?id=" + idCurs, "_blank", "noopener,noreferrer");
}

/** Registre de comunicats. PENDENT: CSRF, concurrència, errors i espera de totes les peticions. */

// Prepara el registre dels comunicats seleccionats.
function sendComunicate() {

    // Evitem iniciar un segon procés simultani.
    if (registreEnCurs) {
        return;
    }

    // Recuperem els comunicats marcats.
    const seleccionats = $("#cnt-comunicats .marcat");

    if (seleccionats.length === 0) {
        afegirHeaderModalError("Alerta");
        afegirTextModalError("No has marcat cap comunicat");
        mostrarModalError();
        return;
    }

    // Preparem una selecció sense duplicats.
    const comunicats = new Map();
    let seleccioInvalida = false;

    seleccionats.each(function() {

        const identificador = $(this).attr("id") || "";
        const parts = identificador.split("-");

        const idCurs = parts[1];
        const aula = parts[2];

        // Validem les dades mínimes de cada comunicat.
        if (!idCurs || !aula || !/^\d+$/.test(idCurs)) {
            seleccioInvalida = true;
            return;
        }

        const clau = idCurs + ":" + aula;

        comunicats.set(clau, {
            idCurs: idCurs,
            aula: aula
        });
    });

    // No processem seleccions incorrectes.
    if (seleccioInvalida || comunicats.size === 0) {
        afegirHeaderModalError("Alerta");
        afegirTextModalError(
            "La selecció conté comunicats no vàlids."
        );
        mostrarModalError();
        return;
    }

    // Bloqueig preventiu durant la migració.
    if (!REGISTRE_COMUNICATS_HABILITAT) {
        afegirHeaderModalError("Registre no disponible");
        afegirTextModalError(
            "El registre de comunicats està pendent de validació."
        );
        mostrarModalError();
        return;
    }

    // Pendent: connectar el registre amb el backend segur.
}


// Inicialització de la pantalla quan arriba el contingut HTML.
requestMain.done((function (a) { $(".mainpanel").html(a); activaFuncions(); }));
requestMain.fail((function (a, t, e) { errorFunction(a, t, e, "Hi ha hagut un error en el request Main: "); }));
