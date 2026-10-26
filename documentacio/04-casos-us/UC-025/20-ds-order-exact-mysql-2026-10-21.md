# UC-025 — Coincidència literal de DS_ORDER en les tres lectures de conciliació

**Data:** 21/10/2026. **Estat:** canvi de codi en la mateixa PR #916 DRAFT, no integrat, no desplegat.

## Baselines i propietat

- Main d'aquesta auditoria: `ab6bed85cbab626661c80c9c4a422af69f9535a3` (mutable); #916 abans d'aquest increment: `a02af59ce959cfc5233baecc50fcbf3e888607cf`.
- `sif/src/Repository/TpvReconciliationRepository.php` és un component de la UC-025, prèviament a `main` (blob `db86789cd691af232887f88deb9cc34c048fd570`), sense propietat simultània de #927 o #976 en els fitxers modificats d'aquestes PR.
- `sif/src/Repository/RedsysNotificationRepository.php` és la font canònica de consulta per ordre i ja imposa `WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?` amb la mateixa ordre lligada dues vegades. No s'ha modificat.
- `AGENTS.md`, el registre/protocol DEC-GOV i les regles DEC-IDPAG/DEC-FRAC es mantenen; no aprovar cap política fiscal o bancària nova.

## Defecte C-025-DSORDER-LITERAL

Les tres lectures de `TpvReconciliationRepository` (`redsys_notifications`, `redsys_signed_callback_evidence`, `payment_transaction`) feien `WHERE DS_ORDER = ?`. Quan MySQL usa una col·lació no binària insensible a majúscules, una consulta per `00AbC912` pot trobar `00abc912`: dades d'una altra ordre podrien contaminar el diagnòstic o produir un fals `MATCHED`.

## Implementació selectiva

- Les tres consultes exigeixen tant `DS_ORDER = ?` (per conservar l'accés indexat) com `AND BINARY DS_ORDER = BINARY ?` (identitat literal). Es passa dues vegades la mateixa comanda, sense normalitzar majúscules, zeros inicials ni fer interpolació SQL.
- Les classes de test `Uc025MemoryPdo` i `Uc025HttpFixture` substitueixen només en el **fixture SQLite** el predicat MySQL `BINARY` per `DS_ORDER COLLATE BINARY`, conservant una comparació case-sensitive amb la mateixa identitat. No es canvia l'adaptador SQL productiu.
- `run-uc025-ds-order-exact-no-db.php` comprova les tres consultes i tots sis paràmetres mitjançant PDO/statement sintètics; `uc025-ds-order-literal-sqlite-test.py` prova el predicat traduït en taules SQLite sintètiques amb col·lació NOCASE.
- Un missatge `MISSING_SOURCE`/revisió és preferible a declarar una altra ordre `MATCHED`. No es crea o modifica `payment_transaction`, `factura`, ni es resol cap incidència automàticament.

## Proves i límits

- Prova SQLite executada localment sobre col·lació NOCASE amb `DS_ORDER` original/variants de caixa: 9 comprovacions conceptuals passades en la revisió del predicat. El nou runner Python és executable independentment; el runner PHP exigeix el checkout complet i encara no té PASS d'execució acreditat.
- **NO EXECUTAT:** MySQL 8 amb col·lació física efectiva, suite PHP íntegra/HTTP/mbstring/PDO SQLite, #927 audit gateway, real banc i entorn.
- **SUPERADA PARCIALMENT** la referència anterior a `WHERE DS_ORDER = ?` com a suficient per a consulta literal. Mantenir històrics i els altres gates de la #916. Cap merge, rebase, DDL, FTP, flags ni deploy.

## Evidència local posterior al commit (21/10/2026)

**9 PASS / 0 FAIL** en `python sif/tests/uc025-ds-order-literal-sqlite-test.py`: tres fonts amb col·lació `NOCASE` i tres variants de `DS_ORDER` per font; la consulta adaptada per SQLite preserva només la coincidència literal. Fitxer executat `git hash-object` = blob GitHub `f32e707d8b83cbc95cfe81715e724c8546e987b8`. No és una prova MySQL, HMAC, pagament o callback. [Evidència](../../05-proves-i-evidencies/UC-025/2026-10-21-dsorder-literal-sqlite.json).

## Runner PHP executat sobre la classe completa

En un arbre temporal amb només un `bootstrap.php` de prova reduït (sense alterar el codi productiu), `php sif/tests/run-uc025-ds-order-exact-no-db.php` ha executat `TpvReconciliationRepository` **complet** i un PDO sintètic: **10 PASS / 0 FAIL**. `php -l` del repositori i runner: **2 PASS**. `git hash-object` local: repositori `7260c4053b6d51978b1c46356f3e016fc7034a49` i runner `50264c45a9ff08309a41f9a99e3a958887806a3e`, idèntics a GitHub. Testa els tres predicats SQL i els sis paràmetres preparats; no executa MySQL. [Evidència](../../05-proves-i-evidencies/UC-025/2026-10-21-dsorder-php-native.json).
