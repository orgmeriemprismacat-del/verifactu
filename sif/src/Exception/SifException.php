<?php

namespace Prisma\Sif\Exception;

final class SifException extends \RuntimeException
{
    private ?array $courseExcess = null;

    public static function courseExcess(int $idInsc, int $idpag, int $receipt, int $confirmed, int $contract): self
    {
        $error = self::conflict('Redsys course payment exceeds the real SIF contract balance');
        $error->courseExcess = ['id_insc'=>$idInsc, 'idpag'=>$idpag,
            'receipt_cents'=>$receipt, 'confirmed_cents'=>$confirmed, 'contract_cents'=>$contract,
            'excess_cents'=>$confirmed+$receipt-$contract];
        return $error;
    }

    public function courseExcessEvidence(): ?array
    {
        return $this->courseExcess;
    }

    public static function validation(string $message): self
    {
        return new self($message, 422);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    public static function unauthorized(string $message): self
    {
        return new self($message, 401);
    }

    public static function forbidden(string $message): self
    {
        return new self($message, 403);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }

    public static function unavailable(string $message): self
    {
        return new self($message, 503);
    }
}
