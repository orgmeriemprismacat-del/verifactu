# Revalidació de contingut existent · UC-069, UC-087 i UC-128

**16/10/2026 · PARCIAL.** Codi local contrastat: `5693958af0e6f79311f35b75797d9f0b5db231cd`, observat després del tall anterior `e786a4ce0`. No s'han substituït serveis ni modificat codi de negoci. És una revisió documental amb proves pures; no una aprovació fiscal ni verificació de producció.

## Resultat de la revisió funcional

| UC | Correcció al document existent | Evidència i límit |
| --- | --- | --- |
| UC-069 | 16 afirmacions corregides: canal PAY/CURS existent, token/context/CSRF/nonce, resultats de confirmació i persistència de sessió/intenció. Confirmar no crea factura, ALTA, CHARGE o outbox per si mateix. | `CourseBillingConfirmation`, policy SIF, pantalla i servei d'intenció llegits; 9/9 comprovacions del runner pur. HTTP/sessió real/MySQL no executats. |
| UC-087 | 15 afirmacions corregides: separar format del checkout, validador genèric i mapper. No presentar un servei universal país/tipus o un resultat tipificat com a existent. | Confirmació admet document alfanumèric 5–20; mapper exigeix 9. Nom: 150 al checkout i 120 al mapper. No hi ha branca IDOtro localitzada en `sif/src/Aeat/`; classificació/països continuen pendents. |
| UC-128 | 14 afirmacions corregides: captura/format ja existeixen; normalitzador geogràfic, writer i propagació no acreditats. La taula address_validation_case existeix en SQL. | Policy comprova format; la pantalla precàrrega ES sense llegir Pais. Cerca de billing_profile_history/address_validation_case en `sif/src/` sense writer localitzat. No és prova exhaustiva de totes les integracions. |

S'han revisat les fitxes originals, no creat una segona fitxa buida: [UC-069](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-069.md), [UC-087](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-087.md), [UC-128](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-128.md). Es conserven IDs d'afirmació i seccions; versió 1.2 amb fonts SRC-101–110 i hashes normalitzats LF del tall.

Els UML integrats existents incorporen una nota de revalidació i accés a les vistes contrastades: [UC-069](../../documentacio-pendent-validacio/07-uml-integrat/uc-069-confirmar-congelar-dades-fiscals.md), [UC-087](../../documentacio-pendent-validacio/07-uml-integrat/uc-087-validar-receptor-estranger-dades-incompletes.md), [UC-128](../../documentacio-pendent-validacio/07-uml-integrat/uc-128-normalitzar-adreca-cp-poblacio-abans-factura.md). Els diagrames històrics es mantenen com a antecedents de disseny; les vistes DESENVOLUPAT/FINAL recontrastades són a les galeries dels dossiers. La nota anterior sobre E1 no es reaprova ni s'universalitza.

## Fonts de codi recontrastades

- [Sessió i confirmació PAY](../../web/inc/CourseBillingConfirmation.php): begin, confirm, requireConfirmed, normalize.
- [Policy SIF](../../sif/src/Service/CourseBillingConfirmationPolicy.php): normalize i assertSameFrozen.
- [Intenció CURS](../../sif/src/Service/RedsysCoursePaymentIntentService.php): createForPayCheckout i camps congelats del snapshot; lectura acotada a aquest recorregut.
- [Pantalla PAY](../../web/pagina_confirmar_facturacio_automatic.php): precàrrega, CSRF, dades i nonce.
- [Validador genèric](../../sif/src/Service/InvoicePayloadValidator.php), [mapper fiscal](../../sif/src/Aeat/FiscalMapper.php) i [builder](../../sif/src/Service/LegacyCourseInvoicePayloadBuilder.php): contractes diferents i preferència del billing confirmat quan existeix.
- [Esquema de validació postal](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql): model físic, sense deduir-ne execució o desplegament.

## Reconciliació transversal dels 142 casos

La [matriu de referències](auditoria-referencies-142-uc-2026-10-16.md) i el [registre detallat](auditoria-referencies-142-uc-2026-10-16.json) cobreixen els documents existents indexats pels 142 IDs. Es corregeixen només rutes que encara apuntaven a una ubicació antiga, quan aquesta no existeix i el mateix fitxer és present en la ubicació de trasllat. No es reclassifica l'històric ni se'n dedueix vigència semàntica.

Sis referències restants s'han tractat explícitament: auditories d'UC-016a/b d'una data no localitzada es conserven com a referències històriques sense enllaç fictici; activitats UC-016 s'enllacen al snapshot existent de la PR #234, identificat com a snapshot; dos handlers de certificat citats en UC-124 queden marcats com a no localitzats, sense atribuir-los vigència actual.

Els hashes capturats en fitxes antigues poden ser d'altres talls. Una diferència amb el checkout actual es registra com a necessitat de contrast; no s'esborra l'evidència històrica ni es recalcula silenciosament per aparentar que era actual.

## Proves i dependències

Executat: `php -n sif/tests/run-course-billing-confirmation-pure.php`, PHP 8.4.26 local, **9/9 PASS**, sense HTTP ni BD. Les proves de format, el validador del catàleg i el reparador de rutes tenen evidència separada a [verificació del lot](verificacio-revalidacio-documental-2026-10-16.json). Renderització no equival a execució del cas.

Cerca de PR obertes amb «billing confirmation»: retorna #874, però l'estat normalitzat del connector és nul; no s'infereix vigència, fusió ni absència de dependències d'aquesta consulta. Les afirmacions d'implementació es fonamenten en el codi local fixat, no en aquell resultat. Una PR amb fiscalitat o canvis de caller continua requerint revisió pròpia.

**Pendent:** revalidació semàntica de la resta del catàleg, identitat/representació i política per país/document, font postal, cobertura de canals, writer/historial quan es requereixi, proves HTTP/MySQL/concurrència i entorns. No hi ha desplegament ni GO fiscal/operatiu.
