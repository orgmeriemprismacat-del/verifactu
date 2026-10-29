# UC-107 · PROVES DIFERIDES — FER QUAN S'HAGI ACABAT TOT EL DESENVOLUPAMENT

> **ACTUALITZACIÓ D'ESTAT DE CODI (17/10/2026):** les PR [#1088](https://github.com/orgmeriemprismacat-del/verifactu/pull/1088), [#1095](https://github.com/orgmeriemprismacat-del/verifactu/pull/1095), [#1100](https://github.com/orgmeriemprismacat-del/verifactu/pull/1100), [#1103](https://github.com/orgmeriemprismacat-del/verifactu/pull/1103) i [#1107](https://github.com/orgmeriemprismacat-del/verifactu/pull/1107) **JA ESTAN FUSIONADES a `main@351da1106a574a1b342a66ea3291dc6c49d17500`**. Queda **SUPERADA PER aquest tall** la nota històrica inferior que encara situa #1088 només en branca. [Dossier UC107/26 amb SHAs i límits](../../04-casos-us/UC-107/26-consolidacio-cinc-integracions-main-2026-10-17.md). L'ajornament **NO S'HA AIXECAT**: els 17 casos `UC107-FIN-01..17` continuen íntegrament **PENDENT · FINAL / NO EXECUTATS**; només consten proves focals offline separades, sense certificar MySQL real, CI verda, HTTP/Moodle, SMTP, Redsys/AEAT, deploy, DDL ni flags.


> **Revalidació de codi del 17/10/2026 — sense aixecar l'ajornament:** a `main` s'han integrat els escriptors canònics CURS/USOC/TALLER/PACK/GRUP amb mutex i rebuts (#1008, #1056), el portal UC106/107 (#1054), el preflight Moodle InnoDB (#1055) i el guard estàtic (#1080). **SUPERADA PARCIALMENT PER aquests merges** qualsevol lectura històrica d'aquesta matriu que doni els cinc escriptors com a absents; l'alta de canvi de curs des de la Intranet (UC-006), REGAL/AMICS (aparcats) i els altres canals no queden automàticament validats. La columna de les **17 proves FIN continua íntegrament PENDENT · FINAL**. Una prova focal del protocol HMAC sobre blobs exactes, **15 PASS / 0 FAIL** en PHP offline, està documentada a [UC107/21](../../04-casos-us/UC-107/21-broker-hmac-secret-no-blanc-2026-10-17.md) i **no es compta com a FIN-01..17**. L'enduriment HMAC roman **en branca** fins que s'autoritzi la seva integració, sense cap configuració o execució MySQL.


**ESTAT DEL PAQUET:** PENDENT D'EXECUCIÓ · AJORNAT EXPRESSAMENT A PETICIÓ DE LA RESPONSABLE (16/10/2026).

**NO executar-les ara.** Aquest document és la **llista de proves que haurà de fer l'equip al final del desenvolupament** de tots els circuits WEB–PAY/SIF–INTRANET afectats. Es pot continuar implementant sense presentar cada test d'entorn no executat com una decisió funcional pendent. El fet d'ajornar-les **no acredita GO, no autoritza desplegar ni activa pagaments reals**.

**Regla funcional JA RATIFICADA:** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md), mateix `DNI+CURS+ANY+MES` i `INSC CURS IN ('0','1')`. Inclou alta amb pagament pendent; cap caducitat automàtica acadèmica. Els estats diferents de `0/1` no compten com a duplicat per la consulta original.

## Requisits previs per executar aquest paquet FINAL

- [ ] Desenvolupament dels escriptors WEB/INTRANET pertinents complet i reconciliat entre #900, #937 i els altres fronts, amb un únic propietari del fitxer compartit.
- [ ] Mateixa política original `DNI, CURS, ANY, MES, INSC CURS=0/1` aplicada al servidor, dins de la frontera transaccional, no només a AJAX/JS.
- [ ] Ambients de prova i BD WEB correctament separats (web_dev/web_pre), backups i dades 100% sintètiques; MySQL 8/InnoDB i logs restringits, sense connexió DEV→PAY/BD PROD.
- [ ] Correus de prova controlats, Redsys sandbox, facturació i AEAT segons el gate de cada entorn; sense diners reals ni missatges a destinataris reals.
- [ ] CI amb passos efectivament executats i entorns preparats; un workflow en FAIL amb `steps=[]` no equival a una prova de codi executada.

