<?php

namespace Prisma\Sif\Contract;

interface AeatTransport
{
    /**
     * Throw AeatNotSentException only when no remote request was attempted.
     * All other failures require reconciliation before any resend.
     *
     * @return array{status:string,response:array,request_xml?:string}
     */
    public function send(array $fiscalPayload): array;
}
