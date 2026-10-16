> **CONTINUACIÓ EXECUTABLE — 17/10/2026.** [07 · revalidació main, comparació amb origen, regressió de l'endpoint de trobades i gate de promocions](07-continuacio-auditoria-executable-2026-10-17.md) i [evidència offline d'aquest tall](../../05-proves-i-evidencies/UC-117/2026-10-17-continuacio-meeting-php-i-gate.md). Main fixat a `89859625f94629c56d83649cf7c62358a962f22d`. Nou test del PHP d'endpoint #953 **10/10 PASS** amb connector sintètic (només branca), preview personal main **27/27 PASS** amb blobs exactes, test estàtic actualitzat **7/7 fixtures PASS**, writer main i #978 **FAIL/GAP** per promocions amb pricing OFF. Aquest tall **SUPERADA PARCIALMENT** les referències anteriors d'àncora o SHA; no modifica codi runtime d'altres fronts. **UC PARCIAL / NO-GO.** Sense merge, desplegament, FTP, DDL ni flags.

> **Actualització posterior de proves (16/10/2026):** [Evidència d'execució PHP actual sobre blobs exactes](../../../documentacio/05-proves-i-evidencies/UC-117/2026-10-16-main-d86d-execucio-offline.md): 27/27 PHP preview personal **PASS**, 8/8 subprocessos PHP endpoint sintètic **PASS**, regressió UTC **PASS** sobre els blobs exactes de main, 10/10 PHP trobades **PASS només a la branca #953**, 7 lints PHP **PASS** i sintaxi Node del nou diagnòstic **PASS**. **SUPERADA PARCIALMENT PER aquesta reexecució** qualsevol indicació inferior de PHP offline «NO EXECUTAT» per aquests subrecorreguts concrets; MySQL, HTTP/hosting, pay/SIF, AEAT, concurrència i E2E continuen NO EXECUTATS. El bypass del writer continua **FAIL/GAP**. Cap merge ni flags.

> **REVALIDACIÓ VIGENT — 16/10/2026.** [06 · contrast main d86d, procedència, bypass de preu OFF i dependències](06-revalidacio-main-bypass-2026-10-16.md). **SUPERADA PARCIALMENT PER aquest tall** la frase antiga que situava tota la privacitat personal només a #957: #957 ara és CLOSED/UNMERGED, però l'endpoint, el helper i tres tests UC-117 tenen els mateixos blobs que `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. #953 (trobades), #967 (claim) i #978 (writer/fallback) continuen com a dependències en branca. [Regressió diagnòstica pricing OFF](../../../web/tests/uc117_promo_pricing_off_static_contract_test.cjs) és RED fins que el propietari corregeixi; no prova PHP ni autoritza merge. **UC PARCIAL, NO-GO; sense desplegament, migracions ni flags.**

# UC-117 · Cicle de vida de codis i drets futurs

**PARCIAL / NO-GO funcional.** Main revisat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` (16/10/2026). No desplegat ni verificat en entorn.

- [Implementació posterior del preview, release i contracte pendent](05-implementacio-preview-release-2026-10-16.md).
- [Reauditoria executable, procedència, defectes i dependències](04-reauditoria-executable-2026-10-16.md).
- [Primer contrast històric](01-contrast-main-2026-10-16.md): conservat; els estats d'integració i proves queden **SUPERADA PER** la reauditoria posterior.
- Previews: [#953](https://github.com/orgmeriemprismacat-del/verifactu/pull/953) i [#957](https://github.com/orgmeriemprismacat-del/verifactu/pull/957), encara en branca.
- Claim atòmic: [#967](https://github.com/orgmeriemprismacat-del/verifactu/pull/967), encara en branca.
- La [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md) i els UML d'aquella carpeta no s'han promocionat sense revalidació.

Aquest lot versiona regressions executables i evidència. No implementa un gestor universal ni modifica els fitxers runtime d'altres fronts. Vegeu els FAIL i els NO EXECUTAT al dossier abans de qualsevol integració.
