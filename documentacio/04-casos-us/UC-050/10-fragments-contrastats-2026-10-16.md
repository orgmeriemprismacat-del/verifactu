# UC-050 · Fragments funcionals contrastats

**Crear, consultar, desactivar o caducar un enllaç de pagament** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-050.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** issue genera token aleatori, desa hash i import contra operació pagable; resolve bloqueja token i operació, comprova estat/venciment/divisa/límit net i marca accés; revoke canvia estat. Cap mètode crea CHARGE o intenció TPV directament.

**Límit de la lectura:** issue, resolve i revoke ja existeixen; resolve valida estat, caducitat, operació, divisa i import. L'enllaç autoritza inici de pagament, no acredita cobrament.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC50-PRE-001] [CODI_CONTRASTAT_ACOTAT] El servei exigeix operació BILLABLE en READY_FOR_PAYMENT o PAYMENT_PENDING; l’actor no es resol dins issue/resolve/revoke i no hi ha clau idempotent de creació. Els permisos del caller requereixen contrast propi. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-IN-001] [CODI_CONTRASTAT_ACOTAT] issue rep uuid_operation, expected_amount i expires_at; divisa EUR per omissió, payer_party_key i created_by opcionals. resolve rep token i instant opcional. No rep DS_ORDER ni crea intenció Redsys. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-RUL-001] [CODI_CONTRASTAT_ACOTAT] Els imports es converteixen a cèntims amb validació exacta. expected_amount no pot superar NET_AMOUNT de l’operació; això no és càlcul del pendent després de tots els cobraments. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-RUL-002] [CODI_CONTRASTAT_ACOTAT] Crear, consultar i revocar enllaç no crida InvoiceService, PaymentService o RedsysPaymentIntentService des d’aquesta classe; cap d’aquests efectes s’ha de dibuixar com a pas intern existent. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-OUT-001] [CODI_CONTRASTAT_ACOTAT] issue retorna UUIDs, estat, import, divisa, venciment i token en clar; resolve retorna oferta/operació sense token nou; revoke retorna estat i indicador de reús. No són projeccions completes de factura/cobrament/AEAT. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-FLOW-001] [CODI_PARCIAL] issue genera token aleatori, desa hash i import contra operació pagable; resolve bloqueja token i operació, comprova estat/venciment/divisa/límit net i marca accés; revoke canvia estat. Cap mètode crea CHARGE o intenció TPV directament. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-ALT-001] [CODI_CONTRASTAT_ACOTAT] issue genera un token nou en cada crida i no compara clau idempotent; resolve denega token no ACTIVE o vençut amb comparació estricta menor. revoke reutilitza REVOKED sense comparar tots els arguments. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-AUD-001] [CODI_CONTRASTAT_ACOTAT] La traça pròpia observada és TOKEN_HASH, LAST_ACCESSED_AT i camps de revocació a payment_link. El servei no escriu payment_action_event, operational_event ni sif_audit_event per cada acció. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC50-NOT-001] [CODI_CONTRASTAT_ACOTAT] No s’ha localitzat productor outbox ni transport dins PaymentLinkService; retornar token al caller no prova lliurament al pagador autoritzat. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/PaymentLinkService.php | SHA-256-LF: 9eb7866b6dd50016adffce7d95e228fd056765d2d2ce2e78508736536c315274 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/PaymentLinkRepository.php | SHA-256-LF: 7da50429154ffc4ac3362be40156c410d408a6836fccaba472c98c3029d2fc14 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Repository/CommercialOperationRepository.php | SHA-256-LF: 1df28c062ad08dd018eb187316328bd015f14c37652ddfa022d59872e3f937d8 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-01 · Enllaç, revocació i reserva són contractes diferents

**Comportament i límit:** PaymentLinkService valida contra NET_AMOUNT i genera un token nou a issue; resolve exigeix ACTIVE i operació pagable. revoke d’un REVOKED retorna reús sense comparar el nou motiu/actor/substitut. No calcula aquí el pendent agregat ni cobra.

**Aplicació al dossier:** Conservar als dossiers els fragments DESENVOLUPAT ja exportats i les limitacions; cap trasllat íntegre de la fitxa com a validada.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-050.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [PaymentLinkService.php](../../../sif/src/Service/PaymentLinkService.php#L11) | `9eb7866b6dd50016adffce7d95e228fd056765d2d2ce2e78508736536c315274` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**PENDENT ACOTAT** · Concretar al caller reintent d’issue, control del pendent real i substitució d’enllaç: issue genera token nou i resolve compara contra NET_AMOUNT, sense calcular el pendent agregat. Autorització i lliurament segur al pagador s’han de provar al canal. Renovació/nova acceptació es tracta separadament a UC-121.

- **TP-01 · ESPECIFICACIO_I_DECISIO_EXISTENT_PENDENT:** Especificar al contracte del caller el reintent d’emissió d’enllaç, el control del pendent i la substitució. UC121-DEC-001 continua pendent de tolerància i nova acceptació; és diferent del contracte de callback ja acordat.

### Implementació i verificació

**Criteri específic pendent:** Resoldre token caducat/revocat i operació no pagable; comprovar bloqueig i no crear intenció o CHARGE.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-050.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
