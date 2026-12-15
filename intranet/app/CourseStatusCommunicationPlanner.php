<?php
declare(strict_types=1);

require_once __DIR__ . '/Template.php';

/**
 * Read-only communication planner. Only trusted, server-side transition snapshots
 * may be supplied. No database writes, transport, SMTP credentials or HTTP entrypoint.
 * The transition coordinator owns commit/confirmation and the shared mail gateway.
 */
final class CourseStatusCommunicationPlanner
{
    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function field(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === '') {
            throw new InvalidArgumentException('Missing snapshot field: ' . $key);
        }
        return $data[$key];
    }

    private static function address(array $data, string $key): string
    {
        $value = self::field($data, $key);
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid address field: ' . $key);
        }
        return $value;
    }

    private static function money(array $data, string $key): int
    {
        if (!isset($data[$key]) || !is_int($data[$key]) || $data[$key] < 0) {
            throw new InvalidArgumentException('Invalid minor units: ' . $key);
        }
        return $data[$key];
    }

    private static function euro(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }


    /**
     * Consumer of the individual notice intents staged by #2192.
     * Both arguments must be reconstructed server-side from the committed
     * operation and its current, fenced WEB snapshot. Never accept POST data.
     * No queue, database write, URL generation, ACK or transport here.
     */
    public function previewActivationPendingIntent(array $intent, array $snapshot): array
    {
        $event = self::field($intent, 'event_id');
        $type = self::field($intent, 'type');
        $target = match ($type) {
            'TUTOR_PENDING' => 'P',
            'TUTOR_ACTIVATED', 'STUDENT_ACTIVATED' => '1',
            default => throw new InvalidArgumentException('Unsupported CUR010 intent'),
        };
        $student = $type === 'STUDENT_ACTIVATED';
        $identity = $student ? ($intent['enrollment_id'] ?? null) : self::field($intent, 'tutor_id');
        if (($student && (!is_int($identity) || $identity < 1))
            || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $event)
            || ($intent['target_state'] ?? null) !== $target
            || ($student && ($intent['payment_link_policy'] ?? null) !== 'RESOLVE_AUTHORIZED_AT_SEND')
            || ($intent['key'] ?? null) !== hash('sha256', json_encode([$event, $type, $identity], JSON_THROW_ON_ERROR))) {
            throw new InvalidArgumentException('Invalid CUR010 notice intent');
        }

        $expectedTo = $target === 'P' ? 'PENDENT' : 'ACTIU';
        $expectedFrom = $target === 'P' ? 'ACTIU' : 'PENDENT';
        $year = $intent['year'] ?? null;
        $classroom = $intent['classroom_id'] ?? null;
        $course = self::field($intent, 'course');
        $month = self::field($intent, 'month');
        if (!is_int($year) || $year < 2000 || $year > 2100
            || !is_int($classroom) || $classroom < 1
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $course)
            || !preg_match('/^(0[1-9]|1[0-2])$/D', $month)
            || self::field($snapshot, 'operation_id') !== $event
            || self::field($snapshot, 'previous_state') !== $expectedFrom
            || self::field($snapshot, 'target_state') !== $expectedTo
            || self::field($snapshot, 'year') !== (string) $year
            || self::field($snapshot, 'month') !== $month
            || self::field($snapshot, 'course_code') !== $course
            || ($snapshot['classroom_id'] ?? null) !== $classroom) {
            throw new InvalidArgumentException('Notice and edition snapshot do not match');
        }
        $collection = $student ? 'students' : 'tutors';
        $rows = $snapshot[$collection] ?? null;
        if (!is_array($rows)) {
            throw new InvalidArgumentException('Missing scoped recipient inventory');
        }
        $matches = array_values(array_filter($rows, static fn($row): bool =>
            is_array($row) && ($row['id'] ?? null) === (string) $identity));
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('Notice recipient absent or ambiguous');
        }
        if ($student && ($matches[0]['pending_notice'] ?? null) !== true) {
            throw new InvalidArgumentException('Student no longer eligible for activation notice');
        }
        $snapshot['tutors'] = $student ? [] : $matches;
        $snapshot['students'] = $student ? $matches : [];
        $plan = $this->preview($snapshot);
        if ($plan['messages'] === []) {
            throw new InvalidArgumentException('Notice has no eligible recipient');
        }
        // The parent intent remains owned by #2192. Child keys identify the
        // actual envelopes; staging/real ACK aggregation belongs to the
        // shared durable notification service, never to this preview.
        return ['intent_key' => $intent['key']] + $plan;
    }


    /**
     * Preview from the mass-cancellation owner's committed manifest (#2193/#2188).
     * The owner must reconstruct both inputs from the same authoritative event,
     * not from the optional UI preview, current list of X rows, or POST fields.
     * Each child is bound to the #2193 correlation key and #2113 academic result.
     * These checks do not prove a database commit; this is not a sender.
     */
    public function previewCommittedCancellation(array $event, array $snapshot): array
    {
        $op = self::field($event, 'operation_id');
        if (!preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $op)
            || ($event['edition_committed'] ?? null) !== true
            || ($event['target_state'] ?? null) !== 'ANUL·LAT'
            || !in_array($event['previous_state'] ?? null, ['ACTIU', 'PENDENT'], true)) {
            throw new InvalidArgumentException('Cancellation edition not confirmed');
        }
        foreach (['operation_id', 'edition_id', 'year', 'month', 'course_code', 'previous_state', 'target_state'] as $field) {
            if (self::field($event, $field) !== self::field($snapshot, $field)) {
                throw new InvalidArgumentException('Cancellation snapshot scope mismatch');
            }
        }
        if (!is_array($event['children'] ?? null) || !is_array($snapshot['students'] ?? null)
            || !is_array($snapshot['tutors'] ?? null)) {
            throw new InvalidArgumentException('Incomplete cancellation inventory');
        }
        $children = [];
        foreach ($event['children'] as $child) {
            $id = $child['enrollment_id'] ?? null;
            if (!is_int($id) || $id < 1 || isset($children[$id])
                || ($child['original_state'] ?? null) !== '0'
                || ($child['child_key'] ?? null) !== 'CUR010-' . hash('sha256', $op . ':' . $id)) {
                throw new InvalidArgumentException('Invalid cancellation child binding');
            }
            $children[$id] = $child;
        }
        $students = [];
        foreach ($snapshot['students'] as $row) {
            $id = self::field($row, 'id');
            if (!isset($children[$id]) || isset($students[$id]) || (string) $children[$id]['enrollment_id'] !== $id) {
                throw new InvalidArgumentException('Cancellation recipient outside committed manifest');
            }
            $students[$id] = $row;
        }
        if (count($children) !== count($students)) {
            throw new InvalidArgumentException('Cancellation recipient inventory incomplete');
        }
        ksort($children, SORT_NUMERIC);
        $messages = [];
        $held = [];
        $studentKeys = [];
        foreach ($children as $id => $child) {
            $row = $students[$id];
            $academic = $child['academic'] ?? [];
            // The producer resolves ownership and the preserved amount before
            // cancellation. A fiscal decision or refund is not a prerequisite
            // for informing an academically cancelled student.
            if (($child['economic_snapshot_confirmed'] ?? null) !== true
                || !in_array($academic['legacy_status'] ?? null, ['CANCELLED', 'ALREADY_CANCELLED'], true)
                || !in_array($academic['moodle_status'] ?? null, ['REVOKED', 'NOT_ENROLLED', 'NOT_APPLICABLE'], true)
                || ($child['academic_committed'] ?? null) !== true
                || ($child['individual_notice_excluded'] ?? null) !== true
                || !is_string($academic['recipient_hash'] ?? null)
                || !is_string($row['email'] ?? null)
                || !hash_equals(hash('sha256', strtolower(trim($row['email']))), $academic['recipient_hash'])) {
                $held[] = ['enrollment_id' => $id, 'status' => 'REVIEW'];
                continue;
            }
            $scoped = $snapshot;
            $scoped['students'] = [$row];
            $scoped['tutors'] = [];
            try {
                $plan = $this->preview($scoped);
            } catch (InvalidArgumentException $invalid) {
                // A malformed recipient/payment snapshot must not prevent
                // rendering unrelated, confirmed children.
                $held[] = ['enrollment_id' => $id, 'status' => 'REVIEW'];
                continue;
            }
            foreach ($plan['messages'] as $message) {
                $message['cancellation_child_key'] = $child['child_key'];
                if ($message['recipient_role'] === 'STUDENT') {
                    $studentKeys[] = $message['idempotency_key'];
                }
                $messages[] = $message;
            }
        }
        // The original tutor text says all students have been informed.
        // Do not plan it for a partial lot. Even a complete preview is not
        // delivery evidence: the shared sender must check REAL student ACKs.
        if ($held === []) {
            $scoped = $snapshot;
            $scoped['students'] = [];
            $plan = $this->preview($scoped);
            foreach ($plan['messages'] as $message) {
                $message['student_ack_keys'] = $studentKeys;
                $messages[] = $message;
            }
        }
        return ['messages' => $messages, 'held' => $held, 'delivery_enabled' => false];
    }


    /**
     * Candidate descriptors for the existing NotificationOutboxRepository.
     * Pure transformation only: no enqueue, no SMTP, no approval. The owner
     * must bind the COMPLETE frozen inventory and check it on replay before
     * using these descriptors. Persist no raw recipient, HTML, DNI or URL.
     * Reconstruct the approved message under the same fencing at delivery;
     * compare content_digest and recipient_hash before claiming any row.
     */
    public function describeOutboxCandidates(array $plan): array
    {
        if (($plan['delivery_enabled'] ?? null) !== false || !is_array($plan['messages'] ?? null)) {
            throw new InvalidArgumentException('Expected preview-only plan');
        }
        $rows = [];
        foreach ($plan['messages'] as $message) {
            $key = self::field($message, 'idempotency_key');
            $operation = self::field($message, 'operation_id');
            $edition = self::field($message, 'edition_id');
            $role = self::field($message, 'recipient_role');
            $template = self::field($message, 'template_code');
            $version = self::field($message, 'template_version');
            $recipient = self::address($message, 'recipient');
            $requires = $message['requires'] ?? null;
            if (!preg_match('/^[a-f0-9]{64}$/D', $key)
                || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $operation)
                || !in_array($role, ['STUDENT','ARCHIVE','SUPPORT','IT','TUTOR_CORPORATE','TUTOR_PERSONAL'], true)
                || !in_array($template, ['PENDENT_TUTOR','ACTIU_TUTOR','ACTIU_STUDENT','ANUL·LAT_TUTOR','ANUL·LAT_STUDENT'], true)
                || $version !== 'preview-v3'
                || ($message['status'] ?? null) !== 'PREVIEW_ONLY'
                || !is_array($requires) || !in_array('TRANSITION_COMMITTED', $requires, true)
                || isset($rows[$key])) {
                throw new InvalidArgumentException('Invalid preview descriptor');
            }
            foreach ($requires as $requirement) {
                if (!is_string($requirement) || !preg_match('/^[A-Z_]{1,80}$/D', $requirement)) {
                    throw new InvalidArgumentException('Invalid preview dependency');
                }
            }
            $acks = $message['student_ack_keys'] ?? [];
            if (!is_array($acks)) {
                throw new InvalidArgumentException('Invalid student ACK keys');
            }
            foreach ($acks as $ack) {
                if (!is_string($ack) || !preg_match('/^[a-f0-9]{64}$/D', $ack)) {
                    throw new InvalidArgumentException('Invalid student ACK key');
                }
            }
            if (count($acks) !== count(array_unique($acks))) {
                throw new InvalidArgumentException('Duplicate student ACK key');
            }
            $scope = $message['payment_link_scope'] ?? null;
            if ($scope !== null && (!is_array($scope)
                || ($scope['audience'] ?? null) !== $role
                || !in_array('PAYMENT_LINK_CONFIRMED', $requires, true)
                || !in_array('PAYMENT_RECIPIENT_AUTHORIZED', $requires, true)
                || ($role === 'ARCHIVE' && !in_array('PAYMENT_ARCHIVE_POLICY_CONFIRMED', $requires, true)))) {
                throw new InvalidArgumentException('Unbound payment link audience');
            }
            // No content or link resolution in this descriptor. The digest
            // is intentionally over the exact ordered, unresolved envelope.
            $payload = [
                'operation_id' => $operation,
                'edition_id' => $edition,
                'recipient_role' => $role,
                'content_digest' => hash('sha256', json_encode($message, JSON_THROW_ON_ERROR)),
                'requires' => $requires,
                'student_ack_keys' => $acks,
                'has_payment_link' => $scope !== null,
            ];
            if (isset($plan['intent_key'])) {
                $payload['intent_key'] = $plan['intent_key'];
            }
            if (isset($message['cancellation_child_key'])) {
                $payload['cancellation_child_key'] = $message['cancellation_child_key'];
            }
            $rows[$key] = [
                'idempotency_key' => $key,
                'template_code' => $template,
                'template_version' => $version,
                'recipient_type' => 'EMAIL',
                'recipient_hash' => hash('sha256', strtolower(trim($recipient))),
                'payload' => $payload,
                'correlation_id' => 'CUR010|' . $operation,
            ];
        }
        return array_values($rows);
    }

    /**
     * Return preview-only envelopes. No caller may interpret this as send authorization.
     * Invalid or unapproved data fail closed (no partial plan returned).
     * @return array{messages:array,reminders:array,delivery_enabled:bool}
     */
    public function preview(array $s): array
    {
        $op = self::field($s, 'operation_id');
        $from = self::field($s, 'previous_state');
        $to = self::field($s, 'target_state');
        $edition = self::field($s, 'edition_id');
        if (!in_array($from, ['PENDENT', 'ACTIU', 'ANUL·LAT'], true)
            || !in_array($to, ['PENDENT', 'ACTIU', 'ANUL·LAT'], true)
            || $from === $to) {
            throw new InvalidArgumentException('Invalid transition');
        }
        $title = self::field($s, 'course_title');
        $month = self::field($s, 'month');
        $year = self::field($s, 'year');
        if (!preg_match('/^(0[1-9]|1[0-2])$/D', $month) || !preg_match('/^\d{4}$/D', $year)) {
            throw new InvalidArgumentException('Invalid edition date');
        }
        $monthText = self::h(self::field($s, 'month_text'));
        $start = self::h(self::field($s, 'start_date_text'));
        // The original uses the article only in the first occurrence, not after "dia".
        $startLabel = $to === 'ACTIU' ? self::h(self::field($s, 'start_date_label')) : null;
        $course = self::h($title);
        // All addresses come from the trusted configuration/snapshot, never from POST.
        $mail = $s['mail'] ?? [];
        $secretary = self::address($mail, 'secretary');
        $archive = self::address($mail, 'archive');
        $support = $to === 'PENDENT' ? null : self::address($mail, 'support');
        $it = $to === 'PENDENT' ? null : self::address($mail, 'it');
        $subject = match ($to) {
            'PENDENT' => "Curs $title pendent de començar ($month/$year)",
            'ACTIU' => "Inici curs $title pendent de començar ($month/$year)",
            'ANUL·LAT' => "Anul·lació del curs $title ($month/$year)",
        };
        if (preg_match('/[\r\n]/', $subject)) {
            throw new InvalidArgumentException('Invalid subject');
        }
        $messages = [];
        $append = static function (string $kind, string $entity, string $role, string $toEmail,
            string $reply, string $sub, string $html, array $requires = [], ?array $paymentLinkScope = null) use (&$messages, $op, $edition, $secretary): void {
            if (preg_match('/[\r\n]/', $sub)) {
                throw new InvalidArgumentException('Invalid subject');
            }
            // Stable logical slot, independent of a changed email address.
            // Outbox replay must compare the original content/recipient, not
            // enqueue a fresh message under a new address-derived key.
            $key = hash('sha256', json_encode([$op, $edition, $kind, $entity, $role], JSON_THROW_ON_ERROR));
            $message = [
                'idempotency_key' => $key, 'template_code' => $kind, 'template_version' => 'preview-v3',
                'operation_id' => $op, 'edition_id' => $edition,
                'recipient_role' => $role, 'recipient' => $toEmail, 'from' => $secretary,
                'reply_to' => $reply, 'subject' => $sub, 'html' => $html,
                'requires' => $requires, 'status' => 'PREVIEW_ONLY',
                'payment_link_scope' => $paymentLinkScope,
            ];
            if (isset($messages[$key])) {
                if ($messages[$key] !== $message) {
                    throw new LogicException('Conflicting communication for same key');
                }
                return;
            }
            $messages[$key] = $message;
        };
        $reminders = [];
        if ($to === 'PENDENT') {
            $reminders[] = 'Avisar els alumnes des de l’apartat Avís cursos pendents; no duplicar el circuit.';
        }
        if (!is_array($s['tutors'] ?? null) || !is_array($s['students'] ?? null)) {
            throw new InvalidArgumentException('Missing recipient inventory');
        }
        foreach ($s['tutors'] as $t) {
            $name = self::field($t, 'name');
            if (strtoupper(trim($name)) === 'PENDENT') {
                continue;
            }
            $id = self::field($t, 'id');
            $corporate = self::address($t, 'corporate_email');
            $name = self::h($name);
            $html = "<p>Hola, $name,</p>";
            $requires = ['TRANSITION_COMMITTED'];
            if ($to === 'PENDENT') {
                $decision = self::h(self::field($s, 'decision_day'));
                $html .= "<p>T’informem que tenim poques inscripcions a l’edició del mes $monthText del curs <strong style='color: #496baa'>$course</strong> i encara no tenim decidit si comencem el curs o no...</p><p>Els alumnes estan avisats i $decision (o potser abans) acabarem de decidir si el curs tira endavant o hem d’anul·lar l’edició.</p><p>Estem en contacte.</p>";
                $requires[] = 'PENDING_STUDENTS_NOTIFIED';
            } elseif ($to === 'ANUL·LAT') {
                $html .= "<p>T’informem que hem anul·lat l’edició del mes $monthText del curs <strong style='color: #496baa'>$course</strong>.</p><p>Ja hem avisat els alumnes.</p><p>Atentament,</p>";
                $requires[] = 'CANCELLATION_STUDENTS_NOTIFIED';
            } else {
                $html .= "<p>Finalment hem decidit iniciar l’edició del mes $monthText del curs <strong style='color: #496baa'>$course</strong>.</p><p>Quan rebis la prova del formulari, pots fer la revisió.</p><p>Atentament,</p>";
            }
            $kind = $to . '_TUTOR';
            $internalReply = $to === 'ACTIU' ? $secretary : $corporate;
            $append($kind, $id, 'ARCHIVE', $archive, $internalReply, $subject, $html, $requires);
            if ($to !== 'PENDENT') {
                $append($kind, $id, 'SUPPORT', $support, $internalReply, $subject, $html, $requires);
                $append($kind, $id, 'IT', $it, $internalReply, $subject, $html, $requires);
            }
            $append($kind, $id, 'TUTOR_CORPORATE', $corporate, $secretary, $subject, $html, $requires);
            if ($to !== 'PENDENT') {
                $personal = self::address($t, 'personal_email');
                if (strcasecmp($personal, $corporate) !== 0) {
                    $append($kind, $id, 'TUTOR_PERSONAL', $personal, $secretary, $subject, $html, $requires);
                }
            }
        }
        if ($to !== 'PENDENT') {
            foreach ($s['students'] as $a) {
                // ACTIU inventory must come from the canonical pending-notice selector.
                if ($to === 'ACTIU' && ($a['pending_notice'] ?? null) !== true) {
                    continue;
                }
                $id = self::field($a, 'id');
                $email = self::address($a, 'email');
                $name = self::h(self::field($a, 'name'));
                $surname = self::h(self::field($a, 'surname'));
                $dni = self::field($a, 'document');
                $phone = self::h(self::field($a, 'phone'));
                // Mandatory attribution: never accept a payment snapshot without its own enrollment identity.
                if (self::field($a, 'payment_enrollment_id') !== $id) {
                    throw new InvalidArgumentException('Payment snapshot belongs to another enrollment');
                }
                $paymentLinkScope = null;
                $paid = self::money($a, 'paid_cents');
                $method = $paid > 0 ? ' (' . self::h(self::field($a, 'payment_method_label')) . ')' : '';
                $requires = ['TRANSITION_COMMITTED', 'ECONOMIC_SNAPSHOT_CONFIRMED', 'CONTENT_APPROVED'];
                if ($to === 'ANUL·LAT') {
                    // Preserve the approved communication, including the conditional offer
                    // and asterisk. Communicating options is not authorization to change
                    // courses, dispose of reserved funds or execute a refund.
                    $dates = $s['next_dates'] ?? null;
                    if (!is_array($dates)) {
                        throw new InvalidArgumentException('Missing next dates');
                    }
                    $dates = array_map(static fn(string $d): string => self::h($d), $dates);
                    $html = (new Template())->getTemplate_Secretaria_AnularCurs_Alumne($dates, $paid / 100);
                    $html = strtr($html, [
                        '[NOM_ALUMNE]' => $name, '[COG_ALUMNE]' => $surname,
                        '[DNI_ALUMNE]' => self::h($dni), '[CORREU_ALUMNE]' => self::h($email),
                        '[TEL_ALUMNE]' => $phone, '[PAY_ALUMNE]' => self::euro($paid),
                        '[METHOD_PAY]' => $method, '[DATAI]' => $start,
                        '[TITOL]' => $course, '[EDICIO_MES]' => $monthText,
                        '[MES]' => $month, '[ANY]' => $year,
                    ]);
                } else {
                    $due = self::money($a, 'outstanding_cents');
                    $total = self::money($a, 'total_cents');
                    if ($due > $total) {
                        throw new InvalidArgumentException('Outstanding amount exceeds confirmed total');
                    }
                    $opening = self::h(self::field($s, 'opening_text'));
                    $html = "<p>Benvolgut/da $name,</p><p align='justify'>Finalment hem decidit iniciar el curs <strong>$course</strong> que començava $start.</p><p>$opening et donarem accés a l’Apartat General per consultar les lectures i la mediateca. A partir de les 10 del matí del dia <strong>$startLabel</strong> obrirem totes les activitats i podràs començar el curs.</p><p>Actualment, les teves dades personals i de pagament que ens consten són:</p><div style='background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px'><p><strong>Nom:</strong> $name $surname</p><p><strong>NIF/NIE/passaport:</strong> " . self::h($dni) . "</p><p><strong>Correu electrònic:</strong> " . self::h($email) . "</p><p><strong>Telèfon de contacte:</strong> $phone</p><p><strong>Pagament:</strong> " . self::euro($paid) . "€$method.</p>";
                    if ($due > 0) {
                        $html .= '<p><strong>Pendent de pagar:</strong> ' . self::euro($due) . ' € de ' . self::euro($total) . ' €</p>';
                    }
                    $html .= '</div>';
                    if ($due > 0) {
                        // Never generate/encrypt ID_PAG here or accept a live link.
                        // Shared payment-link resolver must supply a safe environment-bound link later.
                        $paymentLinkScope = [
                            'operation_id' => $op, 'edition_id' => $edition,
                            'enrollment_id' => $id, 'outstanding_cents' => $due,
                            'student_email' => $email,
                        ];
                        // ACTIU historically provides a payment link only. Do not invent a
                        // bank concept, payer or eligibility for a transfer in this preview.
                        $block = (new Template())->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar(true);
                        $html .= '<p>Et recordem l’enllaç per fer els pagaments posteriors:</p>' . strtr($block, [
                            '[URL_PAGAMENT]' => '[URL_PAGAMENT_CONFIRMADA]',
                            '[TITOL]' => $course,
                        ]);
                        $requires[] = 'PAYMENT_LINK_CONFIRMED';
                        $requires[] = 'PAYMENT_RECIPIENT_AUTHORIZED';
                    }
                    $html .= '<p>Atentament.</p>';
                }
                $kind = $to . '_STUDENT';
                $archiveRequires = $requires;
                $archiveScope = $paymentLinkScope;
                if ($archiveScope !== null) {
                    // The archive is not the authorized payer. Preserve the
                    // original preview, but distinguish the copy's audience.
                    // A shared sender may not insert a live capability in it
                    // without an explicitly approved archive policy.
                    $archiveRequires[] = 'PAYMENT_ARCHIVE_POLICY_CONFIRMED';
                    $archiveScope['audience'] = 'ARCHIVE';
                }
                if ($paymentLinkScope !== null) {
                    $paymentLinkScope['audience'] = 'STUDENT';
                }
                $append($kind, $id, 'ARCHIVE', $archive, $secretary, $subject . ' - ' . $dni, $html, $archiveRequires, $archiveScope);
                $append($kind, $id, 'STUDENT', $email, $secretary, $subject, $html, $requires, $paymentLinkScope);
            }
        }
        return ['messages' => array_values($messages), 'reminders' => $reminders, 'delivery_enabled' => false];
    }
}
