"""Target inventory and SELECT diagnostics share the prepared artifact binding."""
import json
from pathlib import Path
import tempfile
import unittest

import build_table_migration_plan as planner
import prepare_four_db_migration as pipeline


class TargetCoverageArtifacts(unittest.TestCase):
    def fixture(self):
        catalogs={schema:{'tables':{'example':planner.create_definition(
            'CREATE TABLE example (`ID` INT NOT NULL, PRIMARY KEY (`ID`))')[1]}}
            for schema in sorted(pipeline.POSTFLIGHT_TARGETS)}
        return {'target_table_coverage':planner.target_table_inventory(catalogs,[],[])}

    def test_all_four_schemas_are_bound_without_claiming_population(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);bound=pipeline.GeneratedOutputBinding(root)
            coverage=pipeline.capture_target_coverage(bound,self.fixture(),root)
            self.assertEqual(len(bound.files),5)
            for schema in pipeline.POSTFLIGHT_TARGETS:
                sql=(root/'target_coverage'/(schema+'_exact_counts_readonly.sql')).read_text()
                self.assertIn('COUNT(*) AS row_count',sql)
                self.assertIn('FROM `'+schema+'`.`example`',sql)
            emitted=json.loads((root/'target_coverage/target_table_coverage.json').read_text())
            self.assertEqual(emitted,coverage)
            self.assertFalse(emitted['all_data_migrated'])
            self.assertEqual(emitted['counts']['owner_data_review_required'],4)
            bound.verify()

    def test_missing_inventory_and_forged_completion_are_rejected_before_output(self):
        plans=[{},self.fixture(),self.fixture(),self.fixture()]
        for plan,key in zip(plans[1:],('all_data_migrated','row_counts_collected','application_allowed')):
            plan['target_table_coverage'][key]=True
        for plan in plans:
            with self.subTest(plan=plan),tempfile.TemporaryDirectory() as tmp:
                root=Path(tmp);bound=pipeline.GeneratedOutputBinding(root)
                with self.assertRaisesRegex(pipeline.commercial.Stop,'TARGET_TABLE_COVERAGE_CONTRACT_REQUIRED'):
                    pipeline.capture_target_coverage(bound,plan,root)
                self.assertFalse((root/'target_coverage').exists())

    def test_unsafe_target_is_not_emitted_as_sql(self):
        plan=self.fixture();plan['target_table_coverage']['rows'][0]['target']='web_dev.bad`name'
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);bound=pipeline.GeneratedOutputBinding(root)
            with self.assertRaises(planner.Stop):pipeline.capture_target_coverage(bound,plan,root)
            self.assertFalse((root/'target_coverage').exists())

    def test_changed_count_query_invalidates_the_existing_package_binding(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);bound=pipeline.GeneratedOutputBinding(root)
            pipeline.capture_target_coverage(bound,self.fixture(),root)
            path=root/'target_coverage/web_dev_exact_counts_readonly.sql'
            path.write_text('SELECT 0;\n')
            with self.assertRaises(pipeline.commercial.Stop):bound.verify()

    def test_changed_inventory_invalidates_the_existing_package_binding(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);bound=pipeline.GeneratedOutputBinding(root)
            pipeline.capture_target_coverage(bound,self.fixture(),root)
            path=root/'target_coverage/target_table_coverage.json'
            data=json.loads(path.read_text());data['all_data_migrated']=True
            path.write_text(json.dumps(data))
            with self.assertRaises(pipeline.commercial.Stop):bound.verify()


if __name__=='__main__':unittest.main()
