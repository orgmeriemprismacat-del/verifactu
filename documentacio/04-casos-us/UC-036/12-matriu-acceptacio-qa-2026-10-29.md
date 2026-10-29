# UC-036 — Matriu d'acceptació funcional, seguretat i proves (29/10/2026)

**Base de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Document:** PR #1415, encara NO `main`. Aquesta matriu és **traçabilitat de proves existents** i especificació d'acceptació futura. **No es tornen a executar proves en escriure aquest document.** Estats: `L` = evidència local publicada; `D` = només disseny/prova font disponible; `H` = requerit en hosting, no executat; `N/A` = responsabilitat aliena a la UC.

## 1. Nivells i criteri de prova

- **Codi present:** símbol i test localitzats al SHA.
- **Prova executada localment:** registre amb assertions/exit code al repositori, atribuït a l'execució que el va generar; no significa que aquesta auditoria l'hagi repetit.
- **Prova en entorn:** captura o acta de DEV/PRE real amb commit, configuració efectiva, resposta, logs sense PII, i resultat verificat. **No disponible** per UC-036.
- **CI:** un workflow existent o job `steps=[]` no és un PASS.
- **GO fiscal/operatiu:** requireix comprovació de la versió SIF i decisió/autorització dels responsables; diferent de tancament documental.

Les proves MySQL de `sif/tests/run-uc036-documents-mysql.php` i `run-uc036-signed-download-mysql-http.php` inicialitzen/reinicialitzen fixtures. **Mai executar-les contra sif_dev/pre/prod amb dades que cal conservar, ni contra DB de treball sense còpia i aïllament**. Utilitzar bases sintètiques exclusives, amb un DSN verificat.

## 2. Matriu: flux principal, errors, límits i seguretat

