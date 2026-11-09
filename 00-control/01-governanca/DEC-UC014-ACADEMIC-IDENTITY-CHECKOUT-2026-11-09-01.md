# DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01

**Data:** 2026-11-09  
**Decisió de la responsable:** ACORDADA, aclariment explícit de la finalitat dels camps inicials del pagament CURS.  
**Estat del contracte SIF/traçabilitat econòmica:** PENDENT DE DECISIÓ I VALIDACIÓ, perquè el camp intern `declared_payer` té un significat actual diferent.  
**Abast immediat:** etiquetes i textos informatius del checkout CURS (UC-014), sense alterar els identificadors POST antics, el format del token, el processament SIF, Redsys ni la factura.

## Aclariment expressament aprovat

Els camps visibles **`nom-titular` i `dni`** de la pàgina de pagament serveixen perquè la persona indiqui **les dades de l'alumne inscrit** com a comprovació operativa de la matrícula. **No** representen necessàriament el titular bancari de la targeta ni el destinatari fiscal. La persona/empresa que paga pot ser diferent de l'alumne. El destinatari fiscal es revisa i confirma posteriorment a `/confirmarFacturacioAuto/`, amb les regles UC-014 vigents.

L'etiqueta antiga «Nom i cognoms del titular de la targeta» és **incorrecta**, perquè suggereix que l'alumne ha de ser el propietari de la targeta i que una escola o un familiar no pot pagar. Substituir per «Nom i cognoms de l'alumne inscrit» i «DNI/NIE de l'alumne inscrit» (o document identificatiu de l'alumne). Afegir una explicació breu que aclareixi que **no cal que l'alumne sigui el titular de la targeta**, i que les dades fiscals es confirmaran al pas posterior. Actualitzar també missatges d'error del JavaScript i etiqueta del resum.

Es mantenen provisionalment `nom-titular` i `dni` com a claus tècniques legacy del formulari perquè renombrar-les trencaria altres consumidors abans de conciliar-los. **Una etiqueta nova no constitueix per si mateixa una nova verificació d'identitat**.

## Límits de verificació actuals

- El JavaScript compara el document introduït amb `dniInscrit`, que és un input HTML ocult servit al navegador; el nom introduït només es comprova com a camp no buit. Això detecta errors d'usuari, però **no és autenticació ni prova que l'usuari sigui l'alumne**.
- La verificació autoritativa del checkout continua essent la titularitat de la sessió/enllaç, el token HMAC, la inscripció i l'import rellegits al servidor per `CourseCheckoutPostGuard` i `JasomNovicePaymentGate`. Una política de verificació del document al servidor és un front separat; no inferir prova d'identitat només del navegador.
- La pàgina `pagina_confirmar_facturacio_automatic.php` actualment transforma `nom-titular` i `dni` en `$payer`. `CourseBillingConfirmation::payer()` els etiqueta `source=PAY_CHECKOUT_DECLARED` i la política SIF `CourseBillingConfirmationPolicy` els transmet a `declared_payer` al snapshot de la intenció. **Aquesta persistència no s'ha de reinterpretar com a titular bancari verificat, pagador contractual o destinatari fiscal**. És una discrepància de semàntica de dades que requereix revisió transversal (consumidors SIF, replays, worker, conciliació, factures antigues i migració), no només substitució de text.
- La distinció escola contractant vs persona que abona, i la titularitat del destinatari fiscal, segueixen **PENDENT VALIDACIÓ FISCAL**. No escollir el destinatari fiscal a partir del nom de l'alumne ni del propietari de la targeta.

## Alternatives i motius

- Afegir «que sigui l'alumne inscrit» al text «titular de la targeta»: DESCARTADA; manté una afirmació incorrecta sobre la titularitat bancària.
- Canviar només la còpia visible i eliminar `declared_payer` directament: DESCARTADA com a canvi de codi immediat; modificaria snapshots/reintents econòmics sense prova ni acord tècnic.
- **Acordat ara:** corregir les etiquetes de curs i reconèixer explícitament la discrepància per resoldre-la en una revisió separada amb proves.

## Traçabilitat i estats

- UC-014, DEC-UC014-REVIEW-2026-11-09-01, DEC-PAY-BILLING-CONFIRM-2026-10-12-01, DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01.
- Font: `web/app/PagamentCursAutomatic.php`; espill `sif/private/checkout-release/PagamentCursAutomatic.php`; JavaScripts de la ruta CURS i copies PAY; pàgina de revisió fiscal CURS i còpia PAY. Tests de contracte.
- **DOCUMENTAT:** en aquesta PR. **IMPLEMENTAT:** només la còpia visible. **PROVAT:** només inspecció estàtica fins a prova executada. **VERIFICAT al hosting / DESPLEGAT:** no.
- La conciliació de `declared_payer` i la verificació server-side, si s'exigeix, són fronts independents. Cap activació de PRE/PROD ni GO de pagament per aquest canvi.

**Seguiment de la discrepància `declared_payer` / verificació del document al servidor:** [GitHub issue #1629](https://github.com/orgmeriemprismacat-del/verifactu/issues/1629). **Pendent de decisió**, sense reclassificar snapshots ni alterar la política d'idempotència.
