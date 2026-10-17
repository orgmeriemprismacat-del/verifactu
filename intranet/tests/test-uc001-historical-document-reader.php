<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001HistoricalDocumentReader.php';
$uuid = '11111111-1111-4111-8111-111111111111';
$invoice = ['uuid_factura' => $uuid, 'num_visible' => 'A2024/000123',
    'is_historical' => true, 'estat_factura' => 'HISTORICAL',
    'estat_aeat' => 'NO_VERIFACTU', 'source_channel' => 'MIGRACIO'];
$pdf = "%PDF-1.4\nsynthetic fixture only\n%%EOF\n";
$initial = [
    'matches' => ['_http_status' => 200, 'ok' => true, 'results' => [$invoice], 'count' => 1, 'has_more' => false],
    'view' => ['_http_status' => 200, 'ok' => true, 'invoice' => $invoice,
        'documents' => [['ID' => '17', 'UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF', 'ESTAT' => 'ARCHIVED']]],
    'download' => ['status' => 200, 'headers' => ['x-sif-document-id' => '17',
        'x-sif-document-type' => 'PDF', 'x-sif-invoice-uuid' => $uuid,
        'content-type' => 'application/pdf', 'content-length' => (string) strlen($pdf)], 'bytes' => $pdf],
];
$passed = 0;
$failures = [];
$case = static function (string $name, callable $test) use (&$passed, &$failures, $initial): void {
    $state = $initial;
    $calls = ['search' => 0, 'view' => 0, 'download' => 0];
    $reader = new Uc001HistoricalDocumentReader(
        static function (array $criteria, int $limit) use (&$calls, &$state): array {
            ++$calls['search'];
            if ($criteria !== ['num_visible' => 'A2024/000123'] || $limit !== 2) {
                throw new LogicException('Expected exact number search; no legacy relation or document-ID inference');
            }
            return $state['matches'];
        },
        static function (string $id) use (&$calls, &$state): array {
            ++$calls['view'];
            if ($id !== $state['matches']['results'][0]['uuid_factura']) throw new LogicException('Unexpected UUID');
            return $state['view'];
        },
        static function (int $id) use (&$calls, &$state): array {
            ++$calls['download'];
            if ($id !== 17) throw new LogicException('Unexpected document ID');
            return $state['download'];
        }
    );
    try {
        $test($reader, $state, $calls);
        ++$passed;
        echo "PASS $name\n";
    } catch (Throwable $error) {
        $failures[] = $name . ': ' . $error->getMessage();
    }
};
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected result');
};
$throws = static function (int $code, callable $call): void {
    try { $call(); } catch (RuntimeException | InvalidArgumentException $error) {
        if ($error->getCode() === $code) return;
        throw new RuntimeException('Expected ' . $code . ', got ' . $error->getCode());
    }
    throw new RuntimeException('Expected rejection ' . $code);
};
$case('normalize number, resolve invoice, retain actual document ID', static function ($r, &$s, &$c) use ($same): void {
    $result = $r->find(' a2024/000123 ');
    $same([['id' => 17, 'type' => 'PDF']], $result['documents']);
    $same(['search' => 1, 'view' => 1, 'download' => 0], $c);
});
$case('download exact bytes through document service', static function ($r, &$s, &$c) use ($same, $pdf): void {
    $result = $r->download('A2024/000123', 17);
    $same($pdf, $result['bytes']);
    $same('factura-historica-17.pdf', $result['filename']);
    $same(['search' => 1, 'view' => 1, 'download' => 1], $c);
});
$case('missing PDF leaves history readable, no regeneration or download', static function ($r, &$s, &$c) use ($same, $throws): void {
    $s['view']['documents'] = [];
    $same([], $r->find('A2024/000123')['documents']);
    $throws(404, fn () => $r->download('A2024/000123', 17));
    $same(0, $c['download']);
});
foreach (['CREATED', 'READY', 'ARCHIVED'] as $status) {
    $case('available document state ' . $status, static function ($r, &$s) use ($status, $same): void {
        $s['view']['documents'][0]['ESTAT'] = $status;
        $same(1, count($r->find('A2024/000123')['documents']));
    });
}
foreach (['PENDING', 'ERROR', 'DELETED'] as $status) {
    $case('unavailable document state ' . $status, static function ($r, &$s, &$c) use ($status, $same, $throws): void {
        $s['view']['documents'][0]['ESTAT'] = $status;
        $throws(404, fn () => $r->download('A2024/000123', 17));
        $same(0, $c['download']);
    });
}
$case('XML is not offered as PDF', static function ($r, &$s) use ($same): void {
    $s['view']['documents'][0]['TIPUS'] = 'XML';
    $same([], $r->find('A2024/000123')['documents']);
});
foreach ([null, [], true, '', "A\n2024/000123", str_repeat('x', 41)] as $i => $number) {
    $case('invalid invoice input ' . $i, static function ($r, &$s, &$c) use ($number, $throws, $same): void {
        $throws(422, fn () => $r->find($number));
        $same(0, $c['search']);
    });
}
$case('missing result is not an invented invoice', static function ($r, &$s) use ($throws): void {
    $s['matches']['results'] = []; $s['matches']['count'] = 0;
    $throws(404, fn () => $r->find('A2024/000123'));
});
$case('duplicate invoice number requires review', static function ($r, &$s) use ($throws): void {
    $s['matches']['results'][] = $s['matches']['results'][0]; $s['matches']['count'] = 2;
    $throws(409, fn () => $r->find('A2024/000123'));
});
foreach (['count', 'has_more', 'ok', '_http_status', 'results'] as $key) {
    $case('incomplete query ' . $key, static function ($r, &$s, &$c) use ($key, $throws, $same): void {
        unset($s['matches'][$key]);
        $throws(502, fn () => $r->find('A2024/000123'));
        $same(0, $c['view']);
    });
}
$case('partial search requires review, not first match', static function ($r, &$s) use ($throws): void {
    $s['matches']['has_more'] = true;
    $throws(409, fn () => $r->find('A2024/000123'));
});
$case('false ok cannot masquerade as empty search', static function ($r, &$s) use ($throws): void {
    $s['matches']['ok'] = false;
    $throws(502, fn () => $r->find('A2024/000123'));
});
foreach (['is_historical' => false, 'estat_factura' => 'ISSUED', 'estat_aeat' => 'PENDING', 'source_channel' => 'WEB'] as $key => $value) {
    foreach (['matches', 'view'] as $stage) {
        $case('historical evidence ' . $stage . '/' . $key, static function ($r, &$s, &$c) use ($key, $value, $stage, $throws, $same): void {
            if ($stage === 'matches') $s['matches']['results'][0][$key] = $value;
            else $s['view']['invoice'][$key] = $value;
            $throws(409, fn () => $r->download('A2024/000123', 17));
            $same(0, $c['download']);
        });
    }
}
foreach (['uuid_factura' => '22222222-2222-4222-8222-222222222222', 'num_visible' => 'A2023/000123'] as $key => $value) {
    $case('view identity mismatch ' . $key, static function ($r, &$s, &$c) use ($key, $value, $same, $throws): void {
        $s['view']['invoice'][$key] = $value;
        $throws(502, fn () => $r->download('A2024/000123', 17));
        $same(0, $c['download']);
    });
}
foreach (['UUID_FACTURA' => '22222222-2222-4222-8222-222222222222', 'ID' => '017', 'TIPUS' => []] as $key => $value) {
    $case('invalid document metadata ' . $key, static function ($r, &$s, &$c) use ($key, $value, $same, $throws): void {
        $s['view']['documents'][0][$key] = $value;
        $throws(502, fn () => $r->download('A2024/000123', 17));
        $same(0, $c['download']);
    });
}
$case('duplicate document IDs rejected', static function ($r, &$s) use ($throws): void {
    $s['view']['documents'][] = $s['view']['documents'][0];
    $throws(502, fn () => $r->find('A2024/000123'));
});
foreach ([null, [], 0, -1, '017', 2147483648] as $i => $id) {
    $case('invalid browser document ID ' . $i, static function ($r, &$s, &$c) use ($id, $throws, $same): void {
        $throws(422, fn () => $r->download('A2024/000123', $id));
        $same(0, $c['search']);
    });
}
$case('foreign browser document ID never reaches downloader', static function ($r, &$s, &$c) use ($throws, $same): void {
    $throws(404, fn () => $r->download('A2024/000123', 99));
    $same(0, $c['download']);
});
foreach (['x-sif-document-id' => '99', 'x-sif-invoice-uuid' => '22222222-2222-4222-8222-222222222222',
    'x-sif-document-type' => 'XML', 'content-type' => 'text/html', 'content-length' => '999'] as $key => $value) {
    $case('download identity/type mismatch ' . $key, static function ($r, &$s) use ($key, $value, $throws): void {
        $s['download']['headers'][$key] = $value;
        $throws(502, fn () => $r->download('A2024/000123', 17));
    });
}
foreach (['', '<html>error</html>', '%PDF', str_repeat('x', 20971521)] as $i => $bytes) {
    $case('invalid download bytes ' . $i, static function ($r, &$s) use ($bytes, $throws): void {
        $s['download']['bytes'] = $bytes;
        $throws(502, fn () => $r->download('A2024/000123', 17));
    });
}
foreach ([403, 404, 409, 503] as $code) {
    $case('central access/integrity/outage status ' . $code, static function ($r, &$s) use ($code, $throws): void {
        $s['download'] = ['status' => $code];
        $throws($code, fn () => $r->download('A2024/000123', 17));
    });
}
$case('re-resolve on click after metadata is removed', static function ($r, &$s, &$c) use ($same, $throws): void {
    $r->find('A2024/000123');
    $s['view']['documents'] = [];
    $throws(404, fn () => $r->download('A2024/000123', 17));
    $same(2, $c['view']); $same(0, $c['download']);
});
foreach ($failures as $failure) fwrite(STDERR, "FAIL $failure\n");
echo 'Historical document reader: ' . $passed . ' PASS / ' . count($failures) . " FAIL; no DB or external services\n";
exit($failures === [] ? 0 : 1);
