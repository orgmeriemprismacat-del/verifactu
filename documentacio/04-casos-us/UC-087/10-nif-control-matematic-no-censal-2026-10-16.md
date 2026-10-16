# UC-087 · Comprovació matemàtica NIF separada de la verificació censal

**Data:** 16/10/2026 · **Estat:** IMPLEMENTAT EN #942 COM A DIAGNÒSTIC PUR, sense connexió al bloqueig de factures, **NO-GO fiscal internacional**. Aquesta addenda segueix [09](09-connexio-pdf-operador-2026-10-16.md); no aprova cap regla nova ni supera la decisió parcial **DEC-UC087-DADES-FACTURACIO-2026-10-16-01**.

## Motivació i regles conservades

El guard canònic `FiscalRecipientIdentificationBoundary` protegeix la representació AEAT, el tipus documental, els codis de país i el gate internacional, però la via `NIF` només accepta una forma alfanumèrica de 9 caràcters: **no acredita control matemàtic, correspondència amb el nom ni existència censal**. Un error de checksum i una persona que no consti a l'AEAT són condicions diferents. A més, els casos especials `K/L/M`, l'admissibilitat de cada NIF d'entitat i la política documental per jurisdicció no es poden declarar invàlids per analogia.

S'ha incorporat una comprovació tècnica **no executiva** a `sif/src/Service/SpanishNifControlDiagnostic.php`. **No s'invoca** a `InvoicePayloadValidator`, `FiscalSnapshotFactory`, `FiscalMapper`, `CourseBillingConfirmation`, API ni checkout; no hi ha flag nou ni decisió encoberta. Retorna únicament:
- `family`: DNI, NIE, ENTITY o UNCLASSIFIED.
- `control`: MATCH, MISMATCH o NOT_CHECKED.
- `census`: sempre **NOT_CHECKED**.

Implementa control matemàtic de DNI (mòdul 23), NIE X/Y/Z convertit a 0/1/2 i control genèric dígit/lletra per NIF d'entitats reconegudes. **No comprova** que el caràcter numèric/alfabètic sigui jurídicament admissible per cada classe ni presumeix autorització fiscal. Un NIF especial no conegut es classifica `NOT_CHECKED`, **mai** «invàlid». No retorna el valor documental en la sortida.

## Fonts normatives i tecnològiques contrastades

- Composició del NIF de persones físiques i NIE, AEAT: https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/guia-practica-cumplimentacion-modelo-censal-036/anexos/anexo-01-solicitud-nif-documentacion-aportar/informacion-sobre-numero-identificacion-fiscal/composicion-nif/personas-fisicas.html
- Composició d'entitats, Ordre EHA/451/2008: https://www.boe.es/buscar/act.php?id=BOE-A-2008-3580
- Per a comprovació censal real i correspondència amb el nom, servei AEAT de tercers amb accés identificat: https://sede.agenciatributaria.gob.es/Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/modelo-030/comprobacion-nif-terceros-efectos-censales.html
- Algoritmes de control dels tipus habituals, referència tècnica complementària no oficial: https://www.cif-direct.es/control

La documentació del servei censal **no** autoritza invocar-lo sense les credencials, protecció de dades i decisió d'operació corresponents. Ni checksum MATCH ni consulta a l'AEAT substitueixen el context fiscal d'una factura internacional.

## Implementació i prova exacta

- Classe `SpanishNifControlDiagnostic`: commit **88bbb6ed4ccc64895f163c7bc0e06e40d5300c65**, Git blob **7c58ccee07ae73fe7e8cf7ee73f387bc2ee47113**.
- Runner `sif/tests/run-uc087-nif-control-diagnostic-no-db.php`: commit **353657ed2138de94c13287c2c3e591fe85f85ee2**, blob **dfc859b3f90b541c55949e7b61a38bd48b84bc42**.
- CI de la PR #942 ampliada amb paths, lint i invocació del runner, commit **9a2b884e6405131b3f95d3f953b046b517e914a9**.
- **EXECUTAT LOCALMENT:** PHP 8.4.24, fitxers copiats byte a byte i SHA verificats contra GitHub: `php -l` de classe/runner **PASS**, `php sif/tests/run-uc087-nif-control-diagnostic-no-db.php` en un arbre local mínim amb autoload equivalent **28/28 PASS**. Sense stubs de la classe ni de l'algoritme; només autoload local mínim. Dades íntegrament sintètiques, no censals.
- **NO EXECUTAT:** el workflow remot al HEAD nou, checkout complet del repo, servei AEAT, validació amb nom real, MySQL, HTTP, PDF/QR i entorn. No convertir 28 PASS en emissió aprovada.

## Pendent per declarar resolta la UC-087

1. **Decisió i validació fiscal** del tractament de NIF de persones físiques, NIF especials, NIF d'entitats i identificadors d'altres jurisdiccions, inclosos IDOtro 02–06 i tipus 07.
2. Definir el contracte segur del servei censal AEAT (font, identificació, protecció de dades, resposta, error, reintents i caducitat), sense inferir que un control local correspon a una identitat registrada.
3. Una vegada acordat, connectar la política al guard d'emissió i als perfils/consentiments en les seves PR propietàries, reexecutant totes les suites. **No implementar aquest efecte fiscal sense aprovació**, ni habilitar el gate internacional.
4. Reconciliar #942/#945/#880/#928/#944/#852/#856 amb `main` quan hi hagi autorització i mantenir proves d'entorn ajornades.

**Cap merge, deploy, FTP, BD ni activació.** Aquesta peça supera parcialment la manca de codi per a diagnòstic matemàtic, no la manca de verificació fiscal efectiva ni la integració de les branques.
