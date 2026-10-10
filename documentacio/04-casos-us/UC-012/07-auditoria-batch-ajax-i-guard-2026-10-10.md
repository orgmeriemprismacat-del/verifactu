# UC-012 — Contracte de lots AJAX, confirmació i diagrames per acció (10/10/2026)

**Base de contrast:** `main@afd63d9a51d48b1f099e5441841a55f1fd6412f1`. **Tipus de comprovació:** lectura estàtica dels JS i endpoints del repositori, NO navegador ni producció. **Estat:** risc confirmat per estructura de callbacks, conseqüències d'enviament real **NO VERIFICADES**. Cap fitxer de `original/`, `codi-drive/`, `sif/`, `web/` ni PHP de negoci ha estat modificat en aquest lot.

## 1. Fonts i funcions examinades

| Acció | Font de contrast de main (còpia, no desplegament acreditat) | Línies | Endpoint legacy POST | Fase candidata #224 |
| --- | --- | --- | --- | --- |
| Primera reclamació | `codi-drive/intranet-actual/js/facturacio-primera-reclamacio-pagament.js` — blob `d8d7fa471cdb58af49113a32e19010ff9eac2feb` | `confirmaReclamacio()` 107–157; `$.ajax` 120–127; `done` 129–150 | `updDadesPrimeraReclamacio.php` | FIRST |
| Recordatori finalització | `codi-drive/intranet-actual/js/facturacio-recordatori-pagament-final.js` — blob `0f9c512411e22fe9758e414a5fdb7bf40742344d` | `confirmaRecordatori()` 93–158; `done` 116–151 | `updDadesRecordatoriPagament.php` | COURSE_END |
| Reclamació final econòmica | `codi-drive/intranet-actual/js/facturacio-reclamacio-final.js` — blob `89d10315038c9307ae819e0a8a138742d5cd761b` | `confirmaReclamacio()` 155–220; `done` 178–213 | `updLastClaimPay.php` | FINAL |
| Control morosos: entitat | `codi-drive/intranet-actual/js/facturacio-control-morosos.min.js` — blob `a2dd6adbeb13b52044635064ac8183b68664e8d3` | Minificat: `updClaimEntity()` | `updEntityClaimPayDefaulter.php` | DEFAULTER |
| Control morosos: alumne sense certificat | Mateix minificat | `updClaimAlumnNoCertificate()` | `updAlumnNoCertClaimPayDefaulter.php` | DEFAULTER |
| Control morosos: alumne amb certificat | Mateix minificat | `updClaimAlumnCertificate()` | `updAlumnCertClaimPayDefaulter.php` | DEFAULTER |

Les sis operacions no equivalen a sis pantalles: tres són apartats de `facturacio-control-morosos.php`. Els JS de `codi-drive/` són còpies per contrastar, no prova del que hi ha desplegat. Les pantalles i aquests sis writers no s'han traslladat a `intranet/` per aquest lot. `original/intranet/ajax/facturacio/updDadesPrimeraReclamacio.php` i la còpia main tenen el mateix blob `9ef43273851f188b7164a81d838ba2a205dde25b`; les línies 12–17 deserialitzen sessió, llegeixen `$_POST['idInsc']` i executen la mutació sense CSRF/permisos explícits en el fitxer (la protecció real de producció continua NO VERIFICADA).

## 2. Troballa funcional concreta: ús de l'índex com a senyal de finalització

A FIRST (l. 115–150), COURSE_END (l. 102–151) i FINAL (l. 164–213), el codi inicia un `$.ajax` per cada fila `.marcat` amb `.each((i, ...))` i mostra el resultat global quan dins `upd.done()` es compleix `$(".marcat").length - 1 === i`. **Aquest índex representa la posició de la fila, no l'última petició que ha acabat.** La conclusió global pot aparèixer abans que altres `done`/`fail` s'hagin executat. El nombre de files marcades, a més, es consulta al DOM en el moment de la resposta i pot canviar.

`msgsError` es defineix **dins de cada iteració**, de manera que l'error d'una altra fila no s'agrega al resultat de la fila d'índex final. Els callbacks `fail` de les tres pantalles fan servir `rerrorFunction()`, però no participen en una barrera de finalització conjunta. En el minificat DEFAULTER també hi ha un `msgsError` local (`e`) i la condició `$(".table-claim-* .marcat").length-1===a` per cadascuna de les tres subseccions.

**Exemple determinista del risc per inspecció de codi:** seleccionar dues files (i=0 i i=1), que la resposta d'i=1 arribi primer amb èxit, i que després i=0 falli. La resposta d'i=1 compleix la condició i pot mostrar un missatge global d'èxit quan i=0 encara no ha acabat. **No consta una execució de navegador que acrediti que això ja ha succeït en producció.**

