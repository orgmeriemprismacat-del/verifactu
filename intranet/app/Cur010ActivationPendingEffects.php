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
    /** Valors persistits, no etiquetes de la UI. ANUL·LAT queda fora. */
    public static function stateChange(string $from, string $to): array
    {
        if (!in_array($from, ['1', 'P'], true) || !in_array($to, ['1', 'P'], true)) {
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
        $rows = self::rows($web, 'SELECT ESTAT, ID_AULA FROM curs WHERE ANY=? AND MES=? AND CURS=? FOR UPDATE', $edition);
        if (count($rows) !== 1 || (string) $rows[0]['ESTAT'] !== $expected) {
            throw new DomainException('CUR010_STALE_EDITION');
        }
        if (!$change['changed']) {
            return ['changed' => false, 'notices' => 0];
        }
        $legacy = self::rows($web, 'SELECT codi_udg FROM cursos WHERE ANY=? AND MES=? AND CURS=? FOR UPDATE', $edition);
        if (!$legacy) {
            throw new DomainException('CUR010_LEGACY_REVIEW');
        }
        // No sobreescriure un codi UDG real ni reparar drift sense decisió.
        $expectedMarker = $expected === 'P' ? '#' : null;
        foreach ($legacy as $row) {
            if ($row['codi_udg'] !== $expectedMarker) {
                throw new DomainException('CUR010_LEGACY_REVIEW');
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
            WHERE a.ID_AULA=? AND a.AULA='A' AND h.PERFIL='tutor' AND p.ESTAT=1 AND r.ACTIU=1", [$aula]);
        $students = $target === '1' ? self::rows($web, "SELECT ID, `INSC CURS`,
            correu_pendent_inici, correu_pendent_inici_gen FROM inscripcions
            WHERE ANY=? AND MES=? AND CURS=? AND `INSC CURS`='0'
            AND (correu_pendent_inici='1' OR correu_pendent_inici_gen='1') FOR UPDATE", $edition) : [];
        $notices = self::noticePlan($eventId, $target, $tutors, $students);
        $s = $web->prepare('UPDATE curs SET ESTAT=? WHERE ANY=? AND MES=? AND CURS=? AND ESTAT=?');
        if (!$s->execute([$target, ...$edition, $expected]) || $s->rowCount() !== 1) {
            throw new RuntimeException('CUR010_STATE_WRITE_FAILED');
        }
        $s = $web->prepare('UPDATE cursos SET codi_udg=? WHERE ANY=? AND MES=? AND CURS=?');
        if (!$s->execute([$change['codi_udg'], ...$edition]) || $s->rowCount() !== count($legacy)) {
            throw new RuntimeException('CUR010_LEGACY_WRITE_FAILED');
        }
        foreach ($notices as $notice) {
            $stageNotice($web, $notice + ['year' => $year, 'month' => $month, 'course' => $course,
                'target_state' => $target, 'classroom_id' => (int) $aula]);
        }
        return ['changed' => true, 'notices' => count($notices)];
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
