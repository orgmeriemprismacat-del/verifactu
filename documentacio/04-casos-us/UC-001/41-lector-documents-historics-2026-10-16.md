# UC-001 · Consulta i descàrrega de PDFs històrics custodiats

**Continuació:** [42 · Retirada dels mètodes fiscals antics](42-retirada-metodes-fiscals-legacy-2026-10-16.md). SUPERADA PER 42 només la manca de revisió dels quatre mètodes UC-001 del monòlit i la seva dependència IntranetProva; la resta de límits d'aquest dossier es conserva.

**Continuació de la reauditoria [40](40-reauditoria-main-2026-10-16.md)** per l'encàrrec de completar la implementació. Base `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, PR pròpia #999, pare de la continuació `1eb3127487538ffc23bbd544626045bdbbc435f6`. Main i #939 reconsultats: sense canvi de SHA respecte del dossier 40. **IMPLEMENTACIÓ EN BRANCA / PROVES LOCALS PARCIALS / NO ACTIVAT NI DESPLEGAT.**

## Pendent real resolt en codi

El SIF ja té `HistoricalInvoiceDocumentCustodyService` i el lector autenticat `InvoiceDocumentAccessService`. La custòdia històrica valida HISTORICAL/NO_VERIFACTU, conserva els bytes d'origen privats i registra `factura_documents`; la descàrrega central verifica path/hash i autorització. **No faltava tot el subsistema de custòdia.** Faltava un accés usable des de la consulta UC-001 fins a un document històric existent.

S'implementa aquest pont amb clients signats existents. El 410 de `descarregaFactura.php` es conserva íntegre a la candidata #939; no és la nova ruta. No es regenera una factura històrica, no s'inventa cap document a partir d'una factura relacionada i no s'executen imports o migracions.

**SUPERADA PER aquesta continuació**, només pel que fa a desenvolupament, la manca del pont de descàrrega descrita al dossier 40. La manca de bytes custodiats en una factura concreta continua sent una incidència de dades/custòdia, no una ordre de generar un PDF. No s'ha verificat cap factura real ni l'estat de totes les dades migrades.

## Rutes i comportament

| Fitxer/ruta | Responsabilitat |
|---|---|
| `Uc001InvoicePageView.php` | Afegeix «Documents històrics» a la consulta, preservant IDs, cercadors i contingut existent. Fitxer no inclòs als deltes #879/#936/#876/#939 ni localitzat en una altra PR oberta pel nom. |
| `GET /factures-historiques.php` | Pàgina de cerca pel número complet; sessió i lectura FULL revalidades. Assets propis, CSP self, no dades de factura a l'HTML inicial. |
| `POST /ajax/alumnes/sifDocumentsHistorics.php` | JSON `action=find`, `number`; o `action=download`, `number`, `document_id`. Rebutja camps desconeguts, actor aportat pel client, peticions >4 KiB i altres mètodes. |
| `Uc001HistoricalDocumentRuntime.php` | Reutilitza gates DEV/TEST, pins de sessió, orígens/XHR, context d'identitat, resolver FULL i clients existents. No afegeix una política de rols alternativa. |
| `Uc001HistoricalDocumentReader.php` | Resol número → UUID històric → metadades de documents; revalida íntegrament en descarregar i comprova identitat/tipus/mida de la resposta binària. |
| `js/uc001-historical-documents.js` i CSS propi | Formulari, resultat sense PDF explícit, descàrrega per Blob, errors recuperables i text escapable sense innerHTML; elimina controls obsolets i evita clics de descàrrega duplicats. |

El número visible és el criteri funcional; el navegador no tria un UUID de factura ni aporta estat fiscal, path, hash, credencials o actor. El document ID ofert prové de metadades SIF revalidades. Si hi ha diversos documents, s'ofereixen separadament, sense escollir silenciosament el més recent.

```mermaid
flowchart TD
    A["Cerca per número complet"] --> B["Sessió, FULL, origen i pins"]
    B --> C["Cerca i vista SIF signades"]
    C --> D{"Històrica única i coherent?"}
    D -->|No| E["Error o revisió"]
    D -->|Sí| F["PDFs existents disponibles"]
    F --> G["Clic: nova autorització i resolució"]
    G --> H["Lector privat SIF: permisos i hash"]
    H --> I["Validar UUID, ID, PDF i longitud"]
    I --> J["Lliurar els bytes conservats"]
```

