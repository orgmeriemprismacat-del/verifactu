# DEP-UC030-04 — Contraprova de substitució del selector

**Composició funcional: FAIL reproduït.** El mateix justificant UC030 vàlid
permet enviar el successor a la candidata UC030 i deixa de ser reconegut
quan se substitueixen literalment els dos fitxers compartits pels UC031.

Fonts fixades: UC030 #1391 `9159449ec3c09f5e6340a15ed5b4ba2960093cdc`;
UC031 #1392 `e968050c02b6359412f54076e95b99b3f57641da`.
Els [blobs verificats](manifest.json) identifiquen els dos workers/repositoris,
els dos helpers UC031 i els serveis de prova UC030. El servei de revisió s'ha
restaurat del SHA publicat abans d'executar, sense usar la descoberta encara
en desenvolupament en aquell moment. Les còpies poden contenir runners no
executats; no se'ls atribueix cap cobertura.

| Comprovació | UC030 | Substitució literal UC031 |
| --- | --- | --- |
| Justificant verificat per UC030 | Vàlid | Vàlid |
| Capçal seleccionat | Successor 3 | Rebutjat 2, DEAD_LETTER |
| Claim | Successor 3 | null |
| Worker | ACCEPTED / SENT | HEAD_REQUIRES_REVIEW, queue_id 2 |
| Transports sintètics | 1 | 0 |
| Successor final | SENT | PENDING |
| Terminal i justificant anteriors | Intactes | Intactes |

[Log UC030](candidate030.log) i [resultat](candidate030-result.json): 11
assertions PASS. [Log de substitució](overlay031.log) i
[resultat](overlay031-result.json): 12 assertions PASS. Dues assertions
addicionals preparen i validen el justificant. El PASS de les assertions
acredita el FAIL de composició esperat, no una integració correcta.

La mateixa empremta inicial de les files en totes dues variants és
`7c567282ed292bb3085916c3acefc0ea289de29e68238e8d956ab83ce34a3a32`.
El reader UC031 consumeix FISCAL_QUEUE_TERMINAL_RESOLVED amb successor
SUBSANACIO. No reconeix AEAT_REJECTED_HEAD_REVIEWED amb successor ANULACIO.
La substitució inversa també perd la consulta de l'acció UC031 segons revisió
estàtica; **el productor UC031 complet en aquest sentit no s'ha executat**.

## Reproducció local aïllada

La [sonda](probe.php.txt) només accepta CLI i usa la fixture canònica SQLite
en memòria. No connecta a una BD real ni a AEAT. Prepareu en un directori
temporal dues còpies de `sif/` del SHA UC030, anomenades `candidate030/sif` i
`overlay031/sif`. A la segona substituïu, amb el contingut exacte del SHA UC031:

- `sif/src/Aeat/SerialWorker.php`
- `sif/src/Repository/FiscalQueueRepository.php`
- `sif/src/Repository/FiscalQueueSchedulingHead.php`
- `sif/src/Repository/FiscalQueueTerminalResolutionRepository.php`

Copieu la sonda al directori temporal com `probe.php` i executeu:

```sh
php probe.php generate
php probe.php candidate030
php probe.php overlay031
```

La primera ordre crea una fixture sintètica nova i desa el mateix estat per
a les dues variants. Les identitats i timestamps nous poden donar una altra
empremta que l'execució històrica, però han de coincidir entre les variants.
Cap fitxer canònic ni cap branca propietària s'ha modificat per aquesta prova.

## Propietari i criteri pendent

Els dos fitxers compartits coincideixen també als heads #922 i #924 fixats a
[fronts.json](../fronts.json). La composició ha de reconèixer ambdós contractes
amb una sola selecció/claim/FIFO, sense confondre aprovacions, convertir el
terminal a SENT, reenviar-lo, alliberar HOLD o perdre les negatives.
La configuració dels gates i la qualificació d'entorn continuen separades.

No és una avaluació global d'UC031 ni una prova MySQL/concurrent. Aquesta
contraprova és la dependència concreta que impedeix substituir o integrar
els fitxers compartits sense una composició posterior al front propietari.
