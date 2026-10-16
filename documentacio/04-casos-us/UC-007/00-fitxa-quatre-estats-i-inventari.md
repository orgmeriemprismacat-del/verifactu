# UC-007 · Fitxa funcional contrastada i inventari (09/10/2026)

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-007.** Consulta de dades i lliurament de bytes són permisos i operacions diferents. Una relació fact_rels no concedeix automàticament accés a tots els participants d'una factura compartida.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

> **Port selectiu 11/10/2026:** aquest dossier prové de l'auditoria #301. Els resultats i SHAs que conté són històrics. La incorporació del guard de rols al `main` no equival a E2E, preproducció ni autorització de cutover. Cal verificar sempre el HEAD actual.


> **Font de veritat d'aquest tall:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`, més les comparacions explícites amb `original/`, `codi-drive/` i PR #219. Les rutes de codi indiquen repositori, **no desplegament**. NO VERIFICAT = absència d'evidència de runtime.

## 1. Identitat, actors, límits i contracte

**Cas:** UC-007, consultar factura, estat i document. **Resultat esperat:** consultar dades fiscals, relacions, moviments de cobrament, estat AEAT i disponibilitat documental d'una factura autoritzada, sense reemetre, rectificar ni mutar cobraments.

**Actors de disseny:** operador de facturació (FULL), suport intern (MINIMAL), auditor amb abast explícit; receptors alumne i empresa/responsable només quan hi hagi **canal extern autoritzat per objecte** (UC-102/126, actualment no acreditat). El client no defineix el seu actor ni els seus rols: els ha de resoldre el servidor d'intranet i l'API interna SIF.

**Precondicions:** sessió interna vàlida, rol autoritzat, URL i signatura HMAC del servei configurades per entorn, criteri de cerca validat, factura visible per la policy, i, si s'accedeix a bytes, document custodiat + autorització independent UC-080. **CSRF:** consulta SIF POST/same-origin; verificació específica de token de sessió i test E2E s'han de contrastar per endpoint. `POST` per si sol no acredita defensa CSRF.

**Flux principal:** F01 carrega pantalla; F02 cerca SIF per UUID, número, receptor o inscripció; F03 tria coincidència; F04 llista projeccions autoritzades; F05 obre detall read-only (estats de factura/cobrament/AEAT separats i rectificatives); F06 previsualitza només quan el document existeix i està autoritzat; F07 deriva descàrrega a UC-080. AL-16 obre el recurs des de fitxa alumne, AL-17 mostra el modal, AL-18 demana la descàrrega.

**Alternatives i excepcions:** cap coincidència → llista buida; més d'una factura per inscripció → selector; accés no autoritzat → 403 sense dades; criteri invàlid → 422; document pendent/absent/integritat incorrecta → denegar bytes i diferenciar estat; fallada SIF → error visible, sense ús silenciós del llegat per eludir restriccions. En mode de convivència, només fallback explícit **llegat i read-only**, no pas editar factura SIF.

**Postcondicions:** zero INSERT/UPDATE fiscal, de cobrament o d'estat acadèmic per la consulta. La descàrrega pot crear un registre d'accés a `fiscal_document_access`, però no pot generar o marcar com a emesa una factura. Rectificatives es relacionen per `factura_rectificacio` i `fact_rels`, sense reescriure l'original.

## 2. Quatre estats, amb abast verificable

| Superfície | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT a main | FINAL / pendent |
|---|---|---|---|---|
| Cerca `/alumnes/factura/` F01–04 | JS `original/intranet/js/alumnes-factura.js`, SHA `4bbe64c...`: AJAX GET i selector; `original/intranet/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php`, SHA `e72fe48...`: `$_GET['dni']` línia 17 | **NO VERIFICAT** | `codi-drive/intranet-actual/alumnes-factura.php` SHA `46c272b...`, JS `9673958...`, bridge `sifFactures.php` SHA `05c0107...`; són còpies versionades, **no promoció a `intranet/`** | POST-only per dades personals, actor server-side, paginació després de policy, sense fallback per error d'autorització |
| Lectura SIF / detall F05 | En JS original existeixen accions d'anul·lació i detall llegat | **NO VERIFICAT** | `sif/public/api/factures/query.php` SHA `79d590f...`, `InvoiceQueryService` SHA `d4275f6...`, `InvoiceReadRepository` SHA `6bb35e0...` | read model fiscal sense modificació; rectificativa de rectificativa i cicles verificats en MySQL |
| Document F06–07 | `original/intranet/ajax/alumnes/descarregaFactura.php` SHA `188667c...`, línies 19–21: GET i `generaFactura($id, true)` | **NO VERIFICAT** | Bridge `sifDocument.php` SHA `a398300...` i `sif/public/api/documents/download.php` SHA `584c22a...`; fallback `descarregaFactura.php` SHA `0c3c1d9...` usa POST i `generaFactura(...,false)` | bytes només UC-080, storage privat, hash, auditoria i denegacions comprovats |
| Fitxa alumne AL-16/17/18 | `original/intranet/js/alumnes-mostrar-alumne.js` SHA `4f1a8d0...` | **NO VERIFICAT** | `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` SHA `83d6165...` inclou `alumnes-mostrar-alumne.js?ver=2.1` (línia 53), no la candidata `2.3` de #219 | un sol asset canònic, modal/descàrrega autoritzats i E2E AL-16/17/18 |
| Accessos FULL/MINIMAL | no acreditat en original | **NO VERIFICAT** | `InternalInvoiceScopeResolver.php` main SHA `92736a4...` acceptava configuracions solapades; **corregit en aquesta branca**, sense entrar a main | deny-by-default amb configuració consistent i revocació dinàmica testada |
| Extern UC-102/126 | fonts parcials | **NO VERIFICAT** | no queda acreditada una frontera externa per objecte | implementació i proves separades, sense fer equivaldre API interna a portal públic |

