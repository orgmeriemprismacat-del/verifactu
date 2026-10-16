# Fitxa funcional · UC-128 · Validar i normalitzar adreça, codi postal i població

## 1. Metadades i fonts

**Revalidació posterior del 16/10/2026:** contrast al commit local `5693958af0e6f79311f35b75797d9f0b5db231cd` i correcció de la fitxa/UML originals; [resultats, proves i límits](../../00-governanca-documental/revalidacio-contingut-uc-069-087-128-2026-10-16.md). El tall anterior següent es conserva com a antecedent.

Revisió del **15/10/2026**, base local `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. **PARCIAL / FONT POSTAL I POLÍTICA PENDENTS**. [UML](01-uml.md) · [Fonts](02-fonts-i-evidencia.json) · [UC-069](../UC-069/README.md) · [UC-087](../UC-087/README.md).

### Objectiu i estat

Validar el domicili del destinatari fiscal abans de congelar-lo. Conservar entrada original, proposta, font/regla, decisió i abast de propagació. La neteja d'espais o una llista de poblacions no acrediten que una adreça existeixi o que CP, país i població siguin coherents.

DOCUMENTAT: aquest dossier local i esquema existent. IMPLEMENTAT: controls de format i captura de domicili en confirmació CURS, suggeriments legacy i columnes de persistència. **Normalitzador geogràfic complet i writer d'expedients no localitzats a `sif/src/`**. PROVAT: policy CURS 9/9 amb cobertura indirecta; cap prova postal específica executada. VERIFICAT: fonts/hash i lectura acotada. ACTUAL PRODUCCIÓ: NO VERIFICAT. DESPLEGAT: cap actuació en aquest lot; entorns no certificats.

### Quatre perspectives

| Perspectiva | Contrast |
| --- | --- |
| ORIGINAL | `original/web/ajax/buscarPoblacio.php` cerca `poblacions.POBLE` per CP i retorna HTML; és suggeriment, sense prova d'homologació postal. Gestió d'entitats històrica separada del participant. |
| ACTUAL PRODUCCIÓ | No inspeccionada; les còpies Git no acrediten allò que hi ha desplegat. |
| DESENVOLUPAT | Confirmació CURS amb adreça/CP/ciutat/país; taula `address_validation_case` i perfil versionat declarats en migracions. |
| FINAL | Validació segons país/font aprovats, proposta visible, revisió de discrepàncies, acceptació versionada i propagació per destí; preservació de factura i ordres congelades. |

## 2. Objectiu, abast i variants

Validar i normalitzar el domicili del destinatari fiscal abans de congelar-lo, conservant original, proposta, font/regla, decisió i resultat per destí. Neteja de format i suggeriment de poblacions no acrediten coherència postal.

## 3. Actors, rols i permisos

Destinatari o representant habilitat, gestió autoritzada i adaptador postal només quan estigui aprovat i integrat. No es designa proveïdor nou ni s’acredita un revisor executable universal.

## 4. Precondicions

Destinatari i rol de domicili identificats; original i font d’origen conservables; estat d’operació/factura conegut. En FINAL, font postal, política i permisos de revisió aprovats.

## 5. Entrades

Destinatari, rol, operació, sistema/referència d’origen, país, província/regió, adreça, CP i població. Domicili d’empresa separat del domicili acadèmic del participant. Camps i límits observats a l’apartat 10.

## 6. Regles i càlculs

Aplicar format i coherència segons la política del país aprovada. No imposar CP espanyol universal ni substituir país/població dubtosos silenciosament. La policy CURS fa controls de format, no homologació geogràfica.

## 7. Flux principal

### Contracte funcional

Actors: titular del domicili fiscal o representant habilitat; gestió amb permisos del canal; adaptador postal només quan s'hagi escollit i integrat. Cap servei/proveïdor nou queda aprovat aquí.

Entrada: destinatari intern i rol d'adreça, operació si existeix, sistema/referència d'origen, país, província/regió, domicili, CP i població. El domicili d'una empresa receptora es recupera de l'empresa; no s'omple amb el de l'alumne perquè sigui el disponible.

1. Recuperar dades originals i comprovar si l'operació ja està congelada o facturada.
2. Aplicar neteja de format i, en el disseny final, la regla postal versionada del país. No imposar CP espanyol a totes les jurisdiccions.
3. Mostrar proposta i discrepància. Si no hi ha coincidència, crear/revisar expedient segons política aprovada; no substituir població o país silenciosament.
4. Acceptar o rebutjar amb actor, data i motiu. Només les dades acceptades alimenten una nova confirmació UC-069. Un canvi material d'intenció en vol requereix reconciliació; no editar-ne el snapshot.
5. Propagar només als perfils i operacions autoritzats. Registrar resultat per destí i reintentar el destí fallit. Una factura emesa conserva les dades originals; si contenia un error, classificar la correcció amb UC-074/UC-005. Un canvi de domicili posterior no equival automàticament a error fiscal original.

Els passos d'expedient, validació geogràfica i propagació són **disseny pendent**, no flux acreditat en execució. La confirmació ja existent conserva dades al checkout, però no implementa tots aquests passos. UC-128 no crea factura, CHARGE, REFUND ni compensació per si sola.

## 8. Alternatives, errors i recuperació

### Contracte de precondicions i postcondicions

**Precondicions:** destinatari i rol del domicili identificats; dades originals i font d'origen conservables; coneixement de si hi ha operació congelada o factura. En FINAL, font postal, regla per país i permisos del revisor aprovats.

**Postcondició d'èxit objectiu:** original, proposta acceptada, regla/font, actor, instant i motiu traçables; nova confirmació quan pertoqui; resultat per destí de propagació. No modifica automàticament factures emeses ni operacions congelades.

**Alternatives i errors:** absència de font, diverses coincidències, format admès però geografia inconsistent, rebuig de proposta, revisió concurrent i destí de propagació indisponible. Conservar discrepància; resoldre segons política i reintentar només el destí pendent. El writer complet no s'acredita en aquesta revisió.

**Comunicacions:** proposta/discrepància visible a l'actor habilitat en el disseny final; no hi ha pantalla de revisió postal ni notificació pròpia acreditades. Cap cobrament, devolució o factura com a efecte de normalitzar.

## 9. Sortides i postcondicions

En FINAL: proposta acceptada, font/regla, actor/instant/motiu i resultat de propagació traçables; nova confirmació si pertoqui. En DESENVOLUPAT, capturar domicili no acredita expedient ni propagació geogràfica.

## 10. Pàgines, apartats i codi

### Pàgines i components

| Acció/apartat | Fitxer/mètode o taula | Resultat observat i límit |
| --- | --- | --- |
| Suggerir població per CP (ORIGINAL) | `original/web/ajax/buscarPoblacio.php` → SELECT `poblacions WHERE CP=?` | Retorna llista; no és acceptació fiscal ni certificació d'existència |
| Domicili d'entitat (ORIGINAL) | `original/intranet/alumnes-genera-entitat.php` i JS | Font històrica; no s'ha revalidat el backend complet d'edició ni els permisos reals |
| Revisió del domicili PAY | `web/pagina_confirmar_facturacio_automatic.php`; `CourseBillingConfirmation::normalize()` | Trim i longitud: address 3–180, cp 2–20, city 2–100, country dues lletres; province string 0–100. Són bytes amb `strlen`, no catàleg postal |
| Revalidació SIF | `CourseBillingConfirmationPolicy::normalize()` | Controls de format equivalents; no consulta una font geogràfica |
| Snapshot i factura futura | `RedsysCoursePaymentIntentService`; `LegacyCourseInvoicePayloadBuilder`; `InvoiceRepository::insertInvoice()` | Dades confirmades i després `factura.BILLING_ADRECA/CP/POBLACIO/PROVINCIA/PAIS`; caller legacy encara pot prendre dades de la inscripció |
| Expedient postal (esquema) | `address_validation_case` | Original/hash, proposta, versió de regla, estat, revisió, motiu i resultat de propagació; no s'ha localitzat writer a `sif/src/` |
| Perfil fiscal (esquema) | `billing_profile_history` | Versions/snapshot/hash i vigència; no prova del normalitzador ni de propagació executada |

`address_validation_case` és a `2026_09_16_000006_add_cross_system_control_tables.sql`; la clau única és sistema, referència i hash original. Això no implementa per si sol permisos, concurrència de revisió ni reintents del writer. `personal_data_change_request` és una peça relacionada de canvi de dades, no el substitut del contracte postal.

La precàrrega de la pantalla CURS consulta adreça, CP i població d'`inscripcions`, però inicialitza país `ES` i província buida sense llegir `Pais`. És un GAP concret per a domicilis estrangers: l'existència del camp editable no garanteix que el valor inicial sigui correcte.

Les mencions històriques a disset writers i `poblacions_validar` són antecedents: no s'ha reexecutat aquest inventari en aquest lot i no se'n presenta el recompte com a estat actual. Una parella candidata no és automàticament una dada aprovada.

## 11. Dades, transaccions i integracions

address_validation_case i billing_profile_history estan declarades en migracions; writer postal complet no localitzat a sif/src. La clau d’esquema no implementa per si sola concurrència o reintents. Detall de camps i límits a l’apartat 10.

## 12. Efectes fiscals i econòmics

Normalitzar no crea factura, CHARGE, REFUND, saldo o compensació. Preservar factura i ordres congelades; una correcció del perfil vigent no modifica automàticament el document original.

## 13. Comunicacions i privacitat

Proposta/discrepància visible al revisor en FINAL; pantalla de revisió i notificació pròpies no acreditades. Custòdia i destinatari segons permisos del canal; detall a l’apartat 8.

## 14. Auditoria, concurrència i idempotència

Original i proposta, font/regla, versió i decisió traçables. Propagació per destí i reintent només del fallit en FINAL; writer, permisos i proves concurrents pendents. No s’atribueix execució a les columnes SQL.

## 15. Acceptació, proves i evidència

### Errors, acceptació i pendents

| ID | Escenari / resultat exigible | Evidència al tall |
| --- | --- | --- |
| AC128-01 | Dades no buides però CP/població incompatibles: no certificar coherència per haver passat `normalize()` | Límit de codi observat; prova postal pendent |
| AC128-02 | CP estranger alfanumèric o país sense el mateix format postal que ES: aplicar política del país aprovada | Matriu per país pendent |
| AC128-03 | Adreça d'entitat diferent de la del participant: conservar destinatari correcte | Prova integrada pendent |
| AC128-04 | Font postal caiguda/desconeguda: resultat explícit i revisió segons política, sense dades fabricades | Adaptador/política pendents |
| AC128-05 | Dues revisions o propagació parcial: versió/decisió consistent i reintent per destí | Writer i proves concurrents pendents |
| AC128-06 | Canvi després de DS_ORDER o factura: preservar instantànies prèvies i classificar | Policy CURS parcial; E2E pendent |

**PENDENT DE DECISIÓ:** font i versió de referència postal, jurisdiccions, camps obligatoris/excepcions, qui resol discrepàncies i quan s'impedeix congelar/emetre. **PENDENT D'IMPLEMENTACIÓ/PROVA:** adaptador, writer/revisor autoritzat, idempotència, propagació, fallades parcials i proves d'entorn. No es dóna per implementat el bloqueig geogràfic perquè el formulari exigeixi CP i ciutat.

## 16. Decisions, dependències i pendents

### Traçabilitat i avenç

Antecedents conservats: [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-128.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-128-normalitzar-adreca-cp-poblacio-abans-factura.md). **SUPERADA PER aquest dossier** la lectura que omet els controls de format CURS o tracta la persistència postal només com a proposta sense taula específica. La validació geogràfica continua pendent.

La cerca GitHub UC-128 ha retornat la PR #128 d'UC-015; és coincidència de número, no evidència d'aquesta UC. Límits de PR relacionades a [UC-069](../UC-069/00-fitxa-funcional.md#traçabilitat-i-avenç). Les fonts originals són immutables. No s'ha mogut codi, implementat cap nova regla, escrit a BD, publicat PR, fusionat ni desplegat. Les matrius i UML descriuen només el perímetre llegit, amb FINAL pendent separat de DESENVOLUPAT.

