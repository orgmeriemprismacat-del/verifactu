-- Històric FACTURES / FACTS_RELS / INSCRIPCIONS: auditoria NOMÉS LECTURA.
-- Data: 2026-10-11. PR #558, issue #561. NO EXECUTAT.
--
-- Executar únicament sobre CÒPIA autoritzada que contingui l'esquema llegat
-- (gestio.factures, gestio.facts_rels i gestio.inscripcions).
-- La nova web.fact_rels NO és la mateixa taula que facts_rels.
-- Si hi ha bases/hosts separats, preparar extractes protegits i reconciliar-los
-- fora del MySQL; no apuntar cap connexió DEV a producció.
--
-- Cap INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, CALL ni canvi d'entorn.
-- Resultats agregats i claus tècniques; revisar-ne la confidencialitat abans d'exportar.
-- ESTAT de facts_rels: no_generada/generada/verifactu segons COMMENT DDL;
-- NO es pot deduir el compliment AEAT només d'aquesta etiqueta.
-- E_FACT es descriu al llegat com a factura electrònica, NO necessàriament
-- emesa abans del cobrament. NO migrar aquest flag amb semàntica assumida.

-- Q01. Confirmació de base d'origen; revisar manualment abans de continuar.
SELECT DATABASE() AS selected_legacy_database;

-- Q02. Existència de les tres taules al mateix esquema llegat.
SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_TYPE = 'BASE TABLE'
  AND TABLE_NAME IN ('factures','facts_rels','inscripcions')
ORDER BY TABLE_NAME;

-- Q03. Distribució dels estats declarats, sense pressuposar elegibilitat.
SELECT fr.`ESTAT` AS legacy_link_status,
       fr.`TIPUS` AS legacy_series,
       fr.`ENTITAT` AS legacy_issuer_code,
       fr.`E_FACT` AS legacy_electronic_flag,
       COUNT(*) AS relation_rows
FROM `facts_rels` fr
GROUP BY fr.`ESTAT`, fr.`TIPUS`, fr.`ENTITAT`, fr.`E_FACT`
ORDER BY fr.`ESTAT`, fr.`TIPUS`, fr.`ENTITAT`, fr.`E_FACT`;

-- Q04. Valors d'estat no previstos; sempre requereixen revisió.
SELECT fr.`ESTAT` AS unexpected_legacy_state, COUNT(*) AS relation_rows
FROM `facts_rels` fr
WHERE fr.`ESTAT` NOT IN ('no_generada','generada','verifactu')
GROUP BY fr.`ESTAT`;

-- Q05. Reutilització/duplicació de la identitat del document a facts_rels.
-- No és encara prova d'error; cal revisar cardinalitats 1:N / N:1.
SELECT fr.`TIPUS`, fr.`ANY`, fr.`ORDRE`, fr.`ENTITAT`,
       COUNT(*) AS relation_rows,
       COUNT(DISTINCT fr.`FACTURA_RELACIONADA`) AS distinct_business_groups
FROM `facts_rels` fr
GROUP BY fr.`TIPUS`, fr.`ANY`, fr.`ORDRE`, fr.`ENTITAT`
HAVING COUNT(*) > 1
ORDER BY relation_rows DESC, fr.`ANY`, fr.`TIPUS`, fr.`ORDRE`;

-- Q06. Numeració repetida en factures del mateix emissor lògic.
SELECT f.`tipus`, f.`any`, f.`ordre`, f.`entitat`,
       COUNT(*) AS invoice_rows
FROM `factures` f
WHERE f.`ordre` IS NOT NULL
GROUP BY f.`tipus`, f.`any`, f.`ordre`, f.`entitat`
HAVING COUNT(*) > 1
ORDER BY invoice_rows DESC, f.`any`, f.`tipus`, f.`ordre`;

-- Q07. Enllaços facts_rels sense factura coincident, per clau documental.
SELECT fr.`ID` AS legacy_relation_id,
       fr.`FACTURA_RELACIONADA`,
       fr.`TIPUS`, fr.`ANY`, fr.`ORDRE`, fr.`ENTITAT`, fr.`ESTAT`
FROM `facts_rels` fr
LEFT JOIN `factures` f
  ON f.`tipus` = fr.`TIPUS`
 AND f.`any` = fr.`ANY`
 AND f.`ordre` = fr.`ORDRE`
 AND f.`entitat` = fr.`ENTITAT`
