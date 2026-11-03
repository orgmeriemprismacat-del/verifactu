# UC-011 · C36 · Integració tècnica fiscal + read-model + validació privada

**Data:** 03/11/2026. **Estat: CANDIDATA DRAFT / NO-GO material i d'implantació.**  
PR integrada: #1515, base C36 #1441 `a264c74c20862b86b93b5b8c4215aa0ca3b683c1`. 
Cap canvi a `main`, cap DML/DDL de SIF real i cap activació.

## Composició real de codi

La branca #1515 ja contenia l'handoff de la consulta econòmica #1440 i el preflight estricte de #1432. Aquesta continuació incorpora **selectivament** el circuit d'importació històrica funcional de la font propietària #870:

- El mateix `HistoricalInvoiceMigrationService`, `HistoricalInvoiceMigrationRepository`, `HistoricalInvoicePayloadBuilder`, `HistoricalInvoiceLegacyPayloadAdapter` i `HistoricalInvoiceMigrationPreflight` revisats.
- Precisió exacta `HistoricalInvoiceDecimal`; no arrodonir floats per fabricar imports ni idempotència.
- `HistoricalRectificationEvidence`, `HistoricalInvoiceRectificationLinkRepository` i custòdia documental amb bytes verificats separadament. Cap R sense mode/motiu/original aprovat, cap document falsament `ARCHIVED`.
- `HistoricalInvoiceLegacyCoverageRepository`, `HistoricalInvoiceLegacyBatchIndex`, `HistoricalInvoiceStrictCount`, `HistoricalInvoicePrivateInputGuard`, `HistoricalInvoicePreviewSummary` i CLIs originals. `process-historical-invoice-migration.php` limita explícitament escriptura a `sif_dev` sota confirmació; això **no és autorització de l'operador**.
- Previews, consulta d'R i llinatge, reconciliació amb destí, diagnòstics SQL SELECT-only i proves negatives PHP/Python sense dades personals publicades.

Auditoria comparativa contra les **fonts actuals de #870** feta al repositori GitHub:

