# UC-018 · Bescanviar regal · Dossier inicial P1

**Data:** 14/10/2026. **Variant:** R02 de la [matriu canònica WEB–PAY–SIF](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md).  
**Estat documental:** DOCUMENTACIÓ EXISTENT · CONSOLIDACIÓ PARCIAL.  
**Tall de lectura de les fonts:** `ca9ad9f5c944f206932d912e8ff2b87767b3b01e`. **Base de publicació:** `ecd3690a8d24122ab54eed01e4272c8c55175453`.

Al tall inicial UC-018 tenia fitxa, UML, auditories i evidència de CI documentada al directori històric, però no dossier propi aquí. **No era una UC sense documentació.** Aquest punt d'entrada inicia la consolidació; no substitueix l'auditoria específica de la UC ni promociona automàticament els documents enllaçats com a vigents.

## 1. Abast P1

[UC-017](../UC-017/README.md) és la compra del regal; UC-018 és el bescanvi d'un **dret existent**. El bescanvi no és un segon pagament. R02 completa la traça compra → dret → matrícula i consum, i per això s'inclou en aquest lot documental P1.

El flux base de valor exacte i les variants de valor diferent, romanent, complement, devolució o transferibilitat es mantenen separats. La presència de decisions pendents sobre variants especials no transforma el flux base documentat en funcionalitat absent ni constitueix una exclusió comercial aprovada.

## 2. Fonts existents i procedència

Les rutes s'han localitzat al tall indicat. Les peces no llegides íntegrament es declaren «localitzades», no «revalidades». No es mou ni s'elimina cap original.

| Peça | Font conservada | Revisió d'aquest increment |
|---|---|---|
| Fitxa funcional | [uc-018.md](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-018.md) | Lectura per trams de la fitxa i addendes |
| Cas d'ús integrat | [Bescanviar regal](../../../documentacio-pendent-validacio/07-uml-integrat/uc-018-bescanviar-regal.md) | Localitzat |
| Classes | [Classes ACTUAL/FINAL](../../../documentacio-pendent-validacio/07-uml-integrat/uc-018-classes-actual-final.md) | Localitzat; reconciliació pendent |
| Seqüències | [Seqüències ACTUAL/FINAL](../../../documentacio-pendent-validacio/07-uml-integrat/uc-018-sequencies-actual-final.md) | Localitzat; reconciliació pendent |
| Activitats i pàgines | [Activitats ACTUAL/FINAL](../../../documentacio-pendent-validacio/07-uml-integrat/uc-018-activitats-pagines-bescanvi-regal-actual-final.md) | Localitzat; reconciliació pendent |
| Auditoria | [Auditoria del 30/09](../../../documentacio-pendent-validacio/07-uml-integrat/04-auditoria-detallada-uc-018-bescanviar-regal-2026-09-30.md) | Antecedent localitzat |
| Proves | [Proves pendents de la implementació](../../../documentacio-pendent-validacio/07-uml-integrat/05-proves-pendents-uc-018-implementacio.md) | Pla històric; no és el resultat actual |
| Tancament anterior | [Tancament del 02/10](../../../documentacio-pendent-validacio/07-uml-integrat/10-tancament-auditoria-uc-018-2026-10-02.md) | Antecedent localitzat |
| Revalidació anterior | [Revalidació del 03/10](../../../documentacio-pendent-validacio/07-uml-integrat/11-revalidacio-auditoria-uc-018-2026-10-03.md) | Antecedent localitzat |
| Inventari PHP/JS | [Inventari del 03/10](../../../documentacio-pendent-validacio/07-uml-integrat/12-inventari-codi-php-js-uc-018-2026-10-03.md) | Localitzat; no és un manifest de release |
| Evidència posterior de CI | [Tancament de revalidació del 07/10](../../../documentacio-pendent-validacio/07-uml-integrat/13-tancament-revalidacio-ci-uc-018-2026-10-07.md) | Document llegit íntegrament; evidència datada |

Empremtes de control: fitxa `b3a271eca79d9f784a292f78085faffcdf341286`; document CI del 07/10 `20697db7b6b7097f7595f0bba7752e96c0c356a8`; matriu P1 `f03bd0383ec4d7184691a19703d30b0e3b0f23be`. Són SHA de blob Git, no hashes d'una release desplegada.

## 3. Reconciliació de l'evidència, sense esborrar l'històric

El document del **07/10/2026** declara `AUDIT_CLOSED + CODE_COMPLETE + CI_GREEN + ENVIRONMENT_GO_PENDING` per al **flux base de valor exacte**. Identifica:

