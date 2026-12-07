<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Commercial PDF custody, never a fiscal document. Only the paid gift
 * application service may invoke this component with an authorized snapshot.
 * Caller must serialize getOrCreate per entitlement.
 */
final class GiftCardCustody
{
    private PrivateDocumentWriter $writer;

    public function __construct(string $documentRoot, string $publicRoot)
    {
        $this->writer = new PrivateDocumentWriter($documentRoot, 20971520, $publicRoot);
    }

    /**
     * @param callable(): string $render
     * @return array{storage_key:string,hash:string,size:int,reused:bool,bytes:string}
     */
    public function getOrCreate(string $uuid, string $snapshotHash, callable $render, bool $allowCreate = true): ?array
    {
        if (preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $snapshotHash) !== 1) {
            throw new \RuntimeException('Invalid gift custody identity');
        }

        $key = 'targetes-regal/' . $uuid . '.pdf';
        $metaKey = $key . '.json';
        $meta = $this->writer->readVerifiedIfExists($metaKey);
        $pdf = $this->writer->readVerifiedIfExists($key);

        if ($meta !== null) {
            $saved = json_decode($meta['contents'], true, 16, JSON_THROW_ON_ERROR);
            if ($pdf === null || !is_array($saved) || $saved !== $this->metadata($uuid, $snapshotHash, $pdf)) {
                throw new \RuntimeException('Gift card custody metadata mismatch');
            }
        }

        // A simulated worker and a post-claim recheck must not publish
        // new files or metadata. They may only use a complete existing card.
        if (!$allowCreate && ($pdf === null || $meta === null)) {
            return null;
        }

        $reused = $pdf !== null;
        if ($pdf === null) {
            $bytes = $render();
            if (!is_string($bytes)) {
                throw new \RuntimeException('Gift card renderer returned invalid data');
            }
            $this->assertPdf($bytes);
            $published = $this->writer->writeVerified($key, $bytes);
            $pdf = $this->writer->readVerifiedIfExists($key);
            if ($pdf === null || !hash_equals($published['hash'], $pdf['hash'])) {
                throw new \RuntimeException('Gift card publication could not be verified');
            }
            $reused = $published['reused'];
        }

        $this->assertPdf($pdf['contents']);
        // Recover an interrupted first publication using the very same bytes
        // at the immutable key. As with fiscal crash recovery, this assumes
        // trusted private custody before the metadata was committed.
        if ($meta === null) {
            $this->writer->writeVerified($metaKey, json_encode(
                $this->metadata($uuid, $snapshotHash, $pdf),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
            ));
        }

        return [
            'storage_key' => $key,
            'hash' => $pdf['hash'],
            'size' => $pdf['size'],
            'reused' => $reused,
            'bytes' => $pdf['contents'],
        ];
    }

    private function metadata(string $uuid, string $snapshotHash, array $pdf): array
    {
        return [
            'version' => 1,
            'uuid_entitlement' => $uuid,
            'snapshot_sha256' => $snapshotHash,
            'pdf_sha256' => $pdf['hash'],
            'size' => $pdf['size'],
        ];
    }

    private function assertPdf(string $bytes): void
    {
        if (!str_starts_with($bytes, '%PDF-')
            || !str_contains(substr($bytes, -1024), '%%EOF')) {
            throw new \RuntimeException('Gift card renderer did not produce a PDF');
        }
    }
}
