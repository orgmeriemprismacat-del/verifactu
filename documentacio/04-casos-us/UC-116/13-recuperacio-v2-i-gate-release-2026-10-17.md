# UC-116 · Recuperació auditada V2 i barrera de release

**Data:** 17/10/2026. **Main inicial:** 09a8c61fcd9bff68048b4985b9b0c44ec259a664. **Base:** PR #1075, HEAD b1f08b882706d7a53a6f1538af68665603182c35, apilada sobre #1074/#1049/#972/#958. **Estat:** candidata en branca, NO-GO; cap merge, desplegament, FTP, DDL, cron, SMTP ni flag activat.

## Fonts, decisions i procedència

Contrastats AGENTS.md, el protocol i registre de decisions, la fitxa històrica UC-116 v2.2, els dossiers 07–12 i PR #950/#958/#972/#996/#1029/#1049/#1074/#1075. Es mantenen DEC116-01…05: revisió manual Secretaria, permisos per cas i acció, tres mesos de retenció des de resolució amb final de mes pendent, bloqueig de cobrament pendent, mateixa matrícula i oferta AP/ordinària després de denegació. No canvia cap regla fiscal.

La decisió acordada DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03, integrada a main per #1034 i reforçada per #1053, ja autoritza reemetre V2 des del portal amb binding verificat o Secretaria amb identitat i referència; la clau V2 roman només a WEB. La taula uc107_confirmation_reissue_audit conserva un hash del bearer, actor, canal i traça, no el token. **No es crea un emissor ni un nou mecanisme d'identitat.** L'ús del V2 reemès per acceptar una oferta UC-116 és una adaptació tècnica candidata; el temps màxim i activació real encara requereixen ratificació, sense inventar aprovació.

## Recorregut i recuperació

1. La via original exigeix token UC107 V2 + requestToken aleatori, vinculats a uc107_enrollment_receipt COMMITTED. No es rebaixa aquest contracte.
2. Si s'ha perdut el requestToken, Uc116ReissuedReceiptGate admet només un token V2 realment reemès i recent, que tingui **exactament un** registre UC107 coincident per matrícula, SHA-256 del token, canal PORTAL/SECRETARIA, actor i referència. Rebutja un token V2 ordinari sense auditoria, un subjecte/ID diferent, una auditoria amb duplicats o caducada. Es revalida abans i dins de la transacció WEB. Hash d'acceptació separat per domini; el journal desa CAPABILITY_KIND=UC107_REQUEST o AUDITED_REISSUE.
3. La via nova és OFF per defecte. Requereix SIF_ENV development/preproduction, UC107_CONFIRMATION_RECOVERY_ENABLED=1, WEB_UC116_REISSUED_RECEIPT_ENABLED=1 i WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS explícit de 60 a 900. La consulta compara CREATED_AT amb el rellotge MySQL UTC.
4. Uc116DocumentaryAcceptanceService continua exigint revisió REJECTED i ACK SIF AWAITING_RECONFIRMATION, preu AP/ordinari revalidat, titular/IDPAG/matrícula coincidents, rebut únic i quatre taules WEB InnoDB. La via reemesa també exigeix la taula d'auditoria UC107 InnoDB. No hi ha cobrament, factura, correu ni nova matrícula en acceptar.
5. La pàgina WEB uc116-acceptar-oferta.php permet enganxar el comprovant privat recuperat; uc116-reissued-link.js només reconeix un URL HTTPS amb host PAY del mateix entorn i ruta /confirmacio/#uc107v2..., sense query, credentials, port ni rutes de tallers. El camp s'esborra; el token no es desa en una URL nova ni en sessionStorage. La mera possessió del token sense auditoria UC107 no acredita accés.
6. Un replay amb diferent request_id, hash de credencial o import falla tancat; el mateix request_id i contingut pot recuperar una acceptació ja persistida. Sense actius de producció o flags activats.

**SUPERADA PARCIALMENT PER aquesta secció** la frase del dossier 11 segons la qual no existeix una via de recuperació sense l'antic requestToken. El document 11 es conserva com a fotografia de la seva branca original, no com a evidència d'E2E.

## Release: 35 dependències PAY absents

La PR #1060 és propietària del manifest PAY canònic sif/config/pay-domain-deployment.json. Contrastades les PR #958/#972/#1029/#1049/#1074/#1075 amb el seu HEAD a 17/10/2026, en falten **35 rutes SIF**. La nova classe Uc116ReleaseManifestGuard i el CLI inspect-uc116-release-bundle.php comparen una llista fixa de dependències amb el manifest i la presència real de fonts. **Són una verificació de només lectura, no un manifest alternatiu ni una reparació automàtica.** Dues fonts continuen en #1029 i no s'han atribuït a #1075. El release WEB és independent del manifest PAY.

## Proves

- 22 PASS: web/tests/uc116_reissued_receipt_gate_fakepdo.php.
- 20 PASS: web/tests/uc116_reissued_link.test.mjs, Node 22.
- 8 PASS: sif/tests/run-uc116-release-manifest-guard-pure.php.
- 52 PASS: acceptació WEB simulada al checkout local parcial amb façanes tècniques UC107 i de tarifa; no equival a execució nativa exacta del repositori complet.
- PHP lint i JavaScript check locals PASS.
- Workflows actualitzats, però no es declara CI PASS fins que se'n pugui llegir l'execució real.

**NO EXECUTAT:** MySQL real/FK/ACID, HTTP-HMAC, TLS, sessions Moodle/Secretaria, navegador complet, SMTP QA, Redsys, scripts de supressió/backup i E2E DEV/PRE. Proves d'entorn expressament ajornades.

## Dependències de codi per completar tota l'UC

#950/#963 continuen sent propietaris del JS d'alta i de la retirada del handler públic; #996 és propietari de la barrera WEB+SIF de pagaments; #958/#972/#1029/#1049/#1074/#1075 encara requereixen composició. #1060 ha de reconciliar el manifest canònic. Resta ratificar matriu de rols, prova documental mínima per categories i política d'últim dia del mes; cap dels tres punts s'inventa aquí.

**Conclusió:** codi additiu recuperable, en branca, sense GO de main ni deploy.
