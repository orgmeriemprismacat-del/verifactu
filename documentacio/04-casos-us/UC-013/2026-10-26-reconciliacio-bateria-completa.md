# UC-013 — reconciliació de les 27 fallades i bateria completa

26/10/2026. Continuació tècnica autoritzada del mateix encàrrec. **292 PASS / 0 FAIL en els 51 fitxers Unit/Integration amb nom USOC**, executats individualment en processos PHP nous amb bases MySQL sintètiques. No és la suite SIF global, una prova de hosting o un tancament fiscal/de desplegament de la UC.

SUPERADA PER aquest dossier la qualificació de les 27 fallades com a pendents a la nota de paquet/emissió anterior. Es conserven el diagnòstic inicial i les evidències dels increments previs; no es reescriuen els resultats històrics.

## Causes i correccions

| Família de prova | Fallades pendents inicials | Correcció i contracte preservat |
|---|---:|---|
| LegacyUsocDiscountValidationSecurity | 2 | Circuit canònic UC-019: sessió acreditada, rol vigent, DEV explícit, CSRF, decisió SIF COMMITTED abans de respondre èxit i controlador `uc019-secretaria.js`. No es prova el mutador antic com si fos l’entrada vigent. |
| RedsysUsocWebCutoverBoundary | 2 | Identificador parsejat abans de WEB; quota des de contracte aprovat i revocacions. Es manté el rebuig d’inferir finançament d’entitat a partir de descompte ordinari TIPUS=4. |
| UsocCourseChangeContract | 6 | Preus de conveni al servidor, empremta de preparació, projecció acadèmica amb PAGAMENT=0, prevalidació fiscal abans de rectificar, fons limitats a cada factura i notificació en cua posterior al handoff. Càlcul monetari directe amb strings i rebuig de subcèntims. |
| UsocCourseChangeLegacyHandoffContract | 2 | Adaptador acadèmic canònic, dos Moodle, binding/handoff durables i execució fiscal posterior; no dependència operativa de fitxers absents a `codi-drive/`. |
| UsocCourseChangeLegacyHandoffService | 5 | Fixture MySQL WEB amb expedient SIF, identitat, model de finançament i quota aprovada congelada. Es manté la serialització per expedient i el rebuig de baixa incompleta. |
| UsocCourseChangePreviewBoundary | 1 | Proxy canònic POST/sessió/origen/CSRF/permís, tarifa TIPUS=0 ENTITY_FINANCING i empremta, selectors d’edició al navegador sense imports autoritatius. |
| UsocLegacyLifecycleSecurity | 1 | La condició de sanejament 5xx pot tenir condicions addicionals. Es conserven les comprovacions POST, CSRF, permisos i missatge genèric de la font històrica de referència, sense modificar-la. |
| Uc112CourseUsocExpiry | 8 | Inicialització del servei real de custòdia bancària i PDO de lectura que representa transacció, intenció bloquejada i les cinc fonts d’evidència. No s’elimina cap comprovació de caducitat o custòdia. |

No s’ha canviat el codi productiu per aconseguir aquests PASS. Els hashes dels PHP `sif/src/` es contrasten amb l’informe del paquet anterior. `original/` i `codi-drive/` romanen intactes. Les assercions estàtiques indiquen presència/ordre de fronteres; es distingeixen de les proves funcionals HTTP/MySQL incloses a la mateixa selecció.

Les fixtures antigues no podien arribar a la comprovació que pretenien provar: el handoff fallava abans per expedient absent, i la caducitat trobava una dependència sense inicialitzar abans de comprovar la data. La correcció prepara les precondicions actuals i deixa intactes els rebuigs esperats; no converteix els errors en èxits.

## Regressions afegides

- Handoff rebutjat amb DNI de destinatari diferent o model de finançament incompatible, deixant REVIEW_REQUIRED durable.
- Handoff rebutjat si es modifica la quota d’entitat del contracte destí, sense substituir la tarifa congelada.
- Un altre actor no pot confirmar el checkpoint del propietari i l’estat REQUESTED es conserva.
- Els dos recorreguts especialitzats CURS/USOC continuen rebutjant cadascuna de les cinc fonts de custòdia: evidència signada, notificació, pagament, claim extern i callback en cua. La prova de caducitat continua sent una prova amb PDO simulat, sense acreditar concurrència real.

No s’afegeix un consumidor SMTP de COURSE_CHANGE_CONFIRMED. La prova de comunicació verifica només la cua del backend quan hi ha destinataris explícits i l’ordre posterior al handoff; no acredita lliurament, notificació automàtica des de la pantalla o adjunts PDF.

## Runner i CI

`php sif/tests/run-uc013-suite.php` descobreix tots els `*Usoc*Test.php` d’Unit i Integration, sense una llista d’exclusions. Cada fitxer passa per `run-test-file.php` en un procés nou per evitar col·lisions entre classes de prova. Exigeix SIF_ENV=test i DSN locals sif_test* i comprova la base real abans de permetre fixtures destructives. L’única fixture de handoff que exigeix el nom exacte `sif_legacy_test` rep aquest esquema germà dedicat; els altres processos utilitzen el WEB sintètic configurat.

`--json` retorna els recomptes, estat i sortides per fitxer. Un fill sense resultat, amb sortida no zero o una selecció buida no es considera verd. El workflow `uc013-intranet-offline.yml` executa la selecció completa en lloc de repetir diversos subconjunts USOC; conserva les proves compartides de callback/billing/notificació i l’aprovador fiscal central.

## Evidències i estat

[Informe de reconciliació completa](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-reconciliacio-completa-usoc.json): 51 fitxers, 292 PASS, 0 FAIL; ordres i sortides per fill, baseline i hashes. També s’han executat el lint dels deu PHP modificats/nous, el parseig YAML i les proves del controlador de secretaria: 18 comprovacions de frontera i 17 de DOM/fetch, sense transport real.

DOCUMENTAT, IMPLEMENTAT i PROVAT localment en branca. No desplegat ni activat. PENDENT VALIDACIÓ FISCAL dels supòsits reals. Els PASS d’aquesta selecció no substitueixen els pendents funcionals restants, la suite global o les validacions WEB/PAY/INTRANET/Moodle/SMTP/AEAT d’entorn.
