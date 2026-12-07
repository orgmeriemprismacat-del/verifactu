# UC-017/018 — revisió local de les correccions de #1962

Data: 27/11/2026. Candidata: `0f60eaf6d39a6e0695ae269bb2e871c1aefcc14b`. Continuació de #1916/#2011. Integració de codi i acceptació d'entorn són estats independents.

## Evidència executada

PHP 8.4.24 CLI, sense MySQL ni connexió a dades de negoci.

- **25 PASS / 0 FAIL**: prova local aïllada dels mètodes `amount` i `assertMatchingAmount` de `RedsysGiftInvoiceService` mitjançant Reflection. Còpies exactes contrastades amb `git hash-object`: servei `3d4202a822ab08c36a7f99e1428f75c7f6f27d08`, DecimalAmount `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`, SifException `666b776e462322f5112b52908a178e9a026cc979`, interface `8052621891c92d1f6aebcebbb13fdb7cffdc3b0d`. Lint d'aquests quatre fitxers: PASS. Imports decimals i enters correctes, zero, negatius, floats, subcèntims, notació científica, coma, absència i discrepància amb import fiscal.
- **21 PASS / 0 FAIL**: harness PHP local amb els mètodes extrets `ensurePayer` (3139 bytes, FNV-1a 2d1ac8a5) i `relation` (955 bytes, FNV-1a b77a7c20), comparats amb la font de la candidata, i dobles PDO/repositori. 11 casos de PAYER: nou, replay actual/històric, document/nom/import/regal/font diferents, múltiples files, fila congelada absent, clau arbitrària. 10 casos de relació fiscal: NULL/buit/0, referència positiva i malformats. Això **no executa la classe completa ni el repositori SQL real**, no acredita concurrència.
- Revisió estàtica de `GiftEnrollmentStager`: guard caducitat abans de CLAIM/RESERVE, sota transacció; permet replay CONSUMED amb les comprovacions de destí existents. La prova d'integració `testExpiredGiftDoesNotClaimOrReserveBeforeRedeem` existeix però NO executada.

## Compatibilitat PAYER

El nou identificador s'obté del pagador declarat. En compres ja materialitzades per l'antic codi, s'admet reutilitzar exactament la clau antiga del comprador només si la fila PAYER congelada és única i coincideix la procedència, identificador del regal, NIF, nom i import, i la línia té la mateixa clau. No es canvien claus persistides ni es crea un segon pagador. La regressió MySQL `testGiftStagerReplaysHistoricalBuyerKeyOnlyForSameFrozenDeclaredPayer` s'ha afegit a la suite existent, NO executada.

## Límits i acceptació

- CI de la candidata: workflows failure; jobs rellevants `sif-tests` 140750230022 i `php-and-sif-tests` 140750229401 sense passos observables. No acreditar PASS ni diagnòstic de codi a partir d'això.
- Pendent: suites MySQL/PHP completes de REGAL, fixtures reals, concorrència i bloqueigs, callback Redsys TEST, factura/dret, migració històrica, HTTP, SMTP i DEV/PRE.
- Cap FTP, DDL, canvi de dades, AEAT, flags o desplegament autoritzat. No tancar UC-017/018. No aprovar polítiques de devolució, caducitat comercial o saldo residual.
