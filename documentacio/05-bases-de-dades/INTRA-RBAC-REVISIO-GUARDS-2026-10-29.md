# INTRA RBAC — enduriment de la proposta, sense aplicació (29/10/2026)

**Estat:** IMPLEMENTAT en candidata de revisió, **NO aplicat** a cap BD, **NO activat** a l'autoritzador. Aquest lot parteix del front de migració #1410 a `5c825384824a3de37816dfe52697b1067e5ad8fa`. No modifica `main`, `original/`, `codi-drive/`, credencials ni el generador de dades base.

## Propietat i límits

- Únic propietari de generació de propostes: `scripts/migration/prepare_intra_rbac_backfill.py`. `generate_private_intra_delta.py` només prepara dades base i remet la revisió de permisos al front existent. No es crea cap segon motor RBAC.
- Font obligatòria: export **actual i posterior a la còpia de dades**, obtingut amb `export_intra_rbac_snapshot.py` o diagnòstic de lectura ja existent; mai el dump inicial buit com a font canònica per al backfill.
- `--compare-current` compara una segona reexportació privada íntegra i bloqueja el SQL si el destí ha canviat. El digest lògic ordena files segons PK, evitant falsos canvis per l'ordre de JSON_ARRAYAGG.
- El candidat SQL inclou un preflight conjunt de **quatre taules base i tres taules normalitzades**, amb recompte i comprovació exacta dels IDs/ACL/permissions revisats. `NULL` i `''` no són equivalents.
- Cada INSERT conserva la comprovació del camp d'origen i del rol existent, a més de `NOT EXISTS`; immediatament després captura `ROW_COUNT()`. Qualsevol zero o recompte inesperat exigeix REVIEW. També hi ha postflight conjunt de la simulació.
- **El SQL generat conté sempre ROLLBACK.** No és un aplicador, no té via aprovada de COMMIT i no certifica privilegis concedits. Sense bloqueig de writers, cap gate de simulació garanteix una futura aplicació concurrent.
- `funcionalitats.ROLS → READ` continua sense aprovació semàntica: les files es compten en el report però **no s'emeten ni tan sols en la simulació per defecte**. L'opció `--include-function-read-candidate` o l'àlies històric `--approve-function-read` només inclouen la hipòtesi en un ROLLBACK, mai constitueixen aprovació.
- `--partial-known-only` manté `REVIEW_REMAINING` per a cada ACL amb tokens desconeguts. No crea rols, no resol el significat i no activa permisos.

## Evidència privada de la font històrica

Dump `intranet_prisma (3).sql` SHA-256 `9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d`. En una comprovació local sense publicar identificadors, **13 rols**, 32 usuaris, 109 apartats i 44 funcionalitats; parelles candidates conegudes: **54** usuari-rol, **596** permisos d'apartat, **87** READ hipotètics. **Nou camps ACL** continuen anòmals, rols inexistents **10/11/12/72**, sense aprovació de reconstrucció. Els recomptes històrics 49/577/81 estaven desfasats i es corregeixen només com a informació.

## Validacions i proves pendents

El desenvolupament local previ d'aquest enduriment s'ha contrastat amb **22 tests sintètics Python PASS**, i un check offline de la font privada que verifica recomptes i que cap READ de funcionalitats apareix per defecte als candidats. **Aquesta evidència local no és una prova executada sobre els blobs remots d'aquesta branca.** La suite versionada aquí també requereix execució al mateix SHA, més assaig de la sintaxi SQL en **MySQL8 local descartable**. No hi ha proves de BD real, hosting, login, navegació, revocació ni cutover.

## Decisió i ordre pendent

1. Revalidar HEAD de #1410, decisions, fonts i hash del destí real; no confondre snapshots d'origen amb destí actual.
2. Revisar conflictes preexistents, dades zero, integritat d'entitats i còpia base amb `PASSWORD=''`, `params.VALOR=''`; provar i verificar en clon abans de demanar qualsevol aplicació real.
3. Reexportar el destí després de la còpia; executar l'analitzador i obtenir report privat de totes les anomalies; mai interpretar zero files inserides com a èxit.
4. Obtenir aprovació expressa i versionada de la semàntica dels READ de funcionalitats i dels ACL desconeguts, abans de crear un eventual **executor diferenciat** amb locks, quiescència, revalidació i postflight.
5. Preparar comptes/configuració només DEV i comprovar consumidors reals: `usuaris.ROLS`/menú legacy versus `intra_user_role` de notificacions. Cap activació d'autoritzador fins a acceptació independent.
6. Només llavors, amb autorització expressa posterior, valorar migració, desplegament i integració. Aquest lot **NO-GO per aplicar permisos**.

**Invariants:** no SQL a BDs reals, no dades personals ni secrets versionats, no canvis a `gestio.intranet`, no fusió de #1410.
