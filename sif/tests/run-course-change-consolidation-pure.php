<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Service\CourseChangeCommandService;
$passes = 0;
foreach (['UsocCourseChangeTargetResolverTest', 'UsocCourseChangeFundPlanServiceTest', 'UsocCourseChangeIdempotencyTest'] as $name) {
    require __DIR__ . '/Integration/' . $name . '.php';
    $class = 'Prisma\\Sif\\Tests\\Integration\\' . $name;
    $test = new $class();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) continue;
        $test->$method();
        echo "PASS: {$name}::{$method}\n";
        ++$passes;
    }
}
final class CourseChangeStatusPureStatement extends PDOStatement {
    public function __construct(private array|false $row) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return $this->row; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
}
final class CourseChangeStatusPurePdo extends PDO {
    public array $queries = [];
    public function __construct(private array|false $row) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (!str_starts_with($query, 'SELECT')) throw new RuntimeException('Status attempted a write');
        $this->queries[] = $query;
        return new CourseChangeStatusPureStatement($this->row);
    }
}
$method = new ReflectionMethod(CourseChangeCommandService::class, 'statusResult');
foreach (['COMPLETED' => null, 'FISCAL_PENDING' => 'FISCAL', 'ECONOMIC_PENDING' => 'ECONOMIC', 'ACADEMIC_PENDING' => 'ACADEMIC', 'COMMUNICATION_PENDING' => 'COMMUNICATIONS', 'REVIEW_REQUIRED' => 'REVIEW'] as $state => $phase) {
    $db = new CourseChangeStatusPurePdo([
        'STATUS' => $state, 'ECONOMIC_ACTION' => 'NONE', 'FISCAL_ACTION' => 'NONE',
        'SOURCE_ENROLLMENT_ID' => 10, 'TARGET_ENROLLMENT_ID' => 20,
        'SOURCE_COURSE' => 'SOURCE-PERSISTED', 'TARGET_COURSE' => 'TARGET-PERSISTED',
        'PREVIEW_FINGERPRINT' => str_repeat('a', 64), 'PARENT_UUID_EVENT' => null,
        'CORRELATION_ID' => 'original-correlation',
    ]);
    $service = (new ReflectionClass(CourseChangeCommandService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty($service, 'db'))->setValue($service, $db);
    (new ReflectionProperty($service, 'events'))->setValue($service, new CourseChangeRepository(new UuidGenerator()));
    $result = $method->invoke($service, 'original-event', true);
    if ($result['status'] !== $state || $result['next_phase'] !== $phase
        || $result['source_course'] !== 'SOURCE-PERSISTED' || $result['target_course'] !== 'TARGET-PERSISTED'
        || $result['preview_fingerprint'] !== str_repeat('a', 64)
        || $result['source_enrollment_id'] !== 10 || $result['target_enrollment_id'] !== 20
        || $result['idempotency_reused'] !== true || count($db->queries) !== 3) {
        throw new RuntimeException('Status result lost persisted identity or reached effects');
    }
    ++$passes;
    echo "PASS: persisted status identity {$state}, three SELECTs only\n";
}
$db = new CourseChangeStatusPurePdo(false);
(new ReflectionProperty($service, 'db'))->setValue($service, $db);
try {
    $method->invoke($service, 'missing-event', false);
    throw new RuntimeException('Missing event accepted');
} catch (SifException $exception) {
    if ($exception->getCode() !== 404 || count($db->queries) !== 1) throw $exception;
    ++$passes;
}
echo "Course change consolidation: {$passes} PASS / 0 FAIL; pure plans and PDO fixtures, no effects\n";
