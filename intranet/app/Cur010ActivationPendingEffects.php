<?php
declare(strict_types=1);

/**
 * CUR-010: efectes acadèmics ACTIU/PENDENT. Privat; no controlador ni SMTP.
 * El gestor comú és propietari de l'ACL, confirmació, transacció WEB,
 * journal, versió de l'edició i recuperació. No obrir/confirmar transaccions aquí.
 * No invocar fins que s'hagi integrat el contracte del gestor i l'outbox durable.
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
     * El worker ha de tornar a validar versió, matrícula, destinatari,
     * titularitat i import exigible amb el servei autoritzat, en el moment d'enviar.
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
     * Executar amb la connexió PDO WEB del gestor, després d'autoritzar i
     * reservar l'eventId. $stageNotice ha de persistir al journal/outbox de
     * la MATEIXA transacció; no pot enviar correu, cridar PAY ni fer commit.
     * Qualsevol excepció obliga el gestor a rollback de tot.
     * @param callable(PDO,array):void $stageNotice
     */
    public static function stage(
        PDO $web, string $eventId, int $year, string $month, string $course,
        string $expected, string $target, callable $stageNotice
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
            $stageNotice($web, $notice + ['year' => $year, 'month' => $month, 'course' => $course,
                'previous_state' => $expected, 'target_state' => $target, 'classroom_id' => (int) $aula]);
        }
        return ['changed' => true, 'notices' => count($notices)];
    }

    /**
     * Candidat d'ACK postcommit. La crida és privada i ha de venir del
     * projector del gestor comú, amb el journal bloquejat en la mateixa
     * transacció WEB. No és una API per a un navegador o un webhook SMTP.
     * El callback autoritatiu ha de confirmar l'event vigent (versió/fencing),
     * l'acceptació REAL dels destinataris i, per al tutor, el lot complet.
     * Sense aquest contracte integrat, no invocar.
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
            'TUTOR_PENDING' => 'P',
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
        if ($type === 'TUTOR_ACTIVATED') {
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
            'TUTOR_PENDING' => 'P',
            'TUTOR_ACTIVATED', 'STUDENT_ACTIVATED' => '1',
            default => throw new InvalidArgumentException('CUR010_INTENT_INVALID'),
        };
        $student = $type === 'STUDENT_ACTIVATED';
        $id = $notice[$student ? 'enrollment_id' : 'tutor_id'] ?? null;
        if (!is_string($event) || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $event)
            || !is_string($from) || !in_array($from, ['0','1','P'], true) || $from === $to
            || ($notice['target_state'] ?? null) !== $to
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
