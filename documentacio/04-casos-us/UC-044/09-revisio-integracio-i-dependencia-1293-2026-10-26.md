# UC-044 · Revisió d'integració i dependència #1293 — 26/10/2026

## Resultat de la continuació

La resposta «fes» de la responsable continua la revisió d'integració, la
resolució de #1293 i la comprovació de disponibilitat del hosting indicades
al lliurament anterior. Es manté el contracte grup↔document i l'abast sense
mutacions fiscals/econòmiques. La candidata es prepara per a revisió; cap
activació al hosting ni fusió de les branques històriques es deriva d'aquest canvi.

**#1293 corregit a la candidata:** el planificador compartit conserva la
presència d'un grup absent per SOURCE_ID. Si la mateixa inscripció té també
un grup conegut, retorna `MIXED_SIF_GROUP_EVIDENCE`, sense candidates,
independentment de l'ordre de les files. El writer existent ho rebutja com
`SIF_WEB_ORIGIN_SCOPE_CONFLICT`; l'outbox queda en `REVIEW_REQUIRED`.
Un grup absent per una inscripció diferent i els grups tots absents conserven
el comportament de resolució legacy anterior. No hi ha reparació massiva
ni canvi a l'UUID, la idempotència, els diners o l'origen SIF.

La correcció és un increment de la candidata consolidada, **no una reescriptura
de #930**. La limitació històrica «no implementar dins #930» es respecta:
la PR propietària conserva el seu historial i aquí es revisa el seu candidat
sobre main amb la dependència explícita.

## Coordinació tècnica amb les dependències

- Main reconsultat: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
- #997: OPEN/DRAFT, HEAD `49e38d1521d84c2ed9323e99760f66605958e68d`.
  Els seus cinc paths corresponen al reporting de lease, proves i documentació.
  No modifica `WebSifInvoiceBridgePlanner`; blob idèntic al de main
  `f2fbf7f8abc49144b42f2d922f33ee16c8b11666`.
- Aquesta continuació només modifica el planner compartit i les regressions
  de writer/planner, amplia el runner natiu UC044 i el seu workflow.
  El worker i l'outbox existents s'executen sense substituir-ne la implementació.
  No s'importa ni es declara integrada la correcció de reporting #997.
- Les fonts i regles de #930, el contracte WEB↔SIF, el protocol de decisions i
  AGENTS s'han reconsultat. La nova prova exerceix el worker real de main amb
  un compte dedicat, no un worker competidor.

## Evidència executada i revisió

[Manifest i resultats](../../05-proves-i-evidencies/UC-044/2026-10-26-integration-review.json)
i [log](../../05-proves-i-evidencies/UC-044/2026-10-26-integration-review.log).

**138 PASS, 0 FAIL en el perímetre focal:** 108 PHP offline, 10 JS amb dobles
i 20 MySQL/HTTP natius. Aquests resultats substitueixen el recompte 125 del
lliurament anterior només per al nou arbre de fonts; no se sumen als antics.
Sintaxi dels 26 PHP revisats, JS i workflow YAML: PASS.

El cas de #1293 s'ha **reproduït abans de corregir-lo**: dos tests fallen,
un del planner i un del writer. Després passen tots dos. Les regressions
cobreixen ambdós ordres, NULL i buit, creació absent i vincles PENDING/VERIFIED,
reintents, preservació d'identitat/clau i conservació de la resolució legacy.

Les dues proves natives noves executen l'entrypoint real
`sync-web-invoice-relations.php`, el writer i l'outbox amb permisos restringits:

1. Grup mixt → REVIEW_REQUIRED durable; no autoreintent d'una revisió; recheck
   explícit de fixture → revisió de nou; després de restaurar exclusivament la
   dada sintètica, recuperació amb la mateixa UUID i sense segona factura/vincle.
2. Taula WEB temporalment indisponible dins el contenidor descartable → RETRY
   durable; en recuperar-la, DONE amb el mateix document i clau.

Revisats: denegació abans de persistència, transaccions/rollback, auditoria
obligatòria, bloquejos compartits, hash de preview, idempotència, recuperació
històrica del rebut, ACL/CSRF/HMAC, flags OFF i absència de mutadors fiscals.
Els artefactes de la prova són fixtures; no hi ha canvi a dades reals.

## Suite global: bloqueig de main reproduït

També s'ha intentat `php sif/tests/run-tests.php` amb SIF_ENV=test i MySQL
8.4 local descartable. L'arrencada/migracions passen, però el carregador
s'atura amb **exit 255 abans d'executar les proves**, a
`LegacyUsocCourseChangePricingResolverTest.php:8`. Aquest test requereix:

- `codi-drive/intranet-actual/LegacyUsocCourseChangePricingSourceInterface.php`
- `codi-drive/intranet-actual/LegacyUsocCourseChangePricingResolver.php`

Tots dos paths són absents de main. El test té exactament el mateix blob a
main i a la candidata: `18a4bc9b6b60275af908d7084073c8ede7d43616`.
Per tant **la suite global NO té resultat PASS**. No s'ha saltat el test ni
restaurat una dependència operativa des de l'històric documental per fabricar
un resultat verd. Cal corregir aquest punt al seu front USOC/UC006-013 abans
d'acreditar la suite global.

## Hosting: validació bloquejada per accés

L'estat actual de l'entorn gestionat informa de **zero secrets, variables de
runtime i identitats de sortida configurades**. La política de xarxa només
permet GitHub i repositoris de paquets; els hosts PrisMa no estan autoritzats.
No hi ha sessió de hosting ni connexió de BD autoritzada disponible.

Per executar la validació de destí cal una connexió autoritzada a PAY-DEV i
WEB-DEV, configuració privada de les dues BDs i HMAC, sessió d'operador
Intranet i comprovació DBA dels grants/triggers. Els valors s'han de configurar
pel canal privat de l'entorn, mai enganxar-los a un dossier o log.
La seqüència concreta de rutes, flags, esquemes i permisos és al
[dossier 01](01-manteniment-mapping-web-2026-10-16.md).

**Revisió focal completada i correcció #1293 provada en candidata.**
Integració efectiva pendent dels checks/revisió de la PR; la suite global
està bloquejada pel carregador USOC de main. Hosting i desplegament no verificats.
La manca d'accés no és un resultat satisfactori de validació.


## Publicació i checks d'integració

[PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329),
OPEN/DRAFT, head de codi `b9bda65f582bf6abd08072658ff3dabd9f7ce6a2`.
La PR agrupa la candidata selectiva sobre main i la correcció dependent,
preservant la PR #930 original.

Al head de codi, el workflow UC044
[40272132091](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40272132091)
retorna `failure` als jobs `uc044-offline` (121407017851) i
`uc044-mysql-http` (121407017930). El workflow SIF
[40272132330](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40272132330),
job `sif-tests` (121407017912), també retorna `failure`. El connector de
passos de cadascun dels tres jobs retorna **steps=[]**. Això no acredita cap
execució PHP/Node/MySQL a Actions ni identifica la causa del rebuig d'arrencada.
No es declara un PASS de CI a partir dels PASS locals.

La PR es conserva en esborrany, sense merge ni bypass de comprovacions.
Els eventuals commits posteriors d'evidència només documenten aquest head de
codi; no transformen els resultats dels seus workflows en checks del nou SHA.
