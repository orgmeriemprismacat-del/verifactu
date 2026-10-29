<?php
declare(strict_types=1);

final class AdminRoutingFixture
{
    public static array $calls = [];
    public static array $connections = [];
    public static array $mail = [];
    public static ?string $failOperation = null;
    public static bool $failAdminConnect = false;
    public static array $observations = [
        71 => ['ID' => 71, 'DNI' => 'SYNTHETIC', 'observacio' => 'GESTIO observation',
            'data' => '2026-10-20', 'qui' => 'synthetic actor', 'VISIBLE' => 1],
    ];
}

final class AdminRoutingStatement
{
    private array $parameters = [];
    private array $outputs = [];
    private array $rows = [];
    private int $position = 0;
    public function __construct(private string $operation, private string $role) {}
    public function bind_param(string $types, mixed &...$values): bool
    {
        $this->parameters = &$values;
        return true;
    }
    public function execute(): bool
    {
        AdminRoutingFixture::$calls[] = [$this->role, $this->operation, array_values($this->parameters)];
        if (AdminRoutingFixture::$failOperation === $this->operation) throw new RuntimeException('synthetic statement failure');
        $this->rows = match ($this->operation) {
            'buscarObsGeneral' => array_map(static fn (array $r): array => [$r['ID'], $r['observacio'], $r['data'], $r['qui']],
                array_values(array_filter(AdminRoutingFixture::$observations,
                    fn (array $r): bool => $r['DNI'] === $this->parameters[0] && $r['VISIBLE'] === 1))),
            'obtLastDateTrobada' => [['2026-10-20 10:00:00']],
            'obtTrobadesAnyActual' => [[51, 'Synthetic meeting', '2026-10-20 10:00:00', 0]],
            'obtTrobadesAnysAnt' => [[41, 'Old synthetic meeting', 1]],
            'obtInfoTrob' => [['Synthetic meeting', '2026-10-20 10:00:00', 'https://example.invalid/meeting']],
            'obtInscTrob' => [['recipient@example.invalid']],
            default => [],
        };
        if ($this->operation === 'insertObsGeneral') {
            AdminRoutingFixture::$observations[72] = ['ID' => 72, 'DNI' => $this->parameters[0],
                'observacio' => $this->parameters[1], 'data' => '2026-10-29',
                'qui' => $this->parameters[2], 'VISIBLE' => 1];
        }
        if ($this->operation === 'updHideObsGeneral') {
            AdminRoutingFixture::$observations[(int) $this->parameters[0]]['VISIBLE'] = 0;
        }
        return true;
    }
    public function store_result(): bool { return true; }
    public function num_rows(): int { return count($this->rows); }
    public function bind_result(mixed &...$values): bool { $this->outputs = &$values; return true; }
    public function fetch(): bool
    {
        if (!isset($this->rows[$this->position])) return false;
        foreach ($this->rows[$this->position++] as $i => $value) $this->outputs[$i] = $value;
        return true;
    }
    public function close(): void {}
}

abstract class AdminRoutingConnectionDouble
{
    public bool $connected = false;
    protected string $role;
    private ?AdminRoutingStatement $statement = null;
    public function __construct() { AdminRoutingFixture::$connections[] = $this; }
    public function connectarBD(): void
    {
        if ($this->role === 'GESTIO' && AdminRoutingFixture::$failAdminConnect) {
            throw new RuntimeException('synthetic administrative configuration absent', 503);
        }
        $this->connected = true;
    }
    protected function make(string $operation): AdminRoutingStatement
    {
        if (!$this->connected) throw new LogicException('statement without connection');
        return $this->statement = new AdminRoutingStatement($operation, $this->role);
    }
    public function closeStmt(): void { $this->statement?->close(); $this->statement = null; }
    public function desconectarBD(): void { $this->closeStmt(); $this->connected = false; }
    public function lastInsertId(): int { return 72; }
}
final class AdministrativeGestioConnection extends AdminRoutingConnectionDouble
{
    protected string $role = 'GESTIO';
    public function prepareOperation(string $operation): AdminRoutingStatement
    {
        if (!in_array($operation, ['buscarObsGeneral', 'insertObsGeneral', 'updHideObsGeneral', 'obtInscTrob', 'updMailTrob'], true)) {
            throw new LogicException('operation outside administrative boundary');
        }
        return $this->make($operation);
    }
}
final class LegacyConnexioWeb extends AdminRoutingConnectionDouble
{
    protected string $role = 'WEB';
    public function prepare(string $sql): AdminRoutingStatement
    {
        if (preg_match('/aobservacions|mailing_trobades|factures/i', $sql)) {
            throw new LogicException('administrative/fiscal statement reached WEB');
        }
        if (str_contains($sql, 'SELECT DATA_INICI')) return $this->make('obtLastDateTrobada');
        if (str_contains($sql, 'URL FROM trobades')) return $this->make('obtInfoTrob');
        if (str_contains($sql, 'DATA_INICI LIKE')) return $this->make('obtTrobadesAnyActual');
        if (str_contains($sql, "DATA_INICI <")) return $this->make('obtTrobadesAnysAnt');
        throw new LogicException('unknown WEB fixture statement');
    }
}
final class IntranetProva {}
final class AdminRoutingText
{
    public function __construct(private string $value) {}
    public function get(): string { return $this->value; }
}
final class AdminRoutingActor
{
    public function getNom(): AdminRoutingText { return new AdminRoutingText('Synthetic'); }
    public function getCognom(): AdminRoutingText { return new AdminRoutingText('Actor'); }
    public function getDepart(): AdminRoutingText { return new AdminRoutingText('Synthetic department'); }
}
final class Date
{
    public function __construct(private string $value) {}
    public function getDataFomatDDMMYYYY_HHMMSS(): string { return $this->value; }
    public function getDiaSetmana(): string { return 'Dimarts'; }
    public function getDataLlarga(): string { return '20 d’octubre'; }
}
final class Text
{
    public function __construct(private string $value) {}
    public function setMin(): void { $this->value = strtolower($this->value); }
    public function get(): string { return $this->value; }
}
/** No SMTP/network implementation exists in this fixture. */
final class Mail
{
    private string $recipient = '';
    public function __construct(mixed ...$args) {}
    public function setHeaders(mixed ...$args): void {}
    public function setSubject(string $value): void {}
    public function setTo(string $value): void { $this->recipient = $value; }
    public function setMissatge(string $value): void {}
    public function sendMessage(): void { AdminRoutingFixture::$mail[] = $this->recipient; }
}
