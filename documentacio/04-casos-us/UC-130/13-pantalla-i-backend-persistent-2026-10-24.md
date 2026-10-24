> **SUPERADA PARCIALMENT PER la continuació 16:** [coordinació concreta, UC107 reprenable, handoffs i HTTP integrat](16-coordinacio-handoffs-uc107-i-http-integrat-2026-10-24.md).
> Les absències i resultats inferiors descriuen el tall inicial; el protocol segueix candidat sense activació.

# UC-130 · Pantalla i backend persistents en branca

**Vigent en aquesta branca. SUPERADA PARCIALMENT** la fotografia del document 11
que situava la pantalla, els adaptadors i el coordinador com a absents. Es manté
l'històric del primer increment; la maqueta `prototypes/` no és la pantalla nova.
Base reconsultada: `main@175bb506144a2b13223f310a83e5a79e8eb4536f`.
PR d'implementació: **#1315 DRAFT**, sense merge ni desplegament.

## Recorregut implementat

Entrada real `intranet/uc130-groups.php`, amb sessió revalidada i rol resolt
des d'`usuaris.ROLS` i `rols.ID/ROL`. Secretaria i Gestió tenen les mateixes
operacions comercials. No es concedeixen permisos fiscals addicionals.
La pantalla treballa amb `ajax/uc130/groups.php`; no conté dades de demostració.

| Bloc | Implementació / productor → consumidor |
|---|---|
| P0 | Cerca paginada de grup, empresa, responsable, matrícula i edició; repositori comercial + àmbit d'empreses autoritzat → API → JS |
| P1 | Cercador d'entitats INTRA, matrícules WEB pròpies o sense empresa, grup comercial amb UUID propi i mínim 1 matrícula → esborrany persistent |
| P2 | Fitxa de versió efectiva, membres, preus comercials, import WEB diferenciat, cobertura SIF i raó de bloqueig |
| P3 | Selecció d'inscripcions existents, afegir/retirar només en esborrany, previsualització automàtica completa abans/després |
| P4 | Recalcular fonts server-side, pactes per matrícula amb autor/motiu/import/vigència, alternativa de tarifa visible, confirmar conjuntament o descartar |
| P5 | Cobertura i factures SIF, navegació als circuits econòmics propietaris; no es fabrica un saldo global ni una operació fiscal |
| P6 | Auditoria persistent paginada: actor, versió, acció, data, requestId; consulta de journal després d'un resultat incert |

Els noms de pantalla són controls de navegació, no permisos confiats al JS.
Cada POST revalida sessió, rols, origen, CSRF, versions i cobertura backend.

## Fitxers i fronteres

- `uc130-groups.php`, `js/uc130-groups.js`, `css/uc130-groups.css`: interfície real,
  errors tipificats, diàleg únic de confirmació, import exacte i bloqueig d'accions.
- `uc130/HttpBootstrap.php`: sessió legacy existent, noms de rol actuals, CSRF
  existent, runtime privat i separació d'entorns. No usa números de rol fixats.
- `uc130/HttpController.php` i `ajax/uc130/groups.php`: API JSON GET/POST, límits
  de payload, prohibició de camps autoritatius enviats pel navegador, errors
  sanititzats. Actors/rols/imports de tarifa/estat SIF vénen del servidor.
- `uc130/Domain.php`: IDs, dates, cèntims enters i hash canònic de payload.
- `uc130/CommercialRepository.php`: sis taules comercials InnoDB, locks, versions,
  snapshots membres+preus, exclusivitat activa, esborrany, journal i auditoria.
- `uc130/CommercialService.php`: crear, preparar composició, recalcular, pactar,
  descartar i confirmar en una única transacció comercial; revalidació de fonts,
  replays i recuperació sincronitzada després d'un timeout.
