# Fitxa funcional · UC-087 · Validar receptor estranger o amb dades fiscals incompletes

## 1. Metadades i fonts

**Revalidació posterior del 16/10/2026:** contrast al commit local `5693958af0e6f79311f35b75797d9f0b5db231cd` i correcció de la fitxa/UML originals; [resultats, proves i límits](../../00-governanca-documental/revalidacio-contingut-uc-069-087-128-2026-10-16.md). El tall anterior següent es conserva com a antecedent.

Revisió del **15/10/2026**, base local `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. **PARCIAL / PENDENT VALIDACIÓ FISCAL**. [UML](01-uml.md) · [Fonts](02-fonts-i-evidencia.json) · [UC-069](../UC-069/README.md) · [UC-128](../UC-128/README.md).

### Objectiu i estat

Determinar si les dades identifiquen prou el **destinatari fiscal real** abans de congelar-les. País del domicili, nacionalitat del participant, país emissor del document i tipus d'identificador no són una mateixa dada. Un alumne estranger pot participar en una compra facturada a una entitat diferent.

DOCUMENTAT: revisió local i antecedents. IMPLEMENTAT: controls de presència/format en les peces descrites; **no s'acredita un validador universal per país/document**. PROVAT: policy de confirmació CURS 9/9, cobertura indirecta i insuficient per aquesta UC. VERIFICAT: estàtic acotat. ACTUAL PRODUCCIÓ: NO VERIFICAT. DESPLEGAT: cap actuació en aquest lot. No hi ha GO ni tancament fiscal.

### Contrast de les quatre perspectives

| Perspectiva | Resultat |
| --- | --- |
| ORIGINAL | Gestió d'entitats a `original/intranet/`, separada del participant i del contacte. La lectura no acredita producció. |
| ACTUAL PRODUCCIÓ | Sense hashes/configuració del hosting ni operació real. |
| DESENVOLUPAT | Confirmació CURS amb país i document obligatoris; validador genèric i mapper tenen contractes diferents. |
| FINAL | Matriu aprovada país/tipus documental, validació del receptor, representació i mapatge fiscal compatibles; resolució explícita dels casos incomplets abans de l'emissió. |

## 2. Objectiu, abast i variants

Identificar el destinatari fiscal real, especialment quan país o document no encaixen en el contracte domèstic. Participant, pagador, contacte i receptor poden ser persones diferents. La política universal país/document continua pendent.

## 3. Actors, rols i permisos

Destinatari o representant habilitat i gestió autoritzada segons el canal. Un correu no acredita representació. El context de checkout no constitueix permís general d’intranet; detall del flux a l’apartat 7.

## 4. Precondicions

Receptor real seleccionat, canal i actor autoritzats, dades explícites. La política per país/tipus i la compatibilitat fiscal són precondicions de FINAL encara pendents, no controls universals ja implementats.

## 5. Entrades

Receptor intern, nom, país de domicili, tipus/número/país emissor del document quan pertoqui, font/versió de dades i operació. El camp existent billing.nif no cobreix per si sol aquesta estructura objectiu.

## 6. Regles i càlculs

### Correcció principal: tres controls diferents

| Capa | Comportament observat | Límit |
| --- | --- | --- |
| `CourseBillingConfirmation::normalize()` i `CourseBillingConfirmationPolicy::normalize()` | Document alfanumèric de 5–20 caràcters després de normalitzar; país de dues lletres; domicili, CP, ciutat i email amb controls de format | Dues lletres no acrediten un país admès; no comprova tipus documental, titularitat ni validesa per jurisdicció |
| `InvoicePayloadValidator::validate()` | Exigeix `billing.name/nif` no buits i valida altres camps d'emissió | No és el mateix control que el checkout ni valida geografia |
| `FiscalMapper::billing()` / `nif()` | Exigeix nom amb límit 120 i identificador de **9 caràcters alfanumèrics**; `map()` construeix `Destinatarios.IDDestinatario[].NIF` si tipus diferent de F2 | No s'ha localitzat branca `IDOtro` en `sif/src/Aeat/`. Acceptar un document al checkout no acredita que el mapper l'admeti o el representi correctament |

La longitud de nom de confirmació arriba a 150, diferent dels 120 del mapper. Aquesta discrepància és un GAP de compatibilitat, no una nova política fiscal. La regex del mapper tampoc prova dígit de control o pertinença del NIF.

`LegacyCourseInvoicePayloadBuilder` prefereix `confirmed_billing` quan existeix; la branca llegada llegeix `DNI/Pais` i usa `ES` si manca el país. `InvoiceRepository::insertInvoice()` també té fallback `ES`. Cal identificar el caller abans d'afirmar que sempre es valida país o que sempre s'infereix Espanya.

La pantalla CURS inicialitza `billing.country` amb `ES` i província buida; el SELECT de precàrrega no llegeix `Pais`. El país és editable i obligatori en confirmar, però això no demostra que la proposta inicial reflecteixi un domicili estranger. Cal provar aquesta variant explícitament.

## 7. Flux principal

### Actors, dades i flux

Actors: destinatari o representant habilitat i gestió autoritzada. El backend del canal ha de comprovar l'abast; un email no és acreditació de representació. La sessió CURS i l'API SIF no són un procediment general d'aprovació documental.

Entrada objectiu pendent de contracte complet: receptor intern, país de domicili, tipus/número/país emissor del document quan calgui, dades fiscals, font i versió de dades, operació i actor. El camp existent `billing.nif` no representa per si sol tota aquesta estructura.

1. Seleccionar el destinatari real; separar entitat, participant, pagador i contacte.
2. Comprovar dades presents amb el control del canal. Aplicar una matriu país/document només quan estigui aprovada i implementada.
3. Si falten dades o no hi ha representació fiscal compatible, no donar el receptor per validat. El circuit objectiu ha de resoldre la discrepància abans de l'emissió; aquesta revisió no afegeix el bloqueig al runtime.
4. Quan hi hagi dades suficients i política compatible, passar-les a UC-069 i conservar la versió confirmada. El règim fiscal depèn de l'operació i de la política aplicable; no es dedueix d'un domicili estranger o d'IVA zero.
5. Si ja hi ha una ordre bancària, preservar-ne el snapshot. Si ja hi ha factura, conservar `BILLING_*` i derivar la correcció al circuit UC-074/UC-005 segons classificació, sense UPDATE fiscal directe.

Un ingrés real amb receptor pendent necessita traça i conciliació; no inventar factura, NIF, cobrament ni devolució per completar dades. La validació del receptor no modifica `payment_allocation` per si mateixa.

## 8. Alternatives, errors i recuperació

### Contracte de precondicions i postcondicions

**Precondicions:** destinatari real distingit de l'alumne/pagador/contacte; canal i actor habilitats; país i identificador explícits. En FINAL, política país/document aprovada i compatible amb el mapper. Aquesta última precondició no es dona per implementada al checkout existent.

**Postcondició d'èxit objectiu:** resultat de validació i versió de dades traçables, compatibles amb la confirmació UC-069. Cap factura o cobrament neix només per validar el receptor.

**Alternatives i errors:** dades absents, tipus desconegut, país incoherent, representació insuficient, document admès per UI però rebutjat pel mapper, o canvi amb ordre en vol. Demanar aclariment/revisió segons política; preservar dades i evidència econòmica anteriors. No convertir un identificador estranger a un NIF inventat.

**Comunicacions i privacitat:** petició d'aclariment restringida al subjecte/representant habilitat; no s'ha acreditat un servei de comunicacions propi d'UC-087. Retenció i accés als justificants continuen pendents de contracte.

## 9. Sortides i postcondicions

En FINAL, resultat de validació i versió traçables i compatibles amb UC-069. Cap factura ni cobrament com a efecte propi de validar. En DESENVOLUPAT, format admès al checkout no garanteix admissió pel mapper.

## 10. Pàgines, apartats i codi

### Pàgines, dades i proves

| Acció/apartat | Font executable / dades | Cobertura |
| --- | --- | --- |
| Revisar document/país a PAY | `web/pagina_confirmar_facturacio_automatic.php`; normalització en `web/inc/CourseBillingConfirmation.php` | Lectura; policy compartida provada parcialment, pantalla no executada |
| Revalidar confirmació | `sif/src/Service/CourseBillingConfirmationPolicy.php` | Runner pur 9/9; no acredita casos estrangers |
| Construir factura de curs | `LegacyCourseInvoicePayloadBuilder::build()/billing()/confirmedBilling()` | Lectura, dos camins diferenciats |
| Validar emissió i representar receptor | `InvoicePayloadValidator::validate()`; `FiscalMapper::map()/billing()/nif()` | Lectura; compatibilitat país/tipus pendent |
| Persistir receptor | `InvoiceRepository::insertInvoice()` → `factura.BILLING_*` | Lectura; no s'ha emès factura |
| Historial del perfil | `billing_profile_history` al SQL | Sense writer localitzat a `sif/src/`; no certificat de validació estrangera |

## 11. Dades, transaccions i integracions

Snapshot de la intenció i factura posterior separats; la branca llegada i InvoiceRepository mantenen fallback ES quan falta país. Perfil versionat només com a esquema, sense writer acreditat. Fonts i capes als apartats 6 i 10.

## 12. Efectes fiscals i econòmics

No deduir règim fiscal de domicili estranger, nacionalitat o IVA zero. No inventar NIF, factura, CHARGE ni REFUND per completar el receptor. Correccions postemissió requereixen classificació separada.

## 13. Comunicacions i privacitat

Aclariment amb accés restringit al subjecte/representant habilitat; servei específic de comunicacions no acreditat. Retenció de justificants pendent de contracte. Vegeu apartat 8.

## 14. Auditoria, concurrència i idempotència

Preservar snapshot d’ordres existents i factura emesa. Canvis amb ordre en vol requereixen reconciliació; no duplicar evidència econòmica ni reescriure la identitat fiscal històrica.

## 15. Acceptació, proves i evidència

### Acceptació i decisions pendents

| ID | Escenari / resultat exigible | Estat |
| --- | --- | --- |
| AC87-01 | Document acceptat pel checkout però incompatible amb mapper: detectar abans de confirmar aptitud fiscal | GAP; prova de recorregut pendent |
| AC87-02 | País absent a branca llegada: no considerar el fallback ES una validació | Observat; tractament de caller pendent |
| AC87-03 | Alumne estranger i factura a escola: validar les dades de l'escola | Prova transversal pendent |
| AC87-04 | Nom 121–150 o document de longitud diferent de 9: no confondre validació UI amb compatibilitat mapper | GAP de contracte; pendent |
| AC87-05 | Canvi de país/document amb ordre en vol: conflicte i reconciliació sense mutar ordre | Policy parcial; MySQL/E2E pendent |
| AC87-06 | Document corregit després d'emetre: perfil nou separat de factura original | Pendent de recorregut postemissió |

**PENDENT DE DECISIÓ / VALIDACIÓ FISCAL:** tipus i països admesos, ús de representacions alternatives al NIF, evidència necessària, responsable de revisió, retenció segura de documents i camps obligatoris per variant. No s'aproven codis AEAT ni formats fiscals nous en aquest dossier. Els estats VALID/PENDING/REJECTED de l'històric continuen sent propostes, no enums acreditats del runtime.

## 16. Decisions, dependències i pendents

### Avenç i antecedents

Es conserven [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-087.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-087-validar-receptor-estranger-dades-incompletes.md). **SUPERADA PER aquest dossier** la descripció incompleta de la cadena de validació: s'afegeixen confirmació CURS i límit del mapper, sense donar per resolt el cas estranger.

La cerca GitHub literal UC-087 no ha retornat resultats; no demostra absència de PR. Limitacions comunes de la consulta, PR relacionades i decisió aprovada: [UC-069](../UC-069/00-fitxa-funcional.md#traçabilitat-i-avenç). No s'ha fet una auditoria legal, consulta d'identitat, revisió exhaustiva de callers, prova AEAT/XSD/HTTP/MySQL, nova migració, publicació remota ni desplegament.

