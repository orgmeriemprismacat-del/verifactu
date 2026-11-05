# Consolidació de branques i tancament tècnic — evidència C38

**Resultat:** resolució tècnica de cinc conflictes de les branques de treball
i reconeixement de **14 polítiques ja aprovades** al catàleg. Les dades reals
continuen pendents d'aplicació i de les revisions materials dels propietaris.
[Decisió C38](../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-BRANQUES-I-TANCAMENT-TECNIC-2026-11-04-38.md),
[matriu de tancament i propietaris](../05-bases-de-dades/MIGRACIO-CONSOLIDACIO-I-TANCAMENT-PENDENTS-2026-11-04.md),
[guia única](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
i [agregat publicable](migracions-4bd-2026-10-29/continuation38-consolidation-closure-proof.json).

## Consolidació autoritzada

La responsable ha demanat «consolidem blaques i tanquem els pendents».
C38 autoritza exclusivament consolidar #1410/#1441 i preservar-ne els dos
historials. Els pares requerits del commit de publicació són
`dfb205301e3ae7757a9118df32f1f4d57ca6e123` i `2dfad43bb0aed18dea643da2b8c656bae53c914a`.
Les cinc resolucions revisades conserven els quinze commits/set paths nous
de la principal, els onze tests originals del verificador i les tres
regressions C37. No s'autoritza merge a main, force-push, reescriptura
d'historial, aplicació a DEV, desplegament o activació.

Aquesta evidència qualifica l'arbre abans de publicar-lo; la identitat del
commit i els seus dos pares es comproven al rebut final de publicació.
No s'utilitza una igualtat d'arbre amb main com a prova d'integració.
La revisió canònica continua a #1410, DRAFT contra main. Les dues branques
de treball han de quedar al mateix commit consolidat mitjançant avenços
controlats, sense forçar refs. L'estat final de #1441 es registra tal com
el retorni GitHub; aquesta evidència no afirma que s'hagi fusionat aquella PR.

| Resolució revisada | Preservació acreditada |
| --- | --- |
| [MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md](../../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md) | Blocs de la principal i instruccions C37 preservats; ordre C38 afegit. |
| [MIGRACIO-VERIFICACIO-COMPLETESA-LOTS-NOFISCALS-2026-11-03.md](../../documentacio/05-bases-de-dades/MIGRACIO-VERIFICACIO-COMPLETESA-LOTS-NOFISCALS-2026-11-03.md) | Dossier propietari recuperat, amb abast i evidència històrica separats. |
| [README.md](../../scripts/migration/4bd-2026-10-29/README.md) | Entrada del verificador original preservada juntament amb les continuacions. |
| [test_verify_nonfiscal_batch_bundle.py](../../scripts/migration/4bd-2026-10-29/test_verify_nonfiscal_batch_bundle.py) | Onze mètodes originals amb AST idèntic i tres regressions C37. |
| [verify_nonfiscal_batch_bundle.py](../../scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py) | Verificador original conservat; excepció exacta dels dos journals coneguts. |

## Polítiques de taula tancades tècnicament

El classificador existent passa de **132 a 146 destins coneguts** i de
169 a 155 revisions de propietari. Les polítiques passen de 32 a 46;
les 95 fonts/903 camps, 301 destins i quatre SQL de recompte es conserven.
Cada tancament reconeix una autoritat exacta ja existent; no crea una
aprovació per poblar, deixar buida o modificar la taula.

| Taula reconeguda | Regla conservada | Evidència |
| --- | --- | --- |
| `sif_dev.course_change_event_legacy_20260915` | Preservar arxiu original; no inferir un model o dividir esdeveniments. | [Autoritat existent](../../sif/database/migrations/2026_10_04_000034_prepare_course_change_event_legacy.sql) |
| `sif_dev.sif_legacy_summary_projection` | Preservar estat/revisions/resultats UC047; cap història fiscal sintètica. | [Autoritat existent](../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql) |
| `sif_dev.sif_legacy_summary_projection_event` | Preservar estat/revisions/resultats UC047; cap història fiscal sintètica. | [Autoritat existent](../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql) |
| `sif_dev.sif_legacy_summary_projection_item` | Preservar estat/revisions/resultats UC047; cap història fiscal sintètica. | [Autoritat existent](../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql) |
| `sif_dev.sif_legacy_summary_revision` | Preservar estat/revisions/resultats UC047; cap història fiscal sintètica. | [Autoritat existent](../../sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql) |
| `sif_dev.sif_schema_migration` | Preservar ledger; només MigrationRunner pot afegir migracions completades. | [Autoritat existent](../../sif/src/Database/MigrationRunner.php) |
| `sif_dev.sif_seed_migration` | Preservar ledger de seeds; no executar ni adoptar seeds. | [Autoritat existent](../../sif/database/migrations/2026_10_08_000008_add_seed_migration_ledger.sql) |
| `sif_dev.web_invoice_relation_outbox` | Preservar outbox/resultats existents; cap backfill o replay històric. | [Autoritat existent](../../sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql) |
| `sif_dev.web_invoice_relation_projection_event` | Preservar outbox/resultats existents; cap backfill o replay històric. | [Autoritat existent](../../sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql) |
| `web_dev.fact_relation_maintenance_event` | Preservar esdeveniments UC044; cap canvi de mappings o backfill. | [Autoritat existent](../../web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql) |
| `web_dev.idpag_sequence` | Prerrequisit estructural existent; highwater posterior després de verify, sense reservar IDPAG. | [Autoritat existent](../../00-control/01-governanca/EXEC-MIGRACIO-IDPAG-PREREQUISIT-DADES-2026-10-29-07.md) |
| `web_dev.sif_legacy_summary_history` | Preservar estat/històric UC047 de WEB; cap reconstrucció històrica. | [Autoritat existent](../../web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql) |
| `web_dev.sif_legacy_summary_state` | Preservar estat/històric UC047 de WEB; cap reconstrucció històrica. | [Autoritat existent](../../web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql) |
| `web_dev.web_sif_integration_outbox` | Preservar cua UC111 i bytes originals; cap nova cua o replay històric. | [Autoritat existent](../../web/database/migrations/2026_10_26_uc111_outbox_commercial_snapshot.sql) |

Les 14 entrades mantenen `approved_empty_state=false`,
`automatic_data_write_allowed=false`, `current_rows_verified=false` i
`data_reconciliation_complete=false`. No són catorze migracions de dades
executades. El catàleg conserva les 155 revisions pendents sense convertir-les
en 155 migradors absents, taules runtime o estats buits acceptats.
El registre conserva els 169 casos inicials: 14 tancaments tècnics, 79 revisions
de preservació/conciliació actual, 75 d'autoritat de dades/operació i un dubte
de funció de `web_dev.estat`. Aquest últim es preserva sense crear un altre
mestre administratiu; el canònic continua a GESTIO.

## Proves actuals i evidència retinguda

| Comprovació | Resultat acreditat | Límit |
| --- | --- | --- |
| Python consolidat C38 | **488/488**, zero fallades/errors/skips, 35,162s; 129 fonts compilades | 59 pins de codi/50 contractes estables; connexions reals prohibides. |
| Fonts SIF C38 | **155/155**, 484 pins estables, 206,727s, current90-c38 | 148 SQL i classificació 86/4 conservats; cap SQL executat per aquesta passada. |
| MySQL C37 retingut | **10 casos previs**, quatre fonts de codi/Git comprovades | **0 casos MySQL nous en C38**; el runtime RAM anterior ja no hi és. |
| PHP propietari C35 retingut | **146 casos previs**, 14 fitxers de suite i 9 pins de contracte/Git comprovats | **0 casos PHP nous en C38**; cap reconstrucció del runtime ni nova execució. |
| Control estàtic i workflow | **69 fonts correctes**, YAML analitzat localment | No s'afirma GitHub Actions PASS. |

La retenció acredita els bytes exactes provats anteriorment; no és una nova
execució nativa, qualificació del hosting o prova de tota la migració.
MigrationRunner, el ledger i els 148 SQL canònics es preserven sense canvis.

## Paquet privat regenerat

La CLI integral acaba amb **exit0/747,871s**:
789 artefactes/58 directoris. Conserva 60 lots per 3.075 absències candidates
en 37 destins, i el pla C37 de 976 actualitzacions/2.790 camps/18 taules.
La prioritat dels arxius continua vigent, amb abans/després i rerelectura
idempotent; no s'han aplicat els UPDATE ni els INSERT a les BD reals.

El postflight offline acaba amb **exit2 REVIEW/220,612s**,
40 artefactes/sis directoris. Compara els dumps aportats; no són exports nous
després d'aplicar. Els 829 artefactes es rehashen independentment i el
carregador del pla reconstrueix els originals sense connexió a BD.
La reconstrucció real acaba en 136,711s;
la verificació independent completa, en 150,223s.
Els 670 fitxers UC011, el pla UPDATE i el dossier de dades són byteidèntics a C37.
El verificador complet dels chunks també s'ha executat sobre els 60 lots i
3.075 files: exit0/0,285s.
La CLI de tot el paquet pristí retorna exit0/2,253s.
Cap d'aquestes comprovacions aplica els UPDATE o acredita el destí viu.

ZIP privat complet: 790 fitxers inclòs el report/59 directoris, paths, bytes,
permisos, CRC i SHA verificats. Extracció real amb inodes nous i verify-package
**exit0/5,168s**, sense canviar els artefactes. Els dumps, deltes, plans, ZIP i hashes de dades són privats
i queden fora de Git. Verificar-ne el transport no executa la migració.

## Pendents de propietari i aplicació

Les **tres disposicions de configuració WEB ja queden tancades**:
`PRESERVE_EXISTING_DEV_AUTH_CONFIGURATION`. Als dumps aportats, les 190 files
DEV ja existien; les tres diferències corresponen a autenticació SMTP, no a contingut públic.
La regla existent exclou els seus valors del traspàs. No calen valors nous
per preparar la migració, ni un canvi de codi o una política nova. Aquestes
tres disposicions són separades dels 14 tancaments de polítiques de taula.
L'índex immutable manté les tres diferències excloses; no s'han acceptat els
valors de l'original com a substituts ni s'han validat SMTP, hosting o tots
els àlies. La configuració/contrasenyes INTRA inerts continuen separades.

| Pendent acreditat | Qui l'ha de resoldre i per què |
| --- | --- |
| 9 camps ACL: quatre amb rol absent del catàleg i cinc amb token buit | INTRA/permisos: decidir significat o mapping original. El parser existent reprodueix els casos; no s'ha acreditat defecte ni necessitat d'un altre migrador. No crear rols o grants, ni confondre buit amb el rol 0 vàlid. |
| Verificació operativa SMTP i configuració/contrasenyes INTRA | Àmbits operatius separats. La preservació dels tres valors WEB no acredita funcionament de correu, activació o provisioning INTRA. |
| Factures administratives 65 absents/31 divergents i material/identitats | Propietari de dades i UC011 #870: mantenir comparadors i handoffs; cap writer administratiu o importador fiscal paral·lel. |
| SIF superior a 14 LAB-ONLY | És un gate d'aplicació/entorn, no SQL que falti implementar. Els guards i els 148 SQL continuen; no ampliar aprovació per fer desaparèixer l'avís. |
| FK efectives, frescor, permisos físics i hosting | Aplicació posterior autoritzada: exports coherents i proves d'entorn. Desconegut no equival a zero orfes o a validació completa. |

DOCUMENTAT, IMPLEMENTAT i PROVAT localment en aquest abast. Cap SQL a
WEB/GESTIO/INTRA/SIF DEV o producció, canvi/reemissió de factura, cobrament,
registre/hash fiscal, AEAT, grant/seed, activació, desplegament o merge a main.
**Tancament tècnic de la consolidació i les 14 polítiques no equival a tenir
totes les dades migrades ni a resoldre les decisions materials dels propietaris.**
