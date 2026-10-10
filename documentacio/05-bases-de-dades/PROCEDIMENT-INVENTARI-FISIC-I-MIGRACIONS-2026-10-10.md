# Inventari físic i preparació de migracions · PrisMa / SIF

**NOVA EVIDÈNCIA ESTRUCTURAL (10/10/2026):** s'han rebut exports productius només estructura de `gestio` (80 taules) i `intranet_prisma` (14 taules). Les BDs WEB/INTRANET DEV/PRE estan buides segons l'equip; hi ha quatre SQL preparats per inicialitzar-les de forma explícita. [Procediment de bootstrap dels entorns buits](BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). La inspecció dels quatre hosts i el desplegament continuen pendents. L'afirmació anterior «no tenim DDL» es refereix a l'estat històric d'aquest document, no a la nova evidència adjunta.


**Estat:** preparació documental + consultes de només lectura versionades. **No executat** contra cap dels hosts. Data: 10/10/2026.

## 1. Abast i matriu física

| Canal | DEV | TEST | PRE | PROD |
| --- | --- | --- | --- | --- |
| PAY/SIF | `sif_dev` | `sif_test` | `sif_pre` | `factures` |
| WEB | `web_dev` | No declarat | `web_pre` | `gestio` |
| INTRANET | `intra_dev` | No declarat | `intra_pre` | `intranet_prisma` |

La declaració de noms **no verifica** estructura ni presència al servidor. No confondre **BD** PAY `factures` amb **taula** WEB `gestio.factures`. Els `sif_legacy_test` i `sif_legacy_intranet_test` de la suite local són fixtures, no BDs oficials de desplegament.

## 2. Eines preparades (només consulta)

1. **[Inventari global i per schema, a phpMyAdmin](diagnostics/inventari-10-bd-readonly.sql)**: els 10 noms, taules, columnes, índexs, FKs, constraints, triggers i camps legacy rellevants. No fa DDL ni DML.
2. **[Inventari PAY/SIF detallat](../../sif/database/diagnostics/2026_10_10_readonly_mysql8_inventory.sql)**: model SIF, columna/índex/constraint/trigger i presència del ledger.
3. **[Gate de col·lisions](../../sif/database/diagnostics/2026_10_10_schema_collision_gate_readonly.sql)**: determina si la taula `course_change_event` té forma legacy o nova i mostra els contractes de `reconciliation_run` i `reconciliation_item`.
4. **[Diagnòstic CLI PAY](../../sif/scripts/inventory-schema-readonly.php)**: compara migracions Git amb el ledger real i inventaria taules/columnes. **Opcional**, requereix PHP CLI i DSN explicit; mai es publica a `public/`. En PROD exigeix el consentiment explícit `SIF_SCHEMA_EXPECTED_DATABASE=factures`, sense poder mutar taules. El resultat `inventory_ok` **no** és una declaració de compatibilitat de constraints ni d'autorització per desplegar.

### Protocol phpMyAdmin (sense SSH)

Per a **cada una de les deu BDs**, entrar al hosting corresponent i:

1. Seleccionar la BD al panell lateral de phpMyAdmin. Confirmar que es mostra exactament el nom esperat; registrar host lògic, entorn i data.
2. A la pestanya SQL, enganxar l'script `inventari-10-bd-readonly.sql` i executar-lo. La primera consulta d'identitat ha de retornar `DATABASE()` amb el nom seleccionat. Si surt buit o inesperat: **STOP**.
3. Exportar els resultats de `information_schema` com a evidències **només d'estructura**; si és més pràctic, usar *Exportar > Personalitzat > SQL > només estructura*, incloent taules, índexs, claus foranes i triggers. Comprovar que l'export no inclou INSERT/dades.
4. A `sif_dev`, `sif_test`, `sif_pre` i `factures`, afegir l'script SIF de contractes. Consultar el ledger `sif_schema_migration` **només si existeix** (el fitxer inclou la consulta comentada). Guardar noms+SHA; els noms/hashes no són secrets, però no publicar camps de dades personals.
5. Documentar un estat per parella host+BD: **visible**, **no visible**, **estructura exportada**, **migracions verificades**, **collisions**, **permisos pendents**. `NOT_VISIBLE_OR_MISSING` no prova absència; els privilegis poden ocultar un esquema.
6. **NO** executar `run-migrations.php`, SQL `CREATE/ALTER/DROP`, seeds, UPDATE, INSERT ni reset per obtenir aquesta evidència. No executar scripts de test destructius contra cap de les 10 BDs.

