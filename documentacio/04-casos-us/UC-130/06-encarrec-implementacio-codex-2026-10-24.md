# UC-130 — Encàrrec verificat d'implementació per a Codex

**Estat del document:** REVISAT per preparar la implementació, no és codi executat ni GO funcional. **Canal propietari:** `intranet/`. **Repositori:** `orgmeriemprismacat-del/verifactu`. **UC-130:** numeració encara proposada, pendent de conciliació formal al catàleg.

**Tall consultat en aquesta validació (24/10/2026):** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`. Reconsultar HEAD en iniciar Codex: aquest SHA és una fotografia, no una ordre de tornar-hi. La documentació és a la **PR #1301 OPEN/DRAFT, NO MAIN**; el helper PHP de preview és a la **PR #1310 OPEN/DRAFT, NO MAIN**. WEB UC-118: **#1287 OPEN/DRAFT**; GRUP/PAY/SIF: **#1099 i #976 OPEN/DRAFT**. Comprovar l'estat de totes les PR abans de tocar fitxers. **Cap merge, desplegament, FTP, DDL/migració aplicada o flags sense autorització expressa.**

## 1. Objectiu executable i abast

Implementar, sense limitar-se a un informe, la **pantalla administrativa de grups comercials d'Intranet**: buscar/consultar grups, crear-ne per a empresa o entitat, incorporar inscripcions existents i alumnes nous per UC-107, modificar o retirar membres en esborrany, previsualitzar imports, gestionar excepcions pactades per matrícula, confirmar **conjuntament** composició i preus, consultar l'historial i delegar la gestió de cobraments als circuits existents.

**Pantalles requerides:** P0 cerca i llistat; P1 crear agrupació; P2 fitxa; P3 membres; P4 preus i proposta; P5 preparació/consulta de pagament; P6 historial. La maqueta mostra Escola Exemple, Alumne A 80 EUR (Curs 1), B 80 EUR (Curs 1), C 120 EUR (Curs 2) i 280 EUR com a suma visual, **no com a saldo SIF confirmat**; botons Afegir participant / Recalcular preus / Modificar imports / Preparar pagament. Incloure cerca, crear, retirar, descartar i confirmar, historial i missatges d'error encara que la maqueta no els representi.

## 2. Fonts obligatòries i ordre de vigència

1. Llegir `AGENTS.md`, `README.md`, `documentacio/README.md`, `intranet/README.md`, `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md` i `00-control/01-governanca/registre-decisions.md` a main i els deltes de #1301. Fixar SHA real de main i heads de cada PR.
2. Llegir, **a #1301, no pressuposar-les a main**, les decisions:
   - [DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01](../../../00-control/01-governanca/DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01.md).
   - [DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02](../../../00-control/01-governanca/DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02.md).
   - [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md).
   - [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md).
3. Dossier: [fitxa P0–P6](03-fitxa-funcional-pantalla-2026-10-24.md), [contractes i dades](04-contractes-fronteres-dades-2026-10-24.md), [matriu GI-01..GI-54](05-matriu-proves-acceptacio-2026-10-24.md), [decisions i històric](07-decisions-pendents-2026-10-24.md) i [índex dels 18 UML](08-index-uml-2026-10-24.md). Els diagrames FINAL són **disseny**, no evidència de classes, rutes ni taules existents. Les notes antigues «pendent» marcades SUPERADA PER no tornen a ser decisions obertes.
4. Revisar les UC/dependències **UC-091, UC-107, UC-118, UC-112, UC-016/016a/016b, UC-021, UC-023, UC-088 i UC-006** i PR #1310, #1287, #1099 i #976. No crear una implementació competidora dels seus fitxers.

## 3. Contracte funcional APROVAT (no tornar a preguntar)

- **Actors:** Secretaria i Gestió poden fer totes les operacions pròpies de UC-130; obtenir els rols reals de la sessió i de `usuaris.ROLS` / `rols`, no inventar IDs. Els serveis econòmics delegats conserven les seves autoritzacions específiques; cap permís fiscal implícit per clicar un botó.
- **Grup comercial:** ordinàriament d'una **empresa o entitat**, pot tenir **una sola matrícula**, i **cada matrícula només pot pertànyer a un grup comercial actiu**. Una inscripció d'origen pot tenir IDPAG diferent de les altres; ni `IDPAG` ni `inscripcions.Grup` (grup acadèmic) són automàticament la clau d'aquest agregat. No modificar IDs històrics.
- **Altes i membres:** permetre associar inscripcions ja existents o iniciar matrícula nova mitjançant UC-107, amb control de places, elegibilitat, duplicats i unicitat activa sota concurrència. Retirar del grup comercial no dóna de baixa automàticament la matrícula acadèmica.
- **Preus:** trams i descomptes **per curs/edició**, mai tram global sumant cursos diferents. Preu excepcional **per matrícula**, amb import, motiu, actor, vigència i traça. Un pacte vigent es conserva fins que la seva substitució es confirmi expressament. Fer càlculs de diners en **cèntims enters**, sense `float` per repartir o comparar.
- **Esborrany i preview:** afegir/retirar membres genera **automàticament** una previsualització completa abans/després de membres i preus per línia i totals. «Recalcular» refresca l'esborrany, no aplica res. El navegador no és font de tarifa ni de saldo fiscal.
- **Confirmació D130-11:** UNA confirmació expressa de Secretaria o Gestió aplica **conjuntament membres comercials i preus** en una versió coherent, **tot-o-res dins el domini transaccional comercial**, després de revalidar places, tarifes, pactes, versió/hash, CSRF, rol, cobertura SIF i idempotència. En error no deixar membres efectius nous amb preus antics. Descartar no altera valors efectius.
- **Límit UC-107:** no prometre rollback distribuït entre WEB/UC-107, INTRANET i SIF. Si UC-107 ja ha creat una matrícula però l'adscripció comercial falla, conservar la matrícula, registrar-ne l'estat i reconciliar/reprendre sense crear CHARGE ni factura per la mera proposta.
- **Dues operacions de «Modificar imports»:** (a) canviar el **preu comercial** en proposta, amb confirmació; (b) revisar/gestionar **pendent de cobrament** només pel servei econòmic propietari amb saldo/cobertura SIF. No convertir (b) en `UPDATE A_PAGAR` directe ni modificar factures/CHARGE/allocations històrics.
- **Preparar pagament:** consultar/generar/reutilitzar enllaços i gestionar transferències/cobraments manuals **delegant** a UC-112/016/021/023/088. **Un receptor fiscal per pagament**; participants de receptors diferents no formen un CHARGE multireceptor.
- **Bloqueig des del PRIMER cobrament confirmat (-04):** si qualsevol membre/obligació del grup té un cobrament **realment confirmat per SIF**, **encara que sigui parcial**, TOT L'EDITOR COMERCIAL queda no editable. Mostrar raó visual, deshabilitar afegir/retirar/recalcular-aplicar/modificar preus/confirmar i **rebutjar també POST al backend** després de relectura autoritativa. Cal comprovar tots els ID_INSC/relacions, no només un IDPAG.
- **Important:** el bloqueig de l'editor **NO impedeix cobrar legítimament les fraccions pendents** pels circuits econòmics existents, ni consultar pagaments/factures/historial. Un intent `PENDING` no és cobrament confirmat; estat incert, callback tardà o lector SIF indisponible => **bloqueig preventiu/REVIEW fins a conciliació**, sense afirmar «PAGAT». Una devolució no reobre automàticament el grup.
- **Canvis postfactura/postcobrament:** derivar a UC-006/016a/016b o circuit fiscal propietari, **PENDENT VALIDACIÓ FISCAL**. No reescriure factura, CHARGE, `payment_transaction`, `payment_allocation`, `DS_ORDER`, `IDPAG` o documents immutables.

## 4. Procés de treball per a Codex

### Fase A — Auditar i protegir propietaris

- Inventariar les rutes reals P0–P6, sessió/rol, JS/CSS/templates, serveis, les taules i les consultes dels 4 canals afectats; distingir **implementat a main, en PR i absent**. Contrastar fitxer per fitxer `intranet/` amb `codi-drive/intranet-actual/` i `original/intranet/`. Classificar ja consolidat, adaptat, pendent de promoció, substituït o pendent de determinar, amb SHA i dependències. **Mai copiar el monòlit `Intranet.php` ni carpetes completes com a substitució**.
- Revisar diferències/propietaris de les PR abans de canviar un fitxer. Si #1287, #1099, #976 o una altra PR ja el treballa, documentar defecte, test i dependència i seguir amb fitxers independents. Reutilitzar selectivament #1310 després de comparar el seu helper pur; no crear una segona política competidora.
- Revisar el catàleg UC i reconciliar la numeració proposada sense substituir un ID ja existent. No transformar documents històrics en vigents sense revalidació.

### Fase B — Pantalla i lectures segures

- Implementar/acoblar navegació autentificada, cercador paginat i fitxa P0/P2/P6 amb empresa, grup comercial, membres, cursos/edicions, preus comercials, pactes, import WEB, **saldo verificat SIF separat**, pagaments i estat de bloqueig. Lectures amb permisos per grup/empresa, minimització de dades personals, mètodes HTTP i CSRF apropiats.
- Si el model de grup comercial encara no existeix, **no inferir-lo silenciosament d'IDPAG o de `Grup` acadèmic**. Preparar un repositori tipificat i, si és necessari, un prototip no operatiu amb dades sintètiques; no mostrar dades falses com si fossin reals. No obrir cap escriptura sense model revisat.
- Fer visibles controls segons rols i estat: pagat/primer cobrament parcial bloqueja l'editor comercial; incert = REVIEW; lectura i continuació del pagament legítim en circuit propietari continuen.

### Fase C — Persistència i confirmació COMERCIAL

- Inventariar primer l'esquema real i proposar **DDL additiu revisable** per grup comercial, adscripció exclusiva activa, pactes individuals, versions, esborrany, línies, auditoria append-only, requestId/payload hash i journal. **Preparar fitxers de migració si cal, però NO executar-los** ni activar la ruta abans d'autorització.
- Connectar UC-107 per altes/places; construir esborrany de membres, lector de tarifes per curs i pactes, i el preview pur de #1310 amb imports en cèntims. No tractar `source_version` del helper com a lock real; afegir control transaccional de versió.
- Implementar coordinador de confirmació única membres+preus, amb autorització servidor, CSRF, relectura, `SELECT ... FOR UPDATE` o bloqueig equivalent segons motor real, validació de concurrència, resultat idempotent i **commit comercial únic**. Revalidar cobrament SIF immediatament al punt d'aplicació; si no es pot assegurar consistència amb un cobrament concurrent entre sistemes, fallar tancat o implementar conciliació explícita, **no afirmar atomicitat global**.
- Error 401/403 sessió/rol/CSRF; 405 mètode; 409 conflicte de versió/primer cobrament; 422 dades invàlides; 503/REVIEW manca de tarifa, SIF o resultat incert, ajustat als contractes efectius. Repetir un requestId amb el mateix hash retorna resultat previ; amb payload diferent, conflicte. Després d'un timeout/commit desconegut, consultar journal abans de repetir.
- Els circuits que afectin fons, saldo pendent, pagaments o factures **no són part de la transacció comercial**. Connectar-los només mitjançant adaptadors de les seves UC, sense escrits fiscals alternatius.

### Fase D — Integracions i proves

- Integrar les accions d'enllaç/transferència/manual només amb els serveis existents; diferenciar **editor comercial bloquejat** de **cobrament de saldo pendent permès**. No enviar correus ni crear operacions només en fer preview. Preservar outbox, snapshots i replays dels propietaris.
- Executar proves disponibles, corregir errors reproduïts i documentar **PASS / FAIL / NO EXECUTAT** per fitxer/suite/commit. Cobertura funcional **GI-01..GI-54** (inclou GI-40..46 confirmació conjunta i GI-47..54 primer cobrament); regressions UC-091, 107, 118, 112, 016, 021, 023, 088, 006.
- Separar **revisió estàtica i PHP/JS lint**, unitàries pures, **MySQL 8 amb dues connexions** (membres duplicats, versions concurrents i primer cobrament en carrera), HTTP/autenticació/CSRF/UI, i **E2E DEV WEB→PAY/SIF**. No tractar GitHub Actions fallides com a PASS. El helper #1310 no prova que la pantalla, el motor tarifari ni el backend estiguin connectats.
- Respectar els tests expressament ajornats. Sense accés al hosting/BD no declarar-los executats. No fer FTP, cap migració real, pagaments bancaris, AEAT, canvi a PROD ni flags.

## 5. Entregables i condicions de tancament

Per cada bloc P0–P6: llistar **SHA main/branch, fitxers, procedència, productors/consumidors, estat main/en PR/absent, comprovacions i proves PASS/FAIL/NO EXECUTAT**, defectes documentats, dependències de PR i verificacions d'entorn que resten. Actualitzar **dins la mateixa PR** fitxa/contractes/UML afectats, el registre de decisions i la matriu de tests; conservar històric amb SUPERADA PER quan pertoqui.

Publicar commits o PR **acotades, no competidores** i deixar-les sense merge. Si falta una decisió de tractament fiscal, documentar el bloqueig però continuar els components independents. **No declarar UC-130 IMPLEMENTADA** per tenir una fitxa, un helper, un UML o una PR; exigeix el recorregut funcional integrat i les verificacions corresponents. **No declarar DESPLEGADA** sense evidència i autorització expressa.

## 6. Fonts i referències per a Codex

- [Dossier i enllaços UC-130](README.md) · [casos d'ús, seqüències, activitats, classes, estats, components, dades i desplegament](08-index-uml-2026-10-24.md).
- [Contractes/ports conceptuals (no són endpoints implementats)](04-contractes-fronteres-dades-2026-10-24.md) · [matriu de proves](05-matriu-proves-acceptacio-2026-10-24.md).
- [PR #1301 documentació](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301) · [PR #1310 helper](https://github.com/orgmeriemprismacat-del/verifactu/pull/1310) · [issue #1299](https://github.com/orgmeriemprismacat-del/verifactu/issues/1299).
- Fronts propietaris: [PR #1287 WEB UC-118](https://github.com/orgmeriemprismacat-del/verifactu/pull/1287), [PR #1099 GRUP/PAY/SIF](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), [PR #976 GRUP/PAY/SIF](https://github.com/orgmeriemprismacat-del/verifactu/pull/976).
