# Unió UC-074 / rectificatives / baixa USOC / REFUND — 13/10/2026

## Objectiu i fonts

DEC-PR-HYGIENE-2026-10-12-01, continuada per «continua unint prs». Fonts #541 (`ab2ad45567ae7fb5b407155b282ed5d5934d7547`) i #608 (`ded58f3bbcb0baf24f9054ad119d509637118b18`); base main `ac18183d50962f2cc1585a5b45ee75e4de1091c7`. Una candidata DRAFT reuneix la classificació fiscal UC-074, validació de la font de rectificativa i el circuit USOC/refund que la consumeix.

**No és circuit complet homologat ni desplegat.** S'aplica la consolidació autoritzada, sense nova decisió funcional/fiscal. La restricció F3 de #541 es conserva expressament com a delta pendent, separat del codi integrat a la candidata.

## Fitxers i reconciliació

58 paths de font: **39 blobs exactes, cinc paths de main preservats i 14 reconciliats**. Diff candidat: 57 paths incloent dossier/manifest/log i runner nou. Els dos heads originals són pares Git; branques i requisits es conserven. [Manifest](2026-10-13-consolidacio-usoc-fiscal-541-608-manifest.json).

- `FiscalCorrectionDecisionResolver` combina policy/version/environment/fingerprint de #541 amb comprovació de la font fiscal i compatibilitat UC005/USOC; no restaura el resolver antic de main per tapar mancances.
- `RectificationCommandService` conserva PDF/jobs, auditoria i captura **de totes les originals** de main; recupera verifiació de l'aprovació dins de la transacció i guard davant d'una original USOC ja rectificada per una altra operació.
- `rectify.php` recupera l'entrada d'aprovació UC074 de #608 i la preparació estricta del resolver; `classify-correction.php` de #541 continua com a entrada UC074 amb permisos independents. No es declara validat el circuit conjunt de les dues entrades.
- `FiscalQueueProcessor` i `RectificationSourceAeatSendGuard` són **blobs exactes de main**: guard abans d'intent/HTTP, errors tècnics separats, espera AEAT actual, totes les originals i protecció contra autoreferència. No es reinstaura LIMIT 1.
- Config i client INTRA reconciliats sobre main: política UC074 i flags/rols específics USOC/refund, tots desactivats per defecte. Client manté operacions actuals, TLS/host/path i afegeix només aprovació fiscal.
- `ManualRefundPayloadBuilder` preserva import exacte sense float/subcèntim i afegeix rebuig de float, ID d'inscripció enter estricte i límits de claus/origen; les proves monetàries actuals i noves conviuen.
- Reconciliació monetària de fons de baixa ja coberta per main, preservada byte a byte. La prova font tenia una clau `'0'` que PHP converteix a enter abans d'invocar una closure estricta string; corregit el cast del fixture, sense canvi de producció.
- Runners/workflow/docs preserven afegits actuals de main. El test R5/F1 espera 422 com el validador actual de compatibilitat, sense canviar el codi del validador.

## Delta F3 pendent, no descartat

#541 proposava rebutjar F3 sense vincle UC005; main les admet en el camí ordinari F1/F2/F3. Aplicar aquella restricció en una neteja canviaria el comportament actual. Es conserva el guard de main i s'ajusta la prova reconciliada al contracte actual. **La proposta i el test negatiu originals continuen preservats al head de #541**, amb hashes al manifest, i s'ha ampliat l'issue **#734 OPEN** per reconciliar-ne abast, decisions/productors i validació fiscal.

Aquest punt no és una redundància demostrada ni una aprovació de F3 per a qualsevol circuit. El tancament administratiu de #541 trasllada la continuació a candidata + issue; no declara absorció funcional completa. #734/#739, les fonts històriques #218/#550 i les seves manifestacions pendents es mantenen.

## Proves executades

PHP 8.3.6 local; [log](../../05-proves-i-evidencies/2026-10-13-usoc-fiscal-541-608-pure.log).

| Perímetre | Resultat |
|---|---|
| Resolver fiscal UC074 amb PDO fixtures | 14 PASS |
| REFUND/imports/procedència, inclosos contractes estàtics d'API/scripts | 20 PASS |
| Autorització específica de baixa/refund | 7 PASS |
| Decisions USOC S/I i imports | 22 PASS |
| Guard de font AEAT / multioriginal / contracte d'ordre del worker | 32 PASS |
| Total | **95 PASS / 0 FAIL** |

Lint de 67 PHP, parseig YAML i absència de marcadors de merge PASS. 133 blobs font/main/base descarregats i bytes Git comprovats; dependències pures actuals de main amb SHA al manifest. Les proves del worker són d'ordre en font i del guard real amb PDO fixtures; no s'executa transport ni la cua completa.

## Pendents i estat

No MySQL real, suites de serveis transaccionals, API/HMAC/CSRF HTTP, AEAT TEST, banc, hosting o FTP. No s'aplica l'índex SQL UC074 candidat. Dos pagadors, checkpoints/recovery/CAS i fallades després del primer efecte han de validar-se amb dades sintètiques controlades; CONFIRMED de REFUND és estat intern, no liquidació bancària. Inventari de callers de baix nivell, compatibilitat dels productors i classificació R/motius requereixen revisió. **PENDENT VALIDACIÓ FISCAL**.

DOCUMENTAT/IMPLEMENTAT a candidata. PROVAT: 95 casos locals acotats i sintaxi. VERIFICAT: integritat, diferenciació main/font/delta pendent. DESPLEGAT: no. No fusionar aquest lot com a GO de producció, activar flags, crear cobraments/devolucions reals o enviar AEAT. El treball actiu #223/#475 i la candidata monetària #501 romanen separats.