**Important:** `original/intranet/` conté els directoris `ajax/`, `js/`, etc. però no una còpia completa de `alumnes-factura.php` a l'arrel. No inferir pantalla original completa a partir de JS o `codi-drive/`.

## 3. Inventari concret dels consumidors, accions i dades

| Acció / apartat | Fitxer principal a `main` i ubicació | Entrada i ruta | Dades / mètodes | Dependències |
|---|---|---|---|---|
| F01 pantalles | `codi-drive/intranet-actual/alumnes-factura.php` línies 51–61 i `alumnes-mostrar-alumne.php` línies 52–55 | assets JS; el primer carrega `alumnes-factura.js?ver=1.5` | flags de convivència, inicialització UI | UC-005, UC-042 |
| F02 cerca | `js/alumnes-factura.js` + `ajax/alumnes/sifFactures.php` | `POST` JSON `view/search/view_by_enrollment` segons bridge | `enrollmentIdsByIdentity` línies 200–249; `mergeInvoiceSearchResponses` des de 252 | política de scope, registres d'inscripció |
| F03 selector, F04 llista | `js/alumnes-factura.js`, `ajax/alumnes/consultaUsuarisFacturaRelacionada.php`, `mostrarTotesFacturesUsuari_Factures.php` | camí SIF i fallback llegat; wrapper fallback main permet GET/POST (línia 21) | context read-only; selecció de coincidències | xarxa AJAX i model llegat `Intranet.php` |
| F05 detall | `sif/public/api/factures/query.php` línies 20–93 → `InvoiceQueryGateway` → `InvoiceQueryService::view` línia 20 | POST intern signat; UUID | `factura`, `factura_linia`, `fact_rels`, `factura_rectificacio`, `payment_transaction`, `payment_allocation`, registre fiscal | UC-001, 004, 005/074, 042 |
| F06 preview | `ajax/alumnes/mostraModalPrevFactura_Factures.php` + `js/alumnes-factura.js` | fallback llegat condicionat | document disponible vs no disponible, evitar generar durant consulta | UC-055/078 |
| F07 bytes | `ajax/alumnes/sifDocument.php` línies 22–61 → `api/documents/download.php` línies 19–77 | POST intern; document ID + actor resolt | `InvoiceDocumentAccessService::download`, `PrivateDocumentStore`, `FiscalDocumentAccessRepository` | UC-080 |
| AL-16/17/18 | `alumnes-mostrar-alumne.js` i el PHP de fitxa | enllaç factura, modal i descàrrega | `SOURCE_TYPE=INSCRIPCIO`, ID_INSC/UUID, resposta tipificada | UC-042, UC-080 |

**Configuracions a verificar per entorn:** `SIF_UC007_QUERY_ENABLED`, `SIF_UC080_DOCUMENT_ENABLED`, `SIF_INVOICE_FULL_READ_ROLES`, `SIF_INVOICE_MINIMAL_READ_ROLES`, URL i signed paths HMAC, TTL/replay, `SIF_DOCUMENT_ROOT` i habilitació dels assets. Els noms de paràmetres s'han de revisar amb `sif/config/sif.php` en cada cutover.

## 4. Seguretat i garanties

- **Autenticació:** `sifFactures.php` línies 27–60 accepta POST i resol actor a partir de sessió; la confiança entre serveis exigeix HMAC/anti-replay validats en el runtime real.
- **Autorització:** `InternalInvoiceScopeResolver` i `ResolvedInvoiceVisibilityPolicy`. A `main`, `projectionFor` llegeix FULL abans de MINIMAL i no comprova configuració solapada; aquesta branca incorpora el bloqueig 403.
- **Cerca:** `InvoiceQueryService::search` línies 47–73 parteix de `limit+1` candidats i filtra per visibilitat; **pendent revisió del límit després d'autorització**: #219 porta una solució candidata. No proclamar correcta la paginació fins a la prova amb candidats ocults intercalats.
- **Rectificatives:** `InvoiceReadRepository::findResolvedRelations` línies 50–75 de `main` hereta el pare directe, no tota la cadena. #219 introdueix exploració d'ancestres; portar separadament amb casos A→R1→R2 i cicle, amb MySQL.
- **Convivència:** JS canònic i fallbacks legacy han de ser coherents; un guard de mutació compartit ja existeix a `intranet/` per UC-001. La retirada d'edició/anul·lació que apareix al PR #219 **encara no està íntegrament a main**.
- **Documents:** document absent/no READY, arxiu de zero bytes, hash inconsistent o ruta fora de `SIF_DOCUMENT_ROOT` han de fallar tancat. #219 reforça aquests casos però manca runner/MySQL/storage comprovats en l'entorn final.

## 5. Decisions d'abast

No duplicar `sif/`; no moure automàticament el centenar de fitxers `codi-drive/intranet-actual/`; no tocar `original/`; no recrear els fitxers de `documentacio-pendent-validacio/`. Els fitxers històrics continuen com a fonts per contrastar i **aquesta fitxa substitueix només les afirmacions documentals explicitades aquí**. L'acceptació de producció requereix evidencia independent.
