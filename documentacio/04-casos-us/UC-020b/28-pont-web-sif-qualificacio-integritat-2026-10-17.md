# UC-020b · Enduriment del pont WEB→SIF i prova amb repositoris canònics

**Data:** 17/10/2026 · **PR #973 DRAFT** · main revisat `489c2bcff4a1dae1b95c369c171e817f199a1142` · base de branca `ccfa7dd93aec380d425d419826f75bdaaf3284bc`.

## Defectes i correccions

1. **Bloqueig d'execució real:** `SensitiveDiscountPendingCommercialStager::stage` declarava `PDO` sense namespace dins `Prisma\Sif\Service`. Ara és `\PDO`, compatible amb la connexió que `ConnectionFactory` retorna.
2. **Runner que no podia arrencar:** els repositoris canònics `CommercialOperationRepository` i `CommercialOperationPartyRepository` són `final`; el FakePDO original provava d'heretar-los. Ara el runner injecta **les classes finals reals** i el fake implementa el seu SQL d'INSERT i SELECT/locks, sense herència impossible.
3. **Integritat d'origen:** el SIF ja no considera suficient una cadena SHA-256 ben formada al rebut WEB. Reconstrueix l'academic key d'UC-107 amb les dades exactes WEB i verifica el `QUOTE_FINGERPRINT` del writer WEB (hash de request, tipus, curs, any, edició i imports), abans d'obrir la transacció d'alta comercial.
4. **Idempotència estricta:** un replay del SIF compara també moneda EUR, import de descompte, tipus de producte i clau d'idempotència, a més de la resta del snapshot. Canvis o un segon intent no coincideixen i retornen conflicte, sense crear una segona operació.
5. **Mai cobrar/fiscalitzar per configuració incorrecta:** es rebutgen etiquetes inequívocament econòmiques com `BILLABLE`, `READY_FOR_PAYMENT`, `PAID`, `INVOICED` o `SETTLED`. Aquesta comprovació és només una defensa negativa: els valors positius de classificació, rol i elegibilitat encara necessiten aprovació expressa.

## Proves

El runner `sif/tests/run-uc020b-web-commercial-stager-fakepdo.php` ara comprova el codi real dels repositoris i incorpora casos negatius de fingerprint/academic key/replay/fiscalitat. **El runner reescrit encara no té PASS acreditat en aquesta passada**: cal executar-lo amb els blobs exactes al checkout PHP complet. No s'han executat MySQL 8, permisos, API HMAC real o E2E.

Cap migració aplicada, flag activat, correu, pagament ni merge. La UC no es considera completada mentre el payment fence, decisions comercials/fiscals i UC-116 no estiguin integrats.
