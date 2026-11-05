# SIF: recuperació acotada de governança i metadades d’outbox

La continuació 16 de #1410 amplia fins al **pas 14 del pla original** la modalitat
delimitada del mateix MigrationRunner. L’abast deriva d’
[EXEC16](../../00-control/01-governanca/EXEC-MIGRACIO-PREFIX-CANONIC-SENSE-DROP-2026-10-29-16.md):
desenvolupament i proves locals, sense SQL a DEV/producció, activació o merge.
La petició de continuar no aprova una excepció al veto de DROP.

Cal llegir primer el
[contracte del prefix canònic](MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md).
El punt d’entrada continua sent
[`apply-structure-migration-prefix.php`](../../sif/scripts/apply-structure-migration-prefix.php),
amb el pla privat revisat, hashes, servidor/esquema, sessió i quiescència
explícits. No s’ha creat un altre executor, parser SQL o ledger. Les fonts SQL
històriques es mantenen intactes; el mode ordinari `migrate()` conserva el seu
comportament i no equival a aquesta modalitat sense seeds.

## Efectes qualificats dels passos 9–14

| Pas i font immutable | Efecte de la recuperació |
| --- | --- |
|9 · [declaration_immutability](../../sif/database/migrations/2026_10_08_000001_harden_uc010_declaration_immutability.sql)|Crear els dos triggers immutables de declaració absents o verificar-los exactes. No executar els DROP originals.|
|10 · [notification_cancellation](../../sif/database/migrations/2026_10_08_000002_add_notification_cancellation.sql)|Afegir `CANCELLED_AT DATETIME(6) NULL` i `CANCEL_REASON VARCHAR(120) NULL`. Cap canvi d’estat, cancel·lació o enviament.|
|11 · [single_activation](../../sif/database/migrations/2026_10_08_000002_harden_uc010_single_activation.sql)|Afegir o verificar l’índex únic complet de `UUID_VERSION`; duplicats o índex divergent impliquen revisió.|
|12 · [normalize_declaration_status](../../sif/database/migrations/2026_10_08_000003_normalize_uc010_declaration_status.sql)|Només amb declaracions buides: ometre l’UPDATE provat sense efecte, completar el MODIFY/default `APPROVED` i CHECK exactes, conservar o crear els triggers immutables. Cap DROP.|
|13 · [state_pointer](../../sif/database/migrations/2026_10_08_000004_harden_uc010_state_pointer.sql)|Crear o verificar el trigger de validació del pointer. No modificar pointer, lock o singleton.|
|14 · [version_state_machine](../../sif/database/migrations/2026_10_08_000005_harden_uc010_version_state_machine.sql)|Crear o verificar els tres triggers de versió. No inserir versions ni executar transicions.|

La qualificació de governança és a
[`Uc010GovernancePrefixRecoveryGuard`](../../sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php).
Exigeix governança, declaracions i execucions USOC buides i el singleton inicial,
abans i després. Un estat històric poblat no s’aprova perquè un UPDATE concret
sembli afectar zero files. Cada recuperació depèn dels bytes/SHA canònics i de
fragments tancats, objectes complets i visibilitat acreditada de metadades.
Un objecte divergent queda en revisió; no es reemplaça.

El conjunt de CHECKs de `sif_declaration` també ha de quedar qualificat: cap
CHECK, o només `chk_sif_declaration_status_uc010` exacte i ENFORCED. Qualsevol
altre CHECK, encara que sembli permissiu, exigeix revisió. Comprovar només el
nom canònic deixaria passar una restricció addicional contradictòria amb
`APPROVED`; afegir el CHECK final no la corregiria. Aquest control s’aplica als
passos de governança seleccionats i al seu replay, sense eliminar restriccions.

Els triggers addicionals dels passos 13/14 ja poden existir quan es revisen o
reexecuten els primers passos. Per això
[`Uc010MigrationSafetyGuard`](../../sif/src/Database/Uc010MigrationSafetyGuard.php)
rep el prefix original seleccionat només en aquesta modalitat. Un nom admès
no és suficient: el helper comprova font/SHA, taula, event, cos, ordre, definer
i context de creació. Triggers desconeguts o divergents bloquegen. El context
per defecte `[]` conserva el contracte anterior i no admet aquests extres.

El pas 12 prova `COUNT(*)=0` de declaracions i que l’UPDATE canònic tindria zero
efecte; **no executa UPDATE ni DROP**. El MODIFY canònic hereta la col·lació de
la taula. El runner vincula al report immutable els defaults de les taules
`sif_declaration` i `notification_outbox`, a més de fonts/helpers/sessió/target.
No hi vincula el default de la columna `STATUS` que aquest mateix pas ha de
canviar. Un canvi del default de taula requereix una revisió nova.

