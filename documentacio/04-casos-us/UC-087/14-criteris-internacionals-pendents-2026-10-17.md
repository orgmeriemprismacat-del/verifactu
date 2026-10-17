# UC-087 / UC-128 / UC-069 — Decisions fiscals internacionals pendents (17/10/2026)

> **ESTAT: PROPOSAT / PENDENT DE DECISIÓ I VALIDACIÓ FISCAL.** Aquest dossier NO és una aprovació normativa, una autorització de cobrament, ni una modificació de `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` o de `DEC-UC128-MINIM-2026-10-16-01`. Qualsevol criteri que canviï una obligació fiscal/comercial requereix confirmació explícita de la responsable, assessorament fiscal quan pertoqui i registre canònic abans de promoure codi. **No activar `SIF_UC087_IDOTRO_ISSUANCE_ENABLED`.**

## Fonts oficials i límit d'interpretació

- **BOE, RD 1619/2012 (art. 6.1):** per a una factura completa, identifica els elements de receptor que pertoquen i el **domicili** del destinatari; el precepte no es pot reduir a una regla universal de cinc dígits de CP. [Text consolidat oficial](https://www.boe.es/eli/es/rd/2012/11/30/1619/).
- **AEAT, aplicació gratuïta VERI*FACTU — emissió de factures:** en la captura del destinatari distingeix NIF d'altres identificadors i explica que **província i CP no són obligatoris al formulari si el país del domicili no és Espanya**. És evidència d'interfície oficial, **no** prova automàtica de compatibilitat de tots els XML, tipus de factura, cossos d'API, PDF o polítiques internes de PrisMa. [Guia AEAT](https://sede.agenciatributaria.gob.es/Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/aplicacion-gratuita-verifactu-aeat/emision-facturas.html).
- **AEAT, FAQ VERI*FACTU de procediments (21/07/2026):** diferencia F1/F2 per tipus de factura i identificació requerida; no permet assumir que qualsevol receptor sense identificació es facturi arbitràriament com a F2. [FAQ oficial](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html).

Aquestes fonts són per preparar la decisió, **no** un GO ni una interpretació fiscal final sobre les operacions formatives exemptes, persones no censades o múltiples receptors.

## Decisions explícites encara no aprovades

| ID de proposta | Dilema i criteri que cal acordar | Estat tècnic actual i barriera |
| --- | --- | --- |
| **PROP-INTL-UC087-01 · CP no-ES** | Si l'adreça fiscal estrangera té CP desconegut/inexistent, ¿es pot confirmar i emetre amb nom, domicili/ciutat/país i identificació legal suficients? Com diferenciar regla fiscal obligatòria, dada comercial recomanada i PDF? | #945 checkout i SIF encara exigeixen CP; #928 PDF i #942 mappers/guards han de revalidar-se **junts**. No desactivar només un validador. La manca de catàleg extern no bloqueja per si sola el desenvolupament, però tampoc valida una adreça. |
| **PROP-INTL-UC087-02 · NIF i IDOtro** | Matriu de `NIF` espanyol identificat/estranger, `IDOtro/CodigoPais/IDType/ID`, país de domicili diferent del país documental, comprovació censal i tractament del tipus 07 si és realment aplicable al servei VERI*FACTU utilitzat. | Nucli tècnic pur UC087 ja existeix a main (#1063), però IDOtro continua OFF; #942 mapper, #945 captura i #944 operador no acrediten el cas complet. No inferir tipus pel país; no copiar regles SII a VERI*FACTU sense verificació. |
| **PROP-INTL-UC069-03 · consentiment i procedència** | Qui pot confirmar un receptor estranger, amb quina comprovació d'identitat, fonts i evidència de modificació; què fer si el receptor de la factura és una entitat diferent de l'alumne. | UI INTRA/proxy #944, client HMAC successor #1064 i PAY #945 han de mantenir explícits actor, rol, country, document, província si escau, fingerprint i `confirmed_fiscal_snapshot=true`. Sense prova, 409/503; mai adjudicar al receptor l'adreça acadèmica o el titular de targeta. |
| **PROP-INTL-UC088-04 · N F1 amb 1 CHARGE** | Criteri d'elegibilitat de N receptors jurídicament reals: línia/operació, percentatge i base fiscal, descompte, règim/exempció, F1 prèvies, rectificatives, repartiment exacte i traça de titularitat dels fons. | La regla funcional DEC-UC088 aprova l'objectiu de **1 cobrament real i N factures legítimes**, **no** l'executor fiscal internacional. #856 disposa de preflight/guard, no productor de consentiment per inscripció ni liquidació atòmica N F1; #962 main rebutja rutes no demostrades. Mantenir NO-GO. |
| **PROP-INTL-UC128-05 · discrepància posterior** | Quan el CP/província/nom/document corregits exigeixen revisió humana, una altra intenció o rectificativa; classificació quan existeix `DS_ORDER` pendent o factura emesa. | No mutar `confirmed_billing`, `BILLING_*`, PDF ni registre AEAT; seguir UC-120/074/005, amb historial i idempotència. |

## Proves d'acceptació condicionades a les decisions

- Receptor amb NIF espanyol explícit i domicili FR: preservar país i tipus per separat, revalidar XML i PDF, i no inventar CP/country d'identificador.
- Receptor amb document estranger tipus 03 i país emissor diferent del domicili: el gate IDOtro ha de continuar refusant emissió fins a decisió i test AEAT/XSD autoritzat; no convertir passaport en NIF.
- Receptor ES sense província confirmada: fallada pre-snapshot; no copiar de l'alumne, ni construir CP o població ficticis.
- Receptor no-ES sense CP: **cas decisional pendent**; la suite de regressió ha de provar alhora PAY, proxy, servei SIF, mapper, PDF i errors de recuperació quan es decideixi. No reetiquetar el bloqueig actual com defecte sense acord.
- PACK/GRUP amb dos receptors fiscals diferents: negar nou CHARGE en la ruta d'emissor únic; quan existeixi executor aprovat, demostrar sota transacció un sol CHARGE i dos F1 sense duplicats, amb `payment_allocation`, fons, PDF/AEAT i outbox coherents, més replay/concurrència.
- Reconfirmació diferent després d'intent congelat i després d'una factura: conflicte i decisió fiscal/revisió, mai UPDATE silenciós.

## Dependències i traçabilitat

**main** conté la decisió parcial UC087 i la funcional UC088, a més del nucli pur #1063. #942 és propietària del mapper/identificador; #945 de la captura PAY/validacions; #944 de l'operador i receptor d'UC004-V2; #1064 del signador separat de F-03/#852; #856 de guards/planner multi-receptor; #928 del PDF; els serveis Redsys i altres PR conserven els seus propietaris. **No duplicar codi entre aquests fronts.**

Fins a decisió expressa: deixar IDOtro i multireceptor **OFF / fail-closed**, no adoptar una validació geogràfica artificial, no promoure `codi-drive` o `original`, no confondre aprovació funcional amb GO fiscal i no simular un E2E amb dobles com si fos entorn real.

**DOCUMENTAT EN BRANCA #942, NO APROVAT, NO EXECUTAT FISCALMENT, NO DESPLEGAT.** Cap merge, rebase, FTP, migració de BD, activació de flags o escriptura fiscal.
