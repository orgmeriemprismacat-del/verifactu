# UC-006 · P1 nou — atribució de factura destí i compensació (09/10/2026)

> **ACTUALITZACIÓ del 09/10/2026 (preval sobre la cronologia històrica de més avall):** la correcció de la [PR #312](https://github.com/orgmeriemprismacat-del/verifactu/pull/312), encara **DRAFT i apilada sobre #217**, ja **no accepta cap booleà `$verifiedFiscalReplacement` proporcionat pel caller**. El servei `CourseChangeTargetInvoiceBindingService::bind()` consulta directament `course_change_fiscal_effect` amb `FOR UPDATE` i exigeix `STATUS='VERIFIED'` i `UUID_FACTURA_REEMESA` idèntic a la factura que es vol atribuir. Sense aquest efecte fiscal, només admet reutilitzar una relació `fact_rels` o línia directa `INSCRIPCIO` que **ja pertanyen** al target. **Diff final #312 vs #217: només 2 fitxers** (binder i test), 6 commits d'iteració; `CourseChangeEconomicExecutionService.php` ha quedat idèntic a #217. SHA de prova candidat: `5874606823df6f36a3477f9a88f925ee008541f3`. No s'han executat PHP/MySQL ni E2E.

### Evidència nova de regressió (no executada)

- El test de factura sense atribució comprova **quatre estats**: manca d'efecte fiscal → 409; efecte `PENDING` → 409; `VERIFIED` amb UUID de reemplaçament diferent → 409; `VERIFIED` amb UUID coincident → alta de `fact_rels` i reús idempotent.
- La prova de línia directa preexistent conserva el reús sense exigir `course_change_fiscal_effect`. També es conserva la prova de factura parcial/compartida.
- L'efecte fiscal s'ha de crear per `CourseChangeCommandService::completeFiscal()` amb evidències UC-074/UC-005; la fixture de prova no substitueix la validació terminal real.
- **T006-31:** cap caller pot forçar un bool de «verificat» perquè el paràmetre no existeix; el binder ha de consultar directament la BD i rebutjar `PENDING`, absència d'efecte i UUID equivocat.
- **T006-32:** repetir l'escenari `APPLY_CREDIT` amb substitució fiscal real i concurrència de dos callers sobre el mateix event: zero relacions dobles, mateix saldo i idempotència efectiva.

El text original de la secció «Correcció real a PR #312» descriu les **primeres tres iteracions** i es conserva com a registre històric; els SHA i el booleà d'aquella taula **ja no representen el diff final**.


> **Estat**: troballa de revisió estàtica contrastada, correcció proposada a la [PR #312](https://github.com/orgmeriemprismacat-del/verifactu/pull/312) (DRAFT, apilada sobre la [PR #217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217)). **No provat a MySQL ni integrat en main.** Producció NO VERIFICADA.

## 1. Font original de la troballa

`sif/src/Service/CourseChangeEconomicExecutionService.php` a #217, blob `20c920879653da7abd1eb36ebb72358988fb884e`, mètode `executeCreditCompensation()` L474–565: el servei obté `requestedTargetInvoiceUuid` des de `input['target_invoice_uuid']`. Quan hi ha `course_change_fiscal_effect.UUID_FACTURA_REEMESA`, exigeix que l'UUID aportat coincideixi; **si no n'hi ha**, accepta l'UUID aportat i el passa a `CourseChangeTargetInvoiceBindingService::bind()`.

`sif/src/Service/CourseChangeTargetInvoiceBindingService.php` a #217, blob `0c42333abb3164221cb38aee957b09fa2c6aa617`, `bind()` L16–220: comprova factura `ISSUED`, total i titular, i cerca relació `fact_rels` o línia directa amb target. Si no existeix cap d'aquestes relacions i la factura té una única línia del mateix import, **pot crear `fact_rels` de tipus `COURSE_CHANGE_TARGET`**, malgrat no disposar d'un enllaç inequívoc a l'event / inscripció destí. Total i titular iguals **no són identificador d'operació**. El flux es pot materialitzar per `APPLY_CREDIT` després d'aquesta vinculació.

## 2. Correcció real a PR #312

Branca `fix/uc-006-invoice-provenance-2026-10-09`, nascuda exactament de `#217@92c232a06dbc3f8ca504b4afbc281e79dd043251`, sense sobreescriure #217:

| Fitxer | Modificació | Commit |
|---|---|---|
| `sif/src/Service/CourseChangeTargetInvoiceBindingService.php` | `bind(..., bool $verifiedFiscalReplacement=false)`: si no hi ha `fact_rels` ni línia directa amb target i no hi ha reemplaçament fiscal acreditat pel caller, rebutja abans de crear cap relació | `9b1f4e5228beba846153a6873dfb994b9a9919fc` |
| `sif/src/Service/CourseChangeEconomicExecutionService.php` | només activa aquesta excepció quan s'ha llegit `UUID_FACTURA_REEMESA` des del `course_change_fiscal_effect` del mateix event i s'ha validat que coincideixi l'UUID de l'input | `4c99897e088e1ad6bd85584e3322fbfd137b3f07` |
| `sif/tests/Integration/CourseChangeTargetInvoiceBindingServiceTest.php` | dues proves noves amb fixture MySQL: factura aliena amb mateix titular/import sense vincle → 409, zero `fact_rels`/event; reemplaçament acreditat → relació nova i reintent; línia directa al target → reutilització sense prova fiscal extra | `7ac4de7bbf4590c765da7bd68a659ba3738471d2` |

**Abast restringit:** només 3 fitxers i 3 commits comparats contra head de #217; sense modificar `factura_linia`, API pública, arquitectura original, rutes documentals històriques o altres UC. Un `bool` intern no és per si sol evidència: el caller avaluat a #217 deriva el permís de l'efecte fiscal ja persistit. Aquest contracte requereix revisió per si apareixen altres callers.

## 3. Proves i evidències

- Revisió del diff i del runner de #217: `sif/tests/run-uc006-tests.php` ja inclou la classe `CourseChangeTargetInvoiceBindingServiceTest`. Les dues noves proves no necessiten modificar el runner.
- PR #312 ha generat execucions CI genèriques per `7ac4de7b...` (`SIF checks`, `SIF PHP MySQL tests`, `UC-004 SIF secure flow checks`), però són `completed/failure` i els jobs reporten `steps=null`; no hi ha resultat PHP/MySQL atribuïble al nou codi. **El workflow dirigit `UC-006 SIF economic flow checks` de `.github/workflows/uc006-sif-checks.yml` està limitat a `pull_request.branches: main`; no es dispara automàticament per una PR apilada sobre `audit/uc-006-reconciliada-2026-10-08`.**
- L'entorn de treball local no té una còpia de checkout privada i la consulta remota sense autenticació de git no pot resoldre `github.com`; per tant, no es pot executar una suite local sobre l'arbre complet en aquest avanç.
- El codi és una **candidata de correcció**, no prova d'èxit ni evidència de desplegament.

## 4. Gates d'acceptació nous

- **T006-19**: factura `ISSUED` del mateix NIF i import però sense relació a destí ni substitució fiscal: rebutjar `target_invoice_uuid` sense escrits.
- **T006-20**: factura reemesa, `course_change_fiscal_effect.STATUS=VERIFIED` i evidències terminals UC-005/074 correctes: crear només `fact_rels` / `fact_rels_context`, sense alterar `factura_linia`.
- **T006-21**: factura prèviament atribuïda a destí: idempotència i cap nou `fact_rels`.
- **T006-22**: revalidació completa `CourseChangeCommandServiceTest`, `CourseChangeTargetInvoiceBindingServiceTest`, suite SIF i concurrència amb MySQL; cap acceptació basada només en els tests definits.
- **T006-23**: confirmar que altres callers interns de `bind()` no poden activar el permís de vinculació sense evidència fiscal fiable; inspeccionar el certificat/registre de l'efecte.
- **T006-24**: en la reconciliació de #217 amb #223/#234, mantenir aquesta correcció sense cherry-pick accidental del lot divergent.

**Decisió:** PR #312 segueix **DRAFT** i no s'integra fins a proves i revisió del contracte fiscal. La PR #303 documenta aquesta peça separadament i no modifica el runtime.
