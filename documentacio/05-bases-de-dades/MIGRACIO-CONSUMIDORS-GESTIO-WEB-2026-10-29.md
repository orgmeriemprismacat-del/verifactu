# Consumidors de la separació WEB/GESTIO: correcció i contractes pendents

Continuació de #1410 segons [l'encàrrec10](../../00-control/01-governanca/EXEC-MIGRACIO-DIAGNOSTICS-I-CONSUMIDORS-2026-10-29-10.md).
Components corregits i provats localment en candidata; cap connexió a BD real,
activació, desplegament o merge. La correcció de lectura no modifica factures,
no habilita mutacions i no acredita la migració global.

## Guard de relacions UC-001/007

La propietat ja estava acordada: inscripcions a WEB, factures històriques a
GESTIO, autoritat fiscal a SIF. Fonts:
[registre del 12/10](../../00-control/01-governanca/registre-decisions.md) i
[separació WEB/GESTIO/SIF, regles1](PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md).
Els estats de migració d'aquell dossier són històrics; la regla de propietat
no autoritza repetir dades o DDL que ja s'hagin aplicat.

`SifLegacyInvoiceMutationGuard` llegia les dues taules amb `ConnexioWeb`.
Després de separar les BD, això feia que la comprovació de factura busqués
`factures` al canal incorrecte. Ara els dos camins són explícits:

| Origen del guard | Consulta local limitada | Adapter existent |
| --- | --- | --- |
| `HISTORIC_WEB_FACTURES` | `factures.factura_relacionada` per ID | `ConnexioGestio`, prefix privat `SIF_LEGACY_HISTORY_DB`, DEV `gestio_dev` |
| `INSCRIPCIO` | `inscripcions.FACTURA_RELACIONADA` per ID | `ConnexioWeb`, prefix privat `SIF_LEGACY_DB`, DEV `web_dev` |

Les classes es carreguen quan realment cal la lectura local. Ambdós adapters
reutilitzen `InvoiceReadDatabaseConnection`, que només permet SELECT preparat.
La configuració històrica absent o una lectura fallida produeixen 503, sense
fallback a WEB. L'abast d'entorn continua sent el de cada adapter; aquesta
correcció no amplia la configuració històrica a PRE/PROD.

La primera consulta SIF per origen segueix essent obligatòria i anterior a
qualsevol dependència o lectura local. Una relació positiva conserva la segona
consulta SIF per grup. Cobertura SIF bloqueja amb 409; indisponibilitat o resposta
incompleta bloqueja amb 503. Els valors NULL/buit/zero i els valors malformats
conserven la semàntica aprovada de `DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02`.

No s'han modificat els escriptors que puguin invocar el guard ni les seves
autoritzacions. Poder consultar la relació històrica no autoritza una emissió,
correcció de factura o pagament legacy.

## Lectura canònica que ja existia

No hi ha una manca general de lectors de factures. Es mantenen:

- `Uc001LegacyInvoiceLookup`: matrícules/identitats via WEB i factures via
  GESTIO; `Uc001LegacyLookupEndpoint` l'invoca per cerca, candidats i llistat.
- `Uc001LegacyInvoiceDetail`: metadades històriques només de lectura a GESTIO,
  sense generar PDF fiscal; els endpoints de detall i resum ja hi deleguen.
- `SifInternalApiClient::viewInvoice/searchInvoices` i
  `ajax/alumnes/sifFactures.php`: consulta autenticada SIF, inclòs l'origen
  `INSCRIPCIO`, amb gates, paginació i errors explícits.

Són canals diferents: la lectura de GESTIO no substitueix el SIF ni prova
absència de cobrament, cobertura de totes les matrícules d'un grup o dret a PDF.
La funció antiga `Intranet::mostrarTaulaUsuaris2_Alumnes` també conté un SELECT
de factures via WEB, però no s'ha acreditat una invocació literal des dels
endpoints actuals revisats. Conservar-la com a referència pendent de traça;
una coincidència de text no demostra un camí actiu.

