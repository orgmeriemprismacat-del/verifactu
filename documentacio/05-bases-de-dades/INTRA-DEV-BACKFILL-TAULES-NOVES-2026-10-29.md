> **ADDENDA 29/10/2026 (font real recuperada).** La declaració anterior «els exports disponibles no contenen registres» ha quedat superada per l'export original `intranet_prisma (3).sql` amb 1.896 files de 10 taules. [Recompte, deltes offline, anomalies RBAC i separació de credencials](INTRA-DEV-REGISTRES-REALS-2026-10-29.md). Els SQL amb dades continuen **privats, fora de Git**, i cap MySQL no ha estat modificat.

# INTRA-DEV · revisió de dades per a les taules noves (29/10/2026)

**Estat:** backfill RBAC preparat en SQL privat generable i cinc CHECK candidats. Sense execució de BD real, sense cutover d'autenticació i sense activació de notificacions. Àmbit de PR #1410. Les propostes semàntiques noves resten **PENDENTS DE VALIDACIÓ**.

## Evidència física

- Font `intranet_prisma (2).sql` (10/10/2026): **14 taules MyISAM i cap INSERT**.
- Destí `intra_dev (2).sql` (28/10/2026): **17 taules InnoDB i cap INSERT**.
- Onze taules legacy amb nom conservat: `apartats`, `codis_errors_intranet`, `entitats`, `entitats_resp`, `funcionalitats`, `motiu_canvi`, `params`, `pendents`, `rols`, `usuaris` i `xarxes_dates`.
- Antigues excloses (no restablir): `apartats_`, `calendari_moduls` i `model_calendaris`.
- Sis noves a la BD existent, més el contracte de camps additius de `motiu_canvi`.

## Dades a incorporar a les sis taules noves

