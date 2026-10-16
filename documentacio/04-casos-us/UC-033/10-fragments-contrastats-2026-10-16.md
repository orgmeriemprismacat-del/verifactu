# UC-033 · Fragments funcionals contrastats

**Desactivar URL de pagament** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-033.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** PaymentLinkService.revoke bloqueja l'enllaç, retorna reús si ja és REVOKED o persisteix moment/actor/motiu/substitut; resolve denega l'estat revocat. El servei no anul·la la factura ni l'ingrés bancari.

**Límit de la lectura:** La revocació ja existeix a PaymentLinkService i hi ha bloqueig per origen. Retirar un enllaç no desfà un cobrament confirmat ni invalida per si sol una notificació bancària legítima.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC33-IN-001] [CODI_CONTRASTAT_ACOTAT] revoke rep UUID d’enllaç i motiu obligatoris; actor, substitut i instant són paràmetres opcionals. No rep una versió de l’objecte ni autentica l’actor dins aquest mètode. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC33-FLOW-001] [CODI_PARCIAL] PaymentLinkService.revoke bloqueja l'enllaç, retorna reús si ja és REVOKED o persisteix moment/actor/motiu/substitut; resolve denega l'estat revocat. El servei no anul·la la factura ni l'ingrés bancari. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC33-ALT-001] [CODI_CONTRASTAT_ACOTAT] Si la fila ja és REVOKED retorna idempotency_reused=true sense comparar el nou motiu, actor o substitut. No descriure aquest retorn com a verificació de payload equivalent. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC33-AUD-001] [CODI_CONTRASTAT_ACOTAT] El mètode persisteix REVOKED_AT/BY/REASON i substitut a payment_link; no invoca payment_action_event ni un journal de REQUESTED/terminal dins PaymentLinkService.revoke. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC33-NOT-001] [CODI_CONTRASTAT_ACOTAT] revoke no envia correu ni insereix outbox dins el servei inspeccionat. La comunicació i els permisos són responsabilitat del caller que s’ha de contrastar. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/PaymentLinkService.php | SHA-256-LF: 9eb7866b6dd50016adffce7d95e228fd056765d2d2ce2e78508736536c315274 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/PaymentLinkSourceBlockService.php | SHA-256-LF: d1d5f644f108bb07f2c9e36afde06e90800f35bc8357574b99b561029955cbc2 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Repository/PaymentLinkRepository.php | SHA-256-LF: 7da50429154ffc4ac3362be40156c410d408a6836fccaba472c98c3029d2fc14 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-01 · Enllaç, revocació i reserva són contractes diferents

**Comportament i límit:** PaymentLinkService valida contra NET_AMOUNT i genera un token nou a issue; resolve exigeix ACTIVE i operació pagable. revoke d’un REVOKED retorna reús sense comparar el nou motiu/actor/substitut. No calcula aquí el pendent agregat ni cobra.

**Aplicació al dossier:** Conservar als dossiers els fragments DESENVOLUPAT ja exportats i les limitacions; cap trasllat íntegre de la fitxa com a validada.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-033.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [PaymentLinkService.php](../../../sif/src/Service/PaymentLinkService.php#L11) | `9eb7866b6dd50016adffce7d95e228fd056765d2d2ce2e78508736536c315274` |
| [PaymentLinkSourceBlockService.php](../../../sif/src/Service/PaymentLinkSourceBlockService.php#L18) | `d1d5f644f108bb07f2c9e36afde06e90800f35bc8357574b99b561029955cbc2` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**PENDENT ACOTAT** · Concretar al caller qui pot revocar/substituir i com es presenta el resultat quan un enllaç ja és REVOKED amb un motiu nou. El servei retorna reús sense comparar el nou motiu/actor/substitut; això no acredita reús equivalent de payload. Validació d’autorització i recuperació: feina tècnica i de proves. No anul·la factura ni cobrament.

- **TP-01 · ESPECIFICACIO_I_DECISIO_EXISTENT_PENDENT:** Especificar al contracte del caller el reintent d’emissió d’enllaç, el control del pendent i la substitució. UC121-DEC-001 continua pendent de tolerància i nova acceptació; és diferent del contracte de callback ja acordat.

### Implementació i verificació

**Criteri específic pendent:** Revocar abans del pagament i rebre després un callback ja autoritzat; separar accés denegat i reconciliació del rebut.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-033.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