## Matriu de PROVES FINALS PENDENTS — no executades

| ID | Prova que cal fer al FINAL del desenvolupament | Resultat esperat | Estat |
|---|---|---|---|
| UC107-FIN-01 | Dues peticions simultànies, mateix DNI/curs/any/mes, `INSC CURS=0`, dues sessions reals MySQL 8 | **Una única matrícula** i cap segon IDPAG, correu ni nou efecte econòmic | PENDENT · FINAL |
| UC107-FIN-02 | Repetició de l'alta amb una matrícula `INSC CURS=1` ja creada | Detectar duplicat; no duplicar matrícula ni descompte/pagament | PENDENT · FINAL |
| UC107-FIN-03 | Matrícula `0` impagada, checkout Redsys abandonat o intenció caducada; alumne torna a provar | La matrícula original es conserva, sense caducitat automàtica ni nova IDPAG; recuperar/identificar estat sense revelar dades a tercers | PENDENT · FINAL |
| UC107-FIN-04 | Mateix alumne i curs en `ANY/MES` diferents | Nova edició no és duplicat de la precedent (sempre subjecta a validacions d'alta) | PENDENT · FINAL |
| UC107-FIN-05 | Mateix correu però diferents DNI legítims; o grup amb diversos DNI i mateix IDPAG | No barrejar persones ni crear falsa duplicitat per correu/IDPAG | PENDENT · FINAL |
| UC107-FIN-06 | Només files antigues amb `INSC CURS=D`, `M` o altres valors diferents de 0/1 | La consulta històrica no les considera duplicats; resta de validacions acadèmiques segueix vigent | PENDENT · FINAL |
| UC107-FIN-07 | Fila `D/M` i fila `0/1` de la mateixa clau; una petició repetida | La fila activa `0/1` bloqueja, encara que n'hi hagi una altra de baixa | PENDENT · FINAL |
| UC107-FIN-08 | Dues connexions: timeout de `GET_LOCK`, error a `IS_USED_LOCK`, canvi de connexió/BD i reentrada de lock | Falla tancat, sense INSERT/correu ni "èxit" fals; schema WEB correcte en el hash | PENDENT · FINAL |
| UC107-FIN-09 | Fallada SMTP abans d'INSERT, error de COMMIT, caiguda de connexió o error simultani de `RELEASE_LOCK` | Estat incert/reconciliació explícita, no nova alta automàtica ni reenviament cec | PENDENT · FINAL |
| UC107-FIN-10 | Reintent després de matrícula confirmada, amb diferent `DS_ORDER` i/o nova sessió del navegador | Mateix expedient acadèmic; cap nova factura, CHARGE, pagament o intenció contradictòria | PENDENT · FINAL |
| UC107-FIN-11 | Duples de callbacks Redsys sandbox, callbacks tardans i pagament manual repetit | Ledger econòmic i emissió fiscal idempotents per claus pròpies, sense doble càrrec ni factura | PENDENT · FINAL |
| UC107-FIN-12 | Compra amb PACK/GRUP, canvis de curs, TALLER, afiliat/USOC, importació i alta des de INTRANET | La protecció s'aplica quan pertoqui sense perdre variacions legítimes (persones, edicions i IDPAG compartit) | PENDENT · FINAL |
| UC107-FIN-13 | UC-018 REGAL quan es reprengui l'àmbit aparcat: un codi dos reintents / dos codis una persona mateix curs/edició | Reutilització segura, cap doble matrícula; no alterar cobrament ni factura original de regal | PENDENT · FINAL |
| UC107-FIN-14 | Petició de precheck des de navegador/no titular, DNI en GET/logs, resposta 400/405/503 i caché | No exposar ID_INSC ni matrícula d'un tercer; no filtrar PII en URL o errors; tots els clients gestionen fallades | PENDENT · FINAL |
| UC107-FIN-15 | Dues matrícules històriques i un cobrament real / dues matrícules i dos cobraments reals | Diagnòstic/reconciliació, preservar tots els fets bancaris; cap correcció automàtica fiscal | PENDENT · FINAL |
| UC107-FIN-16 | Regressió sobre els scripts PHP/V8 de la PR #937 i proves d'API amb el codi final integrat | Sintaxi, unitàries, mocks i contracts PASS **sobre HEAD exacte integrat**, no sobre branques obsoletes | PENDENT · FINAL |
| UC107-FIN-17 | E2E complet WEB→PAY/SIF→INTRANET amb Redsys sandbox i correus redirigits | Alta única, recuperació coherent, notificació única quan correspongui, factura/pagament/QR/traça fiscal consistents | PENDENT · FINAL |

## Registre de resultats quan s'executin (més endavant)

Per cada `UC107-FIN-XX` guardar: entorn, data/hora, `main` SHA exacte, scripts/versionats executats, captures/IDs **sintètics** o pseudonimitzats, resultat observat, resultat esperat, PASS/FAIL, incidència vinculada i persona validadora. Mai publicar DNI reals, credencials, documents bancaris, tokens o logs SMTP amb PII.

**No confondre amb proves ja executades abans:** en revisions anteriors de la PR #937 es van fer proves PHP offline (fins a 115 assercions sobre el HEAD llavors) i V8 sintètic (65), però **no són proves de la integració final**. Els nous canvis d'UC-107 i les proves finals d'aquesta llista encara no s'han executat; queda expressament programat fer-les quan acabi tot el desenvolupament.

**Estat funcional de UC-107 independent:** predicat de duplicat **ACORDAT**; connexió del mutex a tots els escriptors **PENDENT DE DESENVOLUPAMENT**, no per manca de decisió; validació d'entorn i E2E **PENDENT · PROVES FINALS**; desplegament **NO AUTORITZAT**.

## Addenda de codi del 17/10/2026 — UC107/19 (NO EXECUTAR ARA)

En la fase final, estendre **UC107-FIN-09/12/16** amb els negatius
de `documentacio/04-casos-us/UC-107/19-lligam-rebut-identitat-i-ack-batch-2026-10-17.md`:
ID_INSC aliè a la matrícula, IDPAG aliè, dos components PACK/GRUP
amb el mateix ID, un ACK que passa un lastInsertId arbitrari o anterior
i un únic participant amb rebut durador després d'un error abans de
COMMIT. Comprovar que fallen tancat, no generen un nou efecte econòmic
ni un comprovant V2 incorrecte, preserven el journal/review i no
alliberen com a èxit un lot incomplet. Els tests sintètics
`uc107_attempt_receipt_offline_test.php` i
`uc107_batch_receipt_offline_test.php` incorporen negatives
preparades però **NO EXECUTADES**. Les 17 proves originals
continuen pendents de la validació de final de desenvolupament.

## Addenda del 17/10/2026 — reconciliació manual, encara diferida

Ampliar **UC107-FIN-09, UC107-FIN-15 i UC107-FIN-16** amb
la verificació del CLI `web/scripts/reconcile-uc107-receipt.php`
i el contracte `web/tests/uc107_operator_abort_contract_test.cjs`
**només al final del desenvolupament**:
- `STARTED` amb IDPAG NULL i `ID_RESERVED` amb IDPAG
  enter positiu, sense ID_INSC ni RETURN_TOKEN,
  davant estats corruptes i tokens ja emesos;
- rebut rellegit `FOR UPDATE` amb ACADEMIC_KEY
  diferent de GET_LOCK; lock absent/aliè; target
  DEV/PRE, sense connexió persistent ni PROD;
- segon rebut UC107 amb mateixa clau i altra
  IDPAG que apunta a matrícula activa 0/1;
- `--commit-abort` només després d'autorització
  de l'operador, verificació econòmica/SMTP i
  coincidència exacta de la fila al `UPDATE`;
- script que no projecta ni imprimeix el bearer.

**NO EXECUTAR ARA**. No provar `--commit-abort`
sobre dades reals sense revisió, còpia de
seguretat, autorització explícita i entorn
aïllat. Cap resultat PASS natiu/E2E s'ha
registrat en aquest lot.

## Addenda — evidència independent UC106 abans d'una reconciliació UC107

Quan es facin al final `UC107-FIN-09`,
`UC107-FIN-15` i `UC107-FIN-16`, incloure
els negatius següents **sense executar-los ara**:
- `STARTED/ID_RESERVED` individual amb
  `course_enrollment_attempt_journal` absent,
  MyISAM o amb incidència `REVIEW_REQUIRED`;
- journal UC106 amb `IDPAG` exacte de la petició
  o `ID_INSC` que apunta a una matrícula 0/1
  encara vigent; comprovar **denegació de
  --commit-abort** sense efectes ni PII;
- journal històric PERSISTED de matrícula D/M
  amb `IDPAG` diferent: no convertir-lo
  automàticament en una nova duplicitat;
- segon receipt UC107 no retirat sense
  `IDPAG` ni matrícula; producte PACK/GRUP
  amb diversos membres; denegar l'avortament
  d'un únic component;
- consulta 10 de
  `UC107_RECEIPT_INTEGRITY_READ_ONLY.sql`
  quan ambdues DDL UC106/UC107 estiguin
  instal·lades en entorn aïllat;
- verificar que `RETURN_TOKEN` i
  `RESOLUTION_JSON` només es consulten
  per nul·litat, mai com a contingut.

Cap `UC107-FIN` ha estat reclassificada
a PASS. L'operador ha de revisar manualment
els registres acadèmics, UC106, SMTP,
Redsys i PAY/SIF abans d'autoritzar
una operació d'avortament.

## Addenda final · caiguda entre checkpoint UC106 i rebut UC107

Afegir als escenaris `UC107-FIN-09`,
`UC107-FIN-15` i `UC107-FIN-16`
**quan acabi el desenvolupament**:
l'UC106 journal queda `STARTED` amb
IDPAG reservat, però el rebut UC107 encara
`STARTED` amb IDPAG NULL (caiguda de
la sessió després del checkpoint UC106
i abans del rebut). Esperat: cap
`--commit-abort` autoritzat, consulta
diagnòstica 10 informativa, cap reintent
automàtic ni reenviament SMTP.
Comprovar també UC106 `STARTED`
sense IDPAG, `REVIEW_REQUIRED` sense
IDPAG, i `PERSISTED` històric D/M
amb IDPAG diferent.
**NO EXECUTAR ARA.**

## Addenda final de preflight d'esquema

Abans d'UC107-FIN-01/08/09, verificar
sobre la **BD WEB seleccionada** amb
consultes de metadades de només lectura:
`inscripcions`, `uc107_enrollment_receipt`
i `course_enrollment_attempt_journal` estan
totes en InnoDB. El DDL històric
`web/database/bootstrap/web_dev_2026-10-10.sql`
encara descriu `inscripcions` MyISAM;
`schema-next/web_dev_greenfield_2026-10-10.sql`
la descriu InnoDB. La DDL versionada no
és evidència de l'entorn real.
**No executar migracions ni proves ara.**

## Preflight específic UC-107 — pendent de l'equip DEV/PRE

Abans d'`UC107-FIN-01..17`, un operador podrà executar
`php web/scripts/preflight-uc107-readonly.php`
en un entorn WEB-DEV/PRE aïllat, després de validar
secrets i connexions del hosting, sense activar flags ni
aplicar cap DDL. Guardar només el JSON de booleans,
amb HEAD del codi i entorn. Verificar que les quatre
taules essencials són InnoDB, que hi ha la clau primària
de `REQUEST_HASH` i `ATTEMPT_ID`, i que el comptador
`idpag_sequence` s'ha inicialitzat.
La comprovació d'imports / màxim IDPAG continua sent
responsabilitat del preflight d'UC-014; la titularitat
Moodle i el journal d'auditoria V2 es validen
separadament segons #1054/#1055.
**NO EXECUTAR EN AQUESTA FASE.**

La comprovació de metadades UC107 inclou també les claus
úniques de `REQUEST_HASH` per al reissue V2 i
`ENROLLMENT_ID` per al binding Moodle, a més
de les columnes de verificació. Un flag de recuperació
OFF no és evidència que les taules estiguin preparades;
cal verificar-les abans de qualsevol cutover autoritzat.
**Pendent de proves finals, no executar ara.**
