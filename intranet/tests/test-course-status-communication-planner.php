<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/CourseStatusCommunicationPlanner.php';

function check(bool $ok, string $reason): void {
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}
$s = [
    'operation_id' => 'op-fixture', 'edition_id' => 'edition-fixture',
    'previous_state' => 'ACTIU', 'target_state' => 'PENDENT',
    'course_title' => 'Curs <prova>', 'month' => '03', 'year' => '2027',
    'month_text' => 'de març', 'start_date_text' => 'el 3 de març',
    'start_date_label' => '3 de març', 'opening_text' => 'Dilluns', 'decision_day' => 'dilluns',
    'next_dates' => ['5 de maig <prova>'],
    'mail' => ['secretary' => 'secretary@example.invalid', 'secretary_name' => 'Secretaria PrisMa',
        'signature_name' => 'Operadora Prova', 'signature_department' => 'Secretaria', 'archive' => 'archive@example.invalid',
        'support' => 'support@example.invalid', 'it' => 'it@example.invalid'],
    'tutors' => [['id' => 't1', 'name' => 'Tutor <prova>', 'surname' => 'Cognom',
        'corporate_email' => 'tutor@example.invalid', 'personal_email' => 'personal@example.invalid'],
        ['name' => 'PENDENT']],
    'students' => [['id' => 'a1', 'name' => 'Alumne', 'surname' => 'Prova',
        'document' => 'TEST1', 'email' => 'student@example.invalid', 'phone' => '000',
        'payment_enrollment_id' => 'a1', 'paid_cents' => 1000, 'payment_method_label' => 'targeta de dèbit o crèdit',
        'outstanding_cents' => 2000, 'total_cents' => 3000, 'pending_notice' => true],
        ['id' => 'a2', 'name' => 'Segon', 'surname' => 'Prova', 'document' => 'TEST2',
        'email' => 'student2@example.invalid', 'phone' => '000',
        'payment_enrollment_id' => 'a2', 'paid_cents' => 0, 'outstanding_cents' => 0, 'total_cents' => 0, 'pending_notice' => true]],
];
$p = new CourseStatusCommunicationPlanner();
$pending = $p->preview($s);
check(count($pending['messages']) === 2, 'Pending tutor only');
check(count($pending['reminders']) === 1, 'Separate pending students workflow');
check($pending['messages'][0]['reply_to'] === 'tutor@example.invalid', 'Legacy internal Reply-To');
check($pending['messages'][0]['reply_to_name'] === 'Tutor <prova> Cognom', 'Original tutor Reply-To display name');
check($pending['messages'][0]['recipient_name'] === 'Secretaria PrisMa', 'Original archive display name');
check($pending['messages'][1]['recipient_name'] === 'Tutor <prova> Cognom', 'Original tutor display name');
check($pending['messages'][1]['from_name'] === 'Secretaria PrisMa', 'Original From name');
check($pending['messages'][1]['signature_name'] === 'Operadora Prova' && $pending['messages'][1]['signature_department'] === 'Secretaria', 'Original operator signature data');
check(!in_array('PENDING_STUDENTS_NOTIFIED', $pending['messages'][0]['requires'], true), 'Original independent tutor workflow');
check($pending['delivery_enabled'] === false, 'Preview cannot deliver');
check($pending === $p->preview($s), 'Deterministic replay');
check(str_contains($pending['messages'][0]['html'], '&lt;prova&gt;'), 'Escaped HTML');
$noTutor=$p->preview(array_replace($s,['tutors'=>[['name'=>'PENDENT']]]));
check(count($noTutor['messages'])===1 && $noTutor['messages'][0]['recipient_role']==='ARCHIVE','single internal fallback');
check($noTutor['messages'][0]['recipient']==='archive@example.invalid' && $noTutor['messages'][0]['reply_to']==='secretary@example.invalid','archive and internal reply');
check($noTutor['messages'][0]['payment_link_scope']===null && !str_contains($noTutor['messages'][0]['html'],'Els alumnes estan avisats'),'truthful fallback without PAY or student message');
check(count($p->preview(array_replace($s,['tutors'=>[]]))['messages'])===1,'empty tutor inventory same fallback');
$s['previous_state'] = 'PENDENT';
$s['target_state'] = 'ACTIU';
$active = $p->preview($s);
check(count($active['messages']) === 9, 'Five tutor and four student envelopes');
check($active['messages'][0]['reply_to'] === 'secretary@example.invalid', 'Active internal Reply-To');
check($active['messages'][1]['recipient_name'] === 'Suport PrisMa', 'Original support name');
check($active['messages'][2]['recipient_name'] === 'Suport Informàtic PrisMa', 'Original IT name');
check($active['messages'][0]['reply_to_name'] === 'Secretaria PrisMa', 'Original active Reply-To name');
$student = array_values(array_filter($active['messages'], fn($m) => $m['recipient_role'] === 'STUDENT'));
check(str_contains($student[0]['html'], 'començava el <strong>3 de març</strong>'), 'Original date with article and emphasis');
check(str_contains($student[0]['html'], "style='color: #496BAA'"), 'Original course title color');
check(str_contains($student[0]['html'], 'del dia <strong>3 de març</strong>'), 'Original date without duplicated article');
check(str_contains($active['messages'][0]['html'], "style='color: #496baa'"), 'Original tutor emphasis');
check(str_contains($student[0]['html'], '[URL_PAGAMENT_CONFIRMADA]'), 'Pending link placeholder');
check(!str_contains($student[1]['html'], 'Pendent de pagar'), 'No leaked balance from prior student');
check(!str_contains($student[1]['html'], 'targeta de dèbit'), 'No leaked payment method');
// A paid-in-full transfer after a partial card payment must not inherit the link or balance.
$sequence = $s;
$sequence['students'][1]['paid_cents'] = 3000;
$sequence['students'][1]['total_cents'] = 3000;
$sequence['students'][1]['payment_method_label'] = 'transferència bancària';
$sequence['students'][] = array_replace($s['students'][1], [
    'id' => 'a3', 'payment_enrollment_id' => 'a3', 'email' => 'third@example.invalid', 'document' => 'TEST3',
    'total_cents' => 4000, 'outstanding_cents' => 4000,
]);
$sequenceStudents = array_values(array_filter($p->preview($sequence)['messages'], fn($m) => $m['recipient_role'] === 'STUDENT'));
check(str_contains($sequenceStudents[1]['html'], 'transferència bancària'), 'Own transfer method');
check(!str_contains($sequenceStudents[1]['html'], 'targeta de dèbit'), 'No inherited card method');
check(!str_contains($sequenceStudents[1]['html'], 'Pendent de pagar'), 'No inherited outstanding amount');
check(!str_contains($sequenceStudents[1]['html'], '[URL_PAGAMENT_CONFIRMADA]'), 'No inherited payment link');
check(str_contains($sequenceStudents[2]['html'], '40,00'), 'Own outstanding amount for unpaid student');
check(!str_contains($sequenceStudents[2]['html'], 'transferència bancària'), 'No inherited transfer method');
check(!str_contains($sequenceStudents[2]['html'], 'targeta de dèbit'), 'No inherited card method for unpaid student');
check(str_contains($sequenceStudents[2]['html'], '[URL_PAGAMENT_CONFIRMADA]'), 'Own unresolved payment link');
check(str_contains($sequenceStudents[0]['html'], 'Pagar amb targeta'), 'WEB card CTA reused');
check(!str_contains($sequenceStudents[0]['html'], 'Transferència o ingrés bancari'), 'No unverified bank instructions in activation');
check($sequenceStudents[0]['payment_link_scope']['enrollment_id'] === 'a1', 'First link scope');
check($sequenceStudents[1]['payment_link_scope'] === null, 'Paid student has no link scope');
check($sequenceStudents[2]['payment_link_scope']['enrollment_id'] === 'a3', 'Third link scope is independent');
check($sequenceStudents[2]['payment_link_scope']['outstanding_cents'] === 4000, 'Own link amount');
check(in_array('PAYMENT_RECIPIENT_AUTHORIZED', $sequenceStudents[2]['requires'], true), 'Payer authorization required');
$bad = $sequence;
$bad['students'][2]['payment_enrollment_id'] = 'a1';
try {
    $p->preview($bad);
    throw new RuntimeException('Cross-enrollment payment snapshot accepted');
} catch (InvalidArgumentException $expected) {}

 // Cross-PR contract: the exact #2192 parent key and WEB edition are preserved,
 // while only the intended tutor or student is rendered.
 $scoped = $sequence;
 $scoped['course_code'] = 'CURS_TEST';
 $scoped['edition_id'] = '2027CURS_TEST03';
 $scoped['classroom_id'] = 42;
 $scoped['students'][0]['id'] = '101';
 $scoped['students'][0]['payment_enrollment_id'] = '101';
 $scoped['students'][0]['idpag'] = '9001';
 $scoped['students'][0]['enrollment_type'] = 'I';
 $notice = [
     'event_id' => $scoped['operation_id'], 'type' => 'STUDENT_ACTIVATED',
     'enrollment_id' => 101, 'previous_state' => 'P', 'target_state' => '1', 'year' => 2027, 'month' => '03',
     'course' => 'CURS_TEST', 'classroom_id' => 42,
     'payment_link_policy' => 'RESOLVE_AUTHORIZED_AT_SEND',
 ];
 $notice['key'] = hash('sha256', json_encode([$notice['event_id'], $notice['type'], 101], JSON_THROW_ON_ERROR));
 $one = $p->previewActivationPendingIntent($notice, $scoped);
 check($one['intent_key'] === $notice['key'], 'Preserve parent intent');
 check(count($one['messages']) === 2, 'Only target student and archive');
 check($one['delivery_enabled'] === false, 'Scoped preview does not authorize delivery');
 check($one === $p->previewActivationPendingIntent($notice, $scoped), 'Stable scoped replay');
 check($one['messages'][0]['payment_link_scope']['enrollment_id'] === '101', 'Own payment scope');
 check($one['messages'][0]['recipient_role'] === 'ARCHIVE' && $one['messages'][1]['recipient_role'] === 'STUDENT', 'Original recipient roles');
 check($one['messages'][0]['html'] === $one['messages'][1]['html'], 'Archive retains original identical message');
 check($one['messages'][0]['payment_link_scope'] === $one['messages'][1]['payment_link_scope'], 'Same individual payment link in archive copy');
 check($one['messages'][0]['requires'] === $one['messages'][1]['requires'], 'No additional archive policy');
 $tutorNotice = $notice;
 $tutorNotice['type'] = 'TUTOR_ACTIVATED';
 $tutorNotice['tutor_id'] = 't1';
 unset($tutorNotice['enrollment_id'], $tutorNotice['payment_link_policy']);
 $tutorNotice['key'] = hash('sha256', json_encode([$notice['event_id'], 'TUTOR_ACTIVATED', 't1'], JSON_THROW_ON_ERROR));
 check(count($p->previewActivationPendingIntent($tutorNotice, $scoped)['messages']) === 5, 'Only target tutor and internal copies');
 $pendingScope = $scoped;
 $pendingScope['target_state'] = 'PENDENT';
 $pendingScope['previous_state'] = 'ACTIU';
 $pendingIntent = $tutorNotice;
 $pendingIntent['target_state'] = 'P';
 $pendingIntent['previous_state'] = '1';
 $pendingIntent['type'] = 'TUTOR_PENDING';
 $pendingIntent['key'] = hash('sha256', json_encode([$notice['event_id'], 'TUTOR_PENDING', 't1'], JSON_THROW_ON_ERROR));
 check(count($p->previewActivationPendingIntent($pendingIntent, $pendingScope)['messages']) === 2, 'Pending tutor only');
 $restored = $scoped;
 $restored['previous_state'] = 'ANUL·LAT';
 $restoredIntent = array_replace($tutorNotice, ['previous_state' => '0']);
 check(count($p->previewActivationPendingIntent($restoredIntent, $restored)['messages']) === 5, 'Actual previous state retained from producer');
 $linkCalls = 0;
 $resolved = $p->renderActivationPaymentLink($one, 'development', function (array $scope, string $environment) use (&$linkCalls): string {
     ++$linkCalls;
     check($scope['enrollment_id'] === '101' && $scope['outstanding_cents'] === 2000 && $scope['paid_cents'] === 1000 && $scope['total_cents'] === 3000 && $scope['idpag'] === '9001' && $scope['enrollment_type'] === 'I', 'Own enrollment sent to PAY resolver');
     check($environment === 'development', 'Environment passed through');
     return 'https://pay-dev.prisma.cat/pagament/#test-token';
 });
 check($linkCalls === 1, 'Resolve once for both copies');
 check($resolved['messages'][0]['html'] === $resolved['messages'][1]['html'], 'Identical resolved body');
 check(str_contains($resolved['messages'][1]['html'], 'https://pay-dev.prisma.cat/pagament/#test-token'), 'Resolved link used');
 check(!str_contains($resolved['messages'][1]['html'], '[URL_PAGAMENT_CONFIRMADA]'), 'No unresolved payment placeholder');
 check($resolved['delivery_enabled'] === false, 'Rendering does not send');
 foreach (['https://pay.prisma.cat/pagament/#test-token', 'https://pay-dev.prisma.cat.evil.invalid/pagament/#test-token', null] as $wrongUrl) {
     try {
         $p->renderActivationPaymentLink($one, 'development', fn() => $wrongUrl);
         throw new RuntimeException('Invalid payment URL accepted');
     } catch (DomainException $expected) {}
 }
 foreach (['P', 'G'] as $family) {
     $groupScope = $scoped;
     $groupScope['students'][0]['enrollment_type'] = $family;
     $groupPlan = $p->previewActivationPendingIntent($notice, $groupScope);
     $grouped = $p->renderActivationPaymentLink($groupPlan, 'development', fn() => 'https://pay-dev.prisma.cat/pagaments/#fixture-group');
     check(str_contains($grouped['messages'][1]['html'], '/pagaments/#fixture-group'), 'Grouped canonical route can be rendered');
     try {
         $p->renderActivationPaymentLink($groupPlan, 'development', fn() => 'https://pay-dev.prisma.cat/pagament/#wrong-family');
         throw new RuntimeException('Wrong route accepted');
     } catch (DomainException $expected) {}
 }
 $missingIdentity = $scoped;
 unset($missingIdentity['students'][0]['idpag']);
 try {
     $p->renderActivationPaymentLink($p->previewActivationPendingIntent($notice, $missingIdentity), 'development', fn() => throw new RuntimeException('Should not call PAY without IDPAG'));
     throw new RuntimeException('Missing IDPAG accepted');
 } catch (DomainException $expected) {}
 $paidScoped = $scoped;
 $paidScoped['students'][0]['outstanding_cents'] = 0;
 $paidScoped['students'][0]['paid_cents'] = 3000;
 $paidPlan = $p->previewActivationPendingIntent($notice, $paidScoped);
 check($p->renderActivationPaymentLink($paidPlan, 'development', fn() => throw new RuntimeException('Unexpected PAY call')) === $paidPlan, 'Fully paid student requires no link');
 $inconsistent = $scoped;
 $inconsistent['students'][0]['outstanding_cents'] = 100;
 try {
     $p->previewActivationPendingIntent($notice, $inconsistent);
     throw new RuntimeException('Inconsistent confirmed amounts accepted');
 } catch (InvalidArgumentException $expected) {}
 $duplicate = $scoped;
 $duplicate['students'][] = $scoped['students'][0];
 $ineligible = $scoped;
 $ineligible['students'][0]['pending_notice'] = false;
 foreach ([
     [array_replace($notice, ['key' => str_repeat('0', 64)]), $scoped],
     [array_replace($notice, ['previous_state' => '0']), $scoped],
     [array_replace($notice, ['course' => 'OTHER']), $scoped],
     [array_replace($notice, ['classroom_id' => 43]), $scoped],
     [$notice, array_replace($scoped, ['operation_id' => 'other'])],
     [$notice, array_replace($scoped, ['edition_id' => '2027OTHER03'])],
     [$notice, $duplicate], [$notice, $ineligible],
 ] as [$badNotice, $badSnapshot]) {
     try {
         $p->previewActivationPendingIntent($badNotice, $badSnapshot);
         throw new RuntimeException('Invalid notice binding accepted');
     } catch (InvalidArgumentException $expected) {}
 }