- PR #127, head `82d185ea9a21fb702c7164c16e6770a81f9915f1` i merge `00a493ca20b30c4bfa3337a701ad4633b7fe7aa2`;
- run principal `37225016588`, amb resultat documentat de **1108 passed, 0 failed**;
- cobertura documentada de compra → GIFT → matrícula → compensació → consum → replay, concurrència i recuperació.

Aquesta és una **evidència històrica identificada al document**, no un CI reconsultat o executat en aquesta represa. No s'atribueix aquest resultat a `ca9ad9f5...`, a la base de publicació ni a un entorn desplegat.

La lectura del pendent de CI de la revalidació del 03/10 queda **SUPERADA PER el tancament de revalidació del 07/10/2026**, exclusivament per al head i el flux que aquell document acredita. No es reactiva artificialment el pendent antic, però tampoc es converteix un CI datat en un PASS del HEAD actual. Els originals del 02/10 i 03/10 es conserven íntegres.

## 4. Recorregut i persistència que cal conservar

La fitxa històrica referencia la frontera WEB de bescanvi, l'endpoint `/api/gifts/redemption/redeem.php`, `GiftRedemptionTrustedContextResolver`, `GiftRedemptionService` i la reconciliació legacy. La matriu P1 manté R02 com a consum idempotent d'un dret existent. Això és traçabilitat documental de codi; aquí no s'ha reauditat completament cadascun dels fitxers.

**Invariant del flux base segons el tancament del 07/10:** una compra pagada, un dret GIFT, un titular reclamat, una inscripció, una `COMPENSATION_ALLOCATION` i un consum; **zero CHARGE addicionals i zero factures addicionals**. El replay reutilitza l'operació, el consum i l'outbox. No es pot substituir el cobrament original per un cobrament fictici de bescanvi.

El context autoritatiu de titular, edició i import s'ha de resoldre al servidor. La compra ha d'estar vinculada a un dret vàlid; un regal històric pagat sense correlació completa exigeix conciliació, no emissió automàtica d'un dret nou. El fitxer o diagrama que descriu aquesta intenció no prova per si sol la configuració real.

## 5. Pendents separats i acceptació

| Tipus | Pendent conservat | Evidència requerida |
|---|---|---|
| Documentació | Reconciliar fitxa, pàgines, PHP/JS, persistència i UML amb un SHA explícit | Traça font → recorregut → prova; identificar canvis posteriors al CI datat |
| P · regressió | Revalidar compra → bescanvi, replay, dos bescanvis concurrents, destí incorrecte, cancel·lació i recuperació | Resultat reproduïble vinculat al commit de codi i entorn |
| M · dades | Dret vigent i relació amb compra, titular, matrícula i consum; casos legacy | Conciliació real entre les BDs i tractament explícit dels casos REVIEW |
| P · entorn | Preflight/verificador, HMAC/TLS/rols, transport SMTP i limitació d'intents | Evidència de l'entorn i configuració efectius, no només de les plantilles |
| D · variants especials | Diferències de valor, romanent, complement, consum parcial, devolució i polítiques no cobertes | Decisió funcional/fiscal explícita aplicable a cada variant; cap aprovació implícita aquí |

El document del 07/10 ja separava el CI del gate d'entorn. La matriu P1 del 14/10 manté acceptació **P/M** per a R02. Aquesta represa no executa backfill, conciliació amb escriptura, proves de pagament ni canvis de configuració.

**Criteri d'acceptació funcional R02:** cap consum sense dret vàlid; un únic consum i matrícula per operació acceptada; reintents convergents; cap segon cobrament ni segona factura de compra; dades reconciliades i notificacions recuperables. Les variants especials es comproven separadament, sense inflar els bloquejos del flux base.

## 6. Estat d'aquest increment

DOCUMENTAT: fonts localitzades i evidència datada enllaçada. CONSOLIDAT: parcial. IMPLEMENTACIÓ: referenciada per les fonts, sense modificació executable aquí. PROVAT EN AQUESTA REPRESA: no s'han executat proves PHP/MySQL, HTTP, SMTP ni E2E. ACTUAL PRODUCCIÓ: no inspeccionada. DESPLEGAT: cap desplegament fet per aquesta tasca.

Cal distingir ORIGINAL, ACTUAL PRODUCCIÓ, DESENVOLUPAT i FINAL. El següent treball documental és reconciliar R02 amb el codi i proves posteriors al tall acreditat, no refer tota la documentació ni promocionar les 142 UC.

La consolidació documental pot avançar amb proves pendents explícites. **Tancament documental i GO operatiu són decisions separades.** Aquest README parcial no acredita cap dels dos tancaments.

Referències: [índex documental](../../README.md), [protocol de decisions DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) i [registre canònic](../../../00-control/01-governanca/registre-decisions.md).
