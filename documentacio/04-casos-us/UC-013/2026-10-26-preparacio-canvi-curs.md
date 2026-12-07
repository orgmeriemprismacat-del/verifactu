# UC-013 — preparació de canvi de curs connectada al conveni vigent

**Implementat localment i provat en l'abast següent. No és execució fiscal del canvi.**
Continuació autoritzada amb «continua», sobre el mateix baseline `802fb3dc2` i
branca `feat/uc013-intranet-financing-20261026`. Es conserva el treball anterior.

## Contracte aplicat

DEC-FRAC-2026-10-11-04/05, DEC-SIF-2026-10-12,
DEC-USOC-JASOM-SALDOS-2026-10-15-01 i
[DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01](../../../00-control/01-governanca/DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01.md).
No s'aprova cap tarifa real ni s'afegeix una aprovació individual d'afiliació.

La versió històrica guardada a `font223` llegia `descomptes.TIPUS=4` com a
aportació de l'alumne i deduïa la resta del preu original. No és el contracte
actual del conveni. No s'ha restaurat aquest resolver ni els seus mutadors.
El nou lector reutilitza el discriminador integrat: `TIPUS=0`,
`USOC_PAYMENT_MODEL=ENTITY_FINANCING`, curs/any/mes exactes i vigència de
`preu` i `descomptes`. Cal una única tarifa amb evidència de conveni.

Exemple sintètic provat: original 120,00 €, contractual 90,00 €, descompte
comercial 30,00 €, alumne 10,00 € i USOC 80,00 €. L'aportació d'USOC no es
converteix en descompte. Si s'ha seleccionat el supòsit de canvi amb despeses
(codi històric `change_number=4`), aquestes es llegeixen a Intranet segons
les **hores del curs d'origen**, com al resolver conservat. Els altres codis
0–3 no hi afegeixen gestió. Aquesta dada és una selecció del supòsit de canvi,
no un recompte automàtic de canvis ni un import lliure del navegador.

El camp intern històric `target_standard_course_amount` es conserva per
compatibilitat amb el planificador: al nou caller conté el **net contractual**
que es reparteix entre pagadors. `contract_quote` guarda separadament
original, descompte real, net, aportacions, tarifa i referències del conveni.

## Recorregut executable

```mermaid
sequenceDiagram
    participant UI as Intranet · Finançament USOC
    participant Proxy as sifUsoc.php
    participant API as SIF · manage.php
    participant WEB as WEB · tarifa de conveni
    participant SIF as SIF · expedient i checkpoint
    UI->>Proxy: POST amb sessió, origen i CSRF
    Proxy->>API: HMAC amb actor/rols de sessió
    API->>WEB: SELECT curs i tarifa contractual única
    API->>SIF: Llegir factures i fons per pagador
    API-->>UI: Preview i empremta de preus
    UI->>Proxy: Guardar amb request_id i empremta
    Proxy->>API: prepare_course_change
    API->>WEB: Revalidar tarifa del primer intent
    API->>SIF: Bloqueig expedient → REQUESTED immutable
    API-->>UI: Preparació guardada, sense efectes fiscals
```

Accions afegides a l'API signada existent:

- `course_change_preview`: `id_insc`, `idpag`, `target` amb només `year`,
  `month`, `course`, `change_number`. Rebutja imports, tarifa o pressupost
  aportats pel client. Consulta SIF i fonts llegades amb SELECT.
- `prepare_course_change`: mateixa identitat/destinació, `request_id` i
  `expected_pricing_fingerprint` de 64 caràcters hexadecimals. Escriu només
  el checkpoint existent `usoc_lifecycle_execution`. La tarifa ha de coincidir
  amb la previsualització. En replay reutilitza el pressupost guardat.
- `course_change_execution_status`: petició pròpia, operació COURSE_CHANGE,
  sense recalcular preus, fons ni efectes. `can_execute=false` explícit.

Les tres accions requereixen els rols USOC de gestió ja configurats i
l'autenticació HMAC/replay-guard existent. El proxy requereix a més sessió,
origen, CSRF i permís d'edició. Un altre actor rep 403.

La pantalla canònica `alumnes-usoc-financament.php` incorpora calcular,
guardar i consultar. No demana imports al navegador. Conserva la referència
per consultar l'estat després de recarregar. Una resposta incerta conserva
el mateix ID i payload per al reintent; canviar matrícula/curs invalida
l'ús de la previsualització anterior. Tot el text rebut s'insereix com a text.

## Reconciliació de dependències i recuperació

- `UsocCourseChangePricingReader`: lector nou de tarifes, reutilitzant la
  fórmula pura `UsocFundedCourseAmounts`; no copia ni aprova tarifes.
- `UsocCourseChangeCommandService`: coordina els serveis de preview i
  preparació existents, empremta, pressupost guardat i propietat de petició.
