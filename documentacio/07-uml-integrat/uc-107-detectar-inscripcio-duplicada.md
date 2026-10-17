# UC-107 · Cas d'ús i frontera ACTUAL / FINAL — evitar la matrícula duplicada

**Tall:** 18/10/2026 · \`main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27\`.  
**ACTUAL històric** = comportament i diagrames llegats **abans de la modernització UC-107**, documentats per contrast, no el runtime productiu certificat.  
**FINAL en codi** = classes i entrades **integrades a \`main\`**, amb migracions/entorns/acceptació pendents; no significa que el servidor del hosting ja executi aquest codi.

**Regla ratificada:** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md), \`DNI + CURS + ANY + MES\` amb \`INSC CURS IN ('0','1')\`. Criteri de clau/estats **NO pendent de decisió**. L'objectiu no és comparar correus, \`IDPAG\` compartits o ordres de TPV.

## 1. Cas d'ús ACTUAL històric

El llegat exposava \`web/ajax/inscripcioDuplicada.php\` com a consulta anònima per DNI/curs/edició; aquesta lectura no era un lock de servidor que serialitzés els POST reals. També existien els escriptors de matrícula i la idempotència de pagament per \`DS_ORDER\` d'altres UC, que **no** substituïa la verificació de duplicats acadèmics.

\`\`\`plantuml
@startuml
left to right direction
actor "Persona interessada" as Student
rectangle "WEB llegat (referència històrica)" {
  usecase "Consultar si hi ha\nmatrícula (AJAX)" as Query
  usecase "Enviar inscripció\nCURS/USOC/TALLER" as Legacy
  usecase "Verificació concurrent\ntransaccional" as Missing
}
Student --> Query
Student --> Legacy
Legacy ..> Missing : <<not implemented>>
@enduml
\`\`\`

**SUPERAT per \`main\`:** el precheck anònim retorna **410**; no es pot fer una consulta pública sobre l'existència de la matrícula d'un tercer. Aquest diagrama només explica el risc històric.

## 2. Casos d'ús FINAL en codi

\`\`\`plantuml
@startuml
left to right direction
actor "Sol·licitant WEB" as WebUser
actor "Alumne autenticat Moodle" as Portal
actor "Secretaria autoritzada" as Secretary
actor "Operador DEV/PRE" as Operator

rectangle "UC-107 · frontera WEB (codi de main)" {
  usecase "UC107-A\nNo crear matrícula\nduplicada activa" as NoDuplicate
  usecase "UC107-B\nRecuperar reintent privat\nindividual acreditat" as Replay
  usecase "UC107-C\nInscriure lot PACK/GRUP\namb rebuts per participant" as Batch
  usecase "UC107-D\nReemetre confirmació V2\namb identitat verificada" as Reissue
  usecase "UC107-E\nRevisar rebut incert\nsense doble alta" as Review
  usecase "Comprovar clau acadèmica\nsota GET_LOCK" as Mutex
  usecase "Validar original\nREQUEST_HASH/payload/canal" as Claim
  usecase "Preflight WEB InnoDB,\nautocommit i journals" as Prereq
}
WebUser --> NoDuplicate
WebUser --> Replay
WebUser --> Batch
Portal --> Reissue
Secretary --> Reissue
Operator --> Review
NoDuplicate ..> Mutex : <<include>>
NoDuplicate ..> Prereq : <<include>>
Replay ..> Claim : <<include>>
Batch ..> Mutex : <<include>>
Batch ..> Prereq : <<include>>
Reissue ..> Claim : <<not same as browser replay>>
@enduml
\`\`\`

**Precisió:** l'últim vincle del dibuix és una **distinció** de dues formes de capacitat, no una dependència executable: la reemissió per portal/Secretaria usa HMAC + rol/binding + auditoria, i no presenta l'antic \`requestToken\` del navegador. La comprovació de titularitat no es pot substituir per una possessió de DNI, correu o username.

## 3. Mapa d'actors a superfícies concretes

| ID de la vista | Actor / superfície | Endpoint o servei canònic en main | Efecte i límit |
| --- | --- | --- | --- |
| UC107-A1 | WEB CURS | \`web/ajax/enviarInscripcio.php\` | Lock i rebut individual; preus/admissió d'altres UC |
| UC107-A2 | WEB USOC | \`web/ajax/enviarInscripcioAfiliat.php\` | Mateixa clau acadèmica, journal/rebut individual |
| UC107-A3 | WEB TALLER | \`web/ajax/enviarInscripcioTaller.php\` | Rebut individual, V2 amb scope TALLER |
| UC107-B1 | WEB PACK | \`web/ajax/enviarInscripcioPack.php\` | Locks ordenats per edició; journal de producte PACK |
| UC107-B2 | WEB GRUP | \`web/DescompteGrup.php\` | Locks ordenats per persona; \`IDPAG\` compartit legítim |
| UC107-C1 | Portal Moodle | \`intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php\` | Sessió + sesskey + binding \`VERIFIED\`; HMAC a WEB |
| UC107-C2 | Secretaria | \`intranet/confirmacio-matricula.php\` | CSRF, rol, verificació humana i HMAC independent |
| UC107-C3 | Emissor WEB privat | \`web/ajax/uc107ConfirmationRecoveryInternal.php\` | POST HTTPS HMAC, validació sota lock, auditoria, V2 |
| UC107-D1 | Operador DEV/PRE | \`web/scripts/reconcile-uc107-receipt.php\` | Diagnòstic / abort autoritzat; no retry cec |

L'entrada GET \`web/ajax/inscripcioDuplicada.php\` és una **retirada 410**, no un participant actiu de l'orquestració.

## 4. Responsabilitats excloses, no connexions falses

- **UC106/UC014:** checkout, intenció \`DS_ORDER\`, cobrament Redsys i saldo. Un replay acadèmic no ordena un nou pagament.
- **UC001/UC003/UC116/SIF:** numeració de factura, ledger econòmic, custòdia, enviament AEAT i documentació. No s'executen per la mera detecció de duplicat.
- **UC006/variants de canvi de curs, UC017/018 REGAL/AMICS:** propietaris i gates independents. El codi d'altres canals no queda cobert automàticament pel guard WEB.
- **Operació i hosting:** migracions \`idpag_sequence\`, \`uc107_enrollment_receipt\`, \`course_enrollment_attempt_journal\`, \`uc107_confirmation_reissue_audit\` i binding UC106 **preparades, no executades**; habilitació i validació finals pendents.

## 5. Contradiccions històriques explícitament superades

| Document antic | Lectura que ja no és vigent | Estat contrastat |
| --- | --- | --- |
| [UML pendent](../../documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md) | \`EnrollmentDuplicateDetectionService\` per crear; manca tota la verificació funcional | No existeix aquesta classe inventada; el circuit usa \`Uc107EnrollmentWriteScope\`, mutex, recepta i cinc writers |
| [Fitxa pendent](../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md) | Clau duplicada i estats per decidir | Regla \`DNI/CURS/ANY/MES + 0/1\` ratificada |
| Notes de PR #990 i #1054 anteriors al merge | Implementació «només en branca» | Nucli i cinc enduriments \`#1088/#1095/#1100/#1103/#1107\` integrats a main |

## 6. Enllaços del paquet complet

[Fitxa funcional vigent](../06-fitxes-funcionals/uc-107.md) · [classes A/F](uc-107-classes-actual-final.md) · [seqüències A/F](uc-107-sequencies-actual-final.md) · [activitats per superfície](uc-107-activitats-pagines-actual-final.md) · [estats, dades i components](uc-107-estats-dades-components.md) · [auditoria i traçabilitat](../04-casos-us/UC-107/27-auditoria-documental-uml-main-2026-10-18.md).

**Límit d'evidència:** diagrames revisats contra el codi \`main\`, **NO** prova sobre el hosting, MySQL, navegador, SMTP o pagaments. \`UC107-FIN-01..17\` continuen ajornades.
