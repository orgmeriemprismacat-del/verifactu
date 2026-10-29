# SIF PrisMa · Nucli executable

> **Migracions #1410 (29/10):** [procediment consolidat](../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). `scripts/plan-structure-migrations.php` compon el pla existent amb inspectors canònics, només lectura. La continuació16 amplia `scripts/apply-structure-migration-prefix.php` dins el mateix MigrationRunner: els catorze primers fitxers qualificats, governança, declaracions i USOC buits, singleton inicial, pla/hashes/context revisats i sense seeds. [Contracte i límits](../documentacio/05-bases-de-dades/MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md). Els74 posteriors no estan qualificats per aquesta modalitat; no aplicar SQL SIF autònom ni modificar el ledger.
> **Continuació14:** el guard existent comprova ara els tres fitxers de la família outbox abans del DDL/no-op/registre, també als inspectors quan un d'ells és el primer pendent. [Assaig i límits dels controls seleccionats](../documentacio/05-proves-i-evidencies/MIGRACIO-SIF-OUTBOX-PREFLIGHT-PRELUDE-2026-10-29.md); no acredita recuperació global o equivalència completa.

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
