-- WEB-DEV / Perfils professionals: profile FAQ editorial parity.
-- SELECT ONLY. Execute separately in the original gestio database and web_dev.
-- Compare ORDRE/PREGUNTA + raw length/hash between source and destination.
-- No migration, UPDATE, INSERT, DDL or SIF access.

SELECT DATABASE() AS database_inspected;

SELECT ID, ORDRE, PREGUNTA,
       CHAR_LENGTH(RESPOSTA) AS raw_characters,
       SHA2(RESPOSTA, 256) AS raw_html_sha256,
       CASE WHEN RESPOSTA LIKE '%<a %' THEN 1 ELSE 0 END AS contains_anchor,
       CASE WHEN RESPOSTA LIKE '%http://%' THEN 1 ELSE 0 END AS contains_legacy_http,
       CASE WHEN RESPOSTA LIKE '%<font%' THEN 1 ELSE 0 END AS contains_legacy_font,
       CASE WHEN RESPOSTA LIKE '%Recordeu que si sou%' THEN 1 ELSE 0 END AS contains_student_notice,
       CASE WHEN RESPOSTA LIKE '%alumnes de PrisMa%' THEN 1 ELSE 0 END AS contains_student_notice_body,
       CASE WHEN RESPOSTA LIKE '%Campus Virtual%' THEN 1 ELSE 0 END AS contains_student_notice_end
FROM faq
WHERE TIPUS = 3 AND (APARTAT IS NULL OR APARTAT = 0)
  AND CURS = 'TOTS'
ORDER BY ORDRE, PREGUNTA, ID;

-- Inspect only this editorial item when the visible text still ends at
-- "Recordeu que si sou" after publishing the corrected sanitizer.
-- Compare the complete answer in gestio and web_dev before any migration.
SELECT ID, ORDRE, PREGUNTA, RESPOSTA AS raw_answer_html
FROM faq
WHERE TIPUS = 3 AND (APARTAT IS NULL OR APARTAT = 0)
  AND CURS = 'TOTS'
  AND (PREGUNTA LIKE '%Més informació%'
       OR RESPOSTA LIKE '%Recordeu que si sou%')
ORDER BY ORDRE, ID;
