# DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02

**Data:** 24/10/2026. **Origen:** confirmació expressa de la responsable a les respostes 1–7 i 9 del qüestionari UC-130. **Estat:** ACORDADA en el perímetre indicat; documentada a la PR #1301 (encara DRAFT, NO integrada a main), no implementada ni desplegada. La numeració UC-130 continua proposada.

## Regles aprovades

- **D130-01 / Altes:** la pantalla incorpora inscripcions existents i permet iniciar-ne de noves mitjançant la UC-107, respectant-ne les validacions de matrícula i places.
- **D130-02 / Permisos:** **Secretaria i Gestió, totes dues amb totes les funcionalitats UC-130**, incloses crear, afegir/retirar, proposar i confirmar imports comercials i gestionar pagaments. Les operacions econòmiques delegades continuen subjectes als controls obligatoris de les UC propietàries. No inventar IDs de rol ni atribuir permisos addicionals a Facturació.
- **D130-03 / Pactes:** preus per trams vigents del curs/edició per defecte; si hi ha excepció, pactar import **per alumne/matrícula**, conservant **motiu, autor, import i vigència**. No sobrescriure el pacte vigent sense confirmació expressa, segons DEC-UC118-UC130 anterior.
- **D130-04 / Grups mixtos:** cada curs manté **els seus propis trams i descomptes**; cap tram global que sumi persones de cursos diferents. Les regles detallades d'acumulació de promocions continuen vinculades a les decisions transversals vigents.
- **D130-05 / Identitat:** un grup comercial es vincula ordinàriament a **una empresa o entitat**, pot començar amb **una sola persona** i **una matrícula no pot pertànyer a dos grups comercials actius**. Garantir unicitat també en concurrència, conservar IDPAG i identificadors històrics.
- **D130-07 / Modificar imports:** dues accions diferenciades des de la pantalla: (a) proposar un nou **preu comercial**, aplicar-lo només després de confirmació, i (b) gestionar l'**import pendent de cobrament** mitjançant les UC econòmiques responsables, després de consultar cobertura SIF. La segona via no és un UPDATE directe d'A_PAGAR ni pot reescriure factura, cobrament, CHARGE o DS_ORDER. Els canvis postcobrament continuen **PENDENT VALIDACIÓ FISCAL**.
- **D130-08 / Pagaments:** generar/consultar enllaços i gestionar transferències i pagaments manuals des de la pantalla, delegant a UC-112/016/021/023/088; un receptor fiscal per pagament, cap duplicació d'intents.
- **D130-09 / Grup pagat:** quan se cerca un grup **ja pagat**, ha de mostrar-se **bloquejat per a edició** amb accions no permeses deshabilitades; **el backend també ha de denegar les mutacions**. Es pot consultar el grup, historial, pagaments, factures i enllaços existents segons permisos. Per fer correccions postpagament, circuit econòmic separat, sense reobrir silenciosament el grup. **Límit pendent:** si una fracció confirmada ja bloqueja tot el grup; fins a decisió, grup amb pagament parcial o estat de cobrament incert ha de fallar tancat per a mutacions de composició/preus.
- **D130-10 / Exclusivitat:** una única adscripció **activa** per matrícula; conservar la història dels grups sense duplicar deute o facturació.

## Recomanació pendent de resposta — pregunta 8 / D130-11

Per coherència comercial, **proposar** que els canvis de membres i els nous preus visquin en un sol esborrany, es previsualitzin conjuntament i es confirmin com una nova versió comercial coherent. La responsable encara **no ha aprovat** aquesta elecció; pregunta 8 = «No sé què és millor». No implementar la transacció definitiva assumint l'aprovació. No inventar transacció distribuïda amb UC-107, WEB o SIF.

## Motiu, alternatives i relació amb decisions prèvies

S'escull flexibilitat administrativa sense trencar immutabilitat de cobrament: grup mixt d'empresa, pactes excepcionals personals i pantalla única de consulta/orquestració. Es descarten grup mínim 3 traslladat de WEB, tarifa universal entre cursos, mateixa matrícula en dos grups comercials actius, persistir automàticament el preview, permetre editar grup pagat i confondre preu amb saldo fiscal.

**COMPLEMENTA** `DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01`: manté opcions B de preview automàtic i A de conservar pactes. **SUPERADA PARCIALMENT PER aquesta decisió:** les notes antigues que deixaven pendents rols Secretaria/Gestió, mínim, preu pactat per alumne, trams independents, exclusivitat, preparació de pagament i bloqueig del grup pagat. **No supera** els controls de les UC fiscals ni aprova el tractament postcobrament.

**Traça:** PR #1301 (documentació), issue #1299, PR #1310 (preview pur encara en branca), PR #1287 (UC118) i #976/#1099 (PAY/SIF) independents. **No autoritza** merge, FTP, migració/DDL, flags, pagament real, AEAT ni desplegament.

## Actualització de vigència: DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03

**SUPERADA PER** la nova decisió la qualificació «D130-11 pendent» de l'apartat històric anterior. La responsable ha aprovat explícitament confirmar **membres i preus junts**. Conservar l'apartat anterior com a antecedent; la política vigent es troba a [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md). Es mantenen pendents el pagament parcial i fiscalitat postcobrament.

## Vigència posterior — DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04

**SUPERADA PER** [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md) la qualificació del **bloqueig per primer pagament parcial com a pendent**. La responsable l'ha aprovat expressament. Conservar text anterior com a antecedent; bloqueig d'edició del grup des del primer cobrament confirmat, sense impedir nous cobraments de fraccions per vies UC econòmiques. Correccions postcobrament, PENDENT VALIDACIÓ FISCAL.
