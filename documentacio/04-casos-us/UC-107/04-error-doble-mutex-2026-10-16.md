# UC-107 — Correcció de fallades simultànies del mutex (16/10/2026)

> **RECTIFICACIÓ FUNCIONAL 16/10 — SUPERADA PER** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md): el criteri de duplicat **ja existia al codi original** i és **DNI + CURS + ANY + MES amb `INSC CURS` 0/1** (pagament pendent inclòs). Les mencions antigues «decisió de clau/estats pendent» descriuen un tall obsolet, **no** la situació funcional vigent. Queden pendents el control transaccional dins dels escriptors, la recuperació i la privacitat. **Proves d'entorn, concurrència i E2E: [PENDENTS AL FINAL DE TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), sense executar ara**. Els PASS locals citats són històrics i NO acrediten el nou HEAD.


> **REVALIDACIÓ — SUPERADA PARCIALMENT PER [05](05-mutex-scope-web-2026-10-16.md):** el recompte 95/95 és històric. La nova identitat de lock incorpora l'esquema WEB efectiu i les proves són ara **115/115 PHP PASS**. Es conserva íntegrament el contracte de preservació de l'error original quan també falla `RELEASE_LOCK`.

**Estat: IMPLEMENTAT EN BRANCA, NO INTEGRAT ALS WRITERS · NO-GO.** Aquesta revisió **SUPERA PARCIALMENT** els recomptes i la semàntica d'excepcions del [dossier 03](03-precheck-bescanvi-revalidacio-2026-10-16.md). Les fonts històriques 00/01/02/03 es preserven.

## Tall i fonts

- `main` revalidat: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, 10 commits per davant del `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7` base de #937. No s'han detectat modificacions als dos PHP propis d'aquest increment en el delta de main.
- `AGENTS.md`, registre i protocol de decisions, fitxa/UML UC-107 i documentació UC-106 revisats en passades anteriors. La matrícula vàlida sense pagament no té caducitat acadèmica automàtica segons decisió d'UC-106 documentada a la PR #933; **UC-115 pausada**.
- PR #900 (writers WEB normal/afiliat), #957 i #950 (JS principal), #933 (lector CURS/IDPAG) i #837 (REGAL aparcat) continuen fora de l'abast dels fitxers modificats. No es crea cap implementació competidora.

## Defecte reproduït i canvi executable

Abans, `Uc107EnrollmentMutex::run()` feia `$store->release($name)` en `finally`. Si el callback havia fallat i també fallava l'alliberament del lock, PHP propagava només l'error de neteja i **ocultava la causa inicial**. Exemples: SMTP incert + tall de connexió; commit no confirmat + fallada de RELEASE_LOCK. El resultat no es pot classificar com a èxit ni reintentar-lo cegament.

La PR #937 incorpora en `web/inc/Uc107EnrollmentMutex.php`:

- `Uc107LockCleanupException`, excepció interna específica amb missatge genèric `UC107_UNLOCK_FAILED_AFTER_ERROR`. Conserva la causa inicial a `getPrevious()` i el segon error a `unlockFailure()`.
- Si el callback falla i l'alliberament funciona: es propaga l'error original (sense canviar-ne el tipus).
- Si el callback falla **i** l'alliberament falla: s'eleva l'excepció composta conservant les dues causes per a diagnòstic; **no** es retorna un resultat d'alta.
- Si el callback finalitza però falla l'alliberament, tampoc s'acredita `WRITE_ACKNOWLEDGED`. Si la consulta troba matrícula existent però falla l'alliberament, tampoc es presenta falsament `REVIEW_REQUIRED` com a resposta neta.
- No es registren a l'output públic traces, DNI, IDs o excepcions SQL; els consumidors futurs han de convertir les fallades en resposta genèrica i obrir la conciliació operativa quan correspongui.

**No es modifica** `Uc107MysqliEnrollmentMutexStore.php` ni `GET_LOCK`, `IS_USED_LOCK` i `RELEASE_LOCK` d'aquest tall: la comprovació de propietat, el rebuig a reentrància i el lock opac continuen intactes.

## Canvis i proves

| Fitxer | Abans | Després | Estat |
|---|---|---|---|
| `web/inc/Uc107EnrollmentMutex.php` | blob `de896cb644e470687475fa0e5684c037d44e2177` | `767ad505ca9d98a1fabceb30d054a6f6875b3c96` | Adaptat i provat offline |
| `web/tests/uc107_enrollment_mutex_offline_test.php` | blob `a9404f272e34284672106a456ed411fe26320762` | `9f32f7fedd1ec947bd2aa03cf013123f8e06fc76` | Regressions afegides |
| Altres classes, endpoint/JS, SQL i documents | Sense delta runtime en aquest increment | Sense delta runtime | Estat heretat de #937 |

**Execució real local (PHP CLI 8.4.24, SHA idèntic a GitHub):**
- Lint dels nou PHP de UC-107: **9/9 PASS**.
- 5 suites PHP: **95/95 assercions PASS** = classificador 9 + precheck 16 + mutex 43 + intercalació Fibers 11 + adaptador mysqli simulat 16.
- Noves regressions: error després del commit + unlock fallit, SMTP incert + unlock fallit, propietat perduda + unlock fallit, matrícula ja existent + unlock fallit. Es conserva l'error inicial i l'error de neteja quan tots dos existeixen.
- El JS BES CANVIA no ha canviat: el resultat anterior V8 amb emulació de mòduls (**65 PASS**) resta històric d'un blob verificat, no una nova prova d'aquest commit.

**NO EXECUTAT:** MySQL real (2 sessions i pèrdua de xarxa), PHP amb extensió mysqli real, HTTP/Apache, SMTP, Redsys, worker, AEAT, dades DEV/PRE i E2E. Les proves d'entorn ajornades expressament continuen ajornades. CI GitHub Actions que falla sense passos acreditats no substitueix els runners PHP executats.

## Dependències i tancament

1. **#900:** integrar el mutex amb la mateixa connexió WEB i mantenir-lo des d'abans de reservar IDPAG/enviar SMTP fins al COMMIT; el front també haurà de tractar `Uc107LockCleanupException` com a **estat incert**, no com una autorització de reintentar o de crear una segona matrícula. Comentari de dependència a #900 actualitzat.
2. **Altres canals i UC-018:** només protegits si els seus escriptors adopten el mateix contracte quan sigui procedent. #837 REGAL continua **APARCADA**; no tocar-ne el writer ni inventar noves proves d'entorn.
3. **Decisions pendents:** clau exacta de persona/curs/edició, baixes, reingressos, canvis de curs, permisos i consulta prèvia amb prova de titularitat (#957). No imposar índex únic a `inscripcions.IDPAG` ni avançar l'UC-115 pausada.

**NO-GO fins a integració, decisions i evidències d'entorn.** Cap merge, FTP, desplegament, importació de dades, migració ni activació de flags.