WHERE f.`id` IS NULL
ORDER BY fr.`ANY`, fr.`ENTITAT`, fr.`ORDRE`, fr.`ID`;

-- Q08. Factures sense fila a facts_rels segons clau documental.
-- No donar-les per absents del SIF sense comparar la identitat original.
SELECT f.`id` AS legacy_invoice_id,
       f.`factura_relacionada`, f.`tipus`, f.`any`,
       f.`ordre`, f.`entitat`, f.`E_FACT`
FROM `factures` f
LEFT JOIN `facts_rels` fr
  ON fr.`TIPUS` = f.`tipus`
 AND fr.`ANY` = f.`any`
 AND fr.`ORDRE` = f.`ordre`
 AND fr.`ENTITAT` = f.`entitat`
WHERE fr.`ID` IS NULL
ORDER BY f.`any`, f.`entitat`, f.`ordre`, f.`id`;

-- Q09. Desacord entre agrupadors, quan ambdós són informats.
SELECT fr.`ID` AS legacy_relation_id,
       f.`id` AS legacy_invoice_id,
       fr.`FACTURA_RELACIONADA` AS relation_group,
       f.`factura_relacionada` AS invoice_group,
       fr.`ESTAT`
FROM `facts_rels` fr
JOIN `factures` f
  ON f.`tipus` = fr.`TIPUS`
 AND f.`any` = fr.`ANY`
 AND f.`ordre` = fr.`ORDRE`
 AND f.`entitat` = fr.`ENTITAT`
WHERE NOT (fr.`FACTURA_RELACIONADA` <=> f.`factura_relacionada`)
ORDER BY fr.`ID`, f.`id`;

-- Q10. Grups amb inscripcions de diversos anys, possible ambigüitat.
SELECT i.`FACTURA_RELACIONADA`,
       COUNT(*) AS inscriptions,
       COUNT(DISTINCT i.`ANY`) AS distinct_years,
       MIN(i.`ANY`) AS first_year,
       MAX(i.`ANY`) AS last_year
FROM `inscripcions` i
WHERE i.`FACTURA_RELACIONADA` IS NOT NULL
GROUP BY i.`FACTURA_RELACIONADA`
HAVING COUNT(DISTINCT i.`ANY`) > 1
ORDER BY i.`FACTURA_RELACIONADA`;

-- Q11. Grups facturats sense cap inscripció trobada: revisar manualment.
SELECT fr.`FACTURA_RELACIONADA`,
       COUNT(*) AS legacy_relation_rows
FROM `facts_rels` fr
LEFT JOIN `inscripcions` i
  ON i.`FACTURA_RELACIONADA` = fr.`FACTURA_RELACIONADA`
WHERE i.`ID` IS NULL
GROUP BY fr.`FACTURA_RELACIONADA`
ORDER BY fr.`FACTURA_RELACIONADA`;

-- Q12. Contrastar E_FACT entre capçalera i relació; significat per validar.
SELECT fr.`ID` AS legacy_relation_id,
       f.`id` AS legacy_invoice_id,
       fr.`E_FACT` AS related_electronic_flag,
       f.`E_FACT` AS invoice_electronic_flag,
       fr.`ESTAT`
FROM `facts_rels` fr
JOIN `factures` f
  ON f.`tipus` = fr.`TIPUS`
 AND f.`any` = fr.`ANY`
 AND f.`ordre` = fr.`ORDRE`
 AND f.`entitat` = fr.`ENTITAT`
WHERE NOT (fr.`E_FACT` <=> f.`E_FACT`)
ORDER BY fr.`ID`, f.`id`;

-- Q13. Resum de documents potencials: els ESTAT='verifactu' i
-- 'no_generada' són EXCLUSIONS cautelars fins a conciliació individual.
SELECT fr.`ESTAT`,
       COUNT(*) AS relation_rows,
       COUNT(DISTINCT CONCAT_WS('|', fr.`ENTITAT`, fr.`TIPUS`,
                                         fr.`ANY`, fr.`ORDRE`)) AS document_keys
FROM `facts_rels` fr
GROUP BY fr.`ESTAT`
ORDER BY fr.`ESTAT`;

-- Aquest inventari NO comprova la resposta AEAT, l'existència dels
-- documents PDF, l'estat de cobrament ni les relacions individuals del SIF.
