<?php
declare(strict_types=1);
/** Disposable loopback MySQL only. Never load hosting credentials. */
function notificationTestDatabase(bool $initialize = false): mysqli
{
    if (getenv('PRISMA_NOTIFICATION_TEST_ALLOW_DATABASE') !== '1'
        || getenv('PRISMA_NOTIFICATION_TEST_MYSQL_PORT') !== '13369') {
        throw new RuntimeException('Explicit disposable loopback MySQL opt-in required');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli('127.0.0.1','root','',null,13369);
    if ($initialize) {
        $exists=$db->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='intra_dev'")->num_rows>0;
        if (!$exists) $db->query('CREATE DATABASE intra_dev CHARACTER SET utf8mb4');
        $db->select_db('intra_dev');
        $tables=$db->query('SHOW TABLES')->fetch_all();
        if ($tables===[]) {
            $db->query("CREATE TABLE notification_test_sentinel (LABEL VARCHAR(80) NOT NULL)");
            $db->query("INSERT INTO notification_test_sentinel VALUES ('PRISMA_NOTIFICATION_SYNTHETIC_ONLY')");
            $db->query("CREATE TABLE usuaris (ID INT PRIMARY KEY, USUARI VARCHAR(100), ROLS VARCHAR(100), PASSWORD TEXT, MENU_EXT INT DEFAULT 0) ENGINE=InnoDB");
            $db->query("CREATE TABLE rols (ID INT PRIMARY KEY, ROL VARCHAR(40)) ENGINE=InnoDB");
            $db->query("CREATE TABLE apartats (ID INT PRIMARY KEY, URL VARCHAR(200), ROLS_VISUALITZAR VARCHAR(100), ROLS_EDITAR VARCHAR(100)) ENGINE=InnoDB");
            $sql=file_get_contents(dirname(__DIR__,2).'/database/migrations/2026_10_11_000003_add_notificacions_and_recipients_dev.sql');
            $db->multi_query($sql); do { if($r=$db->store_result())$r->free(); }while($db->more_results()&&$db->next_result());
            $db->query("INSERT INTO rols VALUES (1,'TEST_READER'),(2,'OTHER'),(3,'TEST_EDITOR'),(10,'HISTORICAL')");
            $key='synthetic-key-not-a-hosting-secret';$iv=str_repeat('i',16);
            $cipher=openssl_encrypt('synthetic-password','AES-128-CBC',$key,OPENSSL_RAW_DATA,$iv);
            $credential=base64_encode($iv.hash_hmac('sha256',$cipher,$key,true).$cipher);
            $stmt=$db->prepare('INSERT INTO usuaris (ID,USUARI,ROLS,PASSWORD) VALUES (?,?,?,?)');
            foreach([[1,'reader','1'],[2,'other','2'],[3,'second','1|3'],[4,'excluded','10']]as[$id,$username,$roles]){
                $stmt->bind_param('isss',$id,$username,$roles,$credential);$stmt->execute();
            }$stmt->close();
            $db->query("INSERT INTO apartats VALUES (1,'/notificacions/','1','3')");
            $db->query('CREATE DATABASE web_dev CHARACTER SET utf8mb4');
            $db->query('CREATE TABLE web_dev.params (TIPUS VARCHAR(50), VALOR TEXT, DATAI DATETIME, DATAF DATETIME NULL)');
            $stmt=$db->prepare("INSERT INTO web_dev.params VALUES ('keyEncriptar',?,'2020-01-01',NULL)");$stmt->bind_param('s',$key);$stmt->execute();$stmt->close();
        }
    } else $db->select_db('intra_dev');
    $label=$db->query('SELECT LABEL FROM notification_test_sentinel')->fetch_row()[0]??'';
    if ($label!=='PRISMA_NOTIFICATION_SYNTHETIC_ONLY') throw new RuntimeException('Synthetic sentinel missing');
    $db->set_charset('utf8mb4');return $db;
}
