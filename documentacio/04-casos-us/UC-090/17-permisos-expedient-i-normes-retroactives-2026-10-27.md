# UC-090 — Fonts reals de permís per expedient i normes retroactives

**27/10/2026 · PR #1295 DRAFT / NO-GO global.** Continua vigent DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01. Aquest increment no crea factures, crèdits, devolucions, ingressos ni consentiments.

## Codi publicat i contractes

**LateDiscountPostpaymentCaseAccess:** comprova el rol HMAC dins una allowlist explícita i la foto immutable de la petició UC090. Exigeix un grant de la taula SIF uc090_postpayment_reviewer_grant per l'actor i el REQUEST_ID, amb l'acció UC090_APPROVE_POSTPAY, no revocat i amb caducitat en temps UTC. SELECT ... FOR UPDATE preserva la concessió d'accés fins al final de la transacció. Un rol UC116/UC020b no dóna accés UC090.

**LateDiscountPostpaymentRuleRegistryReader:** només accepta una norma STATUS=APPROVED de la taula privada uc090_postpayment_rule_registry, amb versió, dades UTC, tipus, límit de retroactivitat i acumulació explícita. Sense norma o amb dues versions aplicables al mateix cobrament, bloqueja la concessió. El validador comercial posterior torna a comprovar la retroactivitat i la compatibilitat.

**LateDiscountPostpaymentApprovalSourceFactory:** compon aquests dos readers amb LateDiscountPostpaymentVerifiedDecisionReader::withCanonicalIntakeReader; les closures de preu i de documentació sensible han de ser les fonts autoritatives de l'aplicació. Cap callback amb dades de formulari es pot considerar un preu o prova verificada.

**Migració additiva preparada, no aplicada:** sif/database/migrations/2026_10_27_000095_uc090_commercial_authorities.sql. Inclou FK de grant a sol·licitud UC090, claus d'unicitat, constraints i índexs. Cap seed. Les regles concrete i els permisos els han d'aprovar/provisionar responsables autoritzats: no s'ha decidit aquí cap percentatge, quantia, retroactivitat o rol per defecte.

## Evidència nativa exacta

PHP CLI 8.4.24 i PDO simulat, comparats els SHA locals amb els blobs GitHub:

| Component | Blob Git |
|---|---|
| LateDiscountPostpaymentCaseAccess.php | 1cc63432e1e1aff7422dfa89816fbc525c1e4845 |
| LateDiscountPostpaymentRuleRegistryReader.php | 23443c1dcbd539d2218e7f42adbd9e293605868d |
| LateDiscountPostpaymentApprovalSourceFactory.php | bdfd43b921c2c6539deea5c6412a93a25f265cd8 |
| 2026_10_27_000095_uc090_commercial_authorities.sql | ece727c6d49cc28f661765aa5bab7f5d0b5ba33c |
| LateDiscountPostpaymentAuthoritiesFakePdoTest.php | 9669b32a5992572528033aa53b33ab37b514b758 |
| LateDiscountPostpaymentApprovalSourceFactoryFakePdoTest.php | d22676e48d7423494f71f2c66a5caa006f214dae |

**Resultats:** 20 PASS / 0 FAIL del primer runner; 11 PASS / 0 FAIL del runner de factory; 32 PASS / 0 FAIL de LateDiscountPostpaymentRequestServiceFakePdoTest.php preexistent. **63 comprovacions PASS, 0 FAIL**, i 5/5 lints PHP dels nous fitxers. El test de factory utilitza un lector d'intake simulat i readers de quote i prova sintètics; no certifica l'eligibilitat real ni MySQL.

## Pendents de desenvolupament

P0-A encara és PARCIAL: manquen el reader de preu original congelat per factura/línia i preu posterior autoritzat (sense fallback a catàleg mutable), el verificador de justificants amb custòdia privada i l'endpoint d'aprovació autenticat. La font UC020b existent és de prepagament i rebutja efectes econòmics; no reaprofitar-la com a autorització retroactiva.

P0-B/C/D/E: enllaços WEB/PAY, conciliació liquidable N:M per pagador i lots, fiscal UC074/005 i canal/execució/outbox de devolució o saldo. La petició sola i una norma comercial no certifiquen cap superàvit ni consentiment.

**Separat de proves d'entorn:** MySQL 8/DDL, locks concurrents, HTTP/HMAC/ACL/CSRF, DEV/E2E, Redsys/AEAT, banc i SMTP, cap d'elles executada. Sense merge a main, FTP, flags ni moviments econòmics.

## Precisió de reproduïbilitat del test de composició

Els sis blobs nous d'aquest dossier han estat contrastats per SHA amb els executats. Tanmateix, el runner de factory també inclou versions locals preparatòries de LateDiscountPostpaymentCommercialDecisionPolicy.php i LateDiscountPostpaymentVerifiedDecisionReader.php, amb **SHA diferents** dels dos fitxers ja publicats anteriorment a #1295. Els 11 PASS demostren la composició amb aquests contractes locals, **no** una regressió exacta de tota la cadena de dependències contra el HEAD complet. Cal reexecutar la suite en un checkout final de la PR abans de classificar el conjunt com a PROVAT. Aquest matís no afecta les 20 proves de les dues classes noves d'autoritat, que s'han executat sobre els blobs exactes, ni la regressió d'intake de 32 proves.
