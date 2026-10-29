> **SUPERADA PER la decisió expressa del 17/10/2026:** el contracte funcional original `Moodle.username → WEB.inscripcions.USUARI` és **l'autorització acadèmica automàtica vigent**, no una pista que Secretaria hagi de transformar en `VERIFIED` manual. [DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02](../../../00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md) i [UC106/34](34-identificacio-automatica-original-2026-10-17.md). La inferència de vinculació administrativa que consta més avall és **DESCARTADA**, però es conserven els SHAs i advertiments sobre col·lisions numèriques i l'antic cast float com a evidència històrica.

# UC-106/29 · Identificació original Moodle–WEB: què estava implementat i què queda per governar

**Revalidació independent:** 2026-10-17, `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`. **Propietari del lot de codi restant:** [PR #1082](https://github.com/orgmeriemprismacat-del/verifactu/pull/1082). Aquesta auditoria **no aprova cap decisió nova**, no canvia el procés de matrícula i no executa SQL ni desplegaments. Referència obligatòria: `AGENTS.md` i `00-control/01-governanca/registre-decisions.md`.

## Prova positiva: la identificació històrica sí existia

| Font revisada | Blob Git | Evidència exacta |
| --- | --- | --- |
| `original/intranet-alumne/inc/comprovarSessio.php` | `26a4ea1a1cbb6594376dca0ca4110261cdd03bb8` | Valida `isloggedin()` de Moodle. Obté `$USER->username`, `$USER->id`, nom/email i construeix un `Usuari` en sessió; també admet la via amb objectes PHP serialitzats del llegat. |
| `original/intranet-alumne/IntranetAlumne.php` | `cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4` | `mostrarTableCurosNoAcabats()`/acabats llegeixen `$this->usuari->getUsuari()->get()` i busquen a `inscripcions` amb `WHERE i.USUARI = ? AND i.USUARI != 0`. El paràmetre antic es vincula com `bind_param('d', $user)`; no és un control explícit d'ID Moodle. |
| `original/web/ajax/enviarInscripcio.php` | `2c730d9193ff36b698d341e329a8f77273e3f089` | L'alta desa `inscripcions.USUARI` calculant els dígits de `DNI` amb `preg_replace('~[^0-9]+~', '', $documentacioBD)`. |
| `original/intranet-alumne/js/meus-cursos.js` | `3e836b1d944dac34d5dc949d11177c941973c704` | Clic del botó `payInsc` envia `tipusInsc` i `idPag` a l'endpoint llegat de pagament. |
| `original/intranet-alumne/ajax/cursos/obtenirUrlPagament.php` | `7978b6f12bfe112e2d2c9a30cce97f368e5ae609` | Rep `idPag` del GET i delega a `IntranetAlumne::obtenirUrlPagament`; només hereta la sessió/objecte, sense revalidació del titular per a aquest IDPAG. |

**Contrast amb `codi-drive`:** `codi-drive/intranet-alumne-actual/inc/comprovarSessio.php` és byte-idèntic al blob original `26a4ea1a...`; el monòlit `codi-drive/intranet-alumne-actual/IntranetAlumne.php` (blob `34627ef82f2502aeb47eaad95314cb43f5fe1e77`) és diferent globalment, però les consultes `USUARI = ?`, l'ús del username i la funció `obtenirUrlPagament` tenen la mateixa semàntica revisada. **Diferent d'original no implica incorrecte**.

Aquesta correspondència explica **com funcionava efectivament el portal** per comptes Moodle amb username compatible amb `USUARI`. No és una funcionalitat absent que calgui dissenyar de zero. **SUPERADA PER aquesta evidència** qualsevol descripció imprecisa d'UC106 com si el llegat no identifiqués el titular dels cursos.

## Què NO queda acreditat per aquell algoritme

- Identificar un `username` autenticat **no prova** per si sol que el `Moodle.user.id` estable sigui titular de cada registre acadèmic WEB quan `USUARI` s'ha obtingut dels dígits del document. Documents diferents poden compartir dígits, zeros inicials o transliteracions; comptes amb username alfanumèric poden no encaixar.
- `bind_param('d', $user)` permetia coerció numèrica del username; el codi llegat no autoritzava el generador de token a partir d'un nou SELECT per titular i IDPAG en aquell mateix endpoint.
- Les consultes de `mdl_user` i `mdl_user_enrolments` a l'original s'empren per funcions acadèmiques, però no mostren, en aquest recorregut, una prova auditada amb identificador de matrícula/IDPAG i verificador de la correspondència.
- Un `CourseCheckoutToken` v1 que ja s'hagués emès no queda automàticament revocat en canviar un vincle, sinó que continua sotmès al seu TTL i a les comprovacions econòmiques. No s'atribueix una revocació instantània inexistent.

Això justifica conservar el nou `web/inc/Uc106VerifiedCampusAccess.php` **ja integrat a main** (PR #1048), que exigeix `MOODLE_ORIGIN + MOODLE_USER_ID + ENROLLMENT_ID + IDPAG_SNAPSHOT + WEB_OWNER_SNAPSHOT` amb estat `VERIFIED`. **No** restaurar un `WHERE USUARI = Moodle.username` com a autorització alternativa per pagar ni fer `INSERT ... SELECT`/backfill inferit.

## Decisions: separació sense inventar aprovacions

**Ja determinat pel codi original (no és una decisió funcional pendent):** autenticació Moodle vigent, consulta de cursos per username de Moodle equivalent a `inscripcions.USUARI`, i tres vies de recuperar el pagament d'una matrícula existent (RAT-UC106). La matrícula i IDPAG persistents (DEC-UC106) també ja estan aprovats al registre.

**Encara pendent per al NOU procediment de verificació individual, no pel funcionament històric:** `PROP-UC106-IDENTITAT-2026-10-17-01` està `PROPOSADA/PENDENT VALIDACIÓ` al registre de decisions. Cal acordar qui pot acreditar/revocar una vinculació concreta, amb quin comprovant intern opac, custòdia, resolució d'identitats ambigües, traça de reassignació i possibles revocacions dels tokens de PAY ja emesos. **El codi original no especifica aquestes garanties noves**, però sí el mecanisme històric. No s'ha de declarar una norma aprovada per simple existència d'un `getUsuari()` o d'un join.

**Recomanació d'operació segura, pendent d'autorització i dades:** aprofitar la correspondència llegat com a **pista per a revisió humana, mai autorització automàtica**, comprovar expedient i Moodle ID original de forma autoritzada, establir evidència privada i només aleshores crear el `VERIFIED`. Comprovar WEB i Moodle per separat, sense assumir que comparteixin servidor/BD.

## Estat de consolidació / prova

- #1054 i #1055: ja integrades a main; les dues pantalles i el consumidor PAY segur continuen sent les vies canòniques, no els generadors CBC llegats.
- #1082: guard GET/401/405/503 i recuperació davant helper PHP absent o malmès, amb proves offline i docs; **la seva integració a main s'ha de verificar independentment del dossier**.
- #996 (bloqueig de cobrament d'oferta documental) i #1019 (estat bancari) pertanyen a altres PR obertes: no reinterpretar-les com absència total de l'UC106 ni fer un merge no auditat dels seus altres fluxos.
- **Prova actual:** revisió estàtica de fonts originals i codi-drive amb SHA, més les regressions locals específiques documentades a [UC106/28](18-reauditoria-postmerge-2026-10-17.md). **NO EXECUTAT:** verificació del hosting, dades reals, MySQL, grants, Alta de vinculacions, SMTP, TPV/SIF, E2E. Proves finals ajornades es mantenen ajornades.

**Conclusió:** funcionalitat històrica d'identificació = **EXISTENT**; equivalència demostrada compte Moodle estable ↔ matrícula WEB amb evidència/verificador = **NO DEMOSTRADA PEL LLEGAT**; procediment operatiu nou = **PROPOSTA PENDENT**, no un requisit tècnic sense explicació. No modificar `original/`, `codi-drive/` ni dades reals.
