> **HISTÒRIC SUPERAT · 17/10/2026:** aquest dossier descriu el requisit de verificació manual per matrícula introduït durant la reimplementació. **SUPERADA PER [DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02](../../../00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md)**, acordada expressament per la responsable: les matrícules s'identifiquen automàticament amb el **username Moodle autenticat i `inscripcions.USUARI`**, sense cap comprovació ni alta de vinculacions per Secretaria. La taula `VERIFIED` i la seva migració no s'han d'aplicar. [Implementació i proves del criteri vigent](34-identificacio-automatica-original-2026-10-17.md). La resta del document es conserva únicament com a traça de la proposta abandonada, no com a política funcional actual.

# UC-106/17 · Contracte d'identitat Moodle–WEB: vinculació acreditada per matrícula

**Tall de codi analitzat:** `main@89859625f94629c56d83649cf7c62358a962f22d` (17/10/2026, després de #1039 i #1034). **Estat després de la integració autoritzada:** IMPLEMENTAT EN CODI A MAIN mitjançant PR #1048, merge `1d8538ad50af6da47e3db4f64a36acf041528d50`. DDL PREPARAT **NO APLICAT**; dades de campus/WEB i contracte físic **NO VERIFICATS**. Aquesta nota SUPERADA PARCIALMENT la fotografia anterior «EN BRANCA» sense esborrar-ne SHA o evidències.

## Conclusió que es pot demostrar amb codi — i què no

- `web/ajax/enviarInscripcio.php` guarda `inscripcions.USUARI` a partir dels **dígits de `DNI`** (passa per `preg_replace('~[^0-9]+~', '', $documentacioBD)` i `implode`); els dos DDL WEB versionats defineixen `USUARI INT` (esquema de referència, no confirmació física instal·lada).
- El campus `CampusPaymentSession` obté `$USER->username`, `$USER->id` i `$CFG->wwwroot` de **Moodle en sessió autenticada**. El lector antic seleccionava `USUARI=?` amb el valor del username; fins i tot amb postfiltre textual estricte **no prova vinculació a la mateixa persona**.
- Els digits extrets de documents diferents poden coincidir (prefixos alfabètics, zeros inicials o documents heterogenis), i un compte Moodle alfanumèric legítim pot no tenir cap coincidència amb el `INT` acadèmic. No es pot demostrar la relació de comptes reals només llegint fitxers ni des d'un `JOIN` presumit entre servidors.

**Regla de seguretat implementada en aquesta proposta:** la via autogestionada només accepta una **vinculació individual prèviament VERIFICADA** de la matrícula WEB (`ENROLLMENT_ID`, `IDPAG_SNAPSHOT`, `WEB_OWNER_SNAPSHOT`) amb l'ID estable d'un compte Moodle i el seu origen HTTPS exacte (`MOODLE_USER_ID`, `MOODLE_ORIGIN`). **L'ID Moodle només és una clau d'una vinculació acreditada**, mai s'identifica amb `WEB.USUARI`. No s'usa DNI, email, `username`, conversió a enter o heurística per construir la vinculació. Canviar el username sense canviar el compte Moodle no transfereix matrícules.

## Persistència i governança de la prova

**DDL preparat, NO executat:** `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` crea `uc106_campus_enrollment_binding` InnoDB: `ENROLLMENT_ID` únic; instantània original d'IDPAG/USUARI; origen Moodle i ID estable; `STATUS` `PENDING/VERIFIED/REVOKED`, hash SHA256 d'una referència interna de verificació, actor verificador, timestamps i revocació. `VERIFIED` requereix prova/actor/data; cap backfill automàtic, `INSERT ... SELECT` ni càlcul de propietat des del document. La referència de prova ha de ser un identificador opac de longitud/entropia suficient, no una hash de DNI o correu.

**Verificació humana obligatòria a la fase d'onboarding:** personal autoritzat contrasta el compte Moodle real i l'expedient/ID/IDPAG a WEB segons el procediment acadèmic aprovat i en conserva evidència d'auditoria privada. Sense acreditació individual, fila absent/revocada, instantània canviada, o discrepància d'ID, l'autoservei és denegat. Quan hi ha col·lisió d'USUARI o dubte documental, cap autoenllaç: derivació a Secretaria. No es construeix cap relació en massa.

**Proposta operativa pendent de validació de procediment:** abans d'escriure cap vinculació, aprovar qui revisa la documentació i com es gestionen les revocacions/reassignacions amb traça immutable. Aquest lot només proporciona l'esquema i el lector, sense capacitat de crear vinculacions des d'un navegador, ni nou rol de Secretaria. No s'ha acreditat cap vinculació real.

## Recorregut nou (només SELECT)

`CampusPaymentSession::principal()` revalida sessió Moodle viva/host/origen i retorna `origin`, `user_id` (ID **del compte**, no del document) i `username`. `Uc106VerifiedCampusAccess` consulta la taula de vinculacions verificades, compara en SQL amb expressions **BINÀRIES** origen i l'instantània textual del `USUARI` desat, i després compara una altra vegada en PHP origen/ID/owner/IDPAG exactes. El `CAST(... AS CHAR)` del SQL és només una representació textual del camp INT **ja desat** per comprovar la instantània, no una transformació ni atribució de comptes.

- `courses()`: només mostra matrícules amb vinculació explícita. No retorna les dades de la vinculació al navegador. Encara indica IDPAG compartit i no ofereix acció de pagament fins a reconciliar-lo.
- `link()`: revalida prova, estat, origen, ID Moodle, instantànies, IDPAG únic entre **tots** els estats, imports i TIPUS, abans d'emetre `CourseCheckoutToken` de l'ID original. Un token signat no és un cobrament ni una factura.
- `assertBoundEnrollment()`: guarda addicionalment el punt d'entrada del comprovant UC-107 V2 en portal, que continua amb la seva pròpia regla de confirmació. **La UC-107 encara té un emissor WEB que rep username** en el seu protocol independent: per a comptes que divergeixen de l'USUARI històric, el client mostra ajuda de Secretaria fins que el front UC-107 reconciliï el protocol; no s'inventa un token V2 nou aquí.
- Secretaria `intranet/enllac-pagament-curs.php`: manté la via original reautenticada per permís de consulta i les comprovacions de matrícula/saldo, independent de la vinculació Moodle; sense accés anònim ni canvi de rols.

**Si falta la taula, l'usuari està revocat, no hi ha vinculació o falta prova: fail-closed.** La taula absent ha de produir error genèric de servei, no un fallback a comparar DNI/username o un enllaç PAY alternatiu.

## Comprovació futura, sense dades personals exposades

`web/database/diagnostics/UC106_VERIFIED_BINDING_PREFLIGHT_READ_ONLY.sql`: quatre SELECT inicials de metadata WEB, dos SELECT agregats després de crear la taula. No imprimeix DNI, mail, nom, ni ID d'alumne. La base Moodle podria estar en un servidor diferent: **no fer JOIN inter-BD entre sistemes**. Contrastar les correspondències reals únicament en procediment autoritzat, amb proves de comptes diferents que comparteixen dígits de document, username alfanumèric, zeros inicials, compte suspès, remapatge/revocació i IDPAG compartit.

## Test de contracte i dependències

- Nou test `intranet-alumne/tests/course_payment_verified_binding_test.php` amb mysqli en memòria: titular verificat, dos expedients del mateix compte acreditats individualment, username diferent del valor WEB, nom repetit en altre compte, caducitat/alteració d'ID, revocació, binding pendent, instantània canviada, IDPAG compartit i taula no instal·lada.
- `course_payment_runtime_test.php` incorpora vinculacions sintètiques i ara valida canvi de username del **mateix** ID Moodle sense accés d'un altre ID.
- `web/tests/uc106_verified_binding_contract_test.cjs` comprova que les dues rutes reals de portal i el preflight del comprovant UC-107 utilitzen el lector verificat.
- Aquest increment no canvia `web/ajax/enviarInscripcio.php`, ni `original/` o `codi-drive/`, la facturació, SIF, Redsys, UC-115 ni les decisions aprovades sobre matrícula persistent.

**NO EXECUTAT:** cap SQL, connexió a WEB/Moodle real, grants, sessió/HTTP, SMTP, TPV/SIF/AEAT, continguts històrics al hosting ni prova E2E. DDL, provisió de vinculacions i proves d'entorn són gates posteriors expressos. No és correcte dir que les identitats reals ja estan reconciliades.

## Límits de revocació dels enllaços ja emesos

El registre `REVOKED` talla **immediatament la consulta del portal i l'emissió d'enllaços nous**, però no revoca per si sol un `CourseCheckoutToken` bearer HMAC de 30 minuts **ja emès**: el consumidor PAY de main #1037 revalida matrícula, saldo, estat i unicitat, però no l'origen/ID Moodle al seu token `v1`. El token continua subjecte al TTL màxim i als guards econòmics. Una revocació instantània de tots els bearers vigents requereix un altre contracte de revocació de tokens amb PAY; **NO IMPLEMENTADA** en aquesta UC, no es presenta com a garantia. No augmentar el TTL ni exposar el token en URL de consulta o logs.

## Estat de les proves de desenvolupament en aquesta branca

- **PASS executat, contracte JS sobre blobs GitHub reals:** **39/39** assertions amb motor V8 i dobles `fs/path/assert`. El test `web/tests/uc106_verified_binding_contract_test.cjs` queda versionat per Node; no és una execució de `node` natiu.
- **PASS executat, model SQL sintètic SQLite local:** **16/16** escenaris de vinculació, revocació, dues matrícules d'un mateix Moodle ID, compte aliè, comprovant absent/incorrecte, IDPAG reutilitzada i absència de registre; `web/tests/uc106_verified_binding_sqlite_model_test.py` queda versionat, però no s'ha contrastat byte a byte la seva execució nativa en aquest tall.
- **PREPARATS / NO EXECUTATS en el checkout complet:** `php -n intranet-alumne/tests/course_payment_verified_binding_test.php`, `php intranet-alumne/tests/course_payment_runtime_test.php`, `php -l` de tots els fitxers PHP, Node CLI i workflow `.github/workflows/uc106-verified-campus-binding-no-db.yml`.
- **AJORNATS:** host/MySQL 8 real, grants i transaccions, verificació humana i dades de comptes, sessions HTTP Moodle, confirmació UC-107, Redsys, SIF/AEAT, E2E i desplegament.

No s'ha executat `CREATE TABLE`, cap inserció/assignació d'un compte, import, flag, FTP, SMTP ni activació.
