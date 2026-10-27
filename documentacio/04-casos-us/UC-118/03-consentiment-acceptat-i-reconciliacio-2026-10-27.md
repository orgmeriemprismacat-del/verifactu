# UC-118 — Consentiment acceptat, normalització i custòdia transaccional

**27/10/2026 · Implementat i provat nativament en un abast acotat; PR #1365 DRAFT. No certifica la UC completa ni cap desplegament.**

Encàrrec vigent de la responsable: «continua amb la implementacio fins a acabar la uc». S'aplica el contracte ja existent d'oferta presentada abans de l'alta, consentiment explícit, idempotència i custòdia dins del mateix COMMIT. No s'aproven noves polítiques de trams, capacitat, receptors fiscals, reenviament SMTP o desplegament. Governança: `AGENTS.md`, registre i protocol de decisions de l'11/10.

## Fonts fixades i preservació de treball concurrent

La PR #1328 està fixada a `8ad37e6e294126876b9a737428d325653d5b95b7`. La #1365 s'havia començat a revisar a `6bf380b6bc0687819a945cbb973305a9a213c7fd`, però un altre front ja hi havia incorporat el pare: HEAD reconsultat `c6ab674b99577671a8a128b840156e0864dc4f14`, arbre `ceeb18cf8a315502e1b76b3a947a6ca93dd35eb7`. Aquesta continuació parteix d'aquest segon HEAD i conserva la reconciliació, el dossier conjunt i les evidències anteriors. No s'atribueix aquella sincronització a aquest lot.

