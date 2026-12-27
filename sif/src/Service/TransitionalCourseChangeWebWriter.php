<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;

require_once dirname(__DIR__,2).'/config/TransitionalDedicatedWebWriter.php';

/** UC071-only academic/checkpoint writer. The shared monetary projection
 * still opens its own independently qualified connection and lease. */
final class TransitionalCourseChangeWebWriter
{
    public static function open(array $config):PDO
    {
        if (getenv('SIF_ENV')!=='development'
            ||getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')!=='1'
            ||!\TransitionalDedicatedWebWriter::requested())
            throw new \RuntimeException('UC071 dedicated WEB writer unavailable');
        $writer=['dsn'=>getenv('SIF_UC071_WEB_WRITE_DSN'),'user'=>getenv('SIF_UC071_WEB_WRITE_USER'),
            'password'=>getenv('SIF_UC071_WEB_WRITE_PASSWORD')];
        foreach ($writer as $value) if (!is_string($value)||trim($value)==='')
            throw new \RuntimeException('UC071 dedicated WEB writer unavailable');
        ConnectionFactory::assertDedicatedWebWriter($config,$writer);
        \TransitionalDedicatedWebWriter::assertIndependent($writer['user'],$writer['password'],'COURSE_CHANGE_SIF');
        $db=ConnectionFactory::make(['db'=>$writer]);
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->inTransaction()
            ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            ||$db->query("SELECT DATABASE()='web_dev' AND @@autocommit=1")->fetchColumn()!=1)
            throw new \RuntimeException('UC071 dedicated WEB writer unavailable');
        \TransitionalDedicatedWebWriter::assertPdo($db,'COURSE_CHANGE_SIF');
        return $db;
    }
}
