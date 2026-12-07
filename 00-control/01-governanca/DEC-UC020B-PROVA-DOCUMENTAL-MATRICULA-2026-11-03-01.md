# DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01

**Data:** 03/11/2026.
**Estat:** ACORDADA per a **implementació en codi**, per l'encàrrec explícit «fem-ho tot». No és autorització de grants reals, DDL, flags, desplegament o cobrament.
**Àmbit:** UC020b (WEB matrícula), UC116 (custòdia privada), SIF PAY-DEV i Secretaria.

## Aclariment funcional

Els «justificants» són **documents acreditatius del descompte**, no rebuts de pagament.
Carnet Jove (tipus 2) es valida amb SOAP; no es demana cap fitxer.
Només els tipus documentals 5 (discapacitat), 6 (família nombrosa),
7 (família monoparental) i 8 (violència de gènere) poden requerir una
acreditació que verifica manualment Secretaria segons les normes originals.
No es canvia la documentació exigida per cada tipus.

## Problema d'origen

En una matrícula WEB de tipus 5–8, el writer canònic reserva IDPAG i el
stager SIF crea `commercial_operation` amb `SOURCE_TYPE='INSCRIPCIO'`,
`SOURCE_ID=ID_INSC`, estat `PENDING_VALIDATION` i preu comercial pendent.
La ruta d'evidència UC116 original podria crear una altra operació
`UC116_DOC`; això fragmenta la procedència de la revisió econòmica.

## Solució aprovada de desenvolupament

1. L'alumne selecciona document acreditatiu PDF/JPEG/PNG, **màxim 2 MiB**,
   al formulari, només quan el canal DEV estigui explícitament activat.
2. WEB confirma la matrícula amb IDPAG i el *staging* SIF. El POST de prova
   requereix el token de sol·licitud de 256 bits original i verifica el
   seu hash contra el rebut WEB persistent i la matrícula pendent. El
   document només viu temporalment al PHP receptor.
3. El servei WEB→PAY està autenticat per HMAC, amb actor/rol explícits
   i sense credencials al navegador. SIF comprova **també** el rebut i
   la tarifa original contra WEB read-only i la instantània SIF signada.
4. El registre canònic `SensitiveDiscountCaseRegistrationService`
   crea o recupera **un** `discount_validation.PENDING` a l'operació
   comercial existent `INSCRIPCIO`. No s'insereix `UC116_DOC`,
   cap factura o intent de cobrament.
5. El canal web rep exclusivament un *grant* curt i revocable
   `SUBMIT_EVIDENCE` d'aquell expedient, creat per la passarel·la
   d'alta original **només** amb rol, prova i flags DEV aprovats. No
   s'atorguen `READ_EVIDENCE`, `DECIDE_DISCOUNT` ni permisos de Secretaria.
   Els permisos de Secretaria continuen sent específics d'expedient
   i administrats/revocats per la responsable.
6. UC116 és l'única custòdia, fora de `DocumentRoot`, amb comprovació
   MIME/hash/bytes i confirmació `STORAGE_STATUS=READY`. La pantalla
   diu «document rebut per revisar» **només** després d'aquesta
   confirmació; sinó conserva l'estat pendent sense afirmar que s'ha lliurat.
7. Reintents utilitzen el token original i claus idempotents, sense
   duplicar matrícula, operació, expedient ni document. Un grant caducat
   o revocat no es renova automàticament.

**Política complementària, no una autorització implícita:** l'admissió
d'evidències està desactivada per defecte per tots dos entorns:
`WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED=0` i
`SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED=0`. Requereix
`SIF_UC020B_INTAKE_DEV_ENABLED=1`, rols i regles de producte
configurats, HMAC i custòdia privats. Cap rol secretarial s'afegeix
silenciosament a una configuració.

## Administració revocable sense SSH

La limitació operativa de l'entorn (FTP, sense SSH) no ha de comportar
permisos permanents o grants massius. Una interfície owner-only de
DEV a Intranet permet localitzar per ID_INSC el cas ja creat i emetre
sol·licituds explícites de concessió/revocació de `READ_EVIDENCE` o
`DECIDE_DISCOUNT`, amb caducitat individual i control de CSRF.
Cap administrador ni rol per defecte. La identitat es comprova amb
sessió i rols actuals d'Intranet i amb l'actor `SIF_UC116_GRANT_ADMIN_ACTOR`.
PAY aplica una segona comprovació després del HMAC.

Les peticions administratives usen un HMAC **separat**
(`SIF_UC020B_GRANT_ADMIN_KEY_ID/SECRET`) del HMAC general
`SIF_INTERNAL_API_*`, per impedir que la credencial de WEB pugui
impersonar l'administrador. Flags `SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED`
i `SIF_UC116_GRANT_ADMIN_ENABLED` desactivats per defecte.
Cap concessió operativa s'executa en el desenvolupament.

## Decisions preservades

- DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03:
  IDPAG canònic, revisió manual, AP/ordinària si es denega,
  **sense una nova acceptació** i sense baixes/cobraments automàtics.
- Retenció obligatòria: eliminació tres mesos després de la resolució
  manual, dia homòleg o últim dia del mes.
- Cap document o causa privada a les línies de factura, URLs públiques,
  correus generals ni registre de navegació.
- Les inscripcions UC116 anteriors continuen amb la seva pròpia
  ruta; no es migren ni es reinterpreten silenciosament.

## Verificació i límits

**DOCUMENTAT:** sí, en aquesta branca.
**IMPLEMENTAT:** codi candidat, sense activació.
**PROVAT:** contractes estàtics i comprovació de sintaxi JS;
execució de proves PHP/MySQL8, HTTP i navegació real pendent.
**VERIFICAT EN ENTORN:** no.
**DESPLEGAT:** no.
**Criteri GO:** revisar la matriu de grants, les dades WEB/SIF,
la custòdia, els reintents, la visibilitat a Secretaria, els
workers de notificació/purga i les barreres de cobrament. Cap
permís real ni flag és creat per aquesta decisió.
