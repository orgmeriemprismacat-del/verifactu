# UC071 — descomptes natius i preflight fiscal complet (01/01/2027)

PR #3033, AL-010/AL-011. Revisió contra el cap previ
`b99b87f1a0500409efc9ee77262fa60c8733601b`.
No canvien els contractes de devolució V5/FAC044 ni la fiscalitat acordada.

## Defectes i correccions

- El productor acceptava dues o més línies positives referenciades a la
  mateixa matrícula quan el canvi estava completament finançat. En canvi,
  el propietari de traspàs sempre exigeix una única àncora positiva.
  Ara es valida la forma en la publicació independent NEW i, sota locks,
  abans de PREPARED per a qualsevol nou pla V1/V2/V3, també amb superàvit.
- Els plans natius només admetien línies positives vinculades a la matrícula,
  malgrat que el propietari CURS ja accepta descomptes explícits: una línia
  negativa sense font comercial pròpia, base bruta zero i descompte igual
  al valor absolut de la línia. Ara s'admet exactament aquesta forma amb una
  única línia positiva vinculada a la matrícula de destí. La suma neta de
  totes les línies ha de ser la capçalera signada; cada import traspassat
  és positiu i com a màxim l'import net del F1 corresponent. No es
  genera cap nou import, descompte, criteri d'IVA ni classificació.
- Si una factura encara té pendent, el descompte ha de seguir la forma de
  línia negativa separada exigida pel propietari que registra rebuts.
  Un F1 amb descompte inclòs a la pròpia línia només és admissible en un
  NEW si està íntegrament finançat, encara que un altre F1 del mateix pla
  tingui diferència a pagar. No es modifica el propietari CURS ni PAY.
- La preparació nativa revalida el conjunt complet de documents ordinaris
  associats a origen i destí per qualsevol línia o relació de matrícula,
  no només F1 amb relació ORIGIN. Un F2/F3 o F1 addicional aparegut entre
  la captura i PREPARED bloqueja l'emissió. Els casos ja PREPARED conserven
  el seu pla immutable i el contracte previ de recuperació; aquesta
  millora no rectifica ni reemet documents d'operacions anteriors.

## Evidència i estat

- Fixtures PHP ampliades: obligació 90 EUR = 100 - 10, cobrament 50 EUR o
  cobertura total; F1 multiple amb descompte intern totalment cobert i
  altre F1 amb pendent; rebuig de doble línia positiva amb cobertura total,
  descompte mal atribuït, descompte amb base no zero/valor incorrecte,
  línia positiva extra, UUID de línia i net incorrecte. També es prova
  la descodificació i preflight d'un pla signat natiu amb reserva.
- Contractes Node: preflight abans de PREPARED i en publicació independent,
  conjunt ordinari amb F1/F2/F3 i coherència amb el propietari de rebuts.
  **21 suites Node PASS** (checkout parcial; fixtures i codi estàtic).
  No hi ha PHP CLI/WASM ni MySQL en aquesta sessió: les fixtures PHP no
  s'han executat, ni s'ha provat la concurrència o el cas físic a DEV.
- QA DEV encara necessari: emissió per propietari UC074/005 + F1 amb
  descompte explícit, transferència amb el mateix titular/IDPAG, cobrament
  posterior de diferència i dues fraccions, i consulta de cobertura (no
  confondre traspàs amb caixa). Injectar un document ordinari addicional
  entre captura i confirmació i comprovar que no es crea PREPARED.
- Continuen en REVIEW els històrics NO_VERIFACTU (límit UC005), compartits
  no conciliats, multiàmbit de despeses/retenció i altres fonts sense
  contracte fiscal independent acreditat. Calen els emissors independents
  reals i validació física DEV. Sense GO, merge a main, desplegament,
  flags, migracions, consentiments nous ni efectes econòmics reals.
