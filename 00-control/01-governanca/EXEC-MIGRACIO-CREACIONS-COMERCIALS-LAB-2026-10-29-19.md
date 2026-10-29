# EXEC-MIGRACIO-CREACIONS-COMERCIALS-LAB-2026-10-29-19

**Encàrrec vigent ACORDAT; continuació tècnica de #1410.** Font verificable:
instrucció de la responsable «continua fins acabar la migracio» i aprovació
limitada registrada a EXEC17. Aquest document concreta el desenvolupament
additiu següent; no registra una nova aprovació funcional o fiscal.

## Problema i abast

Els onze fitxers originals27–37 són CREATE TABLE IF NOT EXISTS, sense ALTER,
DML o DROP. El runner ordinari existeix però IF NOT EXISTS no demostra
l’equivalència d’una taula preexistent. Completar el mateix guard additiu
per qualificar absència o contracte exacte, abans d’executar o registrar,
i ampliar la modalitat delimitada existent sense substituir el runner,
el lock, el ledger o les migracions immutables.

Només laboratoris aïllats i identificats. Conservar el veto de SQL a DEV i
producció; cap DROP CHECK/TABLE, TRUNCATE, seeds, GRANT/REVOKE, activació,
emissió fiscal, cobrament, SMTP o merge. L’excepció de cinc noms de triggers
15/16/18 d’EXEC17 no s’amplia. Cap backfill comercial a aquestes noves taules:
crear estructura no acredita cobertures, saldos, pagador o rebut verificat.

## Contracte tècnic

- Fonts i SHA originals pinats; selecció original contigua, context privat
  revisat i única via de registre canònica després del postflight complet.
- Cada CREATE qualifica columnes/ordre/defaults/EXTRA/generació, charset i
  col·lació exactes, índexs/unique/visibilitat/prefixos, FK/regles/pares,
  CHECKs/enforcement, engine i absència de triggers desconeguts.
- Comprovar col·lisions dels noms de restricció abans de CREATE i claus
  parentals compatibles. Les referències entre les onze fonts només poden
  previsualitzar-se amb predecessor anterior seleccionat i SHA exacte;
  l’execució requereix postcondicions reals i ledger contigu.
- Absent: CREATE original complet. Exacte: DO0. Divergent: revisió sense
  sobreescriure o intentar corregir dades. No adoptar una taula pel seu nom.
- El37 conserva CHAR(64) ASCII/ascii_bin i la columna generated STORED
  original, amb el CHECK predecessor de tres estats. No relaxar globalment
  les comprovacions UTF8 per admetre aquest cas tipat.
- Represa després de CREATE abans del registre: tornar a qualificar tot el
  contracte; replay no escriu ni registra de nou. Dades/camps/counters i
  ledger preexistents preservats.

El38 següent substitueix chk_withdrawn_auth_state i modifica la columna
ACTIVE_ID_INSC. El DROP CHECK no està autoritzat per EXEC17. El límit38 es
manté rebutjat abans de connectar; no saltar-lo ni marcar-lo aplicat. La seva
proposta i la revisió dels canvis UC090 posteriors són treball de preparació,
amb aplicació separada pendent d’autorització expressa.

## Alternatives i traçabilitat

Es descarten un segon runner, un parser SQL genèric d’adopció i SQL autònom
que descoordini el ledger. Reutilitzar StructureAdditivePrefixGuard i les
inspeccions existents amb catàlegs tancats auditats. Decisions de cada UC i
consumidors s’han de citar en l’informe de revisió, sense inventar drets o
inferir dades a partir d’IDPAG.

Proves: lint i unitats; MySQL8 aïllat absent/exacte/divergent/col·lisions,
FK/charset/generated/CHECK; prefix37 des de snapshot descartable i increment
sobre còpia acreditada, interrupció/replay. Dumps i rebuts amb fingerprints
fora de Git; publicar només agregats. DOCUMENTAT; IMPLEMENTAT/PROVAT segons
fitxers i evidències finals. No VERIFICAT al hosting ni DESPLEGAT.


## Represa sense treball i cost del preflight

L’assaig poblat del tall18 ha acreditat un cost quadràtic: reconstruir tot el
pla abans de comprovar cadascun dels fitxers ja registrats repeteix totes les
validacions d’identitat històrica. La correcció tècnica usa només els booleans
already_registered del pla fresc generat internament sota el mateix lock.
Cada fitxer ja registrat manté el seu assertAfter físic; no prepara INSERT ni
executa DDL. Un pla complet al començament i un altre al final comproven tots
els inputs, dades, target, fonts, perfil i ledger. El final exigeix binding
idèntic i zero fitxers seleccionats pendents. No usar afirmacions del caller
com a prova d’aplicació.

La via dels fitxers pendents conserva íntegrament les reconstruccions del pla,
la relectura del ledger, les comprovacions de fragments i els pre/postflight
abans de cada efecte irreversible i registre. No reduir aquests controls.
Prova nativa SELECT-only: zero-work amb dues revisions completes, postflight
de tots els fitxers, zero DDL/INSERT; revisió incorrecta, desviació del target
al final o error físic durant un skip han de bloquejar. Aquesta optimització
és desenvolupament del contracte de represa, sense autorització d’aplicació
real o modificació de cap regla funcional.


## Perfil de pare observat i proposta següent

El recorregut amb el snapshot real acredita enrollment_fund_movement amb
default utf8mb4_0900_ai_ci i UUID_MOVEMENT explícitament utf8mb4_unicode_ci.
Admetre els dos defaults observats només en aquest pare existent conserva
la compatibilitat de la FK i les dades; el tipus, col·lació explícita i unique
de la clau continuen exactes. No convertir la taula ni generalitzar-ho als
altres pares o a les noves taules. El fracàs del primer assaig i la limitació
de l’oracle sintètic Unicode es conserven; la correcció té proves i SHA propis.

[Set substitucions sobre dos CHECKs, proposta pendent sense autorització](../../documentacio/05-bases-de-dades/MIGRACIO-SIF-PROPOSTA-TRANSICIONS-CHECK-2026-10-29.md).
Aquest document no n’aprova l’execució. Els defectes UC090 d’allowlist i
capacitat de camp s’hi identifiquen separadament; l’encàrrec de migració no
es presenta com a validació funcional completa d’aquells circuits.
