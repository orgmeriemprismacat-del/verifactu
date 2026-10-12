# UC-001 · Cercadors i històric separat · 12/10/2026

**PARCIAL, NO TANCADA, NO-GO DE DESPLEGAMENT.** Continuació individual del [formulari i precisió](30-continuacio-formulari-i-precisio-2026-10-12.md). Base inicial `332de31c7`; durant aquesta execució apareix el commit `4a828e2d1e28ec04bc673250d9898a08c31466f9` («audit uc-001»), també present a la branca remota. Codex no ha executat commit, push, PR ni fusió. El manifest33 separa aquest commit observat del delta encara local; no inferir-ne desplegament ni integració a main.

## Fonts, decisions i reconciliació

Consultats AGENTS, registre de decisions, protocol, fraccionament, README general/documentació/intranet, ENVIRONMENTS i plantilla PR. Es manté DEC-UC001-PUBLICACIO-MANUAL-2026-10-12-01. La separació de propietat ja acordada a [main816, proposta WEB/GESTIO/SIF](https://github.com/orgmeriemprismacat-del/verifactu/blob/816b9dd45cbe780cd28d9aedefe47c323dac40ab/documentacio/05-bases-de-dades/PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md) i al [README GESTIO](https://github.com/orgmeriemprismacat-del/verifactu/blob/816b9dd45cbe780cd28d9aedefe47c323dac40ab/gestio/database/schema-candidates/README.md) obliga a separar `web_dev.inscripcions` de `gestio_dev.factures`. Els SQL són candidats; no certifiquen un entorn importat. Aquesta represa aplica el contracte de lectura sense crear una regla fiscal ni migrar dades.

Main contrastat primer `816b9dd45`, després `f5b67fe799cccda0b6c6b3b03fa9d9cf698b4feb`: el segon delta integra treball UC-011/REGAL/PACK/TALLER. No modifica els fitxers intranet d'aquest lot ni InvoiceService, InvoicePayloadValidator, InternalInvoiceScopeResolver o InvoiceReadRepository en el rang 816→f5. **Main no s'ha fusionat en aquest checkout.** Conservar en reconciliar el client administratiu #747, outbox #776 i deltes històrics UC-011; no substituir classes amb fonts antigues. #645, #501 i #696 continuen obertes/draft a la consulta d'aquesta execució; no es declara integrada família/paginació, elegibilitat fiscal ni qualificació PDF.

## Quatre perspectives

| Perspectiva | Evidència i límit |
| --- | --- |
| ORIGINAL | `original/intranet/Intranet.php`: mètodes de cercador, taula i llista; font immutable. Les consultes comparteixen WEB i objecte Intranet; no és evidència del servidor actual. |
| ACTUAL PRODUCCIÓ | **PENDENT de prova del circuit real, entorn i versió.** S'ha localitzat el fitxer `gestio.sql`, aportat al xat «Preparar migració de dades»: empremta i capçalera a `export-metadata.json`. La capçalera declara exportació 12-10-2026 21:58:31, amb zona no acreditada. El fitxer és una pista d'històric; falta confirmar procedència física i no prova una emissió/reutilització UC-001, permisos, release, PDF o AEAT. No es publiquen registres ni el dump. |
| DESENVOLUPAT | Tres adapters POST i lector selectiu amb dues connexions; FULL obligatori per DNI/CIF/noms. 128 comprovacions HTTP/MySQL locals PASS; 185 assertions de quatre regressions i 10 lints PASS. Flags/pins només sintètics. |
| FINAL acordat | Preservar originals, promocionar per fitxer, separar WEB/GESTIO/SIF, consultar amb permisos vigents i no emetre fiscalment a GESTIO. Resten detall/PDF, shell/login, SIF i proves d'entorn. No s'aproven nous pins, activació ni canvi de criteri fiscal. |

La fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md` descriu l'emissió/reutilització, no certifica aquests cercadors ni les BD noves. Es conserva sense alterar-la i s'incorpora només el contrast aquí. Aquest sublot facilita consulta; no és l'emissor ni tanca tots els productors d'UC-001. Els dossiers20–31 conserven la seva fotografia històrica.

## Matriu per pàgina, apartat i acció del sublot

| Acció / fitxers | Contracte, dependències i correcció | Cobertura / pendent |
| --- | --- | --- |
| A03 cercador, `ajax/alumnes/consultaUsuarisFacturaRelacionada.php` | POST form, origen AJAX, sessió/rols refrescats, flags/pins DEV/TEST; contracte `#DNI|CIF` o absència. Filtra per DNI, correu, relació i número; tots els filtres poblats s'intersecten. LIKE literal per `%`, `_`, `=`; número exacte; branca participant prioritària i fallback d'empresa preservats. | Injection, camps array/buits/llargs/control, coincidència única/múltiple, empresa sense inscripció, cap resultat i límit provats. |
| A05 selecció/ordre, `mostrarTaulaUsuaris2.php` | Nom/cognoms de la primera inscripció estable a WEB; raó d'empresa històrica a GESTIO. Només candidats amb factura, deduplicació, ordre `dni/nom/cog`, asc `0/1`, HTML escapat. Es mantenen `th-*`, `.sorting` i `.seleccionar`. | Ordre asc/desc, escaping, deduplicació i peticions invàlides provats. Paritat visual/navegador pendent. |
| A05 llista, `mostrarTotesFacturesUsuari_Factures.php` | Grup històric de participant/pagador, empresa amb relació nul·la, ordre any/sèrie/seqüència, títol escapat i longitud limitada. No hi ha controls d'anul·lació legacy. | Dades i ordre provats; la pantalla marca detall/PDF pendents. **A06/A07/A08 no implementades per aquest sublot**, cap acció activa que cridi els adapters absents. |
| `Uc001LegacyInvoiceLookup.php` | SELECT preparats; `mysqli_stmt::get_result` real, no `num_rows()` com a mètode. Resolver FULL/MINIMAL del SIF reutilitzat, sense defaults locals de rol. | MINIMAL/rol revocat/configuració buida o ambigua negats abans de retornar PII. MySQL8/mysqlnd requerits; entorn real pendent. |
| `ConnexioGestio.php` i `Uc001LegacyLookupEndpoint.php` | Connexió històrica estricta, cos real i Content-Length limitats a128KiB; errors genèrics/no-store/nosniff. Cap unió SQL entre hosts; lectura de relacions WEB i documents GESTIO per separat. | Nom PROD i connexió absent rebutjats, sense fallback a WEB. Sense instantània transaccional comuna entre BDs; consistència entre lectures i càrrega real pendents. |
| Gate de pàgina i tres tests actualitzats | 42 fitxers directes per lectura, 44 amb UC005; inventari ampliat amb els nous lectors. | **5/42 absents**: Intranet.php, general.js, detall, preview i descàrrega legacy. Estat NO_GO_INCOMPLETE_PAGE; dependències transitives no qualificades. |

Dependències comunes: bootstrap/Usuari/Text, ConnexioIntranet/apartats, ConnexioWeb/inscripcions/params, `sif/src/Exception/SifException.php` i `sif/src/Service/InternalInvoiceScopeResolver.php`. No es copia el monòlit Intranet, general.js, Moodle ni generador Dompdf; sif no es modifica en aquest sublot. Els canals WEB/tutor/alumne no tenen cap delta justificat per aquests adapters administratius.

## Configuració i reproducció

`SIF_LEGACY_HISTORY_DB_DSN/USER/PASSWORD` són configuració externa del lector; DEV admet exactament `gestio_dev`, TEST només loopback i `sif_test_uc001_history_gestio`. No hi ha valor operatiu ni secret al repositori. Credencial de només lectura i configuració efectiva al hosting continuen pendents. PRE/PROD no admesos.

El runner `intranet/tests/test-uc001-read-channel-mysql-http.php` només admet les quatre BD sintètiques pròpies: SIF, WEB, INTRA i GESTIO. La fixture `intranet/tests/fixtures/uc001-history-factures.sql` conté **una sola estructura** extreta del candidat GESTIO de main816, sense dades; és necessària per reproduir el lot, no material d'import al hosting. Durant la prova WEB no conté `factures`, i GESTIO no conté `inscripcions`. El MySQL propi3332 s'ha aturat comprovant el datadir; cap BD/dump real s'ha importat.

## UML DESENVOLUPAT / FINAL

ACTUAL PRODUCCIÓ: **PENDENT**; no substituir aquest buit amb la seqüència local.

```mermaid
sequenceDiagram
    actor Operador
    participant Adapter as Adapter intranet
    participant Auth as Sessió / apartat / política SIF
    participant Web as WEB: inscripcions
    participant Hist as GESTIO: factures històriques
    Operador->>Adapter: POST cerca / candidats / llista
    Adapter->>Auth: Origen, flags, pins, sessió i FULL
    alt Autoritzat
        Adapter->>Web: SELECT preparat de relacions o noms
        Adapter->>Hist: SELECT preparat de documents o pagadors
        Adapter-->>Operador: Resultat limitat / HTML escapat
    else No autoritzat o incomplet
        Adapter-->>Operador: Error genèric, cap dada
    end
```

FINAL acordat: afegir qualificació de shell/login, lectura SIF granular i documents privats verificats, sense inferir pertinença individual d'una factura a partir del grup WEB. Preservar distinció document fiscal SIF versus històric; migració UC-011 coordinada amb el seu xat, sense duplicar-la aquí. Dibuix de producció només després d'evidència.

## Estats i evidències

| Estat | Resultat |
| --- | --- |
| DOCUMENTAT | Dossier32, manifest33, fonts/empremtes i matriu locals. |
| IMPLEMENTAT | Part observada al commit4a828; cos real/volum final i fixture/dossier encara locals segons manifest. |
| PROVAT | 128 comprovacions canal, 185 assertions de quatre regressions, 10 lints; PHP8.4.26/MySQL8.4.10 loopback, data/empremtes al manifest. |
| VERIFICAT | Només límits, integritat i comportament del sublot sintètic. No verificació de tota UC o mainf5. |
| DESPLEGAT | **NO ACREDITAT**. Cap operació de hosting o dades reals. |
| PENDENT | Cinc prerequisits/transitius; login/navegador; family/pagination #645; tots els callers i elegibilitat fiscal; PDF/QR/custòdia #696; Redsys/AEAT i evidència PROD. |

Les 66 unit i60 proves MySQL SIF del dossier31 no s'han repetit: el nucli no té delta en aquest increment; no sumar-les com a noves proves de main. La validació fiscal tècnica existent continua diferenciada de **PENDENT VALIDACIÓ FISCAL** jurídica.

Concurrència: reserva exclusiva presa abans del codi i peer UC001 completat/inactiu verificat. Al tancament apareix un xat de migració de dades i un xat cloud actiu amb abast no llegible, a més de la font ChatGPT no disponible. **No s'obre més abast de codi**; es registra el límit de concurrència i s'allibera només la reserva pròpia. La propera continuació ha de recuperar aquest context abans de modificar. No interpretar «No ho sé» com aprovació.
