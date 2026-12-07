<?php
namespace Prisma\Sif\Tests\Support;

/** Explicit separate localhost synthetic WEB; no production credentials or schema. */
final class UsocCheckoutWebFixture
{
    public static function create(\PDO $sifDb): \PDO
    {
        $dsn = (string) getenv('SIF_LEGACY_DB_DSN');
        TestDatabase::assertSafeTestConfig(['env'=>(string)getenv('SIF_ENV'), 'db'=>['dsn'=>$dsn]]);
        $db = new \PDO($dsn, (string)getenv('SIF_LEGACY_DB_USER'), (string)getenv('SIF_LEGACY_DB_PASSWORD'),
            [\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);
        $name = (string)$db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $name)
            || $name === $sifDb->query('SELECT DATABASE()')->fetchColumn()) {
            throw new \RuntimeException('Dedicated, separate localhost WEB test database required');
        }
        foreach (['usoc_enrollment_quote_revocation','usoc_enrollment_contract_quote','inscripcions','curs','preu'] as $table) {
            $db->exec('DROP TABLE IF EXISTS ' . $table);
        }
        $db->exec("CREATE TABLE inscripcions(ID BIGINT PRIMARY KEY,IDPAG BIGINT,DATA_INSC DATETIME,`ANY` INT,MES VARCHAR(16),CURS VARCHAR(64),
            NOM VARCHAR(80),COGNOMS VARCHAR(80),DNI VARCHAR(30),CORREU VARCHAR(180),ADRECA VARCHAR(180),
            Codi_Postal VARCHAR(12),Poblacio VARCHAR(80),FACTURA_RELACIONADA BIGINT,A_PAGAR DECIMAL(12,2),
            PAGAMENT DECIMAL(12,2),TIPUS_DESC INT,VALID_DESC INT,FRACCIO INT,FRACCIONAT INT,
            `INSC CURS` VARCHAR(2),TIPUS_INSC VARCHAR(2),USOC_PAYMENT_MODEL VARCHAR(30),ENTITAT VARCHAR(30))");
        $db->exec("INSERT INTO inscripcions VALUES(880,980,NOW(),2026,'06','COM','Alumna','USOC','12345678Z',
            'alumna@example.test','Carrer Alumna 10','08002','Barcelona',1880,10,0,4,1,0,0,'0',NULL,'ENTITY_FINANCING','USOC')");
        $db->exec('CREATE TABLE curs(`ANY` INT,MES VARCHAR(16),CURS VARCHAR(64),NOM_CURS VARCHAR(180),DATAI DATE,DATAF DATE,HORES INT,ID_PREU INT)');
        $db->exec("INSERT INTO curs VALUES(2026,'06','COM','Comunicacio assertiva','2026-06-10','2026-06-20',12,7)");
        $db->exec('CREATE TABLE usoc_enrollment_contract_quote(ID INT,ID_INSC BIGINT,IDPAG BIGINT,ID_PREU INT,COURSE_YEAR INT,
            COURSE_MONTH VARCHAR(16),COURSE_CODE VARCHAR(64),CONTRACT_REF VARCHAR(100),APPROVAL_REF VARCHAR(180),
            APPROVED_BY VARCHAR(100),APPROVED_AT DATETIME,VALID_UNTIL DATETIME NULL,BASE_AMOUNT DECIMAL(12,2),
            DISCOUNT_AMOUNT DECIMAL(12,2),CONTRACT_AMOUNT DECIMAL(12,2),STUDENT_AMOUNT DECIMAL(12,2),ENTITY_AMOUNT DECIMAL(12,2))');
        $db->exec('CREATE TABLE usoc_enrollment_quote_revocation(QUOTE_ID INT)');
        $db->exec("INSERT INTO usoc_enrollment_contract_quote VALUES(1,880,980,7,2026,'06','COM',
            'synthetic-contract','descomptes:7|synthetic-approved','operator','2020-01-01',NULL,120,20,100,10,90)");
        $db->exec('ALTER TABLE inscripcions ADD OBSERVACIONS TEXT NULL, ADD `DATA PAG` DATETIME NULL');
        $db->exec('CREATE TABLE preu(ID INT PRIMARY KEY,IMPORT DECIMAL(12,2),DATAI DATETIME,DATAF DATETIME) ENGINE=InnoDB');
        $db->exec("INSERT INTO preu VALUES(7,120,'2020-01-01',NULL)");
        return $db;
    }
}
