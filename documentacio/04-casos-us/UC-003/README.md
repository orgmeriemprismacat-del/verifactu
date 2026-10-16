# UC-003 — Processar cobrament Redsys asíncron

## Certificació de desenvolupament — 16/10/2026

**DESENVOLUPAMENT ACABAT per al nucli asíncron compartit UC-003**, per revisió estàtica de `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, sense executar proves per indicació expressa. **NO** implica acceptació E2E, GO d'entorn, activació o desplegament. Les UC productores/consumidores (UC-063 #960, UC-019 #902, UC-052 #919, UC-088 #962) mantenen els pendents de codi que els són propis.

[Certificació i inventari SHA](16-certificacio-desenvolupament-2026-10-16.md) · [Criteri general aprovat](../../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md).

**SUPERADA PARCIALMENT** la qualificació antiga de «desenvolupament pendent» quan es basava només en proves ajornades; les notes històriques i el NO-GO de desplegament següents es conserven.


## Revalidació consolidada 15/10/2026

[Auditoria i consolidació](auditoria-consolidacio-2026-10-14.md) · [evidència CLI](evidencia-cli-2026-10-14.json).

Base actual de consolidació: `main@d3a7f647770f2b9995502af99eb3f537f4d0399d`, que ja integra selectivament #898 (journal signat, lock per DS_ORDER, re-check del claim abans d'efectes i guards del worker). **UC-003 continua PARCIAL i sense GO PRE/PROD.**

El delta propi d'aquest dossier corregeix exclusivament la frontera del CLI i el seu comptatge terminal: opcions desconegudes/duplicades fallen abans de config/BD, i només un resultat coherent `ok=true + uuid_factura + uuid_payment` compta com a processat. No duplica `RedsysCallbackWorker`, callback, queue repository ni custòdia de #898.

Les proves de concurrència i recuperació postcommit **ja existeixen al main actual**: `RedsysIngressRecoveryTest` cobreix worker obsolet/reaper amb lock, i `ReviewedCourseReceiptSettlementTest::testFailureAfterCommitRecoversWithPersistedReceipt` cobreix retry després del commit sense segona F1/CHARGE. En aquesta represa s'han revisat estàticament, però **no s'han reexecutat amb MySQL**.

**SUPERADA PER aquesta revalidació**, només per als punts contrastats: les lectures antigues que presentaven fencing/resultat terminal/pre-effect claim guard com a absents. Es conserva íntegrament l'antecedent del 09/10 a continuació.

## Antecedent del 09/10/2026 — conservat

Reconciliació documental **del 09/10/2026**, creada sobre `main` a `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. No certifica producció ni acceptació final.

- [00 — Fitxa funcional, quatre estats i problemes](00-fitxa-funcional-quatre-estats.md)
- [01 — Fonts, inventari, diferències i traçabilitat](01-inventari-tra%C3%A7abilitat-i-reorganitzacio.md)
- [02 — UML ACTUAL (main) / DESENVOLUPAT / FINAL](02-uml-contrastats.md)
- [03 — Proves, evidències, dependències i condicions de merge](03-proves-riscos-i-gates.md)

**Fonts recuperades, no duplicades:** [PR #211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) (paquet 08/10), [#209](https://github.com/orgmeriemprismacat-del/verifactu/pull/209), [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) i [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) (fencing+DS_ORDER). La documentació històrica es conserva a `documentacio-pendent-validacio/` i la de #211 roman en la seva branca, sense qualificar-la de vigent a `main`.

**Decisions de preservació:** `original/` immutable; `sif/` no es copia ni mou; `codi-drive/` es manté com a evidència de procedència. Aquest PR és exclusivament documental i està destinat a revisió de Codex i els xats UC paral·lels.

**Nota de rutes:** el text base de la petició diu `documentacio/04-casos-us/UC-001/` a l'apartat de diagrames; s'interpreta com un error material, perquè aquesta auditoria correspon inequívocament a UC-003. S'ha usat `UC-003/` per no contaminar UC-001.
