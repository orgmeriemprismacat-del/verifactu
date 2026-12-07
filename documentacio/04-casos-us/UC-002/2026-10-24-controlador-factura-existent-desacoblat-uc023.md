# UC-002 · Controlador de cobrament ordinari separat del mòdul UC-023

**Data:** 24/10/2026. **Objectiu:** tancar una dependència de càrrega de codi que afectava el camí de cobrament sobre factura ja emesa. Aquesta correcció no habilita pagaments ni constitueix acceptació de la primera F1.

## Defecte verificat

A `main@87fcef75bb110d63a8634a72c426b5247b533ca3`, el controlador `intranet/ajax/alumnes/efectuarPagament.php` exigia `Uc023FirstFractionIssueGuard.php` **incondicionalment**, abans de decidir entre `ISSUE_AND_PAY` i el cobrament sobre factura existent. El fitxer no existia a `main` (perquè és un lliurable de la branca UC-023). Amb un eventual cutover del 503, això hauria acabat en error de càrrega fins i tot per a una factura F1/A prèviament emesa.

## Correcció implementada

- El `require_once` del guard UC-023 es trasllada **dins l'únic camí `ISSUE_AND_PAY`**. El cobrament sobre F1/A no n'importa la classe ni la requereix; totes les revalidacions de SIF i controls de factura existent es preserven.
- Si el fitxer UC-023 falta, és un enllaç simbòlic inesperat o no defineix la classe, l'acció `ISSUE_AND_PAY` falla controladament amb 503 **abans de cap dispatch**. No es substitueix el guard fiscal per una permissió per defecte.
- Les barreres inicials incondicionals 503 del controlador i 410 dels GET mutadors continuen intactes. Els flags dels pilots segueixen OFF i `SAVE_SEND` correspon al front d'Intranet.
- `sif/tests/run-uc002-shared-core-release-fence-no-db.php` amplia la verificació estàtica amb l'ordre de càrrega, absència de dependència global i el comportament de fallada tancada quan falta UC-023. Aquest script no incrementa el catàleg oficial de 24 suites.

## Estat de lliurament

**Implementat en branca:** correcció del controlador i porta de regressió estàtica. **No s'atribueix com a executat** `php -l`, el test nou en un checkout complet, les 24 suites, MySQL8 ni HTTP. Aquestes comprovacions queden a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239), amb un cas explícit de simulació d'absència del fitxer UC-023 i un altre amb UC-023 integrat.

**Propietat:** UC-002 només separa les dependències en el consumidor. UC-023 continua propietària del guard, del contracte fiscal de primera F1 i del seu emissor. No s'hi duplica codi ni es fusiona la PR global #1218. **No GO / sense DDL, FTP, AEAT, SMTP, pagaments ni activació.**