| ID | Escenari / condició | Esperat sense alterar fiscalitat | Test / observació | Evidència | Estat |
| --- | --- | --- | --- | --- | --- |
| F01 | Alta fiscal amb snapshot congelat i job PDF | Enqueue, worker crea PDF/QR, `factura_documents.READY`, `document_job.COMPLETED` | `run-uc036-documents-mysql.php` | `mysql.txt` | L |
| F02 | Dos `ensurePending` equivalents | Un sol job/clau idempotent; resultat reutilitzat | MySQL documents | `mysql.txt` | L |
| F03 | Versió diferent del generador | Job diferent sense mutar el document anterior | MySQL documents | `mysql.txt` | L |
| F04 | Snapshot fiscal i número/UUID incoherents | Rebuig abans de renderització; cap factura nova | MySQL documents / PDF fiscal | `mysql.txt` | L |
| F05 | F1 i R1 per diferències/substitució | PDF individual amb identitat immutable i QR | `run-pdf-worker-e2e.php` | `pdf-generation.json` | L |
| F06 | Factura multipàgina de 100 línies | PDF complet i QR llegible en PDF final | PDF E2E | `pdf-generation.json`, `optical.json` | L |
| F07 | Rasterització òptica de bytes descarregats | URL esperada, mida real i PDF hash concorden | `verify-custodied-pdf-qr.php` | `optical.json` | L |
| F08 | Document READY amb FULL | `200 PDF` bytes originals, cap nova factura | `run-uc036-signed-download-mysql-http.php` | `http.txt` | L |
| F09 | Document ARCHIVED amb FULL | Continua llegible, sense regeneració | SQLite / HTTP | `mysql.txt`, `http.txt` | L |
| F10 | Document CREATED / PENDING operatiu | No descarregable; UI indica indisponibilitat | UI JS, SQLite, HTTP | `regressions.txt`, `http.txt` | L |
| F11 | PDF privat excedeix la mida màxima | Bloqueig fail-closed, cap bytes | SQLite/service | `regressions.txt` | L (excés de mida); la cursa de creixement entre stat/read està protegida al codi però **no reproduïda** |
| F12 | Fitxer absent, ruta fora del root, symlink intern | Denegat, accés fallit auditat | SQLite/MySQL | `regressions.txt`, `mysql.txt` | L |
| F13 | SHA-256 fals o bytes alterats | Denegat; no reparar silenciosament | SQLite/HTTP | `http.txt`, `regressions.txt` | L |
| F14 | Body PDF sense `%PDF-` o `%%EOF` final | Denegat com a PDF invàlid | Components UC078/080, proxy | Consultar tests `run-uc078-*` | D |
| F15 | Rol MINIMAL, manca FULL o factura aliena | 403, cap PDF; registre de denegació quan document resolt | SQLite/HTTP HMAC | `http.txt`, `regressions.txt` | L |
| F16 | Alias de UUID en scope o tipus no string | Fail-closed; cap FULL fabricat | `run-uc078-invoice-scope-aliases-no-db.php` | UC078 | L històric |
| F17 | Tipus de document XML/QR/BIN | Cap lliurament al destinatari | `run-uc078-recipient-pdf-only-no-db.php` | UC078 | L històric |
| F18 | ID `1`, `2147483647` vàlids | Accepta parser sense coerció | `run-uc036-document-id-pure.php` | Dossier 08 | L |
| F19 | ID `01`, `1abc`, decimal, zero, overflow, bool | 422 o denegació de parser; mai `parseInt` | ID pure + UI Node | Dossier 07/08 | L |
| F20 | GET o body de més de 128 KiB | 405/413 abans de SQL/HMAC | `run-uc036-download-body-http-no-db.php` | `regressions.txt` | L |
| F21 | HMAC alterat / replay exacte | 401/denegació; sense segona entrega autoritzada | `run-uc036-signed-download-mysql-http.php` | `http.txt` | L |
| F22 | Resposta d'error 4xx/5xx | `no-store`, `nosniff`; error sanititzat | HTTP real local | `http.txt` | L |
| F23 | Fallada INSERT de `fiscal_document_access` | No sortir bytes; no fingir accés auditat | MySQL/HTTP | `http.txt` | L |
| F24 | Intent sense factura resolta | Journal transversal quan PDO és disponible; no inventar UUID | UC-080/document download | UC080 | D |
| F25 | Crash després de publicació però abans de commit | Reutilitzar bytes originals, no re-render divergent | MySQL documents | `mysql.txt` | L |
| F26 | Lease vençuda, intents màxims, concurrència de workers | Reclamar amb lock, recover o ERROR segons casos, incidència i sense sobreescriptura | MySQL documents | `mysql.txt` | L |
| F27 | Job no PDF dins cua | Worker PDF el deixa intacte | MySQL documents | `mysql.txt` | L |
| F28 | `descarregaFactura.php` llegat GET/POST | GET 405, POST 410; no Dompdf sobre dades vives | `run-uc036-retired-legacy-download-pure.php` | Dossier 08 | L |
| F29 | Button READY/ARCHIVED i asset pin exacte | Només en estat/ID correctes i asset pin concordant | `uc036-document-download-ui.test.cjs`, `uc036-document-asset-pin.test.cjs` | Dossier 07 | L aïllat |
| F30 | Gate `SIF_UC080_DOCUMENT_ENABLED` OFF | 503; no crida al backend | `run-uc036-entrypoints-http-offline.php` | Dossier 08 | L aïllat |
| F31 | Recurs real en PAY-DEV amb cron/CLI i permisos físics | PDF READY persistit i recuperable amb usuari serv. | Protocol d'entorn §4 | No aportat | H |
| F32 | Sessió INTRANET real amb FULL/MINIMAL i HTTP HMAC | FULL rep bytes, MINIMAL no, header/cookie sense filtració | Protocol d'entorn §4 | No aportat | H |
| F33 | PDF provinent de PAY-DEV/PRE verificat independentment | PDF baixat = hash custòdia i QR llegible del mateix PDF | Protocol d'entorn §4 | No aportat | H |
| F34 | Crash/retry amb worker real del host i incidents visibles | Recuperació immutable i auditable | Protocol d'entorn §4 | No aportat | H |
| F35 | DDL aplicat i configuració real dels entorns | Taules, índexs, permisos i feature gate coherents; `STORAGE_REF` incorporat per la migració 2026_09_16_000004 | Protocol d'entorn §4 | No aportat | H |
| F36 | Factura admesa al worker segons modalitat SIF | Llegenda `VERI*FACTU` només en modalitat aplicable; via no-VERI*FACTU bloquejada o renderitzada segons política fiscal autoritzada | `AeatInvoiceQrUrlBuilder`, `VerifactuFiscalPdfRenderer`, productors de `document_job` | **Sense prova específica a l'auditoria** | H / RISC CONDICIONAT |

**L = evidència local publicada, no executada novament en aquesta PR.** La categoria `L històric` designa tests d'UC-078 documentats en el seu front que cal contrastar amb el SHA actual abans d'atribuir-los a UC-036.

## 3. Fitxers d'evidència i execucions documentades

| Fitxer | Què conté / resultat publicat | Límit |
| --- | --- | --- |
| `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/mysql.txt` | 41 PASS MySQL 8.4 sobre job/repositoris/custòdia | BD efímera sintètica |
| `.../http.txt` | 24 PASS HTTP/PHP/HMAC/ACL/MySQL | Servidor local amb secret sintètic |
| `.../pdf-generation.json` | 8/8 PDF produïts (tFPDF i Dompdf; F1, R1-I, R1-S, multipàgina) | No són factures de producció |
| `.../optical.json` | 8/8 PDF finals llegibles amb Poppler/zbarimg | Valor esperat de metadades aportades, **no verificades independentment** |
| `.../regressions.txt` | 6 comprovacions de body i 31 de servei/custòdia | Exclou hosting |
| `.../source-sha256.json` | Proveniència de fonts locals registrades | Verificar amb el codi actual si hi ha nous commits |
| `documentacio/05-proves-i-evidencies/UC-036/2026-10-19-ui-availability-v8.json` | UI V8 20/20 d'aquell tall | No navegador real ni CI |

