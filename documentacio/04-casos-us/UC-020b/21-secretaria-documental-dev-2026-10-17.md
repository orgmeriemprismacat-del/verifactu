# UC-020b · Canal restringit de Secretaria per a evidència documental

**Data:** 17/10/2026. **PR:** #973 DRAFT · **`main` del tall:** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`.

## Recorregut ara codificat (no desplegat)

La ruta GET `intranet/validar-descomptes-sensibles.php` mostra una pantalla privada d'un expedient que **ja existeix** al SIF. La ruta POST `intranet/ajax/alumnes/manageSensitiveDiscountEvidence.php` és específica d'UC-020b i no canvia el controlador compartit UC-019/USOC.

1. **Autenticació:** `UC020bSecretaryEvidenceGate::assertEnabled` exigeix `SIF_ENV=development` i `SIF_UC020B_SECRETARIA_DEV_ENABLED=1`. Qualsevol altre entorn o flag absent respon 503. No s'ha activat el flag.
2. **Sessió i permisos:** `inc/comprovarSessio.php` revalida credencial i rols vigents en BD INTRANET. `SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON` ha d'estar explícitament configurada per acció (`preview`, `download`, `submit`, `resolve`); no hi ha rols per defecte. Aquesta comprovació **no substitueix** el grant revocable per expedient que el SIF d'UC-116 exigeix per cada acció.
3. **CSRF i origen:** la pàgina restringida genera un token de 64 dígits hexadecimals en sessió. La ruta POST exigeix coincidència constant, una llista estricta de camps i una mida màxima de cos. No accepta preu, descompte, subjecte, actor, rols o causa privada del POST. Cap acció GET fa mutacions.
4. **Transport de confiança:** el controlador invoca `SifInternalDiscountEvidenceClient` de la PR propietària #972; el client signa amb HMAC, nonce fresc, actor/rols de sessió i URL HTTPS PAY del mateix entorn. El backend SIF rellegeix UUID_OPERATION/SUBJECT_PARTY_KEY de BD i el grant per cas. Com que #972 encara no està fusionada, el controlador es manté desconnectat quan falta aquest client.
5. **Preview i càrrega:** `preview` mostra només hash/MIME/mida i una UUID de cas. `submit` envia fins a 2 MiB en base64 sense enviar nom original; el SIF valida bytes/MIME/hash i custòdia privada. La pantalla no exposa STORAGE_REF ni cap URL física.
6. **Descàrrega i revisió:** `download` exigeix dret READ_EVIDENCE per cas, revalida MIME/bytes/size/hash amb el backend signat i lliura `Content-Disposition: attachment` amb nom genèric, `nosniff` i `no-store`. La pàgina verifica el SHA-256 al navegador sobre els bytes descarregats, i l'operador marca explícitament que ha revisat el fitxer abans de registrar una decisió. No existeix renderitzat inline ni enllaç públic.
7. **Resolució:** la petició signada `resolve` porta una decisió explícita APPROVED/REJECTED, el requestId estable i el hash de la prova consultada i descarregada. El SIF d'UC-116 torna a verificar el contingut i la versió sota lock, i crea REVIEW/PENDING_PROJECTION. La resposta WEB inclou només estat i `payment_enabled=false`; no aplica imports ni notifica.

**Límit funcional:** no hi ha una llista de casos aprovada per al rol, per tant l'operador ha de disposar d'una UUID de validació real d'un expedient existent. Falta el productor de matrícula/operació/cas sensible de WEB que generi aquest UUID i el faci accessible per un flux autoritzat. No s'ha inventat aquesta vinculació ni un permís per a qualsevol expedient.

## Seguretat i configuració necessàries abans d'activar

`SIF_UC020B_SECRETARIA_DEV_ENABLED` no queda configurat ni activat en aquesta PR. Quan la propietària aprovi un DEV controlat, caldrà fixar rols per acció a `SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON`, els grants de `discount_evidence_access_grant` d'UC-116, `SIF_UC116_INTERNAL_URL`, `SIF_INTERNAL_API_KEY_ID`, `SIF_INTERNAL_API_SECRET` i el root privat. El navegador no pot connectar a PAY ni consumir aquests secrets directament. La resposta no conté la causa privada ni l'email de l'alumne.

No s'ha implementat un enviament SMTP ni cap botó de pagament. La plantilla neutra d'outbox continua amb aprovació explícita pendent. El payment fence universal i durable de #996 no s'ha modificat.

## Proves offline publicades

| Fitxer | Git blob SHA |
| --- | --- |
| `intranet/UC020bSecretaryEvidenceGate.php` | `bf7bd59d669a11c4e2752e2a02fb5eefe88174ea` |
| `intranet/ajax/alumnes/manageSensitiveDiscountEvidence.php` | `a16b154e992dc421810cf97418df8b31f4f4a2a1` |
| `intranet/validar-descomptes-sensibles.php` | `8f471c86d63cc038a9beca06c9d6b981ba513069` |
| `intranet/tests/uc020b-secretaria-evidence-gate-pure.php` | `8481c5f11faa948be8288d11bbb5fe59caf14944` |
| `intranet/tests/uc020b-secretaria-page-static.php` | `79b1bf917cacb4002743cb69cd6364eda980e6e5` |

PHP 8.4.24 CLI: **38/38 PASS** del control de petició i dades; **28/28 PASS** de contractes estàtics de pàgina/controller; **5/5 PHP lints PASS**. Els tests de pantalla són de font estàtica, NO un navegador/servidor real. El runner offline ja conté **19 scripts**; subconjunt local **6/6 processos PASS, 221 casos** amb els altres quatre scripts del lot de notificació i recuperació.

**NO EXECUTAT:** MySQL, sessió real amb usuari i rols, permisos/grants físics, integració del client UC-116 de #972 al hosting, HMAC end-to-end, fitxer personal real, navegador, SMTP, Redsys, AEAT, DDL i desplegament.

**Estat:** codi WEB/INTRANET connectable en branca, canal inactiu per defecte; UC-020b completa segueix PARCIAL / NO-GO fins a productor d'operació/evidència, aprovació de regles i permisos, payment fence i proves d'entorn.
