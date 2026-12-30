# DEC-UC004-GRUP-DENEGACIO-SIGNADA-2026-12-30-01 — Continuïtat d'enllaç UC004 després de denegació UC088 acreditada

**30/12/2026 — encàrrec exprés de Meriem:** corregir el bloqueig de la publicació de l'enllaç i del correu de la factura A2026/2967 a DEV, integrar a main, sense reemetre-la ni activar cap flag. S'apliquen les decisions UC004 de cobertura íntegra, propietari UC088, correu únic i custòdia original. No s'autoritza cap nou criteri fiscal, cap retirada bancària ni ignorar un intent que només ha caducat.

## Evidència i límits

Informe privat facilitat per la responsable, 30/12 16:01:02 UTC (17:01 CET): 3 pendents/ajornats; darrera execució amb espera 16:00:02 UTC: MAIL_PUBLISH 409 a EnrollmentFamilyHistoryEvidenceReader.php:337 (1) i SharedInvoicePaymentLinkScope.php:80 (2), sense SQLSTATE ni error MySQL. Es confirma l'ús del diagnòstic històric #2839. L'informe és agregat: no atribueix un caller a una factura concreta ni prova el resultat bancari de l'intent. La consulta de cobertura i intents per A2026/2967 s'ha demanat a la responsable; no hi ha accés phpMyAdmin autoritzat.

El lector d'origen qualificat UC088 rebutjava qualsevol intent GRUP preexistent, fins i tot el que el propietari bancari ja reconeix com a denegació definitiva signada; el lector de rebuts marcava també REVIEW quan no hi havia CHARGE. L'emissió i la publicació tenen admissió diferent davant un intent caducat: no es modifica l'emissor fiscal en aquest canvi ni es tracta la caducitat com a prova d'impagament.

## Implementació

Reutilitzar sota el FLOW i la transacció existents el propietari de prova UC088, només en GRUP native complet, DEV, i per intent PENDING de la família original amb denegació inequívoca signada. Validar identitat IDPAG, terminal, moneda i import, codi terminal de denegació autoritzat, notificació i journal signat únics concordants, cua absent o REJECTED sense factura/CHARGE, reserva/request i snapshot immutables íntegres, cap cobrament, claim o vincle fiscal de comanda. El lector de família conserva prova exacta dels membres, línies comercials, edicions i origen. Revalidar la mateixa prova al lector de rebuts. No és rebut ni genera cap assignació, no modifica l'intent ni la reserva original. El checkout i els callbacks conserven els seus controls, el bloc original es crea només en publicació normal. Altres orígens, ordres sense prova, REVIEW/CANCELLED, errors ambigus i contradiccions es mantenen bloquejats. No es canvien flags, ACL, DDL, secrets, cron, plantilla o UI, ni es crea/reactiva cap intent.

El 409 de cobertura completa es manté: una línia comercial no materialitzada, una factura aliena o una selecció incompleta necessita conciliació del graf exacte. No s'afegeixen línies fiscals, no s'aprova cobrar una família parcial ni s'ignora un membre. Cap eliminació de dades ni reemissió. L'admissió de recuperació d'exclusió original amb historial orfe conserva els seus requisits.

## Verificació

23 asserts PHP WASM amb PDO de lectura aïllat (contracte real UC088, denegació definitiva, proves absents/contradictòries, fila de cobrament/claim, cua i request, locks i env), 3 suites existents de token/pla, compartit, i correu integrat PASS; 4 lints PHP PASS. No representa MySQL8/TPV/SMTP reals. DEV ACTIVE/SENT d'A2026/2967 pendent de contrast de dades i desplegament FTP. NO GO fins a evidència. Vegeu [runbook](../../documentacio/07-operacio-i-desplegaments/UC004-DEMO-DEV-2026-12-29.md).
