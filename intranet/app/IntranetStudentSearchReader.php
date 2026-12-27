<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/IntranetStudentPaymentMethodFilter.php';

/** Read-only DEV student search, independent of the legacy HTML renderer.
 * Predicates retain the original per-DNI intersection across enrollments. */
final class IntranetStudentSearchReader
{
    private const COLUMNS = [
        'dni'=>'DNI','email'=>'CORREU','nom'=>'NOM','cog'=>'COGNOMS',
        'tel'=>'TELEFON','any'=>'ANY','mes'=>'MES','curs'=>'CURS',
        'inscrit'=>'INSC CURS','cert'=>'CERTIFICAT','poblacio'=>'Poblacio',
        'perfil'=>'PERFIL','titol'=>'Titulacio','obs-pag'=>'pag_observacions',
        'reclamat'=>'reclamat','obs'=>'OBSERVACIONS','comentaris'=>'COMENTARIS',
        'data-baixa'=>'DATA_BAIXA','perenne'=>'PERENNE',
    ];
    private const CATALOG = [
        'anys-dispo'=>['SELECT DISTINCT `ANY` FROM `curs`','SELECT DISTINCT `ANY` FROM `jornades`'],
        'mesos-dispo'=>['SELECT DISTINCT `MES` FROM `curs`','SELECT DISTINCT `MES` FROM `jornades`'],
        'cursos-dispo'=>['SELECT DISTINCT `CURS` FROM `curs`','SELECT DISTINCT `CODI_CURS` FROM `jornades`'],
        'inscrit'=>['SELECT DISTINCT `INSC CURS` FROM `inscripcions`'],
        'perenne'=>['SELECT DISTINCT `PERENNE` FROM `inscripcions`'],
    ];

    public static function predicate(string $field): string
    {
        if (!isset(self::COLUMNS[$field])) throw new InvalidArgumentException('Filtre desconegut',422);
        // Preserve the text column/connection encoding while retaining distinct
        // byte-exact historical documents; DISTINCT alone uses its collation.
        return 'SELECT `DNI` FROM `inscripcions` WHERE `'.self::COLUMNS[$field].'` LIKE ? GROUP BY `DNI`, BINARY `DNI`';
    }

    private static function values(ConnexioWeb $web,string $sql,?string $term=null): array
    {
        $stmt=$web->prepareIndependent($sql);
        try {
            if (($term!==null && !$stmt->bind_param('s',$term)) || !$stmt->execute() || !$stmt->store_result() || !$stmt->bind_result($value))
                throw new RuntimeException('Consulta WEB no disponible',503);
            $result=[];$seen=0;
            while (($ok=$stmt->fetch())===true) {
                ++$seen;
                if ($value!==null && (string)$value!=='') $result[]=(string)$value;
            }
            if ($ok===false || $stmt->errno!==0 || $seen!==(int)$stmt->num_rows)
                throw new RuntimeException('Lectura WEB incompleta',503);
            return $result;
        } finally { $stmt->close(); }
    }

    public static function matching(ConnexioWeb $web,string $field,string $value): array
    {
        return self::values($web,self::predicate($field),'%'.$value.'%');
    }

    /**
     * The selected-document route has a bounded, literal identity contract.
     * A malformed historical reference must not invalidate an otherwise
     * usable batch or be normalized into somebody else's document. Count it
     * separately, without returning the rejected identity to the browser.
     */
    public static function selectableMatches(array $ids): array
    {
        $valid=[];$invalid=[];
        foreach ($ids as $dni) {
            if (!is_string($dni)) throw new RuntimeException('Resultat de cerca incoherent',503);
            $key='dni:'.$dni;
            if ($dni!==trim($dni) || preg_match('~^[a-z0-9./ -]{1,32}$~iD',$dni)!==1) {
                $invalid[$key]=true;
            } else {
                $valid[$key]=$dni;
            }
        }
        return ['ids'=>array_values($valid),'unselectable_identity_count'=>count($invalid)];
    }

