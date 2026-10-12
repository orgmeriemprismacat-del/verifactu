<?php

namespace Prisma\Sif\Contract;

interface DocumentStorageWriterInterface
{
    /**
     * @return array{storage_key:string,hash:string,size:int,reused:bool}
     */
    public function writeVerified(string $storageKey, string $contents): array;

    /**
     * Recover the exact bytes of a previously published immutable document.
     * Null means no document was published under this key. Never re-render
     * when a present file fails integrity or custody validation.
     *
     * @return array{contents:string,storage_key:string,hash:string,size:int,reused:bool}|null
     */
    public function readVerifiedIfExists(string $storageKey): ?array;
}
