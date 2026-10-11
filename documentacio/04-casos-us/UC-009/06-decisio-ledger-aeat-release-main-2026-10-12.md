# DEC-AEAT-UC009-2026-10-12-01 — destí del ledger i conciliació vinculada al release

**Estat:** decisió d'implementació aprovada; codi portat a branca de consolidació. **No equival a desplegament ni a qualificació de producció.**

**Base de reconciliació:** `main@5dd50b55f2926b7142ef2780cd04bfedf3c3749b` (2026-10-12, abans de consolidar).
**Fonts:** [#313](https://github.com/orgmeriemprismacat-del/verifactu/pull/313), [#316](https://github.com/orgmeriemprismacat-del/verifactu/pull/316) i [#324](https://github.com/orgmeriemprismacat-del/verifactu/pull/324). S'han portat els hunks sobre els fitxers del main actual; no es fusionen de manera cega les branques apilades.

## Decisió invariant

- `aeat_submission_attempt.ENVIRONMENT` representa el **destí fiscal** de l'enviament: `preproduction` només amb l'endpoint AEAT TEST; `production` només amb l'endpoint AEAT PROD.
- `RELEASE_ID` és obligatori i vàlid per `production`, i nul per `preproduction`. No es deriva un destí de `SIF_ENV` sol: cal contrastar mode, endpoint, autorització de release i transport real.
- `SoapTransport::submissionLedgerContext()` proporciona el destí al worker; la construcció de `SerialWorker` rebutja desajustos abans d'adquirir locks o escriure intents. El worker CLI exigeix mode i endpoint canònics, preflight, esquema migrat i exclusió F3.
- L'evidència privada escriu destí, mode de transport (`test`/`production`), URL completa de l'endpoint i release. La conciliació de `UNCERTAIN` compara aquests valors amb el ledger, l'XML immutable, els identificadors i l'ancoratge SHA-256/HTTP 200. Qualsevol desajust manté l'intent en revisió: mai no es reenvia implícitament ni es converteix en `SENT`.
- La conciliació de resultat terminal persistit només accepta un intent amb destí/release coherents, `ENDPOINT_CODE=AEAT_WORKER` i resposta ancorada; aquesta ruta utilitza el resultat remot ja persistit. **No substitueix** una verificació del bundle d'evidència a disc: per a `UNCERTAIN` s'ha d'usar `reconcile_evidence`.
- El read model d'operacions mostra `ENVIRONMENT` i `RELEASE_ID` sense donar rutes privades. El preflight API exposa `required_checks` i només `ready=true` quan passen els checks de configuració, schema i àmbit fiscal.

## Migració i historicitat

La migració additiva `2026_10_08_000001_add_aeat_attempt_release_id.sql` crea `RELEASE_ID VARCHAR(128) NULL` i índex per entorn/release. **No s'actualitzen a cegues intents antics** marcats `preproduction`: la destinació real d'un intent històric només es pot acreditar per evidència privada o comprovació operativa, mai inferir-la de l'entorn actual. Intents antics sense el contracte complet no han de superar la reconciliació estricta; conservar-los per auditoria.

## Verificació abans de fusionar/desplegar

- `php sif/tests/run-uc009-ledger-pure.php` i `php sif/tests/run-uc009-tests.php` sobre MySQL 8 de proves aïllat; lint PHP dels fitxers portats, migració real sobre còpia de `sif_test` i `MigrationRunner::inspect()`.
- Casos positius i negatius: AEAT TEST/PROD, manca de release PROD, release contradictori, mode incorrecte, endpoint no canònic, canal incorrecte, hash/XML no coincident, manca d'ancoratge HTTP 200, preflight schema/F3 incomplets, recuperació sense reenviament.
- La validació real de preproducció, el certificat/fitxers privats i l'autorització explícita continuen sent requisits previs; **PROD NO-GO** fins a evidència verificable i aprovació.

**Evidència de la preparació:** hunks de les tres PR aplicats amb coincidència de context sobre la base exacta indicada; això **no** és execució de proves PHP/MySQL ni proves AEAT reals. Si GitHub Actions retorna `steps=null`, classificar com **infraestructura sense prova funcional**, mai com PASS.
