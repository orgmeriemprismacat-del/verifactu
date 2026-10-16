# Fitxa funcional · UC-069 · Confirmar i congelar dades fiscals

## 1. Metadades i fonts

**Revalidació posterior del 16/10/2026:** contrast al commit local `5693958af0e6f79311f35b75797d9f0b5db231cd` i correcció de la fitxa/UML originals; [resultats, proves i límits](../../00-governanca-documental/revalidacio-contingut-uc-069-087-128-2026-10-16.md). El tall anterior següent es conserva com a antecedent.

Revisió del **15/10/2026**, sobre `main` local `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. **PARCIAL / APTE PER REVISIÓ DOCUMENTAL**. [UML](01-uml.md) · [Fonts i evidència](02-fonts-i-evidencia.json) · [UC-087](../UC-087/README.md) · [UC-128](../UC-128/README.md).

### Quatre perspectives i estat

| Perspectiva | Contrast i límit |
| --- | --- |
| ORIGINAL | JS de factura prèvia i gestió d'entitats conservats a `original/intranet/`; selecció llegada diferent del checkout PAY. Hashes al manifest. |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: no s'han llegit fitxers ni versions desplegades. |
| DESENVOLUPAT | Ja hi ha `CourseBillingConfirmation`, pantalla i policy SIF. És incorrecte descriure tota la confirmació com a inexistent. Abast contrastat: CURS; PACK/GRUP són dependències amb policies pròpies, no cobertura certificada aquí. |
| FINAL | Confirmació vigent per operació/receptor; validacions UC-087/128 resoltes; reintent sense canviar dades congelades; traça persistent adequada a cada canal. |

DOCUMENTAT: aquest dossier local. IMPLEMENTAT: components CURS al commit base, amb limitacions descrites. PROVAT: runner pur existent, 9/9 PASS el 15/10/2026. VERIFICAT: lectura estàtica i hashes, sense HTTP/MySQL. DESPLEGAT: no realitzat en aquest lot; estat dels entorns desconegut. UC no tancada.

## 2. Objectiu, abast i variants

### Objectiu i límits

Confirmar el destinatari fiscal i conservar les dades acceptades abans de l'emissió. Separar **participant**, **pagador declarat**, **destinatari fiscal** i **contacte de lliurament**. Un correu compartit o el fet de pagar no acrediten representació fiscal ni titularitat bancària.

La confirmació no emet factura, no reserva numeració fiscal, no registra CHARGE i no envia res a AEAT. UC-001 és l'emissió; el cobrament correspon al seu circuit. No s'ha acreditat una API genèrica `confirmAndFreezeInvoice()` ni un confirmador universal per a tots els canals.

S'aplica la decisió ja acordada [DEC-PAY-BILLING-CONFIRM-2026-10-12-01](../../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md): pagament online → confirmar facturació → efectuar pagament; una transferència manual no necessita passar per aquest checkout. Aquesta revisió no aprova fiscalitat nova ni una E1 universal.

## 3. Actors, rols i permisos

### Actors, entrada i precondicions

En CURS, la persona amb context de checkout vàlid revisa les dades; PAY conserva la confirmació en sessió i SIF revalida després de l'autenticació de l'API. Per gestió manual cal el rol i l'abast autoritzats del canal corresponent; la sessió de checkout no és un permís universal d'intranet.

Entrada observada: context aprovat amb IDPAG, inscripció i import; token de checkout; dades `billing` (`name`, `nif`, `address`, `cp`, `city`, `province`, `country`, `email`); pagador separat amb `source=PAY_CHECKOUT_DECLARED`. CSRF per confirmar i nonce per continuar. Imports i cobertura venen del servidor, no dels camps fiscals introduïts.

## 4. Precondicions

Context de compra autoritatiu, token vigent i dades separades de receptor/pagador. En la continuació, sessió i nonce vigents. El contracte complet de resultat/error es conserva a l’apartat 8.

## 5. Entrades

`billing`: name, nif, address, cp, city, province, country i email; `payer` separat; context IDPAG/inscripció/import, token, CSRF i nonce segons l’acció. Fonts i restriccions detallades a l’apartat 3.

## 6. Regles i càlculs

DEC-PAY-BILLING-CONFIRM-2026-10-12-01 regeix la confirmació abans del pagament online. La policy controla format, temps i equivalència de dades en replay; no acredita identitat documental o coherència geogràfica.

## 7. Flux principal

### Flux i alternatives

1. Recuperar el context de compra autoritatiu i el pagador declarat. Mostrar el destinatari fiscal editable sense substituir el pagador.
2. Normalitzar i validar al servidor. Al CURS existent es retallen espais, es normalitzen document/país i es comproven longituds, caràcters i email. Això no valida titularitat, tipus documental ni geografia.
3. Confirmar amb CSRF vigent. La sessió conserva dades, pagador, instant i hash del nonce. La continuació comprova token, context i nonce.
4. SIF revalida la confirmació. La policy exigeix instant UTC vàlid, antiguitat màxima de 1.800 s i tolerància futura de 60 s. En reús d'intenció compara receptor i pagador congelats; un canvi genera conflicte.
5. La intenció conserva el snapshot. L'emissió posterior usa les dades confirmades segons el circuit; confirmar per si sol no modifica cap factura ni cobrament.

Sense token, CSRF, nonce o vigència: rebutjar; la capa web mostra error i la policy SIF diferencia validació 422 i conflicte 409. No són codis HTTP garantits per totes les pàgines. Si canvien dades amb intenció en vol, reconciliar i tornar a confirmar segons el circuit; no alterar el JSON de l'ordre antiga. Si la factura ja existeix, preservar el snapshot fiscal i derivar la correcció al circuit postemissió corresponent.

`billing_profile_history` és esquema de perfil versionat. No s'ha localitzat un writer executable d'aquesta taula en `sif/src/`; això **no elimina** la confirmació existent en sessió/snapshot. El hash idempotent de petició, el hash fiscal encadenat i l'acceptació del receptor són evidències diferents.

## 8. Alternatives, errors i recuperació

### Contracte de precondicions i postcondicions

**Precondicions:** operació i import autoritatius; token i context de checkout vàlids; dades del destinatari i pagador diferenciades. La continuació exigeix sessió i confirmació vigents. En FINAL, també validacions UC-087/128 i representació resoltes segons la política aplicable.

**Postcondició d'èxit de la confirmació observada:** dades i pagador guardats en sessió amb instant i nonce; encara no hi ha un cobrament o factura creats per aquesta acció. La creació posterior d'intenció SIF conserva la confirmació al snapshot. En replay admès es conserva l'instant original.

**Postcondició d'error:** no autoritzar la continuació sense confirmació vàlida; qualsevol possible intenció anterior conserva les dades congelades. Recuperació: tornar a revisar/confirmar o reconciliar una ordre en vol segons el cas. No es prometeix una transacció única entre sessió PAY i BD SIF.

**Comunicacions:** resultat visible al formulari. No s'ha acreditat cap correu/outbox propi generat per confirmar; no afegir notificació obligatòria per analogia amb l'emissió o cobrament.

## 9. Sortides i postcondicions

Confirmació guardada en sessió i, en una acció posterior, snapshot d’intenció SIF. Confirmar no crea factura ni cobrament. Les garanties i límits de recuperació figuren a l’apartat 8.

## 10. Pàgines, apartats i codi

### Pàgines, passos i persistència observats

| Acció/apartat | Fitxer i mètode | Control/dada | Prova/evidència |
| --- | --- | --- | --- |
| Mostrar/revisar dades, `/confirmarFacturacioAuto/` | `web/pagina_confirmar_facturacio_automatic.php`; `CourseCheckoutPostGuard::authorize()` | POST i context de checkout; sortida escapada | Lectura estàtica; navegador pendent |
| Iniciar confirmació | `web/inc/CourseBillingConfirmation.php::begin()` | Token, identitat, import, CSRF; sessió màxim 1.800 s i caducitat del token | Lectura; sessió HTTP pendent |
| Confirmar formulari | `CourseBillingConfirmation::confirm()` | Format, context, CSRF, TTL; nonce i hash del nonce en sessió | Lectura; doble pestanya/CSRF real pendents |
| Efectuar pagament | `web/pagina_efectuar_pagament_automatic.php`; `requireConfirmed()` | Confirma nonce/context vigent abans d'enviar la confirmació al client SIF | Lectura; flux HTTP pendent |
| Crear/reutilitzar intenció | `sif/src/Service/RedsysCoursePaymentIntentService.php::createForPayCheckout()` | Policy; `confirmed_billing`, `declared_payer`, `billing_confirmed_at` al snapshot; comparació en replay | Policy pura 9/9; persistència/concurrència pendents |
| Construir futura factura | `LegacyCourseInvoicePayloadBuilder::build()` | Prefereix `confirmed_billing`; conserva branca llegada sense confirmació | Lectura; no equiparar tots els callers |
| Emetre | `InvoiceService::issueInvoice()`; `InvoiceRepository::insertInvoice()` | Operació UC-001 separada; `BILLING_*` a factura i hash idempotent de petició | Lectura acotada; emissió no executada |

Les rutes, hashes Git i SHA-256 i ancoratges de codi figuren al manifest. Els mètodes de sessió fan servir cookie Secure/HttpOnly/SameSite Strict; no s'ha comprovat la configuració efectiva del hosting.

## 11. Dades, transaccions i integracions

Sessió PAY i snapshot SIF són persistències diferents. `billing_profile_history` és esquema sense writer localitzat a `sif/src/`; no confondre’l amb la confirmació ja existent. La factura conserva BILLING_* en l’emissió posterior. Vegeu apartats 7 i 10.

## 12. Efectes fiscals i econòmics

Confirmació, emissió i cobrament són accions separades. La confirmació no assigna número, ALTA, CHARGE ni enviament AEAT. Qualsevol efecte posterior correspon a la UC emissora/econòmica.

## 13. Comunicacions i privacitat

Resultat visible al formulari; cap notificació/outbox pròpia acreditada. Separar email de lliurament, identitat fiscal i autorització. Detall conservat a l’apartat 8.

## 14. Auditoria, concurrència i idempotència

Conservar dades confirmades, pagador i instant; controlar token/context/CSRF/nonce i vigència. En replay d’intenció, comparar dades congelades i preservar l’instant original. Els hashes de reús, fiscal i acceptació tenen finalitats diferents; vegeu apartat 7.

## 15. Acceptació, proves i evidència

### Acceptació i pendents

| ID | Criteri | Estat al tall |
| --- | --- | --- |
| AC69-01 | Pagador diferent del receptor conservat; payload invàlid rebutjat | Cobertura parcial del runner pur 9/9 |
| AC69-02 | Confirmació caducada i replay amb receptor/pagador diferent rebutjats | Cobertura de policy; E2E pendent |
| AC69-03 | Salt de pantalla, CSRF, nonce alterat, sessió caducada i dues pestanyes no permeten continuar | Codi llegit; prova HTTP pendent |
| AC69-04 | Snapshot confirmat arriba a factura i replay no duplica intenció/factura/cobrament | MySQL i recorregut complet pendents |
| AC69-05 | Document estranger i domicili coherent segons política aprovada | Bloquejos de UC-087/128 encara oberts |
| AC69-06 | Canvi de perfil posterior no altera factura, PDF ni ordre en vol | Prova transversal pendent |

Pendent: política documental per país, font postal, evidència de representació quan pertoqui, historial durable de perfil si s'exigeix, cobertura de variants i proves d'entorn. No prescriure que confirmar creï `factura`, registre ALTA, notificació o pagament: aquests efectes pertanyen a altres accions.

## 16. Decisions, dependències i pendents

### Traçabilitat i avenç

Els antecedents continuen a [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-069.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-069-confirmar-congelar-dades-fiscals.md). **SUPERADA PER aquest dossier**, només l'afirmació general que falta tota confirmació; no es revalida en bloc la resta del material antic.

Consultades cerques GitHub de les tres UC i de la decisió de confirmació: antecedents #501, #782, #874, #885 i #913. La cerca no retorna estat fiable (`state=null`); `get_pr_info` de #823 ha retornat 404. No s'atribueix fusió o absència de dependències a aquests resultats. El codi s'afirma únicament pel commit local fixat. Cap PR creada, push, merge, migració ni desplegament en aquest lot. Cap trasllat de codi ni canvi de regla de negoci.

