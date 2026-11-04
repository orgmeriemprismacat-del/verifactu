<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/ConnexioWeb.php';
require_once dirname(__DIR__) . '/Uc002PaymentSearch.php';

/** SELECT-only WEB lookup. Connection limits and environment policy stay canonical. */
final class Uc002PaymentWebLookup
{
    public function __construct(private readonly ?Closure $connectionFactory = null) {}

    public function enrollments(string $document): array
    {
        $db = $this->connectionFactory === null ? new ConnexioWeb() : ($this->connectionFactory)();
        try {
            $db->connectarBD();
            $stmt = $db->prepare('SELECT ID FROM inscripcions WHERE DNI = ? ORDER BY ID DESC LIMIT 201');
            if ($stmt->bind_param('s', $document) !== true) throw new RuntimeException('No es pot vincular el DNI/NIF de la cerca', 502);
            if (!$stmt->execute()) throw new RuntimeException('Consulta WEB fallida', 502);
            if ($stmt->store_result() !== true) throw new RuntimeException('No es pot completar la consulta WEB', 502);
            if ($stmt->num_rows > 200) throw new InvalidArgumentException('Massa inscripcions; afina la cerca', 422);
            if ($stmt->bind_result($id) !== true) throw new RuntimeException('No es poden vincular els resultats WEB', 502);
            $ids = [];
            while (true) {
                $fetched = $stmt->fetch();
                if ($fetched === null) break; // mysqli: normal end of result
                if ($fetched !== true) throw new RuntimeException('Consulta WEB interrompuda', 502);
                $ids[] = Uc002PaymentSearch::positiveId($id);
            }
            if (count($ids) !== $stmt->num_rows) throw new RuntimeException('Consulta WEB incompleta', 502);
            return array_values(array_unique($ids));
        } finally { $db->desconectarBD(); }
    }

    public function gift(string $code): array
    {
        $db = $this->connectionFactory === null ? new ConnexioWeb() : ($this->connectionFactory)();
        try {
            $db->connectarBD();
            $stmt = $db->prepare('SELECT ID, FACT_REL FROM regal WHERE CODI = ? LIMIT 2');
            if ($stmt->bind_param('s', $code) !== true) throw new RuntimeException('No es pot vincular el codi regal', 502);
            if (!$stmt->execute()) throw new RuntimeException('Consulta regal fallida', 502);
            if ($stmt->store_result() !== true) throw new RuntimeException('No es pot completar la consulta regal', 502);
            if ($stmt->num_rows > 1) throw new RuntimeException('Codi regal ambigu', 409);
            if ($stmt->num_rows === 0) return ['id' => null, 'factura_relacionada' => null];
            if ($stmt->bind_result($id, $related) !== true) throw new RuntimeException('No es poden vincular els resultats del regal', 502);
            if (!$stmt->fetch()) throw new RuntimeException('Consulta regal incompleta', 502);
            return ['id' => Uc002PaymentSearch::positiveId($id), 'factura_relacionada' => in_array($related, [null, '', '0', 0], true) ? null : Uc002PaymentSearch::positiveId($related)];
        } finally { $db->desconectarBD(); }
    }
}
