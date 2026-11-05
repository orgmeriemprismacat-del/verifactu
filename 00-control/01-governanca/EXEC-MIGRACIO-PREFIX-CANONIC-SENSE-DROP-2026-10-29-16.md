# EXEC-MIGRACIO-PREFIX-CANONIC-SENSE-DROP-2026-10-29-16

**Encàrrec ACORDAT:** continuació expressa «continuacontinua» després del
lliurament `a2b76a02af80b5859090593fc2cd77d94c247ee0` de #1410.
La continuació autoritza desenvolupament de la migració dins els límits vigents.
**No és resposta ni aprovació** a la pregunta sobre DROP TRIGGER/CHECK:
aquella excepció continua **PENDENT DE DECISIÓ**. No executar cap DROP,
TRUNCATE, SQL a DEV/producció, circuit fiscal, desplegament o merge.

## Problema i via existent

El prefix delimitat del mateix MigrationRunner suporta els primers8 fitxers
del pla original de88. Els6 següents permeten completar més preparació sense
canviar les fonts històriques o construir un altre executor/ledger.
**SUPERADA PARCIALMENT PER aquesta continuació** la limitació de desenvolupament
al prefix8 d’EXEC15, només quan els nous guards i proves qualifiquin els passos.
Es conserven les evidències històriques, tots els bloquejos de divergències i
la distinció entre implementat, provat localment i aplicat al hosting.

## Disseny tècnic dins l’encàrrec

| Pas original | Font canònica | Recuperació per qualificar |
| --- | --- | --- |
|9|`2026_10_08_000001_harden_uc010_declaration_immutability.sql`|Crear només els triggers absents; existents només amb nom/taula/event/cos/ordre/context exactes. Cap DROP.|
|10|`2026_10_08_000002_add_notification_cancellation.sql`|Afegir metadades nullable de cancel·lació d’outbox, sense modificar cap fila, cancel·lar o enviar missatges.|
|11|`2026_10_08_000002_harden_uc010_single_activation.sql`|Índex únic absent o exacte; duplicats i propietats divergents en revisió.|
|12|`2026_10_08_000003_normalize_uc010_declaration_status.sql`|Només taula de declaracions buida: provar que l’UPDATE tindria zero efecte i ometre’l. Completar default APPROVED/CHECK i conservar o crear els mateixos triggers immutables, sense eliminar-los.|
|13|`2026_10_08_000004_harden_uc010_state_pointer.sql`|Crear/verificar el trigger exacte del pointer; cap canvi de pointer/lock/versió.|
|14|`2026_10_08_000005_harden_uc010_version_state_machine.sql`|Crear/verificar els tres triggers exactes de versió, sense inserir versions o executar transicions.|

Qualificar només fonts/SHA exactes i fragments tancats, objectes complets,
visibilitat de metadades i context de creació. No afegir un parser SQL o un
catàleg genèric d’adopció. Governança/USOC/declaracions buides i singleton
inicial es revaliden abans/després. Història no buida continua en revisió:
no s’infereix una normalització autoritzada de dades històriques.

El guard inicial continua comprovant tots els seus objectes. Per permetre
replay després dels passos13/14, només en aquest mode delimitat pot reconèixer
triggers addicionals dels fitxers inclosos en el prefix original revisat.
Cada addicional ha de coincidir literalment amb la seva font SHA, taula,
event, cos, ordre, definer i context; els desconeguts/divergents es rebutgen.
No és una allowlist de noms ni una exempció general de postflight. El mode
ordinari i el context per defecte dels guards anteriors conserven el contracte.

La revisió del conjunt de CHECK de declaracions és tancada: només conjunt
buit o el CHECK canònic exacte i actiu. Qualsevol altre CHECK, encara que
sembli permissiu, queda en revisió abans de generar DDL o registrar passos.
No interpretar semànticament ni retirar restriccions desconegudes.

El runner conserva inventari complet146, baseline58, prefix contigu del pla
original, lock/ledger únics, bindings de fonts/helpers/sessió/servidor/esquema,
revalidació i registre després de postcondicions completes. Vincular també el
helper de governança i els defaults de les taules d’outbox i declaració,
que determinen la col·lació heretada. No vincular al context
immutable el default de la columna STATUS que el pas12 ha de modificar. No seeds.
El límit15 queda rebutjat: no hi ha fallback als DROP del fitxer següent.

## Alternatives i dependència pendent

Rebutjats: executar els DROP originals perquè el trigger no sol existir;
retirar controls contra triggers extra; ignorar l’UPDATE d’una taula poblada;
inventar registres del ledger o saltar passos per arribar a un esquema final.
El pas15 substitueix un cos de trigger que el14 acaba de crear. MySQL no
ofereix ALTER del cos; el conflicte amb el veto es conserva al
[dossier de ruta pendent](../../documentacio/05-bases-de-dades/MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md).
La continuació no resol per aprovació implícita aquest conflicte.
La [proposta delimitada15–20](../../documentacio/05-bases-de-dades/MIGRACIO-SIF-PROPOSTA-TRANSICIONS-TRIGGERS-2026-10-29.md)
documenta una possible excepció només per a futurs assajos locals sobre cinc
noms, el canvi necessari als postflights i el buit de represa després de DROP.
Continua PENDENT DE DECISIÓ, sense implementació ni excepció aprovada.

## Proves i estat del lliurament

Assajos només en nous `migration_lab_*` en MySQL sense xarxa: absents,
exactes, divergents, context/event/ordre/cos alterats, taula poblada rebutjada,
interrupció després del DDL abans del ledger, replay ampliat i límit15.
Restaurar fidelment els58 registres originals del backup és una restauració
de laboratori, no una reparació del ledger; els nous només els escriu el runner.
Conservar IDs, timestamps, singleton, files d’outbox i dades preexistents.

A més, restaurar totes les files originals de `factura`, `factura_linia` i
`fact_rels` del snapshot en una còpia nova per contrastar el preflight existent
d’identitat amb la història real preexistent. Restaurar pares abans de fills,
FK actives i tots els valors originals, sense aplicació fiscal. Després de la
restauració el preflight i guard només poden llegir. Si les cohorts originals
no acrediten identitat/lineage, el resultat és REVISIÓ, no PASS de migració.
Si el preflight complet és net, assajar després el mateix prefix canònic14
sobre aquesta còpia poblada: només el runner pot executar el DDL, crear els
claims tècnics absents des de les relacions originals i registrar els14 passos.
No cridar cap importador fiscal o writer de factures. Acreditar interrupció,
represa/replay, recompte de claims, postflight i preservació de totes les files
originals, singleton i58 registres originals del ledger. L’assaig no pot
modificar factures o resoldre automàticament orígens absents. Restaurar aquestes
tres taules no equival a validar totes les95 taules amb dades SIF completes.
Registres i fingerprints es mantenen privats; publicar només recomptes i límits.

**DOCUMENTAT:** aquest abast. **IMPLEMENTAT/PROVAT:** només amb el codi i
resultats que s’incorporin a #1410. **VERIFICAT AL HOSTING/DESPLEGAT:** NO.
Dumps, deltes i fingerprints de files romanen fora de Git; UC011 conserva
importador i material propis. No declarar el paquet complet per haver ampliat
el prefix: els altres74 fitxers i les conciliacions mantenen el seu abast real.
