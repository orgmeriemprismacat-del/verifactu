-- Neteja exclusivament els 17 expedients sintètics i les seves files relacionades (FK ON DELETE CASCADE).
-- No elimina taules ni afecta SIF, WEB ni expedients reals.
USE `intra_dev`;
START TRANSACTION;
DELETE FROM `intra_dev`.`fac044_qa_case` WHERE batch_id='FAC044-20261225' AND case_id LIKE 'DEV-TEST-FAC044-20261225-%';
SELECT ROW_COUNT() AS expedients_eliminats;
COMMIT;
SELECT COUNT(*) AS pendents_de_prova FROM `intra_dev`.`fac044_qa_case` WHERE batch_id='FAC044-20261225';
