-- Només lectura: verifica el lot de prova i els registres relacionats.
USE `intra_dev`;
SELECT JSON_UNQUOTE(JSON_EXTRACT(c.payload,'$.state')) AS estat, COUNT(*) AS expedients
FROM `intra_dev`.`fac044_qa_case` c WHERE c.batch_id='FAC044-20261225' GROUP BY estat ORDER BY estat;
SELECT 'lot' AS tipus, COUNT(*) AS registres FROM `intra_dev`.`fac044_qa_lot` t JOIN `intra_dev`.`fac044_qa_case` c ON c.case_id=t.case_id WHERE c.batch_id='FAC044-20261225';
SELECT 'event' AS tipus, COUNT(*) AS registres FROM `intra_dev`.`fac044_qa_event` t JOIN `intra_dev`.`fac044_qa_case` c ON c.case_id=t.case_id WHERE c.batch_id='FAC044-20261225';
SELECT 'invoice' AS tipus, COUNT(*) AS registres FROM `intra_dev`.`fac044_qa_invoice` t JOIN `intra_dev`.`fac044_qa_case` c ON c.case_id=t.case_id WHERE c.batch_id='FAC044-20261225';
SELECT 'charge' AS tipus, COUNT(*) AS registres FROM `intra_dev`.`fac044_qa_charge` t JOIN `intra_dev`.`fac044_qa_case` c ON c.case_id=t.case_id WHERE c.batch_id='FAC044-20261225';
SELECT 'settlement' AS tipus, COUNT(*) AS registres FROM `intra_dev`.`fac044_qa_settlement` t JOIN `intra_dev`.`fac044_qa_case` c ON c.case_id=t.case_id WHERE c.batch_id='FAC044-20261225';
SELECT 'transfer' AS tipus, COUNT(*) AS registres FROM `intra_dev`.`fac044_qa_transfer` t JOIN `intra_dev`.`fac044_qa_case` c ON c.case_id=t.case_id WHERE c.batch_id='FAC044-20261225';