- `UsocLifecycleExecutionRepository::findActiveCourseChange`: faltava al
  repositori actual tot i ser invocat pel preparador conservat. Implementat.
- Ordre de bloqueig de creadors: consulta inicial sense gap lock → fila del
  cas amb FOR UPDATE → consulta actual i bloquejada de la petició → INSERT.
  La versió anterior feia gap lock d'un request inexistent abans del cas i
  s'ha reproduït un deadlock amb dos processos. Ara es prova exclusió entre
  dos canvis i entre canvi i baixa; el perdedor rep 409.
- El guard de competència conserva el bloqueig de baixes existents i incorpora
  canvis actius REQUESTED/REVIEW_REQUIRED. No substitueix el claim fiscal ni
  acredita tots els escriptors de diners del sistema.
- L'empremta de preus i l'entrada del caller nou ordenen recursivament les
  claus d'objectes: MySQL JSON no conserva l'ordre original. No s'han canviat
  els hashes històrics del repositori. Les peticions històriques sense
  `target_request` no es reinterpreten silenciosament com un conveni actual.
- Preparar una petició que ja té RESULT_JSON es rebutja: un marcador
  FISCAL_EXECUTING no es presenta com una preparació sense efectes ni es
  torna a executar. Status en mostra la fase.
- Es rebutgen floats, subcèntims, imports negatius i IDs de tarifa amb
  overflow al preparador/planificadors. El snapshot de lifecycle calcula
  càrrecs, retorns i net en cèntims, sense arrodoniment per float.

## Proves i evidència

[Resultats, comandes, sortides i SHA-256 actuals](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-continuacio.json).

```sh
php sif/tests/run-uc013-course-change-input-no-db.php
php sif/tests/run-uc013-course-change-preparation-mysql.php
php intranet/tests/test-uc013-financing-boundary.php
node intranet/tests/test-uc013-course-change-ui.cjs
```

La prova MySQL exigeix `SIF_ENV=test`, localhost i el nom exclusiu
`sif_test_uc013_preparation`; elimina/recrea únicament les seves taules fixture.
Usa un esquema **acotat**, quatre migracions UC originals sense editar-les i
la migració real del replay-guard HMAC. No és una instal·lació completa SIF.

MySQL 8.4.13 local aïllat, sense ports publicats ni dades reals. Prova de
persistència/replay i fons separats; preu canviat entre preview i prepare;
mateixa petició després de canvi de tarifa; propietat, tarifes ambigües,
afiliació ordinària, fase interrompuda i absència de factures/cobraments nous.
També executa el client signat canònic real contra el servidor PHP de l'API
real amb HMAC i nonce ledger, i dos processos PHP amb espera real del bloqueig
observada a `performance_schema.data_lock_waits`.

La prova JS executa la màquina d'estats del mòdul amb DOM/fetch sintètics,
canvi d'identitat, resposta incerta, reintent idèntic i consulta d'estat.
No és una prova de navegador/layout. Les regressions del lot anterior també
s'han executat contra el codi actual. CI preparada, no executada remotament.

## Bloqueig independent de la suite global

[Error real de la instal·lació completa](../../05-proves-i-evidencies/uc013-2026-10-26/baseline-full-schema.json):
`TestDatabase::fresh()` al baseline falla amb MySQL 3780 en
`2026_10_14_000001_add_web_invoice_relation_outbox.sql`:
`web_invoice_relation_outbox.UUID_FACTURA` és `ascii/ascii_bin` i la columna
referenciada de `factura` té una definició incompatible.

Aquesta migració **no s'ha modificat**, ni s'ha falsejat el ledger per fer-la
passar. La suite global no ha començat. El PASS de l'esquema fixture acotat
no elimina aquest bloqueig ni valida les altres migracions de main.

## Estat i pendents

SUPERADA PER aquesta continuació, només quant a preparació/status, la descripció
precedent de wiring USOC absent. Hi ha serveis i consumidors executables nous;
continua pendent l'execució fiscal/compensació/handoff del canvi.

L'executor conservat encara usa `ManualRectificationService` directament i un
payload antic que etiqueta la part d'USOC com a descompte. Cal adaptar-lo al
contracte actual i a les aprovacions UC-074/UC-005 abans de connectar-lo; també
falten mètodes de checkpoint de destinació/handoff al repositori actual.
No s'ha afegit una acció `execute_course_change` que eludeixi aquests límits.

DOCUMENTAT i IMPLEMENTAT localment; PROVAT només en l'abast indicat;
VERIFICAT amb evidència de fonts; no fusionat ni DESPLEGAT. Sense DDL, FTP,
flags, matrícula, factures, fons, notificacions o banc sobre entorns reals.
**PENDENT VALIDACIÓ FISCAL** i UC global encara oberta.