## Contracte, errors i recuperació

- Cerca exacta per `num_visible`, limit 2, `ok=true`, HTTP 200, `count` enter coherent i `has_more` booleà explícit. Zero resultats → 404; més d'un o parcialitat → 409. Una fallada SIF no es transforma en una cerca buida satisfactòria.
- Tant el resum com la vista han de confirmar el mateix UUID i número, `is_historical=true`, `ESTAT_FACTURA=HISTORICAL`, `ESTAT_AEAT=NO_VERIFACTU` i `SOURCE_CHANNEL=MIGRACIO`. No es canvia la qualificació fiscal d'una factura ordinària.
- Documents del mateix UUID, identificadors positius inequívocs i tipus PDF amb un estat que el lector central ja admet: CREATED, READY o ARCHIVED. Duplicats/incoherències de metadades fallen tancats. La presència de metadades no certifica bytes: sense PDF disponible la pàgina ho indica i no encola cap treball.
- En descarregar es repeteixen cerca i vista: un ID arbitrari o retirat no arriba al client documental. El SIF revalida l'accés i el hash privat; el pont comprova les capçaleres `X-SIF-Document-Id`, `X-SIF-Invoice-UUID`, `X-SIF-Document-Type`, MIME PDF, `%PDF-`, mida no buida ≤20 MiB i `Content-Length` coincident. **El pont no afirma recalcular un hash que el protocol no li retorna.**
- 401/403, 404, conflicte 409, entrada 422 i indisponibilitat 502/503 són errors explícits. Els missatges públics no inclouen SQL, stack traces o respostes privades del servei. Un reintent és una altra lectura signada; no invoca emissió, pagament, generació, custòdia o reimportació.
- El JS ignora cerques/descàrregues obsoletes després d'un canvi del número, impedeix doble clic concurrent i allibera l'object URL. No afirma que el fitxer hagi estat guardat al disc: anuncia que s'ha iniciat la descàrrega.

No hi ha escriptures de negoci ni fiscals en el pont. Els serveis interns existents poden registrar nonce de seguretat i auditoria de consulta/descàrrega; «només lectura» no vol dir absència absoluta d'aquests registres.

## Procedència, dependències i altres fronts

Aplicació de la frontera central i de les decisions ja consultades al dossier 40: `DEC-GOV-2026-10-11-01` i separació WEB/GESTIO/SIF. No aprova una regla fiscal nova, pins, flags, producció o activació. El nou pont és codi propi; només la línia de navegació de View modifica una font existent. No es toca `original/`, `codi-drive/`, el generador llegat, cap writer ni el client que porta #936.

**Propietàries preservades:** #879/#939 (política genèrica), #936/#939 (límit cURL/IPv6), #876/#939 (store/proxy), #939 (pantalla, modals, JS staged i tombstone). La #939 segueix a `ce7bb8e2028b85f27db951ac861b01e0de29b347`, 247 commits behind del tall revisat; no s'ha reconciliat ni modificat aquella branca. Aquest lot també passa en una combinació local de les fonts de #939 amb les seves dependències actuals, que **no** equival a merge.

S'han llegit i revalidat estàticament les nou dependències petites abans marcades pendent de determinar: View, ConnexioIntranet/Web/Gestio, missatgesError, mostrarMain i els tres wrappers de cerca. Les connexions són especialitzacions del lector separat; mostrarMain només renderitza la ruta autoritzada; els wrappers deleguen al lector compartit. **SUPERADA PER aquesta lectura** la seva classificació pendent del dossier 40: queden **adaptades/integrades a main**, excepte la nova línia de View que és en branca. El monòlit `Intranet.php` continua amb lectura semàntica completa pendent; no s'ha certificat en bloc. Això és cobertura d'auditoria pendent, no prova que falti implementar tota la intranet per a P1.

## Proves executades i límits

[Resultats, SHA de les 24 fonts, regles de comparació i logs](../../05-proves-i-evidencies/uc001-historic-reader-20261016/results.json).

