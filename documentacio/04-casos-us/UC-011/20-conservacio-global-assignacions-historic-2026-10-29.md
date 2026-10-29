# UC-011 — Conservació d'assignacions SIF abans de la coincidència tècnica (29/10/2026)

**Propietari:** PR #870; **migració estructural i ledger:** PR #1410, que no es modifica.
Tall d'entrada: `main@bb95be488c51ab96be01252af434f083fad696b6`,
`#870@09d57fc4dea0a3ede974149fd6e04013f3453734`.

## Defecte de contracte i impacte

El processador `rebuild-uc011-student-economic-history.php` calculava els cèntims
assignats globalment per moviment (`$paymentTotals`) i comptava les transaccions
no assignades del tot, però descartava la prova numèrica en separar cada alumne.
El reconstructor només rebia les assignacions de factures del seu subconjunt.
Si `PAGAMENT` llegat = 80 EUR, l'assignació SIF = 80 EUR, però el moviment SIF
confirmat era de 100 EUR i només 80 EUR estaven assignats, la projecció podia
retornar `TECHNICAL_MATCH_REVIEW_REQUIRED` sense prova de conservació.

## Contracte ara implementat

1. El processador continua sumant **totes** les assignacions de l'export SIF
   per `UUID_PAYMENT`; rebutja si el total global supera el moviment. Passa
   al reconstructor, per cada estudiant, l'objecte derivat
   `payment_allocation_totals_cents` amb els totals *globals* de les UUID
   presents. No afegeix cap columna ni modifica el CSV ni el ledger.
2. El reconstructor calcula també la suma local de les seves assignacions;
   exigeix cèntims enters en la prova global, `local <= global <= payment.IMPORT`,
   i falla amb `SIF_PAYMENT_CONSERVATION_FAILED` si hi ha sobreatribució.
3. Quan `global < payment.IMPORT`, **conserva** els esdeveniments SIF
   confirmats per la part realment assignada, però afegeix
   `SIF_PAYMENT_ALLOCATION_INCOMPLETE`; l'estat econòmic segueix
   `REVIEW_REQUIRED`. No equipara import pendent a deute de l'alumne.
4. Una transacció completa repartida entre factures de diversos alumnes
   pot justificar la coincidència de **la porció local** si el preflight
   global prova que `global == payment.IMPORT`. No distribueix imports
   per `IDPAG`, DNI ni grups de factures.
5. Sense map global (ús directe de la classe), només la suma de les
   assignacions explícites incloses a la projecció pot acreditar conservació;
   una suma parcial deixa estat de revisió.

## Proves i límits

Regressions noves al runner existent
`sif/tests/run-uc011-student-economic-technical-match-no-db.php`
(partial, multi-invoice global, sobreassignació i mapa invàlid),
i al runner del CLI
`sif/tests/run-uc011-student-economic-batch-no-db.php`
(100 EUR vs 80 EUR, i 100 EUR repartits 80+20 EUR entre dos alumnes).
Totes les dades són sintètiques, en carpetes temporals privades.

**Estat inicial:** fitxers versionats; no s'imputen resultats PHP/MySQL
abans d'executar-los sobre el codi publicat. No s'han analitzat
moviments de banc ni s'han creat `CHARGE`, factures, assignacions o
registres AEAT. La conciliació és **interna al SIF**, no bancària.

**NO-GO operatiu:** importació, execució DDL, reparació de dades,
càrrecs retroactius i merge no autoritzats. Les 293 rectificatives
sense prova fiscal individual, 495 orígens sense vincle, 49
atribucions i custòdia documental encara requereixen revisió.
