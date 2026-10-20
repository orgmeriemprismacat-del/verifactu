# UC-020a / UC-019 — Oferta USOC denegada, comprovacions SIF i lectura AP fail-closed

**Tall:** 20/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`; **main contrastat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **Front propietari:** [PR #1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052) (DRAFT). **No és una aprovació de tipus documentals 5–8 ni de decisions fiscals pendents.**

## Contracte i defecte reproduïble

El servei `UsocSecretaryDenialOffer` és utilitzat a la validació de Secretaria després de denegar USOC; determina si la nova oferta congelada és ordinària o Alumne PrisMa i conserva l'origen del preu. Abans de reclassificar, `assertNoSifEffects()` ha de descartar intents Redsys, finançament USOC, operacions comercials o línies de factura ja creades. El fitxer original del front (`sif/src/Service/UsocSecretaryDenialOffer.php@c43f802bcdf531b5dfb4db2966ceff61c3a2d3e4`) no comprovava `prepare/execute` d'aquestes quatre consultes. Amb `PDO::ERRMODE_SILENT`, `execute=false` seguit de `fetch=false` podria semblar **absència d'efectes SIF**, i la denegació podria avançar sense una comprovació real.

La preparació de l'oferta tenia el mateix problema a `curs`, `preu`, antecedents AP i `descomptes`: un error SQL podia semblar inelegibilitat o un catàleg buit. `store()` podia confirmar l'alta lògica de l'oferta després d'un `execute=false`; `validate()` llegia resultats sense verificar-los.

## Implementació tècnica selectiva

| Fitxer | SHA del blob |
| --- | --- |
| Servei original en #1052 | `c43f802bcdf531b5dfb4db2966ceff61c3a2d3e4` |
| Servei corregit en #1052 | `e82eb4c77330805218d1727547414aab7e90f7bf` |
| Runner nou `sif/tests/run-uc020a-usoc-denial-offer-pdo-offline.php` | `a2bc322f9865b51864617774379357143fb4cbe6` |
| Excepcions SIF reutilitzades | `666b776e462322f5112b52908a178e9a026cc979` |
| Domini de cèntims `DecimalAmount` reutilitzat | `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9` |

- `assertNoSifEffects()`: només un SELECT efectivament executat i buit pot permetre continuar; `false`, `PDOException` o SQLSTATE incert signifiquen **503**, mai permís d'escriptura. Conflicte financer real continua sent **409**.
- `prepare()`: lectures SQL validades a curs, tarifa base, història AP i tarifa del descompte; conserva el mateix criteri AP V2, origen, imports congelats i `DecimalAmount`.
- `validate()`: `fetchAll=false` o error PDO = **503**. Oferta realment absent o ambigua = **409**; snapshot correcte es retorna sense canvis.
- `store()`: `prepare/execute=false` = **503**; es conserva la `PDOException` si el driver la llança, de manera que el writer transaccional propietari de Secretaria pot revertir i conciliar el resultat (sense fingir un registre escrit). **No s'ha modificat `UsocSecretaryLegacyWriter` ni el tractament de duplicats fora d'aquest servei.**
- Comprovació explícita d'`idInsc` i `idpag` positius abans d'inspeccionar efectes econòmics; manté l'ordre de les quatre barreres i totes les sentències SQL.

**Procedència:** adaptació de la font SIF canònica, dins el front #1052. No s'ha tocat `original/`, `codi-drive/`, ni les PR propietàries #1060, #1143, #976 o #973. Cap nova política de preu, esdeveniments fiscals, rectificatives o canvi de pagador.

## Evidència executable

[Prova de 64 casos amb hashes exactes](../../05-proves-i-evidencies/UC-020/2026-10-20-usoc-denial-offer-pdo-64-pass.md). **PHP CLI 8.4.24**, classe de producció completa i les dependències `SifException` i `DecimalAmount` exactes; tres SHA comprovats amb `git hash-object`. **64/64 PASS**, exit 0; **4 lints PHP PASS** (fonts reals i runner).

La matriu cobreix quatre barreres SIF per `prepare/execute/fetch` falsos o excepcionals, absència legítima i error SQLSTATE, rebuig d'efectes financers reals, preparació de nova oferta ordinària/AP, fallades de cadascuna de les consultes, inserció de 13 paràmetres, excepcions PDO preservades i revalidació immutable del snapshot AP. **No és una prova del writer complet**, ni MySQL real o de l'outbox; aquestes proves continuen ajornades i no es poden atribuir a aquesta execució.

**Estat:** codi en PR DRAFT, PROVAT offline; **NO-GO** d'integració/entorn. Encara cal reconciliar #1060 i #1098 si canvien el mateix recorregut documental. L'UC-020b i P05 segueixen pendents de decisions fiscals i funcionals. Cap merge, DDL, flags, FTP ni desplegament.
