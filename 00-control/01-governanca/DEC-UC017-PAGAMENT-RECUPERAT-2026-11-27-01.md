# DEC-UC017-PAGAMENT-RECUPERAT-2026-11-27-01 — Pagament recuperat REGAL

**ACORDADA expressament el 27/11/2026:** petició de la responsable «Adaptar la pantalla de pagament recuperat i verificar el codi temporal». Abast: UC-017 WEB/PAY, no UC-018 bescanvi. Reutilitzar l'estètica de CURS i OTP de #1961/#1963, no introduir una segona autenticació. Mantenir compra immediata fresh, restriccions d'entorn, cutover, transferència desactivada i verificació servidor; no canviar política fiscal ni aprovar desplegament.

## Primera fase en branca
- Shell, capçalera/peu de fallback i privacitat com CURS; CSS OTP versionat; conservar JS REGAL i component compartit TALLER/REGAL.
- Classes i etiquetes OTP de CURS amb textos de regal. Evitar inicialitzar controls legacy de document si hi ha accés fresh/OTP, tractar error AJAX amb missatge textual.
- Miralls PAY i manifest SHA-256. Contracte estàtic previst en `sif/tests/uc017-recovered-payment-no-db.cjs`.

## Pendent, NO-GO
Issue #2015 i #1916: validar enviament SMTP i verificació real, expiració, replay, revocació, sessió i intents; revisar estat pagat SIF vs FACT_REL i preproducció, coordinar #2011/#1962. No s'ha modificat backend OTP ni s'ha acreditat prova E2E. No merge, FTP, DDL, activació o GO.
