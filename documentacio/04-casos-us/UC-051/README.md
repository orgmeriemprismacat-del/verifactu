> **Continuació vigent:** [completament del receptor](2026-10-16-completament-receptor.md). Nucli propi implementat en candidata #968; resposta 5xx sanititzada, bootstrap protegit i resposta única després de release. Sis runners offline PASS, inclosa frontera 15/15. Això supera només la qualificació anterior de desenvolupament propi; integració, proves d'entorn i dependències continuen pendents. No és autorització ni certificació d'explotació.

# UC-051 · Callback Redsys denegat, tardà, duplicat o contradictori

**Codi de les correccions implementat en la candidata #968 sobre main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; no fusionat ni desplegat. UC global PARCIAL / NO-GO PRE-PROD.**

- [Recuperació de quarantena i incidència](2026-10-16-recuperacio-quarantena.md): regla vigent de la candidata, fases de commit, reintents i limitacions.
- [Reauditoria del recorregut i procedència](2026-10-16-reauditoria-main-i-proves.md): callback, persistència, consumidors, comparació Drive/original i proves anteriors.
- [Fonts admeses a la creació genèrica](2026-10-16-gate-intent-generic.md): 422 per CURS/USOC_ALUMNE/GRUP/REGAL; vies dedicades preservades.
- [Dossier antecedent revalidat de #917](2026-10-15-auditoria-callback-redsys.md): font històrica conservada; les fotografies de branca no equivalen a main actual.
- [Evidència de recuperació](evidencia-recuperacio-2026-10-16.json) i [evidència anterior](evidencia-reauditoria-2026-10-16.json).

Reproducció sense BD: `php sif/tests/run-uc051-offline.php` (cinc runners). MySQL: `php sif/tests/run-redsys-callback-review-tests.php`, **només en una BD de test efímera autoritzada**, no executat en aquesta passada.

Abans de donar la UC per completada: integració expressament autoritzada; MySQL i persistència real; HTTP/HMAC; dues ordres/dos workers, fraccions legítimes i factura prèvia; conciliació bancària; verificació dels consumidors i de configuració/cutover legacy. #994, #919 i #852 mantenen els seus àmbits. Cap devolució, factura o notificació es dona per feta només pel callback.

Decisions canòniques: DEC-REDSYS-2026-10-12-01, DEC-REDSYS-REVIEW-FIRST-2026-10-12-01 i DEC-FRAC-2026-10-11-01/05. Històrics preservats amb precedència explícita; original/ i codi-drive/ no modificats.
