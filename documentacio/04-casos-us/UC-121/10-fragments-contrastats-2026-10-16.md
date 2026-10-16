# UC-121 · Fragments funcionals contrastats

**Repreuar o renovar una reserva caducada abans del pagament** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-121.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** resolve denega enllaç/operació vençuts segons comparació estricta menor; el callback usa venciment menor o igual per posar primera autorització en REVIEW. Cap d'aquests mètodes repreua i renova una reserva amb nova acceptació.

**Límit de la lectura:** resolve comprova venciment d'enllaç i operació; això no és repreuar i renovar una reserva amb nova acceptació. Un callback d'ingrés tardà necessita reconciliació diferenciada.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC121-RUL-001] [CODI_CONTRASTAT_ACOTAT] PaymentLinkService.resolve usa venciment < accessedAt; RedsysCallbackService usa <= now en primera autorització. La diferència de límit exigeix prova/decisió i no s’ha normalitzat silenciosament al document. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC121-OUT-001] [CODI_CONTRASTAT_ACOTAT] Els components observats retornen oferta resolta o estat del callback; no un objecte de reserva renovada ni acceptació de preu nou. La renovació completa continua sense acreditació en aquestes fonts. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC121-FLOW-001] [CODI_PARCIAL] resolve denega enllaç/operació vençuts segons comparació estricta menor; el callback usa venciment menor o igual per posar primera autorització en REVIEW. Cap d'aquests mètodes repreua i renova una reserva amb nova acceptació. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC121-ALT-001] [CODI_CONTRASTAT_ACOTAT] La primera autorització tardana/no PENDING es conserva com REVIEW amb incidència, sense job nou. La consulta d’enllaç caducat denega inici; cap dels dos mètodes prepara nova tarifa o reserva. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/PaymentLinkService.php | SHA-256-LF: 9eb7866b6dd50016adffce7d95e228fd056765d2d2ce2e78508736536c315274 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/RedsysPaymentIntentService.php | SHA-256-LF: f81244d3a9b924667e48c1b13e7ed2c91ac85090e0703b62e100298cd8f7dbee | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Service/RedsysCallbackService.php | SHA-256-LF: 407c4a79973a258078fdf2fc6913b6016415424d02218ce528c2fbea2910e003 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-01 · Enllaç, revocació i reserva són contractes diferents

**Comportament i límit:** PaymentLinkService valida contra NET_AMOUNT i genera un token nou a issue; resolve exigeix ACTIVE i operació pagable. revoke d’un REVOKED retorna reús sense comparar el nou motiu/actor/substitut. No calcula aquí el pendent agregat ni cobra.

**Aplicació al dossier:** Conservar als dossiers els fragments DESENVOLUPAT ja exportats i les limitacions; cap trasllat íntegre de la fitxa com a validada.

### TP-02 · Callback tardà i límit temporal

**Comportament i límit:** La primera autorització d’intenció caducada/no PENDING va a REVIEW i incidència; el duplicat busca el job existent i no el recrea. El callback caduca amb <= ara (UTC); l’enllaç compara < accessedAt.

**Aplicació al dossier:** Fer servir el flux actual de callback; l’associació automàtica autorització→cua només és vàlida per a autorització nova vigent.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-121.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [PaymentLinkService.php](../../../sif/src/Service/PaymentLinkService.php#L11) | `9eb7866b6dd50016adffce7d95e228fd056765d2d2ce2e78508736536c315274` |
| [RedsysCallbackService.php](../../../sif/src/Service/RedsysCallbackService.php#L30) | `407c4a79973a258078fdf2fc6913b6016415424d02218ce528c2fbea2910e003` |
| [RedsysPaymentIntentService.php](../../../sif/src/Service/RedsysPaymentIntentService.php#L9) | `f81244d3a9b924667e48c1b13e7ed2c91ac85090e0703b62e100298cd8f7dbee` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-01 · ESPECIFICACIO_I_DECISIO_EXISTENT_PENDENT:** Especificar al contracte del caller el reintent d’emissió d’enllaç, el control del pendent i la substitució. UC121-DEC-001 continua pendent de tolerància i nova acceptació; és diferent del contracte de callback ja acordat.
- **TP-02 · IMPLEMENTACIO_I_PROVES; NO_REOBRIR_DECISIO_CALLBACK:** Aplicar DEC de callbacks caducats ja registrada. Afegir prova del segon exacte, zona horària i replay; documentar/resoldre la divergència amb l’enllaç abans d’afirmar una caducitat comuna.

### Implementació i verificació

**Criteri específic pendent:** Caducar reserva, preparar nova oferta i provar ingrés tardà sobre l'antiga sense cobrar dues vegades.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-121.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
