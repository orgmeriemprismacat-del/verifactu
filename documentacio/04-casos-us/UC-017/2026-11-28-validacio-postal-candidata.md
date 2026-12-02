# UC-017/018 — preparació de validació postal i domicili (#2063)

28/11/2026. La responsable confirma que els límits físics corresponen al DDL versionat i demana preparar validació i indicar modificacions a BD. Confirmació declarada per la responsable, no consulta MySQL pròpia.

## DDL candidat

`web/database/migrations/2026_11_28_uc017_uc018_postal_address.sql`: regal.CPC i inscripcions.Codi_Postal a 50; regal.POBLEC i inscripcions.Poblacio a 150, utf8mb4; PAIS_DOMICILI CHAR(2) ASCII nullable a les dues taules. No assignar ES retroactivament: NULL és desconegut. Formularis nous proposats amb ES seleccionat inicialment, editable. Catàleg espanyol poblacions/poblacions_validar sense ampliació, CP com a text. Per a països sense CP, guardar cadena buida quan el camp és NOT NULL (regal), no inventar 00000.

Executar **per separat** a web_dev, web_pre i gestio (PROD només quan es publiqui la funcionalitat), comprovant primer DATABASE(), tipus i índexs amb el preflight #2064; còpia de seguretat i finestra de manteniment. No repetir ADD COLUMN. ALTER TABLE implica commit i pot reconstruir taules; si falla un ALTER, inspeccionar metadata abans de continuar. No desfer amb reducció de longitud si ja hi ha dades noves. Postflight read-only versionat.

## Contracte candidat

PostalAddressValidation.php i prisma-postal-address.js: catàleg ISO de 249 codis basat en el catàleg acadèmic (no fiscal); ES, PT, FR, DE, IT, BE, CH, AD, US, CA i GB tenen validació de forma; altres països tenen format genèric ASCII alfanumèric amb espai/guió i límit 50. AE/HK/MO tenen CP opcional en aquesta primera proposta; no és inventari exhaustiu internacional. Població Unicode fins a 150 punts de codi, no buida, amb almenys una lletra; rebutjar controls i markup; acceptar números. CA/GB normalitzen espai abans dels últims tres caràcters. No geocodifica ni acredita existència. Decisions de detall (llista països sense CP, límits 50/150, política Unicode) candidates a ratificació, no noves decisions fiscals.

## Wiring pendent abans de merge / activació

- Formularis RegalCurs, BescanviaRegal i InscripcioCurs: selector país de domicili independent del país emissor document/fiscal, opcions ISO; error accessible, actualització required CP, no truncament de Unicode; carregar JS abans dels handlers; preservar selector a #2012 quan es canvia curs.
- JS mostrarRegal, mostrarBescanvia, mostrarInscripcions: validar i transportar país+CP+població; impedir cerca per no-ES, invalidar respostes AJAX antigues quan canvia país o CP. No reutilitzar país emissor com a domicili.
- PHP writers: validar dades crues abans de Text (Text rebutja CP buit i pot alterar text); guardar valor validat sense conversions de tipus ni truncament; INSERT atòmic de país; contrastar totes les rutes CURS inclosa UC020b, replays i formulari de recuperació; no reescriure país històric en reintent; errors HTTP controlats abans d'IDPAG/SMTP/SIF.
- Connexions i guards: comprovar capacitat/charset efectius abans d'escriure; corregir binds 'ds' a 'ss' i evitar catàleg no-ES; buscarPoblacio només CP ES estricte, escapar HTML. Revisar charset dels catàlegs: evitar alta si la població no és representable.
- PAY: contrastar els miralls privats i regenerar els SHA256 del manifest amb el builder canònic; no copiar main sencer. Confirmació fiscal CURS actual té CP 2..20 i ciutat 2..100; UC128 manté política fiscal no-ES pendent. No ampliar ni inferir destinatari fiscal. Revisar consumidors SIF/INTRANET i editar dades fiscals separadament; cap canvi a factures immutables.
- Pendent ampliar validació de països sense CP més enllà de la primera llista, revisar noms de població excepcionalment no coberts, compatibilitat de tots els writers antics, proves d'entorn i QA.

## Estat

DOCUMENTAT: DDL candidat, contracte i fixtures. IMPLEMENTAT: validadors purs, sense wiring de runtime. PROVAT: casos compartits PHP/JS preparats, no executats per indicació d'ajornar QA/Actions. VERIFICAT: lectura de fonts, no MySQL efectiu propi. DESPLEGAT: NO. NO-GO de merge/desplegament; no aplicar DDL a SIF fiscal ni activar flags.

Proves futures: `php web/tests/run-postal-address-validation.php` i `node web/tests/run-postal-address-validation.cjs`. No equival a proves de formulari, DB ni replays.


## Actualització d'implementació · 28/11/2026

**SUPERADA la fotografia anterior de «validadors purs, sense wiring»** en l'abast següent: UI dels tres formularis, selector ISO, validació client/servidor, country+CP+població persistits als escriptors, guards de capacitat, UC020b, replays legacy limitats, conservació domicili REGALA/BESCANVIA, catàleg ES, miralls PAY i manifest. El draft de REGALA és només en memòria i conserva els quatre camps d'adreça. Es mantenen les diferències prèvies entre WEB/PAY d'InscripcioCurs i del writer UC020b: no s'han promocionat altres canvis funcionals no relacionats. Main reconciliat amb a1b5a75c (8 commits, canvis de plantilles correu i confirmació preservats). Inclòs preflight inicial #2064 i postflight.
 
**Limitacions:** no s'han executat PHP/Node/Actions/MySQL/HTTP per l'ajornament de QA; comprovació de fonts i aritats INSERT, no prova d'entorn. El catàleg internacional no és exhaustiu; la política fiscal UC128 i els seus límits independents no es modifiquen. El lector fiscal continua amb la seva confirmació editable; no inferir domicili fiscal. Cal aplicar DDL abans de publicar runtime; guards bloquegen nous INSERT incompatibles. No s'aplica DDL ni es modifica factura emesa. Decisió: [DEC-WEB-DOMICILI-POSTAL-2026-11-28-01](../../../00-control/01-governanca/DEC-WEB-DOMICILI-POSTAL-2026-11-28-01.md). 
