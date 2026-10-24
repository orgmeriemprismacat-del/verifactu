# UC-087/29 · Captura acadèmica del tipus documental i país emissor

**Data:** 24/10/2026. **Origen:** decisió explícita d'evitar qualsevol verificació física rutinària de documents per Secretaria. **Abast:** matrícula CURS/USOC/PACK i lectura de PAY/CURS. **Base revisada:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`. **Estat:** codi candidat en PR #1307, sense merge ni migració aplicada.

## Recorregut implementat en la branca

1. Formularis `web/InscripcioCurs.php`, `web/InscripcioCursAfiliat.php`, `web/InscripcioPack.php`: cinc opcions específiques, país emissor ISO de dues lletres, ES per DNI/NIE i editable en documents estrangers. Cap sol·licitud de fotografia ni autenticació física.
2. Els JS corresponents `mostrarInscripcions.min.js`, `mostrarInscripcionsAfiliats.min.js`, `mostrarInscripcioPack.min.js` preserven `dni` i envien `tipus_document` i `pais_emissor_document`; el token UC107 CURS/USOC els inclou en el fingerprint i el hash PACK els inclou expressament.
3. `web/inc/Uc087StudentDocument.php` valida tipologia, longitud, dígit de control DNI/NIE, país emissor i caràcters. Per passaports/altres comprova format **sense pretendre autenticar la persona**. Manté el país emissor separat del domicili i de les dades fiscals del receptor.
4. Els tres handlers fan la validació abans de reserva/INSERT i persisteixen tipus i país juntament amb `DNI` **dins la transacció d'inscripció**, no en una segona escriptura eventual. PACK revalida la identitat del mateix `requestId` amb el nou hash.
5. `web/pagina_confirmar_facturacio_automatic.php` consulta el tipus i el país de l'alumne dins de l'abast autoritzat i torna a validar-los quan són presents; per als històrics, ambdós NULL són admesos. La confirmació fiscal del receptor és independent i manté el nonce, lligams i bloqueig `IDOtro` vigents.
6. `web/inc/Uc107EnrollmentMutex.php` permet 30 caràcters de document com la columna prevista, sense canviar els límits de curs/mes ni collation ASCII. `web/tests/uc107_enrollment_mutex_offline_test.php` i `web/tests/uc087_student_document_no_db.php` inclouen noves negatives i positives, **encara no executades nativament**.

## DDL, compatibilitat i dependències

- `web/database/migrations/2026_10_24_uc087_student_document_type.sql`: ALTER de `inscripcions.DNI` a VARCHAR(30), dues columnes noves nullable i lectura postflight. **NO EXECUTAT** a cap entorn. Històrics no recodificats, índex `dni` conservat.
- **ORDRE OBLIGATORI:** còpia i inspecció esquema per entorn → migració WEB prèvia → comprovació de columnes → desplegament WEB/PAY del mateix entorn → validació de CURS/USOC/PACK/PAY amb DB, navegadors i les proves ajornades #1150. No confondre candidat amb funcionament a prod.
- **PENDENT FUNCIONAL:** `UC107` encara utilitza el número documental (sense tipus ni país) per deduplicar i bloquejar; dos documents coincidents de països diferents poden topar en la mateixa clau acadèmica. Aquest risc no queda resolt pel simple canvi de longitud ni per guardar dues columnes. Cal revisió coordinada amb l'owner UC-107 abans de GO global per documents transfronterers; no obrir un segon writer competidor.
- PACK i GRUP tenen altres lectures/confirmacions propietàries sota #1006/#856; les seves rutes de retorn/pagament no queden certificades per aquesta modificació de matrícula. TALLER/REGAL/TASTET són circuits diferenciats i no s'han declarat complets.
- Requisits de verificació de justificants de descompte o titulació s'apliquen només a les seves UC específiques. No hi ha control d'autenticitat general.
- La frontera fiscal SIF només admet `IDOtro` quan hi hagi autorització i gate explícit; no activar-lo per superar una prova acadèmica.

## Evidència i estat

**Preparat / revisat estàticament:** les tres pantalles, els tres payloads JS i els tres INSERT amb els camps nous; coincidència entre el nombre de placeholders i les cadenes de tipus de `bind_param`; JS parsejable en V8, controls de seguretat existents preservats. La revisió prèvia sobre el tall de branca `f287852ace469a07211ca72732127c96a4767a01` va donar **36/36 comprovacions estàtiques PASS** abans de l'ajust posterior del mutex/maxlength; no s'han executat noves proves PHP/MySQL/HTTP i cal revalidar el SHA final.

**NO EXECUTAT / AJORNAT:** PHP CLI, Node CLI, SQL, navegador DEV, MySQL8, duplicats concurrents, facturació, Redsys, AEAT, PDF i desplegament. No hi ha GO funcional o fiscal. No s'ha fet FTP, importació de dades, DDL, merge ni canvi de flags.

**Decisió canònica:** [DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01](../../../00-control/01-governanca/DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01.md). **Índex:** [UC-087](README.md).
## Evidència estàtica addicional sobre SHA 24/10/2026

**31/31 controls PASS (V8 inspecció de fonts; no PHP, SQL ni HTTP).** Revisió transversal dels blobs exactes de GitHub a la branca `6f9c89052fdfe7c0a61617c6c8d468db610975df`, incloent sintaxi dels tres JS, paritat placeholders/bind de tres INSERT, identificació explícita, límits de matrícula/PAY i compatibilitat amb històrics. [Evidència versionada](../../05-proves-i-evidencies/UC-087/2026-10-24-student-document-enrollment-static.json). Aquest recompte substitueix com a tall més recent el **36/36 PASS** parcial documentat més amunt, que era d'un SHA anterior. Cap prova nativa s'ha reactivat.

**Bloquejos de release diferenciats:** (a) aplicar i validar migració WEB; (b) no declarar resoltes les col·lisions UC107 de mateix número/document amb tipus/país diferent; (c) validar amb proves natives/end-to-end; (d) no habilitar `IDOtro` sense política fiscal. No hi ha GO ni desplegament.