## Represa del pas 10 i preservació de missatges

[`StructureAdditivePrefixGuard`](../../sif/src/Database/StructureAdditivePrefixGuard.php)
qualifica motor, defaults, columnes i claus de base, i absència acreditada de
triggers d’outbox. `CANCEL_REASON` ha d’heretar exactament el default qualificat
`unicode_ci` o `0900_ai_ci`; no es converteixen camps originals.

- Ambdós camps absents: un únic ALTER canònic.
- Només `CANCELLED_AT` exacte al final: afegir només `CANCEL_REASON`.
- Parella exacta en l’ordre final canònic: `DO 0`.
- Parcial invers, ordre/tipus/default/col·lació divergents o comportament extra
  sobre els nous camps: revisió, sense reordenar, sobreescriure o eliminar.

Els camps nous són NULL en files anteriors. Un replay conserva també els valors
de cancel·lació que ja hi havia, payloads, estats i comptador. No s’invoca cap
worker, API de cancel·lació, SMTP o transport. Els CHECKs preexistents sobre
altres camps no es modifiquen.

## Proves acreditades i frontera de la qualificació

Assajos en nous `migration_lab_*`, MySQL 8.0.40 sense xarxa:

- Outbox/additius: **46 casos natius, 598 comprovacions; 21 casos purs i 3 lints**.
  Inclou files PENDING/SENT, valors històrics de cancel·lació, parcials,
  divergències i preservació de payloads/comptador.
- Governança, amb el reforç de CHECKs addicionals: **26 casos natius,
  228 comprovacions; 100 casos purs i 4 lints**. Inclou taules poblades
  rebutjades, triggers amb cos/event/context divergents i CHECK desconegut
  contradictori o permissiu rebutjat sense DDL ni registre. Els **158 casos
  purs previs** del primer bloc també s’han repetit correctament.
- Prefix/pla: **53 casos purs del prefix i 13 del planificador**.
- Snapshot estructural: **95 definicions**, restauració fidel dels 58 registres
  originals del ledger, **58→72** mitjançant el runner, interrupció i represa,
  replay/CLI i bloqueig del límit 15. Reassaig amb el guard reforçat correcte
  en **112,553 s**. El singleton i els registres originals es conserven; no és
  una restauració de totes les dades SIF ni dels triggers originals.
- Històric SIF, assaig r3 amb el guard reforçat: **correcte en 531,778 s**.
  Restaura **63.977 factures, 63.977 línies i 77.390 relacions**, en total
  **205.344 files originals**, amb FK i unicitat actives. El mateix prefix14
  crea **63.977 claims tècnics** des de les relacions originals, sense inferir
  orígens ni invocar el writer UC011. Els10 grups de preflight i12 de postflight
  tenen recompte zero; resultat final `APPLIED`, guard `DO 0` i replay sense
  registres nous. Es preserven totes les columnes originals de les tres taules,
  governança/singleton, els58 registres originals del ledger i els comptadors
  carregats al laboratori; només el runner afegeix els14 registres, fins a72.
  No es certifica el comptador original del dump ni la conversió independent
  de cada literal SQL a valor MySQL, la custòdia documental o la migració fiscal.

La suite Python completa, anterior al reforç de CHECKs, ha executat 430 casos:
429 correctes i un error del nou fixture, rebutjat abans de CREATE perquè el
nom temporal superava el límit admès. S’ha escurçat només aquell prefix. No
s’ha reetiquetat aquella passada com a suite correcta del codi reforçat: les
proves focals actuals s’acrediten separadament. El reassaig r2 s’ha interromput
després de carregar les 205.344 files de les tres taules originals i completar
els 14 passos; no ha desat la prova final de preservació i **no es compta com
a PASS**. El laboratori i els logs es conserven. El resultat acreditat és el
nou assaig r3 descrit més amunt, en una còpia nova amb els pins actuals
revalidats; no s’ha reconstruït una prova perduda del reassaig interromput.

Aquests assajos són comprovacions separades. Cap resultat local certifica
l’estat actual del hosting o autoritza aplicar el conjunt.
[Evidència agregada de continuació16 i límits](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix14-historic-sif.json).

El **pas 15 és un límit efectiu**: substitueix un trigger que el 14 acaba de crear
amb un cos diferent. El runner rebutja aquell límit, sense executar el DROP
original, ometre fitxers o fabricar registres del ledger. La resolució continua
al [dossier de ruta pendent](MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md).
Els 74 fitxers posteriors, les conciliacions i les dependències propietàries
conserven el seu estat pendent; ampliar el prefix no completa tota la migració.
