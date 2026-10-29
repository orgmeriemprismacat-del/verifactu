"""Pure schema/field-map tests. No original rows or database connections."""
from pathlib import Path
import copy
import json
import tempfile
import unittest
import zipfile

import build_table_migration_plan as plan


def table(sql,state='PHYSICAL'):
    return plan.create_definition(sql,state)[1]


def fixtures():
    source={'gestio':{'tables':{'one':table('CREATE TABLE one (`ID` INT NOT NULL, `A` VARCHAR(20) NULL, PRIMARY KEY (`ID`))')}}}
    target={'web_dev':{'tables':{'one':table('CREATE TABLE one (`ID` INT NOT NULL, `A` VARCHAR(20) NULL, `FUTURE` INT NULL, PRIMARY KEY (`ID`))')}}}
    component={'source_rules':[{'source':'gestio.one','classification':'COPY','targets':['web_dev.one'],
        'decision_evidence':[{'path':'decision.md','anchor_or_quote':'explicit reviewed source rule'}],
        'field_rules':[{'source_fields':['ID','A'],'target':'web_dev.one','target_fields':['ID','A'],
                        'rule':'COPY_EXACT','status':'IMPLEMENTED'}]}]}
    return source,target,component


class PlanCompiler(unittest.TestCase):
    def setUp(self):
        self.folder=tempfile.TemporaryDirectory();self.addCleanup(self.folder.cleanup)
        self.root=Path(self.folder.name);(self.root/'decision.md').write_text('reviewed\n')
    def compile(self,source,target,component):
        return plan.compile_plan(source,target,[('test.json',component)],repo=self.root)
    def test_grouped_identity_copy_is_paired_and_extra_nullable_is_preserved(self):
        source,target,component=fixtures();result=self.compile(source,target,component)
        self.assertEqual(result['blocker_codes'],[])
        row=result['table_rules'][0]
        self.assertEqual(row['column_dispositions']['ID']['actions'][0]['target_fields'],['ID'])
        self.assertEqual(row['column_dispositions']['A']['actions'][0]['target_fields'],['A'])
        self.assertIn('KEEP_NULL',row['target_extra_columns']['web_dev.one'][0]['policy'])
        self.assertEqual(result['counts']['source_columns_classified'],2)
        self.assertFalse(result['application_allowed'])
    def test_missing_table_classification_is_no_go(self):
        source,target,component=fixtures();component['source_rules']=[]
        self.assertIn('SOURCE_TABLE_NOT_CLASSIFIED:gestio.one',self.compile(source,target,component)['blocker_codes'])
    def test_duplicate_table_classification_is_no_go(self):
        source,target,component=fixtures();component['source_rules']*=2
        self.assertIn('DUPLICATED_SOURCE_TABLE_CLASSIFICATION:gestio.one',self.compile(source,target,component)['blocker_codes'])
    def test_unmapped_original_field_is_no_go(self):
        source,target,component=fixtures();component['source_rules'][0]['field_rules'][0]['source_fields']=['ID'];component['source_rules'][0]['field_rules'][0]['target_fields']=['ID']
        self.assertIn('UNMAPPED_SOURCE_COLUMN:gestio.one.A',self.compile(source,target,component)['blocker_codes'])
    def test_nonphysical_source_and_target_columns_are_no_go(self):
        source,target,component=fixtures();rule=component['source_rules'][0]['field_rules'][0]
        rule['source_fields'].append('INVENTED_SOURCE');rule['target_fields'].append('INVENTED_TARGET')
        blockers=self.compile(source,target,component)['blocker_codes']
        self.assertIn('UNKNOWN_SOURCE_FIELD:gestio.one.INVENTED_SOURCE',blockers)
        self.assertIn('UNKNOWN_TARGET_FIELD:web_dev.one.INVENTED_TARGET',blockers)
    def test_column_case_aliases_are_explicit_but_table_case_is_not_assumed(self):
        source,target,component=fixtures();rule=component['source_rules'][0]['field_rules'][0]
        rule['source_fields']=['id','a'];rule['target_fields']=['id','a']
        result=self.compile(source,target,component)
        self.assertEqual(result['blocker_codes'],[]);self.assertEqual(len(result['column_aliases']),4)
        rule['target']='web_dev.ONE'
        self.assertIn('UNKNOWN_TARGET_TABLE:web_dev.ONE',self.compile(source,target,component)['blocker_codes'])
    def test_derivation_keeps_group_dependency_without_cartesian_mapping(self):
        source,target,component=fixtures();target['web_dev']['tables']['links']=table('CREATE TABLE links (`USER_ID` INT, `ROLE_ID` INT, `PERMISSION` VARCHAR(30))')
        rule={'source_fields':['ID','A'],'target':'web_dev.links','target_fields':['USER_ID','ROLE_ID','PERMISSION'],'rule':'SPLIT_KNOWN_TOKENS','status':'REVIEW'}
        component['source_rules'][0]['field_rules'].append(rule);component['source_rules'][0]['targets'].append('web_dev.links');component['source_rules'][0]['classification']='COPY_AND_DERIVE'
        result=self.compile(source,target,component);self.assertEqual(result['blocker_codes'],[])
        action=result['table_rules'][0]['column_dispositions']['A']['actions'][1]
        self.assertEqual(action['mapping_kind'],'DERIVATION_GROUP');self.assertNotIn('target_fields',action)
        self.assertEqual(action['source_field_group'],['ID','A'])
    def test_table_exclusion_requires_custody_and_covers_every_physical_field(self):
        source,target,component=fixtures();row=component['source_rules'][0]
        row.update(classification='EXCLUDE',targets=[],field_rules=[],historical_policy='Keep original source and private dump; no copy or DROP.')
        result=self.compile(source,target,component)
        self.assertEqual(result['blocker_codes'],[]);self.assertEqual(result['counts']['source_columns_classified'],2)
        del row['historical_policy']
        self.assertIn('EXCLUDED_TABLE_RETENTION_POLICY_MISSING:gestio.one',self.compile(source,target,component)['blocker_codes'])
    def test_required_unmapped_direct_destination_is_no_go(self):
        source,target,component=fixtures();target['web_dev']['tables']['one']['columns']['REQUIRED']=plan.column_definition('REQUIRED','INT NOT NULL')
        self.assertIn('REQUIRED_DIRECT_TARGET_COLUMN_UNMAPPED:web_dev.one.REQUIRED',self.compile(source,target,component)['blocker_codes'])
    def test_owner_evidence_resolves_without_publishing_private_root(self):
        source,target,component=fixtures();owner=self.root/'private-owner';owner.mkdir();(owner/'owned.php').write_text('<?php // owned\n')
        component['source_rules'][0]['consumer_evidence']=[{'path':'owned.php:1'}]
        result=plan.compile_plan(source,target,[('test.json',component)],repo=self.root,owner_checkout=owner)
        self.assertEqual(result['blocker_codes'],[]);encoded=json.dumps(result)
        self.assertNotIn(str(owner),encoded)
        self.assertIn('UC011_OWNER_CHECKOUT_CONTENT_HASHED',encoded)
        self.assertNotIn('UC011_OWNER_E5DE27',encoded)
        component['source_rules'][0]['consumer_evidence']=[{'path':'missing.php'}]
        self.assertIn('EVIDENCE_FILE_NOT_FOUND:missing.php',self.compile(source,target,component)['blocker_codes'])

    def test_declared_consumer_hash_change_is_no_go(self):
        source,target,component=fixtures();component['consumer_code_sha256']={'decision.md':'0'*64}
        self.assertIn('DECLARED_CONSUMER_EVIDENCE_SHA_CHANGED:decision.md',self.compile(source,target,component)['blocker_codes'])
    def test_new_model_policy_expands_columns_and_patterns_without_false_missing(self):
        source,target,component=fixtures()
        for n in ('uc130_one','uc130_two'):
            target['web_dev']['tables'][n]=table('CREATE TABLE '+n+' (ID INT)','DDL_PENDING')
        component['new_tables_policy']=[{'target':'web_dev.one.FUTURE','history_policy':'KEEP_NULL'},
          {'target':'web_dev.one.[IA]*','history_policy':'PRESERVE'},
          {'target':'web_dev.uc130_*','history_policy':'RUNTIME_ONLY'}]
        result=self.compile(source,target,component)
        self.assertEqual(result['review_codes'],[])
        policies=result['new_tables_policy']
        self.assertEqual([p['target_kind'] for p in policies],['COLUMN','COLUMN_PATTERN','TABLE_PATTERN'])
        self.assertEqual(policies[0]['matched_objects'][0]['name'],'web_dev.one.FUTURE')
        self.assertEqual({m['name'] for m in policies[1]['matched_objects']},{'web_dev.one.ID','web_dev.one.A'})
        self.assertEqual(len(policies[2]['matched_objects']),2)
        self.assertEqual(policies[2]['schema_state'],'DDL_PENDING')
    def test_unmatched_model_pattern_is_review_and_exact_column_alias_is_explicit(self):
        source,target,component=fixtures()
        component['new_tables_policy']=[{'target':'web_dev.commercial_operation*'}, {'target':'web_dev.one.future'}]
        result=self.compile(source,target,component)
        self.assertIn('NEW_MODEL_WITHOUT_CANONICAL_DDL:web_dev.commercial_operation*',result['review_codes'])
        self.assertEqual(result['new_tables_policy'][0]['target_kind'],'TABLE_PATTERN')
        self.assertEqual(result['new_tables_policy'][0]['matched_objects'],[])
        self.assertEqual(result['new_tables_policy'][1]['matched_objects'][0]['name'],'web_dev.one.FUTURE')
        self.assertTrue(result['new_tables_policy'][1]['matched_objects'][0]['case_alias'])
        self.assertTrue(any(a['kind']=='POLICY_COLUMN_CASE_ALIAS' for a in result['column_aliases']))
    def test_scope_intra_accepts_two_pinned_paths_in_distinct_private_directories(self):
        folder=self.root/'repo';metadata=folder/'scripts/migration/4bd-2026-10-29';metadata.mkdir(parents=True)
        components=metadata/'audit_components';components.mkdir();(folder/'decision.md').write_text('reviewed\n')
        first=self.root/'private-a';second=self.root/'private-b';first.mkdir();second.mkdir()
        source=first/'renamed-original.sql';target=second/'renamed-target.sql'
        sql=''.join('CREATE TABLE `t'+str(i)+'` (\n `ID` INT NOT NULL PRIMARY KEY\n);\n' for i in range(14))
        source.write_text(sql);target.write_text(sql)
        manifest={'sources':{'intranet_original':{'filename':'original.sql','sha256':plan.sha(source)},'intra_dev':{'filename':'target.sql','sha256':plan.sha(target)}}}
        (metadata/'source_snapshots_2026_10_29.json').write_text(json.dumps(manifest))
        rows=[]
        for i in range(14):
            rows.append({'source':'intranet_prisma.t'+str(i),'classification':'COPY','targets':['intra_dev.t'+str(i)],
              'decision_evidence':[{'path':'decision.md'}],'field_rules':[{'source_fields':['ID'],'target':'intra_dev.t'+str(i),'target_fields':['ID'],'status':'IMPLEMENTED'}]})
        (components/'intra.json').write_text(json.dumps({'source_rules':rows}))
        result=plan.build_from_inputs({'intranet_original':source,'intra_dev':target},'intra',components,repo=folder)
        self.assertEqual(result['blocker_codes'],[]);self.assertEqual(result['counts']['source_tables_classified'],14)
        self.assertFalse(result['all_95_source_tables_in_scope']);self.assertEqual(result['scope'],'intra')
        source.write_text(sql+'-- changed bytes\n')
        with self.assertRaisesRegex(plan.Stop,'PINNED_INPUT_SHA_CHANGED'):
            plan.build_from_inputs({'intranet_original':source,'intra_dev':target},'intra',components,repo=folder)


