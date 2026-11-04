# UC-011 · GATE 4 rebut sobre sif_dev — 04/11/2026

**Font:** sortida de phpMyAdmin facilitada per l'operador. No s'ha executat MySQL directament des del xat. No publicar secrets, identitats, dades fiscals individuals, UUID ni els dumps privats. Estat: **GATE4 FAVORABLE COM A CANDIDAT DE RECUPERACIÓ, NO-GO DDL/DML**.

## Requisit de l'estat inicial

La consulta GATE4 #1 confirma les precondicions explícites de `Uc010MigrationSafetyGuard::firstBlockRecoveryGovernance()`:

| Comptador | Observat | Esperat |
| --- | ---: | ---: |
| Versions de `sif_version` | 0 | 0 |
| Activacions `sif_version_activation` | 0 | 0 |
| Execucions `usoc_lifecycle_execution` | 0 | 0 |
| Files `sif_version_state` | 1 | 1 |
| Singleton `ID=1`, punter nul, `LOCK_VERSION=0` | 1 | 1 |

El resultat literal `CANDIDATE_FOR_EXACT_CANONICAL_RECOVERY_GUARD` és coherent amb l'estat requerit.

## Objectes estructurals ja existents

- `sif_version.ACTIVE_UNIQUE_GUARD`: tipus `tinyint`, `YES` per a null, `STORED GENERATED`; expressió de `case when STATUS='ACTIVE'` visible **retallada** en la sortida. No declarar igualtat de bytes completa a partir del text retallat.
- `sif_version.uq_sif_version_single_active`: índex únic (`NON_UNIQUE=0`) d'una sola columna `ACTIVE_UNIQUE_GUARD`, `BTREE` i `IS_VISIBLE=YES`. Metadades aparents coherents amb el recuperador.
- `chk_sif_version_status_uc010`, `chk_sif_version_activation_status_uc010`, `chk_sif_version_state_singleton_uc010`, `chk_usoc_lifecycle_operation`: tots de tipus `CHECK`, `ENFORCED=YES`. Els predicats apareixen alineats amb els esperats; el de `sif_version_status` és **retallat** i cal comparar-lo sense truncaments.
- Cap trigger retornat per `sif_version`, `sif_version_activation`, `sif_version_state` o `usoc_lifecycle_execution`. El recuperador té previstes les accions `CREATE TRIGGER` mancants, subjectes a preflight físic i permisos del futur executor.

Els GATE1 i GATE3 ja han detectat l'absència de registre al ledger per al primer prefix i la presència d'efectes UC010 anteriors sense registre canònic. **No repetir ALTERs originals ni completar el ledger a mà.** `MigrationRunner` més `Uc010MigrationSafetyGuard::firstBlockRecoverySql()` implementen el camí de recuperació que preserva les definicions exactament qualificades i aplica només els efectes que faltin.

## Següent control molt acotat

Nou [GATE5 SELECT-only](../../../sif/database/diagnostics/2026_11_04_uc011_gate5_exact_native_recovery_readonly.sql), cinc consultes per a:

1. Comptar les entrades del ledger (s'esperen 58 de baseline, cap dels vuit pendents i SHA de format correcte; això no substitueix verificar els SHA amb codi).
2. Comparar els set tipus/defaults/collations de governança essencials amb les signatures del guard.
3. Fer una comprovació binària **sense truncament** de l'expressió nativa generada, admetent les dues formes de representació MySQL 8 que admet el guard.
4. Comparar les quatre expressions CHECK exactes i l'obligació que USOC tingui encara el predicat inicial només `CANCELLATION`.
5. Detectar qualsevol de les 13 columnes predecessores omeses en el primer resultat GATE3.

Validació estàtica del fitxer Git: **5 sentències SELECT/CTE, 7 columnes de governança, 4 expressions CHECK i 13 columnes de prerequisits**, sense DDL/DML i amb metadades acotades explícitament a `sif_dev`. No s'ha executat aquesta versió a MySQL.

## Després de GATE5 (no executat en aquest pas)

- Planificar el primer prefix 8 des d'un checkout revisat de #1410+#1515, el manifest derivat dels originals amb SHA i el servidor/usuari real del runner. Només CLI amb `--plan --limit=8`, sense executar.
- Provar la composició i el replay/rollback/postflight en un MySQL 8.0.40 **aïllat i descartable**. Els 63.977 claims tècnics ja tenen concordança de font observada, però el ledger i el format físic requereixen prova real.
- Obtenir GO d'operació DEV per als vuit fitxers que inclouen UC010/USOC/AEAT/UC012. Sols després autoritzar `--execute` del mateix `MigrationRunner` amb `writers-quiesced` i comprovació final.
- El mode d'importació d'altres factures, rectificatives i pagaments és independent; cap reconciliació econòmica automàtica.

**Cap DDL, DML, PHP CLI remot, publicació, còpia de documents o merge a main ha estat executat per aquesta sessió.**
