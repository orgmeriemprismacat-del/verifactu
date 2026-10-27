# UC-086 · Integració autoritzada a main

26/10/2026. **DEC-UC086-INTEGRACIO-MAIN-2026-10-26-02**: la responsable indica
«doncs integrala» després de confirmar que el treball encara era local.
L'encàrrec autoritza la PR i fusió ordinària de codi; el desplegament és separat.

## Procedència i reconciliació

El treball validat del dossier 08 es versiona a `819af725a`, sobre
`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. La candidata
`integration/uc086-audit-complete-20261026` incorpora el main actual
`6ca587229bba883bce046d07763b47e9e1631524`, incloent les integracions UC-077,
UC-044 i UC-013. Els seus canvis de negoci, decisions i dependències es conserven.

Hi havia deu paths compartits. S'han resolt tres conflictes de text:
índex documental (es conserven les entrades de totes dues UC), API USOC
(es conserva el control d'operació CANCELLATION i la resposta NOT_FOUND, amb
terminal abans d'alliberar-la) i fixtures de cancel·lació (atribució correcta,
identificador fiscal admès i recompte del generador documental específic).
La resta de fitxers s'han reconciliat additivament, incloent els controls
postcobrament i les validacions de text d'USOC incorporats a main.

La PR històrica [#927](https://github.com/orgmeriemprismacat-del/verifactu/pull/927)
continua draft/divergent, head `1753c435c067dd1785e5679d4e4717f8e1a0bbf1`.
Aquesta integració aplica el treball canònic provat d'aquesta tasca; no fusiona
la branca antiga en bloc, no la tanca i no afirma haver promocionat els seus
components addicionals de consulta/API o totes les seves dependències.

## Nou consumidor de canvi de curs USOC

La fusió UC-013 [#1341](https://github.com/orgmeriemprismacat-del/verifactu/pull/1341)
ha connectat `UsocCourseChangeServiceFactory` i l'executor a l'API. **SUPERADA PER
aquesta reconciliació** la fotografia d'inactivitat d'aquest servei al dossier 08.

Les accions de canvi de curs inicien l'intent amb identitat HMAC abans del rol i
la validació; les consultes no alliberen el resultat sense terminal. L'execució
consumeix aquell mateix intent amb frontera INDEPENDENT_COMMITS i conserva locks,
aprovacions UC-074/UC-005, checkpoints, recuperació i rols/gates existents.
Cada compensació de pagador té LINK_COMPENSATION; moviment de compensació, traspàs
i procedència comparteixen la transacció amb el terminal. Si falla, es reverteix
aquell moviment; els documents fiscals anteriors es conserven i el procés entra
en revisió. Si només falla el terminal general, el checkpoint COMPLETED permet
recuperar el resultat sense tornar a emetre documents ni diners.

`NovicePromotionRootRefundExecutionService` continua sense caller operatiu.
L'inventari de 66 entrades conserva els hashes actualitzats i inclou les crides
a la nova factory al detector; no s'elimina ni es desactiva el control estàtic.

## Manifest i regressions

La comparació amb el main nou detecta nou fonts existents sense declaració PAY:
les migracions de prelude WEB/outbox, manteniment de relacions i traspàs USOC;
l'API de manteniment de relacions; el contracte, repositori i tres serveis
FactRelation. S'afegeixen al manifest amb els bytes de main intactes.
No s'aplica cap DDL ni es construeix un paquet. La paritat diferencia el defecte
observat a main de la candidata completa; no atribueix un PASS retroactiu al main.

Cinc regressions noves comproven compensacions/reús, rollback de diners amb
fiscal anterior conservat, fallada del terminal general i recuperació,
REQUESTED no disponible i denegacions HTTP/NOT_FOUND. S'hi afegeixen els 17 tests
existents de l'executor actual UC-013 i la nova validació de text incorporada al
servei de cancel·lació. Les fixtures fiscals són sintètiques, no aprovacions reals.

El workflow `payment-audit-uc086.yml` executa la selecció UC-086 amb MySQL 8.4,
HTTP local, CLI, unitàries, inventari i composició. Necessita els esquemes
prescindibles `sif_test_uc086` i `sif_legacy_test`; aquest últim és el contracte
explícit de les fixtures UC-013. La primera passada sense aquesta configuració
es conserva com a diagnòstic; la reexecució configurada és l'evidència vigent.

**Validació de l'arbre reconciliat:** 43 unitàries + 242 mètodes del runner
MySQL/HTTP/CLI/contractes = 285 mètodes diferents correctes. Inclou 5 regressions
noves d'auditoria de canvi de curs, 17 tests de l'executor UC-013 i el test nou de
validació de text de cancel·lació incorporat a main. 123 PHP modificats/nous amb
sintaxi correcta; 22 controls de composició i 30 dependències de release correctes.
Inventari 66/66 i paritat de la candidata correctes. Els tests purs UC-013 també
passen. PHP 8.4.27 / MySQL 8.4.13; 113 migracions existents en BD de test efímera,
cap trigger de fallada pendent.

[Evidència de reconciliació, logs versionats i hashes](evidencia-integracio-main-2026-10-26.json).
Aquests resultats són locals; CI remot i integració efectiva es consulten a la PR.

## Frontera de lliurament

La fusió es demana a GitHub amb el SHA de capçalera esperat i sense bypass de
proteccions. La PR i el merge SHA acrediten la integració efectiva; el codi de la
candidata i la prova local no es presenten com a resultat de CI remot.

Cap nova regla fiscal ni canvi de flags, permisos, SMTP, Redsys/AEAT reals,
hosting o desplegament. El dossier 08 i la seva evidència es conserven com a tall
anterior; aquest dossier regeix la reconciliació amb el main nou.

## Publicació i resultat remot

[PR #1342](https://github.com/orgmeriemprismacat-del/verifactu/pull/1342), codi
publicat a `4e76cc791cf7ec5043d1d6b5337c1472bccf6f71`, fusionable sobre el main
reconciliat. Actions marca failure al run UC086 `40399133197`, job
`121839985484`; la lectura de passos retorna `[]` i el log retorna 404/BlobNotFound.
No hi ha evidència de passos de prova executats ni s'atribueix un PASS remot.
[Resposta remota resumida](../../05-proves-i-evidencies/UC-086/2026-10-26-integracio-main/ci-remot.json).
La lectura de main informa `protected=false` i cap status check requerit;
l'endpoint administratiu de protecció no és accessible a la integració (403).
No s'ha alterat cap protecció ni workflow existent per permetre la fusió.

S'aplica l'autorització expressa de la responsable amb les 285 proves locals
correctes i els límits de CI documentats. El resultat efectiu i el SHA de fusió
es comproven a la mateixa PR després de la petició ordinària de merge.
