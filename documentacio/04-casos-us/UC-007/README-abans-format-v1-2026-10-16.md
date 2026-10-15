# UC-007 · Consultar factura, estat i document

> **Port selectiu 11/10/2026:** aquest dossier prové de l'auditoria #301. Els resultats i SHAs que conté són històrics. La incorporació del guard de rols al `main` no equival a E2E, preproducció ni autorització de cutover. Cal verificar sempre el HEAD actual.


**Tall de contrast:** 09/10/2026, `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` (codi versionat, no servidor).
**Estat:** PARCIALMENT VALIDADA; **NO-GO** de cutover/desplegament; **producció NO VERIFICADA**.

- [00 — Fitxa funcional, inventari i quatre estats](00-fitxa-quatre-estats-i-inventari.md)
- [01 — UML ACTUAL DESENVOLUPAT / FINAL i traçabilitat per acció](01-uml-i-tracabilitat.md)
- [02 — Proves, evidències, decisions de reorganització i gates](02-proves-evidencies-i-gates.md)

## Continuïtat, sense reiniciar l'auditoria

- [PR #135](https://github.com/orgmeriemprismacat-del/verifactu/pull/135): **fusionada**, auditories i primeres correccions UC-007.
- [PR #191](https://github.com/orgmeriemprismacat-del/verifactu/pull/191): **fusionada**, consulta i relacions de rectificatives.
- [PR #219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219): **oberta / draft / divergent**, amb 59 fitxers de 5 àrees, incloent rutes documentals anteriors a la reorganització. **No fusionar sencera**; portar només peces revisades, amb proves.
- Les fitxes i UML previs són **històrics de consulta, no documentació automàticament vigent**: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md`, `documentacio-pendent-validacio/07-uml-integrat/uc-007-*.md`.
- Components intranet comuns de `intranet/` incorporats per UC-001 **es reutilitzen**: no duplicar-los. `original/` immutable, `codi-drive/` còpies contrast, `sif/` nucli existent.
- Aquesta branca de continuació només modifica un guard SIF compartit, el seu test i aquest dossier; no substitueix els adaptadors navegador i no promou els canvis de #219 en bloc.

Les vies externes alumne/empresa **UC-102/126** i l'acceptació E2E d'**AL-16/17/18** no es donen per implementades ni desplegades per la sola existència dels seus dissenys.

## Lot 2 independent — consulta/paginació i rectificatives

- [PR #321](https://github.com/orgmeriemprismacat-del/verifactu/pull/321): port selectiu des de #219 de cerca per lots **amb projecció abans de `has_more`**, `offset` intern i resolució transitiva de família A → R1 → R2. **Quatre fitxers; DRAFT; cap merge ni desplegament.**
- Evidència de codi i riscos: [control del lot 2](../../../00-control/04-auditories/uc-007-paginacio-i-rectificatives-2026-10-09.md) (el document només apareixerà a main quan s'integri el lot 2; vegeu la branca de la PR #321 mentre sigui draft).
- Els tests nous són **presents**, no **executats** en MySQL/CI. Falta auditar el cost d'escaneig, estabilitat d'`OFFSET` sota concurrència i visibilitat de branques laterals de rectificatives. No donar la UC per validada ni canviar les dates de desplegament.
