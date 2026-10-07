# UC-018 · Tancament de revalidació CI · 07/10/2026

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Cas d'ús:** UC-018 · Bescanviar regal  
**Base actual revisada:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**PR de revalidació:** #127 — `audit(UC-018): revalidació exhaustiva web/legacy, UML i hardening POST`  
**Head verificat del PR:** `82d185ea9a21fb702c7164c16e6770a81f9915f1`  
**Merge del PR:** `00a493ca20b30c4bfa3337a701ad4633b7fe7aa2`  
**Estat:** `AUDIT_CLOSED + CODE_COMPLETE + CI_GREEN + ENVIRONMENT_GO_PENDING`

## 1. Motiu d'aquest document

Els documents de 02/10 i 03/10 es conserven com a traça històrica. La revalidació del
03/10 va reobrir temporalment el cas perquè s'havien modificat la frontera
navegador→legacy i la validació dels regals genèrics per hores, i per tant exigia
un CI nou.

Aquest CI posterior existeix i és verd. Aquest document deixa constància del
tall verificat sense alterar els documents històrics anteriors.

## 2. Evidència CI posterior als patches del 03/10

El head final del PR #127 va executar:

- **SIF PHP MySQL tests** — run `37225016588` — **SUCCESS**.
- **SIF checks** — run `37225016622` — **SUCCESS**.
- **UC-004 SIF secure flow checks** — run `37225016598` — **SUCCESS**.
- **UC-014 SIF course checks** — run `37225016593` — **SUCCESS**.
- **UC-111 integration verification** — run `37225016628` — **SUCCESS**.

Resultat de la suite principal:

```text
1108 passed, 0 failed
```

També va passar el lint específic **UC-018 gift redemption web flow**.

## 3. Cobertura UC-018 acreditada al run 37225016588

El log del run conté PASS explícits, entre d'altres, per:

- generació criptogràfica del codi regal;
- staging idempotent del regal compromès;
- regal genèric per hores: match i mismatch;
- segon enrollment sobre el mateix regal;
- titular canònic incorrecte;
- alteració de relació legacy/codi;
- preu contradictori;
- saga stage → redeem sense nou `CHARGE`;
- claim de GIFT no reclamat dins la transacció;
- replay després de resposta perduda sense duplicació monetària;
- concurrència del mateix enrollment;
- concurrència amb destinations diferents;
- E2E compra pagada → GIFT → matrícula → compensació → consum → replay;
- endpoint POST/HMAC/rols i anti-replay;
- correus legacy només després de redeem/claim;
- outbox de sis notificacions estable i sense correu en clar;
- preflight de preproducció;
- recovery CLI;
- consum únic i bloqueig de destí/import incorrectes;
- context autoritatiu resolt des de dades compromeses;
- frontera navegador→legacy via POST sense codi/PII a URL;
- backfill de regals històrics;
- reconciliació `regal.USAT`;
- emissió Redsys del regal i idempotència del dret GIFT.

## 4. Invariants que queden tancats per codi + CI

Per al flux base de bescanvi a valor exacte:

```text
1 compra pagada
1 dret GIFT
1 titular reclamat
1 inscripció
1 COMPENSATION_ALLOCATION
1 consum
0 CHARGE addicionals
0 factures addicionals
replay convergent
concurrència determinista
notificacions post-SIF idempotents
```

A més:

- el navegador no és font autoritativa de `holder_party_key` ni de preu;
- el codi regal i les PII no viatgen per query string en el flux UC-018;
- el writer legacy és recuperable i reutilitza la mateixa inscripció;
- un replay torna a entrar al SIF i reutilitza operació, consum i outbox;
- el regal genèric per hores es valida contra l'edició compromesa;
- la compra UC-017 materialitza/reutilitza el dret GIFT;
- el bescanvi no crea un cobrament ni una factura nous.

## 5. Pendent real: gate d'entorn

Aquest tancament **no** acredita encara l'entorn desplegat. Continua pendent:

1. executar `preflight-gift-redemption.php` a preproducció real;
2. executar `verify-gift-redemption-preproduction.php --execute` amb un regal controlat;
3. conservar evidència de la reconciliació real entre les dues BD;
4. conservar evidència del transport SMTP desplegat;
5. verificar secrets, HMAC, TLS i rols reals;
6. verificar/implantar el throttle o rate-limit d'intents de codi.

Fins que aquests punts passin, l'estat d'entorn és `ENVIRONMENT_GO_PENDING`.

## 6. Decisions de política que no bloquegen el flux base

Continuen fail-closed fins a decisió funcional explícita:

- regal de valor inferior al curs;
- regal de valor superior al curs;
- romanent o saldo;
- cobrament complementari;
- devolució;
- consum parcial;
- variants especials de transferibilitat/caducitat no cobertes per UC-018a.

## 7. Conclusió

A data **07/10/2026**, UC-018 es pot considerar:

`AUDIT_CLOSED + CODE_COMPLETE + CI_GREEN`

per al flux base de valor exacte.

No es pot considerar encara `ENVIRONMENT_CLOSED` ni `PRODUCTION_GO` sense
l'evidència operativa de preproducció indicada a l'apartat 5.
