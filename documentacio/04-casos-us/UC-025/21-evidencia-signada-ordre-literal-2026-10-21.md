# UC-025a — Evidència signada vinculada a una comanda literal

**Data:** 21/10/2026. **Estat:** correcció pròpia de #916 DRAFT, sense merge ni desplegament.

## Traça i motivació

- Base main consultada: `ab6bed85cbab626661c80c9c4a422af69f9535a3`; #916 abans d'aquest canvi: `cc7b8e935b16a492512eaeb694201117e909e00d`. #927 i #976 continuen propietàries de les seves classes i paquets, no modificats.
- `IdpagInspectionRepository::snapshot` retornava `redsys_signed_callback_evidence` per una llista `IN` de comandes obtingudes de `payment_transaction`, `redsys_notifications`, `fact_rels` i `redsys_payment_intent` del mateix IDPAG.
- Amb una col·lació MySQL insensible a majúscules, `e.DS_ORDER IN (...)` podia considerar iguals `AbC019` i `abc019` i mostrar a un operador evidència signada d'una altra comanda. La UC-025 no pot convertir una igualtat de col·lació en una prova d'identitat bancària.

## Correcció C-025A-SIGNED-DSORDER-LITERAL

- Es canvia únicament la consulta `signed_evidence` de la UC-025a: quatre `EXISTS` sobre les mateixes fonts amb `IDPAG = ?` preparat, `DS_ORDER = e.DS_ORDER` per conservar el filtre habitual i `BINARY e.DS_ORDER = BINARY <font>.DS_ORDER` per exigir igualtat literal. `LIMIT 201` i la posterior truncació a 200 es conserven.
- Els fixtures SQLite de workflow i HTTP tradueixen exclusivament els `BINARY` MySQL al predicat `COLLATE BINARY` del motor de proves. No s'afegeixen connexions entre hosts ni es modifica el model fiscal.
- `testInspectorSignedEvidenceUsesExactOrderIdentity` comprova que un IDPAG amb una intenció `AbC019` no importa l'evidència `abc019`. El runner `run-uc025a-signed-order-exact-no-db.php` inspecciona el SQL i els quatre paràmetres preparats sobre la classe completa; el Python SQLite prova col·lació NOCASE amb comparació literal per a cadascuna de les fonts.

## Resultats i restriccions

- El contracte del nou SQL ha estat inspeccionat de manera estàtica. Els runners es versionen amb el canvi; només es declararan PASS després de l'execució.
- **Pendent:** MySQL 8 real i tipus/collation efectiva, PDO SQLite de l'entorn de desenvolupament, HMAC/ACL/session d'Intranet, composició #927, permisos de fonts WEB/SIF i banc real. El canvi és de lectura exclusivament, sense emissió, cobrament o reparació.
- **SUPERADA PARCIALMENT** la descripció anterior de la consulta `IN` com a identitat d'ordre suficient. Conservar les decisions i dossiers històrics. No rebase/merge/FTP/DDL/flags/deploy.

## Evidència local posterior al commit (21/10/2026)

**8 PASS / 0 FAIL** en `python sif/tests/uc025a-signed-order-literal-sqlite-test.py`: `redsys_signed_callback_evidence` i cadascuna de quatre fonts de comandes amb col·lació `NOCASE`, exigint literalment `AbC019` i descartant `abc019` i un IDPAG aliè. Fitxer executat `git hash-object` = blob GitHub `93b1c99a1b96fb48eadb462dd93988d66a7f412a`. No és una prova de MySQL real; el nou runner PHP del repositori continua no executat. [Evidència](../../05-proves-i-evidencies/UC-025/2026-10-21-dsorder-literal-sqlite.json).

## Ampliació de la prova conjunta (21/10/2026)

S'ha ampliat el runner Python amb la consulta completa combinada de quatre `EXISTS` i quatre paràmetres de l'IDPAG, mantenint els vuit casos independents. Resultat real sobre SQLite `NOCASE`: **10 PASS / 0 FAIL**. Per a l'IDPAG 19 només retorna `AbC019`; per a l'IDPAG 20 només `abc019`. Fitxer executat byte-idèntic al blob `1757bb3562d619de48f797d7d192f44c7b0a7d1f`. **SUPERADA PARCIALMENT** la suficiència de la prova de 8 casos anterior, que queda preservada. [Evidència d'ampliació](../../05-proves-i-evidencies/UC-025/2026-10-21-dsorder-combined-sqlite.json). No és una prova MySQL o HTTP.

## Runner PHP executat sobre la classe completa

En un arbre temporal amb només un `bootstrap.php` de prova reduït, `php sif/tests/run-uc025a-signed-order-exact-no-db.php` ha executat `IdpagInspectionRepository` **complet** amb PDO sintètic: **9 PASS / 0 FAIL**. `php -l` del repositori i runner: **2 PASS**. `git hash-object` local: repositori `964dbe13600cbdadf405aa2780d5e0b1a8b7e32a` i runner `0b94969bc9f9888340c34baa01005b306d256022`, idèntics a GitHub. Comprova nou consultes de només lectura, quatre `EXISTS`, quatre predicats BINARY i quatre paràmetres del mateix IDPAG, sense MySQL. [Evidència](../../05-proves-i-evidencies/UC-025/2026-10-21-dsorder-php-native.json).
