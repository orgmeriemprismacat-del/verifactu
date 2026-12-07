# UC-058 — Integració a main del codi completat (27/10/2026)

**PR fusionada:** [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331).  
**Commit efectiu de merge a main:** `076bb4347e4a77bbe6ba485d1979fa9b9b08c9e5`.  
**Branca font:** `integration/uc002-023-047-058-postcommit-20261026` (fusionada).  
**Decisió d'autorització:** [DEC-UC058-INTEGRACIO-MAIN-2026-10-27-01](../../../00-control/01-governanca/DEC-UC058-INTEGRACIO-MAIN-2026-10-27-01.md), segons l'encàrrec exprés «REVISA SI EL CODI ESTÀ IMPLEMENTAT COMPLET. SI HO ESTÀ INTEGRA-HO AMB EL MAIN».

## Resultat verificat després del merge

- La PR figura **CLOSED/MERGED**, no OPEN/DRAFT, i `main` apunta al commit de fusió indicat en el tall de comprovació.
- El recorregut UC-002/023/047/058 aprovat queda integrat: cobrament únic ja confirmat, resum versionat UC-047, cua manual UC-058, recuperació per l'UUID_PAYMENT original, transport i consulta sense segon worker ni segon emissor fiscal.
- El ledger d'outbox manté l'error PDO silenciós com a fallada (mai una absència fictícia) i rebutja dues o més files amb la mateixa clau idempotent, preservant el contracte compartit de UC-111.
- El manifest PAY de main és **1.244 SIF + 135 WEB + 729 WEB-runtime = 2.108 rutes**, 0 duplicats i 0 rutes físiques absents en l'arbre recursiu reconciliat. La unió no elimina els fitxers de UC-111 ni UC-078 integrats simultàniament.
- El gate `sif/tests/run-uc058-implementation-offline.php` declara **21 scripts**, tots presents. El registre de decisions conté un sol bloc de DEC-UC058-INTEGRACIO-MAIN i no repeteix seccions UC-074/086.

## Estats que no s'han d'equiparar

**Codi versionat i integrat a main: SÍ** en el perímetre aprovat. **Proves de les 21 suites íntegres sobre HEAD final: NO EXECUTADES.** Les sortides anteriors de 76 assercions PHP corresponen a subconjunts acotats, no a aquest nou commit. Els checks remots del tall eren `failure` amb zero passos de runner visibles; no es poden qualificar de PASS ni d'error de codi provat sense logs.

**MySQL8, concurrència, HTTP/HMAC, QA SMTP, builder PAY, PRE/PROD, Redsys, AEAT i E2E conjunt: NO VALIDATS en aquest tall; validació ajornada [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).** `503/410`, opt-ins OFF i fences de seguretat intactes: no s'ha executat cap DDL, FTP, enviament, cobrament, reintent de `SENDING` ni activació de serveis. La publicació de codi no implica GO de desplegament.

L'històric a [2026-10-27-tall-final-implementacio-i-gates.md](2026-10-27-tall-final-implementacio-i-gates.md) descriu la candidata **abans de la fusió**; queda superat només en l'estat OPEN/DRAFT/NO-GO d'integració de codi, no en els pendents de proves/entorn.
