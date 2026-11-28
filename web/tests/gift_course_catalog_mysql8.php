<?php
declare(strict_types=1);

// Opt-in integration test. Creates and drops ONLY its own uniquely named
// scratch schema; never points the catalog at an existing application schema.
// Run with a dedicated test MySQL account that can CREATE/DROP DATABASE.
require_once __DIR__.'/../app/inc/GiftCourseCatalog.php';

if (PHP_SAPI !== 'cli' || getenv('GIFT_CATALOG_TEST_MYSQL_ENABLE') !== '1') {
    fwrite(STDERR, "NOT RUN: explicit GIFT_CATALOG_TEST_MYSQL_ENABLE=1 required\n");
    exit(77);
}
if (!extension_loaded('mysqli')) {
    fwrite(STDERR, "NOT RUN: mysqli required\n");
    exit(77);
}
$host = getenv('GIFT_CATALOG_TEST_MYSQL_HOST');
$user = getenv('GIFT_CATALOG_TEST_MYSQL_USER');
$password = getenv('GIFT_CATALOG_TEST_MYSQL_PASSWORD');
$port = getenv('GIFT_CATALOG_TEST_MYSQL_PORT') ?: '3306';
if ($host === false || $host === '' || $user === false || $user === '' || $password === false) {
    throw new RuntimeException('Dedicated MySQL test connection required');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$mysqli = new mysqli($host, $user, $password, '', (int) $port);
$mysqli->set_charset('utf8mb4');
if (!preg_match('/^8\./', $mysqli->server_info)) {
    throw new RuntimeException('MySQL 8 required');
}
$schema = 'gift_catalog_test_'.bin2hex(random_bytes(12));
$created = false;
function expectCatalog($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label.': '.json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}
final class CatalogFixtureDb
{
    private ?mysqli_stmt $stmt = null;
    public function __construct(private mysqli $db) {}
    public function prepare(string $sql): mysqli_stmt
    {
        if ($this->stmt !== null) {
            throw new LogicException('previous statement still open');
        }
        return $this->stmt = $this->db->prepare($sql);
    }
    public function closeStmt(): void
    {
        $this->stmt?->close();
        $this->stmt = null;
    }
}
try {
    $mysqli->query("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
    $created = true;
    $mysqli->select_db($schema);
    $mysqli->query("SET SESSION sql_mode='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    foreach ([
        "CREATE TABLE params (TIPUS VARCHAR(50), VALOR VARCHAR(100), DATAI DATETIME, DATAF DATETIME NULL)",
        "CREATE TABLE curs (CURS VARCHAR(15), HORES INT, NOM_CURS VARCHAR(100), ID_PREU INT,
            DATAI DATE, DATAF DATE, `ANY` INT, MES CHAR(2), ESTAT CHAR(1), PUBLIC INT,
            ID_AULA INT, CURS_ESCOLAR VARCHAR(9), GTAF VARCHAR(15), CDD INT)",
        "CREATE TABLE informacio (CODI_CURS VARCHAR(15), ESTAT INT)",
        "CREATE TABLE aula (ID_AULA INT, ID_CUHO INT, AULA CHAR(1))",
        "CREATE TABLE rel_cuho (ID_CUHO INT, ID_HONO INT, ACTIU INT)",
        "CREATE TABLE honoraris (ID INT, DNI_TUTOR VARCHAR(20), PERFIL VARCHAR(20), ORDRE_TUTOR INT NULL)",
        "INSERT INTO aula VALUES (1,17,'A'), (2,18,'B')",
        "INSERT INTO rel_cuho VALUES (17,1,1),(17,2,1),(18,3,1)",
        "INSERT INTO honoraris VALUES (1,'GENERIC','tutor',1),(2,'GENERIC','tutor',2),(3,'TUTOR','tutor',NULL)",
        "INSERT INTO params VALUES
          ('dies-inscriu-cursos','30|8',CURRENT_TIMESTAMP-INTERVAL 3 DAY,NULL),
          ('dies-inscriu-cursos','130|90',CURRENT_TIMESTAMP-INTERVAL 3 DAY,NULL),
          ('dies-inscriu-cursos','40|8',CURRENT_TIMESTAMP-INTERVAL 3 DAY,NULL),
          ('dies-inscriu-cursos','AAAA|2',CURRENT_TIMESTAMP-INTERVAL 2 DAY,NULL),
          ('dies-inscriu-cursos','AAAA|20',CURRENT_TIMESTAMP+INTERVAL 1 DAY,NULL),
          ('dies-inscriu-cursos','BBBB|1',CURRENT_TIMESTAMP-INTERVAL 3 DAY,NULL),
          ('dies-inscriu-cursos','BBBB|8',CURRENT_TIMESTAMP-INTERVAL 2 DAY,NULL),
          ('dies-inscriu-cursos','DDDD|8',CURRENT_TIMESTAMP-INTERVAL 3 DAY,NULL),
          ('dies-inscriu-cursos','DDDD|bad',CURRENT_TIMESTAMP-INTERVAL 2 DAY,NULL),
          ('limit-editions','1',CURRENT_TIMESTAMP-INTERVAL 3 DAY,NULL),
          ('limit-editions','2',CURRENT_TIMESTAMP-INTERVAL 1 DAY,NULL)",
        "INSERT INTO informacio VALUES
          ('AAAA',1),('BBBB',1),('CCCC',1),('DDDD',1),('EEEE',1),('FFFF',0),
          ('GGGG',1),('HHHH',1),('IIII',1),('JJJJ',1),('KKKK',1),('LLLL',1)",
        "INSERT INTO curs VALUES
          ('AAAA',30,'A',1,CURRENT_DATE-INTERVAL 3 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('BBBB',30,'B',2,CURRENT_DATE-INTERVAL 3 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('BBBB',30,'B',2,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 31 DAY,2027,'02','T',1,1,'2026/2027','G',0),
          ('BBBB',30,'B',2,CURRENT_DATE+INTERVAL 2 DAY,CURRENT_DATE+INTERVAL 32 DAY,2027,'03','1',1,1,'2026/2027','G',0),
          ('BBBB',30,'B',2,CURRENT_DATE+INTERVAL 3 DAY,CURRENT_DATE+INTERVAL 33 DAY,2027,'04','1',1,1,'2026/2027','G',0),
          ('CCCC',30,'C',3,CURRENT_DATE-INTERVAL 8 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('DDDD',30,'D',4,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('EEEE',40,'E',5,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('FFFF',30,'F',6,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('GGGG',30,'G',7,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',0,1,'2026/2027','G',0),
          ('HHHH',30,'H',8,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','0',1,1,'2026/2027','G',0),
          ('IIII',30,'I',9,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,2,'2026/2027','G',0),
          ('JJJJ',30,'J',10,CURRENT_DATE-INTERVAL 9 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('KKKK',60,'K',11,CURRENT_DATE+INTERVAL 1 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0),
          ('LLLL',30,'L',12,CURRENT_DATE-INTERVAL 2 DAY,CURRENT_DATE+INTERVAL 30 DAY,2027,'01','1',1,1,'2026/2027','G',0)"
    ] as $sql) {
        $mysqli->query($sql);
    }

    $db = new CatalogFixtureDb($mysqli);
    expectCatalog([30,40], GiftCourseCatalog::hours($db), 'categories');
    expectCatalog(['BBBB','LLLL'], GiftCourseCatalog::courses($db,30), 'open courses, exact rules and filters');
    expectCatalog([30,'B',2], GiftCourseCatalog::first($db,'30',true), 'category price edition');
    expectCatalog([30,'B',2], GiftCourseCatalog::first($db,'BBBB',false), 'specific price edition');
    expectCatalog([30,'2026/2027','G',2,0], GiftCourseCatalog::presentation($db,'BBBB'), 'card metadata');
    expectCatalog(2, GiftCourseCatalog::editionLimit($db), 'latest edition limit');
    $editions = GiftCourseCatalog::editions($db,'BBBB',2);
    expectCatalog(['01','03'], array_column($editions,3), 'closed edition excluded before LIMIT, no tutor duplicates');
    expectCatalog(true, GiftCourseCatalog::hasEdition($db,'BBBB','2027','03'), 'eligible specific edition');
    expectCatalog(false, GiftCourseCatalog::hasEdition($db,'BBBB','2027','02'), 'closed specific edition');
    expectCatalog(null, GiftCourseCatalog::first($db,'AAAA',false), 'specific override wins');
    expectCatalog([30,'A'], GiftCourseCatalog::identity($db,'AAAA'), 'history remains readable');
    expectCatalog([], GiftCourseCatalog::editions($db,'DDDD',2), 'malformed latest specific rule fails closed');
    expectCatalog([], GiftCourseCatalog::courses($db,60), 'no hours rule');
    echo "GiftCourseCatalog MySQL 8 fixture OK\n";
} finally {
    if ($created) {
        $mysqli->query("DROP DATABASE `$schema`");
    }
    $mysqli->close();
}
