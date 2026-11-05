# SIF: preflight abans de cada fitxer canònic de l'outbox WEB

**Abast:** correcció tècnica de #1410 sota
[EXEC-MIGRACIO-GUARDS-EFECTES-LATERALS-2026-10-29-14](../../00-control/01-governanca/EXEC-MIGRACIO-GUARDS-EFECTES-LATERALS-2026-10-29-14.md).
IMPLEMENTAT i PROVAT localment; no verificat al hosting, desplegat o fusionat.
El prefix executable global continua sent zero sota les prohibicions vigents.

## Problema i reutilització

El MigrationRunner només invocava `WebInvoiceRelationOutboxMigrationGuard`
per al prelude dinàmic `_prepare_web_invoice_relation_uuid_compat.sql`.
El prelude estàtic `_prepare_web_invoice_relation_outbox.sql` ordena abans i
declara UUID fills `utf8mb4/utf8mb4_unicode_ci`. Amb un pare0900 i una filla
absent, el seu CREATE podia fallar amb FK3780 abans d'arribar al guard.
Amb filles divergents ja existents, el seu no-op podia arribar al ledger abans
del rebuig posterior. El SQL històric `_000001_add_web_invoice_relation_outbox.sql`
també podia ser el primer pendent després de preludes registrats i deriva física.

Es reutilitza el mateix guard als tres fitxers, abans del SQL complet i després
del SQL abans del registre canònic. `assertBefore(PDO)` conserva el comportament
dinàmic previ; el nou argument opcional identifica el fitxer quan cal qualificar
un CREATE estàtic. `handles()` concentra els tres noms; no és un parser ni un
executor nou. `Uc010MigrationReadinessInspector` aplica aquest mateix gate al
primer pendent d'aquesta família. `MigrationRunner::inspect()` exposa el resultat
com `next_web_outbox_bootstrap_preflight` només quan aquell primer pendent hi
pertany. `StructureMigrationPlan` rep el bloqueig a través dels inspectors que
ja compon; no autoritza aplicació.

| Fitxer que s'executaria | Si manca alguna filla | Si totes dues existeixen |
| --- | --- | --- |
| Prelude estàtic `_outbox.sql` | Pare `utf8mb4/utf8mb4_unicode_ci` | Comprovacions existents de compatibilitat abans del no-op |
| Prelude dinàmic `_uuid_compat.sql` | Comportament previ: UUID heretat del pare pel SQL canònic | Comprovacions existents de compatibilitat |
| Històric `_000001_add_…sql` | Pare `ascii/ascii_bin`, segons els seus bytes | Comprovacions existents de compatibilitat abans del no-op |

La procedència del prelude estàtic és UC013: [dossier canònic](../04-casos-us/UC-013/2026-10-26-desbloqueig-execucio.md)
i commit `ce67d9bfe22dccaf8389e0e46a4039b032992bba`. No s'atribueix aquesta
correcció a UC011 ni es porta cap writer d'aquella propietària.

No es modifiquen SQL, SHA canònics, seeds, factures o files existents.
El runner conserva l'ordre i escriu el seu ledger únicament quan el fitxer
complet i el postflight han acabat correctament. No es reconcilia ni adopta cap
migració parcial manualment.

## Proves locals executades

[Test natiu versionat](../../sif/tests/run-web-outbox-early-prelude-mysql.php),
PHP8.4 i MySQL8.0.40, containers `--network=none`, únicament nous esquemes
`migration_lab_*`. Cap DROP/TRUNCATE o neteja SQL. Les fixtures es conserven.

**Resultat final r3:15 casos PASS,243 comprovacions.**

- Pare unicode nou: el runner crea totes dues filles; replay preserva files,
  SHA i timestamps del ledger.
- Pare0900 nou i amb una sola filla: bloqueig abans del CREATE incompatible,
  sense registrar el fitxer d'outbox.
- Dues filles correctes ja existents amb UUID ascii o0900: files sentinella
  preservades i no-op canònic posterior qualificat.
- Una filla unicode existent: el runner crea només l'altra i preserva la fila.
- Filla divergent, pare MyISAM o pare absent: rebuig previ a DDL de les filles
  i al registre del seu fitxer.
- Històric primer pendent: rebuig amb filles unicode absents; creació permesa
  amb pare ascii; no-op amb filles unicode correctes; rebuig amb fila/taula
  existent de forma divergent.
- Preludes registrats pel mateix runner abans de l'històric: no-op correcte i
  cas separat amb deriva sintètica per ALTER del STATUS. La deriva queda
  bloquejada abans de registrar l'històric.

Cada cas comprova el guard directe, el runner real, ReadinessInspector,
`MigrationRunner::inspect()` i `StructureMigrationPlan`. Les connexions dels
guards/inspectors rebutgen instruccions diferents de SELECT. El primer fitxer
de la fixture crea el ledger de seeds mitjançant el runner canònic; no hi ha
cap INSERT manual de migració aplicada ni cap payload de seed. Els conjunts
de dos/tres/quatre fitxers són fixtures explícites, no permís per saltar els
predecessors de les146 migracions reals.

Regressions executades:98 casos purs del primer bloc UC010 i13 de
StructureMigrationPlan, tots correctes, sense BD;4 lint PHP correctes.
La prova antiga `run-web-outbox-migration-compat-mysql.php`, que conté DROP,
no s'ha executat en aquest encàrrec.

L'intent r1 va fallar després de quatre casos correctes perquè el loader de
la fixture parcial retallava un punt i coma dins un comentari abans del CREATE.
Es va corregir només aquell retall de prova. r2 va superar els9 casos inicials;
r3 amplia el contracte als15 casos després d'incloure l'històric. Els logs
anteriors es conserven; r1 no es presenta com a PASS.

## Evidència i límits

Evidència JSON privada final:
`continuation14-outbox-early-native-r3.json`, SHA256
`ef4f8c11a98331b9a782dcfcd6353c4a92b6c0bf35f0a167c3cf488025d3d27a`.
Log natiu SHA256
`0e176cf88faa189ad3ef4ef334c0d1d739c2415a68b72ebaf024fbff4b228b2b`.
Log lint/regressions SHA256
`1f9273aa1a2f335ed672778618ae79f017118a48525eee925a7fb10db2e12c2e`.
No s'hi inclou cap dada personal ni document fiscal real.

El guard conserva les seves comprovacions prèvies de tipus/nullabilitat,
motor, UUID/lease charset/col·lació, índexs declarats i FK. **No prova tota
l'equivalència física:** defaults, expressions i prefixos d'índex, CHECK i
triggers no tenen una auditoria completa en aquest guard. No es certifica
la visibilitat exhaustiva de metadades o concurrència DDL d'aquestes fixtures.
No es corregeix l'UUID del pare, no es reescriu SQL per adaptar-lo i no es
repara cap filla divergent. Estat desconegut continua en revisió.

La recuperació dels primers pendents SIF, els efectes mixtos, l'autorització
del seu ordre complet i el postflight del hosting continuen pendents. Aquesta
correcció d'un gate posterior no constitueix una via executiva global o un GO.
