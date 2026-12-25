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
        $parts = [];
        for ($position = 0; $position < $size; ++$position) {
            // Only a locally generated ordinal is interpolated; all DNI are bound.
            // Match the WEB schema's DNI collation, including case insensitivity.
            $parts[] = 'SELECT ' . $position
                . ' AS pos, CONVERT(? USING latin1) COLLATE latin1_spanish_ci AS dni';
        }
        return 'SELECT requested.pos, i.NOM, i.COGNOMS FROM ('
            . implode(' UNION ALL ', $parts) . ') AS requested '
            . 'LEFT JOIN inscripcions i ON i.ID = ('
            . 'SELECT e.ID FROM inscripcions e WHERE e.DNI = requested.dni '
            . 'ORDER BY e.DATA_INSC ASC, e.ID ASC LIMIT 1) '
            . 'ORDER BY requested.pos';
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
                $stmt = $web->prepare(self::queryForBatch(count($batch)));
                if (!$stmt instanceof mysqli_stmt) {
                    throw new RuntimeException('No es pot preparar el llistat d’alumnes', 503);
                }
                try {
                    if (!$stmt->bind_param(str_repeat('s', count($batch)), ...$batch)
                        || !$stmt->execute()
                        || !$stmt->bind_result($position, $nom, $cog)) {
                        throw new RuntimeException('No es pot consultar el llistat d’alumnes', 503);
                    }
                    $seen = 0;
                    while (($fetched = $stmt->fetch()) === true) {
                        if ((int) $position !== $seen || !array_key_exists($seen, $batch)) {
                            throw new RuntimeException('Resultat de llistat incoherent', 503);
                        }
                        // A missing enrollment has NULL names, never the prior row's names.
                        $results[] = [(string) $batch[$seen], (string) ($nom ?? ''), (string) ($cog ?? '')];
                        ++$seen;
                    }
                    if ($fetched === false || $seen !== count($batch)) {
                        throw new RuntimeException('Llistat d’alumnes incomplet', 503);
                    }
                } finally {
                    $web->closeStmt();
                }
            }
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
        return $results;
    }
}
