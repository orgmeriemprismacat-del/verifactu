# UC-030 — DESENVOLUPAMENT COMPLET A MAIN · integració verificada 2026-10-28

## Resultat i SHA reals

**ESTAT: DESENVOLUPAMENT COMPLET A MAIN** per al perímetre propi UC-030 (anul·lació de registre improcedent amb UC074/075 i continuació estrictament revisada d'un rebuig terminal conegut). La responsable ha autoritzat expressament integrar la candidata completa; la [PR #1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391) consta **MERGED** a GitHub el `2026-10-28T02:54:26Z`.

- **Main anterior:** `8117e9524b660a9761363c1414963e0fcd8b23f4` (inclou UC035/031/053/007/128).
- **Candidata amb proves:** `bdbb27e78d16b417d6f0f998af8822a282ed0d97`.
- **Reconciliació additiva amb main:** `f146960e662107e6d9da4e6399a8919f532815bc`, pares `bdbb27e` i `8117e952`.
- **Merge real de la PR #1391:** `c3f1d2472221f97dac9278531e69687a951758f3`, pares `8117e9524b660a9761363c1414963e0fcd8b23f4` i `f146960e662107e6d9da4e6399a8919f532815bc`.
- **Arbre de la fusió:** `00e7fe79ef3b0ddc22ebab8a3377aab42fc7a86b`, igual a l'arbre de la candidata reconciliada. El `main` retornat per GitHub immediatament després del merge coincideix amb el SHA `c3f1d247`.
- **Delta respecte de main premerge:** 105 fitxers de codi, tests, decisió i evidències del recorregut UC030 i dependències directes. `original/` i `codi-drive/` conserven els arbres previs; cap dels fitxers nous d'UC035 és substituït.
- **Manifest PAY:** `sif/config/pay-domain-deployment.json` amb 1.318 entrades `sifFiles`: 1.294 de la base anterior, 18 noves d'UC035 i 6 d'UC030. `webFiles` i `webRuntimeFiles` sense canvis del delta030.

## Perímetre desenvolupat

Un sol selector de cua `FiscalQueueSchedulingHead` consumit per worker, claim i diagnòstics i compatible amb UC031, que distingeix el certificat UC031 `FISCAL_QUEUE_TERMINAL_RESOLVED` del justificant de revisió humana UC030 `AEAT_REJECTED_HEAD_REVIEWED`. Preserva el terminal `REJECTED/DEAD_LETTER`, l'històric i l'ordre FIFO; no reemet el predecessor ni el transforma en `SENT`. Manté HOLD, intent incert, errors, recuperació immutable i idempotència. Afegeix la descoberta operativa i la compatibilitat amb predecessor `SUBSANACIO` rebutjat, que UC075 ja admetia. Corregida la lectura de configuració privada abans d'avaluar el gate.

Aquests canvis no creen un nou writer fiscal, una nova sèrie, migració o cua alternativa; el successor `ANULACIO/RECHAZO_PREVIO` procedeix exclusivament del circuit existent UC074/075.

## Evidència i límits

[Resultats de la composició](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/README.md): **587 PASS PHP, 43 PASS JavaScript i 18 lint PASS, 0 FAIL** a la candidata, amb SQLite en memòria, transports i actors sintètics. La comparació postmerge és **estàtica de SHAs, arbres i manifest**; no s'ha presentat com una nova prova runtime. [Decisió d'integració expressa](../../../00-control/01-governanca/DEC-UC030-INTEGRACIO-MAIN-2026-10-28-02.md).

**Separació d'estats:** `DESENVOLUPAMENT COMPLET A MAIN` no equival a homologació d'entorn ni a disponibilitat operativa. MySQL 8 real, concurrència, hosting/CSRF/RBAC/HMAC/TLS, custòdia, navegador real, certificat, worker/transport i AEAT queden **NO EXECUTAT / AJORNAT** a [#1401](https://github.com/orgmeriemprismacat-del/verifactu/issues/1401). No es desplega, no es fa FTP, no s'executa DDL, no s'activen flags ni s'atribueix una ratificació fiscal/operativa de la continuació. Els gates UC030 romanen OFF per defecte.

**SUPERADA PER aquest tancament** la descripció de PR oberta, integració pendent o prohibició de merge dels dossiers històrics UC030, en l'àmbit estrictament de codi i autorització de la fusió. Les proves i decisions històriques es conserven sense editar-les retroactivament.
