<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc108Validation.php';
require_once __DIR__ . '/Uc108SubmissionBoundary.php';
require_once __DIR__ . '/Uc108LegacyRegistrationReadModel.php';
require_once __DIR__ . '/Uc108AtomicEnrollment.php';
require_once __DIR__ . '/Uc108ConfirmationToken.php';

/** UC-108: one WEB academic request, no fiscal/payment operation.
 * The legacy table can be MyISAM; deliberately perform one autocommitted
 * INSERT under the existing named lock, never claim rollback of MyISAM.
 * The caller owns a fresh, environment-validated connection and lock adapter.
 */
final class Uc108Registration
{
    public const INSERT = 'INSERT INTO inscripcions_reptes (CURS, DATA_INSC, NOM, COGNOMS, CORREU, DNI, POBLACIO, COMENTARIS, USUARI_MDL, CONEGUT) VALUES (?,CURRENT_TIMESTAMP,?,?,?,?,?,?,?,?)';

    public static function command(array $post): array
    {
        $parsed = Uc108SubmissionBoundary::parse('POST', $post);
        if (!$parsed['valid']) throw new InvalidArgumentException('INVALID_TASTET_FORM');
        $c = $parsed['command'];
        $c['email'] = strtolower($c['email']);
        $c['document'] = strtoupper($c['document']);
        // A valid NIF entered under Altres must use the identical identity/lock.
        if (Uc108Validation::validarNifNie($c['document'])) {
            $c['documentType'] = 'NIF/NIE';
            $c['document'] = Uc108Validation::normalitzarNifNie($c['document']);
        }
        foreach (['nom'=>50,'cognoms'=>50,'email'=>80,'document'=>10,'poblacio'=>50,'conegut'=>255,'comentaris'=>4000,'claimedCourseCode'=>10] as $field=>$limit) {
            $value = $c[$field];
            if (preg_match('//u', $value) !== 1 || (function_exists('mb_strlen') ? mb_strlen($value,'UTF-8') : strlen($value)) > $limit
                || preg_match($field === 'comentaris' ? '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/' : '/[\x00-\x1f\x7f]/', $value)) {
                throw new InvalidArgumentException('INVALID_TASTET_FIELD');
            }
        }
        if (!preg_match('/^[A-Z0-9.\-]{3,10}$/D', $c['document']) || preg_match('/\d/u', $c['poblacio'])) {
            throw new InvalidArgumentException('INVALID_TASTET_IDENTITY');
        }
        // Preserve the original numeric Moodle identifier (including 0 for
        // documents without digits); do not silently overflow the legacy INT.
        $digits = ltrim((string) preg_replace('/[^0-9]/', '', $c['document']), '0');
        if (strlen($digits) > 10 || (strlen($digits) === 10 && strcmp($digits,'2147483647') > 0)) {
            throw new InvalidArgumentException('INVALID_TASTET_CAMPUS_ID');
        }
        $c['usuari'] = (int) $digits;
        return $c;
    }

    /** Minimal precheck: no return of names, dates, email or existing token. */
    public static function precheck(object $db, array $command): string
    {
        $decision = Uc108LegacyRegistrationReadModel::inspect($db, $command)['decision'];
        return self::publicDecision($decision);
    }

    private static function publicDecision(string $decision): string
    {
        return match($decision) {
            'CANDIDATE_UNVERIFIED' => '',
            'DUPLICATE_ACTIVE', 'REVIEW_INACTIVE_REGISTRATION', 'REVIEW_MULTIPLE_REGISTRATIONS' => 'DUPLICATE',
            default => throw new InvalidArgumentException('TASTET_UNAVAILABLE_OR_REVIEW'),
        };
    }

    /** Insert only once. An unknown outcome is never retried automatically. */
    public static function register(object $db, object $locks, array $command): array
    {
        $before = Uc108LegacyRegistrationReadModel::inspect($db, $command);
        if (self::publicDecision($before['decision']) === 'DUPLICATE') return ['status'=>'DUPLICATE'];
        $course = $before['courseCode'];
        $key = Uc108AtomicEnrollment::lockName($course, $command['documentType'], $command['document']);
        $locks->reserveNamedLock($key, 10);
        $inserted = false;
        try {
            $locked = Uc108LegacyRegistrationReadModel::inspect($db, $command);
            if (self::publicDecision($locked['decision']) === 'DUPLICATE') return ['status'=>'DUPLICATE'];
            if (!hash_equals($course, $locked['courseCode'])) throw new RuntimeException('TASTET_CHANGED');
            $courseRows = self::select($db, 'SELECT TITOL FROM reptes WHERE CODI_CURS=? AND ESTAT=1 LIMIT 2', 's', [$course], 1);
            if (count($courseRows) !== 1 || trim((string)$courseRows[0][0]) === '') throw new RuntimeException('TASTET_TITLE_UNAVAILABLE');
            $secretRows = self::select($db, 'SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2', 's', ['keyEncriptar'], 1);
            if (count($secretRows) !== 1 || !is_string($secretRows[0][0]) || $secretRows[0][0] === '') throw new RuntimeException('TASTET_TOKEN_KEY_UNAVAILABLE');
            $stmt = $db->prepare(self::INSERT);
            if (!$stmt) throw new RuntimeException('TASTET_INSERT_PREPARE_FAILED');
            try {
                $values = [$course,$command['nom'],$command['cognoms'],$command['email'],$command['document'],$command['poblacio'],$command['comentaris'],$command['usuari'],$command['conegut']];
                if (!$stmt->bind_param('sssssssis', ...$values)) throw new RuntimeException('TASTET_INSERT_BIND_FAILED');
                // A failed acknowledgement may conceal a committed MyISAM/auto-commit write.
                if (!$stmt->execute() || (int)$stmt->affected_rows !== 1) throw new RuntimeException('TASTET_INSERT_OUTCOME_UNKNOWN');
                $inserted = true;
                $id = (int)$db->lastInsertId();
                if ($id <= 0) throw new RuntimeException('TASTET_INSERT_OUTCOME_UNKNOWN');
            } finally { $stmt->close(); }
            $token = Uc108ConfirmationToken::issue($id, $command['tastetRoute'], $secretRows[0][0]);
            return ['status'=>'INSERTED','id'=>$id,'token'=>$token,'course'=>$course,'title'=>(string)$courseRows[0][0]];
        } finally {
            try { $locks->releaseNamedLock($key); }
            catch (Throwable $e) {
                // The caller closes the nonpersistent connection. Never invite
                // a repeat submission after an acknowledged INSERT.
                if (!$inserted) throw $e;
                error_log('UC108_LOCK_RELEASE_UNCONFIRMED');
            }
        }
    }

    public static function select(object $db, string $sql, string $types, array $params, int $width): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt) throw new RuntimeException('TASTET_READ_PREPARE_FAILED');
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute() || !$stmt->store_result()) throw new RuntimeException('TASTET_READ_FAILED');
            $row = array_fill(0,$width,null);
            $refs = [];
            foreach ($row as &$v) $refs[] = &$v;
            unset($v);
            if (!$stmt->bind_result(...$refs)) throw new RuntimeException('TASTET_RESULT_FAILED');
            $rows=[];
            while (($ok=$stmt->fetch()) === true) $rows[]=array_values($row);
            if ($ok === false) throw new RuntimeException('TASTET_FETCH_FAILED');
            return $rows;
        } finally { $stmt->close(); }
    }
}
