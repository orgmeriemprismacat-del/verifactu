<?php
declare(strict_types=1);

/**
 * CUR-010: efectes acadèmics ACTIU/PENDENT. Privat; no controlador ni SMTP.
 * El gestor comú és propietari de l'ACL, confirmació i transacció WEB.
 * Acord 16/12: selecció en memòria i correu postcommit, sense journal d'avisos
 * obligatori. No obrir/confirmar transaccions ni enviar correu aquí.
 */
final class Cur010ActivationPendingEffects
{
    /** Valors persistits de l'edició. Des de 0 es recupera només l'estat acadèmic; anul·lar pertany a l'altre handler. */
    public static function stateChange(string $from, string $to): array
    {
        if (!in_array($from, ['0', '1', 'P'], true) || !in_array($to, ['1', 'P'], true)) {
            throw new DomainException('CUR010_TRANSITION_REVIEW');
        }
        return [
            'changed' => $from !== $to,
            'estat' => $to,
            'codi_udg' => $to === 'P' ? '#' : null,
        ];
    }

    /** Només alumnes avisats prèviament, amb el mateix criteri legacy. */
    public static function studentEligible(array $row): bool
    {
        return (string) ($row['INSC CURS'] ?? '') === '0'
            && ((string) ($row['correu_pendent_inici'] ?? '') === '1'
                || (string) ($row['correu_pendent_inici_gen'] ?? '') === '1');
    }

