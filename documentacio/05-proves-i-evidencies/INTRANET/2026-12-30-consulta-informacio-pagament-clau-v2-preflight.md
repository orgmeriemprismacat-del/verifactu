# Consulta informació — auditoria de Pagament V2 i preflight 30/12/2026

## Base i abast

Base `1f4b385d509f12db5348885debc7c231aa8e4bda`; es preserven les integracions #2903, #2905 i #2942 i el propietari `IntranetStudentAdminWebWriter` del main. Només AL-002/009 i diagnòstic del mateix modal, amb la decisió [DEC-INTRA-PAYMENT-NOTE-AUDIT-KEY-2026-12-30-01](../../../00-control/01-governanca/DEC-INTRA-PAYMENT-NOTE-AUDIT-KEY-2026-12-30-01.md). No s'alteren la fitxa general, altres propietaris, escriptors econòmics, disseny V3, gates, DDL, secrets ni grants. No es desplega ni s'envia correu.

## Correcció comprovada al codi

- Prioritat de la clau específica i evidència V1 byte a byte; nova derivació V2 només quan no hi ha clau específica a DEV, amb arrel vàlida. Evidència V2 identificable sense migració; clau massa curta configurada denegada.
- El preflight encara intentava comprovar un escriptor legacy que el guard del mode transitori denega. Ara comprova el lector WEB read-only, columnes opcionals de la matrícula, dependències concretes del writer administratiu i EXPLAIN del CAS tancat d'Inscripció i Pagament. Els paràmetres representatius del preflight només arriben a EXPLAIN, no a DML ni a lectures de registres personals. L'editor real manté els seus valors del snapshot.
- Diagnòstic privat d'etapa, classe, fitxer/línia i classificació PHP/driver, sense missatges amb valors privats. El controlador compartit només modifica el text informatiu privat del diagnòstic de clau de Pagament.

## Proves locals

- Node: 83/83 PASS (regressions Consulta informació, journal owner i quatre suites de contractes/async/economia/rutes de Consulta alumne; no GitHub Actions).
- PHP 8.5 WASM: lint dels quatre PHP modificats PASS; `consulta-informacio-edit-no-db.php`, `consulta-informacio-audit-config-no-db.php`, `consulta-informacio-fields-no-db.php`, `consulta-informacio-payment-partial-no-db.php` PASS. Contractes V1/V2, cap fallback per clau explícita invàlida o altres entorns, validació de camps i imports no atribuïbles. Proves sense BD i sense substitució de la connexió productiva.

## DEV real: no confondre amb proves locals

L'[evidència física anterior post #2942](2026-12-30-consulta-informacio-qualificacio-i-diagnostic.md) acredita les quatre pestanyes i documenta els errors d'edició modal WRITER_SCOPE i de Pagament INFO_EDIT_WEB_PROBE (error PHP), amb clau específica ja configurada segons confirmació de Meriem. No acredita desament, ni el comportament del candidat actual. En aquesta sessió s'ha intentat accedir a DEV i s'ha rebut HTTP 403 `DEV_ACCESS_CSRF_REQUIRED` (sessió del formulari caducada o canviada; no s'ha comprovat la contrasenya). No s'ha obtingut sessió autenticada; no s'ha fet cap desament, cap prova d'enviament ni cap nova comparació visual en navegador real. No canviar el CSRF ni ampliar ACL per resoldre el bloqueig.

### Dependència compartida i verificació física pendent

El propietari del desplegament WEB/Consulta alumne ha de mantenir `IntranetStudentAdminWebWriter.php` i `TransitionalDedicatedWebWriter.php` a la mateixa revisió de main (mètode `studentAdminDevSettings`); no s'ha confirmat que aquesta dependència falti al servidor. Publicar els PHP modificats (`IntranetPaymentNoteAudit.php`, `app/ajax/alumnes/consulta.php`, `bin/consulta-informacio-dev-preflight.php`) pel circuit privat habitual, no per URL pública. Executar des del directori intranet `php bin/consulta-informacio-dev-preflight.php` en entorn DEV amb els gates existents. Registrar només etapes, errno i classificació redigida; correlacionar el log amb l'error real del modal, corregir la causa demostrada i repetir. Després, validar quatre pestanyes, obertura dels editors i CAS/desament/ACK amb matrícula de prova autoritzada, descompte, Moodle i seguiment real quan existeixi, amb la maqueta acordada. La qualificació física continua PARCIAL/NV; no donar per tancat l'apartat.
