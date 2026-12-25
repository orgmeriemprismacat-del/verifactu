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
                        $results[]=$byDocument['dni:'.(string)$dni]??[(string)$dni,'',''];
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
