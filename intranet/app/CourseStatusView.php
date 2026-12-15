<?php
declare(strict_types=1);
require_once __DIR__.'/CourseStatusReader.php';

final class CourseStatusView
{
    private static function e(mixed $v): string {
        return htmlspecialchars((string)($v ?? ''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
    private static function select(string $name, string $label, array $values, string $current): string {
        $html='<label class="course-status-filter">'.self::e($label).'<select class="form-control" name="'.self::e($name).'" required><option value="">Selecciona</option>';
        foreach($values as $v) $html.='<option value="'.self::e($v).'"'.($v===$current?' selected':'').'>'.self::e($v).'</option>';
        return $html.'</select></label>';
    }
    public static function render(array $data): string {
        $f=$data['filters'];
        $route=CourseStatusReader::ROUTE;
        $html='<section id="cursos" class="card card-blau course-status" aria-labelledby="course-status-title">'
            .'<div class="card-header"><h2 class="title" id="course-status-title">Estat dels cursos</h2></div>'
            .'<div class="card-body"><form id="course-status-search" method="get" action="'.$route.'">'
            .'<div class="course-status-filters">'.self::select('any','Any',$data['years'],$f['year'])
            .self::select('mes','Mes',$data['months'],$f['month']).'<button id="cercar-cursos" class="boto-blau" type="submit">Cerca</button></div></form>'
            .'<p class="course-status-note">Consulta del WEB. Pagats indica inscripcions amb PAGAMENT i A_PAGAR positius; no confirma pagament complet ni disponibilitat de diners.</p>'
            .'<p role="status" id="course-status-loading" hidden>Carregant cursos…</p></div></section>';
        $html.='<section id="resultats-cerca" class="card card-blau course-status mt-3"><div class="card-header"><h2 class="title">Resultats de la cerca</h2></div><div class="card-body">'
            .'<p class="course-status-note">Canvis d’estat i anul·lacions bloquejats fins a la integració del circuit transitori. No es modifica cap matrícula ni import.</p>';
        if(!$data['searched']) return $html.'<p>Selecciona l’any i el mes.</p></div></section>';
        if(!$data['rows']) return $html.'<p>No hi ha cursos per a aquesta edició.</p></div></section>';
        $sortHeader=static function(string $key,string $label) use ($f,$route): string {
            $active=$f['sort']===$key;
            $next=$active && $f['asc']==='1'?'0':'1';
            $url=$route.'?'.http_build_query(['any'=>$f['year'],'mes'=>$f['month'],'orderBy'=>$key,'asc'=>$next]);
            return '<th scope="col"'.($active?' aria-sort="'.($f['asc']==='1'?'ascending':'descending').'"':'').'><a href="'.self::e($url).'">'.self::e($label).'</a></th>';
        };
        $html.='<div class="table-responsive"><table class="table table-striped table-hover text-center"><thead><tr>'
            .$sortHeader('codi','CURS').$sortHeader('titol','TÍTOL').'<th scope="col">INSCRITS</th><th scope="col">PAGATS</th><th scope="col">ALTRES</th>'
            .$sortHeader('estat','ESTAT').'<th scope="col">ACCIÓ</th></tr></thead><tbody>';
        foreach($data['rows'] as $r) {
            [$state,$class]=match((string)$r['state']) {
                '1'=>['ACTIU','active'],'P'=>['PENDENT','pending'],'0'=>['ANUL·LAT','cancelled'],'T'=>['TANCAT','closed'],default=>['DESCONEGUT','unknown']
            };
            $paid=self::e($r['paid']);
            if((int)$r['gifts']>0) $paid.=' (+ '.self::e($r['gifts']).' REGAL'.((int)$r['gifts']===1?'':'S').')';
            $entities=(int)$r['entities']>0?self::e($r['entities']).' D’ENTITAT'.((int)$r['entities']===1?'':'S'):'0';
            $html.='<tr'.((int)$r['paid']<5?' class="text-danger"':'').'><td>'.self::e($r['code']).'</td><td>'.self::e($r['title']).'</td><td>'.self::e($r['enrolled']).'</td><td>'.$paid.'</td><td>'.$entities.'</td>'
                .'<td><span class="course-status-label '.$class.'">'.self::e($state).'</span></td><td><span class="text-muted">Detall pendent</span></td></tr>';
        }
        return $html.'</tbody></table></div><button type="button" class="boto-blau" disabled>Desar canvis i enviar</button></div></section>';
    }
}
