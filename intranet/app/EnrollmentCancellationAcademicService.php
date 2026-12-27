<?php

declare(strict_types=1);

/** WEB academic state only. No financial columns, invoice writes or mail. */
final class EnrollmentCancellationAcademicService
{
    public function __construct(private PDO $web, private Closure $withdraw) {}

    public function assertEligible(int $id): void
    {
        $this->source($id);
    }

    public function complete(int $id, string $request, string $actor, string $reason, string $notes = '', ?Closure $guard = null,
        ?Closure $afterWebCommit = null, ?int $originalPaymentId = null, bool $finalClaim = false): array
    {
        if ($id < 1 || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $request) !== 1
            || trim($actor) === '' || strlen($actor) > 120 || trim($reason) === '' || mb_strlen($reason, 'UTF-8') > 80) {
            throw new RuntimeException('Identitat o motiu de baixa no vàlids', 422);
        }
        if (($afterWebCommit === null) !== ($originalPaymentId === null)
            || ($originalPaymentId !== null && ($originalPaymentId < 1 || $guard === null))) {
            throw new InvalidArgumentException('La revocació PAY requereix identitat original i validació WEB');
        }
        if ($finalClaim && ($reason!=='Baixa no aprovat i no pagat' || ($notes!=='Reclamació final de pagament (UC012).' && !str_starts_with($notes,"Reclamació final de pagament (UC012).\n")) || $guard===null || $afterWebCommit===null))
            throw new InvalidArgumentException('La baixa FINAL requereix el circuit FAC027 vinculat');
        if ($this->web->inTransaction()) { throw new LogicException('La baixa acadèmica requereix transacció pròpia'); }
        $schema = $this->web->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'");
        if ($schema->fetchColumn() !== 'InnoDB') { throw new RuntimeException('La inscripció ha de permetre transaccions', 503); }
        $lock = 'uc013-academic-source:' . $id;
        $stmt = $this->web->prepare('SELECT GET_LOCK(?,5)'); $stmt->execute([$lock]);
        if ((int) $stmt->fetchColumn() !== 1) { throw new RuntimeException('Hi ha una altra operació acadèmica en curs', 409); }
        try {
            $this->begin();
            $source = $this->source($id, true,$finalClaim);
            if ($guard !== null) $guard($this->web, $source);
            $identity = [];
            foreach (['ID', 'ANY', 'MES', 'CURS', 'Grup', 'usuari', 'CORREU'] as $field) { $identity[$field] = $source[$field]; }
            if ($notes !== '') {
                if (mb_strlen($notes,'UTF-8')>1500 || stripos($notes,'[SIF_')!==false) throw new RuntimeException('Observacions no vàlides',422);
                $identity['notes']=$notes;
            }
            // Bind the durable WEB marker to the original PAY identity for this flow.
            // Old in-progress markers without that binding must be reconciled, not guessed.
            if ($originalPaymentId !== null) $identity['original_idpag'] = $originalPaymentId;
            if ($finalClaim) $identity['final_claim']=true;
            $key = hash('sha256', json_encode([$request, $actor, $reason, $identity], JSON_THROW_ON_ERROR));
            $observations = (string) ($source['OBSERVACIONS'] ?? '');
            $matched = preg_match('/\[SIF_UC006:([a-f0-9]{64}):([01])([01])\]/', $observations, $old);
            if (substr_count($observations, '[SIF_UC006:') !== ($matched ? 1 : 0)) { throw new RuntimeException('Traça de baixa acadèmica corrupta o duplicada', 409); }
            if ($matched && !hash_equals($old[1], $key)) { throw new RuntimeException('La baixa acadèmica està vinculada a una altra petició o identitat', 409); }
            if (!$matched && !in_array($source['INSC CURS'], ['0', '1', 'M'], true)) { throw new RuntimeException('La inscripció ja estava tancada sense traça d’aquesta baixa', 409); }
            $enrolled = $matched ? $old[2] === '1' : in_array($source['INSC CURS'], ['1', 'M'], true);
            $perennial = !$finalClaim && ($matched ? $old[3] === '1' : (string) $source['PERENNE'] === '1');
            if ($finalClaim && (!$matched && $source['INSC CURS']!=='1' || $matched && ($old[2]!=='1'||$old[3]!=='0')))
                throw new RuntimeException('La baixa FINAL ha canviat d’identitat acadèmica',409);
            if (!$matched) {
                $marker = '[SIF_UC006:' . $key . ':' . (int) $enrolled . (int) $perennial . ']';
                $stmt = $this->web->prepare($finalClaim
                    ? "UPDATE inscripcions SET `INSC CURS`='X', data_reclamacio=CURRENT_TIME, DATA_BAIXA=UTC_TIMESTAMP(), QUI_BAIXA=?, MOTIU_BAIXA=?, pag_observacions=?, OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),' ',?) WHERE ID=? AND `INSC CURS`='1'"
                    : "UPDATE inscripcions SET `INSC CURS`='X', PERENNE='X', DATA_BAIXA=UTC_TIMESTAMP(), QUI_BAIXA=?, MOTIU_BAIXA=?, OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),' ',?) WHERE ID=?");
                $appendReason=static fn($old)=>((string)$old===''?'':$old.'. ').$reason;
                $savedReason=$finalClaim?$appendReason($source['MOTIU_BAIXA']):$reason;
                $savedPayNotes=$finalClaim?$appendReason($source['pag_observacions']):null;
                $append = $marker;
                if (!$finalClaim && $guard !== null && trim((string)$source['MOTIU_BAIXA']) !== '') {
                    $append .= "\nMotiu anterior: ".$source['MOTIU_BAIXA'];
                }
                if ($notes !== '') $append .= "\nObservacions de baixa: ".$notes;
                $stmt->execute($finalClaim?[$actor,$savedReason,$savedPayNotes,$append,$id]:[$actor,$reason,$append,$id]);
                if ($stmt->rowCount() !== 1) { throw new RuntimeException('La baixa WEB no s’ha confirmat', 503); }
                if ($guard !== null) {
                    $saved = $this->source($id, true,$finalClaim);
                    if ($saved['MOTIU_BAIXA'] !== $savedReason || $saved['QUI_BAIXA'] !== $actor
                        || ($finalClaim && ($saved['PERENNE']!==$source['PERENNE']||$saved['pag_observacions']!==$savedPayNotes))
                        || $saved['OBSERVACIONS'] !== $observations.' '.$append) {
                        throw new RuntimeException('La traça no s’ha pogut desar íntegrament',409);
                    }
                }
            } elseif ($source['INSC CURS'] !== 'X' || $source['QUI_BAIXA'] !== $actor || ($finalClaim ? (!str_ends_with((string)$source['MOTIU_BAIXA'],$reason)||!str_ends_with((string)$source['pag_observacions'],$reason)) : $source['MOTIU_BAIXA'] !== $reason)) {
                throw new RuntimeException('La traça acadèmica i la baixa WEB no coincideixen', 409);
            }
            $this->commit();
            // WITHDRAWAL requires committed DATA_BAIXA. The PAY barrier must succeed
            // before Moodle or the SIF academic ACK, including on an identical replay.
            // Deliberately outside the Moodle catch: PAY failure is not Moodle review.
            if ($afterWebCommit !== null) $afterWebCommit();
            $moodle = 'NOT_APPLICABLE';
            $review = null;
            try {
                $names = [];
                if ($enrolled) { $names[] = (string) $source['ANY'] . $source['CURS'] . $source['MES'] . $source['Grup']; }
                if ($perennial) { $names[] = (string) $source['CURS']; }
                foreach (array_unique($names) as $name) {
                    $result = ($this->withdraw)($name, (string) $source['usuari']);
                    if (!is_array($result) || array_keys($result) !== ['current', 'previous']
                        || array_diff($result, ['WITHDRAWN', 'ABSENT']) !== []) { throw new RuntimeException('Resposta de retirada Moodle no vàlida'); }
                    if (in_array('WITHDRAWN', $result, true)) { $moodle = 'REVOKED'; }
                    elseif ($moodle !== 'REVOKED') { $moodle = 'NOT_ENROLLED'; }
                }
            } catch (Throwable) {
                $moodle = 'REVIEW_REQUIRED'; $review = 'MOODLE_TECHNICAL_FAILURE';
            }
            $email = strtolower(trim((string) $source['CORREU']));
            return ['legacy_status' => $matched ? 'ALREADY_CANCELLED' : 'CANCELLED',
                'moodle_status' => $moodle, 'academic_state_before' => $matched ? 'CANCELLED' : ($enrolled ? 'ENROLLED' : 'NOT_ENROLLED'),
                'access_state_before' => $matched ? 'UNKNOWN_RETRY' : ($enrolled || $perennial ? 'ACTIVE_OR_UNKNOWN' : 'NOT_APPLICABLE'),
                'academic_review_reason' => $review,
                'recipient_hash' => filter_var($email, FILTER_VALIDATE_EMAIL) ? hash('sha256', $email) : null];
        } catch (Throwable $error) {
            if ($this->web->inTransaction()) { $this->web->rollBack(); }
            throw $error;
        } finally {
            $stmt = $this->web->prepare('SELECT RELEASE_LOCK(?)'); $stmt->execute([$lock]);
        }
    }

    private function source(int $id, bool $lock = false,bool $finalClaim=false): array
    {
        $stmt = $this->web->prepare('SELECT ID,`ANY`,MES,CURS,Grup,usuari,CORREU,`INSC CURS`,PERENNE,TIPUS_DESC,USOC_PAYMENT_MODEL,OBSERVACIONS,QUI_BAIXA,MOTIU_BAIXA'.($finalClaim?',pag_observacions':'').' FROM inscripcions WHERE ID=?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) { throw new RuntimeException('Inscripció absent o ambigua', 409); }
        $row = $rows[0];
        $model = trim((string) $row['USOC_PAYMENT_MODEL']);
        if (($model !== '' && $model !== 'AFFILIATE_DISCOUNT') || ((int) $row['TIPUS_DESC'] === 4 && $model !== 'AFFILIATE_DISCOUNT')) {
            throw new RuntimeException('Cal utilitzar el circuit USOC específic o classificar-ne el model de pagament', 409);
        }
        return $row;
    }

    private function begin(): void
    {
        if ($this->web->beginTransaction() !== true) { throw new RuntimeException('No es pot iniciar la transacció acadèmica', 503); }
    }

    private function commit(): void
    {
        if ($this->web->commit() !== true) { throw new RuntimeException('Commit acadèmic no confirmat; reintenta la mateixa baixa', 503); }
    }
}