class SchemaInventory(unittest.TestCase):
    def test_effective_columns_use_alter_modify_add_and_primary_without_rows(self):
        with tempfile.TemporaryDirectory() as folder:
            path=Path(folder)/'snapshot.sql';path.write_text("CREATE TABLE `one` (\n `ID` INT NOT NULL,\n `A` VARCHAR(10) DEFAULT 'DO_NOT_PUBLISH_THIS_DEFAULT'\n) ENGINE=InnoDB;\nALTER TABLE `one` MODIFY `A` VARCHAR(20) NULL, ADD COLUMN `B` DECIMAL(12,2) DEFAULT 0, ADD PRIMARY KEY (`ID`);\nINSERT INTO `one` (`ID`,`A`) VALUES (1,'DO_NOT_READ_THIS_ROW');\n")
            result=plan.inventory(path);columns=result['tables']['one']['columns']
            self.assertEqual(columns['A']['type'],'varchar(20)');self.assertEqual(list(columns),['ID','A','B'])
            self.assertEqual(result['tables']['one']['primary_key'],['ID'])
            self.assertNotIn('DO_NOT_READ_THIS_ROW',json.dumps(result));self.assertNotIn('DO_NOT_PUBLISH_THIS_DEFAULT',json.dumps(result))
    def test_sql_and_zip_inventory_are_equal_without_extracting(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder);sql=root/'sif.sql';archive=root/'sif.zip'
            sql.write_text('CREATE TABLE `one` (\n `ID` INT NOT NULL\n);\nALTER TABLE `one` ADD PRIMARY KEY (`ID`);\n')
            with zipfile.ZipFile(archive,'w') as out:out.write(sql,'nested/sif.sql')
            before=set(root.iterdir());self.assertEqual(plan.inventory(sql),plan.inventory(archive));self.assertEqual(set(root.iterdir()),before)
    def test_pending_create_does_not_invent_columns_in_existing_target(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder);migrations=root/'sif/database/migrations';migrations.mkdir(parents=True)
            (migrations/'001.sql').write_text('CREATE TABLE IF NOT EXISTS old_table (ID INT, NEVER_ADDED INT);\nCREATE TABLE IF NOT EXISTS claims (ID BIGINT, SOURCE_ID BIGINT);\nALTER TABLE old_table ADD COLUMN ACTUALLY_ADDED INT NULL;\n')
            catalogs={s:{'tables':{},'ddl_statement_count':0} for s in ('web_dev','intra_dev','gestio_dev','sif_dev')}
            catalogs['sif_dev']['tables']['old_table']=table('CREATE TABLE old_table (ID INT)')
            planned=plan.planned_catalogs(catalogs,root)['sif_dev']['tables']
            self.assertNotIn('NEVER_ADDED',planned['old_table']['columns'])
            self.assertIn('ACTUALLY_ADDED',planned['old_table']['columns'])
            self.assertEqual(planned['claims']['schema_state'],'DDL_PENDING')
            self.assertEqual(planned['claims']['columns']['SOURCE_ID']['schema_state'],'DDL_PENDING')
            self.assertNotIn('claims',catalogs['sif_dev']['tables'])
    def test_contract_alter_does_not_invent_missing_base_table(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder);path=root/'scripts/migration/4bd-2026-10-29';path.mkdir(parents=True)
            canonical=root/'intranet/database/migrations/add.sql';canonical.parent.mkdir(parents=True)
            canonical.write_text('ALTER TABLE existing_base ADD COLUMN VERSION INT NULL;\n')
            contract={'operations':[{'kind':'ALTER','table':'existing_base','source':str(canonical.relative_to(root)),
              'source_sha256':plan.sha(canonical),'expected':{'columns':[{'COLUMN_NAME':'VERSION','COLUMN_TYPE':'int',
              'IS_NULLABLE':'YES','COLUMN_DEFAULT':None,'EXTRA':'','GENERATION_EXPRESSION':''}]}}]}
            (path/'intra_schema_contract.json').write_text(json.dumps(contract))
            result=plan.planned_catalogs({'intra_dev':{'tables':{},'ddl_statement_count':0}},root)
            self.assertNotIn('existing_base',result['intra_dev']['tables'])
    def test_parenthesis_and_literal_defaults_do_not_confuse_schema_keywords(self):
        _,parsed=plan.create_definition("CREATE TABLE one (`ID` INT PRIMARY KEY, `STATE` ENUM('NULL','DEFAULT a,b') NOT NULL DEFAULT 'NULL', `NOTE` VARCHAR(20) COMMENT 'NOT NULL DEFAULT x')")
        self.assertFalse(parsed['columns']['STATE']['nullable']);self.assertTrue(parsed['columns']['NOTE']['nullable'])
        self.assertEqual(parsed['columns']['STATE']['default_kind'],'LITERAL')
        self.assertEqual(parsed['columns']['NOTE']['default_kind'],'NONE')

if __name__=='__main__':unittest.main()
