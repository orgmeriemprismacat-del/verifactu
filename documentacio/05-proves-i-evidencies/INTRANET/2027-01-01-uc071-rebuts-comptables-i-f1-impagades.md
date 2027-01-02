# UC071 — Rebuts comptables i diverses F1 impagades en àmbit mixt (01/01/2027)

PR #3033, revisió de continuïtat sobre `815ddc0cc09f24c3e5025ec339103a816a080ad5`.
Implementació candidata DEV. No canvi de criteri fiscal, no efecte real ni ampliació a documents sense prova.

## 1. Rebuts comptables originals i traspassats

El lector de canvi de curs no propagava `ownership_accounting_receipt_approval` encara que l'autoritat nativa el proporcionava.
Ara PREPARE/discovery, aprovació original, preflight fiscal i lector monetari utilitzen el lector canònic
amb les dues autoritats; discovery mai aprova diners. En un lot heretat es vincula el certificat físic original
al lot, IDPAG i matrícula actuals abans de cridar l'autoritat corresponent. No es canvia UUID del pagament,
titular econòmic, document d'origen ni arrel. Scope dels rebuts comptables i scope TPV es mantenen separats
en la publicació nativa de tres rols: els hashes exactes esperats han de ser presents al domini adequat.
El paquet de descoberta és privat i no es presenta a la UI. Revocat/caducat/absent o propietari diferent → REVIEW;
no fallback comptable a TPV. Es limita a les rails i certificats individuals admesos pel lector existent
(transferència i migració comptablement certificada), no implica tots els mitjans manuals ni rebuts familiars V2/V3.

## 2. Àmbit mixt de F1 dedicades

Els contractes V3/V5 ja signaven una llista d'originals impagats. Ara poden acreditar-ne més d'un:
llista ordenada, sense duplicats, dins del límit existent de 64 documents totals, cada F1 amb claim UC004,
IDPAG, ALTA, línia ordinària i absència de qualsevol assignació/moviment. Només s'emet la rectificativa
per cada original acreditat; la cobertura de destí segueix el pla signat. Els impagats no formen parell de
traspàs ni reserva. El handoff verifica els mateixos documents i el lector PAY V5 rebutja qualsevol fill,
reserva o parella d'aquests F1. La via V3/V5 continua exigint almenys un rebut real, i la V5 primera
despesa totalment coberta. No s'ha modificat l'executor de zero pagat amb diverses F1, ni es dóna per
existent un segon claim on el propietari UC004 no el permeti.

## 3. Evidències locals i pendents

- PHP 8.5 WASM sense BD: 38/39 PASS, inclosa nova prova canònica de transferència comptable
  (certificat, titular, IDPAG actual/original, canvi de certificat, revocació/caducitat, domini signat);
  proves ampliades V3/V5 i lector PAY. La prova POSIX de publicació no es pot completar en WASM.
- 22/22 suites JS/Node PASS; lint PHP dels 8 serveis modificats PASS.
- Les proves són fixtures/lectura de codi i no acrediten MySQL, PHP POSIX natiu, propietaris independents,
  permisos WEB/SIF/INTRA, Moodle, PAY real, FAC044/V5, SMTP ni la validació fiscal.
- Pendent prioritàriament: despeses pendents multifactura, despeses acumulades i grafs complexos,
  preservació documental quan correspongui sota el criteri fiscal vigent, zero pagat amb diverses
  F1, documents històrics/compartits no qualificats. No retirar gates ni inventar proves ni consentiments.
- V9, Template.php i mode transitori intactes; sense moneder, migracions, flags, desplegament o merge a main.