| Àmbit | Comparació |
| --- | --- |
| Serveis històrics | 18/19 blobs exactes; **1 preflight diferent expressament** (versió integrada de #1432 que utilitza `MigrationReadOnlyPdo`) |
| Repositoris històrics | 3/3 exactes |
| Scripts/CLI històrics | 13/13 exactes |
| Tests PHP UC011 | 32/35 exactes; 3 fixtures pròpies de la base integradora, comprovades com a adaptacions/supersets |
| Diagnòstics SIF | 14/14 exactes |
| Diagnòstics GESTIO | 3/3 exactes |
| Generadors/verificadors Python de revisió | 4/4 exactes |
| Proves Python de la font propietària | 12/12 exactes |

No s'ha copiat el `HistoricalInvoiceLegacyCoveragePreflight` del propietari per damunt de la integració C23/C36, ni s'ha substituït `MigrationRunner`, cap SQL canònic, ledger, hash o emissor. Les tres fixtures diferents són `run-uc011-coverage-inspect-fake-pdo.php`, `run-uc011-migration-gate-tests.php` i `run-uc011-preflight-state-tests.php`; l'últim parell preserva adaptacions del lector/SQLSTATE.

## Execució local real acreditada d'aquest increment

- PHP 8.4.24, amb còpies dels **blobs Git byte-idèntics**, i comprovació `git hash-object` de les fonts, test i autoload: `run-uc011-exact-decimal-pure.php` **43/43 PASS**; `run-uc011-rectification-evidence-pure.php` **24/24 PASS**. Total **67 comprovacions PHP**. Aquest és un *subset* aïllat, sense BD.
- Nou verificador `scripts/migration/verify_uc011_final_review_bundle.py`: **blob Git idèntic** al codi executat en Python; nou test `scripts/migration/tests/test_verify_uc011_final_review_bundle.py`: **9/9 unittest sintètics PASS**, blob idèntic. Inclou falses afirmacions d'autorització, banc, identitat, recompte, duplicats i pin equivocat.
- Lectura i comprovació reals sobre el **paquet privat de llistes finals i el JSON privat d'identitats**, conservats fora de Git, amb dos SHA-256 externs exigits: `integrity=PASS`, `status=REVIEW_REQUIRED`, `ready_for_import=false`, **exit 2 deliberat**. Vuit comprovacions locals addicionals amb mutacions sobre bytes privats o reconstruïts han fallat tancat com s'esperava; no es compten dins dels 9 tests versionats.

**Límit inequívoc:** cap suite MySQL8 de UC011 fiscal completa executada en aquest increment, ni els 146 PHP del read-model reexecutats en aquesta candidata final. Els 146 PASS previs pertanyen al subconjunt #1440/C35 de blobs idèntics. L'entorn local disposa de PHP, però no de `pdo_mysql`, `mysqld` ni una connexió autoritzada al SIF real. El 4/4 MySQL C36 de #1441 és sobre els executors DDL sintètics i **no acredita** una importació fiscal UC011.

## Estat agregat del paquet privat del 28/10

| Població | Confirmat per integritat privada | Decisió |
| --- | ---: | --- |
| Documents fiscals GESTIO originals | 64.472 | No importació automàtica |
| Orígens històrics SIF ja vinculats | 63.977 | Conservar i no reemetre |
| Rectificatives R desvinculades | 293: 275 amb 1 candidat, 17 amb múltiples, 1 emissor pendent | Revisió fiscal independent de totes |
| Factures A desvinculades | 202: 121 SL excloses, 81 no-SL | 81 requereixen revisió, SL excloses |
| CHARGE confirmats sense origen alumne | 49 | Reconciliats internament en factura, **0** proves externes de banc/atribució |
| Discrepàncies de dates | 5 | No corregir automàticament |
| Àlies de numeració D vinculats | 17 | Ja vinculats; prohibida la duplicació |
| Coincidència només de número | 1 | No és prova d'identitat |
| Identitats d'inscripció no qualificades | 81: 54 buides, 18 curtes, 4 amb espai interior, 5 no ASCII | Revisió administrativa independent |

**Privadesa:** mai incorporar els fitxers ZIP/JSON privats, els UUID/ID tècnics, empremtes dels dumps, NIF o rutes privades al repositori. El resultat versionat és únicament agregat i no afirma identitats ni cobraments resolts.

## Ús de la verificació offline

```sh
python scripts/migration/tests/test_verify_uc011_final_review_bundle.py
python scripts/migration/verify_uc011_final_review_bundle.py \
  --bundle=/ruta/privada/uc011_review_worklists_final.zip \
  --identities=/ruta/privada/uc011_private_identity_worklist.json \
  --expected-bundle-sha256=<SHA_EXTERNA_REVISADA> \
  --expected-identity-sha256=<SHA_EXTERNA_REVISADA>
```

El procés retorna **exit 2** fins i tot quan valida el paquet: *els comptes tècnics no autoritzen importació*. Cal executar-lo fora del checkout, del webroot i amb els SHA aprovats separadament.

## GO restant: bloquejos que no pot resoldre automàticament el codi

1. Aprovar materialment les 293 R, 81 A no-SL i originals, una per una, amb custodis de bytes, mode/motiu de rectificació i referència de procedència.
2. Identificar i justificar les 49 imputacions des de la font bancària, resoldre les 81 identitats i les cinc dates. Sense generar cobraments ni deutes ficticis.
3. Obtenir snapshots frescos i coherents de GESTIO/SIF/WEB/INTRA amb origen i server UUID, i preflight en un laboratori MySQL8 descartable sobre el C36 combinat (claims, DDL, replay, rollback i postflight).
4. Repassar el `main` vigent i els bloquejos d'ACL/FK/UC090 abans de fusionar les continuacions estructurals i funcionals.
5. Autorització expressa separada de l'operador fiscal i de desplegament. Fins llavors **DRAFT / NO-GO**, cap escriptura a DEV/PRE/PROD.

Aquesta evidència tanca la **composició selectiva del codi propietari** i la **verificació estructural de worklists privades**, però **no certifica una migració material aplicada ni la conclusió fiscal de la UC011**.
