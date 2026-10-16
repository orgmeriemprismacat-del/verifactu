# DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01 · Oferta després de denegar USOC

**Estat: REGLA PREEXISTENT RATIFICADA per Meriem, 16/10/2026.** La responsable confirma: «aixo ja esta en el codi original. se li ofereix la tarifa ordinaria assumint ell tot l'import i si es descompte d'alumne amb el descompte d'alumne aplicat».

En denegar l'afiliació, l'alumne rep l'oferta **ordinària**, o **Alumne PrisMa si hi té dret**, i assumeix tot l'import net. USOC no n'assumeix cap import. Això val tant per `AFFILIATE_DISCOUNT` com per `ENTITY_FINANCING`. No és una nova decisió comercial pendent ni una nova aprovació de finançament. No implica alta duplicada ni cobrament automàtic; l'alumne revisa i confirma l'oferta al checkout existent.

## Font revalidada

- `original/intranet/Intranet.php`, blob `80ad7ade3df319607e3ce2bcf5a12d9326b4db13`: `sendMsgValidatCurosDescomptes`, branca denegada, `cnsAlumnePrisMa`, `buscarPreuCar`, `buscarPreuDescCurs`, `updValidDescByInscPreu`.
- `codi-drive/intranet-actual/Intranet.php`, blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`: mateix comportament comprovat, inclòs el curs USOC finançat. Ambdues fonts queden intactes.
- El llegat canvia `TIPUS_DESC=0/1`, conserva `VALID_DESC=2`, posa el preu complet a `A_PAGAR` i envia accés al pagament. No es promocionen el seu SMTP, token antic, `num_rows()` ni la comparació invàlida `!= NULL`.

## Adaptació canònica

La denegació d'una matrícula pendent sense efectes econòmics guarda una oferta immutable WEB (`usoc_secretary_denial_offer`) i canvia la mateixa matrícula en una transacció InnoDB: `VALID_DESC=2`, `TIPUS_DESC=0/1`, `A_PAGAR=net íntegre`, model/pagador USOC actius a NULL. Es conserva el model/import original en l'oferta i la quote USOC anterior no es modifica ni es revoca. La classificació 0/1 impedeix seleccionar el circuit financer USOC com si encara fos vigent.

L'elegibilitat AP usa historial pagat/regal o `GENERAT=1`, excloent la matrícula actual i baixes/morosos; es conserva el criteri actualitzat del recorregut canònic UC-020, sense restaurar el defecte SQL del llegat. Tarifa ordinària i AP requereixen fila única, dates vigents i import exacte; manca/ambigüitat/error SQL no implica tarifa ordinària automàtica. Un reintent amb el mateix requestId reutilitza l'oferta congelada, sense recalcular catàleg ni reenviar.

Amb cobrament/factura/generació WEB, intenció Redsys, operació comercial, línia fiscal o cas de finançament SIF, es bloqueja per conciliació: no s'escriuen imports fiscals antics. Journal COMMITTED i outbox no equivalen a SMTP lliurat o cobrament.

## Històric i dependències

**SUPERADA PER aquesta ratificació** la interpretació de DEC-UC019-SECRETARIA-DEV i els dossiers previs que presentava la denegació com a simple `VALID_DESC=2`, sense oferta/enllaç, o com a decisió de negoci pendent. Es preserven com a antecedents amb advertiment; [dossier vigent](../../documentacio/04-casos-us/UC-019/2026-10-16-denegacio-oferta-ordinaria-ap.md).

#963 cobreix CJ/jornada i no implementa USOC 4; no se li atribueix aquesta feina. #996 és propietària de `RedsysCoursePaymentIntentService.php` i `JasomNovicePaymentGate.php`: el guard AP encara exigeix `VALID_DESC=1`. Ha d'acceptar exclusivament `TIPUS_DESC=1/VALID_DESC=2` amb la prova immutable de denegació verificada, mantenint bloquejats els altres estats documentals. Aquest lot adapta el resolver AP no solapat perquè llegeixi el nou snapshot, però no crea un segon canvi competidor del guard. No s'ha de canviar el 2 per un 1 fictici ni obrir tots els denegats.

**IMPLEMENTAT EN BRANCA, no integrat.** DDL només preparat; cap migració, grant, merge, desplegament, SMTP o flag executat. MySQL, concurrència, HTTP, SMTP QA, Redsys, PDF/QR/AEAT i E2E continuen NO EXECUTATS i ajornats al final. No declarar UC-019 acabada mentre resti aquesta dependència de codi i les proves d'acceptació.
