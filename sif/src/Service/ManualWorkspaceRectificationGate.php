<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use PDO;
use Prisma\Sif\Exception\SifException;

/** Extra DEV cutover fence for the workspace only, never a relaxation of
 * canonical UC005/UC074 permissions, fiscal source or classification. */
final class ManualWorkspaceRectificationGate
{
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;
    public static function enabled(array $config):bool
    {return ((self::TERMINAL_RELEASED&&($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::writeEnabled('RECTIFICATION',$config))
            &&getenv('SIF_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED')==='1';}
    public static function assert(PDO $db,array $config,string $action):void
    {
        if(!((($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::active('RECTIFICATION'))
            ||$db->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('sif'))
            throw SifException::unavailable('Manual rectification workspace requires DEV');
        if(!in_array($action,['approved_rectification_context','preview','propose_recipient_correction','grouped_members','propose_grouped_correction','approve_proposal','proposal_status','confirm'],true))
            throw SifException::validation('Unsupported manual rectification action');
        if((in_array($action,['confirm','approve_proposal'],true)||(ManualLinkedRuntime::suffix()!==null&&in_array($action,['propose_recipient_correction','propose_grouped_correction'],true)))&&!self::enabled($config))
            throw SifException::unavailable('Manual rectification terminal disabled');
    }
}
