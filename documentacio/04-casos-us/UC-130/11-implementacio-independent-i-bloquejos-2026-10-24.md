> **SUPERADA PARCIALMENT PER la continuació de codi de la mateixa PR #1315:**
> [pantalla real i backend persistent](13-pantalla-i-backend-persistent-2026-10-24.md).
> Les absències i proves NO EXECUTADES que segueixen són les fotografies dels increments previs;
> consultar la matriu 14 per al resultat actual. Es conserva l’històric.

# UC-130 · Increment independent, NO implementació funcional completa

Base comprovada amb connector GitHub: `main@175bb506144a2b13223f310a83e5a79e8eb4536f`.
Branca local: `feat/uc130-commercial-workbench-20261024`.
No merge, desplegament, migració aplicada, flags, SMTP, banc ni AEAT.

## Fonts i propietaris reconsultats

| PR | Estat | HEAD consultat | Propietat |
|---|---|---|---|
| #1301 | OPEN/DRAFT | ffffc95172d41eacc92b14b3246a23a30600b42b | Decisions -01/-02/-03/-04 i dossier P0–P6/GI/UML; NO MAIN |
| #1310 | OPEN/DRAFT | dc06683787b08f1504f64e77abfc2ba3fea75f8e | Helper pur reutilitzat literalment, sense segona política monetària |
| #1287 | OPEN/DRAFT | 8575a3f78442fff7b55f0bd09ab282a521904525 | WEB UC-118; cap fitxer modificat aquí |
| #1099 | OPEN/DRAFT | 701d17a22eb9cf5f3315e412dcbe052151b95132 | GRUP/PAY/SIF; cap fitxer modificat aquí |
| #976 | OPEN/DRAFT | cc78ab8038091a57aabd55bfd0ee62a2570aa3f6 | GRUP/PAY/SIF i dependències UC107; cap fitxer modificat aquí |

`AGENTS.md`, README arrel/documentacio/intranet, registre i protocol consultats.
Les quatre decisions UC130 s'han llegit al SHA de #1301, incloses les addendes
SUPERADA PER. No es reobre cap decisió funcional aprovada. La numeració segueix
proposada; no es modifica el recompte històric de 142 UC ni s'ocupa un altre ID.

## Resultat concret per pantalla

| Bloc | Main | Increment en aquesta branca | Productor / consumidor | Verificació |
|---|---|---|---|---|
| P0 | Ruta/model comercial absents | Cerca i paginació sintètiques | Fixture en memòria → maqueta | Navegador local PASS, sense auth real |
| P1 | Absent | Crear esborrany d'empresa amb 1 matrícula sintètica | Catàleg sintètic → proposta | Navegador local PASS |
| P2 | Absent | Fitxa, imports comercials i manca de saldo SIF explícita | Fixture → UI | Navegador local PASS |
| P3 | Absent | Afegir/retirar en esborrany amb preview automàtic | Maqueta / wrapper pur | Navegador PASS; PHP NO EXECUTAT |
| P4 | Només helper en #1310 | Before/after de composició; pacte motivat/vigència; confirmar/descartar simulats | Helper #1310 → wrapper; maqueta independent | Navegador PASS; persistència absent |
| P5 | Circuits econòmics propis | Missatges de delegació, sense enllaços ni operacions generades | UC112/016/021/023/088 futures → UI | Navegador PASS; integració NO EXECUTADA |
| P6 | Absent | Historial sintètic en memòria | Accions simulades → UI | Navegador PASS; auditoria persistent absent |

La maqueta és `intranet/prototypes/uc130/index.html`, autònoma, amb avís permanent
de dades sintètiques. No està connectada al router ni a cap flag. La confirmació
només canvia objectes JavaScript de demostració i NO satisfà D130-11 persistent.

## Components i procedència

- `Uc130GroupProposalPreview.php` i el seu test: còpia selectiva literal de #1310;
  blob del helper `f32c4aecc0dd961561964f4c655601f62d693a8f`. No calcula tarifes.
- `Uc130MembershipProposalPreview.php`: nou wrapper sobre aquell helper; manté
  retirats, afegits, imports abans/després i composició efectiva intacta; no aplica.
- `Uc130CommercialEditPolicy.php`: nou consumidor pur de cobertura autoritativa
  futura per tots els ID_INSC i obligacions històriques. Confirmació mínima també
  bloqueja tot; lectura incompleta/incerta = REVIEW; devolució no desbloqueja.
  No concedeix autorització econòmica ni evita una cursa entre sistemes per si sol.