No confondre aquesta troballa d'UI amb duplicació SMTP ja provada: l'efecte backend depèn dels writers i de l'orquestració, pendents de proves HTTP/SMTP.

## 3. Seqüència ACTUAL de la còpia legacy (patró observat)

```mermaid
sequenceDiagram
    actor Gestor
    participant UI as Taula / botó
    participant JS as Callback de pantalla
    participant E1 as POST fila 0
    participant E2 as POST fila 1
    Gestor->>UI: Marcar fila 0 i 1; confirmar
    UI->>JS: each(i)
    JS->>E1: POST idInsc[0]
    JS->>E2: POST idInsc[1]
    E2-->>JS: done(èxit) abans que E1
    JS->>UI: Índex i=1 = length-1; mostra èxit global
    E1-->>JS: fail tardà
    JS->>UI: Error aïllat, sense recomputar resultat global
    Note over JS,UI: Seqüència de risc; NO verificació de producció
```

## 4. Activitat FINAL exigida (contracte objectiu; no codi implementat)

```mermaid
flowchart TD
    A["Seleccionar files i congelar IDs"] --> B{"Conjunt buit?"}
    B -->|Sí| Z["Informar sense enviar"]
    B -->|No| C["Deshabilitar confirmar i impedir doble clic"]
    C --> D["Per a cada ID: POST amb requestId estable, CSRF i origen"]
    D --> E["Esperar totes les resolucions, incloent errors/timeout"]
    E --> F["Normalitzar resultat PER ID i no inferir-lo del text HTML"]
    F --> G{"Totes confirmades?"}
    G -->|Sí| H["Mostrar èxit global"]
    G -->|No| I["Mostrar IDs fallits, ambigües i pendents de conciliació"]
    H --> J["Read-back de l'estat autoritatiu"]
    I --> J
    J --> K["Permetre nova acció només en estat segur"]
```

**Condicions del futur cutover:** conservar un identificador immutable per fila durant la sort; fase i permís fixats al servidor; `X-CSRF-Token` scoped segons `intranet/ClaimLegacyMutationGuard.php` **de main** (blob `e7b1d4e74798fefca63845344ce981820c4a9a34`); no reutilitzar el guard basat en `HTTP_REFERER` de la candidata #224; reconciliar les respostes d'enviament ambigu amb el case/outbox abans de repetir. `ClaimLegacyMutationGuard` encara és **inert i no connectat** als sis writers, malgrat les 40 proves PHP locals prèviament reportades.

## 5. Matriu mínima de regressió i criteri d'acceptació

| ID | Prova verificable en frontend + HTTP controlat | Resultat objectiu | Estat |
| --- | --- | --- | --- |
| UC12-UI-01 | Dues files; i=1 respon abans que i=0 | No mostrar èxit abans de resoldre ambdues | PENDENT |
| UC12-UI-02 | i=0 retorna error, i=1 èxit | Resum amb fallada de l'ID 0, mai èxit global | PENDENT |
| UC12-UI-03 | i=0 queda en timeout, i=1 èxit | Estat ambigu i conciliació, no reenviament cec | PENDENT |
| UC12-UI-04 | Ordenar/recrear la taula mentre hi ha requests | IDs i recompte congelats; handlers sense duplicació | PENDENT |
| UC12-UI-05 | Doble clic i retry mateix/diferent payload | Sense doble notificació; idempotència per case/event | PENDENT |
| UC12-UI-06 | Zero seleccionats | Cap POST; missatge d'advertència clar | PENDENT |
| UC12-UI-07 | Tres subseccions DEFAULTER amb respostes fora d'ordre | Resum correcte **per apartat** i destinatari | PENDENT |
| UC12-UI-08 | Flag off, sessió caducada, CSRF absent, rol contrari | Sense mutació, sense SMTP, codis HTTP deterministes | PENDENT |
| UC12-UI-09 | FINAL amb pagament parcial, Moodle/certificat | Canvi econòmic separat d'efecte acadèmic, read-back | PENDENT |

Aquesta auditoria **no** modifica ni activa la política de 30 dies, les pròrrogues UC-096, la migració claim-case, SMTP, ni cap cutover. Quan s'aprovi la revisió funcional, implementar només el JS necessari a `intranet/js/` i els sis writers a `intranet/ajax/`; no copiar fitxers sencers de `codi-drive/` sense diff i proves. Dependències compartides: UC-001 autorització, UC-024 pagament, UC-058 notificacions, UC-072 baixa acadèmica, UC-096 pròrrogues.

**Provat en aquest lot:** contrast estàtic dels blobs/funcions i consistència documental. **No provat:** execució d'aquests nou escenaris, navegador, HTTP, MySQL, SMTP, producció o CI. **Dictamen:** regressions d'UI bloquegen la declaració «UC-012 completada», però no impedeixen integrar documentació revisada a main.
