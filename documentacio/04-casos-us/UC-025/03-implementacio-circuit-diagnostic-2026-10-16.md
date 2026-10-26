# UC-025 / UC-025a — implementació del circuit diagnòstic

## Abast i autorització

Continuació expressa de Meriem: «continuem fins a accabar d'implementar el cas d'ús». Es completa codi d'entrada, parser, custòdia, consulta autoritzada, servei, presentació i recuperació. No autoritza merge, desplegament, FTP, BD ni flags.

Main revalidat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Pare de l'increment a #916: `c7da4780f64e8f3af393ed658a2db9f390ab572a`. No s'ha fet merge/rebase de main. AGENTS i decisions del tall anterior continuen amb els mateixos blobs; DEC-GOV, DEC-FRAC, DEC-IDPAG i propietat del lector CURS preservades. No s'aprova cap política fiscal, deduplicació econòmica o reparació automàtica nova.

**SUPERADA PER aquest increment** la llista de pendents de codi de 02 quant al consumidor CSV, custòdia, consulta IDPAG autoritzada, UI i tractament de curses de lot. Les proves d'entorn i la dependència #927 continuen pendents. L'històric es conserva.

## UC-025: recorregut executable

1. GET `/facturacio/conciliacio-tpv/` (o `/facturacio-conciliacio-tpv.php`) → PaymentReconciliationPage. Sessió revalidada amb el bootstrap canònic; apartat `/alumnes/pagaments/` amb una única política de visualització i d'edició.
2. Formulari amb CSV, CSRF de sessió i review_id. JS extern, CSP, URLs relatives i renderitzat amb textContent. No usa mostrarMain, objecte Intranet serialitzat ni URLs fixes de producció.
3. POST `/ajax/alumnes/analitzarFitxerTPV.php`: gate d'entorn/host, sessió/ROLS_VISUALITZAR/ROLS_EDITAR, same-origin/AJAX i CSRF, upload PHP autèntic i mida real 1–5 MB. Ni nom de fitxer ni MIME del navegador són autoritat.
4. TpvStatementParser: export històric de 13 columnes separades per `;`, CSV amb cometes, UTF-8/BOM o Windows-1252; data estricta dd/mm/yyyy; ordre alfanumèric conservat (incloent zeros); tipus exactes Autorización/Devolución i estat exacte Autorizada. No accepta substrings com «No Autorizada pero Autorizada». Denegada/Cancelada/Sin Finalizar/No autorizada es compten explícitament com a exclosos. Un moviment autoritzat malformat rebutja tot el lot abans de SQL; 5.000 registres màxim inclosos els exclosos.
5. Imports normalitzats amb operacions de cadena: cèntims exactes i rang DECIMAL(12,2), sense float. S'accepta punt o coma decimal i agrupació europea estricta com 1.234,56; no s'endevina una agrupació ambigua. Dels 13 camps només ordre, tipus, import, data i número de registre arriben al SIF; no es propaga titular/concepte.
6. TpvStatementEvidenceStore: arrel privada existent explícita fora de DocumentRoot i de intranet, ruta derivada únicament del SHA-256 dels bytes originals. Publicació atòmica sense sobreescriptura amb link, fitxer 0600 i relectura/verificació. Una còpia existent inconsistent o symlink bloqueja; un error de transport conserva la custòdia. No retorna rutes físiques ni crea fitxers TXT legacy.
7. TpvReconciliationUpload construeix hash, clau `TPV|REDSYS13-EXACT-V1|SHA256|review_id` (menys de 140 caràcters) i correlació. SifReconciliationClient reutilitza el signador HMAC existent amb ruta fixa `/api/payments/reconcile.php`, host PAY del mateix entorn i HTTPS. No hi ha reintent cec del client. Només accepta resposta HTTP 2xx amb ok=true, COMPLETED i marcadors creates_payments/invoices=false.
8. API SIF → TpvReconciliationService → reconciliation_run/item. Es preserven import exacte, validació de files, comparació de replay, comprovació de cobertura exacta d'assignacions i journal signat. Ara es rebutja reutilitzar una clau d'un tipus/origen de run diferent.
9. Dues files de la mateixa comanda i tipus dins el fitxer produeixen CONFLICT / MULTIPLE_FILE_MOVEMENTS_FOR_ORDER / REVIEW_SOURCE; no es declaren dobles càrrecs reals ni es marquen MATCHED per separat.

