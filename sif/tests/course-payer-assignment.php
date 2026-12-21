<?php
declare(strict_types=1);
use Prisma\Sif\Service\CoursePayerAssignment as Assignment;
require dirname(__DIR__).'/src/Service/CoursePayerAssignment.php';
$db=new PDO('sqlite::memory:');
$db->exec('CREATE TABLE effects(k TEXT PRIMARY KEY)');
$command=['profile'=>['debt'=>true,'company'=>'Centre','entity'=>'7','nif'=>'TEST'],
    'id_insc'=>9,'order'=>27,'paid'=>3000,'pending'=>6000,'request'=>str_repeat('a',32)];
foreach ([[],['pending_cents'=>9000],['actor'=>'other'],['idpag'=>28],['entity_digest'=>'other'],
    ['pending_only'=>false],['fiscal_unchanged'=>false],['evidence_ref'=>''],['assigned'=>false]] as $override) {
    $db->beginTransaction();
    $writer=static function(PDO $db,array $scope) use ($override):array {
        $db->prepare('INSERT INTO effects VALUES (?)')->execute([$scope['request_key']]);
        return $override+$scope+['assigned'=>true,'pending_only'=>true,'fiscal_unchanged'=>true,
            'evidence_ref'=>'test-proof','assignment_ref'=>'test-id'];
    };
    try {
        $digest=Assignment::apply($db,$writer,$command,'actor','uuid');
        if ($override!==[]||strlen($digest)!==64) throw new RuntimeException('Incorrect ACK');
    } catch (DomainException $e) {if ($override===[]) throw $e;}
    finally {$db->rollBack();}
}
if ($db->query('SELECT COUNT(*) FROM effects')->fetchColumn()!==0) throw new RuntimeException('Lost rollback');
echo "Assignment receipts OK\n";
