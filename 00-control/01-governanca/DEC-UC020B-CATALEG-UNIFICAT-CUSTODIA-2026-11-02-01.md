# DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01

**Data:** 02/11/2026
**Estat:** ACORDADA per instrucció de la responsable: completar la integració documental i eliminar la configuració duplicada innecessària («fes», després de revisar la UC020b).
**Abast:** únicament WEB/SIF de desenvolupament; sense activació, grants, FTP, DDL ni canvi fiscal.

## Problema i decisió tècnica

Els descomptes documentals 5–8 ja tenen la seva font comercial a
`web_dev.preu` i `web_dev.descomptes`: tipus, ID_PREU, vigència,
CURS/HORES/TOTS, MES/edició i PREU final. Una segona llista obligatòria
de cursos a WEB i a la fase de *staging* del SIF duplicava aquestes
regles i obligava a introduir valors que no provenien de la BD original.

**Decidit:** un cop el flag explícit d'alta provisional DEV permet
entrar al circuit, les quatre categories 5–8 són sol·licitables amb abast
`TOTS` per defecte, PERÒ només quan la matrícula i la tarifa vigent
única del curs coincideixen en la BD autoritativa. Es manté una política
privada opcional per restringir cursos a WEB i/o SIF. No s'aprova cap
dret automàtic, percentatge, plaça, pagament o factura.

La identitat de transport WEB→SIF és fixa i de privilegi acotat:
`web-uc020b`, rol `WEB_PENDING_OPERATOR`. SIF continua exigint
HMAC `SIF_INTERNAL_API_KEY_ID/SECRET`, una allowlist explícita del
rol, les classificacions no fiscals i els flags independents WEB/SIF.
No s'infereix ni s'atorga cap grant de Secretaria per tenir el rol
tècnic de *staging*.

## Custòdia i informació veraç a l'alumne

S'ha comprovat que el flux `enviarInscripcio.php` → writer
`UC020bPendingEnrollmentWriter` → `UC020bWebStageClient` inscriu
i, opcionalment, registra una operació comercial pendent, però
**no rep ni desa el justificant** i retorna
`sif_case_created=false`. La selecció anterior del fitxer no
produïa una càrrega; no pot interpretar-se com un document entregat.

Mentre no existeixi un servei d'ingrés vinculat a un expedient autoritzat,
WEB-DEV no demana seleccionar un fitxer que descartaria. La resposta
incorpora `evidenceStored=false` i `reviewCaseCreated=false`, i
la pàgina informa explícitament que cal contactar amb Secretaria per saber quin canal segur utilitzar.
Es preserva la via UC116 normal per als circuits separats on ja sigui
aplicable. Cap document es desa al directori públic, ni es reobre el
handler llegat `enviarImatgeCarnetInscripcio.php`.

## Fronteres no modificades

1. La regla anterior `DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03`
   continua vigent: IDPAG canònic, validació manual, denegació AP/ordinària
   sense reacceptació, avís i retenció de tres mesos des de la decisió.
2. La creació d'expedient `discount_validation` requereix el control
   `SensitiveDiscountCaseIntakeAuthority` i el grant explícit per
   operació/persona. No se substitueix per un rol genèric de WEB.
3. La pujada privada `DiscountEvidenceSubmissionService`, revisió
   de Secretaria, grants revocables, projecció de preu, fences de
   pagament i supressió continuen els serveis canònics; **no es
   declara que la connexió WEB inicial de documents estigui acabada**.
4. No s'activa `WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED`,
   `WEB_UC020B_SIF_STAGE_DEV_ENABLED` ni
   `SIF_UC020B_WEB_STAGE_DEV_ENABLED`.

## Alternatives descartades en aquest tall

- Copiar l'upload llegat a una carpeta WEB pública: exposaria dades personals.
- Crear un expedient o grants de Secretaria automàticament a partir del
  token del navegador: saltaria l'autorització per cas.
- Mostrar un missatge de «justificant lliurat» sense custòdia privada verificada.
- Fer obligatori un JSON de cursos que reprodueix la tarifa autoritativa.

## Estats i validació

**DOCUMENTAT:** sí. **IMPLEMENTAT:** a la branca de treball
`uc020b-integracio-dev-20261102`. **PROVAT:** unitàries pures de
catàlegs, controls estàtics de resposta/UI; cap MySQL, HTTP/HMAC, navegador
o repositori PHP complet provat en aquest canvi. **VERIFICAT EN HOSTING:**
no. **DESPLEGAT:** no. **GO** del circuit complet: **NO**, fins a
integrar la pujada privada amb un cas autoritzat, concessió/revocació de
grants, operació de Secretaria, recuperació i proves E2E.
