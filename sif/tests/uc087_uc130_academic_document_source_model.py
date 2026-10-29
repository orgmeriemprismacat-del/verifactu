#!/usr/bin/env python3
"""Source tripwires and independent models only; no PHP/SQL/DB execution."""
from pathlib import Path
import copy
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
CONTEXT = 'sif/src/Service/Uc130CourseCheckoutContext.php'
CONSUMER = 'sif/src/Service/Uc130CourseCheckoutConsumer.php'
OWNER = 'sif/src/Service/RedsysCoursePaymentIntentService.php'


def declaration(row):
    number = row.get('DNI')
    if not isinstance(number, str) or not number:
        raise ValueError('number')
    if ('TIPUS_DOCUMENT' in row) != ('PAIS_EMISSOR_DOCUMENT' in row):
        raise ValueError('projection')
    kind, country = row.get('TIPUS_DOCUMENT'), row.get('PAIS_EMISSOR_DOCUMENT')
    if kind is None and country is None:
        return number, None, None
    catalog = (ROOT/'sif/src/Aeat/AeatRecipientCountryCatalog.php').read_text()
    countries = set(re.findall(r"'([A-Z]{2})' => true", catalog))
    countries -= {'QU', 'XB', 'XU', 'XN', 'XG'}
    countries |= {'AX', 'BL', 'EH', 'GF', 'GP', 'MF', 'MQ', 'SJ'}
    if kind not in {'DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'} or country not in countries:
        raise ValueError('classification')
    if kind in {'DNI','NIE'} and country != 'ES':
        raise ValueError('Spanish issuer')
    if not 3 <= len(number) <= 30 or not re.fullmatch(r'[A-Z0-9][A-Z0-9 ./-]*[A-Z0-9]', number):
        raise ValueError('format')
    return number, kind, country


def same(frozen, current):
    if declaration(frozen) != declaration(current):
        raise ValueError('changed')


def schema(columns):
    if not columns:
        return False
    if len(columns) != 2 or {c['name'] for c in columns} != {'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'}:
        raise ValueError('partial')
    for c in columns:
        allowed = {'varchar'} if c['name'] == 'TIPUS_DOCUMENT' else {'char','varchar'}
        minimum = 24 if c['name'] == 'TIPUS_DOCUMENT' else 2
        if c['type'] not in allowed or c['width'] < minimum or c['nullable'] != 'YES' or c['extra']:
            raise ValueError('layout')
    return True


def contract(context, consumer, owner):
    return all([
        "$typedDocuments = self::typedDocumentSchema($web);" in context,
        "$documentColumns = $typedDocuments ? ',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT' : '';" in context,
        "COGNOMS,DNI'.$documentColumns.',CORREU" in context,
        context.index('self::typedDocumentSchema($web)') < context.index('foreach ($lines'),
        "$inscriptionRows = self::documentRows($web" in context,
        "if (count($inscriptionRows) !== 1)" in context,
        "if ($typedDocuments && (!array_key_exists('TIPUS_DOCUMENT', $inscription)" in context,
        "self::academicDocument($inscription);" in context,
        "$context = ['inscription'=>$inscription" in context,
        "$prior=self::documentRows($sif" in context,
        "self::assertSameAcademicDocument($old['inscription'] ?? [], $inscription);" in context,
        "self::academicDocument($frozen) !== self::academicDocument($current)" in context,
        "if ($hasType !== $hasCountry)" in context,
        "$type === null && $country === null" in context,
        "$stmt->execute($args) !== true" in context,
        context.count('self::documentReadSucceeded($stmt);') == 2,
        "$rows = $stmt->fetchAll(\\PDO::FETCH_ASSOC);" in context,
        "$closed = $stmt->closeCursor();" in context,
        "if ($closed !== true)" in context,
        "$stmt->errorCode() !== '00000'" in context,
        "($info[0] ?? null) !== '00000'" in context,
        "[null, 0, '0']" in context and "[null, '']" in context,
        "Context::assertSameAcademicDocument" in consumer.replace('Uc130CourseCheckoutContext::','Context::'),
        "assertSameAcademicDocument($storedSnapshot['inscription'] ?? [], $context['inscription'])" in owner,
        "$snapshot = $context;" in owner,
    ])


