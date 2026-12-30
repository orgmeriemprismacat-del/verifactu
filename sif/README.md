# SIF PrisMa · Nucli executable

> **PRE (17/11/2026):** [paritat funcional DEV, BDs pròpies i correus als destinataris originals](../documentacio/07-operacio-i-desplegaments/PRE-PARITAT-DEV-CORREU-DESTINATARIS-2026-11-17.md). `SIF_ENV=preproduction`, `sif_pre`/`web_pre`/`intra_pre`, sense bústia QA; DEV conserva QA. Les exclusions històriques de PRE dels fluxos ampliats queden superades només en aquest abast. Gates particulars i transport bancari/AEAT de proves preservats. Codi candidat; hosting i desplegament pendents.

> **UC-1764 · revalidació 16/11/2026:** les PR #1768, #1777, #1781 i #1782 de codi OTP i checkout estan **fusionades a `main`**. [Revisió de fonts, proves disponibles i límits](../documentacio/04-casos-us/UC-1764/03-revalidacio-main-esquema-i-auditoria-2026-11-16.md). L'antic estat de «codi en branca» que apareix en els avisos de 14/11 queda **superat per la integració**, no per E2E ni per FTP. Correcció d'auditoria d'errors proposta per separat; schema físic i SMTP continuen pendents.


> **Numeració visible SIF (14/11/2026):** per a noves emissions, `A2026/2934` (no `A2026/002934`), mantenint `NUM_SEQ` i ALTA/hash/AEAT/PDF coherents. Les factures ja emeses no es renumeren. [DEC-SIF-NUMERACIO-SENSE-ZEROS-2026-11-14-01](../00-control/01-governanca/DEC-SIF-NUMERACIO-SENSE-ZEROS-2026-11-14-01.md) · [diagnòstic de només lectura](database/diagnostics/2026_11_14_invoice_visible_number_audit_readonly.sql). Canvi candidat; MySQL8, hosting i desplegament pendents.

> **UC-1764 · dossier complet i límit d'activació (14/11/2026):** [funcional i pantalles](../documentacio/04-casos-us/UC-1764/README.md) · [API i integracions](../documentacio/03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [separació de correus/worker](../documentacio/04-casos-us/UC-058/README.md) · [matriu QA](../documentacio/04-casos-us/UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md) · [runbook DEV](../documentacio/07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md). La base física i el nou camp `SMTP_DESTINATION_EMAIL` resten pendents de contrast; OTP no modifica cap cobrament, factura ni worker.