- `uc130/LegacyCommercialSources.php`: consultes reals dels esquemes existents
  INTRA/WEB/SIF, tarifa per edició exacta i ID_PREU, cobertura de totes les
  matrícules històriques i pagaments atribuïts. Sense UPDATE a taules dels propietaris.
- `uc130-enrollment.php`: navegació autenticada a la URL DEV configurada d'UC107;
  no crea una matrícula ni simula rollback WEB–INTRA. Després de l'alta, es busca
  l'ID existent i s'incorpora a la proposta comercial, evitant una segona alta.
- Helper i test purs de #1310 conservats literalment; el wrapper de membres
  continua delegant-hi. La política monetària no s'ha duplicat.

**Propietaris preservats:** cap canvi a `web/`, `sif/`, `original/`, `codi-drive/`
ni al monòlit `Intranet.php`. #1287/#1099/#976 continuen responsables dels seus
circuits. Dependència documental #1301 reconsultada al HEAD
`b003224c9d5c734a7bb2f4e8b8b863419aa16e05`; les decisions -01/-02/-03/-04
continuen en branca, sense tractar-les com a integrades a main.

## Persistència i confirmació

L'esquema candidat `intranet/database/schema-candidates/uc130_commercial_groups_mysql8.sql`
és additiu i revisable. `uc130_commercial_group`, `uc130_membership`,
`uc130_commercial_line`, `uc130_commercial_draft`, `uc130_confirmation_journal`
i `uc130_audit_event` es troben en el mateix domini transaccional comercial.
La restricció única d'adscripció activa s'aplica també entre dos grups concurrents.
No es canvia `IDPAG`, `Grup` acadèmic, `A_PAGAR`, factura, CHARGE ni allocation.

Confirmar rellegeix sota lock la versió, esborrany, hash, elegibilitat de la matrícula existent, tarifa i pactes.
Les places i l’alta acadèmica nova les valida el circuit UC107 propietari. Un pacte futur es pot preparar, però no
confirmar com a vigent abans de la data inicial. Un error fa rollback tant de
composició com de preus. Mateix requestId/payload retorna el resultat guardat;
payload diferent retorna conflicte. El journal espera el lock d'una operació
encara en curs abans d'afirmar NOT_FOUND, també si la creació encara no ha retornat UUID.

Un cobrament confirmat de qualsevol membre, encara que sigui 0,01 €, bloqueja
l'editor complet. Els cobraments històrics no es neutralitzen per restar-ne una
devolució. Un intent PENDING, encara que caducat sense revocació verificada, causa REVIEW i no s'etiqueta PAGAT; callback/resultat incert, manca de
lector, document fiscal pendent de tractament o relació incompleta donen REVIEW.
La UI rellegeix el detall actual després de cada mutació/replay; no reactiva
botons amb un DTO antic del journal.

## Configuració i límit que continua exigint integració del propietari

**No s'ha activat cap flag, instal·lat runtime, aplicat DDL al hosting ni desplegat.**
`PRISMA_UC130_ENABLED` absent/0 deixa l'API comercial a 503. La sessió/rol es
verifiquen abans de carregar configuració d'escriptura.

La plantilla `uc130/runtime.example.php` s'ha de revisar i copiar fora del
DocumentRoot. `PRISMA_UC130_RUNTIME_FILE` només pot seleccionar codi privat
de desplegament, mai una ruta del navegador ni un fitxer públic/symlink públic.
Els PDO han d'apuntar a `intra_dev`, `web_dev`, `sif_dev` en development; la
frontera test exigeix `uc130_test`, `uc130_web_test`, `uc130_sif_test` sintètics.
Les credencials es prenen de la configuració existent, no del repositori.
`INTRANET_ALLOWED_ORIGINS` controla els POST; el Host rebut no autoritza orígens.
La URL d'alta d'UC107 es configura a `PRISMA_UC130_WEB_UC107_URL`, únicament
HTTPS `web-dev.prisma.cat` en aquesta implementació DEV. No es canvia cap flag existent.