    /** Catalog errors are not an empty catalog. Disable ONLY the affected
     * selector; the ordinary search still performs its own authorized read. */
    public static function catalog(): array
    {
        $web=new ConnexioWeb();
        $options=['com-ha-pagat'=>IntranetStudentPaymentMethodFilter::OPTIONS];
        $unavailable=[];
        try {
            $web->connectarBD();
            foreach (self::CATALOG as $key=>$queries) {
                try {
                    $values=[];
                    foreach ($queries as $sql) $values=array_merge($values,self::values($web,$sql));
                    $values=array_values(array_unique($values,SORT_STRING));
                    natcasesort($values);
                    $values=array_values($values);
                    $options[$key]=$key==='anys-dispo'?array_reverse($values):$values;
                } catch (Throwable $e) {
                    self::logCatalog($key,$e);
                    $unavailable[]=$key;
                }
            }
        } catch (Throwable $e) {
            self::logCatalog('connection',$e);
            $unavailable=array_keys(self::CATALOG);
        } finally { $web->desconectarBD(); }
        return ['options'=>$options,'unavailable'=>$unavailable];
    }

    private static function logCatalog(string $key,Throwable $e): void
    {
        error_log('INTRA_DEV_STUDENT_SEARCH_CATALOG stage='.$key.' class='.get_class($e)
            .($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode().' sqlstate='.$e->getSqlState():''));
    }

    public static function render(array $data): string
    {
        $esc=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $field=static function(string $id,string $label,?array $options=null,bool $disabled=false) use($esc):string {
            $html='<div class="field-wrap v12-native-field"><label for="'.$esc($id).'">'.$esc($label).'</label>';
            if ($options===null && !$disabled) return $html.'<input type="'.($id==='data-baixa'?'date':($id==='tel'?'tel':'text')).'" class="form-control" id="'.$esc($id).'"></div>';
            $html.='<select class="form-select v12-native-filter" id="'.$esc($id).'"'.($disabled?' disabled':'').'><option value="">'.($disabled?'No disponible':'Qualsevol').'</option>';
            foreach ($options??[] as $option) $html.='<option value="'.$esc($option).'">'.$esc($option).'</option>';
            return $html.'</select></div>';
        };
        $row=static function(array $fields,bool $advanced=false):string {
            $html='<div class="'.($advanced?'v12-filter-row cerca-av':'v12-filter-row').'"'.($advanced?' style="display:none"':'').'>';
            $html.=implode('',$fields);
            return $html.'</div>';
        };
        $select=static fn(string $id,string $label):string=>$field($id,$label,$data['options'][$id]??[],in_array($id,$data['unavailable'],true));
        $html='<div id="mostrar-alumne" class="v12-search-card"><h3 class="v12-search-title">Cerca d’alumnes</h3><div class="card-body">';
        if ($data['unavailable']!==[]) $html.='<p role="status" class="alert alert-warning">Alguns selectors avançats no estan disponibles. Pots fer la cerca amb els altres camps; els resultats no es simulen.</p>';
        $html.=$row([$field('dni','NIF/NIE'),$field('email','Email'),$field('cog','Cognoms'),$field('tel','Telèfon')]);
        $html.=$row([$field('poblacio','Població'),$field('nom','Nom'),$field('perfil','Perfil'),$field('titol','Titulació')],true);
        $html.=$row([$select('anys-dispo','Any'),$select('mesos-dispo','Mes'),$select('cursos-dispo','Curs'),$field('cert','Certificat')],true);
        $html.=$row([$select('inscrit','Inscrit'),$select('com-ha-pagat','Com ha pagat'),$field('reclamat','Reclamat'),$field('obs-pag','Observacions pagament')],true);
        $html.=$row([$field('obs','Observacions'),$field('comentaris','Comentaris'),$field('data-baixa','Data baixa'),$select('perenne','Inscrit aula oberta')],true);
        return $html.'</div><div class="card-footer v12-search-actions">'
            .'<button type="button" id="cercar-alumne" class="v12-search-primary">Cercar</button>'
            .'<button type="button" id="mostra-cerca-avancada" class="cerca-av2 v12-search-secondary" aria-expanded="false">Cerca avançada</button>'
            .'<button type="button" id="amaga-cerca-avancada" class="cerca-av v12-search-secondary" style="display:none">Amaga la cerca avançada</button>'
            .'<button type="button" id="eliminar-filtres" class="v12-search-secondary">Elimina filtres</button>'
            .'</div></div><div id="resultats-cerca" class="card card-blau mt-5" style="display:none"></div>';
    }
}