### Recuperació i auditoria

- Mateix CSV + mateix review_id → reús immutable del run; canviar les files amb la mateixa clau/hash declarat falla 409. El botó «Nova revisió d'evidències» crea un nou review_id; permet reavaluar noves evidències sense sobreescriure l'històric.
- El servei reintenta una sola vegada conflictes de clau idempotent MySQL 1062 o deadlock/timeout 1213/1205 durant el treball anterior al retorn. La transacció fallida es desfà. No reintenta errors de connexió genèrics, commit ni hook d'auditoria després de completar l'operació. Si persisteix la cursa, 503 i reintent explícit amb la mateixa petició.
- **#927 és propietària de reconcile.php, TransactionRunner, PaymentActionGateway i PaymentActionEventRepository.** No s'editen aquí. S'ha provat composició amb el seu HEAD `ec980dd3f5818b4a9ee541d6adad5e7e6f2b25ab`: REQUESTED/terminal causal, commit conjunt i fallada sense reintent incert. A main aquesta auditoria ampliada encara no està integrada.
- Errors locals de preparació/upload/CSRF s'aturen a INTRANET; no s'atribueix un event SIF a una petició que no hi ha arribat. La cobertura universal de denegacions de canal segueix el front UC-086.

## UC-025a: consulta d'identitats i evidències

1. GET `/facturacio/comprovar-idpags/` o pàgina PHP equivalent. Autorització per apartat original `/facturacio/comprovar-idpags/`, sessió i gate explícit; no es reactiva el renderitzador insegur d'Intranet.php.
2. POST `/ajax/alumnes/comprovarIdpags.php`: sessió, permís de consulta, same-origin/AJAX i CSRF. Envia només acció, identificador/cursor/límit i correlació.
3. POST intern signat `/api/payments/idpag-inspection.php`: HMAC/anti-replay real, gate SIF separat i allowlist explícita SIF_IDPAG_INSPECTION_READ_ROLES sense fallback. Rols absents o no concedits: 403 amb REJECTED després d'autenticació. JSON/acció/metadades invàlids: 422 auditada. Errors anònims o feature desactivada no s'atribueixen a un actor inventat.
4. IdpagInspectionService/Repository llegeixen WEB mitjançant connexió independent SELECT-only i transacció read-only, i SIF mitjançant la connexió del gateway. No hi ha JOIN entre servidors. La connexió WEB s'obre dins l'intent auditat; una fallada d'origen produeix FAILED i no una resposta parcial reeixida.
5. `search_idpag_candidates`: agrupació d'inscripcions per IDPAG amb COUNT>1, cursor IDPAG i límit màxim 50. Inclou tots els tipus/estats; els candidats són identitats repetides, no cobraments duplicats.
6. `inspect_idpag`: inscripcions (ID, tipus, edició i estat acadèmic), payment_transaction, notifications, journal signat de les comandes vinculades, fact_rels, allocations i tipus de rebuts. No retorna noms/DNI/correus, payloads signats o valors crus de rebuts bancaris. El journal sense cap vincle d'ordre amb aquell IDPAG no es pot atribuir i queda fora de l'abast declarat.
7. Màxim 200 detalls per font; 201 detecta truncament i retorna INCOMPLETE_SCOPE. Altrament REVIEW_REQUIRED amb flags factuals. PACK/GRUP, fraccions i intents diferents poden compartir IDPAG; no es declara DUPLICATE_PAYMENT. Diversos càrrecs confirmats de la mateixa comanda s'assenyalen per revisió.
8. La consulta genera SEARCH/VIEW i REQUESTED/terminal al gateway existent; no desa ni muta dades acadèmiques/econòmiques. El ledger conserva metadades de consulta, no una còpia completa immutable del resultat. WEB i SIF no són una fotografia distribuïda atòmica; la resposta ho declara.

