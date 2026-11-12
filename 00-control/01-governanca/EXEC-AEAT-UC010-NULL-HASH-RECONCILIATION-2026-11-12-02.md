# EXEC-AEAT-UC010-NULL-HASH-RECONCILIATION-2026-11-12-02

**Data:** 12/11/2026. **Estat:** AUTORITZAT DESENVOLUPAR; NO-GO DDL, root, fusió i enviament AEAT.

El mandat explícit «fem» és preparar la correcció dels dos BEFORE INSERT UC010 vulnerables a SQL NULL, la conciliació versionada de les 85 migracions i el seed, i provar en MySQL8 aïllat abans d'activar res a DEV. No autoritza inventar execucions, canviar dades fiscals, desplegar SQL ni relaxar el worker.

**Evidència:** V3 de 12/11 14:51 UTC: 145 SQL, 60 migracions registrades/hash correcte, 85 sense registre, seed sense registre, 2 registres fiscals amb últim hash/ordre concordants però sense auditoria de cadena completa. 16 triggers UC010 absents segons el compte; 192 CHECK ENFORCED, 169 taules InnoDB, 6 FKs UC010. UC010 té 0 versions/declaracions/activacions, singleton ID1 LOCK_VERSION=0 punter NULL.

**Decisió tècnica:** afegir una migració posterior que reemplaci només els triggers de versió i declaració afegint IS NULL al predicat IDEMPOTENCY_PAYLOAD_HASH. El guard exigeix els 16 triggers previs i rebutja reexecució parcial. Mantindre el SQL original immutable. Una segona migració amplia ACTION_CODE UC090 a mínim 40 preservant amplades majors i propietats; DEV ja té 40.

**Separació:** el seed fiscal canònic només es registrarà després d'execució real i comparació de la cadena; la migració UC087 a mínim 30 queda per a execució selectiva autoritzada. Les 85 pendents es reconcilien fitxer a fitxer amb efectes físics, índexs, triggers, dades/backfills i proves, sense atribuir-los execució que no es pot acreditar. Preflight i worker AEAT sense canvis.

**Rebutjades:** inscriure els 85 hash manualment, executar run-migrations.php sobre sif_dev abans de conciliar-los, restablir fiscal_chain_state, recrear CHECK/taules, substituir DEFINER per root permanent, tocar configuració global sense canvi administratiu, provar DDL sobre dades fiscals.

**Proves:** dos contractes PHP offline i un runner de proves mutacionals per a una BD descartable MySQL8 sif_test_uc010_*, amb ROLLBACK i rebuig explícit d'entorns/DSNs no autoritzats. Els tres fitxers de test han passat PHP lint, i els guards d'entorn/DSN de la prova MySQL han retornat exit 2 com s'espera. Les suites funcionals PHP i l'execució real MySQL8 continuen pendents, sense certificar l'entorn. GitHub/PR no equivalen a deploy. Segons configuració actual log_bin=1 i log_bin_trust_function_creators=0, l'autorització d'instal·lador/DEFINER s'ha de resoldre sense elevar el runtime.

**Dependència:** EXEC-AEAT-MIGRATION-RECONCILIATION-2026-11-12-01 i PR #1688, diagnòstic V3 ja a main.
