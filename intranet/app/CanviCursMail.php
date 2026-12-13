<?php
declare(strict_types=1);
require_once __DIR__.'/Template.php';

/** Amb $pay nul només genera esborranys. Enviament reservat al postcommit.
 * El transport resol bústies i signatura, i deduplica cada clau de lliurament.
 */
final class CanviCursMail
{
    // Template.php ja ha carregat el text. Només se substitueixen els camps.
    private static function omplir(string $text, array $data, array $blocks = [], bool $subject = false): string
    {
        $values = [];
        preg_match_all('/\[([A-Z_]+)\]/', $text, $fields);
        foreach ($fields[1] as $k) {
            if (isset($blocks[$k])) {
                $values['['.$k.']'] = $blocks[$k];
                continue;
            }
            if (!isset($data[$k]) || !is_string($data[$k])) throw new InvalidArgumentException($k);
            $values['['.$k.']'] = $subject ? $data[$k] : htmlspecialchars($data[$k], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $out = strtr($text, $values);
        if (trim($out)==='' || ($subject && preg_match('/[\r\n]/', $out))) throw new RuntimeException('CANVI_CURS_TEXT');
        return $out;
    }

    public static function avisTutor(string $estat, DateTimeImmutable $fi, DateTimeImmutable $ara): bool
    {
        $diff = $ara->diff($fi);
        return in_array($estat, ['M','1'], true) && (!$diff->invert || $diff->days <= 15);
    }

    // $pay retorna exclusivament la URL de correu verificada per a aquest canvi i destinatari.
    public static function preparar(
        string $canvi, array $d, string $estat, DateTimeImmutable $fi, DateTimeImmutable $ara,
        bool $enviarAlumne, int $tipus, int $preu, int $despeses, int $pagat,
        string $tractament, int $retorn, ?callable $pay
    ): array {
        if (trim($canvi)==='' || min($preu,$despeses,$pagat,$retorn)<0) throw new InvalidArgumentException('Dades');
        $total = $preu + $despeses;
        $pendent = $total - $pagat;
        $templates = new Template();
        $jobs = [];
        $add = static function (string $role, string $subject, string $body, ?string $url=null) use (&$jobs,$canvi,$pay) {
            $plain = html_entity_decode(strip_tags(str_replace(['</p>','</div>','<br>'], "\n", $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $jobs[$canvi.':'.$role] = ['preview'=>$pay===null,'role'=>$role,'subject'=>$subject,'html'=>$body,'text'=>$plain.($url ? "\n".$url : '')];
        };
        if (self::avisTutor($estat,$fi,$ara)) {
            foreach (['TUTOR','AULA','INICI','ORIGEN'] as $k) {
                if (trim($d[$k] ?? '')==='') throw new InvalidArgumentException($k);
            }
            $d['ALUMNE'] = trim(($d['NOM'] ?? '').' '.($d['COGNOMS'] ?? ''));
            if ($d['ALUMNE']==='') throw new InvalidArgumentException('ALUMNE');
            $d['CURS'] = $d['ORIGEN'];
            $subject = self::omplir($templates->getTemplate_Secretaria_CanviCurs_AssumpteTutor(),$d,[],true);
            $body = self::omplir($templates->getTemplate_Secretaria_CanviCurs_Tutor(),$d);
            foreach (['tutor-origen','resguard-tutor'] as $role) $add($role,$subject,$body);
        }
        if (!$enviarAlumne) return $jobs;
        if (!filter_var($d['CORREU'] ?? '', FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('CORREU');
        foreach (['TOTAL'=>$total,'PAGAT'=>$pagat,'DESPESES'=>$despeses,'PENDENT'=>$pendent,
                  'EXCES'=>-$pendent,'RETORN'=>$retorn,'RESTA'=>-$pendent-$retorn] as $k=>$n) {
            $d[$k] = intdiv($n,100).','.sprintf('%02d',abs($n%100)).' €';
        }
        $terms = $despeses ? self::omplir($templates->getTemplate_Secretaria_CanviCurs_Condicions('despeses'),$d) :
            (($pagat || !$preu) && in_array($tipus,[1,2,3],true) ? self::omplir($templates->getTemplate_Secretaria_CanviCurs_Condicions($tipus===1?'primer-canvi':'darrer-canvi'),$d) : '');
        $payment = $pagat && $pendent ? self::omplir($templates->getTemplate_Secretaria_CanviCurs_Pagament('resum-pagat'),$d) : '';
        $url = null;
        if ($pendent > 0) {
            $url = $pay === null ? null : $pay($canvi,$d['CORREU']);
            if ($pay !== null && (!is_string($url) || !filter_var($url,FILTER_VALIDATE_URL) || parse_url($url,PHP_URL_SCHEME)!=='https')) {
                throw new RuntimeException('PAY');
            }
            $payment .= self::omplir($templates->getTemplate_Secretaria_CanviCurs_Pagament($pagat ? 'fraccionat' : 'sense-pagament'),$d);
            $payment .= self::omplir($templates->getTemplate_Secretaria_CanviCurs_ManeresPagar(),$d,['URL_ATTR'=>$pay === null ? 'aria-disabled="true"' : 'href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'"']);
        } elseif ($pendent < 0) {
            $key = match ($tractament) {
                'reserva','decisio-pendent' => $retorn===0 ? $tractament : throw new InvalidArgumentException('RETORN'),
                'devolucio-total' => $retorn===-$pendent ? $tractament : throw new InvalidArgumentException('RETORN'),
                'devolucio-parcial' => $retorn>0 && $retorn<-$pendent ? $tractament : throw new InvalidArgumentException('RETORN'),
                default => throw new InvalidArgumentException('Tractament')
            };
            $payment .= self::omplir($templates->getTemplate_Secretaria_CanviCurs_Pagament($key),$d);
        }
        $body = self::omplir($templates->getTemplate_Secretaria_CanviCurs_Alumne(),$d,['PAGAMENT'=>$payment,'CONDICIONS'=>$terms]);
        $subject = self::omplir($templates->getTemplate_Secretaria_CanviCurs_AssumpteAlumne(),$d,[],true);
        foreach (['alumne','inscripcions','resguard-alumne'] as $role) $add($role,$subject,$body,$url);
        return $jobs;
    }

    public static function encuar(array $jobs, callable $queue): void
    {
        foreach ($jobs as $id=>$job) {
            if (($job['preview'] ?? true) !== false) throw new LogicException('PREVIEW_ONLY');
            if ($queue($id,$job)!==true) throw new RuntimeException('Enviament pendent · '.$id);
        }
    }
}