`main` observat: `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. Les PR #1328, #1291 i #1364 no es modifiquen. El manifest i els lectors SMTP/encoder V1 incorporats pel pare queden intactes. Implementació publicada en `2e51e84fe673ee6bf68f8666d42dc0f1a25e51a9`; contracte addicional de GET en `f6a9edf6f2c6516b6062dd24804691927c57ac61`.

## Defectes tècnics resolts

La primera versió de #1365 repetia `obtenirEmpremtaOfertaGrup()` dins del writer **després** de cridar els normalitzadors mutables `Text`. L'empremta inclou objectes de sessió: aquesta segona lectura podia interpretar la normalització com una modificació de l'oferta. A més, verificar de nou el token amb l'hora posterior a les esperes podia fer caducar retroactivament una acceptació vàlida.

**SUPERADA, només quant a implementació:** la comprovació directa afegida al monòlit a #1365. Es conserva `web/DescompteGrup.php` byte a byte del pare, blob `18499a5e498b50af9b7f398bf7dc4ffdeb367803`, i es reforcen els dos punts d'entrada que aquest writer ja invoca: `assertVerifiedBeforeEffects` abans de normalitzar i `stageBeforeCommit` abans del COMMIT. No s'elimina la protecció acadèmica: es mou al lloc on pot comparar les dades correctes.

El GET continua mostrant dates, hores i resolució autoritatives de WEB en lloc del text lliure `dates` del navegador. La seva prova aleatòria continua lligada a l'empremta comercial, el tipus d'inscripció i les quatre dades acadèmiques.

## Circuit implementat

1. **POST autoritzat:** el controlador comprova sessió/CSRF, rellegeix la quota i les dades acadèmiques, verifica els tokens UC118/UC091 i captura `uc118_consent` amb la confirmació explícita. A la sessió només desa el SHA-256 de la prova i `accepted_at`, no el bearer ni l'identificador de sessió en clar.
2. **Entrada de l'escriptor:** el handoff exigeix una sessió PHP activa real, ID coincident i acceptació registrada. Contrasta HMAC i prova acadèmica amb `$_SESSION`, no amb una còpia aportada pel cridador. Ho fa contra el context comercial anterior a les normalitzacions. L'entrada continua limitada als 60 segons ja previstos pel handoff.
3. **Abans de la custòdia:** el mateix procés PHP ha d'haver superat l'entrada. Dins de la transacció existent, es rellegeix l'edició amb `FOR SHARE` i es comparen `DATAI`, `DATAF`, `HORES` i `DATA_RESOL` amb la prova acceptada al GET. No es compara una lectura nova amb ella mateixa. El bridge/journal UC091 real comprova després quota, trams, matrícules, imports i el hash final de l'alta.
4. **Instant d'acceptació:** les comprovacions de caducitat usen l'instant de POST enregistrat, sense permetre que el cridador el reescrigui. Una espera posterior no anul·la retroactivament el consentiment; tampoc autoritza un stage sense haver passat l'entrada en la mateixa petició. Invalidar o substituir el GET revoca l'acceptació.

Els IDs inserits han de ser enters positius, únics i del recompte acceptat. El màxim d'any queda alineat a 2199. No hi ha nova transacció, migració, escriptor d'inscripcions, ruta fiscal, emissió, cobrament o dependència runtime: els mètodes s'afegeixen a helpers ja declarats al manifest.

La consulta explícita `recuperar_confirmada=1` continua abans de la nova acceptació: recuperar una alta ja confirmada no exigeix una nova oferta ni crea IDPAG/correus. Els errors després de reservar IDPAG continuen sota el límit de revisió del writer; no es converteixen en autorització de reintent automàtic. SMTP continua després del COMMIT.

## Regressions i execució real

S'ha treballat sobre un conjunt de fonts amb totes les dependències necessàries per als cinc runners següents, **no sobre un checkout complet del repositori**. Els blobs de dependències s'han contrastat amb GitHub i els blobs modificats publicats coincideixen amb `git hash-object` dels fitxers executats.

| Execució PHP 8.4.24 amb `php -n` | Casos correctes | Límit |
|---|---:|---|
| `uc118_group_academic_consent_fake_mysqli_no_db.php` | 39 | Gate i reader reals; mysqli simulat |
| `uc118_uc091_accepted_stage_fake_mysqli_no_db.php` | 32 | Graf UC118/UC091, HMAC i sessió PHP reals; només mysqli simulat |
| `uc118_uc091_handoff_pure.php` | 43 | Suite anterior adaptada, sense suprimir-ne casos; sessió sintètica |
| `uc118_group_presented_quote_gate_pure.php` | 22 | Compatibilitat amb el bearer GET/POST |
| `uc118_group_summary_html_escaping_pure.php` | 22 | Render acadèmic i escapament |

**158 casos PHP correctes, 0 errors.** Addicionalment: `php -l` de 20 fitxers locals, **20/20**, inclosos els dos controladors GET/POST; Node 22.16.0 executa el nou contracte de fonts, **40/40**; sintaxi del gate natiu revisat correcta. HTTP local sobre el controlador real: GET **405** i POST sense CSRF **403**, dues proves negatives abans de carregar DB/SMTP. No són proves d'una alta HTTP autoritzada.

El runner central incorpora les dues regressions fake i el nou contracte Node, conserva els tests SMTP/V1 del pare i compta les feines correctes separadament dels errors del manifest. El contracte de cablejat antic es conserva en la versió del pare (`64ae3c1fa57ddf822744d2b6775eaae086cd6451`): les comprovacions del bloc substituït passen al nou `uc118_group_accepted_consent_contract.cjs`. Aquest nou test conserva explícitament també la cobertura GET: invalidació prèvia, lectura acadèmica real, substitució de les dates visibles abans d'emetre qualsevol token, mateixa fila al render i fingerprint, escapament i absència d'IDPAG/SMTP al resum.

[Evidència nativa, ordres, SHA i límits](../../05-proves-i-evidencies/UC-118/2026-10-27-accepted-consent-native-reconciliation.json). Les evidències anteriors són històriques i no certifiquen aquests nous blobs.

## Estat de la UC i treball que no queda certificat

Aquest lot deixa implementat i provat el contracte de consentiment acceptat fins al journal UC091. **No es dona per acabada tota la UC-118.** Continua pendent executar el gate complet sobre el monòlit i totes les dependències, consolidar la candidata amb `main` i els fronts PAY/SIF UC091/UC016, i comprovar el recorregut complet. La #1364 i la branca del preflight fiscal tenen propietari separat; no s'han substituït per un segon executor.

La validació d'entorn és independent: MySQL8 real amb dues connexions/editor, RR/phantoms, fallades de COMMIT i recuperació; migracions/grants/secret HMAC UC091 i dades `CURS/MES`; HTTP autoritzat, SMTP/volum i WEB-DEV→PAY-DEV→SIF. Les proves fake no acrediten locks reals ni persistència del servidor. Cap merge a `main`, DDL, FTP, flags, SMTP real, Redsys, factura o AEAT.