| Taula | Font / transformació | Estat |
|---|---|---|
| `intra_user_role` | `usuaris.ROLS` separat amb `\|`; validar cada ID contra `rols.ID`, crear la parella usuari-rol que falti | Backfill automatitzable i **sense sobreescriptures** després d'importar la font amb dades reals |
| `intra_apartat_permission` | `apartats.ROLS_VISUALITZAR` → `READ`; `ROLS_EDITAR` → `WRITE`; `ROLS_ENVIAR_MSG` → `SEND_MESSAGE` | Backfill candidat; **mai** inferir `APPROVE` o `ADMIN` |
| `intra_role_permission` | `funcionalitats.ROLS` → permís candidat `READ` | Requereix validació semàntica: accés legacy no demostra dret d'escriptura o aprovació |
| `intra_sif_action_journal` | Només peticions/ACK futurs amb usuari intern resolt, clau d'idempotència i hash real del snapshot | **No** fabricar peticions ni reconstruir hashes des de motius/factures històrics |
| `notificacions` | Projecció autoritzada d'incidències SIF amb clau d'origen única i timestamps reals | **No** importar `pendents` com si fossin incidències SIF. El sincronitzador alternatiu `sync-sif-incidents.php` està desactivat (#819) |
| `notificacions_usuaris` | Destinataris amb rols explícitament aprovats i vigents, després de consolidar `intra_user_role` | **No** enviar avisos a tots els usuaris ni inventar marques de lectura/descart |

La columna `ASSIGNED_AT` o `CREATED_AT` en noves files és **el moment de migració**, no la data històrica del dret. Les tres taules RBAC no substitueixen encara els camps legacy ni alteren l'autenticació en execució.

## Onze taules de base: importació abans del backfill

Els dos exports són només DDL: per omplir `rols`, `usuaris`, `apartats` i `funcionalitats` fa falta un snapshot **autoritzat amb registres** de `intranet_prisma` o SELECT privat sobre la font. Migrar els onze objectes preservant ID, text, períodes i referències, amb PK/hash i diferències revisades; sense `REPLACE`/`TRUNCATE`/`DELETE` generalitzats.

Proteccions especials:
- `usuaris` conté contrasenyes legacy reversibles; no copiar-les a DEV sense política de privacitat, aïllament i migració d'autenticació.
- `params` d'INTRA és diferent de `params` de WEB (el login legacy consulta també WEB); no traslladar secrets ni URLs operatius de producció a DEV.
- `entitats_resp.ID_RESP` és un grup versionat, no un PK únic. `pendents.QUI` és textual i no és l'ID d'usuari acreditat.
- `motiu_canvi` es conserva. Migrar els sis camps històrics sense inventar `SIF_UUID_EVENT`, `ACTOR_ID`, `CORRELATION_ID`, `ID_INSC_DESTI`, `REASON_CODE` o `OCCURRED_AT`; `ANTIBUG INT` no és una data. Enllaçar esdeveniments SIF només amb correspondència unívoca comprovada.
- `xarxes_dates` i `codis_errors_intranet` han de conservar les dades originals, no seeds ficticis.

## Deriva del DDL de taules noves

Al dump físic del 28/10 no figuren `CHECK`, tot i que el greenfield i els SQL de notificacions els especificaven. Les cinc restriccions candidates són `chk_intra_apartat_permission`, `chk_intra_permission`, `chk_intra_sif_action_status`, `chk_intra_notif_severity` i `chk_intra_notif_action`. El diagnòstic `intranet/database/diagnostics/2026_10_29_intra_dev_constraints_readonly.sql` verifica presència i valors incompatibles. El DDL `intranet/database/migrations/2026_10_29_000004_intra_dev_constraints_CANDIDATE.sql` és **manual, NO executable a cegues ni en sèrie**: ALTER fa commit implícit, requereix còpia/assaig i absència prèvia de cadascuna.

A `notificacions` la migració de 11/10 inclou `ORIGEN_UPDATED_AT` i `idx_intra_notif_source_version`, mentre que el greenfield i l'export físic no. El projector actual comprovat no escriu aquest camp. Per ara **no** incorporar-los automàticament: primer conciliar contractes i writer canònic.

Els esquemes `uc130_*.sql` són **candidats REVIEW separats**, no taules instal·lades d'`intra_dev`. No crear dades de grups comercials retrospectivament ni activar-los des d'aquesta migració.

## Procediment de dades RBAC ja implementat

1. Importar/conciliar **primer** els onze objectes legacy amb una font de dades completa i autoritzada (no disponible en els dumps).
2. Executar en phpMyAdmin amb usuari SELECT `intranet/database/diagnostics/2026_10_29_intra_dev_rbac_readonly.sql`: recomptes, tokens no canònics, rols inexistents, duplicats, avisos i integritat. No avançar davant d'ambigüitats.
3. Executar **en privat** `intranet/database/diagnostics/2026_10_29_intra_dev_rbac_snapshot_PRIVATE_readonly.sql`. Copiar l'únic JSON de IDs i literals de rol a un fitxer local **fora de Git**. Mai incorporar al repositori ni a issues.
4. Preview: `python3 scripts/migration/prepare_intra_rbac_backfill.py --input /privat/intra_roles.json`. L'eina comprova que les fonts coincideixen amb rols coneguts i que les taules normalitzades no tenen privilegis extras; calcula les files absents i SHA-256 de la foto. No es connecta a cap BD.
5. **Només amb autorització semàntica específica per a READ de funcionalitats**: `python3 scripts/migration/prepare_intra_rbac_backfill.py --input /privat/intra_roles.json --emit-sql /privat/seed_intra.sql --approve-sha256 HASH_PREVIEW --approve-function-read`.
6. L'SQL generat comprova cada registre d'origen amb `SHA2`, fa INSERT només si no existeix la clau i **acaba en ROLLBACK per defecte**. En un clon MySQL 8, revisar resultats, gates i recompte de files abans de qualsevol canvi manual del rollback a commit.
7. Reexportar i tornar a analitzar: `missing_rows`=0; comparar permissions legacy↔normalitzats, revocació i accessos abans del cutover. Mantenir els lectors legacy desactivats respecte a les noves taules fins que es validin.

**Proves:** `python3 -m unittest -q scripts/migration/tests/test_prepare_intra_rbac_backfill.py`: 9 casos sintètics PASS en local, sense MySQL ni PII. Fonts i tests de GitHub revisats per SHA de blob contra els executats. El SQL de MySQL requereix encara prova real en una BD descartable.

**Risc de concurrència:** canvis a les fonts entre preview i execució fan ometre INSERT per SHA2; no interpretar menys files com a èxit. No hi ha transacció distribuïda WEB/INTRA/SIF. Sense instantània autoritzada amb dades reals, **no declarar INTRA migra-da**.

## Catàleg de deu taules UC-130 que NO són dins l'export actual

Els quatre fitxers de `intranet/database/schema-candidates/uc130_*.sql` proposen deu taules: `uc130_commercial_group`, `uc130_membership`, `uc130_commercial_line`, `uc130_commercial_draft`, `uc130_confirmation_journal`, `uc130_audit_event`, `uc130_owner_checkout_request`, `uc130_payment_handoff`, `uc130_payment_handoff_request`, `uc130_uc107_association`. Són candidatures DDL no certificades ni autoritzades per a la migració actual, no fonts per fabricar grups, pagaments o drets. Cal integrar i provar els UC propietaris abans d'incorporar aquestes taules com a següent fase.
