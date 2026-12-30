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

    private static function optionalText(array $data,string $key):string
    {
        if (!array_key_exists($key,$data)||($data[$key]!==null&&!is_string($data[$key])))
            throw new InvalidArgumentException('Malformed snapshot field: '.$key);
        return (string)$data[$key];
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
            'TUTOR_PENDING', 'ARCHIVE_PENDING' => 'P',
            'TUTOR_ACTIVATED', 'STUDENT_ACTIVATED' => '1',
            default => throw new InvalidArgumentException('Unsupported CUR010 intent'),
        };
        $student = $type === 'STUDENT_ACTIVATED';
        $archive = $type === 'ARCHIVE_PENDING';
        $identity = $archive ? 'ARCHIVE' : ($student ? ($intent['enrollment_id'] ?? null) : self::field($intent, 'tutor_id'));
        if (($student && (!is_int($identity) || $identity < 1))
            || !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $event)
            || ($intent['target_state'] ?? null) !== $target
            || ($archive && array_intersect_key($intent, array_flip(['tutor_id','enrollment_id','payment_link_policy'])) !== [])
            || ($student && ($intent['payment_link_policy'] ?? null) !== 'RESOLVE_AUTHORIZED_AT_SEND')
            || ($intent['key'] ?? null) !== hash('sha256', json_encode([$event, $type, $identity], JSON_THROW_ON_ERROR))) {
            throw new InvalidArgumentException('Invalid CUR010 notice intent');
        }

        $expectedTo = $target === 'P' ? 'PENDENT' : 'ACTIU';
        // #2192 now provides the actual source state. The state manager,
        // not this renderer, authorizes the transition.
        $expectedFrom = match ($intent['previous_state'] ?? null) {
            '0' => 'ANUL·LAT',
            '1' => 'ACTIU',
            'P' => 'PENDENT',
            default => throw new InvalidArgumentException('Missing original state'),
        };
        if ($expectedFrom === $expectedTo) {
            throw new InvalidArgumentException('Invalid original state');
        }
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
            || self::field($snapshot, 'edition_id') !== (string)$year . $course . $month
            || ($snapshot['classroom_id'] ?? null) !== $classroom) {
            throw new InvalidArgumentException('Notice and edition snapshot do not match');
        }
        if ($archive) {
            if (($snapshot['tutors'] ?? null) !== [] || ($snapshot['students'] ?? null) !== [])
                throw new InvalidArgumentException('Internal pending notice must have no personal recipients');
            $plan = $this->preview($snapshot);
            if (count($plan['messages']) !== 1 || $plan['messages'][0]['recipient_role'] !== 'ARCHIVE')
                throw new InvalidArgumentException('Invalid internal pending notice');
            return ['intent_key' => $intent['key']] + $plan;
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
     * Render the single link returned by the existing authorized PAY resolver
     * for a scoped activation intent. The caller owns authorization, balance
     * checks, current edition fencing and the actual PAY invocation.
     * Same URL in the student and archive copies; no token generation here.
     * This remains a prepared message, not permission to send it.
     */
    public function renderActivationPaymentLink(array $plan, string $environment, callable $resolvePaymentLink): array
    {
        if (($plan['delivery_enabled'] ?? null) !== false || !is_array($plan['messages'] ?? null)
            || !is_string($plan['intent_key'] ?? null)) {
            throw new InvalidArgumentException('Expected scoped activation plan');
        }
        $scope = null;
        $indices = [];
        foreach ($plan['messages'] as $index => $message) {
            $candidate = $message['payment_link_scope'] ?? null;
            if ($candidate === null) {
                continue;
            }
            if (!is_array($candidate) || ($scope !== null && $scope !== $candidate)
                || ($message['template_code'] ?? null) !== 'ACTIU_STUDENT'
                || !in_array($message['recipient_role'] ?? null, ['ARCHIVE', 'STUDENT'], true)
                || !str_contains($message['html'], '[URL_PAGAMENT_CONFIRMADA]')) {
                throw new InvalidArgumentException('Payment link outside scoped activation');
            }
            $scope = $candidate;
            $indices[] = $index;
        }
        if ($scope === null) {
            return $plan; // Paid in full / tutor: no PAY call.
        }
        if (count($plan['messages']) !== 2 || count($indices) !== 2
            || array_column($plan['messages'], 'recipient_role') !== ['ARCHIVE', 'STUDENT']
            || $plan['messages'][$indices[0]]['html'] !== $plan['messages'][$indices[1]]['html']) {
            throw new InvalidArgumentException('Expected original student and archive copies');
        }
        $host = match ($environment) {
            'development' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
            default => throw new InvalidArgumentException('Unknown PAY environment'),
        };
        // A runtime resolver must receive the actual IDPAG and enrollment
        // family. Preview fixtures may omit them; delivery preparation may not.
        $idpag = $scope['idpag'] ?? null;
        $type = $scope['enrollment_type'] ?? null;
        if (!is_string($idpag) || !preg_match('/^[1-9][0-9]*$/D', $idpag)
            || (string)(int)$idpag !== $idpag
            || !is_string($type)
            || !in_array($type, ['', 'I', 'R', 'P', 'G'], true)) {
            throw new DomainException('PAY enrollment scope unavailable');
        }
        $route = in_array($type, ['P', 'G'], true) ? '/pagaments/' : '/pagament/';
        // One call, never separately for the archive. Resolver must be the
        // existing authorized PAY service, not a local token generator.
        $url = $resolvePaymentLink($scope, $environment);
        $parts = is_string($url) ? parse_url($url) : false;
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || ($parts['host'] ?? null) !== $host
            || ($parts['path'] ?? null) !== $route
            || !isset($parts['fragment']) || $parts['fragment'] === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['query'])
            || preg_match('/[\\x00-\\x20\\x7f]/', $url)) {
            throw new DomainException('PAY link unavailable for this enrollment');
        }
        foreach ($indices as $index) {
            $plan['messages'][$index]['html'] = str_replace(
                '[URL_PAGAMENT_CONFIRMADA]', self::h($url), $plan['messages'][$index]['html']
            );
        }
        return $plan;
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
            $scoped['payer_contacts']=[];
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
            $scoped['payer_contacts']=[];
            $plan = $this->preview($scoped);
            foreach ($plan['messages'] as $message) {
                $message['student_ack_keys'] = $studentKeys;
                $messages[] = $message;
            }
        }
        if ($held===[] && ($snapshot['notice_v2']??false)) {
            $scoped=$snapshot;$scoped['students']=[];$scoped['tutors']=[];
            foreach ($this->preview($scoped)['messages'] as $message) $messages[]=$message;
        }
        return ['messages' => $messages, 'held' => $held, 'delivery_enabled' => false];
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
        $startText = self::field($s, 'start_date_text');
        $start = self::h($startText);
        $startLabel = null;
        $startEmphasis = $start;
        if ($to !== 'PENDENT') {
            $label = self::field($s, 'start_date_label');
            if (!str_ends_with($startText, $label)) {
                throw new InvalidArgumentException('Inconsistent start date label');
            }
            $startLabel = self::h($label);
            $startEmphasis = self::h(substr($startText, 0, strlen($startText) - strlen($label)))
                . '<strong>' . $startLabel . '</strong>';
        }
        $course = self::h($title);
        // All addresses come from the trusted configuration/snapshot, never from POST.
        $mail = $s['mail'] ?? [];
        $secretary = self::address($mail, 'secretary');
        $secretaryName = self::field($mail, 'secretary_name');
        $signatureName = self::field($mail, 'signature_name');
        $signatureDepartment = self::field($mail, 'signature_department');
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
            string $reply, string $sub, string $html, array $requires, ?array $paymentLinkScope,
            string $toName, string $replyName) use (&$messages, $op, $edition, $secretary, $secretaryName, $signatureName, $signatureDepartment): void {
            if (preg_match('/[\r\n]/', $sub . $toName . $replyName . $secretaryName)) {
                throw new InvalidArgumentException('Invalid subject');
            }
            // Deduplicate retries by operation, template, entity and normalized mailbox.
            // Same tutor's personal and corporate address may be the same.
            $key = hash('sha256', json_encode([$op, $edition, $kind, $entity, strtolower($toEmail)], JSON_THROW_ON_ERROR));
            $message = [
                'idempotency_key' => $key, 'template_code' => $kind, 'template_version' => 'preview-v2',
                'recipient_role' => $role, 'recipient' => $toEmail, 'from' => $secretary,
                'recipient_name' => $toName, 'from_name' => $secretaryName,
                'reply_to' => $reply, 'reply_to_name' => $replyName,
                'signature_name' => $signatureName, 'signature_department' => $signatureDepartment,
                'subject' => $sub, 'html' => $html,
                'requires' => $requires, 'status' => 'PREVIEW_ONLY',
                'payment_link_scope' => $paymentLinkScope,
            ];
            if ($kind==='ANUL·LAT_TUTOR') $message['cancellation_tutor_hash']=hash('sha256',$entity);
            if (isset($messages[$key])) {
                $existing = $messages[$key];
                unset($existing['recipient_role'], $message['recipient_role']);
                if ($existing !== $message) {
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
            $tutorName = trim($name . ' ' . ($to==='ANUL·LAT'?self::optionalText($t,'surname'):self::field($t,'surname')));
            $name = self::h($name);
            $html = "<p>Hola, $name,</p>";
            $requires = ['TRANSITION_COMMITTED'];
            if ($to === 'PENDENT') {
                $decision = self::h(self::field($s, 'decision_day'));
                $html .= "<p>T’informem que tenim poques inscripcions a l’edició del mes $monthText del curs <strong style='color: #496baa'>$course</strong> i encara no tenim decidit si comencem el curs o no...</p><p>Els alumnes estan avisats i $decision (o potser abans) acabarem de decidir si el curs tira endavant o hem d’anul·lar l’edició.</p><p>Estem en contacte.</p>";
                // The original tutor notice and the separate student-pending
                // workflow remain independent; do not introduce a new gate.
            } elseif ($to === 'ANUL·LAT') {
                $html .= "<p>T’informem que hem anul·lat l’edició del mes $monthText del curs <strong style='color: #496baa'>$course</strong>.</p><p>Ja hem avisat els alumnes.</p><p>Atentament,</p>";
                $requires[] = 'CANCELLATION_STUDENTS_NOTIFIED';
            } else {
                $html .= "<p>Finalment hem decidit iniciar l’edició del mes $monthText del curs <strong style='color: #496baa'>$course</strong>.</p><p>Quan rebis la prova del formulari, pots fer la revisió.</p><p>Atentament,</p>";
            }
            $kind = $to . '_TUTOR';
            $internalReply = $to === 'ACTIU' ? $secretary : $corporate;
            $internalReplyName = $to === 'ACTIU' ? $secretaryName : $tutorName;
            $append($kind, $id, 'ARCHIVE', $archive, $internalReply, $subject, $html, $requires, null, $secretaryName, $internalReplyName);
            if ($to !== 'PENDENT') {
                $append($kind, $id, 'SUPPORT', $support, $internalReply, $subject, $html, $requires, null, 'Suport PrisMa', $internalReplyName);
                $append($kind, $id, 'IT', $it, $internalReply, $subject, $html, $requires, null, 'Suport Informàtic PrisMa', $internalReplyName);
            }
            $append($kind, $id, 'TUTOR_CORPORATE', $corporate, $secretary, $subject, $html, $requires, null, $tutorName, $secretaryName);
            if ($to !== 'PENDENT') {
                // An absent optional personal mailbox is not an invalid
                // corporate address. Never synthesize a replacement.
                if ($to!=='ANUL·LAT'||(trim(self::optionalText($t,'personal_email'))!=='' &&
                    (!($s['notice_v2']??false)||filter_var(trim(self::optionalText($t,'personal_email')),FILTER_VALIDATE_EMAIL)))) {
                    $personal = $to==='ANUL·LAT' && ($s['notice_v2']??false) ? trim(self::optionalText($t,'personal_email')) : self::address($t, 'personal_email');
                    $append($kind, $id, 'TUTOR_PERSONAL', $personal, $secretary, $subject, $html, $requires, null, $tutorName, $secretaryName);
                }
            }
        }
        if ($to === 'PENDENT' && $messages === []) {
            // Fallback only with no eligible tutor. No claim that students
            // have already been notified, and no fabricated personal Reply-To.
            $html = "<p>El curs <strong style='color: #496baa'>$course</strong> de l’edició $monthText ($month/$year), amb inici $start, s’ha marcat com a pendent de començar.</p>"
                . "<p>En el moment del canvi no hi havia cap tutor actiu elegible per a l’avís. Recordeu que els alumnes s’avisen des de l’apartat Avís cursos pendents.</p>";
            $append('PENDENT_ARCHIVE','ARCHIVE','ARCHIVE',$archive,$secretary,$subject,$html,
                ['TRANSITION_COMMITTED'],null,$secretaryName,$secretaryName);
        }
        if ($to !== 'PENDENT') {
            foreach ($s['students'] as $a) {
                // ACTIU inventory must come from the canonical pending-notice selector.
                if ($to === 'ACTIU' && ($a['pending_notice'] ?? null) !== true) {
                    continue;
                }
                $id = self::field($a, 'id');
                $email = self::address($a, 'email');
                $last=$to==='ANUL·LAT'?self::optionalText($a,'surname'):self::field($a,'surname');
                $studentName = trim(self::field($a, 'name') . ' ' . $last);
                $name = self::h(self::field($a, 'name'));
                $surname = self::h($last);
                $dni = self::field($a, 'document');
                $phone = self::h($to==='ANUL·LAT'?self::optionalText($a,'phone'):self::field($a,'phone'));
                // Mandatory attribution: never accept a payment snapshot without its own enrollment identity.
                if (self::field($a, 'payment_enrollment_id') !== $id) {
                    throw new InvalidArgumentException('Payment snapshot belongs to another enrollment');
                }
                $paymentLinkScope = null;
                $neutral=$to==='ANUL·LAT' && ($a['recipient_money_scope']??null)==='THIRD_PARTY_REVIEW';
                if ($neutral && (!array_key_exists('paid_cents',$a) || $a['paid_cents']!==null || ($a['payment_method_label']??null)!==''))
                    throw new InvalidArgumentException('Third-party payment details are not authorized for this recipient');
                $paid = $neutral?0:self::money($a, 'paid_cents');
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
                    if ($neutral && ($s['notice_v2']??false)) {
                        // Same original academic options and layout; omit the
                        // payment block rather than assert a zero payment.
                        $html=(new Template())->getTemplate_Secretaria_AnularCurs_Alumne($dates,0);
                        $html=str_replace(
                            ['Les teves dades personals i de pagament','<p><strong>Pagament:</strong> [PAY_ALUMNE] € [METHOD_PAY].</p>','</ol>'],
                            ['Les teves dades personals','','</ol><p>La gestió econòmica, si escau, es farà amb la persona o entitat titular corresponent. Posa’t en contacte amb Secretaria per revisar el teu cas.</p>'],$html);
                        $html=strtr($html,['[NOM_ALUMNE]'=>$name,'[COG_ALUMNE]'=>$surname,'[DNI_ALUMNE]'=>self::h($dni),
                            '[CORREU_ALUMNE]'=>self::h($email),'[TEL_ALUMNE]'=>$phone,'[DATAI]'=>$startEmphasis,
                            '[TITOL]'=>$course,'[MES]'=>$month,'[ANY]'=>$year]);
                    } elseif ($neutral) {
                        // Do not reuse the "unpaid" or "you paid" template:
                        // neither a gift recipient nor another participant
                        // necessarily owns the attributed commercial funds.
                        $html="<p>Benvolgut/da $name,</p><p>T'informem que hem anul·lat l'edició del mes $monthText del curs <strong style='color: #496baa'>$course</strong> que començava $startEmphasis.</p>";
                        if ($dates!==[]) $html.='<p>Altres edicions disponibles: '.implode(', ',$dates).'.</p>';
                        $html.="<p>Si t'interessa una altra edició o necessites informació sobre la inscripció, posa't en contacte amb Secretaria. La gestió econòmica, si escau, es farà amb la persona o entitat titular corresponent.</p><p>Atentament,</p>";
                    } else {
                    $html = (new Template())->getTemplate_Secretaria_AnularCurs_Alumne($dates, $paid / 100);
                    $html = strtr($html, [
                        '[NOM_ALUMNE]' => $name, '[COG_ALUMNE]' => $surname,
                        '[DNI_ALUMNE]' => self::h($dni), '[CORREU_ALUMNE]' => self::h($email),
                        '[TEL_ALUMNE]' => $phone, '[PAY_ALUMNE]' => self::euro($paid),
                        '[METHOD_PAY]' => $method, '[DATAI]' => $startEmphasis,
                        '[TITOL]' => $course, '[EDICIO_MES]' => $monthText,
                        '[MES]' => $month, '[ANY]' => $year,
                    ]);
                    }
                } else {
                    $due = self::money($a, 'outstanding_cents');
                    $total = self::money($a, 'total_cents');
                    if ($due !== max(0, $total - $paid)) {
                        throw new InvalidArgumentException('Inconsistent confirmed payment amounts');
                    }
                    $opening = self::h(self::field($s, 'opening_text'));
                    $html = "<p>Benvolgut/da $name,</p><p align='justify'>Finalment hem decidit iniciar el curs <strong style='color: #496BAA'>$course</strong> que començava $startEmphasis.</p><p>$opening et donarem accés a l’Apartat General per consultar les lectures i la mediateca. A partir de les 10 del matí del dia <strong>$startLabel</strong> obrirem totes les activitats i podràs començar el curs.</p><p>Actualment, les teves dades personals i de pagament que ens consten són:</p><div style='background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px'><p><strong>Nom:</strong> $name $surname</p><p><strong>NIF/NIE/passaport:</strong> " . self::h($dni) . "</p><p><strong>Correu electrònic:</strong> " . self::h($email) . "</p><p><strong>Telèfon de contacte:</strong> $phone</p><p><strong>Pagament:</strong> " . self::euro($paid) . "€$method.</p>";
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
                            'paid_cents' => $paid, 'total_cents' => $total,
                            'student_email' => $email,
                            // #2192 already reads these values from the actual
                            // enrollment and binds the economic result to IDPAG.
                            'idpag' => $a['idpag'] ?? null,
                            'enrollment_type' => $a['enrollment_type'] ?? null,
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
                $append($kind, $id, 'ARCHIVE', $archive, $secretary, $subject . ' - ' . $dni, $html, $requires, $paymentLinkScope, $secretaryName, $secretaryName);
                $append($kind, $id, 'STUDENT', $email, $secretary, $subject, $html, $requires, $paymentLinkScope, $studentName, $secretaryName);
            }
        }
        if ($to==='ANUL·LAT' && ($s['notice_v2']??false)) {
            foreach ($s['payer_contacts']??[] as $payer) {
                $email=self::address($payer,'email');
                $child=self::field($payer,'child_key');
                $html="<p>Benvolgut/da,</p><p>Sentim comunicar-te que el curs <strong>$course</strong>, previst per iniciar-se $startEmphasis, ha estat anul·lat.</p><p>Com a persona responsable de la inscripció o del pagament, posa’t en contacte amb Secretaria per valorar les opcions de canvi de curs, ajornament o la gestió econòmica que correspongui. No s’ha executat cap devolució amb aquest avís.</p><p>Disculpa les molèsties. Restem a la teva disposició.</p>";
                $append('ANUL·LAT_PAYER',$child,'PAYER',$email,$secretary,$subject,$html,['TRANSITION_COMMITTED'],null,'Responsable de la inscripció',$secretaryName);
                $k=hash('sha256',json_encode([$op,$edition,'ANUL·LAT_PAYER',$child,strtolower($email)],JSON_THROW_ON_ERROR));
                $messages[$k]['cancellation_child_key']=$child;
                $append('ANUL·LAT_PAYER',$child,'ARCHIVE',$archive,$secretary,$subject.' - Responsable del pagament',$html,['TRANSITION_COMMITTED'],null,$secretaryName,$secretaryName);
                $k=hash('sha256',json_encode([$op,$edition,'ANUL·LAT_PAYER',$child,strtolower($archive)],JSON_THROW_ON_ERROR));
                $messages[$k]['cancellation_child_key']=$child;
            }
        }
        return ['messages' => array_values($messages), 'reminders' => $reminders, 'delivery_enabled' => false];
    }
}
