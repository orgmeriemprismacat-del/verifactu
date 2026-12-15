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
        $html='<label class="course-status-filter">'.self::e($label).'<select class="form-control" id="'.($name==='any'?'anys-dispo':'mesos-dispo').'" name="'.self::e($name).'" required><option value="">Selecciona</option>';
        foreach($values as $v) {
            $value=(string)$v;
            $html.='<option value="'.self::e($value).'"'.($value===$current?' selected':'').'>'.self::e($value).'</option>';
        }
        return $html.'</select></label>';
    }
    public static function render(array $options): string {
        $default=$options['proxima_edicio']??[];
        return '<section id="cursos" class="card card-blau course-status" aria-labelledby="course-status-title">'
            .'<div class="card-header"><h2 class="title" id="course-status-title">Estat dels cursos</h2></div>'
            .'<div class="card-body"><form id="course-status-search" method="get" action="'.self::ROUTE.'">'
            .'<div class="course-status-filters">'.self::select('any','Any',$options['anys'],(string)($default['any']??''))
            .self::select('mes','Mes',$options['mesos'],(string)($default['mes']??''))
            .'<button id="cercar-cursos" class="boto-blau" type="submit">Cerca</button></div></form>'
            .'<p role="status" id="course-status-loading"></p></div></section>'
            .'<section id="resultats-cerca" class="card card-blau course-status mt-3" aria-label="Resultats de la cerca"></section>'
            .'<p class="course-status-note">Canvis d’estat i anul·lacions bloquejats fins a la integració del circuit transitori. El detall de curs resta pendent.</p>'
            .'<button id="guardar-canvis-envia" type="button" class="boto-blau" disabled>Desar canvis i enviar</button>';
    }
}
