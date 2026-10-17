<?php
// Economic services/repositories are doubles; phase executor and audit stack are real.
namespace Prisma\Sif\Repository {
    final class CourseChangeRepository {
        public function findByUuid(\PDO $db, ...$args): ?array {
            $row = $GLOBALS['course_case']['event'];
            if ($row !== null) {
                foreach ($db->business as $value) { if (str_starts_with($value, 'state:')) { $row['STATUS'] = substr($value, 6); } }
            }
            return $row;
        }
        public function lockEnrollment(...$args): void {}
        public function activeForEnrollment(...$args): ?array { return null; }
        public function latestForEnrollment(...$args): ?array { return null; }
        public function createOrReuse(\PDO $db, array $command): array {
            $db->business[] = 'created';
            return ['row' => $GLOBALS['course_case']['event'], 'idempotency_reused' => false];
        }
        public function appendEconomicMovement(\PDO $db, ...$args): void { $db->business[] = 'planned'; }
        public function phases(...$args): array { return []; }
        public function movements(\PDO $db, ...$args): array {
            return array_map(static function ($row) use ($db) {
                if (in_array('movement:' . $row['UUID_MOVEMENT'], $db->business, true)) { $row['STATUS'] = 'COMMITTED'; }
                return $row;
            }, $GLOBALS['course_case']['movements']);
        }
        public function markEconomicMovementCommitted(\PDO $db, $uuid, ...$args): void { $db->business[] = 'movement:' . $uuid; }
        public function hasPendingEconomicMovements(...$args): bool { return false; }
        public function appendPhase(\PDO $db, ...$args): void { $db->business[] = 'phase'; }
        public function transition(\PDO $db, $uuid, $from, $to, ...$args): void { $db->business[] = 'transition'; $db->business[] = 'state:' . $to; }
        public function fiscalEffect(...$args): array { return ['UUID_FACTURA_REEMESA' => '44444444-4444-4444-8444-444444444444',
            'CLASSIFICATION_EVENT_UUID' => '88888888-8888-4888-8888-888888888888',
            'UUID_FACTURA_RECTIFICATIVA' => '99999999-9999-4999-8999-999999999999']; }
    }
    final class EnrollmentFundMovementRepository {
        public function insertOrReuseInternalTransfer(\PDO $db, ...$args): array {
            $db->business[] = 'transfer'; return ['uuid_movement' => 'transfer-1'];
        }
        public function availableAmountForInscription(...$args): string { return $GLOBALS['course_case']['remaining']; }
    }
    final class OperationalEventRepository {
        public function append(\PDO $db, ...$args): string { $db->business[] = 'operation'; return 'operation-1'; }
    }
    final class NotificationOutboxRepository {
        public function enqueue(\PDO $db, ...$args): array {
            $db->business[] = 'outbox';
            if ($GLOBALS['course_case']['outbox_failure'] ?? false) { throw new \RuntimeException('outbox unavailable'); }
            return ['uuid_job' => 'outbox-1'];
        }
    }
}
namespace Prisma\Sif\Service {
    final class CourseChangePreviewService { public function preview(...$args): array { return $GLOBALS['course_case']['preview']; } }
    final class CourseChangeEconomicPlanner { public function plan(...$args): array { return ['action' => 'NONE', 'movements' => []]; } }
    final class CourseChangeFundReconciliationService {
        public function reconcile(...$args): array { return ['available_funds' => $GLOBALS['course_case']['available']]; }
    }
    final class CourseChangeTargetInvoiceBindingService {
        public function bind(...$args): array { return ['bound' => true]; }
    }
    final class ManualRefundService {
        public function registerByUuid(\PDO $db, ...$args): array {
            $db->business[] = 'refund';
            return $GLOBALS['course_case']['missing_payment'] ? [] : ['uuid_payment' => '55555555-5555-4555-8555-555555555555'];
        }
    }
    final class CreditBalanceService {
        public function createCreditInTransaction(\PDO $db, ...$args): array {
            $db->business[] = 'credit'; return ['uuid_credit' => '66666666-6666-4666-8666-666666666666'];
        }
        public function applyCreditByUuidInTransaction(\PDO $db, ...$args): array {
            $db->business[] = 'apply-credit'; return ['uuid_payment' => '77777777-7777-4777-8777-777777777777'];
        }
    }
}
