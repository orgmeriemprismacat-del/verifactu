# C51 · Perfil alternatiu d'estructura SIF sense triggers

**Data:** 07/11/2026 · **Estat:** perfil alternatiu requerit per la responsable; **NO executat ni certificat** · **Destí únic:** PAY-DEV `sif_dev` (UUID `3d870c36-e324-11e4-9158-002590e1d9aa`).

## Petició i observacions

La responsable declara que **no disposa de la capacitat de crear triggers** i demana continuar la migració **sense triggers**. La consulta de només lectura a phpMyAdmin confirma 59 files al ledger i **zero** triggers `trg_sif_version_activation_no_update` / `trg_sif_version_activation_no_delete`. Això no demostra directament el motiu del `PDOException` (no s'ha rebut SQLSTATE/MySQL errno), però acceptem com a requisit de desplegament que **no s'ha d'executar cap CREATE/DROP TRIGGER**.

El paquet unificat i el permís `APPROVED` anteriors **NO es poden tornar a utilitzar**. Corresponien a la migració canònica de 149 fitxers incloent-hi triggers; la nova arquitectura té un contracte diferent. El marcador de l'execució fallida s'ha de conservar i no s'ha de repetir el cron v1.

## Auditoria exacta del codi

S'han comparat **els 90 fitxers del pla original** amb els SQL immutables i els seus SHA256; la font de dades és el `c51-unified-reviewed-prefix90.json` aprovat per al diagnòstic global (SHA256 `e384bb74a1a4074041dd165f0d1a94b5aa427ef8c3c2c30375bee3fe8353ad3d`).

- **1** ja registrada en el prefix (USOC #1).
- **77** fonts pendents **sense instruccions CREATE/DROP/ALTER TRIGGER**. Són **candidates** d'un perfil alternatiu; no equivalen a 77 migracions segures d'aplicar directament.
- **12** fonts pendents del prefix contenen DDL de triggers i no es poden marcar com a executades en el ledger canònic.
- **1** font final addicional, `2026_11_04_000001_add_historical_invoice_coexistence_hold.sql` (hold #91), crea **dos triggers** i requereix una implementació diferent.
- Al final de la prova fallida constaven **59/149** migracions al ledger, **0** entrades noves. La primera pendent segueix sent `2026_10_04_000001_harden_uc010_version_governance.sql`.

### Dependències de les 12 fonts mixtes

Les fonts de governança afectades són:
- `2026_10_04_000001_harden_uc010_version_governance.sql` (dues sentències ALTER i triggers);
- `2026_10_04_000002_harden_uc010_singleton_state.sql` (ALTER, UPDATE i trigger);
- `2026_10_08_000001_harden_uc010_declaration_immutability.sql`;
- `2026_10_08_000003_normalize_uc010_declaration_status.sql` (ALTER, UPDATE i triggers);
- `2026_10_08_000004_harden_uc010_state_pointer.sql`;
- `2026_10_08_000005_harden_uc010_version_state_machine.sql`;
- `2026_10_08_000006_harden_uc010_authoritative_inserts.sql`;
- `2026_10_08_000007_harden_uc010_authoritative_clock.sql`;
- `2026_10_08_000009_harden_uc010_state_lock_version.sql`;
- `2026_10_08_000010_harden_uc010_activation_chain.sql`;
- `2026_10_08_000011_normalize_uc010_legacy_active_lock.sql`;
- `2026_10_08_000012_harden_uc010_activation_trace_immutability.sql`.

Les fonts de només triggers no requereixen un CREATE/TRIGGER substituït per SQL fictici. Les **mixtes** exigeixen separar els ALTER/constraints vàlids dels triggers i comprovar l'estat físic de les taules abans/després. No fer `DO 0` i registrar-les falsament com a completes.

## Disseny del perfil alternatiu

1. **Nou contracte d'estructura declarativa:** taules, columnes, generades, índexs únics, claus foranes i CHECK. Només instruccions explícitament admissibles de DDL **sense triggers** i fonts SHA immutables. El pla fa comprovació física de columnes, índexs, FK, CHECK i parells de dependències, no només comprovació de nom de taula.
2. **Revisió de dependències abans d'aplicar candidates:** els guards originals de prefix90 exigeixen **un ledger contigu** i metadades/privilegis de TRIGGER, per tant no es poden reutilitzar «saltant» les 12 fonts. Cal nova ruta dedicada que validi dependències sense manipular el ledger canònic.
3. **Registre del perfil alternatiu separat del canònic**, amb SHA de definicions i resultat físic, però a la **mateixa base de dades `sif_dev`**, sense crear una segona BD. Alternativament, registre privat immutable amb manifest de cada execució. `sif_schema_migration` conserva les 59 fonts originals; no s'hi faran INSERTs inventats.
4. **Substituts d'invariants dinàmics:** els `CHECK`, UNIQUE i FK només cobreixen invariants declaratives. La immutabilitat de `sif_version`, `sif_declaration`, `sif_version_activation`, el rellotge/cadena d'activació, i la protecció de `fiscal_sequence` del hold #91, necessiten protecció en **serveis PHP transaccionals, permisos SQL de mínim privilegi i auditoria**, abans de considerar el SIF funcionalment equivalent. Si un compte MySQL conserva UPDATE/DELETE directes, **el PHP per si sol no impedeix aquestes modificacions**.
5. **Certificació honesta:** un rebut propi `DECLARATIVE_SCHEMA_TRIGGERLESS_VERIFIED` seria possible **només** després de l'aplicació i postflight d'aquesta nova arquitectura. **Mai** `149/149 canonical` sense executar les 13 fonts amb triggers o substituir-les per migracions alternatives formalment versionades.

## Fet en aquesta intervenció

- Auditoria local **de només lectura** de 149 SQL i 90 fonts seleccionades amb SHA exactes.
- Afegida la classe `SifTriggerlessStructureProfile` (selector de fonts, lectura, zero PDO, rebuig de DDL de triggers) i test no-DB a la branca de PR #1606.
- **No** s'ha generat cap cron executable de migració, **cap DDL aplicat**, **cap nova BD** i **cap nou registre canònic**.

## NO-GO fins al perfil alternatiu executable

No executar el PHP unificat de C51 ni el seu permís APPROVED anterior. El script original conté i exigeix triggers. La classificació de 77 fonts no autoritza a executar-les sense validar les seves dependències, ni acredita el compliment de VeriFactu o els requisits de traçabilitat.

**Objectiu real de la següent implementació:** ruta declarativa especialitzada `sif_dev` sense cap intent de CREATE/DROP TRIGGER, amb migracions alternatives versionades, postflight físic i protecció transaccional d'invariants.
