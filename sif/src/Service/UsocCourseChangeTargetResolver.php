<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class UsocCourseChangeTargetResolver
{
    public function resolve(array $input): array
    {
        $standard = $this->money(
            $input['target_standard_course_amount'] ?? null,
            'target_standard_course_amount'
        );
        $studentCourse = $this->money(
            $input['target_student_course_amount'] ?? null,
            'target_student_course_amount'
        );
        $managementFee = $this->money(
            $input['management_fee'] ?? '0.00',
            'management_fee'
        );

        if ($studentCourse <= 0) {
            throw SifException::validation(
                'USOC target student amount must be positive until free-course policy is implemented'
            );
        }

        if ($studentCourse >= $standard) {
            throw SifException::validation(
                'USOC target entity amount must remain positive for validated USOC financing'
            );
        }

        $entityCourse = $standard - $studentCourse;
        $studentTotal = $studentCourse + $managementFee;
        $entityTotal = $entityCourse;
        $combined = $studentTotal + $entityTotal;
        $expectedCombined = $standard + $managementFee;

        if ($combined !== $expectedCombined) {
            throw SifException::conflict(
                'USOC course change target amounts do not reconcile'
            );
        }

        return [
            'ok' => true,
            'target_standard_course_amount' => $this->format($standard),
            'target_student_course_amount' => $this->format($studentCourse),
            'target_entity_course_amount' => $this->format($entityCourse),
            'management_fee' => $this->format($managementFee),
            'target_student_total' => $this->format($studentTotal),
            'target_entity_total' => $this->format($entityTotal),
            'target_combined_total' => $this->format($combined),
            'entity_invoice_required' => $entityTotal > 0,
            'invariants' => [
                'entity_is_standard_minus_student' => true,
                'management_fee_belongs_to_student' => true,
                'combined_equals_standard_plus_fee' => true,
                'never_cross_payer_funds' => true,
            ],
        ];
    }

    private function money(mixed $value, string $field): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Missing USOC course change field: ' . $field);
        }

        try {
            $cents = DecimalAmount::cents(str_replace(',', '.', trim((string) $value)));
            if ($cents < 0) {
                throw new \InvalidArgumentException('Negative USOC target amount');
            }
            return $cents;
        } catch (\InvalidArgumentException) {
            throw SifException::validation(
                'Invalid USOC course change monetary field: ' . $field
            );
        }
    }

    private function format(int $cents): string
    {
        return DecimalAmount::format($cents);
    }
}