$defaultBlock = (new Template())->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar();
check(str_contains($defaultBlock, '[CODI_CURS]-[MES]'), 'Legacy bank reference placeholders preserved');
check(str_contains($defaultBlock, 'TRANSFERÈNCIA o INGRÉS BANCARI'), 'Default template retains bank option');
$s['target_state'] = 'ANUL·LAT';
$cancel = $p->preview($s);
check(count($cancel['messages']) === 9, 'Cancellation envelopes');
check(in_array('CANCELLATION_STUDENTS_NOTIFIED', $cancel['messages'][0]['requires'], true), 'Tutor gate');
$student = array_values(array_filter($cancel['messages'], fn($m) => $m['recipient_role'] === 'STUDENT'));
check(str_contains($student[0]['html'], '25%'), 'Original paid template');
check(str_contains($student[0]['html'], 'el <strong>3 de març</strong>'), 'Original cancellation date emphasis');
check($student[0]['recipient_name'] === 'Alumne Prova', 'Original student display name');
check(!str_contains($student[1]['html'], '25%'), 'Original unpaid template');
check(!str_contains($student[0]['html'], '[NOM_ALUMNE]'), 'Substitution');
check(!in_array('CANCELLATION_POLICY_APPROVED', $student[0]['requires'], true), 'Communication is not blocked by individual economic approval');
check(str_contains($student[0]['html'], 'revisarem el cas individualment'), 'Conditional offer caveat preserved');
check(in_array('ECONOMIC_SNAPSHOT_CONFIRMED', $student[0]['requires'], true), 'Accurate payment snapshot still required');
check($cancel['delivery_enabled'] === false, 'Approval does not activate transport');

 // Mass cancellation: use the frozen selection, not all currently cancelled rows.
 $bulk = $s;
 $bulk['course_code'] = 'CURS_TEST';
 $bulk['operation_id'] = 'cancel-fixture';
 $bulk['students'][0]['id'] = '101';
 $bulk['students'][0]['payment_enrollment_id'] = '101';
 $bulk['students'][1]['id'] = '102';
 $bulk['students'][1]['payment_enrollment_id'] = '102';
 $event = array_intersect_key($bulk, array_flip(['operation_id', 'edition_id', 'year', 'month',
     'course_code', 'previous_state', 'target_state']));
 $event['edition_committed'] = true;
 $event['children'] = [];
 foreach ($bulk['students'] as $row) {
     $id = (int) $row['id'];
     $event['children'][] = [
         'enrollment_id' => $id, 'original_state' => '0',
         'child_key' => 'CUR010-' . hash('sha256', $event['operation_id'] . ':' . $id),
         'academic_committed' => true, 'economic_snapshot_confirmed' => true,
         'individual_notice_excluded' => true,
         'academic' => ['legacy_status' => 'CANCELLED', 'moodle_status' => 'NOT_APPLICABLE',
             'recipient_hash' => hash('sha256', strtolower(trim($row['email'])))],
     ];
 }
 $bulkPlan = $p->previewCommittedCancellation($event, $bulk);
 check(count($bulkPlan['messages']) === 9 && $bulkPlan['held'] === [], 'Complete mass cancellation preview');
 check($bulkPlan['delivery_enabled'] === false, 'Cancellation preview cannot send');
 check($bulkPlan === $p->previewCommittedCancellation($event, $bulk), 'Mass cancellation replay stable');
 $bulkTutors = array_values(array_filter($bulkPlan['messages'], fn($m) => $m['template_code'] === 'ANUL·LAT_TUTOR'));
 check(count($bulkTutors) === 5 && count($bulkTutors[0]['student_ack_keys']) === 2, 'Tutor depends on all actual student ACKs');
 check(in_array('CANCELLATION_STUDENTS_NOTIFIED', $bulkTutors[0]['requires'], true), 'Original tutor claim remains gated');
 $partial = $event;
 $partial['children'][1]['academic']['moodle_status'] = 'REVIEW_REQUIRED';
 $partialPlan = $p->previewCommittedCancellation($partial, $bulk);
 check(count($partialPlan['messages']) === 2 && $partialPlan['held'][0]['enrollment_id'] === 102, 'Partial lot holds tutor and unresolved child only');
 $invalidChildSnapshot = $bulk;
 $invalidChildSnapshot['students'][1]['payment_enrollment_id'] = '101';
 $invalidChildPlan = $p->previewCommittedCancellation($event, $invalidChildSnapshot);
 check(count($invalidChildPlan['messages']) === 2 && $invalidChildPlan['held'][0]['enrollment_id'] === 102, 'Malformed child does not block unrelated child');
 $wrongRecipient = $event;
 $wrongRecipient['children'][0]['academic']['recipient_hash'] = $event['children'][1]['academic']['recipient_hash'];
 check($p->previewCommittedCancellation($wrongRecipient, $bulk)['held'][0]['enrollment_id'] === 101, 'Reject other child recipient');
 $duplicateNotice = $event;
 $duplicateNotice['children'][0]['individual_notice_excluded'] = false;
 check($p->previewCommittedCancellation($duplicateNotice, $bulk)['held'][0]['enrollment_id'] === 101, 'Do not duplicate individual notice');
 $wrongChild = $event;
 $wrongChild['children'][0]['child_key'] = $event['children'][1]['child_key'];
 $wrongState = $event;
 $wrongState['children'][0]['original_state'] = 'X';
 $duplicateChild = $event;
 $duplicateChild['children'][] = $event['children'][0];
 foreach ([
     [$wrongChild, $bulk], [$wrongState, $bulk], [$duplicateChild, $bulk],
     [array_replace($event, ['edition_committed' => false]), $bulk],
     [$event, array_replace($bulk, ['edition_id' => 'other'])],
     [$event, array_replace($bulk, ['students' => [$bulk['students'][0]]])],
 ] as [$badEvent, $badSnapshot]) {
     try {
         $p->previewCommittedCancellation($badEvent, $badSnapshot);
         throw new RuntimeException('Invalid mass cancellation binding accepted');
     } catch (InvalidArgumentException $expected) {}
 }

$s['tutors'][0]['personal_email'] = 'tutor@example.invalid';
check(count($p->preview($s)['messages']) === 8, 'Identical tutor mailboxes deduplicate');
$s['students'][0]['email'] = 'bad';
try {
    $p->preview($s);
    throw new RuntimeException('Invalid recipient accepted');
} catch (InvalidArgumentException $expected) {
    // No plan returned.
}
echo "Course status communication preview tests passed\n";