    /**
     * El sender postcommit ha de tornar a validar estat, matrícula, destinatari,
     * titularitat i import exigible amb el servei autoritzat abans d'enviar.
     * El payload no transporta URL, OTP, diners ni PII de contacte.
     */
    public static function noticePlan(string $eventId, string $to, array $tutors, array $students): array
    {
        if (!preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $eventId)
            || !in_array($to, ['1', 'P'], true)) {
            throw new InvalidArgumentException('CUR010_EVENT_INVALID');
        }
        $items = [];
        foreach ($tutors as $row) {
            $id = (string) ($row['DNI'] ?? '');
            if ($id === '' || strtoupper(trim((string) ($row['NOM'] ?? ''))) === 'PENDENT') {
                continue;
            }
            $type = $to === 'P' ? 'TUTOR_PENDING' : 'TUTOR_ACTIVATED';
            $key = hash('sha256', json_encode([$eventId, $type, $id], JSON_THROW_ON_ERROR));
            $items[$key] = ['key' => $key, 'event_id' => $eventId, 'type' => $type, 'tutor_id' => $id];
        }
        // Meriem 28/12: preserve the original tutor+archive lot when there
        // is a tutor; otherwise notify the internal archive once per edition.
        if ($to === 'P' && $items === []) {
            $type = 'ARCHIVE_PENDING';
            $key = hash('sha256', json_encode([$eventId, $type, 'ARCHIVE'], JSON_THROW_ON_ERROR));
            $items[$key] = ['key' => $key, 'event_id' => $eventId, 'type' => $type];
        }
        if ($to === '1') {
            foreach ($students as $row) {
                if (!self::studentEligible($row)) {
                    continue;
                }
                $id = filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    throw new DomainException('CUR010_ENROLLMENT_REVIEW');
                }
                $type = 'STUDENT_ACTIVATED';
                $key = hash('sha256', json_encode([$eventId, $type, $id], JSON_THROW_ON_ERROR));
                $items[$key] = ['key' => $key, 'event_id' => $eventId, 'type' => $type,
                    'enrollment_id' => $id, 'payment_link_policy' => 'RESOLVE_AUTHORIZED_AT_SEND'];
            }
        }
        return array_values($items);
    }

    /**
     * Executar amb la connexió PDO WEB del gestor, després d'autoritzar.
     * $collectNotice només recull la selecció en memòria de la petició.
     * No persistència obligatòria, SMTP, PAY ni commit dins del callback.
     * Errors acadèmics obliguen a rollback; el correu es tracta postcommit.
     * @param callable(PDO,array):void $collectNotice
     */
    public static function stage(
        PDO $web, string $eventId, int $year, string $month, string $course,
        string $expected, string $target, callable $collectNotice
    ): array {
        if (!$web->inTransaction() || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new LogicException('CUR010_TRANSACTION_REQUIRED');
        }
        if ($year < 2000 || $year > 2100 || !preg_match('/^(0[1-9]|1[0-2])$/D', $month)
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $course)) {
            throw new InvalidArgumentException('CUR010_EDITION_INVALID');
        }
        $change = self::stateChange($expected, $target);
        // Validate even when there are no recipients.
        self::noticePlan($eventId, $target, [], []);
        $edition = [$year, $month, $course];
        $rows = self::rows($web, 'SELECT ESTAT, ID_AULA FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE', $edition);
        if (count($rows) !== 1 || (string) $rows[0]['ESTAT'] !== $expected) {
            throw new DomainException('CUR010_STALE_EDITION');
        }
        if (!$change['changed']) {
            return ['changed' => false, 'notices' => 0];
        }
        $legacy = self::rows($web, 'SELECT codi_udg FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE', $edition);
        if (!$legacy) {
            throw new DomainException('CUR010_LEGACY_REVIEW');
        }
        // No sobreescriure un codi UDG real ni reparar drift sense decisió.
        $expectedMarkers = $expected === 'P' ? ['#'] : [null, ''];
        $changedMarkers = 0;
        foreach ($legacy as $row) {
            if (!in_array($row['codi_udg'], $expectedMarkers, true)) {
                throw new DomainException('CUR010_LEGACY_REVIEW');
            }
            if ($row['codi_udg'] !== $change['codi_udg']) {
                ++$changedMarkers;
            }
        }
        $aula = $rows[0]['ID_AULA'];
        if (!is_numeric($aula) || (int) $aula < 1) {
            throw new DomainException('CUR010_CLASSROOM_REVIEW');
        }
        $tutors = self::rows($web, "SELECT p.DNI, p.NOM FROM aula a
            JOIN rel_cuho r ON a.ID_CUHO=r.id_cuho
            JOIN honoraris h ON r.id_hono=h.ID
            JOIN personal p ON h.DNI_TUTOR=p.DNI
            WHERE a.ID_AULA=? AND a.AULA='A' AND h.PERFIL='tutor' AND p.ESTAT=1", [$aula]);
        $students = $target === '1' ? self::rows($web, "SELECT ID, `INSC CURS`,
            correu_pendent_inici, correu_pendent_inici_gen FROM inscripcions
            WHERE `ANY`=? AND MES=? AND CURS=? AND `INSC CURS`='0'
            AND (correu_pendent_inici='1' OR correu_pendent_inici_gen='1') FOR UPDATE", $edition) : [];
        $notices = self::noticePlan($eventId, $target, $tutors, $students);
        $s = $web->prepare('UPDATE curs SET ESTAT=? WHERE `ANY`=? AND MES=? AND CURS=? AND ESTAT=?');
        if (!$s->execute([$target, ...$edition, $expected]) || $s->rowCount() !== 1) {
            throw new RuntimeException('CUR010_STATE_WRITE_FAILED');
        }
        // Normalitzar només les files que canvien, inclosa una edició anul·lada
        // que ja tenia NULL. No tocar altres edicions del mateix codi CURS.
        if ($changedMarkers > 0) {
            $s = $web->prepare('UPDATE cursos SET codi_udg=? WHERE `ANY`=? AND MES=? AND CURS=? AND NOT (codi_udg <=> ?)');
            if (!$s->execute([$change['codi_udg'], ...$edition, $change['codi_udg']]) || $s->rowCount() !== $changedMarkers) {
                throw new RuntimeException('CUR010_LEGACY_WRITE_FAILED');
            }
        }
        foreach ($notices as $notice) {
            $collectNotice($web, $notice + ['year' => $year, 'month' => $month, 'course' => $course,
                'previous_state' => $expected, 'target_state' => $target, 'classroom_id' => (int) $aula]);
        }
        return ['changed' => true, 'notices' => count($notices)];
    }

    /**
     * Efecte postcommit privat: el gestor ha de validar l'estat vigent i
     * l'acceptació SMTP REAL dins de la mateixa petició; per al tutor,
     * el lot complet. No exigeix un journal d'avisos ni tracta QA com ACK.
     * No és una API de navegador, webhook ni recuperació automàtica.
     * @param callable(PDO,array):bool $assertCurrentRealAck
     */
    public static function stageAcceptedNotice(
        PDO $web, array $notice, callable $assertCurrentRealAck
    ): string {
        if (!$web->inTransaction() || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new LogicException('CUR010_TRANSACTION_REQUIRED');
        }
        $type = $notice['type'] ?? null;
        $target = match ($type) {
            'TUTOR_PENDING', 'ARCHIVE_PENDING' => 'P',
            'TUTOR_ACTIVATED', 'STUDENT_ACTIVATED' => '1',
            default => throw new InvalidArgumentException('CUR010_ACK_TYPE_INVALID'),
        };
        $year = $notice['year'] ?? null;
        $month = $notice['month'] ?? null;
        $course = $notice['course'] ?? null;
        if (!is_int($year) || $year < 2000 || $year > 2100
            || !is_string($month) || !preg_match('/^(0[1-9]|1[0-2])$/D', $month)
            || !is_string($course) || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $course)
            || ($notice['target_state'] ?? null) !== $target
            || !is_string($notice['event_id'] ?? null)
            || !is_string($notice['key'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $notice['key'])) {
            throw new InvalidArgumentException('CUR010_ACK_INVALID');
        }
        self::validateIntent($notice);
        $edition = [$year, $month, $course];
        $rows = self::rows($web, 'SELECT ESTAT, ID_AULA FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE', $edition);
        if (count($rows) !== 1 || (string) $rows[0]['ESTAT'] !== $target
            || (int) $rows[0]['ID_AULA'] !== ($notice['classroom_id'] ?? null)
            || $assertCurrentRealAck($web, $notice) !== true || !$web->inTransaction()) {
            return 'REVIEW';
        }
        if (in_array($type, ['TUTOR_ACTIVATED','ARCHIVE_PENDING'], true)) {
            return 'NO_FLAG';
        }
        if ($type === 'STUDENT_ACTIVATED') {
            $id = $notice['enrollment_id'] ?? null;
            if (!is_int($id) || $id < 1) {
                throw new InvalidArgumentException('CUR010_ACK_ENROLLMENT_INVALID');
            }
            $students = self::rows($web, "SELECT `INSC CURS`, correu_pendent_inici,
                correu_pendent_inici_gen FROM inscripcions
                WHERE ID=? AND `ANY`=? AND MES=? AND CURS=? FOR UPDATE", [$id, ...$edition]);
            if (count($students) !== 1 || (string) $students[0]['INSC CURS'] !== '0') {
                return 'REVIEW';
            }
            if ((string) $students[0]['correu_pendent_inici'] === 'X') {
                return 'ALREADY_APPLIED';
            }
            if (!self::studentEligible($students[0])) {
                return 'REVIEW';
            }
            $s = $web->prepare("UPDATE inscripcions SET correu_pendent_inici='X'
                WHERE ID=? AND `ANY`=? AND MES=? AND CURS=? AND `INSC CURS`='0'
                AND (correu_pendent_inici='1' OR correu_pendent_inici_gen='1')");
            if (!$s->execute([$id, ...$edition]) || $s->rowCount() !== 1) {
                throw new RuntimeException('CUR010_ACK_WRITE_FAILED');
            }
            return 'APPLIED';
        }
        // El flag és comú a l'edició, no per tutor. El gestor ha d'acreditar
        // que tots els avisos del lot han estat acceptats. No propagar un
        // flag a una altra edició per una relació d'aula compartida.
        $aula = (int) $rows[0]['ID_AULA'];
        $owners = self::rows($web, 'SELECT `ANY`, MES, CURS FROM curs WHERE ID_AULA=? FOR UPDATE', [$aula]);
        if (count($owners) !== 1) {
            return 'REVIEW';
        }
        $legacy = self::rows($web, 'SELECT avisar_tutor FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE', $edition);
        $classrooms = self::rows($web, 'SELECT avisar_tutor FROM aula WHERE ID_AULA=? FOR UPDATE', [$aula]);
        if (!$legacy || !$classrooms) {
            return 'REVIEW';
        }
        $s = $web->prepare('UPDATE cursos SET avisar_tutor=1 WHERE `ANY`=? AND MES=? AND CURS=?');
        if (!$s->execute($edition)) {
            throw new RuntimeException('CUR010_ACK_WRITE_FAILED');
        }
        $s = $web->prepare('UPDATE aula SET avisar_tutor=1 WHERE ID_AULA=?');
        if (!$s->execute([$aula])) {
            throw new RuntimeException('CUR010_ACK_WRITE_FAILED');
        }
        return 'APPLIED';
    }

    /** Validate the parent correlation, without treating it as evidence of commit. */
    public static function validateIntent(array $notice): void
    {
        $event = $notice['event_id'] ?? null;
        $type = $notice['type'] ?? null;
        $from = $notice['previous_state'] ?? null;
        $to = match ($type) {
            'TUTOR_PENDING', 'ARCHIVE_PENDING' => 'P',
            'TUTOR_ACTIVATED', 'STUDENT_ACTIVATED' => '1',
            default => throw new InvalidArgumentException('CUR010_INTENT_INVALID'),
        };
        $student = $type === 'STUDENT_ACTIVATED';
        $archive = $type === 'ARCHIVE_PENDING';
        $id = $archive ? 'ARCHIVE' : ($notice[$student ? 'enrollment_id' : 'tutor_id'] ?? null);
        if (!is_string($event) || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $event)
            || !is_string($from) || !in_array($from, ['0','1','P'], true) || $from === $to
            || ($notice['target_state'] ?? null) !== $to
            || ($archive && array_intersect_key($notice, array_flip(['tutor_id','enrollment_id','payment_link_policy'])) !== [])
            || ($student ? (!is_int($id) || $id < 1
                || ($notice['payment_link_policy'] ?? null) !== 'RESOLVE_AUTHORIZED_AT_SEND')
                : (!is_string($id) || trim($id) === ''))
            || ($notice['key'] ?? null) !== hash('sha256', json_encode([$event,$type,$id], JSON_THROW_ON_ERROR))) {
            throw new InvalidArgumentException('CUR010_INTENT_INVALID');
        }
    }

    private static function rows(PDO $web, string $sql, array $args): array
    {
        $s = $web->prepare($sql);
        if (!$s->execute($args)) {
            throw new RuntimeException('CUR010_READ_FAILED');
        }
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }
}
