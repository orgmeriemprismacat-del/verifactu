<?php
declare(strict_types=1);

namespace Prisma\Sif\Contract;

interface FiscalCorrectionCaseSourceInterface
{
    /** Build a proposal exclusively from validated server source boundaries. */
    public function build(array $actor, array $request, string $caseUuid): array;
    /** Re-read the source and reject drift before an execution is requested. */
    public function verify(array $actor, array $case): void;
}
