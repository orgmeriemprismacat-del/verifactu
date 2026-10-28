# UC-090 — Descompte validat després de la compra

## Estat vigent, 28/10/2026

**Integració tècnica de main a la branca: COMPLETADA. Desenvolupament funcional global UC090: PENDENT. PR #1295 no fusionada a main. Sense desplegament.**

L'estat funcional no es bloqueja per les proves d'entorn ajornades. Es manté pendent perquè encara hi ha recorreguts de codi limitats a una factura F1 completa i un pagador directe. No s'ha reclassificat aquesta limitació com a mera QA pendent.

## Reconciliació publicada

El main `ebc252d5fbe687741405b14262c1feddb821b272` s'ha incorporat a la branca UC090 mitjançant la PR inversa **#1385**, amb destí `integrate/uc090-main-20261028`, no main. Merge `7f3051eee724a1d8fe7d382512c622063691cb2b`; restauració del codi combinat `e54ba085fe27e4bb8194ec1a09c70ea649632fd6`; ajust del test de dependències `ea4adb44beee3340efbb933846dff75f3cc97e3c`.

La branca funcional s'ha avançat per fast-forward amb comprovació del SHA esperat, sense force. **0 commits per darrere del main revisat**. Queda superada la manca d'integració dels 815 commits que es citava als talls anteriors; no tornar-la a presentar com un bloqueig vigent sense una nova comparació.

[Dossier 34 — canvis, pares i límits de la integració](34-reconciliacio-main-2026-10-28.md).

Canvis funcionals reconciliats:
- El builder de saldo usa la implementació decimal exacta de main i la identitat pròpia de cada compensació. No hi ha una segona implementació monetària per a UC090.
- `CreditBalanceService` incorpora els controls actuals de main i conserva el rebuig d'un saldo de replay amb precisió invàlida. Respecte del main revisat només queda aquest canvi específic d'una línia.
- `RedsysPaymentIntentService` conserva els circuits per receptor UC088, els snapshots bancaris i `SensitiveDiscountPaymentFence` actuals. S'hi afegeix el guard UC090 abans de crear o reutilitzar una intenció CURS/USOC. El diff verificat respecte de main és una única substitució local de la crida de persistència; no s'ha sobreescrit el servei amb una versió antiga.
- S'han conservat els guards de curs, PACK/GRUP i enllaços UC090, el fingerprint fiscal aprovat i el registre de decisions. La resta de desenvolupaments de main procedeixen de la fusió normal de Git.

## Recorrreguts presents al codi

El perímetre directe implementat inclou sol·licitud i justificants de Secretaria, preu autoritzat, concessió comercial, correcció fiscal amb decisió humana UC074 i emissor UC005, conciliació postfiscal, petició d'elecció, identitat i mandat, consentiment privat, saldo canònic UC029, registre UC028 d'una devolució ja confirmada externament, certificat terminal, outbox i worker SMTP de DEV. Els flags i les credencials reals no s'han activat.

La recuperació del saldo després d'un ACK incert usa l'acció `status` i el REQUEST_ID original, sense crear un identificador nou ni reenviar una confirmació. [Dossier 33](33-recuperacio-saldo-status-2026-10-27.md).

Els guards d'intents/enllaços són presents tant als productors especialitzats com als accessos genèrics CURS/USOC i a l'emissió/ús de tokens. Després de la fusió coexisteixen amb els guards de preu aprovat/denegat de main. [Dossier 32](32-barrera-impagament-reintents-intents-enllacos-2026-10-27.md).

## Protecció contra downgrade de contractes familiars · 28/10/2026

La lectura canònica de preu original comprova, també amb el flag de família **OFF**, si hi ha una captura immutable ja existent. Quan s'ha capturat, rebutja la degradació al lector d'una sola F1; una fallada en consultar metadades també falla tancat. Manté compatibilitat amb instal·lacions anteriors que encara no tenen la taula additiva. Codi i test: `sif/src/Service/LateDiscountOriginalQuoteAuthority.php` i `sif/tests/Unit/LateDiscountOriginalQuoteDisabledFenceFakePdoTest.php`. [Dossier 35](35-proteccio-downgrade-familia-2026-10-28.md).

Aquesta protecció **no** converteix el flux N:M en executable: calen encara consentiment per titular, liquidació separada i recuperació acreditada. S'aplica només a la branca #1295, sense activar flags ni migracions.

## Mancances de codi que encara impedeixen declarar completitud global

1. **Concessió i fiscalització de famílies:** el lector de preu original, l'enllaç de concessió i el recorregut fiscal encara exigeixen una F1 d'una sola línia que representi tot el contracte. Cal completar l'orquestració de diverses factures, fraccions i línies compartides, sense confondre el preu complet amb el rebut.
2. **Liquidació per pagador:** els lectors de cobertura/procedència poden identificar graf i pagadors múltiples, però el camí operatiu ha de lligar l'assignació revisada de la reducció, les correccions fiscals i la selecció exacta dels lots de cada titular. No atribuir un saldo o un REFUND a l'alumne ni repartir-lo automàticament entre propietaris.
3. **Recuperació externa:** els resultats SMTP incerts no es reenvien automàticament; falta completar la via operativa de reconciliació amb prova del proveïdor. L'atestat bancari independent disposa d'importador i verificació criptogràfica, però la font/col·lector de confirmació externa real no s'ha connectat ni validat. Això no autoritza PAY a simular la sortida de diners.

Les classificacions fiscals especials continuen subjectes a revisió humana. La fusió de main aporta les dependències canòniques actuals: no considerar-les absents únicament perquè una PR històrica relacionada continuï oberta.

## Proves i activació: estat independent

Els recomptes PASS dels dossiers anteriors descriuen els seus SHA. **No s'ha reexecutat una suite completa sobre l'arbre reconciliat en aquest tall.** S'ha actualitzat `LateDiscountExactCreditMoneyPureTest` perquè carregui les dependències canòniques amb l'autoloader i rebutgi floats; aquest ajust està publicat, no es declara executat.

La comparació de commits i la inspecció dels diffs acrediten la incorporació de main i la conservació del delta revisat, no MySQL8, concurrència, HTTP interhost, SMTP, Redsys, AEAT ni hosting. Aquestes validacions continuen ajornades i no es presenten com a mancances de desenvolupament.

No s'han executat migracions, configurat secrets, activat flags, enviat correus ni efectuat operacions econòmiques. No s'ha fusionat UC090 a main.

## Contracte i històric

La [decisió UC090 vigent](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md) exigeix preguntar al pagador legítim entre devolució i saldo només quan existeix superàvit real, sense opció predeterminada ni refund sense sortida externa confirmada.

[README anterior a aquesta reconciliació](README-historic-abans-reconciliacio-2026-10-28.md), preservat amb el blob exacte `3d2a005266e6b12426f9a96cbcc410993fd4dadd`. Conté els dossiers i recomptes històrics; les afirmacions d'integració pendent de main queden superades per aquest tall. [Històric anterior del 27/10](README-historic-2026-10-27.md).