> **UC-1764 · accés al pagament CURS amb codi temporal (14/11/2026):** [decisió acordada](../00-control/01-governanca/DEC-PAY-ACCESS-OTP-2026-11-14-01.md) · [diccionari de les tres taules `payment_access_*`](../documentacio/05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [UML complet](../documentacio/04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md). Migració i runtime encara en branca candidata; la responsable informa d'aplicació manual del DDL a DEV, pendent de contrast amb la BD. Només `CURS`, flag només DEV, sense alterar Redsys, notificacions postpagament ni fiscalitat.


> **UC-088 · circuit local complet (27/10/2026):** [checkout per receptor, intent independent, callback i liquidació atòmica](../documentacio/04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Migració additiva i acceptació local amb dades sintètiques; flag DEV/TEST OFF a les plantilles. Sense activació o desplegament.

> **UC130 · checkout selectiu sobre main (26/10/2026):** [consumidor CURS, consentiment, fraccions/replay i launch PAY dins el mateix arbre de fonts](../documentacio/04-casos-us/UC-130/25-checkout-selectiu-main-2026-10-26.md). Preparat/provat localment, desactivat i pendent de validació DEV; no requereix importar tot #1099/#1319.


> **Bases de dades (confirmació 10/10/2026):** [Mapatge físic de bases de dades](../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

`sif/` conté el nucli executable del Sistema Informàtic de Facturació de PrisMa i les peces necessàries per integrar-lo amb web, intranet, Redsys, dades legacy i AEAT.

## Responsabilitats

El SIF concentra o ha de concentrar:

- emissió i rectificació de factures;
- numeració fiscal;
- registres i cadena de hash;
- cobrament, assignació, devolució, saldo i compensació;
- intents i callbacks Redsys;
- idempotència amb validació de payload;
- documents fiscals i custòdia;
- cues, reintents i incidències;
- registre d'auditoria;
- integració AEAT;
- sincronització controlada cap als sistemes legacy.

## Estructura

- `src/`: domini, serveis, repositoris, contractes, HTTP, AEAT i infraestructura.
- `public/`: endpoints HTTP i panell/recursos exposables.
- `database/`: migracions, permisos i seeds.
- `scripts/`: preflight, previews, processos, workers, reconciliacions i eines operatives.
- `tests/`: proves unitàries, integració i suport de test.
- `config/`: variables i contractes de configuració documentats.
- `resources/`: recursos auxiliars del SIF.
- `tools/`: eines de suport documental/tècnic.

## Frontera de confiança

Els canals externs poden iniciar accions, però les decisions econòmiques/fiscals sensibles s'han de revalidar al servidor amb dades autoritatives. El navegador no és font de veritat per preus, titulars, imports pagats, rols o identitat fiscal.

## Regles estructurals

- no editar factures emeses com si fossin registres mutables;
- usar rectificació/subsanació/anul·lació segons el cas;
- no reutilitzar una clau idempotent amb un payload materialment diferent;
- no considerar un callback Redsys com a únic origen de veritat sense validació;
- no exposar secrets al navegador ni al repositori;
- separar persistència funcional, auditoria i evidència;
- fallar tancat quan una operació crítica no pot validar identitat, permisos o estat.

## Estat d'una funcionalitat

Per cada UC cal distingir:

| Estat | Significat |
| --- | --- |
| Documentat | requisit o flux definit |
| Implementat | codi executable integrat |
| Provat | proves automatitzades/reproduïbles |
| Evidenciat | resultat associat al commit/CI/entorn |
| Desplegat | aplicat a l'entorn objectiu |

## Execució

- Proves i entorn local: [`tests/README.md`](tests/README.md)
- Configuració: [`config/README.md`](config/README.md)
- Persistència: [`database/README.md`](database/README.md)
- Scripts operatius: [`scripts/README.md`](scripts/README.md)
- Codi: [`src/README.md`](src/README.md)
- Superfície HTTP: [`public/README.md`](public/README.md)

## Producció

Un preflight tècnic verd o una suite verda **no autoritzen per si sols producció**. Cal mantenir separats els checks tècnics, l'evidència de preproducció, la configuració real, la seguretat, la restauració i la decisió formal d'activació.

### Revisió de rebuts Redsys en quarantena (FAC044 DEV, OFF)

Amb els mateixos gates i cens privat de revisió de custòdia: `php scripts/reconcile-fac044-quarantine.php --preview [DS_ORDER]`, `--apply [DS_ORDER]` o `--cron`. Wrapper privat `scripts/cron/devolucions-conciliar-quarantena.php`. Cada ordre s'avalua sota el lock Redsys; no s'allibera la quarantena, no es crea cap cobrament, factura o reserva. No programar fins a autorització i QA. El consumidor de rebuts assignats només deriva custòdia a un cas directe monetari real amb prova independent; els casos ambigus continuen en revisió.

### Disposició independent de custòdia FAC044 (DEV OFF)

Context de lectura: `php scripts/prepare-fac044-custody-disposition.php DS_ORDER`. Les fonts independents de banc/titularitat i negoci poden publicar una disposició signada, amb fitxers de custòdia privats content-addressed, segons [contracte](../00-control/01-governanca/DEC-INTRA-FAC044-INDEPENDENT-DISPOSITION-2026-12-26-01.md). Els consumidors existents només tanquen custòdia amb la prova exacta i mai aixequen la quarantena del worker. El terminal addicional FULL_RETURN_UNALLOCATED registra exclusivament el parell CHARGE/REFUND ja executat i acreditat, sense saldo o fiscalitat fictícia, sota els gates existents. Vegeu [contracte de retorn íntegre](../00-control/01-governanca/DEC-INTRA-FAC044-FULL-RETURN-2026-12-26-01.md). Sense provisionar autoritats o programar cron.


Custòdia amb saldo i retorns parcials: `CUSTODY_BALANCE_UNALLOCATED` (journal acumulat signat, sense saldo utilitzable). Derivació a reserves reals múltiples: `ACCOUNTED_SPECIALIST_HANDOFF`. [Contracte i límits](../00-control/01-governanca/DEC-INTRA-FAC044-CUSTODY-BALANCE-HANDOFF-2026-12-26-01.md). Context i consumidors existents; gates OFF, cap cron programat ni claus provisionades.

## Migradors per FTP

[Instal·lació del panell i cron privat](private/migration/lots/README.md). La carpeta sif correspon a htdocs del domini PAY. Publicar només l'entrada public/migracio.php amb les regles de public/.htaccess. Els motors són a private/migration. La configuració privada es manté per entorn. Cap migració automàtica.
