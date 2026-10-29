#!/usr/bin/env python3
"""UC087 UC013 source/explicit models only; never runs PHP, SQL or a database."""
from pathlib import Path
import copy
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
ACADEMIC = 'intranet/UsocCourseChangeAcademicService.php'
HANDOFF = 'sif/src/Service/UsocCourseChangeLegacyHandoffService.php'


def text(path):
    return (ROOT / path).read_text()


def schema_model(columns):
    """Independent supported-layout model, not information_schema execution."""
    if not columns:
        return False
    expected = {'TIPUS_DOCUMENT': ('varchar', 24), 'PAIS_EMISSOR_DOCUMENT': ('char', 2)}
    if len(columns) != 2 or {c['name'] for c in columns} != set(expected):
        raise ValueError('partial or repeated schema')
    for c in columns:
        kind, minimum = expected[c['name']]
        if c['name'] == 'PAIS_EMISSOR_DOCUMENT' and c['kind'] == 'varchar':
            kind = 'varchar'
        if c['kind'] != kind or c['length'] < minimum or c.get('nullable') != 'YES' or c.get('extra') != '':
            raise ValueError('unsupported writable layout')
    return True


def classification_model(row, typed):
    keys = ('TIPUS_DOCUMENT', 'PAIS_EMISSOR_DOCUMENT')
    if not typed:
        if any(k in row for k in keys):
            raise ValueError('schema changed')
        return None, None
    if not all(k in row for k in keys):
        raise ValueError('missing declaration')
    kind, issuer = (row[k] for k in keys)
    if kind is None and issuer is None:
        return None, None
    if kind not in ('DNI', 'NIE', 'PASSAPORT', 'DOC_ID_ESTRANGER', 'ALTRE_ACREDITATIU'):
        raise ValueError('unsupported declaration')
    if not isinstance(issuer, str) or not re.fullmatch('[A-Z]{2}', issuer) or (kind in ('DNI', 'NIE') and issuer != 'ES'):
        raise ValueError('partial declaration')
    return kind, issuer


def contract(academic, handoff):
    """Source tripwires, independent of the pure projection examples below."""
    checks = [
        academic.count('DNI{$documentColumns},ADRECA') == 2,
        "$documentColumns=$typedDocuments ? ',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT' : '';" in academic,
        '$this->documentClassification($source,$typedDocuments);' in academic,
        '$this->documentClassification($dest,$typedDocuments)!==$this->documentClassification($source,$typedDocuments)' in academic,
        'Academic document classification changed before reservation' in academic,
        'Academic document classification changed during Moodle withdrawal' in academic,
        '$typedDocuments = $this->typedDocumentSchema($legacyDb);' in handoff,
        handoff.count('DNI{$documentColumns}, USOC_PAYMENT_MODEL') == 2,
        "array_key_exists('academic_document', $bound)" in handoff,
        "!$this->documentSnapshotMatches($bound['academic_document'], $academicDocument)" in handoff,
        "$typedDocuments && $phase !== 'LEGACY_COMPLETED'" in handoff,
        "$confirmed['academic_document'] = $academicDocument;" in handoff,
        "$stored['type'] === $current['type']" in handoff,
        "$stored['country'] === $current['country']" in handoff,
    ]
    for code in (academic, handoff):
        checks.extend([
            'if ($columns === []) return false;' in code,
            'if (count($columns) !== 2)' in code,
            "($column['IS_NULLABLE'] ?? null) !== 'YES'" in code,
            "($column['EXTRA'] ?? null) !== ''" in code,
            '$stmt->execute() !== true' in code,
            code.count('$this->documentReadSucceeded($stmt);') == 2,
            "$stmt->errorCode() !== '00000'" in code,
            'if ($closed !== true)' in code,
            "if ($type === null && $country === null) return ['type' => null, 'country' => null];" in code,
            "return ['type' => $type, 'country' => $country];" in code,
        ])
    if not all(checks):
        raise AssertionError('source contract rejected: ' + str([i for i, ok in enumerate(checks) if not ok]))
    return len(checks)