- `Uc130GroupReadRepository.php`: port tipificat sense implementació de dades
  falsament real. No deriva grup de `IDPAG` o `inscripcions.Grup`.
- `database/schema-candidates/uc130_commercial_groups_mysql8.sql`: proposta
  additiva revisable de sis taules, NO aplicada ni connectada. Exclusivitat activa,
  snapshots membres+preus, pactes personals, esborrany, journal i auditoria.

## Auditoria de procedència i límits

Comparació automatitzada de 7.280 rutes relatives entre `intranet/`,
`codi-drive/intranet-actual/` i `original/intranet/`, amb SHA Git blob per font.
El CSV complet és temporal a work/uc130-intranet-provenance.csv; es reprodueix
amb intranet/scripts/uc130-provenance.py i una ruta de sortida temporal.
15 equivalents idèntics, 62 deltes, 359 sense equivalent i 6.844 pendents
de promoció/revisió. No és una promoció de 7.280 fitxers.
Igualtat de bytes només acredita procedència; qualsevol delta queda pendent
de revisió semàntica. No s'ha copiat el monòlit ni carpetes completes.

Sessió real: `inc/comprovarSessio.php`, `SifUc004SessionContext` lliga principal
autenticat i principal serialitzat d'Intranet. `consultaRolsUsuari()` llegeix
`usuaris.ROLS`, `cnsNomRol` resol `rols.ID → ROL`; l'ACL d'apartat existent
requereix configuració real. Cap rol numèric ni nova ACL s'ha inventat.
Les rutes de consulta/pagament legacy i les taules `respGrups`/`inscripcions`
no acrediten l'agregat comercial. No s'ha inspeccionat BD física ni hosting.

## Bloquejos per a la connexió real

1. Revisar propietari/BD del model proposat; identificar company_reference i
   source_system canònics, retenció, grants append-only i motors reals. No usar
   cap taula candidata abans de revisió i autorització de DDL.
2. Implementar lector/ACL de grup i empresa amb rols frescos Secretaria/Gestió,
   permisos d'apartat i CSRF; avui només hi ha el port. No hi ha endpoint nou.
3. Acoblar UC091 per edició, pactes vigents i UC107 per places/elegibilitat,
   conservant la matrícula acadèmica si falla l'adscripció comercial.
4. Lector SIF exhaustiu per obligacions actuals i històriques, i protocol compartit
   de fencing/conciliació amb cobrament concurrent. Una lectura remota abans de
   COMMIT no demostra absència de cursa. Sense això confirmar ha de fallar tancat.
5. Implementar coordinador i repositori transaccional únics: locks de grup i
   adscripció, versions, hash canònic, requestId, journal, rollback i recuperació.
   El fitxer SQL no és aquest coordinador. No afirmar atomicitat distribuïda.
6. Adaptadors econòmics de les PR propietàries; cap UPDATE A_PAGAR, CHARGE,
   factura, IDPAG, DS_ORDER o allocation. Correcció postcobrament:
   **PENDENT VALIDACIÓ FISCAL**.

## Proves i evidències

`node --check` del script extret i del runner: PASS.
`UC130_PLAYWRIGHT_MODULE=/opt/codex/cua_node/lib/node_modules/playwright-core node intranet/tests/uc130_prototype_browser_test.cjs`:
17 comprovacions PASS, 0 FAIL, 0 errors JS; Chromium local, contingut HTML carregat
directament amb setContent. Cobreix total 280, bloqueig parcial/REVIEW, PENDING,
derivació econòmica, afegir/descartar, alta d'1 membre, escapament HTML, pacte
75,01, confirmació simulada, historial i amplada mòbil. No és HTTP autenticat.
El primer intent Chromium dins el sandbox va fallar per restricció de procés;
l'URL file va ser bloquejada. Prova final amb contingut local directe PASS.
Un defecte del handler de clic que reinicialitzava formularis abans del submit
s'ha reproduït i corregit; runner final PASS.

PHP CLI absent: lint i els dos runners PHP **NO EXECUTATS en aquest entorn**.
Els 28 PASS històrics de #1310 no es reclamen com a execució d'aquesta branca.
MySQL8 (incloses dues connexions), esquema SQL, locks/carreres, sessió/ACL/CSRF,
HTTP de backend, WEB→PAY/SIF, hosting, Redsys, SMTP i AEAT: **NO EXECUTATS**.
Les 17 proves finals UC107 ajornades no s'han executat ni reprogramat.

