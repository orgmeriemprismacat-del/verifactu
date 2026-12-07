# UC-086 · Resolució dels controls pendents UC-002/023

26/10/2026. Continuació de **DEC-UC086-IMPLEMENTACIO-2026-10-26-01**.
Contractes de procedència: DEC-FRAC-2026-10-11-05 i
DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.

## Resultat

Els dos errors de `run-uc002-uc023-composition-no-db.php`, reproduïts a HEAD al
tall anterior, queden resolts: **22 controls, 0 errors**. Les proteccions de tipus
d'assignació i de lot original ja existien al runtime. El problema dels controls era:

- Es comparava la posició textual del guard dins d'un mètode privat amb la del
  caller que obre la configuració WEB. La declaració del mètode pot ser posterior
  encara que s'invoqui abans de connectar-se a WEB.
- S'exigia un missatge antic sense el qualificatiu UC002, tot i que el guard
  vigent continuava rebutjant el replay ordinari sense lot original.

`tests/Support/Uc002CompositionGuards.php` inspecciona tokens PHP de cada mètode
sense carregar ni executar els fitxers de l'aplicació. Ignora espais i comentaris,
separa literals de codi executable, comprova que el caller invoqui el guard abans
de configurar el writer i que el rebuig de replay precedeixi qualsevol inserció
de lots. No depèn de l'ordre de declaració dels mètodes ni del text diagnòstic.
El control estàtic es complementa amb proves de comportament; no és una prova
formal de tot el flux ni una autorització de runtime.

L'autoprova en memòria verifica guards eliminats, comentats, desplaçats després
del writer o substituïts per exemples entre cometes; també rebutja la desaparició
de la comparació de pla, de la cerca de rebut extern o del rebuig del lot absent.
Un canvi de redacció de l'error o d'ordre de declaració continua passant.

## Precisió i fixtures corregits

La suite de capacitat neta cridava l'assignador sense el quart argument d'opt-in
UC-002; per això acabava provant la ruta antiga d'una sola línia. Les proves de
handoff CURS tampoc activaven `SIF_UC002_ORDINARY_CORE_ENABLED`, i el doble PDO
rebia una consulta legítima de la ruta IDPAG antiga que no pretenia modelar.
Ara cada fixture activa explícitament la seva ruta, i els flags temporals de
handoff es restauren sempre en `finally`. Cap flag del hosting es modifica.

Aquesta revalidació ha detectat una omissió concreta al runtime:
`PaymentEnrollmentFundAllocationService::allocate(..., true)` exigia imports
textuals del cobrament i del repartiment per inscripció, però no dels imports de
`allocations` per factura. S'afegeix el mateix control de tipus abans de qualsevol
SQL. Un float/int no es converteix ni s'arrodoneix; el caller rep 422. Els callers
sense el quart argument conserven el contracte anterior, verificat explícitament.
No es canvien imports, precedències, titulars, classificació fiscal o idempotència.

## Proves físiques de regressió

`Uc002CompositionGuardRegressionTest` afegeix quatre casos sobre MySQL aïllat:

1. Un rebut de 80 EUR, un de posterior de 10 EUR i el replay del primer: es
   conserva exactament el lot original de 80 EUR, tot i que el pendent ja és 30 EUR.
   No es creen un tercer cobrament ni altres moviments de fons.
2. Un import històric incomplet, modelat eliminant només el lot sintètic del test:
   planificador i assignador rebutgen el replay amb 409 i no reconstrueixen el lot.
3. Una assignació persistida `INSTALLMENT_PAYMENT` presentada com a ordinària:
   no s'obre el writer WEB. El control positiu anterior demostra que config i ACK
   permetrien arribar-hi amb `INVOICE_PAYMENT`. El cobrament es manté confirmat.
4. Cobrament creat dins el gateway i assignació numèrica rebutjada: rollback de
   cobrament, assignacions i lots; es conserva REQUESTED + REJECTED d'UC-086.

Les modificacions de dades d'aquests casos són corrupcions sintètiques d'una BD
prescindible `sif_test*`, mai correccions del ledger real ni un nou procediment
operatiu d'edició o reconstrucció de fons.

## Evidència reproduïble

| Suite o control | Correctes | Errors |
| --- | ---: | ---: |
| Unitàries UC-086 | 43 | 0 |
| Runner MySQL, HTTP i contractes de productors | 82 | 0 |
| Composició UC-002/023 | 22 | 0 |
| Autoproves negatives del control de composició | 14 | 0 |
| Capacitat neta offline | 26 | 0 |
| Projecció WEB offline | 78 | 0 |
| Sintaxi de fitxers PHP modificats o nous | 60 | 0 |

Les dues primeres suites executen **125 mètodes diferents**. Els altres controls
es compten separadament. La paritat del manifest PAY també passa, sense construir
cap paquet. Execució amb PHP 8.4.27 i MySQL 8.4.13, 109 migracions a la BD efímera,
xarxa interna de Docker i cap port publicat.

```sh
php sif/tests/run-uc002-uc023-composition-no-db.php
php sif/tests/run-uc002-uc023-composition-selftest.php
php sif/tests/run-uc002-net-capacity-offline.php
php sif/tests/run-uc002-web-projection-offline.php
php sif/tests/run-payment-audit-tests.php
SIF_ENV=test php sif/tests/run-payment-audit-mysql.php
```

El runner MySQL requereix DSN local `sif_test*`, aplica les proteccions
`TestDatabase` i reinicialitza exclusivament dades de prova. El seu ús continua
sent destructiu per a aquesta BD de test, no per a dades a conservar.

[Evidència del tancament, ordres, hashes i resultats](evidencia-controls-composicio-2026-10-26.json).
Les fotografies anteriors que contenien els dos errors es conserven; aquesta nota
les supera en l'estat d'aquests controls. Els resultats anteriors d'UC-086 són
històrics; el JSON actual identifica les fonts i suites revalidades en aquest tall.

El `runtime_acceptance=NO_GO` que imprimeix el control estàtic continua sent una
separació expressa entre composició i activació; no és el recompte de tests.
Cap rol, accés, flag, DDL al hosting, paquet construït o desplegament s'ha aplicat.
Sense Redsys, AEAT o SMTP reals. **Implementat i provat localment; no desplegat.**
