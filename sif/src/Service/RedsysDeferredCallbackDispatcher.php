<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Select the exact signed Redsys source before constructing its handler.
 *
 * The canonical RedsysCallbackDispatcher retains responsibility for
 * validating the intent snapshot and invoking the unchanged handler. The
 * factories are registered without loading unrelated PHP handler classes.
 * In particular, a broken GRUP class must not stop a CURS worker at setup.
 *
 * Never fallback from an unknown/disabled source to another source. Handler
 * construction failures for the selected source propagate to the existing
 * RedsysCallbackWorker RETRY/INCIDENT and audit boundaries.
 */
final class RedsysDeferredCallbackDispatcher implements RedsysJobProcessor
{
    /** @var array<string, \Closure> */
    private array $factories = [];

    /** @var array<string, RedsysCallbackDispatcher> */
    private array $resolved = [];

    /** @param array<string, \Closure> $factories */
    public function __construct(array $factories)
    {
        if ($factories === []) {
            throw new \InvalidArgumentException('Redsys handler factories required');
        }

        foreach ($factories as $sourceType => $factory) {
            if (!is_string($sourceType)
                || preg_match('/^[A-Z][A-Z0-9_]{0,49}$/D', $sourceType) !== 1
                || !($factory instanceof \Closure)
            ) {
                throw new \InvalidArgumentException('Invalid Redsys handler factory');
            }
            $this->factories[$sourceType] = $factory;
        }
    }

    public function process(\PDO $sifDb, array $job): array
    {
        $sourceType = strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? '')));
        if (!isset($this->factories[$sourceType])) {
            throw SifException::validation('Unsupported Redsys source type');
        }

        if (!isset($this->resolved[$sourceType])) {
            $handler = ($this->factories[$sourceType])();
            if (!$handler instanceof RedsysIntentHandler
                || $handler->sourceType() !== $sourceType
            ) {
                throw new \LogicException('Invalid Redsys intent handler factory result');
            }

            // Preserve the existing validation and fiscal dispatch contract.
            $this->resolved[$sourceType] = new RedsysCallbackDispatcher([$handler]);
        }

        return $this->resolved[$sourceType]->process($sifDb, $job);
    }
}
