# UC-058 · Fragments funcionals contrastats

**Gestionar l'outbox de notificacions** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** claim bloqueja ordre, comprova estat i venciment i crea intent SENDING només des de PENDING; SENDING/FAILED exigeixen revisió; complete només tanca el claim coincident; cancelPending no cancel·la missatge en vol ni ja enviat.

**Límit de la lectura:** claim, cancelPending i complete ja existeixen amb registre d'intents. Queda superada la negació general del motor; això no prova entrega SMTP ni idempotència externa després d'un resultat incert.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC58-PRE-001] [CODI_CONTRASTAT_ACOTAT] claim/cancelPending/complete exigeixen controlar la seva transacció i rebutgen una connexió amb transacció ja activa. El journal UC-111 s’ha de bloquejar primer quan aplica; l’actor de negoci no s’autentica dins aquests mètodes. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC58-IN-001] [CODI_CONTRASTAT_ACOTAT] claim rep UUID_NOTIFICATION i canal; complete rep UUID de notificació i intent més accepted i referència/error opcionals. accepted és resultat comunicat pel caller, no una consulta directa al proveïdor dins aquesta classe. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC58-OUT-001] [CODI_CONTRASTAT_ACOTAT] claim retorna should_send, estat/motiu i identificadors d’intent quan s’ha reservat. complete tanca claim coincident a SENT o FAILED i retira NEXT_ATTEMPT_AT; cancelPending no anul·la un enviament en vol. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC58-FLOW-001] [CODI_PARCIAL] claim bloqueja ordre, comprova estat i venciment i crea intent SENDING només des de PENDING; SENDING/FAILED exigeixen revisió; complete només tanca el claim coincident; cancelPending no cancel·la missatge en vol ni ja enviat. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC58-ALT-001] [CODI_CONTRASTAT_ACOTAT] claim només prepara enviament des de PENDING vençut. SENT, CANCELLED, SENDING i FAILED retornen should_send=false; SENDING i FAILED requereixen revisió. No hi ha reenviament automàtic general. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC58-AUD-001] [CODI_CONTRASTAT_ACOTAT] Es creen notification_delivery_attempt i transicions de notification_outbox. No s’infereix escriptura universal de payment_action_event o operational_event per aquestes accions. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC58-NOT-001] [CODI_CONTRASTAT_ACOTAT] L’enviament extern el fa el caller després de reservar SENDING. La classe no invoca SMTP; SENT representa accepted=true comunicat pel caller, no lectura humana ni exactament-un-cop del proveïdor. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/NotificationOutboxDeliveryService.php | SHA-256-LF: 72c32b04f084e5498e6aa767ccb6312169d48cb77f3290bd2612497d12d16284 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/NotificationOutboxRepository.php | SHA-256-LF: 8e4e075e9d69f28a2101af0d26bad55101882564c0106ab72da6cfd8554abb6b | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Service/NoviceSecretaryOutboxDeliveryGate.php | SHA-256-LF: 7c1ef55fee1251bc58f2ff5941599e8bea9a8f78e955204b8cc6d6d523255dc1 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-07 · Outbox no garanteix reintent automàtic universal

**Comportament i límit:** claim parteix de PENDING i venciment; SENT no es reenvia; SENDING ambigu i FAILED requereixen revisió. complete comprova el claim. El transport SMTP és una frontera separada.

**Aplicació al dossier:** Conservar els tres fragments UML ja exportats i el contracte de claim/cancel/complete, amb estats ambigus visibles.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [NotificationOutboxRepository.php](../../../sif/src/Repository/NotificationOutboxRepository.php#L8) | `8e4e075e9d69f28a2101af0d26bad55101882564c0106ab72da6cfd8554abb6b` |
| [NotificationOutboxDeliveryService.php](../../../sif/src/Service/NotificationOutboxDeliveryService.php#L18) | `72c32b04f084e5498e6aa767ccb6312169d48cb77f3290bd2612497d12d16284` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**PROCEDIMENT I PROVES PENDENTS** · Concretar el procediment de revisió/reconciliació per SENDING ambigu o FAILED i l’autorització del responsable; el servei no fa reintent automàtic universal. Provar pèrdua de resposta SMTP i cancel·lació amb enviament en curs. La presència d’outbox no acredita transport ni lliurament; no es decideix aquí un reenviament nou.

- **TP-07 · PROCEDIMENT_I_PROVES:** Precisar el runbook de revisió/reconciliació i provar pèrdua de resposta SMTP; no dibuixar un bucle automàtic FAILED→PENDING que aquesta classe no fa.

### Implementació i verificació

**Criteri específic pendent:** Simular entrega incerta i procés interromput; no marcar SENT sense confirmació ni reenviar cegament.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
