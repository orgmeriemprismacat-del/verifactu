# UC-020b — Tall fail-closed de PDO execute(false) durant la projecció WEB (17/10/2026)

**PR propietària:** #973 DRAFT, no fusionada ni desplegada. **Codi de base revisat:** main@8b7efc6d33391703e711e8cefd4119d20bb31c16. El canvi només afecta la branca UC-020b; no és una correcció alternativa del payment fence UC-116/#996 ni executa una projecció real.

## Defecte específic

La classe sif/src/Service/SensitiveDiscountWebProjectionWriter.php, blob anterior **31e53f1ca2e6068a54b761a8b03d733518432932**, verificava la preparació de la sentència i el rowCount després de la CAS sobre WEB.inscripcions i de l'INSERT del rebut immutable, però no verificava sempre que PDOStatement::execute retornés **true**. Igualment el lector de metadata InnoDB i els dos helpers de consulta no comprovaven explícitament el retorn d'execute. Amb PDO configurat per no llençar excepcions, un error retornat com a false podia avançar a la lectura del resultat/rowCount, que no és una confirmació suficient de persistència.

## Correcció executable publicada

**Servei HEAD:** sif/src/Service/SensitiveDiscountWebProjectionWriter.php blob **1d6676d8f899f9764a3f2a0a2e3e0b86d09c527c**. Ara exigeix execute(...) === true en cinc fronteres (dos DML, metadata i dos helpers SELECT) i llença SifException::unavailable davant de false, deixant intactes els guards de permís per cas, REVIEW/DONE, cotització, fence global de cobrament, locks i rebut WEB. El catch original executa rollback de les transaccions obertes; un commit WEB ambigu continua exigint reconciliació de rebut i mai es transforma en èxit.

**Runner propietari adaptat:** sif/tests/run-uc020b-web-projection-writer-fakepdo.php blob **ecbf805208771b5d40950475734fc0e7e48d3a8a**. Afegeix vuit assercions sobre:
- SELECT de metadata que retorna false: cap escriptura WEB.
- SELECT de l'operació SIF que retorna false: cap escriptura WEB.
- CAS WEB execute(false) amb rowCount sintètic obsolet igual a 1: error i rollback.
- INSERT del rebut execute(false) amb rowCount sintètic obsolet igual a 1: error i rollback de la CAS anterior.

El runner ja estava registrat a sif/tests/run-uc020b-offline-suite.php i no s'ha creat una segona suite competidora.

## Proves i evidència

- **Revisió estàtica executada sobre blobs GitHub exactes:** 9 comprovacions PASS / 0 FAIL (cinc controls executables agrupats, presència dels quatre escenaris negatius i registre del runner).
- **Proves noves de FakePDO del writer: NO EXECUTAT** en aquest tall perquè no hi ha checkout local de totes les dependències del servei. No s'atribueixen com a PASS; tampoc es declara lint executable de tot el writer.
- **Reexecució independent de les quatre bateries WEB que sí són disponibles:** 33 + 17 + 34 + 10 = **94 PASS / 0 FAIL** i **8/8 php -l PASS**, PHP 8.4.24 amb blobs idèntics als publicats. Els 44 casos nous del dossier 34 i els 50 del dossier 32 són suites diferents, no se sumen amb el 9/9 estàtic.
- **No executat:** suite UC-020b de 33 runners sobre checkout complet, MySQL, esquema físic de DEV, HTTP/HMAC, UC-116, SMTP, Redsys, PDF, AEAT, PRE/PROD, E2E i deploy.

## Límits funcionals i dependències

El servei de projecció encara requereix una confirmació de preu autoritativa, permisos d'expedient i el payment fence de #996; cap persona ha autoritzat un cobrament ni l'activació dels tipus sensibles 5–8. #958/#972 conserven la custòdia UC-116; #963 l'alternativa Alumne PrisMa; #978/#1052 les promocions. La classificació fiscal, els textos neutres de factura, la política de retenció i els rols continuen pendents de decisió/validació.

**Estat: implementació acotada en branca, regressions versionades, NO-GO funcional.** Cap merge, FTP, migració ni flags executats.


## Extensió al lector de rebut de finalització (mateix front propietari)

El verificador sif/src/Service/SensitiveDiscountWebReceiptVerifier.php també feia un execute() sense comprovar-ne el retorn al helper rows() usat en el preflight d'engine i les lectures amb locks. **Corregit a la mateixa #973**: blob anterior a0e32de251dadc811f06f26e274d3853d478e0bc, nou blob **8826f30abe1c464237a3cddbcb050054af50a00a**. Davant de execute(false) retorna excepció 503, sense tractar una consulta fallida com una fila absent o una prova de rebut durador.

El runner propietari sif/tests/run-uc020b-web-receipt-verifier-fakepdo.php, nou blob **3ca1b382bb640f9effdce09ddf221008906e204f**, afegeix **6 assercions preparades** per a SELECT de metadata, matrícula o rebut que tornen false i comproven no-mutació/rollback de la lectura. **NO EXECUTADES** en un checkout complet; continuen sotmeses a la mateixa campanya offline posterior. Revalidació estàtica sobre blobs de la branca: **11/11 comprovacions PASS** entre writer i verificador; això NO és una execució dels tests PHP de FakePDO.

Aquesta ampliació no modifica SQL fiscal, decisions funcionals, preus, la custòdia UC116 ni el payment fence #996; manté NO-GO de la UC.
