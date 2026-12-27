<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetDevOwnerConnection.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
foreach (['SIF_ENV=development','SIF_LEGACY_DB_DSN=mysql:host=localhost;dbname=web_dev','SIF_LEGACY_DB_USER=shared','SIF_LEGACY_DB_PASSWORD=fixture',
    'INTRA_LEGACY_MOODLE_DB_HOST=localhost','INTRA_LEGACY_MOODLE_DB_NAME=moodle_dev','INTRA_LEGACY_MOODLE_DB_USER=shared','INTRA_LEGACY_MOODLE_DB_PASSWORD=fixture','INTRA_MOODLE_CURRENT_DEV_DATABASE=moodle_dev',
    'INTRA_LEGACY_MOODLE_OLD_DB_HOST=localhost','INTRA_LEGACY_MOODLE_OLD_DB_NAME=moodle_old_dev','INTRA_LEGACY_MOODLE_OLD_DB_USER=shared','INTRA_LEGACY_MOODLE_OLD_DB_PASSWORD=fixture','INTRA_MOODLE_OLD_DEV_DATABASE=moodle_old_dev'] as $setting) putenv($setting);
foreach (['WEB'=>'web_dev','MOODLE'=>'moodle_dev','MOODLE_PREVIOUS'=>'moodle_old_dev'] as $name=>$schema) {
    $r=IntranetDevOwnerConnection::bundle($name);
    check($r['schema']===$schema&&$r['user']==='shared'&&$r['password']==='fixture','central bundle '.$name);
}
putenv('SIF_LEGACY_DB_DSN=mysql:host=localhost;dbname=gestio');
try { IntranetDevOwnerConnection::bundle('WEB');throw new LogicException('wrong schema accepted'); } catch (RuntimeException $e) {check($e->getCode()===503,'wrong schema denied');}
putenv('SIF_ENV=preproduction');
try { IntranetDevOwnerConnection::bundle('MOODLE');throw new LogicException('PRE accepted'); } catch (RuntimeException $e) {check($e->getCode()===503,'PRE denied');}
echo "UC006 central WEB and both Moodle DEV bundles PASS (offline)\n";
