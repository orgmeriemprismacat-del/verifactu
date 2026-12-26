<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
require_once __DIR__ . '/NoviceSecretaryRuntimeGate.php';
require_once __DIR__ . '/UC019SecretaryAccess.php';
require_once __DIR__ . '/UC116SecretaryAccess.php';
require_once __DIR__ . '/UC020bSecretaryEvidenceGate.php';

/**
 * One current INTRA availability snapshot for both pages and queue responses.
 * The caller must first recheck the session and canonical apartats READ/WRITE.
 * This describes local gates only: it grants no case right, proves no remote
 * service/DB/SMTP health and never substitutes an action's live authorization.
 */
final class DiscountValidationAvailability
{
    public static function fromEnvironment(bool $canWrite): array
    {
        // Load the private file before reading any flag, including UC111's
        // pure gate. Existing process values keep the loader's precedence.
        IntranetRuntimeEnvironment::load();
        $environment = (string) (getenv('SIF_ENV') ?: '');
        $noviceRead = NoviceSecretaryRuntimeGate::fromEnvironment();
        $usocEnabled = self::enabled([UC019SecretaryAccess::class, 'assertEnabled']);
        $lookupEnabled = self::enabled([UC116SecretaryAccess::class, 'assertEnabled']);
        $reviewEnabled = self::enabled([UC020bSecretaryEvidenceGate::class, 'assertEnabled']);
        $documentaryRead = $lookupEnabled && $reviewEnabled;
        $projectionEnabled = $environment==='development'
            ? getenv('SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED')==='1'
            : TransitionalBusinessRuntime::enabled('DISCOUNT_PROJECTION');
        $documentaryWrite = $canWrite && $documentaryRead && $projectionEnabled;

        $noviceReason = $noviceRead ? null : match (true) {
            !in_array($environment, ['development', 'test', 'preproduction', 'production'], true)
                => 'ENVIRONMENT_UNAVAILABLE',
            getenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED') !== '1' => 'NOVICE_DECISION_DISABLED',
            getenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED') !== '1' => 'NOVICE_CUTOVER_PENDING',
            $environment === 'production'
                && getenv('SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED') !== '1' => 'NOVICE_PRODUCTION_DISABLED',
            default => 'RUNTIME_UNAVAILABLE',
        };
        $documentaryReadReason = $documentaryRead ? null : match (true) {
            !in_array($environment, ['development', 'preproduction', 'production'], true) => 'ENVIRONMENT_UNAVAILABLE',
            !$lookupEnabled => 'DOCUMENTARY_LOOKUP_DISABLED',
            !$reviewEnabled => 'DOCUMENTARY_REVIEW_DISABLED',
            default => 'RUNTIME_UNAVAILABLE',
        };
        $usocReason = $usocEnabled ? null
            : (!in_array($environment, ['development', 'preproduction', 'production'], true) ? 'ENVIRONMENT_UNAVAILABLE' : 'USOC_DISABLED');

        return [
            'can_write' => $canWrite,
            'novice_read' => $noviceRead,
            'documentary_read' => $documentaryRead,
            'documentary_write' => $documentaryWrite,
            'can_decide_novice' => $canWrite && $noviceRead,
            'can_decide_usoc' => $canWrite && $usocEnabled,
            'can_decide_documentary' => $documentaryWrite,
            'decision_unavailable_reasons' => [
                'NOVICE' => $canWrite ? $noviceReason : 'READ_ONLY',
                'USOC' => $canWrite ? $usocReason : 'READ_ONLY',
                'DOCUMENTARY' => !$canWrite ? 'READ_ONLY'
                    : ($documentaryReadReason ?? ($projectionEnabled ? null : 'DOCUMENTARY_PROJECTION_DISABLED')),
            ],
            'novice_read_unavailable_reason' => $noviceReason,
            'documentary_read_unavailable_reason' => $documentaryReadReason,
        ];
    }

    /** Adapter for the existing queue presenter; never accept browser input. */
    public static function queueCapabilities(array $availability): array
    {
        return [
            'NOVICE' => ($availability['can_decide_novice'] ?? false) === true,
            'USOC' => ($availability['can_decide_usoc'] ?? false) === true,
            'DOCUMENTARY' => ($availability['can_decide_documentary'] ?? false) === true,
            'CAN_WRITE' => ($availability['can_write'] ?? false) === true,
            'REASONS' => $availability['decision_unavailable_reasons'] ?? [],
        ];
    }

    private static function enabled(callable $gate): bool
    {
        try {
            $gate();
            return true;
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 503) throw $error;
            return false;
        }
    }
}
