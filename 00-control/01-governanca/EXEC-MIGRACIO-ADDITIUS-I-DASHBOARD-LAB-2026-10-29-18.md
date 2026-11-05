# EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18

**Encàrrec vigent ACORDAT; continuació tècnica de #1410.** Font: «continua fins
acabar la migracio», i «si» a l’excepció limitada d’EXEC17. Aquest document
tria el següent tram de desenvolupament dins l’encàrrec; no inventa una nova
aprovació funcional, fiscal o d’aplicació real.

Desenvolupar i qualificar21–26 després del prefix20, al mateix runner,
conservant ordre, fonts/SHA, ledger únic, guards ordinaris i context revisat.
Els límits de laboratori d’EXEC17 continuen vigents per sobre de14.
**No ampliar els cinc noms/transicions autoritzats a DROP.** El21 només
crea triggers inicialment absents o verifica els exactes, sense DROP. Qualsevol
cos divergent continua en revisió. No SQL a DEV/producció, DROP CHECK/TABLE,
TRUNCATE, seeds, ledger manual, efectes fiscals, SMTP, activacions o merge.

- 21: quatre triggers d’immutabilitat de traça UC010 en audit/operational,
amb cos/event/ordre/context exactes. Conservar totes les files existents.
- 22: crear/verificar el journal UC111 de18 camps, claus/índexs/FK/CHECKs
originals. No backfill o decisió de secretaria fabricada.
- 23: dos camps nullable de hash de destinataris segons font UC111. Conservar
NULL històrics: el consumidor falla tancat, sense backfill automàtic o SMTP.
- 24: dos índexs no únics de lookup del journal, sense deduplicar files.
- 25: reutilitzar i complementar SifUnregisteredDashboardSchemaGuard;
no duplicar-ne el catàleg ni canviar silenciosament assertBefore ordinari.
Distingir snapshot amb cinc taules/zero CHECKs (el25 és no-op) de creació
canònica amb vuit CHECKs. El88 existent concilia posteriorment els absents;
no afirmar que el25 els ha creat si no ho ha fet. Qualificar recuperació,
postflight/replay i procedència dels estats admesos, no una allowlist genèrica.
- 26: índex no únic d’auditoria ACTION/REQUEST_ID/ID. Els dos triggers audit
legítims del21 s’han de conservar i qualificar, no ignorar genèricament.

Previews futurs no acrediten execució: el23/24 no pot bloquejar el pla inicial
perquè falta encara la taula del22; l’ordre i les postcondicions la requereixen
abans d’executar-los. Al replay del22 només admetre les ampliacions exactes
23/24 seleccionades i qualificades, sense rebutjar-les ni acceptar extres.
No vincular al context immutable una presència física que el22 ha de crear.

Proves locals a MySQL aïllat: absents/exactes/parcials/divergents, context,
índexs no únics, dades existents, preflight/dry-run, interrupció i replay,
registre només després de postcondicions i límit següent no qualificat.
Dumps, deltes i fingerprints privats fora de Git. UC011 conserva importador
i custòdia propis. DOCUMENTAT aquí; IMPLEMENTAT/PROVAT només amb evidències
reals. Cap certificació global o d’hosting per ampliar un prefix.


Assaig incremental addicional autoritzat dins la prova local: sobre la còpia
acreditada del tall17 amb ledger78, restaurar fidelment les89.069 files de
`sif_audit_event` del mateix backup, només si la taula és buida i sense FK o
triggers. Cap camp o ID sintetitzat; no restaurar cegament les operacions o
pagaments amb dependències fiscals. El corpus és de294.413 originals en
quatre taules, amb els63.977 claims ja existents. Nou pla26 i registre només
canònic; comparar totes les columnes carregades,78 registres previs/timestamps,
singleton i comptadors abans/després. No és una emissió fiscal, restauració
de totes95 taules amb dades o certificació d’orfes globals. Rebut17 i fonts
publicades es contrasten via commit b78161b0fd892e07249b3b76040f0b782a1c1678;
mai exigir que els helpers mutables actuals siguin encara els del tall17.


Reforç de la procedència del25: el binding immutable conserva el perfil
estable revisat LEGACY_ZERO_CHECKS o CANONICAL_CREATION_OR_COMPLETE. Absència,
CREATEs parcials i final canònic comparteixen el segon; canviar entre perfils
requereix nova revisió. No reclassificar un final canònic que perdi els CHECKs
com a antic abans de registrar-lo. Fins al24, cap camp/consulta nous.
L’assertBefore ordinari es conserva. És una correcció tècnica de la comprovació
de procedència exigida més amunt, sense nova regla comercial o fiscal.
