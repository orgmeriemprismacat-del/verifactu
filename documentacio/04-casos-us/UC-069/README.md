# UC-069 — Confirmació fiscal explícita i immutable

> **Recontrast 21/12/2026:** sobre main `65b1043f5dd5230880f2a7c4ce910f4533b70ab5`, manifest PAY blob `bbded0f6b8a6a30a4965f0288c719ffe5cd7e63e`, 1.691 entrades `sifFiles`, development: 19/19 PHP runtime SIF de #1125 declarats i també el preflight de legacy (20/20 en conjunt). Es mantenen les limitacions d'entorn i els 503/410. La resta de xifres de manifest de la nota del 30/10 són històriques.

> **ESTAT CANÒNIC POSTMERGE (18/10/2026):** la UC-069 té el **CODI I LA DOCUMENTACIÓ INTEGRATS A `main`** per la [PR #1125](https://github.com/orgmeriemprismacat-del/verifactu/pull/1125), commit de fusió [`569ab4a566a066a446ffef265636c451f74da4ee`](https://github.com/orgmeriemprismacat-del/verifactu/commit/569ab4a566a066a446ffef265636c451f74da4ee). S'han verificat en fonts de `main` els sis bloquejos **HTTP 503 d'INTRANET**, el **503 del receptor SIF** i el **410 llegat**. **NO equival a verificació funcional, paquet PAY complet, desplegament o autorització fiscal.** Les suites natives i les proves d'entorn estan **NO EXECUTADES / ajornades** fins que es reprenguin; l'[issue #1134](https://github.com/orgmeriemprismacat-del/verifactu/issues/1134) és l'únic seguiment actiu. La mancança històrica de sis classes al manifest PAY queda SUPERADA en els manifests de desenvolupament vigents de `main` i del front #976 (6/6 presents); el paquet físic, les dependències transitives i les proves d'entorn continuen PENDENTS. IDOtro continua OFF.


> **REVALIDACIÓ DEL MANIFEST PAY (30/10/2026; estat posterior al tall 18/10):** `sif/config/pay-domain-deployment.json` a `main` té el blob Git `34d61d581f9551cfc0fb0440ea9690e6b069e158` (1.337 entrades `sifFiles`) i el HEAD propietari de la PR #976 té `f7f67912220288f99adb3f79c7625156c2d8d073` (973 entrades). **Ambdós inclouen 6/6 classes fiscals UC-069 abans absents i 19/19 fitxers runtime SIF del merge #1125.** Els dos manifests indiquen `environment=development` i `kind=complete_dev_code_release_requires_server_configuration`: això certifica declaració de rutes al JSON, **no** el contingut real d'un paquet, la instal·lació a DEV/PRE/PROD, les dependències transitives, l'ús d'entorn ni la funcionalitat. Es manté obert l'[issue de verificacions #1134](https://github.com/orgmeriemprismacat-del/verifactu/issues/1134#issuecomment-6516419714), amb aclariment del manifest; els 7 HTTP 503 i el 410, les suites offline i el NO-GO d'activació no canvien.

> **FASE D'IMPLEMENTACIÓ CONSOLIDADA (18/10/2026):** la PR #1125 ja està **FUSIONADA A `main`** i el desenvolupament propi de la UC-069 es dona per tancat provisionalment, **sense** afirmar que el circuit sigui operatiu, verificat o desplegat. El seguiment **actiu** de verificacions i dependències és [l'issue #1134](https://github.com/orgmeriemprismacat-del/verifactu/issues/1134); la checklist documental del 18/10 es conserva com a antecedent, sense duplicar tasques. **NO-GO d'activació.**

> **VERIFICACIONS AJORNADES FINS A PUJAR EL CODI (18/10/2026):** a petició expressa de la responsable, les suites natives pendents i les proves d'entorn es registren com a **NO EXECUTADES / PENDENTS POSTPUJADA**, no com a errors de la UC. La pujada no elimina els 503 ni autoritza activació. [Checklist de represa i evidència exigida](../../05-proves-i-evidencies/UC-069/2026-10-18-verificacions-ajornades-postpujada.md). L'execució offline continua tècnicament possible sobre un checkout complet, però queda ajornada operativament.

> **FOTOGRAFIA HISTÒRICA PREMERGE (17/10/2026, SUPERADA PER #1125):** la candidata `integration/uc069-unified-on-main-20261017` es va construir sobre `main@2257d198e81bf408697a80a2d7fa8530ca269153`. En aquell tall el codi encara no estava fusionat. **Aquesta situació d'integració està SUPERADA PER la fusió #1125**, però no queden superats els bloquejos d'activació ni les proves pendents.

## Regla acordada i font d'autoritat

[DEC-UC069-CONFIRM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC069-CONFIRM-2026-10-16-01.md), integrada a main per #1065. Dades fiscals mostrades, editables, acceptació explícita i autoritzada, snapshot immutable, fingerprint, traça d'actor/rol i vinculació a intent/factura. **SUPERADA PARCIALMENT** la condició universal d'una pantalla fiscal separada; es conserva si un checkout encara no té el mateix nivell de comprovació. El consentiment no és una presumpció derivada de veure la pantalla, seleccionar una entitat o clicar un botó genèric.

Els termes internacionals (IDOtro, tipus 07, NIF censal i criteris fiscals per país), multireceptor i postal avançat no s'aproven per aquest canvi. `IDOtro` OFF i les verificacions expressament ajornades es respecten.

## Successor tècnic i procedència

- [Unificació i matriu exacta main / #944 / #1067 / #1073 / #1083](25-consolidacio-unica-2026-10-17.md) (**font tècnica de la candidata, ara integrada a `main`; conservar els SHA com a històric**).
- [Revalidació del dispatcher legacy i correcció de prova del runner](27-revalidacio-dispatcher-i-runner-2026-10-17.md): el validador estàtic de #1125 consulta el runner real, verifica els guards d'entrada i no confon `Intranet.php` amb una ruta general publicada. Execució completa del checkout i validació d'entorn pendents.
- Històric íntegre de la [README original de #944](README-historic-944-2026-10-17.md): **SUPERADA PARCIALMENT** en l'estat de les PR i el tall de main, NO en decisions, errors reproduïts ni evidències de proves passades.
- Documentació de #944 (dossiers 00–19), #1067 (15,17,18,20–24), #1073 (19–20), #1083 (23–24), #1069 (19 UI) i #1072 (17 HTTP) recuperada com a **fotografies històriques traçables per SHA**. Consultar sempre el dossier 25 abans de reutilitzar estat i nombres de proves.
- [Auditoria independent de #1108](../../../00-control/04-auditories/2026-10-17-uc069-consolidacio-creuada-main-prs.md): evidència històrica, no certificació del nou tree.
- `sif/scripts/run-uc069-offline.sh --quick|--all`: runner de la candidata unificada (font test, no PASS fins execució real). Accés HTTP INTRANET (sis entrades) i SIF UC004 (una entrada) continuen amb **503 incondicional** abans de bootstrap.

## Mapatge d'efectes i límits

INTRANET UI/CSRF/sessió i actor → client HMAC V2 amb país/document/província i acceptació → receptor SIF (503 fins a autorització futura) → snapshot servidor + fingerprint → confirmació literal i recomputació → `InvoiceService` amb writer fiscal i verificació atòmica `billing_profile_history` + `sif_audit_event` → factura/claim/job documental. Replay exigeix mateixa evidència i UUID; no reemetre per PDF fallit. El cobrament posterior és un procés UC-002/003 independent.

Per dades/entorns: DDL existent a main `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`; execució física, migracions, permisos, locks i secrets **NO comprovats**. #942/#945 (fiscal internacional, WEB/PAY), #856 (N factures/1 CHARGE), #976 (manifest PAY) són fronts **no absorbits**.

## Estat separat

| Dimensió | Situació |
| --- | --- |
| DECISIÓ FUNCIONAL | ACORDADA a main |
| CODI UC004-V2 / INTRANET / SIF / evidència | **INTEGRAT A `main` per #1125**, encara desactivat amb 7×503 |
| TESTS VERSIONATS | **Integrats a `main`**; inspecció estàtica focal documentada, suite nativa completa **NO EXECUTADA / AJORNADA** (#1134) |
| MYSQL / HTTP / E2E / AEAT / SMTP / Redsys / hosting | **NO VERIFICAT** per aquesta integració |
| MERGE #1125 | **EXECUTAT** (commit `569ab4a566a066a446ffef265636c451f74da4ee`) |
| DDL / FTP / FLAGS / DEPLOY | **NO EXECUTAT** |
| UC-069 GLOBAL | **PARCIAL / NO-GO** |

No modificar `original/` ni `codi-drive/`, ni restaurar escriptures fiscals històriques. Els diagramas i fitxes anteriors no acrediten per si mateixos l'estat productiu.
