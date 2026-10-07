<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Exception\SifException;

final class VerifactuFiscalXmlRenderer implements FiscalDocumentRendererInterface
{
    public function __construct(private ?XmlCodec $xml = null)
    {
        $this->xml ??= new XmlCodec();
    }

    public function render(array $snapshot, array $job): array
    {
        if (strtoupper(trim((string) ($job['DOCUMENT_TYPE'] ?? ''))) !== 'XML') {
            throw SifException::validation('VERI*FACTU XML renderer only accepts XML jobs');
        }

        $aeat = $snapshot['payload']['aeat'] ?? null;
        if (!is_array($aeat)) {
            throw SifException::validation('Immutable AEAT snapshot is required for XML document');
        }

        $contents = $this->xml->request($aeat);
        if ($contents === '' || stripos($contents, '<soap:Envelope') === false) {
            throw SifException::conflict('AEAT XML renderer returned invalid XML');
        }

        return [
            'contents' => $contents,
            'extension' => 'xml',
        ];
    }
}
