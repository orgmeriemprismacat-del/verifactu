<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

/**
 * Constructs ONE validated AEAT SOAP envelope for 1..20 already-frozen records.
 * Each member is first validated with the existing, production XmlCodec.
 * Legacy XmlCodec::request() is unchanged.
 */
final class BatchXmlCodec
{
    /**
     * @param array<int, array{fiscal_order:int, aeat:array}> $items
     */
    public function request(array $items): string
    {
        (new BatchTwentyPolicy())->assertEnvelope($items);
        $codec = new XmlCodec();
        $payload = null;
        $root = null;
        foreach ($items as $index => $item) {
            // Independently checks the immutable record hash and its exact XSD.
            $soap = $codec->request($item['aeat']);
            $single = $codec->parse($soap);
            $xp = new \DOMXPath($single);
            $xp->registerNamespace('soap', XmlCodec::SOAP);
            $xp->registerNamespace('sum', XmlCodec::BASE . 'SuministroLR.xsd');
            $origins = $xp->query(
                '/soap:Envelope/soap:Body/sum:RegFactuSistemaFacturacion'
            );
            $lines = $xp->query(
                '/soap:Envelope/soap:Body/sum:RegFactuSistemaFacturacion/sum:RegistroFactura'
            );
            if ($origins === false || $origins->length !== 1
                || $lines === false || $lines->length !== 1) {
                throw new \RuntimeException('AEAT single-envelope builder returned an invalid record.');
            }
            if ($index === 0) {
                $payload = new \DOMDocument('1.0', 'UTF-8');
                $root = $payload->importNode($origins->item(0), true);
                $payload->appendChild($root);
                continue;
            }
            $root->appendChild($payload->importNode($lines->item(0), true));
        }
        if (!$payload instanceof \DOMDocument || !$root instanceof \DOMElement) {
            throw new \LogicException('AEAT batch root was not constructed.');
        }

        // RegFactuSistemaFacturacion.xsd permits RegistroFactura maxOccurs=1000.
        // Our own policy intentionally caps it at 20 and verifies every line.
        $codec->validate($payload, 'SuministroLR.xsd');

        $soap = new \DOMDocument('1.0', 'UTF-8');
        $envelope = $soap->createElementNS(XmlCodec::SOAP, 'soap:Envelope');
        $soap->appendChild($envelope);
        $body = $soap->createElementNS(XmlCodec::SOAP, 'soap:Body');
        $envelope->appendChild($body);
        $body->appendChild($soap->importNode($root, true));
        $xml = $soap->saveXML();
        if (!is_string($xml) || $xml === '') {
            throw new \RuntimeException('AEAT batch XML could not be serialized.');
        }
        return $xml;
    }
}
