<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Fixed invoice-mail variants, selected by server routes, never caller email. */
final class Uc049InvoiceMailScope
{
    public const QA = 'DEV_QA_REDIRECT_ONLY';
    public const FISCAL = 'CONFIRMED_FISCAL_CONTACT';

    public static function definition(string $scope): array
    {
        return match ($scope) {
            self::QA => [
                'purpose' => self::QA, 'key_prefix' => 'UC049|DEV_QA|',
                'template_code' => 'UC049_DEV_INVOICE_QA', 'recipient_type' => 'FISCAL_CONTACT_QA',
                'api_suffix' => 'dev', 'send_confirmation' => 'SEND_DEV_TEST_ONLY',
                'cancel_confirmation' => 'CANCEL_UNSENT_DEV_QA',
            ],
            self::FISCAL => [
                'purpose' => self::FISCAL, 'key_prefix' => 'UC049|FISCAL_CONTACT|',
                'template_code' => 'UC049_FISCAL_INVOICE', 'recipient_type' => 'FISCAL_CONTACT',
                'api_suffix' => 'fiscal', 'send_confirmation' => 'SEND_CONFIRMED_FISCAL_CONTACT',
                'cancel_confirmation' => 'CANCEL_UNSENT_FISCAL_INVOICE',
            ],
            default => throw SifException::validation('UC049 unsupported mail scope'),
        };
    }

    /** A fiscal full reader (for example an auditor) is not a mail operator. */
    public static function assertOperator(array $actor): void
    {
        $role = $actor['invoice_issue_role'] ?? null;
        if (($actor['invoice_issue_scope_source'] ?? null) !== 'INTERNAL_ROLE'
            || ($actor['invoice_issue_scope']['issue'] ?? null) !== true
            || !is_string($role) || $role === '' || strlen($role) > 80
            || !is_array($actor['roles'] ?? null)
            || !in_array($role, $actor['roles'], true)) {
            throw SifException::forbidden('UC049 invoice mail mutation needs an authorized invoice operator');
        }
    }

    /** Preserve the existing UC058 environment controls; this never enables flags. */
    public static function assertEnvironment(string $scope, bool $forSend = false): void
    {
        self::definition($scope);
        $env = getenv('SIF_ENV');
        if (($scope === self::QA && $env !== 'development')
            || !in_array($env, ['development', 'test', 'preproduction', 'production'], true)) {
            throw SifException::unavailable('UC049 mail variant unavailable in this environment');
        }
        if (!$forSend) return;
        if ($env === 'test' || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
            || (in_array($env, ['preproduction', 'production'], true)
                && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1')) {
            throw SifException::unavailable('UC049 SMTP unavailable under existing UC058 controls');
        }
        if ($env === 'development') {
            $qa = getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
            if (!is_string($qa) || strlen($qa) > 254
                || !filter_var($qa, FILTER_VALIDATE_EMAIL)
                || preg_match('/[\x00-\x1F\x7F]/', $qa) === 1) {
                throw SifException::unavailable('UC049 DEV test destination is not privately configured');
            }
        }
    }
}
