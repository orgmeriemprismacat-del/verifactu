# DEC-MIGRACIO-ASSAIG-REPRODUIBLE-2026-10-16-01

**Estat:** ACORDADA per Meriem, 16/10/2026, abast de preparació i assaig.

## Aprovació i problema

La responsable demana comprovar si les migracions permeten repoblar una taula/BD buida abans del traspàs a producció i «revisa si tenim aquestes migracions i sino preparar-les». Ha aclarit expressament que `inscripcions.ENTITAT` buit és normal, a diferència de la identificació d'entitat a les factures.

## Regla i abast

- Inventariar separadament DDL, transformació des de l'origen, restauració de snapshot ja preparat i cutover productiu.
- Preparar una restauració reproduïble del snapshot SIF aportat únicament a un esquema aïllat `sif_test_rebuild_*`, entorn `test` o `local`. No buidar ni reconstruir els DEV/PRE/PROD existents.
- Conservar les identitats del snapshot, inclosos UUID i IDs referenciats; no deduir un cobrament de `DATA_PAGAMENT`, de `PAGAMENT` acumulat o de l'estat acadèmic.
- Preservar les resolucions i els pendents com estan al snapshot. La restauració no els converteix en dades verificades externament.
- No filtrar les inscripcions per `ENTITAT` buit/NULL ni emplenar aquest camp per poder-les importar. Les 137 inscripcions fora de l'arxiu SIF al tall són una diferència de cobertura **de causa no determinada**, no dades incorrectes per aquest camp.
- La reconstrucció des de l'origen exigeix recuperar i versionar els scripts/manifests locals de transformació. El snapshot no els substitueix ni acredita que existeixin.
- No copiar el ledger de migracions, la cadena fiscal, els comptadors o els singletons de versió des d'un altre entorn. La identitat legacy UC-011 i les seqüències de cutover es reconcilien com a passos explícits.

## Alternatives

Descartat repetir SQL manual no versionat o reinterpretar l'històric per inferir cobraments. No s'autoritza executar el runner general en PROD ni posar `SIF_ENV=local` per apuntar a una BD productiva. La restricció productiva existent queda vigent.

## Traça i estats

- Base revisada: `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
- [Procediment i inventari](../../documentacio/07-operacio-i-desplegaments/MIGRACIO-HISTORICA-REPRODUIBLE-2026-10-16.md).
- `scripts/migration/historical_replay.py`: preparador i reproductor exclusiu d'assaig de snapshot, no migrador fiscal de negoci.
- DOCUMENTAT/IMPLEMENTAT: branca d'aquesta tasca. Proves Python/SQLite separades de MySQL; evidència en el dossier.
- MySQL 8, transformació completa des de l'origen, cutover i PROD: no verificats, sense activació ni desplegament.

Aquesta decisió no defineix tractament fiscal nou ni resol rectificatives, pagaments o emissors dubtosos. No substitueix DEC-GOV, UC-010 ni UC-011.
