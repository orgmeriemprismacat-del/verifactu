# UC-011 — Identitat canònica d'inscripció i vincles SIF/lifecycle (29/10/2026)

**Propietari:** PR #870. **Base revisada:** `main@bb95be488c51ab96be01252af434f083fad696b6`; `#870@d88f5a07b5ce36810b39fa2a2176a17019461b19`. La PR #1410 és propietària exclusiva dels DDL, claims, reconciliació i ordre executiu de migració; aquesta millora només modifica una projecció temporal **read-only**.

## Defecte reproduït

L'export CSV pot expressar un `ID` tècnic com `00011` i el SIF `fact_rels.SOURCE_ID` com `11` (o a l'inrevés). El preflight ja considerava iguals ambdós valors i detectava duplicats, però el processador posterior indexava `$relationsByEnrollment[$r['SOURCE_ID']]` i cercava `$relationsByEnrollment[$r['ID']]` amb les **cadenes originals**. En PHP les claus associatives `'00011'` i `11` no es consideren la mateixa clau. Resultat: una assignació SIF realment existent no apareixia a la projecció de l'alumne i produïa una falsa absència de cobrament. La mateixa dissonància afectava l'índex d'esdeveniments lifecycle.

Un altre cas era una relació `INSCRIPCIO/ORIGIN` a una ID **absent del snapshot complet GESTIO**, que fins ara es descartava silenciosament: una conciliació no pot donar per verificat un export amb línies d'origen perdudes. La comprovació de corrupció podia ser posterior a la creació del directori de sortida.

## Implementació en el flux propietari

1. `HistoricalStudentHistorySourcePreflight::canonicalId()` fa pública la mateixa validació exacta d'ID positiva del preflight i la utilitza tant al primer recorregut com al processament real. No elimina la detecció global de duplicats `00011/11`.
2. `requireKnownId($sourceId, $sourceIds)` comprova que qualsevol vincle `INSCRIPCIO/ORIGIN` i font d'esdeveniment lifecycle tenen una inscripció original al conjunt íntegre. Retorna l'ID numèrica canònica o el codi sanititzat `ORPHAN_SOURCE_ENROLLMENT_LINK`. **No genera relacions substitutives, no distribueix diners i no inventa pagaments.**
3. El primer escaneig de `inscriptions.csv` conserva en memòria únicament un conjunt d'IDs tècnics i torna a comprovar el SHA-256 de la font. El segon escaneig normalitza `r['ID']` abans de crear la clau de l'alumne, cercar `fact_rels` i agrupar lifecycle.
4. L'indexador SIF normalitza el `SOURCE_ID` abans de construir tant `relationsByEnrollment` com el subconjunt `relationsByInvoice`. L'indexador lifecycle conserva la mateixa identitat canònica.
5. `--write-private` ja **no crea el directori de sortida abans de validar els vincles originals, les factures, pagaments i els orígens lifecycle**. Un error relacional global resulta en sortida no autoritativa buida, no en un lot parcial. Això no és una promesa de snapshot congelat durant tota l'execució: altres anomalies de càlcul més tardanes continuen requerint QA.
6. No es modifica `gestio.inscripcions` original ni `sif.fact_rels`; la normalització és només de claus en memòria. Els vincles de grup històric `HISTORIC_WEB_FACTURES` no es converteixen en vincles individuals.

## Regressions i evidència

El runner real `sif/tests/run-uc011-student-source-preflight-no-db.php` s'ha ampliat de 17 a **22 casos**: `00011` vs `11`, conserva IDs de 18 dígits, resol orígens SIF normalitzats i rebutja els que no figuren al snapshot. **Executats amb PHP CLI 8.4.24, 22/22 PASS × 3 execucions = 66 PASS / 0 FAIL, `php -l` dels dos fitxers PASS**. Blobs exactes de la classe i suite local comparats amb GitHub: `9e4a0b9cd2cb136bdca6784432dc10acf4565112` i `7baf52c0d854fdbfd648fff1af19e9464acdce23`, autoloader `90a706911186688d3f4e81cdcd3ef137dddadbd8`.

Quatre regressions **versionades però no executades sobre el CLI integral** a `sif/tests/run-uc011-student-economic-batch-no-db.php`: ID legacy `00011` amb assignació de 80 €, `fact_rels.SOURCE_ID=00011` amb la mateixa assignació, vincle SIF orfe i font lifecycle orfe sense crear directori de sortida. El runner integral té **28 escenaris versionats**, però cap resultat PASS de 28/28 està acreditat.

[Acta JSON de proves aïllades](../../05-proves-i-evidencies/UC-011/2026-10-29-source-id-normalization-66-checks.json).

## Límits de validació / estat

**IMPLEMENTAT I PROVAT en classe aïllada:** canonicitat i verificació de pertinència d'IDs. **IMPLEMENTAT en branca, NO PROVAT E2E:** recorregut del processador global. **PENDENT / NO-GO:** validació de snapshots/exports reals i MySQL8, conciliació de les rectificatives, imports sense prova fiscal, originals i documents, revisió de les interdependències de #1410, proves de permisos, CI/FTP i integració a `main`. Aquest canvi no crea CHARGE, factures, QR, fiscal_queue ni assentaments AEAT; no és una autorització per migrar.