## Callback legacy: dependència de cutover, no taula WEB pendent

`web/realitzaPagamentAutomatic.php` i `realitzaPagamentRegalAutomatic.php`
encara contenen lectura/numeració/INSERT de `factures` via connexió WEB. Els
guards inicials retiren el callback amb 410 quan CUTOVER i LEGACY_DRAIN estan
confirmats. La fase normal preservada per les decisions de tall no implica
que sigui compatible amb una WEB nova sense factures.

L'operació de tall és d'UC-014/UC-017. UC-011 conserva la importació i conciliació
històrica; no és el propietari d'un segon emissor legacy. No canviar aquells
INSERT a GESTIO ni crear `web.factures` per fer-los funcionar.

Reutilitzar `sif/scripts/preflight-redsys-course.php`,
`preflight-redsys-gift.php`, els endpoints d'intenció/callback i el worker
canònics. El preflight general també contempla fases legacy; un resultat
tècnic seu no acredita per si sol que els callbacks legacy s'hagin drenat en
una release amb BD separada. S'han de contrastar la fase efectiva i els seus
URL/ordres amb el contracte del propietari. La decisió
[DEC-UC014-PAY-INTENT-2026-10-12](../04-casos-us/UC-014/08-checkout-canonical-pay-sif-2026-10-12.md)
prohibeix redirigir callbacks d'ordres legacy al SIF. Aquesta tasca no modifica
flags, callbacks o circuits fiscals.

## Subscripcions: model encara sense contracte executable

`web/ajax/mailingNou.php` escriu `subscriptors(CORREU,DATA)` i envia una
confirmació. La taula no consta als dumps pinats `legacy_gestio`/`web_dev`
ni s'ha localitzat CREATE/ALTER als 273 fitxers canònics database revisats.
`mailing` sí que existeix i continua a WEB segons el contracte de separació.

Els quatre camps històrics de `mailing` no acrediten sol·licitud, confirmació,
baixa o base jurídica. Les taules SIF `communication_consent` i
`communication_consent_event` tenen DDL, però no s'ha acreditat un consumidor
PHP que les converteixi en un adapter executable per a aquest endpoint.

El perímetre funcional UC-125 i les dependències UC-108/identitat han de fixar
el contracte de sol·licitud/confirmació/baixa i el connector; no es crea DDL,
backfill o consentiment a partir d'aquesta absència. El manifest estructural
existent ja declara `REVIEW_MODEL_UNDEFINED` per `subscriptors`; s'ha de
reutilitzar aquest bloqueig i la seva prova de consumidor, no crear una via
alternativa que el converteixi en GO.

També queden pendents de UC-125 l'URL de confirmació productiva del writer,
l'endpoint que no apareix al tree actual i la URL literal malformada a
`mostrarHomePostLoad.min.js:347–348`. Crear una taula no resol aquests fluxos.

## Proves executades

`intranet/tests/run-uc007-legacy-relation-mysqli.sh` executat amb PHP 8.4 en
contenidor `network=none`, checkout de només lectura i cap credencial/connexió
de dades:

- 122 comprovacions de relacions MySQLi falses: connectors amb estat independent,
  mateixa PK amb valors diferents entre BD, errors d'execució/fetch i neteja,
  cap fallback i seqüència SIF preservada.
- 13 comprovacions del carregador real dels adapters: cobertura/error SIF abans
  de carregar-los, manca de configuració GESTIO 503 sense fallback WEB, adapter
  WEB carregat només per al camí de matrícula. Els DSN buits rebutgen abans de
  construir MySQLi.
- 60 comprovacions existents del rang d'identificadors i 29 del perfil legacy.
- 8 lints PHP correctes. Total 224 comprovacions correctes, sense SQL executat.

No equival a una prova de connectivitat al hosting, acceptació funcional dels
consumidors, resolució dels conflictes materials o completitud de la migració.
