# UC-029 — revisió i integració autoritzada a main

Autorització expressa de la responsable: «si esta tot implementat, fusiona amb
el main». DEC-UC029-INTEGRACIO-MAIN-2026-10-27-03. Es revisa la implementació
descrita al dossier 02, no s’autoritza activació ni desplegament.

## Revisió inicial

- Baseline provat: `159745089`.
- Main remot consultat: `0250a89b0a23af2a9180bfdfd51030052afe4d4a`, vuit commits
  nous d’UC081 i UC088; cap commit local exclusiu abans del lot UC029.
- Cal conservar especialment PaymentRepository, manifest PAY, registre de
  decisions i documentació compartida. No substituir fitxers complets de main
  per la còpia antiga ni incorporar branques alienes al circuit.
- Abast completat: pantalla/API/CLI d’alta, prova comptable de titularitat,
  consentiment, dret econòmic resolt al servidor, transacció, reintent i revisió
  de saldos antics. Les situacions sense dret acreditat es rebutgen; no s’inventen
  titulars, estat fiscal o verificacions bancàries.
- Gates de creació i UI OFF, rols buits als exemples; cap activació autoritzada.

Les proves després de reconciliar i l’estat de la PR es consignen a continuació.
La fusió només s’executa sobre la candidata revisada amb SHA esperat i les
proteccions normals del repositori. Fallades de CI es descriuen separadament de
la bateria local; no es declara la suite global verda sense haver-la executat.

## Candidata reconciliada i resultat de revisió

Codi del lot: `a57840cb8`. Main incorporat amb merge normal a
`2ef04ef2f7ac5314b0e1586b87749da106e2e5c3`; només conflicte a l’índex documental,
resolt conservant UC029, UC081 i UC088. PaymentRepository conserva el guard
UC088 i només afegeix la distinció UUID_CREDIT/rebut bancari del lot UC029.

Contrast de blobs: 137 paths de main sense solapament preservats exactament;
39 paths UC029 sense solapament idèntics al commit de codi. Cinc paths compartits
conciliats: registre de decisions, índex documental, manifest PAY,
PaymentRepository i README de proves. Totes les entrades de main al manifest
continuen presents.

Proves repetides sobre la reconciliació: **59/59 UC029, 5/5 navegador,
6/6 guard UC088, 27/27 PHP lint**, sintaxi dels dos JS i diff whitespace PASS.
Veure [evidència d’integració](../../05-proves-i-evidencies/UC-029/2026-10-27-integracio-main.md).
La regressió dirigida anterior de consumidors conserva 32 PASS / 6 FAIL,
idèntics amb fonts originals; no és CI global verda.

**GO d’integració ordinària del circuit implementat**, condicionat a la mateixa
candidata, preservació de main concurrent i proteccions del repositori. No GO
operatiu: gates OFF, cap DDL, desplegament, activació, banc, AEAT ni SMTP.
L’estat de fusió i SHA efectius es verifiquen a GitHub després de l’operació;
aquest registre previ no inventa una fusió encara no executada.


## Reconciliació final amb UC029a i PR #1353

La PR és https://github.com/orgmeriemprismacat-del/verifactu/pull/1353.
Main havia avançat amb UC029a/#1351 a `7628fd5ef`; s’ha incorporat i revisat a
`3ea6e2f6ee4b932205eab2f8f1475e181c8b70bd`. Es conserven íntegres la implementació
canònica de PaymentRepository (el mateix problema de UUID_CREDIT ja hi estava
resolt) i el TransactionRunner de la fixture compartida. Les altres modificacions
UC029 d’alta, els nous tests i tots els canvis de revisió/compensació UC029a es
conserven. Registre i índex documental contenen les dues entrades.

Proves repetides: **64/64 UC029, 79/79 UC029a, 6/6 UC088**, navegador UC029
**5/5** i navegador UC029a **45 comprovacions**, sense fallades. PHP lint dels
**26 fitxers del delta final**: PASS (PaymentRepository ja és exacte a main).
No se sumen els tests compartits de les dues bateries com si fossin diferents.

Nou main `8ae059020060f2a9bca44a717f84a86c93735762` incorporat a `0285ceef8160b216b16d6980d4707076a0f651af`:
només set fitxers documentals addicionals, sense canvis executables respecte del
codi provat. 173 paths de main sense delta UC029 preservats exactament;
PaymentRepository idèntic a main. La CI observada al cap anterior retornava
llistes buides de status/workflows; això no és una execució ni un PASS remot.
Fusió ordinària sobre el SHA de la candidata final, sense override de proteccions.
