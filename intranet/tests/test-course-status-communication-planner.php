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
    'mail' => ['secretary' => 'secretary@example.invalid', 'archive' => 'archive@example.invalid',
        'support' => 'support@example.invalid', 'it' => 'it@example.invalid'],
    'tutors' => [['id' => 't1', 'name' => 'Tutor <prova>',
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
check(in_array('PENDING_STUDENTS_NOTIFIED', $pending['messages'][0]['requires'], true), 'No premature assurance');
check($pending['delivery_enabled'] === false, 'Preview cannot deliver');
check($pending === $p->preview($s), 'Deterministic replay');
check(str_contains($pending['messages'][0]['html'], '&lt;prova&gt;'), 'Escaped HTML');
$s['previous_state'] = 'PENDENT';
$s['target_state'] = 'ACTIU';
$active = $p->preview($s);
check(count($active['messages']) === 9, 'Five tutor and four student envelopes');
check($active['messages'][0]['reply_to'] === 'secretary@example.invalid', 'Active internal Reply-To');
$student = array_values(array_filter($active['messages'], fn($m) => $m['recipient_role'] === 'STUDENT'));
check(str_contains($student[0]['html'], 'començava el 3 de març'), 'Original date with article');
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
 $scoped['classroom_id'] = 42;
 $scoped['students'][0]['id'] = '101';
 $scoped['students'][0]['payment_enrollment_id'] = '101';
 $notice = [
     'event_id' => $scoped['operation_id'], 'type' => 'STUDENT_ACTIVATED',
     'enrollment_id' => 101, 'target_state' => '1', 'year' => 2027, 'month' => '03',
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
 $pendingIntent['type'] = 'TUTOR_PENDING';
 $pendingIntent['key'] = hash('sha256', json_encode([$notice['event_id'], 'TUTOR_PENDING', 't1'], JSON_THROW_ON_ERROR));
 check(count($p->previewActivationPendingIntent($pendingIntent, $pendingScope)['messages']) === 2, 'Pending tutor only');
 $duplicate = $scoped;
 $duplicate['students'][] = $scoped['students'][0];
 $ineligible = $scoped;
 $ineligible['students'][0]['pending_notice'] = false;
 foreach ([
     [array_replace($notice, ['key' => str_repeat('0', 64)]), $scoped],
     [array_replace($notice, ['course' => 'OTHER']), $scoped],
     [array_replace($notice, ['classroom_id' => 43]), $scoped],
     [$notice, array_replace($scoped, ['operation_id' => 'other'])],
     [$notice, $duplicate], [$notice, $ineligible],
 ] as [$badNotice, $badSnapshot]) {
     try {
         $p->previewActivationPendingIntent($badNotice, $badSnapshot);
         throw new RuntimeException('Invalid notice binding accepted');
     } catch (InvalidArgumentException $expected) {}
 }


 // Stable logical slot: changed address is a conflict on replay, not a new
 // notification. The shared repository must compare these exact descriptors.
 $descriptors = $p->describeOutboxCandidates($one);
 check(count($descriptors) === 2, 'Two existing-outbox descriptors');
 check($descriptors === $p->describeOutboxCandidates($one), 'Stable descriptor replay');
 check($descriptors[0]['correlation_id'] === 'CUR010|'.$notice['event_id'], 'Parent operation correlation');
 check($descriptors[0]['payload']['intent_key'] === $notice['key'], 'Parent intent retained');
 check($descriptors[0]['recipient_type'] === 'EMAIL', 'Existing outbox recipient type');
 $encoded = json_encode($descriptors, JSON_THROW_ON_ERROR);
 foreach (['student@example.invalid','archive@example.invalid','TEST1','<p>','[URL_PAGAMENT_CONFIRMADA]'] as $secret) {
     check(!str_contains($encoded, $secret), 'No raw personal data or HTML in descriptor');
 }
 check($one['messages'][0]['payment_link_scope']['audience'] === 'ARCHIVE', 'Separate archive scope');
 check($one['messages'][1]['payment_link_scope']['audience'] === 'STUDENT', 'Separate student scope');
 check(in_array('PAYMENT_ARCHIVE_POLICY_CONFIRMED', $one['messages'][0]['requires'], true), 'No archive capability without policy');
 check(!in_array('PAYMENT_ARCHIVE_POLICY_CONFIRMED', $one['messages'][1]['requires'], true), 'Archive policy not required for student');
 $changedContact = $scoped;
 $changedContact['students'][0]['email'] = 'changed@example.invalid';
 $changedDescriptors = $p->describeOutboxCandidates($p->previewActivationPendingIntent($notice, $changedContact));
 check($changedDescriptors[1]['idempotency_key'] === $descriptors[1]['idempotency_key'], 'Contact change cannot create new logical slot');
 check($changedDescriptors[1]['recipient_hash'] !== $descriptors[1]['recipient_hash'], 'Changed contact detected');
 check($changedDescriptors[1]['payload']['content_digest'] !== $descriptors[1]['payload']['content_digest'], 'Changed content detected');
 $unsafeArchive = $one;
 $unsafeArchive['messages'][0]['requires'] = array_values(array_diff($unsafeArchive['messages'][0]['requires'], ['PAYMENT_ARCHIVE_POLICY_CONFIRMED']));
 try {
     $p->describeOutboxCandidates($unsafeArchive);
     throw new RuntimeException('Unsafe archive scope accepted');
 } catch (InvalidArgumentException $expected) {}

$defaultBlock = (new Template())->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar();
check(str_contains($defaultBlock, '[CODI_CURS]-[MES]'), 'Legacy bank reference placeholders preserved');
check(str_contains($defaultBlock, 'Transferència o ingrés bancari'), 'Default template retains bank option');
$s['target_state'] = 'ANUL·LAT';
$cancel = $p->preview($s);
check(count($cancel['messages']) === 9, 'Cancellation envelopes');
check(in_array('CANCELLATION_STUDENTS_NOTIFIED', $cancel['messages'][0]['requires'], true), 'Tutor gate');
$student = array_values(array_filter($cancel['messages'], fn($m) => $m['recipient_role'] === 'STUDENT'));
check(str_contains($student[0]['html'], '25%'), 'Original paid template');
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
 $bulkRows = $p->describeOutboxCandidates($bulkPlan);
 check(count($bulkRows) === 9 && count($bulkRows[4]['payload']['student_ack_keys']) === 2, 'Bulk dependencies retained by descriptor');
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