Les bases estan repartides per entorn i servidor: **NO** interpretar que l'execució de la consulta des d'un host ha de mostrar necessàriament les deu.

## 3. Migracions: què podem preparar ara i què no

**SIF:** la font executable és `sif/database/migrations/`; hi ha migracions històriques amb ledger de noms i SHA. Els CREATE incompatibles no es resolen modificant els fitxers antics. La proposta `2026_10_04_000034_prepare_course_change_event_legacy.sql` i les 8 proves locals consten a **PR #391**, pendent de reconciliació i d'aprovació amb el main actual. **No duplicar aquest nom ni introduir un segon hash** en una altra PR. La correcció no implica per si mateixa que els writers legacy de canvi de curs ja estiguin adaptats.

**Reconciliació:** el primer CREATE de `reconciliation_run` i `reconciliation_item` (09/15) defineix la baseline de les instal·lacions seguint ordre. El CREATE posterior `IF NOT EXISTS` d'octubre no la transforma. No es proposa `ALTER` fins a obtenir el DDL físic real i confirmar la necessitat amb `TpvReconciliationRepository` i `TpvReconciliationService`. Qualsevol nova migració serà additiva, sota nom nou i amb test d'upgrade.

**WEB:** `web_dev`, `web_pre`, `gestio`: conservar taules legacy i informació d'operació; no crear de nou `factura`, `payment_transaction`, cues AEAT ni hash chain com si fossin WEB. Identificar per UC les columnes, índexs i FK que exigeix cada adaptador de `inscripcions`, `factures`, `curs`, packs, regals, promocions i evidència JASOM. Sense DDL real, cap migració executable correctament justificada.

**INTRANET:** `intra_dev`, `intra_pre`, `intranet_prisma`: conservar usuaris, rols i operativa; verificar `apartats`, `entitats`, `entitats_resp`, `params`, `usuaris`, i les taules que consumeixen els UC de pagament/canvi/baixa. La selecció DEV/PRE per rol **no prova** quina connexió DB s'ha obert; comparar-les en runtime abans de l'E2E. Les accions fiscals es fan via SIF/bridge segur.

**TEST:** només `sif_test` està confirmada. No simular un entorn WEB/INTRANET TEST utilitzant `gestio` o `intranet_prisma`. Per proves E2E TEST preparar fixtures sintètiques i aïllades amb contracte documentat.

## 4. Matriu de proves abans de qualsevol ALTER

| Gate | Resultat necessari | Estat |
| --- | --- | --- |
| Connexió al nom físic correcte | `SELECT DATABASE()` en cada host amb compte sense DDL | NO VERIFICAT |
| Taules/columnes/índexs/FK/triggers | Export només estructura per cada BD | NO VERIFICAT |
| Ledger i SHA de PAY | Match de cada fitxer SQL i registre efectiu | NO VERIFICAT |
| `course_change_event` | Contracte compatible, dades legacy preservades, upgrades aïllats | BLOQUEJAT (PR #391) |
| `reconciliation_run/item` | Contracte únic demostrat, incloent índexs i FKs | BLOQUEJAT |
| WEB/INTRANET legacy | DDL de referència contrastat amb PHP/JS i UC | NO VERIFICAT |
| Backup/restauració | Restauració provada, amb hash i un rollback practicable | NO VERIFICAT |
| Migració a DEV/TEST/PRE | Gate, prova MySQL 8, owner, commit, evidència | NO EXECUTAT |
| PROD | GO/NO-GO i autorització fiscal/operativa explícita | NO AUTORITZAT |

## 5. Criteri de lliurament d'una migració de WEB o INTRANET

Per cada UC i canvi real confirmat: propietari WEB/INTRANET; taula + columna/index/FK; DDL actual; DDL final; motiu; regla d'idempotència; estat DEV/PRE/PROD; backup; prova en còpia aïllada; efectes sobre dades ja existents; pas d'aplicació; verificació posterior; pla de recuperació. Mai inventar DDL a partir de noms de variables o captures.

**Evidència pendent indispensable:** exports reals *només estructura* dels 10 esquemes, o resultats equivalents de `information_schema`. Fins aleshores no és possible comparar l'estat real amb GitHub ni garantir migracions segures per a WEB/INTRANET/PROD.
