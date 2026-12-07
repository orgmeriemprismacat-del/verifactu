# Proves i estat real — 24/10/2026

Base auditada `175bb506144a2b13223f310a83e5a79e8eb4536f`; PHP CLI 8.4.27 en la imatge local preparada durant onboarding, zona Europe/Madrid. Execucions des de l'arrel del checkout. Només proves sense BD real i lectures de fitxers; no s'ha fet cap migració, enviament SMTP/Moodle/AEAT/Redsys, canvi de flag operatiu o desplegament en aquest encàrrec.

## Execucions completades

| Ordre | Resultat | Què demostra / límit |
| --- | --- | --- |
| `php intranet/tests/test-business-method-source-inventory.php` | **PASS — 22/22, exit 0** | Extractor amb casos adversaris i els cinc mètodes complets de les tres fonts. Ni include ni execució dels monòlits auditats. |
| `php intranet/tools/business-method-audit/inventory.php` | **PASS — exit 0** | 3 fitxers llegits, graf de helpers resolt, consultes de diccionari resoltes i inline inventariat. Genera JSON vàlid; no és una prova de comportament de negoci. |
| `bash intranet/tests/run-uc001-retired-methods.sh` | **PASS — exit 0** | Lint dels 4 PHP del runner; **80/80** casos amb les classes canòniques completes; **6/6** casos GET/POST/PUT dels dos tombstones. Flags de test només dins subprocessos, cap configuració operativa modificada. No HTTP servidor ni BD. |
| `php sif/tests/run-cancellation-no-fiscal-effect-pure.php` | **PASS — 18/18, exit 0** | Guards fiscals i decisió de baixa; rebutja evidència insuficient amb fixtures. No prova productor #1313 ni baixa completa. |
| `php sif/tests/run-course-change-consolidation-pure.php` | **PASS — 20/20, exit 0** | Plans purs, idempotència i status amb PDO simulat/SELECT; no una execució acadèmica o monetària real. |
| `php sif/tests/run-uc027-runtime-no-effect-wiring.php` | **PASS — 6/6, exit 0** | Contracte estàtic de wiring del guard abans del refund; no prova TOCTOU ni MySQL. |
| `php sif/tests/run-uc027-rectification-wiring.php` | **PASS — 10/10, exit 0** | Contracte estàtic d'evidència R i original; no acredita emissió ni recuperació real. |
| `php -l` dels 3 fitxers PHP nous | **PASS — 3/3** | Sintaxi de l'eina i el seu test. |

Els logs d'aquestes execucions es conserven a [evidencia-local.log](evidencia-local.log). No s'han arrossegat recomptes històrics del repositori com si fossin resultats d'aquest tall. L'extractor va detectar inicialment funcions internes `cmpDni` com a noms ambigus; s'ha corregit perquè segueixi els límits del mètode exterior i s'ha afegit regressió de funcions internes repetides. Els resultats anteriors són de la versió corregida.

## FAIL i NO-GO diferenciats

**FAIL de prerequisit estàtic d'integració:** manca a C el caller AJAX de baixa/canvi i els seus recursos JS, malgrat que la pàgina els referencia. La matriu `PRESENT/ABSENT` concreta les rutes i SHA. No és una fallada del nou extractor ni una prova d'HTTP real; impedeix declarar el canal complet.

**FAIL d'accés API:** `gh api repos/orgmeriemprismacat-del/verifactu/pulls ...` retorna `403 Forbidden` del proxy; no es pot fer inventari global d'OPEN ni crear una PR per aquesta API amb la configuració disponible. Git HTTPS sí permet llegir refs/commits. No confondre ref existent amb PR oberta o integrada. La publicació de branca/PR es documenta separadament després de l'intent real.

**Defectes detectats per lectura, NO EXECUTATS com a incidència de BD:** `OBS`/`INSCRIT` versus `OBSERVACIONS`/`INSC CURS` en projecció/finalització de canvi; GROUP BY IDPAG amb camps no agregats; numeració R màxim+1 sense lock; correu `send()` no comprovat; retorn parcial sense liquidar tot l'import. No s'ha canviat ni relaxat MySQL/SQL mode per fer-los passar. El codi rere els throw 410 no s'ha executat.

**Tests funcionals executats amb resultat FAIL en aquest lot:** 0 entre les suites indicades. Això no converteix els prerequisits anteriors en PASS ni invalida les incidències de baseline observades en altres treballs.

## NO EXECUTAT / proves d'entorn ajornades

| Àmbit | Estat i prerequisite |
| --- | --- |
| Cinc mètodes O/D amb DB real | **NO EXECUTAT** deliberadament: writers no atòmics i efectes Moodle/SMTP. No cal executar-los contra serveis per provar-ne la lectura estàtica. |
| Suite MySQL de SIF i migracions | **NO EXECUTAT en aquest encàrrec**; migracions no autoritzades. L'onboarding anterior ja havia identificat un defecte FK de la baseline, no corregit aquí. No repetir aquella suite ni presentar-la verda. |
| Productors #1296/#1313 i adaptador #880 | **NO EXECUTAT com a suite integrada**; s'han llegit els seus commits/diffs. La seva evidència històrica no és PASS d'aquest front. |
| Browser i pantalla completa | **AJORNAT** fins a recursos del canal, contracte de proposta UC-074 i permisos reals reconciliats. Inclou lectura sense edició, doble clic, revocació de rol, errors i privacitat grup/empresa. |
| HTTP backend real + HMAC/nonce + CSRF | **AJORNAT**; no usar actors/rols inventats per habilitar la pantalla. |
| Dues sessions, locks, pèrdua ACK i reintents interhost | **AJORNAT**; font/versionat autoritatius, control TOCTOU i BD descartable autoritzada. |
| Baixa/canvi amb Moodle nou i antic | **AJORNAT**; comprovar mapatge de shortnames/usuaris, matrícules múltiples, error parcial, aula oberta i reintents sense repetir economia. |
| SMTP i destinataris | **AJORNAT**; verificar fonts de tutor/alumne/Secretaria, suppressió correcta i estat de lliurament/reintent; cap correu enviat aquí. |
| Redsys/AEAT/hosting/FTP/PRE/PROD | **NO EXECUTAT**; fora d'autorització. Una R local o refund declarat no és evidència bancària, XML acceptat ni desplegament. |

**Estat global:** auditoria documentada i eina offline comprovada; integració operativa de les pantalles **NO-GO**, amb dependències identificades. Cap autorització de merge, migració, flags o deploy implícita.
