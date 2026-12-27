<?php
declare(strict_types=1);
require_once __DIR__ . '/ConnexioWeb.php';

/** Read-only batch adapter for the legacy student list. No SIF access. */
final class IntranetStudentListReader
{
    public const BATCH_SIZE = 200;

    public static function queryForBatch(int $size): string
    {
        if ($size < 1 || $size > self::BATCH_SIZE) {
            throw new InvalidArgumentException('Mida del lot invàlida');
        }
        // A bound IN predicate inherits the WEB column collation. Do not
        // force latin1_spanish_ci onto installations migrated to utf8mb4.
        // Exact bytes are checked for the canonical returned DNI below.
        return 'SELECT e.DNI,e.NOM,e.COGNOMS FROM inscripcions e WHERE e.DNI IN ('
            . implode(',',array_fill(0,$size,'?')) . ') AND e.ID = ('
            . 'SELECT i.ID FROM inscripcions i WHERE i.DNI=e.DNI AND BINARY i.DNI=BINARY e.DNI '
            . 'ORDER BY i.DATA_INSC ASC,i.ID ASC LIMIT 1)';
    }

    /** Native escaped markup; does not need the legacy renderer or DOM parser. */
    public static function render(array $rows,string $order,int $asc): string
    {
        $columns=['dni'=>0,'nom'=>1,'cog'=>2];
        if (!isset($columns[$order]) || !in_array($asc,[0,1],true)) throw new InvalidArgumentException('Ordre invàlid',422);
        $column=$columns[$order];
        usort($rows,static fn(array $a,array $b):int=>strnatcasecmp($a[$column],$b[$column]) ?: strcmp($a[0],$b[0]));
        if ($asc===0) $rows=array_reverse($rows);
        $esc=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<table class="table table-striped table-hover table-order text-center" data-v12-result-count="'.count($rows).'"><thead><tr>';
        foreach (['dni'=>'DNI','nom'=>'NOM','cog'=>'COGNOMS'] as $key=>$label) {
            $class='sorting'.($key===$order?($asc===1?' asc':' desc'):'');
            $sort=$key===$order?($asc===1?'ascending':'descending'):'none';
            $html.='<th scope="col" id="th-'.$key.'" class="'.$class.'" aria-sort="'.$sort.'">'
                .'<button type="button" class="v12-sort-column" aria-label="Ordena per '.$label.'">'.$label.'</button></th>';
        }
        $html.='<th scope="col">Accions</th></tr></thead><tbody>';
        foreach ($rows as [$dni,$nom,$cog]) {
            $html.='<tr><td>'.$esc($dni).'</td><td>'.$esc($nom).'</td><td>'.$esc($cog)
                .'</td><td><button type="button" class="boto-blau seleccionar" id="'.$esc($dni).'">Selecciona</button></td></tr>';
        }
        return $html.'</tbody></table>';
    }

    /** @return array<int,array{0:string,1:string,2:string}> */
    public static function read(array $ids): array
    {
        if ($ids === []) return [];
        $web = new ConnexioWeb();
        $web->connectarBD();
        $results = [];
        try {
            foreach (array_chunk($ids, self::BATCH_SIZE) as $batch) {
                $stmt = $web->prepareIndependent(self::queryForBatch(count($batch)));
                try {
                    if (!$stmt->bind_param(str_repeat('s', count($batch)), ...$batch)
                        || !$stmt->execute() || !$stmt->store_result()
                        || !$stmt->bind_result($document, $nom, $cog)) {
                        throw new RuntimeException('No es pot consultar el llistat d’alumnes', 503);
                    }
                    $byDocument = [];
                    $seen = 0;
                    while (($fetched = $stmt->fetch()) === true) {
                        ++$seen;
                        $key='dni:'.(string)$document;
                        if (isset($byDocument[$key])) throw new RuntimeException('Resultat de llistat incoherent',503);
                        $byDocument[$key]=[(string)$document,(string)($nom??''),(string)($cog??'')];
                    }
                    if ($fetched === false || $seen!==(int)$stmt->num_rows) {
                        throw new RuntimeException('Llistat d’alumnes incomplet', 503);
                    }
                    foreach ($batch as $dni) {
                        // Never select the name of a different document that
                        // compares equal under the database collation.
                        // A student may have changed identity since the search.
                        // A missing exact match is not a selectable empty profile.
                        if (isset($byDocument['dni:'.(string)$dni])) $results[]=$byDocument['dni:'.(string)$dni];
                    }
                } finally {
                    $stmt->close();
                }
            }
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
        return $results;
    }
}
