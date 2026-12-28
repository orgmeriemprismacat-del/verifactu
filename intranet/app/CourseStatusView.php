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
        $html='<label class="course-status-filter">'.self::e($label).'<select class="course-status-select" id="'.($name==='any'?'anys-dispo':'mesos-dispo').'" name="'.self::e($name).'" required><option value="">Selecciona</option>';
        foreach($values as $v) {
            $value=(string)$v;
            $html.='<option value="'.self::e($value).'"'.($value===$current?' selected':'').'>'.self::e($value).'</option>';
        }
        return $html.'</select></label>';
    }
    /** The server computes readiness; the POST independently checks authorization. */
    public static function render(array $options, ?string $previewCsrf = null, bool $confirmationAuthorized = false, ?bool $cancellationQualified = null, bool $recoveryAuthorized = false, ?string $cancellationDiagnostic = null): string {
        $default=$options['proxima_edicio']??[];
        $previewReady=is_string($previewCsrf) && preg_match('/^[a-f0-9]{64}$/D',$previewCsrf)===1;
        $confirmReady=$confirmationAuthorized && $previewReady && getenv('SIF_ENV')==='development';
        $cancelReady=$confirmReady && ($cancellationQualified ??
            (class_exists('CourseStatusExecutionBridge',false) && method_exists('CourseStatusExecutionBridge','renderCancellationReady') && CourseStatusExecutionBridge::renderCancellationReady()));
        $recoveryReady=$confirmReady && $recoveryAuthorized;
        // Opaque local tab namespace tied to the authenticated session, not
        // a credential and not an authority to resume operations.
        $recoveryScope=$previewReady && session_id()!=='' ? hash('sha256','cur010-recovery:'.session_id()) : null;
        $qaConfigured=$confirmReady && getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1'
            && filter_var(trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT')),FILTER_VALIDATE_EMAIL)!==false;
        $issue=class_exists('CourseStatusExecutionBridge',false)?CourseStatusExecutionBridge::renderIssue():null;
        $issue??=$previewReady?'Circuit transitori DEV no autoritzat.':'No hi ha un token de sessió vàlid; recarrega l’apartat.';
        return '<section id="cursos" class="course-status-search-card" aria-label="Cerca per edició">'
            .'<header class="course-status-panel-heading"><h2>Cerca per edició</h2></header><div class="course-status-search-body"><form id="course-status-search" method="get" action="'.self::ROUTE.'">'
            .'<div class="course-status-filters">'.self::select('any','Any',$options['anys'],(string)($default['any']??''))
            .self::select('mes','Mes',$options['mesos'],(string)($default['mes']??''))
            .'<div class="course-status-search-action"><button id="cercar-cursos" class="course-status-button" type="submit">Cerca <i class="material-icons" aria-hidden="true">search</i></button></div></div></form>'
            .'</div></section>'
            .'<section id="course-status-results" class="course-status-results-card" aria-label="Resultats de la cerca"><header id="course-status-fallback-heading" class="course-status-result-header"><h2 class="course-status-result-title">Resultats de la cerca</h2></header><div id="resultats-cerca"></div><div id="course-status-feedback" class="course-status-feedback"><p role="status" aria-live="polite" id="course-status-loading">Selecciona una edició i prem Cerca.</p></div>'
            .'<div class="course-status-actions" id="course-status-actions"'.($confirmReady?'':' hidden').'><section id="course-status-selection" aria-labelledby="course-status-preview-title" hidden>'
            .'<h3 id="course-status-preview-title">Canvis seleccionats</h3>'
            .'<p id="course-status-selection-notice" role="status" aria-live="polite"></p>'
            .'<div id="course-status-preview" hidden><p id="course-status-preview-count"></p>'
            .'<table class="course-status-changes-table"><thead><tr><th>Curs</th><th>Estat actual</th><th>Estat nou</th><th>Impacte</th></tr></thead><tbody id="course-status-preview-rows"></tbody></table>'
            .'<button id="course-status-reset" type="button" class="course-status-button course-status-button-secondary">Descartar canvis</button></div>'
            .($previewReady?'<input type="hidden" id="course-status-preview-csrf" value="'.self::e($previewCsrf).'"'.($recoveryScope!==null?' data-course-recovery-scope="'.$recoveryScope.'"':'').'>':'<p>Consulta d’impacte pendent de les dependències.</p>')
            .'</section>'
            .'<dialog id="course-status-impact" class="course-status-dialog course-status-impact-dialog" aria-labelledby="course-status-impact-title"><header class="course-status-dialog-header"><h3 id="course-status-impact-title">Impacte de l’anul·lació</h3><button type="button" class="course-status-dialog-close" data-course-close aria-label="Tancar impacte"><i class="material-icons" aria-hidden="true">close</i></button></header><div class="course-status-dialog-body"><p id="course-status-impact-message" role="status" aria-live="polite"></p><div id="course-status-impact-body"></div></div><footer class="course-status-dialog-footer"><button type="button" class="course-status-button course-status-button-secondary" data-course-close>Tancar</button></footer></dialog>'
            .'<dialog id="course-status-confirm-dialog" class="course-status-dialog" aria-labelledby="course-status-confirm-title"><header class="course-status-dialog-header"><h3 id="course-status-confirm-title">Confirmar els canvis</h3><button type="button" data-course-close class="course-status-dialog-close" aria-label="Tancar"><i class="material-icons" aria-hidden="true">close</i></button></header><div class="course-status-dialog-body"><p id="course-status-confirm-message"></p><ul id="course-status-confirm-list"></ul><p class="course-status-confirm-note">Els correus només es podran enviar a l’adreça de test configurada. No es repetirà cap resultat incert.</p></div><footer class="course-status-dialog-footer"><button type="button" class="course-status-button course-status-button-secondary" data-course-close autofocus>Cancel·la</button><button type="button" id="course-status-confirm-accept" class="course-status-button">Desa canvis i envia</button></footer></dialog>'
            .($recoveryReady?'<details class="course-status-recovery"><summary>Recuperar una anul·lació original</summary>'
                .'<form id="course-status-recover"><p>Introdueix la referència de l’operació i les dades originals. No es crearà una nova anul·lació.</p>'
                .'<label>Any <input name="any" required pattern="20[0-9]{2}" maxlength="4" inputmode="numeric"></label> '
                .'<label>Mes <input name="mes" required pattern="0[1-9]|1[0-2]" maxlength="2" inputmode="numeric"></label> '
                .'<label>Codi del curs <input name="curs" required pattern="[A-Za-z0-9_-]{1,50}" maxlength="50"></label> '
                .'<label>Estat original <select name="from" required><option value="ACTIU">ACTIU</option><option value="PENDENT">PENDENT</option></select></label> '
                .'<label>Referència original <input name="request_id" required pattern="[a-f0-9]{32}" maxlength="32" autocomplete="off"></label> '
                .'<button type="submit" class="course-status-button"'.($cancelReady?'':' disabled').'>Recuperar</button></form></details>':'')
            .'<section id="course-status-operation-results" hidden aria-live="polite"><h3>Resultat de l’operació</h3><ul id="course-status-operation-rows"></ul></section>'
            .($confirmReady?'':'<p class="course-status-note" role="status">Desament no disponible: '.self::e($issue).' La consulta continua disponible.</p>')
            .($confirmReady?'<p id="course-status-cancellation-message" class="course-status-note course-status-cancellation-blocked" role="status"'.($cancelReady?' hidden':'').'>Anul·lacions no disponibles. Pots consultar l’impacte al resum dels canvis seleccionats o desar canvis ordinaris ACTIU/PENDENT.</p>':'')
            .($recoveryReady && !$cancelReady && $cancellationDiagnostic!==null?'<p class="course-status-note">Developer: '.self::e($cancellationDiagnostic).'</p>':'')
            .($confirmReady?'<p class="course-status-note">'.($qaConfigured?'Els correus es redirigiran exclusivament a l’adreça de test configurada.':'Transport de correu de test no habilitat o no configurat; no s’enviaran correus.').'</p>':'')
            .'<div class="course-status-submit"><button id="guardar-canvis-envia" type="button" class="course-status-button" disabled'.($confirmReady?' data-course-status-confirm-ready="1"':'').($cancelReady?' data-course-status-cancellation-ready="1"':'').($recoveryReady?' data-course-status-recovery-ready="1"':'').'>Desa canvis i envia <i class="material-icons" aria-hidden="true">save</i></button></div></div></section>';
    }
}