| Execució | Resultat |
|---|---|
| `php sif/tests/run-uc001-reviewed-tests.php --unit` amb mbstring nativa carregada per CLI | **66 PASS / 0 FAIL**, exit 0. Mateix runner corregit de #999. SUPERAT el bloqueig local de dues proves del dossier 40. |
| `php intranet/tests/test-uc001-historical-document-reader.php` | **60 PASS / 0 FAIL**: selecció, ambigüitat, metadades, foreign ID/UUID, estats, bytes, longitud, errors centrals i revalidació després de retirada del document. Callbacks SIF simulats; no BD. |
| `node intranet/tests/uc001_historical_documents_dom_test.cjs` | **17 PASS / 0 FAIL** sobre JS real: carreres, resultats antics, doble clic, error/retry, dades invàlides i respostes no PDF. DOM/transport simulats; no layout de navegador. |
| `python3 intranet/tests/test-uc001-historical-documents-http.py` | **26 PASS / 0 FAIL**: PHP HTTP real, gate/pins, resolver FULL i clients reals; SIF i sessió simulats. 23 peticions internes amb HMAC i nonce nous validats pel servidor de prova. Cap endpoint d'escriptura permès. |
| `bash intranet/tests/run-uc001-historical-documents.sh` sobre el lot propi i sobre overlay #939/main | **PASS**, exit 0 en tots dos; 6 lints PHP, 3 sintaxis Node, unit/DOM/HTTP. Les mateixes proves repetides no se sumen com a cobertura única. |
| `bash intranet/tests/run-uc001-boundary.sh` sobre main + lot propi | **PASS**, 349 comprovacions + 9 casos CLI. |
| Runner conjunt existent de #939 amb les noves fonts | **PASS**, exit 0; regressió de l'overlay, no tota la branca reconciliada. |
| Bash syntax / workflow YAML i permisos mínims | **PASS**. |
| `python3 .../test-uc001-historical-documents-http.py --browser` | **NO EXECUTAT el navegador**: Playwright disponible però executable Chromium absent; la descàrrega ha retornat un arxiu no vàlid. Els casos HTTP previs sí executats; no s'atribueix cap PASS al test de navegador. |

PHP 8.3.6 i Node 24.19.0 locals. mbstring prové de l'extensió nativa del paquet PHP 8.3.6, extreta només a scratch i carregada amb `php -d extension=...`; no s'ha canviat PHP del hosting ni implementat un polyfill. No s'ha executat MySQL ni cap migració.

La fixture HTTP copia les fonts reals a un directori temporal, usa una identitat simulada i un SIF simulat que comprova la signatura. Els pins i flags `1` existeixen **només en els processos de prova locals**; no són aprovacions ni activacions del repositori o d'un entorn real. Els processos i temporals es tanquen en acabar.

Workflow nou `uc001-historical-documents.yml` i runner versionats per reproduir les proves. El navegador és optatiu (`--browser`) i requereix Playwright/Chromium disponibles; el workflow no afirma executar-lo. CI remota no es dóna per verda sense passos executats.

## Estat d'implementació i portes que continuen pendents

**Implementat en aquesta PR:** pont de lectura i descàrrega històrica, pàgina navegable, UI, revalidació, tractament d'errors, proves i CI del nou recorregut. **No falta implementar un renderer històric:** està expressament exclòs perquè canviaria els documents conservats.

**Dependències de codi ja desenvolupades però encara no main:** #879/#936/#876/#939. Cal reconciliació per la seva propietària, revisió i autorització d'integració; aquesta continuació no les duplica ni les fusiona.

**Dades/configuració/entorn:** correspondència real de cada factura migrada, existència de PDFs custodiats, sessió refrescada i rols reals, configuració i permisos de les BD, HMAC/URLs/pins aprovats, custòdia i hash reals, navegador, MySQL/concurrència, recorreguts fiscals/comercials i acceptació E2E. Les dades no disponibles no es fabriquen. #696/crash PDF i els ajornaments de REGAL/UC-014a es mantenen.

**UC-001 OBERTA:** el pendent de pont queda resolt en codi de branca; la consolidació integrada i l'acceptació d'entorn continuen obertes. Cap merge, desplegament, FTP, migració de BD ni activació de flags reals.