class AcademicCourseChangeSourceModel(unittest.TestCase):
    def columns(self):
        return [{'name': 'TIPUS_DOCUMENT', 'kind': 'varchar', 'length': 24, 'nullable': 'YES', 'extra': ''},
                {'name': 'PAIS_EMISSOR_DOCUMENT', 'kind': 'char', 'length': 2, 'nullable': 'YES', 'extra': ''}]

    def test_source_contract(self):
        self.assertEqual(34, contract(text(ACADEMIC), text(HANDOFF)))

    def test_source_contract_rejects_metadata_loss_and_replay_bypasses(self):
        academic, handoff = text(ACADEMIC), text(HANDOFF)
        mutations = [
            (academic.replace('DNI{$documentColumns},ADRECA', 'DNI,ADRECA', 1), handoff),
            (academic.replace('$this->documentClassification($dest,$typedDocuments)!==$this->documentClassification($source,$typedDocuments)', 'false'), handoff),
            (academic.replace('if (count($columns) !== 2)', 'if (false)'), handoff),
            (academic, handoff.replace("!$this->documentSnapshotMatches($bound['academic_document'], $academicDocument)", 'false')),
            (academic, handoff.replace("$typedDocuments && $phase !== 'LEGACY_COMPLETED'", '$typedDocuments')),
            (academic, handoff.replace("($column['EXTRA'] ?? null) !== ''", 'false')),
        ]
        for a, h in mutations:
            with self.assertRaises(AssertionError):
                contract(a, h)

    def test_copy_preserves_full_thirty_character_document_and_declaration(self):
        source = {'DNI': 'ABCDEFGHIJKLMNOPQRSTUVWXYZ1234', 'TIPUS_DOCUMENT': 'PASSAPORT', 'PAIS_EMISSOR_DOCUMENT': 'FR'}
        before = {'DNI': source['DNI'], 'TIPUS_DOCUMENT': None, 'PAIS_EMISSOR_DOCUMENT': None}
        after = copy.deepcopy(source)
        self.assertEqual(30, len(after['DNI']))
        self.assertEqual(source, after)
        self.assertNotEqual(classification_model(source, True), classification_model(before, True))
        self.assertEqual(classification_model(source, True), classification_model(after, True))

    def test_zero_two_and_partial_schemas(self):
        self.assertFalse(schema_model([]))
        self.assertTrue(schema_model(self.columns()))
        wider = self.columns(); wider[1].update(kind='varchar', length=8)
        self.assertTrue(schema_model(wider))
        for columns in (self.columns()[:1], self.columns()[:1] * 2,
                        [{**c, 'extra': 'VIRTUAL GENERATED'} for c in self.columns()],
                        [{**c, 'nullable': 'NO'} for c in self.columns()],
                        [{**c, 'length': 1} for c in self.columns()]):
            with self.subTest(columns=columns), self.assertRaises(ValueError):
                schema_model(columns)

    def test_unknown_history_and_absent_schema_are_not_classified(self):
        self.assertEqual((None, None), classification_model({'DNI': '12345678Z'}, False))
        self.assertEqual((None, None), classification_model({'DNI': '12345678Z', 'TIPUS_DOCUMENT': None, 'PAIS_EMISSOR_DOCUMENT': None}, True))
        for row in ({'TIPUS_DOCUMENT': 'PASSAPORT'}, {'TIPUS_DOCUMENT': 'PASSAPORT', 'PAIS_EMISSOR_DOCUMENT': None},
                    {'TIPUS_DOCUMENT': None, 'PAIS_EMISSOR_DOCUMENT': 'FR'}, {'TIPUS_DOCUMENT': 'NIE', 'PAIS_EMISSOR_DOCUMENT': 'FR'}):
            with self.subTest(row=row), self.assertRaises(ValueError):
                classification_model(row, True)

    def test_issuer_or_type_changes_cannot_reuse_a_snapshot(self):
        row = {'TIPUS_DOCUMENT': 'PASSAPORT', 'PAIS_EMISSOR_DOCUMENT': 'FR'}
        snapshot = classification_model(row, True)
        for updated in ({**row, 'PAIS_EMISSOR_DOCUMENT': 'DE'}, {**row, 'TIPUS_DOCUMENT': 'DOC_ID_ESTRANGER'}):
            self.assertNotEqual(snapshot, classification_model(updated, True))

    def test_native_json_key_order_is_not_document_identity(self):
        current = {'type': 'PASSAPORT', 'country': 'FR'}
        reversed_keys = {'country': 'FR', 'type': 'PASSAPORT'}
        def matches(stored):
            return isinstance(stored, dict) and set(stored) == {'type', 'country'} and stored['type'] == current['type'] and stored['country'] == current['country']
        self.assertTrue(matches(reversed_keys))
        self.assertFalse(matches({**current, 'country': 'DE'}))
        self.assertFalse(matches({**current, 'type': None}))
        self.assertFalse(matches({**current, 'extra': True}))
        handoff = text(HANDOFF)
        self.assertIn('count($stored) === 2', handoff)
        self.assertIn("array_key_exists('type', $stored) && array_key_exists('country', $stored)", handoff)

    def test_partial_schema_or_declaration_precedes_modeled_effects(self):
        for columns, row in ((self.columns()[:1], {}), (self.columns(), {'TIPUS_DOCUMENT': 'PASSAPORT', 'PAIS_EMISSOR_DOCUMENT': None})):
            effects = []
            try:
                typed = schema_model(columns)
                classification_model(row, typed)
                effects.extend(['IDPAG', 'INSERT', 'Moodle'])
            except ValueError:
                pass
            self.assertEqual([], effects)

    def test_checks_precede_effects_and_existing_dni_contract_is_preserved(self):
        academic, handoff = text(ACADEMIC), text(HANDOFF)
        complete = academic[academic.index('public function complete('):academic.index('private function reserve(')]
        self.assertLess(complete.index('$typedDocuments=$this->typedDocumentSchema'), complete.index('$this->reserve('))
        self.assertLess(complete.index('$this->documentClassification($source,$typedDocuments);'), complete.index('$this->reserve('))
        self.assertLess(complete.rindex('$this->assertDestination('), complete.index('$this->moodle->withdraw('))
        reserve = academic[academic.index('private function reserve('):academic.index('private function closeSource(')]
        self.assertLess(reserve.index('$this->documentClassification($source,$typedDocuments);'), reserve.index('$this->reserveIdpag();'))
        self.assertIn("strtoupper(trim((string)$dest['DNI']))!==strtoupper(trim((string)$source['DNI']))", academic)
        self.assertIn("$sourceDni !== strtoupper(trim((string)($destination['dni'] ?? '')))", handoff)
        self.assertLess(handoff.index('$academicDocument = $this->documentClassification'), handoff.index('$this->assertSourceIdentity('))
        self.assertLess(handoff.index('$academicDocument = $this->documentClassification'), handoff.index('$quote = (new'))

    def test_no_new_shared_helper_or_fiscal_activation(self):
        academic, handoff = text(ACADEMIC), text(HANDOFF)
        self.assertNotIn('SIF_UC087_IDOTRO_ISSUANCE_ENABLED', academic + handoff)
        self.assertNotIn('/web/inc/Uc087', academic + handoff)
        self.assertNotIn('UPDATE inscripcions SET DNI', academic + handoff)


if __name__ == '__main__':
    unittest.main(verbosity=2)
