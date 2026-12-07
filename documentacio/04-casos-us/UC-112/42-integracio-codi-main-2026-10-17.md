# UC-112/42 · Tancament d'implementació de codi a main — 17/10/2026

**Estat vigent després de la [PR #1077](https://github.com/orgmeriemprismacat-del/verifactu/pull/1077): IMPLEMENTAT A MAIN (codi); PROVES D'ENTORN I DESPLEGAMENT NO EXECUTATS.**

## Sha, decisions i abast

- **Commit integrat:** `main@66495067d3dc8b65868de3b5e1a017ceb46eca06` (squash merge de #1077).
- **Decisió governant:** `DEC-UC112-RENEWAL-2026-10-16-01`. Nou intent només després de verificació bancària expressa de tancament definitiu i cap càrrec, amb evidència privada/empremta, referència, actor i data UTC. Mai pel simple silenci del callback, KO del navegador o caducitat.
- **Operació acadèmica:** la matrícula impagada es conserva (DEC-UC106); UC-115 reserva de places continua PAUSADA.
- **Fiscalitat:** F-01 multireceptor, F-03 escola i documents internacionals mantenen els seus NO-GO i propietaris. No han estat importats per #1077.

## Codi productiu integrat i autenticat per blobs Git

| Component main | Blob SHA-1 Git | Contracte UC-112 |
| --- | --- | --- |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | `74e7e2d9709b99be9e47fca4be9e15d8fdc29de1` | Reús GRUP sobre IDPAG/origen amb bloqueig, snapshot/TTL/ordre literals i denegació amb journal signat, notification, cobrament, claim o cua |
| `sif/src/Service/RedsysPackPaymentIntentService.php` | `6dd4ecb02d8889fd2ee755cce871e967713dbbe3` | Reús PACK/fracccions, exclusió de retirada verificada, custòdia bancària prèvia a notificació, imports i consentiment previ; **sense** importar F-01 |
| `sif/src/Service/RedsysPaymentIntentService.php` | `9fe759bab50da2eb146896023b79256a31628f10` | Relectura i conciliació abans d'idempotència de `DS_ORDER`, també recuperació de col·lisió 1062; UTC i SQL NULL estrictes; **sense** importar F-03 |
| `sif/src/Service/VerifiedIntentRetirementService.php` | `698585c38ab158ac98e9f1f7cb609c59b2ae238a` | Retirada administrativa DEV/TEST amb prova bancària i locks, relectura de cinc termes immutables, comprovacions de journal/claim/queue abans de replay |

**Font de dades:** el registre `redsys_verified_intent_retirement` és additiu i immutable; la migració ja era a main abans de #1077, no s'ha aplicat per aquest merge. Els CLI privats `retire-verified-course-intent.php` i `retire-verified-shared-intent.php` havien estat integrats prèviament i continuen restringits a DEV/TEST, sense exposició HTTP. Els intents antics, matrícules, cobraments, línies i documents fiscals no s'esborren ni es reescriuen.

## Accés i recorreguts funcionals

- **WEB → PAY:** els endpoints existents especialitzats i l'API genèrica signada conserven la frontera `RedsysGenericIntentSourceGuard` de main. Els serveis comparen identitat, pagador, import, moneda, terminal i snapshot abans de crear o reusar l'ordre.
- **Intent PENDING:** no és suficient que no hi hagi notificació: la custòdia signada append-only del callback, transacció monetària, claim i cua també impedeixen la reutilització.
- **Caducitat/KO:** no és prova d'impagament; les lectures d'estat mantenen `PENDING/REVIEW` segons condició i `EXPIRES_AT`. La retirada només opera amb prova bancària final explícita.
- **Recuperació CURS/USOC:** CLI privada verifica no cobertura fiscal anterior, operació coherent, coordinació de matrícula, lock d'ordre i absència de cap intent pendent divergent.
- **Recuperació GRUP/PACK:** CLI compartida exigeix mateixa obligació i saldo fiscal congelat, preserva factures/cobraments previs i deslliga el punter vell només si continua sent l'actual. Nova ordre sempre passa pel checkout ordinari.

## Verificacions de la integració i limitacions

**Executat, evidència directa:**

- GitHub informa [PR #1077](https://github.com/orgmeriemprismacat-del/verifactu/pull/1077) **MERGED**, commit `66495067d3dc8b65868de3b5e1a017ceb46eca06` verificat també com a HEAD de main al tall.
- Lectura dels **4 blobs productius exactes** a main, i confirmació de preservació de la frontera API signada i de les polítiques F-01/F-03 fora del delta.
- **29/29 controls estructurals** sobre els serveis/contractes de la candidata, revalidats per identitat exacta dels blobs després del merge.
- Inventari físic del Git tree publicat: `sif/config/pay-domain-deployment.json@ec313701ccb289f3f2db05cade8525830b56fbe8` amb **908 SIF, 124 WEB i 653 runtime WEB**; **0 paths declarats absents**, **709/709 PHP/SQL runtime de SIF declarats**.
- Sintaxi PHP 8.4.24 del runner local `sif/tests/run-uc112-selective-offline.php@404084b5449aec59e13de516127729fcd30ffa2c`: **PASS**; el fitxer coincideix byte a byte amb Git.

**No acreditat en aquest tall:** executar els **26 processos PHP** de `run-uc112-selective-offline.php` sobre checkout complet amb fonts reals; intercalacions MySQL8 de dues sessions/deadlocks; webhook HMAC real de Redsys; verificació d'una ordre bancària real; conciliació de `CHARGE/F1`; AEAT/PDF/QR/SMTP; comprovacions de l'entorn DEV/TEST/PRE/PROD; empaquetat físic, DDL i desplegament.

**GitHub Actions NO és criteri ni bloqueig**: la instal·lació del repositori no ha ofert passos/logs executables als jobs; no se'n faran més reintents per validar aquesta UC. El runner local no depèn d'Actions.

## Tancament i elements fora del perímetre

**UC-112 implementada en codi a main segons les decisions aprovades**, sense crear un checkout alternatiu ni duplicar els propietaris. **No** es pot etiquetar PROVADA END-TO-END, VALIDADA EN ENTORN o DESPLEGADA. Aquest estat és deliberadament separat i no altera els NO-GO fiscals d'altres UC. La PR #1077 fusionada supera les notes històriques que encara identificaven #976/#856/#852 com a codi UC-112 exclusivament en branca; aquestes PR conserven altres canvis no promocionats.

**Operacions no efectuades:** cap desplegament, FTP, migració, activació de flags, transacció de cobrament, consulta bancària real ni enviament a AEAT. **SUPERADA PER aquest document** la classificació de la UC-112 com a *codi únicament preparat en PR #1077*: el codi és ara a main; les proves d'entorn segueixen ajornades.
