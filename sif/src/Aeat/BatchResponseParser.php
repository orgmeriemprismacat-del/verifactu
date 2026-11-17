<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

/**
 * Matches every AEAT RespuestaLinea to exactly one requested frozen operation.
 * An ambiguous, missing, foreign or duplicated line blocks the ENTIRE package.
 * The caller must never infer individual acceptance from EstadoEnvio alone.
 */
final class BatchResponseParser
{
    /**
     * @param array<int, array{fiscal_order:int, aeat:array}> $items
     * @return array{estado_envio:string,flow_wait_seconds:int,csv:string,lines:array<int,array{fiscal_order:int,status:string,response:array}>}
     */
    public function parse(string $xml, array $items): array
    {
        $contract = (new BatchTwentyPolicy())->assertEnvelope($items);
        $codec = new XmlCodec();
        $doc = $codec->parse($xml);
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('soap', XmlCodec::SOAP);
        $xp->registerNamespace('r', XmlCodec::BASE . 'RespuestaSuministro.xsd');
        $xp->registerNamespace('sf', XmlCodec::BASE . 'SuministroInformacion.xsd');
        if ($xp->query('/soap:Envelope/soap:Body/soap:Fault')->length !== 0) {
            throw new \RuntimeException('AEAT batch returned a SOAP fault.');
        }
        $roots = $xp->query('/soap:Envelope/soap:Body/r:RespuestaRegFactuSistemaFacturacion');
        if ($roots === false || $roots->length !== 1
            || $xp->query('/soap:Envelope/soap:Body/*')->length !== 1) {
            throw new \RuntimeException('AEAT batch has an unexpected response envelope.');
        }
        $root = $roots->item(0);
        $body = new \DOMDocument('1.0', 'UTF-8');
        $body->appendChild($body->importNode($root, true));
        $codec->validate($body, 'RespuestaSuministro.xsd');
        if ($xp->evaluate('string(r:Cabecera/sf:ObligadoEmision/sf:NIF)', $root)
            !== $contract['issuer']) {
            throw new \RuntimeException('AEAT batch issuer differs from request.');
        }
        $waitText = $xp->evaluate('string(r:TiempoEsperaEnvio)', $root);
        if (!is_string($waitText)
            || preg_match('/^[0-9]{1,6}$/D', $waitText) !== 1
            || (int) $waitText > 999999) {
            throw new \RuntimeException('AEAT batch flow-control response invalid.');
        }
        $estado = $xp->evaluate('string(r:EstadoEnvio)', $root);
        if (!in_array($estado, ['Correcto', 'ParcialmenteCorrecto', 'Incorrecto'], true)) {
            throw new \RuntimeException('AEAT batch global state invalid.');
        }
        $csv = (string) $xp->evaluate('string(r:CSV)', $root);
        $responseLines = $xp->query('r:RespuestaLinea', $root);
        if ($responseLines === false || $responseLines->length !== $contract['count']) {
            throw new \RuntimeException('AEAT batch has missing or additional response lines.');
        }

        $expected = [];
        foreach ($items as $index => $item) {
            $key = $contract['keys'][$index];
            $expected[$key] = ['index' => $index, 'item' => $item];
        }
        $matched = [];
        $responseHash = hash('sha256', $xml);
        foreach ($responseLines as $line) {
            $operation = (string) $xp->evaluate('string(r:Operacion/sf:TipoOperacion)', $line);
            $type = match ($operation) {
                'Alta' => 'RegistroAlta',
                'Anulacion' => 'RegistroAnulacion',
                default => throw new \RuntimeException('Unknown AEAT batch operation.'),
            };
            $identity = [];
            foreach (['IDEmisorFactura', 'NumSerieFactura', 'FechaExpedicionFactura'] as $field) {
                $identity[$field] = (string) $xp->evaluate('string(r:IDFactura/sf:' . $field . ')', $line);
            }
            $key = BatchTwentyPolicy::identityKey($type, $identity);
            if (!isset($expected[$key]) || isset($matched[$key])) {
                throw new \RuntimeException('AEAT batch line is foreign or duplicated.');
            }
            $item = $expected[$key]['item'];
            $snapshot = $item['aeat'];
            // AEAT may reorder lines, but never reassign a line to another invoice.
            foreach (['Subsanacion', 'RechazoPrevio', 'SinRegistroPrevio'] as $flag) {
                $returned = (string) $xp->evaluate('string(r:Operacion/sf:' . $flag . ')', $line);
                $expectedFlag = $snapshot['record'][$flag] ?? 'N';
                if (($returned === '' ? 'N' : $returned) !== $expectedFlag) {
                    throw new \RuntimeException('AEAT batch line operation flags differ.');
                }
            }
            $state = (string) $xp->evaluate('string(r:EstadoRegistro)', $line);
            $status = match ($state) {
                'Correcto' => 'ACCEPTED',
                'AceptadoConErrores' => 'ACCEPTED_WITH_ERRORS',
                'Incorrecto' => 'REJECTED',
                default => throw new \RuntimeException('Unknown AEAT batch line status.'),
            };
            $duplicate = $xp->query('r:RegistroDuplicado', $line)->length !== 0;
            $matched[$key] = [
                'fiscal_order' => $item['fiscal_order'],
                'status' => $status,
                'response' => [
                    'estado_envio' => $estado,
                    'estado_registro' => $state,
                    'csv' => $csv,
                    'flow_wait_seconds' => (int) $waitText,
                    'error_code' => (string) $xp->evaluate('string(r:CodigoErrorRegistro)', $line),
                    'error_message' => (string) $xp->evaluate('string(r:DescripcionErrorRegistro)', $line),
                    'duplicate' => $duplicate,
                    'requires_review' => $duplicate || $status !== 'ACCEPTED',
                    'response_sha256' => $responseHash,
                ],
            ];
        }
        if (count($matched) !== $contract['count']) {
            throw new \RuntimeException('AEAT batch response is incomplete.');
        }
        $ordered = [];
        foreach ($contract['keys'] as $key) {
            $ordered[] = $matched[$key];
        }
        return [
            'estado_envio' => $estado,
            'flow_wait_seconds' => (int) $waitText,
            'csv' => $csv,
            'lines' => $ordered,
        ];
    }
}
