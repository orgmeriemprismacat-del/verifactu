# UC-090 · Previsualització multifactura, multifracció i multipagador — 26/10/2026

**Àmbit:** PR #1295 (DRAFT), només preparació aritmètica de la UC-090. **NO-GO** d'aplicació comercial, fiscal o econòmica. La decisió aprovada és \`DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01\`; aquest canvi no introdueix criteris nous ni assigna un superàvit a una persona sense prova.

## Necessitat concreta

El mètode històric \`LateDiscountSettlementPreview::preview()\` té una clau de pagador per línia. Pot representar la diferència d'una matrícula, però no **N cobrament/fraccions amb pagadors diferents per la mateixa línia**, ni conservar cada \`UUID_PAYMENT\`. No s'ha substituït aquest mètode perquè altres dependències el continuen emprant.

## Codi nou i connexió sense efectes

- \`sif/src/Service/LateDiscountMultiPayerSettlementPreview.php\`: rep línies comercials/fiscals congelades per factura/línia, reducció aprovada i **lots explícits** per \`UUID_MOVEMENT\`, \`UUID_PAYMENT\` i pagador; només accepta imports \`int\` en cèntims.
- Rebutja línies o lots duplicats, línies alienes, import aprovat que no coincideix amb la suma de rebaixes, pagaments que superen el preu abans del descompte, més retorns/crèdits/reversió que fons originals i pagadors incompatibles en un mateix cobrament.
- Dues fraccions del **mateix pagador** sobre una línia es poden sumar per a una **candidatura**. Si hi ha **dos pagadors a la mateixa línia**, identifica la quantitat no atribuïda, marca \`SHARED_LINE_PAYER_ALLOCATION_REVIEW\` i **no n'assigna cap import a cap dels dos**.
- Una factura amb deute i una altra amb superàvit es mostren separadament; no es compensen automàticament. Retorns, crèdits i reversions classificats es tenen en compte en cèntims; si la reversió coexisteix amb una sortida al mateix lot, el cas es bloqueja per revisar la doble comptabilització.
- \`LateDiscountUseCasePlanner::afterPaymentWithFundLots()\`: delega al nou previsualitzador, mantenint intacte el recorregut existent de \`afterPayment()\`. Aquesta és **una entrada de servei**, no una ruta HTTP pública ni un consumidor desplegat.

**Limitació deliberada:** el nou servei **NO** llegeix les bases de dades ni certifica que un conjunt de lots sigui complet, que les devolucions o crèdits imputats tinguin procedència correcta, que el pagador sigui legítim, que hi hagi dret econòmic ni que les factures estiguin fiscalment corregides. El caller futur haurà d'aportar les fonts canòniques WEB/SIF sota locks, cobertura SIF immutable i vigent, lineatge exhaustiu, aprovació comercial i resultat UC-074. L'empremta \`preview_input_fingerprint\` és diagnòstica, **no** prova d'autorització. Els quatre controls finals són sempre \`reconciliation_complete=false\`, \`payer_verified=false\`, \`fiscal_effect_authorized=false\`, \`financial_effect_authorized=false\`.

## Exemple verificat

Factura sobre matrícula: abans 100 €, després 80 €; 50 € cobrats → deute 30 € i cap superàvit. Si 60 € i 40 € són dos rebuts del mateix pagador, superàvit **candidat**, no liquidable, de 20 €. Si són de dos pagadors diferents, es detecten els 20 € però no se n'atribueix la titularitat sense un criteri i evidència autoritzats.

## Fonts exactes i verificació

| Fitxer | Blob Git comprovable |
|---|---|
| \`sif/src/Service/LateDiscountMultiPayerSettlementPreview.php\` | \`397c6d5a28a7d7569861ad19ccca0768c34d1a4d\` |
| \`sif/src/Service/LateDiscountUseCasePlanner.php\` | \`7dddee46a4604cff8c20ee0d0673d7492457295a\` |
| \`sif/tests/Unit/LateDiscountMultiPayerSettlementPreviewPureTest.php\` | \`3507b280917567af40b22c09853c891ae9e58d7d\` |

Localment, PHP **8.4.24**: **34 comprovacions PASS / 0 FAIL** sobre la classe i la delegació real de \`LateDiscountUseCasePlanner\`; \`php -l\` dels tres fitxers PASS. Les fonts locals tenen aquests mateixos blobs Git. [Evidència i com reproduir-la](../../05-proves-i-evidencies/UC-090/2026-10-26-preview-multipagador-offline.md).

## Mancances encara de desenvolupament, no de validació DEV

1. **Productor autenticat de Secretaria** per a l'aprovació comercial postcobrament, amb elegibilitat, retroactivitat, congelació d'imports i custòdia privada.
2. **Guard als productors WEB/PAY**, abans de lliurar el nou enllaç, coordinat amb els propietaris de CURS/PACK/GRUP.
3. **Adaptador d'evidència completa N:M** que construeixi les línies i lots des dels readers i journals existents, comprovi devolucions/crèdits/reversals externs i faci l'assignació del descompte per factura sense inferències. La previsualització no el substitueix.
4. **Classificació/execució fiscal** per factura via UC-074/UC-005, després verificació de pagador/representant i canal autenticat d'elecció; executor UC-028/029/105 amb selecció real de lots, outbox, terminal i recuperació. No duplicar els serveis canònics ni inventar una transferència bancaria.
5. Dependència del contracte exacte de cèntims del builder de saldo existent, que actualment encara fa conversions \`float\` en altres serveis.

**No executat:** MySQL 8, locks físics, integració HTTP, CSRF, HMAC, correcció fiscal completa, banca, AEAT, E2E i DEV. **No executat a l'entorn:** cap DDL, FTP, SMTP, flag, devolució, saldo o merge. La PR #1295 continua en esborrany fins a completar el codi pendent i validar la integració.