class Checks(unittest.TestCase):
    row = {'DNI':'A'*29+'1','TIPUS_DOCUMENT':'PASSAPORT','PAIS_EMISSOR_DOCUMENT':'FR'}

    def test_actual_source_contract(self):
        self.assertTrue(contract(*[(ROOT/p).read_text() for p in (CONTEXT, CONSUMER, OWNER)]))

    def test_source_negative_controls(self):
        sources = [(ROOT/p).read_text() for p in (CONTEXT, CONSUMER, OWNER)]
        for i, needle in [(0,"self::academicDocument($inscription);"),
                          (0,"self::assertSameAcademicDocument($old['inscription'] ?? [], $inscription);"),
                          (0,"self::documentReadSucceeded($stmt);"),
                          (0,"$prior=self::documentRows($sif"),
                          (0,"COGNOMS,DNI'.$documentColumns.',CORREU"),
                          (1,'Uc130CourseCheckoutContext::assertSameAcademicDocument'),
                          (2,"assertSameAcademicDocument($storedSnapshot['inscription'] ?? [], $context['inscription'])")]:
            changed = sources.copy()
            self.assertIn(needle, changed[i])
            changed[i] = changed[i].replace(needle, 'REMOVED')
            with self.subTest(needle=needle): self.assertFalse(contract(*changed))

    def test_exact_tuple_and_json_key_order(self):
        same(self.row, dict(reversed(list(self.row.items()))))
        self.assertEqual(len(declaration(self.row)[0]),30)

    def test_each_change_rejects(self):
        for field, value in [('DNI','B'*30),('TIPUS_DOCUMENT','DOC_ID_ESTRANGER'),('PAIS_EMISSOR_DOCUMENT','DE')]:
            with self.subTest(field=field), self.assertRaises(ValueError):
                same(self.row, self.row | {field:value})

    def test_unknown_history_not_inferred(self):
        legacy = {'DNI':'legacy.punctuation/01'}
        same(legacy, legacy | {'TIPUS_DOCUMENT':None,'PAIS_EMISSOR_DOCUMENT':None})
        for left, right in [(legacy,self.row),(self.row,legacy)]:
            with self.assertRaises(ValueError): same(left,right)

    def test_partial_or_invalid_declarations(self):
        for row in [{'DNI':'ABC','TIPUS_DOCUMENT':None}, {'DNI':'ABC','PAIS_EMISSOR_DOCUMENT':None},
                    self.row | {'TIPUS_DOCUMENT':None},self.row | {'PAIS_EMISSOR_DOCUMENT':None},
                    self.row | {'TIPUS_DOCUMENT':'NIE'},self.row | {'TIPUS_DOCUMENT':'UNKNOWN'}]:
            with self.subTest(row=row), self.assertRaises(ValueError): declaration(row)

    def test_issuer_catalog_parity(self):
        for code in ['AX','BL','EH','GF','GP','MF','MQ','SJ','ES','FR']:
            declaration(self.row | {'PAIS_EMISSOR_DOCUMENT':code})
        for code in ['ZZ','QU','XB','XU','XN','XG','fr','']:
            with self.subTest(code=code), self.assertRaises(ValueError): declaration(self.row | {'PAIS_EMISSOR_DOCUMENT':code})

    def test_document_bounds_and_ascii(self):
        for number in ['AB','A'*31,'ABé1','AB<1',' AB1','AB1 ','ab1']:
            with self.subTest(number=number), self.assertRaises(ValueError): declaration(self.row | {'DNI':number})
        for number in ['ABC','AB/1','AB.1','AB-1','AB 1']:
            declaration(self.row | {'DNI':number})

    def test_supported_schema(self):
        columns = [{'name':'TIPUS_DOCUMENT','type':'varchar','width':24,'nullable':'YES','extra':''},
                   {'name':'PAIS_EMISSOR_DOCUMENT','type':'char','width':2,'nullable':'YES','extra':''}]
        self.assertFalse(schema([]))
        self.assertTrue(schema(columns))
        for bad in [columns[:1], [columns[0], columns[0]]]:
            with self.assertRaises(ValueError): schema(bad)
        for field, value in [('type','text'),('width',1),('nullable','NO'),('extra','VIRTUAL GENERATED')]:
            bad = copy.deepcopy(columns); bad[0][field] = value
            with self.subTest(field=field), self.assertRaises(ValueError): schema(bad)


if __name__ == '__main__': unittest.main()