GI-01..GI-54 continuen **NO EXECUTATS com a acceptació integrada**. Els 17 PASS
de maqueta i tests purs preparats no eleven GI47..54 a PASS real: falta lector
SIF, POST backend i coordinació del primer cobrament concurrent. Regressions
UC091/107/118/112/016/021/023/088/006 NO EXECUTADES; cap fitxer propietari canviat.

DOCUMENTAT: sí. IMPLEMENTAT: components independents i maqueta en branca.
PROVAT: només navegador sintètic i sintaxi JS. VERIFICAT entorn: no.
DESPLEGAT: no. **UC-130 global INCOMPLETA; NO-GO operatiu.**


## Continuació 24/10/2026 — guard PENDING, cobertura completa i model candidat

**Tall d'aquesta continuació:** main `175bb506144a2b13223f310a83e5a79e8eb4536f`; PR #1315 segueix DRAFT i cap canvi a main o als fronts propietaris. La PR documental #1301 i #1310 continuen separades, sense assumir cap merge. La DEC-UC130-...-04 obliga a bloqueig preventiu en intents PENDING no conciliats: PENDING **no és** CONFIRMED.

1. **Error corregit:** el guard `Uc130CommercialEditPolicy::evaluate` anterior retornava `EDITABLE` amb PENDING mentre l'editor podia entrar en carrera amb una resposta bancària. Ara retorna **REVIEW**, `can_edit=false`, HTTP candidat 503 i motiu tipificat `PAYMENT_ATTEMPT_PENDING`. Cobrament CONFIRMED (encara parcial) manté **LOCKED** 409, fins i tot combinat amb un intent pendent; el guard no autoritza operacions econòmiques.
2. **Maqueta P0–P6:** també deshabilita Afegir/editar/confirmar en escenari PENDING i indica **REVIEW preventiu, no cobrament confirmat**. Prova de navegador actualitzada per exigir la deshabilitació i continuar el recorregut sintètic en escenari sense cobrament; **Chromium NO REEXECUTAT** en aquesta continuació.
3. **Nou `Uc130FiscalCoverageScope.php`:** uneix IDs de membres **efectius, proposats i històrics**, elimina duplicats i ordena, exigeix confirmació explícita que l'historial es va carregar complet, rebutja entrades de navegador/tipus inconsistents i límit excessiu. És **component pur** per alimentar un futur lector SIF; no llegeix SIF, no autentica, ni pot assegurar per si sol que els repositoris aportin tots els ID_INSC.
4. **SQL candidat:** a `uc130_membership`, la columna generada `active_enrollment_id` queda situada **després** de `ended_at`, a la qual fa referència. Només s'ha revisat estàticament la definició. **Cap DDL executada; MySQL 8 NO PROVAT**.
5. **Proves natives locals:** PHP 8.4.24 `php -l` del guard i dels dos fitxers nous **PASS**; `uc130_fiscal_coverage_scope_test.php` **12/12 PASS** (unions, eliminats, propostes, històric incomplet, IDs invàlids i límits); guard PENDING/CONFIRMED/NONE/POST amb **4 grups d'asserccions PASS** usant `-d zend.assertions=1 -d assert.exception=1`. Per aquests fitxers, `git hash-object` local correspon als SHA GitHub: guard `b8110819a59f6f06893b2ceb5b06b6481223636b`, scope `4eaa8b271db03f146899dd9af9204b239ca0308f`, test `c6cd3a79e5ba85920f1cd511b95a6a53936c3d84`.
6. **Límit de la verificació:** el runner complet `uc130_commercial_policy_test.php`, l'HTML Chromium real, MySQL/DDL, HTTP/auth/CSRF, SIF i GI-01..GI-54 **no s'han reexecutat com a suite completa** aquí. La resta d'evidències de la PR original mantenen el seu estat de tall, no es reetiqueten com a PASS noves.

**Segueixen bloquejant l'alta operativa:** adaptador autoritatiu real de cobertura fiscal exhaustiva amb identificadors històrics, control de concurrència/fencing amb PAY/SIF, model aprovat i desplegat en la BD comercial, ACL/CSRF servidor i coordinador de commit únic de membres+preus. Cap resultat d'aquests helpers autoritza per si mateix un COMMIT comercial, un pagament o un desbloqueig per devolució.
