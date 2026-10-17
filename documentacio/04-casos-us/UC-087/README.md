# UC-087 · Identificació del receptor fiscal (NIF/IDOtro)

> **18/10/2026 · ESTAT ACTUAL: Codi SIF central adaptat en BRANCA d'integració, NO MAIN; verificació i desplegament NO EXECUTATS. UC-087 global PARCIAL / NO-GO.**
>
> **Canvi important:** UC-069 ja és **main** per #1125 (merge `569ab4a566a066a446ffef265636c451f74da4ee`), preservant 7 rutes HTTP 503. Les referències de dossiers històrics a UC069 només en #1067/#1073/#1083 estan **SUPERADES PER #1125** quant a integració, no a verificació ni activació. Nucli pur UC087 i decisions estan **main** per #1063/#1065; els guards finals segueixen candidats fins a autoritzar la seva promoció.

## Estat i fonts

| Tram | Estat |
| --- | --- |
| Decisió funcional de dades fiscals i país ES per defecte | **Acordada parcialment** a `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` |
| Tipus d'identificació i catàleg XSD purs | **Integrats a main** (#1063) |
| `FiscalMapper`, `InvoicePayloadValidator`, `FiscalSnapshotFactory`, `RegistrationSnapshot`, XML Cf | **Adaptats/promoguts en branca** `integration/uc087-aeat-uc069-composed-20261018`; no main |
| WEB/PAY confirmadors `id_type/id_country` i recuperació | #945 **OPEN/DRAFT**; no atribuir a main |
| INTRANET UC004-V2 HMAC/consentiment | Codi **main** per #1125, entrades **503**, proves ajornades #1134 |
| PDF/QR, rectificatives, multireceptor | #928 / #880 / #856 propietaris; sense executar integracions aquí |
| IDOtro, tipus 07, CP no-ES, cens NIF, N F1/1 CHARGE | **PENDENT VALIDACIÓ FISCAL / DECISIÓ**; IDOtro OFF per defecte |

## Documents revisats

- [16 · Integració selectiva de la frontera AEAT sobre UC069 a main](16-integracio-aeat-sobre-main-uc069-2026-10-18.md) — **estat d'aquesta candidata**, blocs PHP, errors/recuperació, dependències i proves efectives.
- [13 · Nucli pur UC087 integrat per #1063](13-integracio-nucli-pur-2026-10-17.md) — història de la promoció inicial, **SUPERADA PARCIALMENT** la seva fotografia premerge.
- [Auditoria independent 17/10 i comparació amb codi-drive/original](2026-10-17-auditoria-independent-main-e61-ac355.md) — evidència històrica abans de #1125; **SUPERADA PARCIALMENT PER #1125** l'estat d'UC069 en branca.
- [Evidència local i estàtica de la candidata del 18/10](../../05-proves-i-evidencies/UC-087/2026-10-18-integracio-main-uc069-evidencia.json) — 51 PHP pures PASS, 4 lint i 16 controls estàtics; les suites de mapper/registre sobre checkout complet segueixen NO EXECUTADES.
- [Resultats locals exactes del tall històric 17/10](../../05-proves-i-evidencies/UC-087/2026-10-17-auditoria-main-vs-942-exact-blobs.json) — no és una execució del HEAD actual.
- [Decisió canònica vigent](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md) i [registre de decisions](../../../00-control/01-governanca/registre-decisions.md).
- [Branca propietària de procedència #942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942). Conservar els dossiers 00–15 de #942 com a antecedents **sense promoció documental en bloc**.

**No s'ha fet merge, desplegament, FTP, migració de BD, publicació de rutes ni activació de flags.** La finalització del codi central i la validació d'entorn són estats independents.