La confirmació requereix **`confirmation_fence` del propietari econòmic**:
ha de protegir els cobraments simultanis durant tota l'operació/commit comercial,
o implantar un protocol explícit de conciliació revisat. No s'ha trobat un
protocol compartit existent a tots els escriptors SIF; per això la implementació
real retorna **503 abans d'aplicar** si aquest adaptador no està configurat.
Ni un GET_LOCK d'INTRA, ni un SELECT remot abans del COMMIT, ni la fixture de
tests substitueixen aquesta protecció. No hi ha un callback permissiu de producció.

Els enllaços econòmics de noves obligacions requereixen que el servei propietari
consumeixi o verifiqui la instantània comercial confirmada. No s'ofereix generar
un pagament sobre l'antic A_PAGAR com si ja reflectís un pacte nou. Les obligacions
SIF existents mantenen consulta/cobrament pendent via els propietaris i els seus
permisos. No s'implementa una via fiscal competidora. Canvis postcobrament:
**PENDENT VALIDACIÓ FISCAL**.

## Verificació reproduïble i estat

PHP 8.4 local en contenidor `verifactu-php:8.4`, MySQL **8.4.13** descartable.
Les proves han creat/aplicat únicament fixtures sintètiques; cap BD de hosting.

| Suite | Abast real |
|---|---|
| `uc130_group_proposal_preview_test.php` | Helper pur literal #1310; imports i pactes |
| `uc130_commercial_policy_test.php` | Bloqueig pur, cobertura incompleta i preview de membres |
| `uc130_request_values_test.php` | Validació exacta, dates, cèntims, hash i identitat |
| `uc130_http_test.php` | Classes HTTP reals, sessió/BD de rols fixtures, origen/CSRF i rebuig de POST manipulat |
| `uc130_sources_test.php` | Adaptador real amb PDO simulat, contractes i fallades |
| `uc130_commercial_mysql_test.php` | Repositori/servei reals sobre MySQL8, fonts autoritatives sintètiques |
| `uc130_commercial_concurrency_mysql_test.php` | Processos/PDO independents: versions, unicitat, rollback, espera del journal |
| `uc130_sources_mysql_test.php` | Adaptador real i CREATE exactes dels esquemes existents INTRA/WEB/SIF, dades sintètiques |
| `uc130_workspace_browser_test.cjs` | Controlador JS de producció amb transport API fixture; pantalles, errors, XSS, recovery i mòbil |

Comandes/resultats i recompte final a
[l'evidència JSON](../../05-proves-i-evidencies/UC-130/2026-10-24-commercial-workspace-local.json)
i la matriu 14. Seqüència implementada al diagrama 15; el diagrama 12 conserva
la fotografia del primer increment.
Lint PHP/JS i `git diff --check` executats. No s'utilitza CI fallida com a PASS.
**NO EXECUTAT:** hosting amb sessions/dades reals, SIF simultani real amb fencing,
E2E WEB→PAY/SIF, banc, SMTP, AEAT i les proves UC107 expressament ajornades.

**IMPLEMENTAT EN BRANCA:** pantalla i backend comercial persistent, adaptadors
de lectura i delegació. **PROVAT LOCALMENT:** components, MySQL i UI segons abast.
**PENDENT D'INTEGRACIÓ:** fencing/consum de snapshot pels circuits econòmics.
**VERIFICAT AL HOSTING / DESPLEGAT: NO.** No es declara el recorregut global
UC-130 operatiu fins a completar aquestes dependències i la validació corresponent.

Correccions concurrents de la mateixa branca preservades fins a `cb32becde883698460abf857877a07ed9596f23c`: política/prototip PENDING, ordre de columna generada i helper `Uc130FiscalCoverageScope`, reutilitzat pel servei amb història llegida completament del repositori. Test del helper executat i corregit per capturar el tipus real d’excepció de validació.
