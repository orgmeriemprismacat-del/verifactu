# UC-008 · Proves natives i correcció del test de handoff

Encàrrec: continuar UC-008 i revisar #1176. Base exacta d'aquesta correcció:
`b800b8a87c509746fe318acf0a0afb2cfc44588c` (#1176 OPEN/DRAFT).

PHP 8.4 natiu detecta interpolacions accidentals en tres literals del test
`intranet/tests/test-uc008-session-handoff.php`. Provoquen warnings i quatre
falsos negatius de contracte CSRF/cache. Es conserva el contingut cercat i
l'assertion; només s'escapen les variables literals. Codi d'aplicació intacte.

- Abans: 15 PASS / 4 FAIL; després: 19 PASS / 0 FAIL.
- Tretze suites PHP offline de la candidata executades; les altres dotze passen
  sense canvis. Entre elles: preparació durable 41, errors 13, recuperació 21,
  claus 11, recuperació UC081 36 (PDO model), evidències 24, menú 24, bridge 23,
  contracte de frontera i origen d'avisos 46 + 28 + 39 PASS.
- Node natiu: sis suites del panell, 152 PASS; cache Intranet 39 PASS;
  contracte estructural durable 50 PASS. Cap navegador/HTTP real en aquestes suites.
- Manifest: sis fixtures PASS, però manifest_ready=false per les tres classes
  experimentals absents. No s'edita el manifest compartit ni s'afirma release.
- La prova MySQL literal de #1176 falla abans dels escenaris (0/36) per error
  3780 de col·lacions UUID_FACTURA a una FK d'una migració antiga. No es modifica
  SQL històric. Els mateixos servei/repositoris/test amb les migracions actuals
  de main c9cea2863 passen 36/36 en una BD sintètica separada. És una composició
  acotada, no un PASS global ni una integració de #1176.

La proposta de ledger continua NO APROVADA. Cap nou permís, flag, DDL operativa,
configuració, SMTP/AEAT, merge a main ni desplegament. Aquesta correcció de tests
es proposa contra la branca integradora, sense reemplaçar-la ni alterar els owners.