**Errors comuns:** GET als adaptadors POST →405; sessió→401; origen/CSRF/permisos→403; dades→422; reús incompatible→409; dependència/custòdia/entorn→503; resposta remota incoherent→502. No mostrar detalls SQL, secrets o rutes del servidor al navegador. La UI esborra resultats anteriors si la nova consulta falla.

## Procedència i classificació

| Fitxer/peça | Acció |
| --- | --- |
| Drive analitzarFitxerTPV.php, blob eb105544b12a77c7d52750dc07b5c8d64a77b3e0 | Adaptat i promocionat a intranet/ajax/alumnes/analitzarFitxerTPV.php; parser/transport/custòdia extrets amb noves proves |
| Original analitzarFitxerTPV.php, blob 53eec59f457333b8c110ea432d9cc8bc0202cb01 | Substituït per adaptador SIF; no restaurar consultes de factura per import/cif, excepcions personals, float, temporals exposats o TXT |
| Pàgina/JS/CSS històrics UC025a | Substituïts selectivament per PaymentReconciliationPage i JS/CSS compartits; original/Drive intactes |
| Consultes/renderitzador UC025a en intranet/Intranet.php | Ja consolidats al tall; conservats com antecedent, no exposats pel nou canal |
| SifInternalApiClient i autoritzacions de sessió | Reutilitzats; cap edició competidora |
| TpvReconciliationService | Adaptat a #916; dependències monetàries i repositori preservades |
| IdpagInspectionRepository/Service, endpoint SIF i adaptador INTRANET | Nous, només diagnòstic |
| reconcile.php i classes d'auditoria/runner de #927 | Dependència externa a aquesta PR; no copiats a l'arbre de l'aplicació |
| DDL setembre reconciliation_run/item i taules econòmiques | Ja consolidats; sense migració |

Cap document històric s'ha copiat com a requisit validat. Les fitxes genèriques que esmenten pagaments, factura, outbox o AEAT no autoritzen mutacions en aquests inspectors. Documents/notificacions generats pel nou circuit: cap.

## Proves i límits

Runner PHP en subconjunt local amb classes completes i extensions reals mbstring/pdo_sqlite; no checkout Git íntegre. SQLite adapta FOR UPDATE i NOW només al test, no acredita SQL/locks MySQL. La fixture HTTP substitueix configuració/fàbrica de connexions, però executa endpoint, autenticador HMAC, anti-replay, repositoris, gateway i serveis reals. Cap servidor de l'empresa contactat.

- Workflow: parser/encoding/cometes/límits, custòdia/corrupció/symlinks, upload→servei→replay/nova revisió, refusos, duplicitats de fitxer, retries/commit i inspector/paginació/truncament/gates/CSRF.
- Composició #927: classes i endpoint recuperats exactament pel SHA, amb blobs verificats; un únic terminal causal després de retry precommit i cap retry després de fallada de commit.
- HTTP sintètic: method/HMAC/path/temps/rol/JSON/id/replay, consulta real, paginació, origen absent, audit absent, conciliació/reús/conflicte i zero cobraments.
- Browser fixture versionada: renderer/JS reals amb actor/CSRF sintètics i xarxa interceptada. NO EXECUTADA: Chromium no disponible; intent de descàrrega no ha proporcionat un ZIP vàlid. No s'atribueix PASS visual o de navegador.

Resultats i hashes: [manifest d'evidència](../../05-proves-i-evidencies/UC-025/2026-10-16-implementacio.json).

**Queda fora de l'evidència local:** MySQL 8, dos processos simultanis, reconexió després de COMMIT incert, permisos efectius WEB/INTRANET/SIF, sessió legacy real, format/estat real de l'export TPV, banc/compte/comissions/autoritat de liquidació, hosting i E2E. Són verificacions d'acceptació; no equivalen a codi absent ni a aprovació d'entorn. Una regla de classificació fiscal/automàtica nova exigiria decisió explícita.
