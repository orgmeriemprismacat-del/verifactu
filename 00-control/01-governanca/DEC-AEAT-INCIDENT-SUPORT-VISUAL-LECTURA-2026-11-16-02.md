# DEC-AEAT-INCIDENT-SUPORT-VISUAL-LECTURA-2026-11-16-02 · Avís AEAT a Suport i consulta SIF

**Data:** 16/11/2026  
**Estat:** ACORDADA EXPRESSAMENT per la responsable: «PODRIA SER PER COMENÇAR AMB EL RECUADRE BLAU ... PODRIA SER TAMBÉ UN TEMPLEATE ... PODRIA INDICAR LA DESCRIPCIO DE LA INCIDENCIA ... NOMÉS REBO JO CORREU A SUPORT.INFORMATIC@PRISMA.CAT I QUE EN PABLO HI PUGUI ACCEDIR EN LES INCIDENCIES DEL SIF I NO FACI FALTA QUE TINGUI UN CORREU».

## Regla aprovada

1. **Un sol destinatari SMTP lògic:** suport.informatic@prisma.cat, tant per AEAT_INCIDENT_ALERT com per AEAT_INCIDENT_RESOLVED. No crear més correus a Secretaria. A DEV, es conserva la redirecció SMTP a la bústia privada WEB_DEV_SMTP_TEST_RECIPIENT, sense duplicar ni exposar-ne el valor. No canviar les credencials de web_dev.params.
2. **Plantilla única i reutilitzable:** bloc blau amb la identitat PrisMa i el títol/estat inicial; després, informació de la factura i de la incidència en format llegible, advertiment operatiu i signatura corporativa original (OriginalPaymentMailTemplate) per HTML i text pla. La mateixa presentació serveix a l'avís inicial i a la resolució.
3. **Descripció segura:** mostrar el codi de rebuig AEAT i una explicació humana revisada. Inicialment, 1239 es descriu com a problema de verificació censal de la identificació del destinatari; altres errors tenen una explicació de categoria i instrucció d'obrir el SIF. **No** incloure en el correu AEAT_ERROR_MESSAGE literal: pot contenir NIF, dades de persones, XML o altra informació fiscal. El detall complet continua al SIF autoritzat.
4. **Consulta personal de Pablo:** accés de només lectura a /sif/incidencies/ des de la sessió autenticada d'INTRA, sense necessitat de correu. Utilitzar el nom d'usuari **exacte** que el sistema signa a actor_id (SifAuthenticatedActor::fromUser()), a la llista privada SIF_INCIDENT_READ_ACTORS de PAY; mai deduir-lo del nom de pila. Aquest permís només permet summary/list/view/sync_page. No autoritza obrir, assignar, tancar, reobrir ni executar ordres fiscals. Els rols SIF_INCIDENT_READ_ROLES i SIF_INCIDENT_MANAGE_ROLES continuen independents.
5. **Cap reobertura ni duplicació silenciosa:** mantenir les notificacions històriques SENT de Secretaria per auditoria. Les files PENDING antigues del seu rol no s'envien amb el worker nou, i s'han de conciliar administrativament (no tocar amb UPDATE manual sense autorització específica). Les noves notificacions es creen només per Suport, i cada esdeveniment/acció continua idempotent. No canviar factura, cua fiscal, evidència AEAT, numeració, hash, cobrament ni document.
6. **Accés real condicionat a desplegament i permisos:** a INTRA cal que Pablo tingui sessió i entrada a VERI*FACTU autoritzades; a PAY cal configurar el seu actor_id exacte en el runtime privat. No activar un permís per totes les persones amb rol compartit si l'abast aprovat és un usuari.

## Decisions relacionades

**SUPERADA PARCIALMENT:** el requisit de dos avisos per SUPORT i SECRETARIA del disseny de la PR #1802 i de la descripció complementària de DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01. Continua vigent la política SMTP DEV/WEB redirigida, les evidències fiscals, els hash, els gates PRE/PROD i el circuit de resolució independent de l'acceptació AEAT.

**No es canvia** el permís global de qualsevol rol INTRA ni el model de gestió de les incidències.

## Traçabilitat i acceptació

- Font: sif/src/Service/AeatIncidentMailNotifier.php, sif/src/Service/AeatIncidentMailTemplate.php, sif/src/Service/IncidentLifecycleService.php, els dos consumidors d'incidències SIF i sif/config/sif.php.
- Diagnòstic de desplegament: sif/config/pay-domain-deployment.json; procediment: sif/docs/aeat-incident-email-alerts.md.
- Proves preparades: php sif/tests/run-aeat-incident-email-no-db.php i php sif/tests/run-aeat-incident-viewer-access-no-db.php. Necessiten executar-se en PHP autoritzat; el connector GitHub no acredita proves MySQL, SMTP ni navegació.
- **DOCUMENTAT / IMPLEMENTAT:** en branca candidata, pendent fusió.
- **PROVAT / VERIFICAT:** pendent PHP CLI real, MySQL8, verificació segura d'un missatge d'alerta i un de resolució, i lectura real del panell amb sessió de Pablo.
- **DESPLEGAT:** no. Requereix FTP PAY i configuració de SIF_INCIDENT_READ_ACTORS només després de comprovar el nom d'usuari exacte.
