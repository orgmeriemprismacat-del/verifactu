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
