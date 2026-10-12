# Reconciliació PR #747 amb main — 12/10/2026

**Estat:** reconciliació textual dels fitxers solapats completada EN BRANCA; PR #747 oberta DRAFT, GitHub encara `mergeable=false`. No hi ha fusió, desplegament, DB, lint complet, Redsys TEST ni E2E acreditats.

## Identitats dels tres punts comparats

- Ancestre comú: `2e4692eab6ffa1f18413680ad3f682183f3ab997`.
- Main comparat: `c5d34bdc312cfb91b9e62b83d3d90735da88fb71`.
- Head de branca després d'incorporar els vuit fitxers: `355f33bb94f2a54f175eb055c305f80d48d9602f`.
- PR #747: 61 fitxers modificats; a la comparació, 129 fitxers de main afectats des de l'ancestre i **8 fitxers comuns**. La branca segueix divergent; no confondre compatibilitat textual amb merge confirmat.

## Els vuit solapaments reconciliats

| Fitxer | Main conservat | #747 conservat |
|---|---|---|
| `intranet/SifInternalApiClient.php` | Preview/captura de cobrament compartit i dades fiables de pagador (#742) | Bloqueig del link original i gestió de deute de baixa, publicació i cancel·lació signades |
| `sif/config/pay-domain-deployment.json` | Política/worker de confirmació fiscal i inventari WEB actualitzat | Totes les migracions 000010–000014, serveis, endpoints i recursos PAY del deute de baixa |
| `sif/config/pay-web-dependencies.json` | Pàgines i classes noves de confirmació de facturació de curs i grup | Clients WEB de revocació i deute de baixa, sessió del link nou |
| `sif/config/pay-web-routes.php` | Rutes `confirmarFacturacioAuto` i `confirmarFacturacioGrup` | Rutes privades `deute-baixa` i POST `deute-baixa-confirmar` |
| `sif/src/Service/PrismaStudentCourseCheckoutService.php` | Confirmació del destinatari fiscal i pagador al snapshot de l'Alumne PrisMa | Revocació de l'IDPAG dins el lock de matrícula |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | Confirmació fiscal obligatòria i frozen billing del retry (#743) | Controls d'enllaç original bloquejat abans i dins de transacció, també USOC |
| `web/PagamentCursAutomatic.php` | Pas intermedi de facturació abans del TPV | Consulta de revocació abans de mostrar formulari i tall fail-closed |
| `web/pagina_efectuar_pagament_automatic.php` | Validació de nonce de facturació i separació pagador/destinatari fiscal | Comprovació del link antic després del POST abans de crear intent Redsys |

**Resolució del solapament d'inserció principal:** a `web/pagina_efectuar_pagament_automatic.php`, el guard de revocació es comprova després de la validació del POST original, **abans** del nonce de confirmació fiscal, i finalment es crea la intenció canònica. No s'ha eliminat el control fiscal de main.

## Procediment utilitzat

Per a sis PHP, comparació de línies contra l'ancestre comú i combinació de blocs disjunts dels dos costats, verificant que cap bloc afegit no desapareix. Per als dos manifests JSON, unió sense pèrdues dels fitxers declarats per main i la branca, mantenint la configuració no llista idèntica. Commits a la branca de la PR, sense forçar ni reescriure la seva història.

## Per què continua sent NO-GO

- GitHub encara informa `mergeable=false`; no s'ha acreditat una fusió Git real ni una PR rebased. Manca revisió de conflictes residuals i de l'actualització posterior de main.
- Algunes classes de confirmació fiscal actuals existeixen només a main; els vuit fitxers reconciliats es destinen a la fusió contra **el main actual**, no impliquen que el checkout de la branca antiga sigui desplegable aïlladament.
- Les proves unitàries/PHP lint, MySQL 8 (carrera, doble intent, rollback), Redsys TEST, callback validat/tardà, projecció WEB, conservació de DATA_BAIXA i FTP no s'han executat en aquest lot.
- Els flags `SIF_PAYMENT_LINK_REVOCATION_ENABLED`, `SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED`, `SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED`, `SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED` i `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED` han de continuar OFF. No publicar cap enllaç real.
- El canvi de pagador PARTICULARS→ESCOLA continua deliberadament fora d'aquest circuit; una operació de grup només pot actuar atòmicament sobre el pendent conciliat.

**Següent barrera:** obtenir una branca d'integració amb `main` com a ancestre real o una fusió Git reconeguda, sense descartar les decisions/codi de #747; després passar per les proves i evidències del runbook UC006. No forçar `update_ref`, fusió directa, flag ON, migració PRE/PROD ni enviament d'enllaços als alumnes.

Traçabilitat: [PR #747](https://github.com/orgmeriemprismacat-del/verifactu/pull/747), [#741](https://github.com/orgmeriemprismacat-del/verifactu/issues/741), [#702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), [confirmació fiscal #743](https://github.com/orgmeriemprismacat-del/verifactu/pull/743), [registre de decisions](../01-governanca/registre-decisions.md).
