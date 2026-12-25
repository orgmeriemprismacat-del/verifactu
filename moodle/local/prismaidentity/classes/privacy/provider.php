<?php
namespace local_prismaidentity\privacy;

defined('MOODLE_INTERNAL') || die();

/** Operational journal: no email, name or document, but a user ID is personal data. */
class provider implements \core_privacy\local\metadata\provider {
    public static function get_metadata(\core_privacy\local\metadata\collection $collection): \core_privacy\local\metadata\collection {
        $collection->add_database_table('local_prismaidentity_work', [
            'userid'=>'privacy:metadata:userid', 'operationid'=>'privacy:metadata:operationid',
            'requesthash'=>'privacy:metadata:requesthash', 'state'=>'privacy:metadata:state',
            'timecreated'=>'privacy:metadata:timecreated', 'timemodified'=>'privacy:metadata:timemodified'
        ], 'privacy:metadata:journal');
        return $collection;
    }
}
