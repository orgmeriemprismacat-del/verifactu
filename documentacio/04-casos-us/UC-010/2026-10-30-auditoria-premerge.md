# UC-010 — Auditoria prèvia a la integració (30/10/2026)

**Objectiu:** revisar la candidata PR #873 després de la consolidació de governança i establir-ne l'estat real, separant merge de desplegament/migració.

**Fonts fixades:** main bb95be488c51ab96be01252af434f083fad696b6; PR #873 head auditat 0c16ac18418b82fd75de70ac79a81a9c269fec40 (més el commit documental de tancament); PR de migració #1410 head 76061595d66387fed6041427ac7b5bb67ebd7620; AGENTS.md; DEC-GOV-2026-10-11-01; DEC-GOV-UC-DEV-2026-10-16-01; README i fitxa UC; executables i proves canònics.

## Troballes reproduïdes i corregides abans del merge

| Núm. | Defecte | Correcció |
|---|---|---|
| 1 | Un readback d'una altra versió podia alliberar el bloqueig d'una declaració ja confirmada però no conciliada. | La UI requereix mateix UUID_VERSION i mateix UUID_DECLARATION confirmats; les consultes sense aquell registre no permeten una altra mutació. |
| 2 | Un refresc de runtime/llista podia alliberar una activació sense mostrar l'entrada de journal confirmada. | La UI exigeix UUID_VERSION i UUID_ACTIVATION de l'ACK a la consulta del journal. |
| 3 | El runner pur UC-010 carregava les classes de tests PDO sense registrar l'autoloader Prisma\\Sif, exposant-se a Class not found. | Es carrega l'autoload de SIF abans de les classes i un test estàtic assegura el bootstrap. |
| 4 | El workflow comprovava la sintaxi de l'antiga còpia codi-drive però no de la intranet consumidora. | Comprovacions PHP i Node redirigides a les fonts canòniques intranet/; contracte nou de CI. |
| 5 | El PDO sintètic convertia null en HY000 i no exercitava realment el cas SQLSTATE null. | Fixture corregida per representar null explícitament, i nova prova positiva per a 02000 sense files; regressió nativa passada. |

Les dues regressions de la UI es reproduïren negatives sobre el codi precedent i passen després del canvi. S'han preservat els guards d'idempotència, les rutes de recuperació i els contractes del backend.

## Verificació real realitzada

- **PHP 8.4.24 natiu sobre fonts exactes de GitHub:** 45/45 casos de persistència i 15/15 de snapshots/backup, total **60 PASS, 0 FAIL**, en PDO sintètic i fitxers temporals sintètics. 19 fitxers PHP locals sotmesos a lint, 0 fallades. Els blobs dels repositoris, guards i classes de prova es confrontaren amb GitHub.
- **JS del panell en V8 aïllat:** **68 PASS, 0 FAIL** amb DOM/fetch sintètics; NO és node --test natiu ni un navegador/HTTP real.
- **Rebut ancorat al codi:** [2026-10-30-auditoria-premerge-60php-68v8.json](../../05-proves-i-evidencies/UC-010/2026-10-30-auditoria-premerge-60php-68v8.json).
- **Cobertura de CI versionada:** runner PHP pur amb autoload i dues suites, steps PHP específics, comprovació Node del panell i sintaxi del consumidor canònic, suite selectiva MySQL TEST.
- **CI remota:** workflow de GitHub Actions associat a aquesta revisió encara amb failure i zero steps executats (run 40982369913, job 123825232165). Incidència #235. No s'infereix cap PASS ni cap fallada funcional executada.
- **Revisió formal:** cap aprovació registrada a GitHub al tall auditat.
- **MySQL8, locks reals, integració del servei complet, HTTP/HMAC, hosting:** no verificats en aquesta auditoria. El test de dues connexions de backup està versionat però no executat. La manca d'aquesta QA no equival automàticament a manca de codi segons DEC-GOV-UC-DEV-2026-10-16-01.

## Dependències i delimitació

- La PR #873 té zero commits per darrere de main al contrast i no modifica cap SQL SIF ni MigrationRunner.
- Els fitxers canviats a #873 no se solapen amb #1410 al tall de comparació auditat.
- La PR #1410 acredita prefix original 1–37 només en laboratoris aïllats; 51 SQL resten pendents de qualificació; el pas38 requereix decisió sobre un CHECK. Ni aquest fet ni el merge del codi UC-010 autoritzen migrar a DEV/PROD o activar el SIF.
- L'activació del SIF resta desactivada per defecte, amb preflight, permisos i controls independents.

## Dictamen

**DESENVOLUPAMENT EN CANDIDATA:** revisat i corregit en l'abast de governança (launch, consulta, candidata, declaració, preflight, activació, traces, idempotència i recuperació); cap defecte nou reproduït pendent després de les correccions d'aquesta auditoria.

**GO TÈCNIC CONDICIONAT PER A UNA INTEGRACIÓ NOMÉS DE CODI:** la PR és candidata a fusionar a main si la responsable aprova expressament el merge i decideix com tractar l'absència de CI verda i de QA MySQL/HTTP en aquesta fase. No s'ha pogut llegir la configuració de branch protection (permís GitHub 403), per tant no es garanteix que GitHub permeti el merge sense checks.

**NO-GO PER A ACTIVACIÓ, MIGRACIÓ O DESPLEGAMENT REAL:** sense acreditar els guards de migració/entorn i les proves materials.

**Estats:** DOCUMENTAT sí; IMPLEMENTAT a PR sí; PROVAT 60 PHP natius acotats + 68 V8 simulats; VERIFICAT MySQL/hosting no; INTEGRAT a main no; DESPLEGAT no.

Aquest dictamen no és autorització automàtica de merge ni reclassifica una PR oberta com a desenvolupament canònic integrat.