El dossier `2026-10-27-custodia-i-descarrega.md` descriu altres 144 comprovacions PHP del primer increment; **no sumar-les mecànicament** als 41/24 perquè corresponen a execucions i abasts diferents.

## 4. Acta mínima d'acceptació pendent (DEV i PRE)

En una sessió amb entorn controlat i autoritzat, registrar:
1. Identificador d'entorn i host (`SIF_ENV`, hostname, DB `DATABASE()` sense secrets); SHA desplegat / manifest real.
2. Schema preflight de només lectura (`factura_documents`, `document_job`, `fiscal_document_access`, FK/index i permisos), amb `sif_dev`/PRE de **prova autoritzada**, no dades productives.
3. Flag de canal INTRANET i signed path/host exactes, ID d'actor sintètic i permisos FULL/MINIMAL; **no copiar el secret ni els headers signats a Git**.
4. Una factura de prova ja emesa al SIF amb UUID/NUM_VISIBLE enregistrats de manera redactada; job PDF PENDING→PROCESSING→COMPLETED, hashes iguals.
5. Descàrrega signada amb rol FULL, bytes d'HTTP recuperats i hash del document custodiat igual; auditoria `ALLOWED` registrada abans de resposta.
6. Denegacions amb MINIMAL, ID incorrecte, CREATED, hash alterat, absència, replay; cada denegació esperada sense lliurament de bytes.
7. Rasterització del PDF final descarregat i readback QR independent amb URL esperada provinent del snapshot SIF, identificant versió, pàgina i mida real.
8. Si es prova un crash, fer-ho **només en TEST sintètic autoritzat**, mai matant processos productius o alterant factures reals.
9. Exports de logs redactats (cap PII, DNI, IBAN, HMAC, token, PDF fiscal real). Actor validador, data, resultats PASS/FAIL, evidències en ubicació privada.
10. Registre explícit de `GO/NO-GO` operatiu, diferenciat de fusió de codi o de documentació. Sense acta, estat **NO VERIFICAT**.

## 5. Criteris d'acceptació i decisions de tancament

**AC-01** PDF generat sobre snapshot verificat, sense mutació de `factura`/registre fiscal.  
**AC-02** `document_job` idempotent i recuperable sense perdre bytes.  
**AC-03** només PDF READY/ARCHIVED i scope FULL, amb HMAC, replay i ID canònic.  
**AC-04** document privat hash-verificat i auditoria durable abans de cada lliurament.  
**AC-05** errors/denegacions fail-closed i `no-store`.  
**AC-06** PDF final amb QR llegible independentment en la versió real de l'entorn.  
**AC-07** UI no ofereix descàrrega d'un document no publicat.  
**AC-08** rutes legacy no regeneren factures.  
**AC-09** traça de configuració/DDL/cron/flags del hosting i regressions de navegador.  
**AC-10** compliment fiscal global (mode SIF i versió/declaració responsable), validat pel seu front.

**Estat actual:** AC-01..05, 07..08 tenen evidències locals/aïllades, AC-06 només prova local amb vuit PDFs, AC-09/10 **sense acta d'entorn**; **F36** requereix prova de modalitat/gating del productor. Per tant no afirmar acceptació operativa.

**Documents relacionats:** [11 — API](11-contracte-api-hmac-i-errors-2026-10-29.md) · [13 — runbook](13-runbook-operatiu-i-recuperacio-2026-10-29.md) · [14 — matriu fiscal](14-tracabilitat-fiscal-sif-2026-10-29.md).

## 6. Correcció de qualificació: F06/F07 no acrediten ubicació normativa del QR

**29/10/2026:** els resultats locals de `F06` i `F07` continuen sent PASS de **generació i lectura òptica**, però **no són PASS de conformitat global de posició del QR**. `optical.json` conté `tfpdf-F1-MULTI.pdf: qr_page=6/6` i `dompdf-F1-MULTI.pdf: qr_page=5/5`; la [FAQ AEAT de 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html) indica el QR al començament de la primera pàgina.

**Criteri de prova nou separat, pendent de la UC-078:** un PDF multipàgina sintètic ha de contenir **un sol QR a la pàgina 1** i a la posició visible aplicable; fallar si `qr_page > 1`, duplicat o absent, mantenint les comprovacions de hash, URL exacta, 30–40 mm i nivell M. Vegeu els requisits `QR-POS-01..07` a [18 — incidència QR](18-incidencia-qr-primera-pagina-2026-10-29.md), en seguiment a la [issue #1423](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423). Les files F01–F36 no es renumeren ni s'atribueix cap test nou executat.
