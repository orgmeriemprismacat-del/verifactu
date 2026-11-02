<?php
/**
 * UC-108: read-only inspection of legacy registration state.
 * Must run INSIDE Uc108AtomicEnrollment's transaction and named lock.
 * A clean read is NOT permission to INSERT (external writer/schema gate pending).
 */
final class Uc108LegacyRegistrationReadModel
{
    public static function inspect(object $db, array $command): array
    {
        foreach (['tastetRoute', 'documentType', 'document'] as $field) {
            if (!isset($command[$field]) || !is_string($command[$field]) || trim($command[$field]) === '') {
                throw new InvalidArgumentException('Incomplete UC-108 registration command');
            }
        }
        $route = $command['tastetRoute'];
        if (!preg_match('~\A/tastets/[a-z0-9][a-z0-9-]{0,98}\z~D', $route)) {
            throw new InvalidArgumentException('Untrusted UC-108 tastet route');
        }
        $type = $command['documentType'];
        if (!in_array($type, ['NIF/NIE', 'Altres'], true)) {
            throw new InvalidArgumentException('Invalid UC-108 document type');
        }
        $claimed = $command['claimedCourseCode'] ?? '';
        if (!is_string($claimed)) {
            throw new InvalidArgumentException('Untrusted UC-108 course claim');
        }

        $urls = self::select($db, 'SELECT ID FROM amigable WHERE URL=? LIMIT 2', 's', [$route], ['ID']);
        if (count($urls) !== 1 || (int)$urls[0]['ID'] <= 0) {
            return ['decision' => 'REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING'];
        }
        $courses = self::select(
            $db,
            'SELECT CODI_CURS, TITOL FROM reptes WHERE ID_URL=? AND ESTAT=1 LIMIT 2',
            'i', [(int)$urls[0]['ID']], ['CODI_CURS', 'TITOL']
        );
        if (count($courses) !== 1 || !is_string($courses[0]['CODI_CURS']) || trim($courses[0]['CODI_CURS']) === '') {
            return ['decision' => 'REVIEW_COURSE_NOT_UNIQUE_OR_INACTIVE'];
        }
        $course = $courses[0]['CODI_CURS'];
        if ($claimed !== '' && !hash_equals($course, $claimed)) {
            return ['decision' => 'REJECT_COURSE_MISMATCH'];
        }

        $document = trim($command['document']);
        if ($type === 'NIF/NIE') {
            $document = Uc108Validation::normalitzarNifNie($document);
            if (!Uc108Validation::validarNifNie($document)) {
                throw new InvalidArgumentException('Invalid UC-108 NIF/NIE');
            }
            $predicate = "REPLACE(REPLACE(REPLACE(UPPER(DNI),' ',''),'.',''),'-','')=?";
        } else {
            if (strlen($document) < 3) {
                throw new InvalidArgumentException('Invalid UC-108 alternate document');
            }
            $predicate = 'DNI=?';
        }
        $enrollments = self::select(
            $db,
            "SELECT ID, INSC_CURS FROM inscripcions_reptes WHERE CURS=? AND $predicate LIMIT 2",
            'ss', [$course, $document], ['ID', 'INSC_CURS']
        );
        if (count($enrollments) > 1) {
            return ['decision' => 'REVIEW_MULTIPLE_REGISTRATIONS'];
        }
        if (count($enrollments) === 1) {
            $state = (string)$enrollments[0]['INSC_CURS'];
            if ($state === '1') {
                return ['decision' => 'DUPLICATE_ACTIVE'];
            }
            if ($state === '0') {
                return ['decision' => 'REVIEW_INACTIVE_REGISTRATION'];
            }
            return ['decision' => 'REVIEW_UNKNOWN_ENROLLMENT_STATE'];
        }
        return ['decision' => 'CANDIDATE_UNVERIFIED', 'courseCode' => $course];
    }

    private static function select(object $db, string $sql, string $types, array $values, array $columns): array
    {
        $stmt = $db->prepare($sql);
        if (!is_object($stmt)) {
            throw new RuntimeException('UC-108 prepare failed');
        }
        try {
            if (strlen($types) !== count($values) || substr_count($sql, '?') !== count($values)) {
                throw new LogicException('UC-108 bind contract mismatch');
            }
            $params = array_values($values);
            if ($stmt->bind_param($types, ...$params) !== true || $stmt->execute() !== true) {
                throw new RuntimeException('UC-108 SQL execution failed');
            }
            if ($stmt->store_result() !== true) {
                throw new RuntimeException('UC-108 result storage failed');
            }
            $valuesOut = array_fill(0, count($columns), null);
            $refs = [];
            foreach ($valuesOut as &$cell) { $refs[] = &$cell; }
            unset($cell);
            if ($stmt->bind_result(...$refs) !== true) {
                throw new RuntimeException('UC-108 result binding failed');
            }
            $rows = [];
            while (($fetched = $stmt->fetch()) === true) {
                $rows[] = array_combine($columns, $valuesOut);
            }
            if ($fetched === false) {
                throw new RuntimeException('UC-108 result fetch failed');
            }
            return $rows;
        } finally {
            $stmt->close();
        }
    }
}
