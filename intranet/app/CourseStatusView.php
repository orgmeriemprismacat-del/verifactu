<?php
declare(strict_types=1);

/** CUR-010: form only; the rows and their SQL belong to #2191. */
final class CourseStatusView
{
    public const ROUTE = '/cursos/previ-inici-cursos/estat-cursos/';
    private static function e(mixed $v): string {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    public static function placeholder(): string {
        return '<div id="course-status-content" class="course-status" aria-busy="true"><p role="status">Carregant l’apartat…</p><noscript>Cal JavaScript per carregar aquest apartat.</noscript></div>';
    }
    private static function select(string $name, string $label, array $values, string $current): string {
        $html='<label class="course-status-filter">'.self::e($label).'<select class="form-select course-status-select" id="'.($name==='any'?'anys-dispo':'mesos-dispo').'" name="'.self::e($name).'" required><option value="">Selecciona</option>';
        foreach($values as $v) {
            $value=(string)$v;
            $html.='<option value="'.self::e($value).'"'.($value===$current?' selected':'').'>'.self::e($value).'</option>';
        }
        return $html.'</select></label>';
    }
    /** $confirmationAuthorized is exclusively a future server-owned readiness
     * decision; current preview callers never supply it. The public route
     * remains independently blocked regardless of browser state. */
    public static function render(array $options, ?string $previewCsrf = null, bool $confirmationAuthorized = false): string {
        $default=$options['proxima_edicio']??[];
        $previewReady=is_string($previewCsrf) && preg_match('/^[a-f0-9]{64}$/D',$previewCsrf)===1;
        $confirmReady=$confirmationAuthorized && $previewReady && getenv('SIF_ENV')==='development';
        return '<section id="cursos" class="card card-blau course-status-search-card" aria-label="Cerca per edició">'
            .'<div class="card-body"><form id="course-status-search" method="get" action="'.self::ROUTE.'">'
            .'<div class="course-status-filters">'.self::select('any','Any',$options['anys'],(string)($default['any']??''))
            .self::select('mes','Mes',$options['mesos'],(string)($default['mes']??''))
            .'<div class="course-status-search-action"><button id="cercar-cursos" class="boto-blau" type="submit">Cerca <i class="material-icons" aria-hidden="true">search</i></button></div></div></form>'
            .'<p role="status" id="course-status-loading"></p></div></section>'
            .'<section id="course-status-results" class="card card-blau course-status-results-card" aria-label="Resultats de la cerca"'.($confirmReady?'':' hidden').'><div id="resultats-cerca"></div>'
            .'<div class="card-body course-status-actions"><section aria-labelledby="course-status-preview-title">'
            .'<h3 id="course-status-preview-title">'.($confirmReady?'Preparació dels canvis d’estat':'Simulació dels canvis d’estat').'</h3>'
            .'<p>'.($confirmReady?'Selecciona els estats i confirma explícitament el desament. Cap proposta modifica dades per si sola.':'Proposa canvis sense desar ni enviar. La simulació local no acredita l’impacte acadèmic, econòmic ni dels correus.').'</p>'
            .'<label><input id="course-status-simulation" type="checkbox"'.($confirmReady?' checked':'').'> '.($confirmReady?'Seleccionar canvis d’estat':'Activar simulació local').'</label>'
            .'<p id="course-status-selection-notice" role="status" aria-live="polite"></p>'
            .'<div id="course-status-preview" hidden><p id="course-status-preview-count"></p>'
            .'<table class="table table-striped"><thead><tr><th>Curs</th><th>Estat actual</th><th>Proposta</th><th>Impacte</th></tr></thead><tbody id="course-status-preview-rows"></tbody></table>'
            .'<button id="course-status-reset" type="button" class="boto-blau">Descartar propostes</button></div>'
            .($previewReady?'<input type="hidden" id="course-status-preview-csrf" value="'.self::e($previewCsrf).'">':'<p>Consulta d’impacte pendent de les dependències.</p>')
            .'<div id="course-status-impact" class="course-status-impact" hidden><h3>Previsualització d’impacte</h3><p id="course-status-impact-message" role="status" aria-live="polite"></p><div id="course-status-impact-body"></div></div></section>'
            .($confirmReady?'<details class="course-status-note"><summary>Recuperar una anul·lació original</summary>'
                .'<form id="course-status-recover"><p>Introdueix la referència de l’operació i les dades originals. No es crearà una nova anul·lació.</p>'
                .'<label>Any <input name="any" required pattern="20[0-9]{2}" maxlength="4" inputmode="numeric"></label> '
                .'<label>Mes <input name="mes" required pattern="0[1-9]|1[0-2]" maxlength="2" inputmode="numeric"></label> '
                .'<label>Codi del curs <input name="curs" required pattern="[A-Za-z0-9_-]{1,50}" maxlength="50"></label> '
                .'<label>Estat original <select name="from" required><option value="ACTIU">ACTIU</option><option value="PENDENT">PENDENT</option></select></label> '
                .'<label>Referència original <input name="request_id" required pattern="[a-f0-9]{32}" maxlength="32" autocomplete="off"></label> '
                .'<button type="submit" class="boto-blau">Recuperar</button></form></details>':'')
            .'<section id="course-status-operation-results" hidden aria-live="polite"><h3>Resultat de l’operació</h3><ul id="course-status-operation-rows"></ul></section>'
            .($confirmReady?'<p class="course-status-note">Revisa les propostes abans de confirmar. L’estat acadèmic, l’economia i els correus es comuniquen separadament.</p>':'<p class="course-status-note">Canvis d’estat i anul·lacions bloquejats fins a la integració del circuit transitori. El detall s’obre en una nova pestanya amb el seu permís de consulta propi.</p>')
            .'<button id="guardar-canvis-envia" type="button" class="boto-blau" disabled'.($confirmReady?' data-course-status-confirm-ready="1"':'').'>Desa canvis i envia <i class="material-icons" aria-hidden="true">save</i></button></div></section>';
    }
}
