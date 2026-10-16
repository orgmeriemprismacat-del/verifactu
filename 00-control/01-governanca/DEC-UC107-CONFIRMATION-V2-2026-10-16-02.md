# DEC-UC107-CONFIRMATION-V2-2026-10-16-02 · Token de confirmació verificable

**Estat:** implementació tècnica **INTEGRADA A MAIN** per [#1011](https://github.com/orgmeriemprismacat-del/verifactu/pull/1011), merge `d86dbe48e24dc3156296b071f99cc0354ad4f418`; enduriment posterior [#1024](https://github.com/orgmeriemprismacat-del/verifactu/pull/1024), merge `d457be972dbef5c3a3f210e652a7c494d8e2f3ca`. **PENDENT VALIDACIÓ OPERATIVA** dels enllaços V1 històrics abans de desplegar. No són proves E2E ni migracions executades.
**Origen:** auditoria UC-107 de 16/10/2026, integració expressament autoritzada per la responsable. L'autorització de merge **no** equival a aprovació d'invalidar silenciosament tots els enllaços antics a producció.
**Motiu:** `LegacyPaymentToken` V1 valida HMAC del ciphertext AES-CBC però no de l'IV; un enllaç V1 manipulable no pot autoritzar una consulta privada d'una altra inscripció.

## Regla tècnica integrada al codi · activació d'entorn pendent

- Emissió nova CURS/USOC/TALLER amb `Uc107ConfirmationTokenV2`: AES-256-GCM, IV random 12 bytes, tag 16 bytes, HKDF-SHA256 i AAD que inclou `COURSE` o `TALLER`, separat del propòsit d'altres tokens.
- Un únic rebut persistent per nonce/payload/canal, guardat amb matrícula i snapshots en un COMMIT; replay només del comprovant original validat, no una nova IDPAG/SMTP/inscripció.
- Els dos endpoints de confirmació no accepten V1 amb IV sense autenticar. Resposta neutra, **cap consulta del registre d'una altra persona**; no hi ha fallback GET/DNI.
- El navegador envia el token nou al PAY només al **fragment**, després `pay-browser-privacy.js` realitza un POST same-origin amb cookie per vista, sense posar el bearer al path/query HTTP.
- El decoder llegat queda intacte per a altres fronts, que necessiten les seves pròpies auditories; no s'estén aquesta alteració a cobrament o AEAT.

## Històric, alternatives i dependències

- **SUPERADA PARCIALMENT PER V2** la manca d'autenticació de l'IV en els rebuts *nous*. No es declara que V1 històrica es pugui verificar criptogràficament.
- Alternativa descartada per seguretat: acceptar tokens CBC V1 als lectors privats corregits sense cap prova addicional de l'usuari. També descartat enviar-los en URLs de path o registrar-los.
- **PENDENT VALIDACIÓ OPERATIVA:** definir reemissió segura d'enllaços V1 de secretaria / portal d'alumne (i com comunicar-la), comprovant identitat i inscripció original. No suposar l'existència de cap endpoint complet de reemissió en aquest lot.
- Dependències: DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01, DEC-UC106-2026-10-16-01, PayBrowserAccess, separació WEB/PAY, política de claus i permisos. Cap canvi fiscal ni activació de feature flags.
- Proves finals de MySQL, HTTP, browser/fragment/cookie, SMTP, Redsys/AEAT i E2E expressament ajornades. Cap prova d'entorn acreditada, no GO per desplegar.

**Traça:** `documentacio/04-casos-us/UC-107/14-comprovant-v2-confirmacio-segura-2026-10-16.md` i [PR #1007](https://github.com/orgmeriemprismacat-del/verifactu/pull/1007) (antecedent, NO-GO sense protecció); codi del lot de consolidació posterior a [#1008](https://github.com/orgmeriemprismacat-del/verifactu/pull/1008).


## Precisió funcional posterior — 16/10/2026

**SUPERADA PARCIALMENT PER**
[DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03](DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md)
la incògnita de **quina via** ha d'utilitzar un alumne amb un
enllaç V1 històric: l'accés es farà des del portal Moodle autenticat
o amb una sol·licitud a secretaria després de verificar la identitat.
Es crea un comprovant **nou V2** de la matrícula original, no es
desxifra V1, no es produeix una altra alta i no es facturen imports.
La implementació candidata i els pendents d'entorn/secret/auditoria
es descriuen al dossier UC-107/16. **No se supera** la restricció de
no acceptar V1 als lectors nous, ni s'activen flags, migracions o
desplegaments per haver acordat aquest canal.
