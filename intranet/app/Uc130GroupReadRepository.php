<?php
declare(strict_types=1);

/** Integration port, deliberately no legacy IDPAG-derived implementation.
 * Every operation must revalidate the authenticated principal and company scope
 * before resolving members. No DNI, bank data or email in list results.
 * Implementations must throw 503 when the reviewed commercial model is absent;
 * empty results must never disguise unavailable storage.
 */
interface Uc130GroupReadRepository
{
    /** @return array{groups:list<array{id:string,company_label:string,label:string,version:int}>,next_cursor:?string} */
    public function search(string $principal, string $query, ?string $cursor, int $limit): array;

    /** @return array{id:string,company_id:string,version:int,members:list<array<string,mixed>>,coverage_enrollment_ids:list<int>} */
    public function detail(string $principal, string $commercialGroupId): array;

    /** @return array{events:list<array<string,mixed>>,next_cursor:?string} */
    public function history(string $principal, string $commercialGroupId, ?string $cursor, int $limit): array;
}
