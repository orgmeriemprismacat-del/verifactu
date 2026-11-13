# DEC-AEAT-2004-NO-SUBSANACIO-2026-11-13-01 — Acceptació amb avís horari exempta de subsanació

**Data d'aprovació:** 13/11/2026. **Estat funcional:** ACORDADA EXPRESSAMENT per la responsable del SIF («fem això doncs que sigui legal i apunta-ho per posar-ho a la documentació del sif també»), després de revisar el cas real AEAT error 2004. **Àmbit:** PAY/SIF, parser VERI*FACTU, worker UC-077, incidències i reconciliació de respostes. **No autoritza desplegament automàtic.**

## Base normativa i significat precís

L'**AEAT**, *Validaciones y errores — Sistemas Informáticos de Facturación y Sistemas VERI*FACTU*, **v1.2.2 (08/04/2026)**, apartats **3.1.3, punt 20**, **3.1.4, punt 6**, i **4.3.1, pàgina 21**, preveu un avís admissible quan `FechaHoraHusoGenRegistro` és posterior a l'hora del sistema de l'AEAT fora del marge admès, **i l'exceptua expressament de la necessitat de subsanació**. No equiparar aquest supòsit amb altres errors admissibles que sí s'han de subsanar.

Font primària: [document oficial AEAT de validacions i errors v1.2.2](https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf). La resposta DEV de referència té `error_code=2004`, `estado_registro=AceptadoConErrores` i `estado_envio=ParcialmenteCorrecto`; el marge informat per aquella resposta era 240 segons. El marge és un paràmetre del servei AEAT, **no un llindar fiscal local per alterar XML**.

## Regla aprovada (excepció tancada)

Només s'activa si, conjuntament:

1. Resultat del registre `ACCEPTED_WITH_ERRORS` / `AceptadoConErrores`, i enviament `ParcialmenteCorrecto`.
2. `error_code` exacte `2004` (avís de `FechaHoraHusoGenRegistro`).
3. CSV no buit, `duplicate=false`, sense avís de control de flux ni cap marca independent `requires_review=true`.

**Resultat fiscal:** conservar `ACCEPTED_WITH_ERRORS` al registre, factura i intent, `SENT` a la cua, el codi 2004, la descripció original, el CSV, els hashes i els fitxers d'evidència. **Resultat operatiu:** `requires_review=false`, sense crear una incidència fiscal nova `AEAT_ACCEPTED_WITH_ERRORS` només per aquest avís; continuar l'ordre de transmissió respectant `TiempoEsperaEnvio` i els controls del worker. No generar subsanació, rectificativa, anul·lació ni reenviament per aquest únic motiu.

**Qualsevol altre cas** — altre codi, rebuig, duplicat, estat discordant, CSV absent, avís de flux, resposta dubtosa o pèrdua d'evidència — manté els controls existents i la revisió obligatòria. El 2004 **no converteix el registre en `ACCEPTED`**.

## Responsabilitats i regressions

- Nou classificador únic `sif/src/Aeat/AeatError2004Policy.php` consumit pel `ResponseParser`, `FiscalQueueProcessor`, `FiscalQueueIncidentRepository` i `AeatTerminalResponseConsistency`; no duplicar el criteri en diverses capes.
- Cap canvi en `issueInvoice`, numeració, ordre fiscal, hash, registre immutable, SQL schema ni la política de retry de transport.
- Les incidències **històriques** ja obertes no s'eliminen ni es tanquen automàticament. La revisió de l'històric requereix una conciliació separada, auditada i sense reemetre el registre.
- Diagnòstic tècnic del rellotge: revisar sincronització NTP, zona horària, offset entre clocks i conversió de `FechaHoraHusoGenRegistro`; no reescriure el timestamp signat/encadenat d'un registre existent.
- Tests: `sif/tests/run-aeat-2004-policy-no-db.php` i `sif/tests/Integration/AeatWorkflowTest.php` (cua, preservació d'evidències i negatius). La prova d'integració MySQL8/AEAT TEST s'ha d'executar abans d'activació.

## Alternatives rebutjades i estats

Es descarta subsanar un registre per avís 2004 exclusiu, degradar totes les respostes `ACCEPTED_WITH_ERRORS` a «sense revisió», editar el registre fiscal anterior, tancar incidències històriques per SQL i saltar la contenció de flux AEAT.

**DOCUMENTAT:** en aquesta decisió, registre canònic i [procediment del SIF](../../documentacio/07-operacio-i-desplegaments/PAY-SIF-AEAT-ERROR-2004-2026-11-13.md). **IMPLEMENTAT:** en la branca de la PR associada. **PROVAT:** smoke offline només quan hi hagi execució evidenciada; integració MySQL8 pendent. **VERIFICAT a Comvive/AEAT TEST:** pendent. **DESPLEGAT:** no. **Risc fiscal:** revalidar si l'AEAT modifica la seva especificació o el codi 2004; l'excepció només té l'abast anterior.

**Relacions:** complementa `DEC-UC077-WORKER-2026-10-26-01` i la gestió general d'incidències; no supera les obligacions de subsanació dels altres errors.
