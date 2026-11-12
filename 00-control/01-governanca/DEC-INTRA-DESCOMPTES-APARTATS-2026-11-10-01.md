# DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01

> **Actualització 12/11/2026 — SUPERADA PARCIALMENT PER** `DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01`: el contracte independent d’apartats al SIF, la cua novella, la integració visual i el bootstrap SMTP/cron estan implementats i provats localment (411 comprovacions). Es conserva el diagnòstic històric següent. El visor privat de titulacions, la paritat completa dels correus i l’enllaç UC020b continuen pendents; no s’acredita desplegament. Vegeu el procediment `INTRA-DEV-DESCOMPTES-POSADA-EN-SERVEI-2026-11-12.md` i l’estat real de la PR #1673.

**Data d'aprovació:** 10/11/2026.
**Estat de la decisió:** ACORDADA expressament per la responsable.
**Abast:** Intranet, apartat `/alumnes/validar-descomptes/`, USOC (UC019), documentació UC116/UC020b i docent novell (UC111), amb les seves entrades de consulta i decisió.
**Estat de lliurament:** documentada i implementada en branca [PR #1673](https://github.com/orgmeriemprismacat-del/verifactu/pull/1673); proves de codi parcials; **NO VERIFICADA** amb sessions/BD/SIF reals, **NO DESPLEGADA**.

## Decisió exacta

La **font única de rols** per a les accions de personal dins de «Validar descomptes» és `intra_dev.apartats`, identificada per la URL canònica `/alumnes/validar-descomptes/`:

- `ROLS_VISUALITZAR` autoritza obrir l'apartat i consultar llistats, metadades i estats **no sensibles**.
- `ROLS_EDITAR` autoritza sol·licitar accions administratives de decisió (aprovar/denegar), aplicar canvis comercials i demanar un accés de pagament subjecte a les comprovacions independents d'estat.
- L'actor, els rols actuals i la contrasenya de sessió es revaliden a la BD a cada petició. La visualització d'un botó no supleix autorització al servidor. Un rol d'edició no supleix el control de sessió/CSRF.

**No** utilitzar una segona llista per rol del tipus `SIF_USOC_MANAGE_ROLES`, `SIF_UC116_SECRETARY_ROLES`, `SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON` o noms d'ofici codificats per autoritzar l'apartat a INTRANET. Conservar claus antigues als carregadors de configuració no concedeix cap permís.

**Separació imprescindible:** la custòdia i lectura de justificants especialment sensibles, la prova de hash, els permisos *per expedient* revocables del SIF, HMAC entre servidors, idempotència, revisions de tarifa, controls de matrícula, flags de desplegament i seguretat WEB/PAY/SIF són **condicions operatives** diferents d'assignar rols al menú; no s'han d'eliminar per complir aquesta decisió. Els administradors de concessió de permisos de cas requereixen una política expressa d'abast independent: no s'atribueix per defecte a tots els editors.

## Compatibilitat amb decisions prèvies

Aquesta decisió **supera només el filtre de rols de lectura** limitat a noms `SECRETARIA/GESTIO/FACTURACIO` dins `UC116DiscountSummaryAccess::hasMetadataRole` establert en [DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17](DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md) per a les dues pantalles canòniques; el criteri de mínima exposició de dades i la prohibició d'inferir acreditació per una fila WEB continuen vigents. Els permisos dels apartats determinats han de permetre només els rols que realment pertoquin.

**No hi ha aprovació per habilitar els fluxos de pagament/SMTP, replicar els enllaços legacy públics ni lliurar documents al navegador sense concessió de cas.** L'objectiu funcional de paritat (inscripció, tarifa, enllaç, correu) es revisa a l'[auditoria de paritat](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-VALIDAR-DESCOMPTES-PARITAT-2026-11-10.md), amb bloquejos NO-GO explícits.

## Alternatives descartades

1. Afegir l'ID de superadministració o els rols habituals en cada `if` PHP: duplica i desincronitza `apartats`.
2. Eliminar l'autenticació del SIF i els grants per expedient: confon permís funcional amb accés a dades protegides.
3. Restaurar les escriptures GET/SMTP sincrònic de l'original: genera reintents duplicats i contingut privat exposat.

## Traçabilitat

`DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01` → UC019/UC020b/UC116/UC111 → `IntranetDiscountSectionAccess.php`, adaptadors i menús → PR #1673 → comprovació estàtica i test PHP offline pendent d'execució → HTTP/MySQL/SIF/SMTP pendents.

**Pendent tècnic abans de fusió funcional:** els serveis SIF encara poden aplicar `manage_roles` o `roles_by_action` com a filtre paral·lel de rols. No relaxar ni simular aquests permisos. Cal establir un contracte de delegació autenticada de l'autorització `apartats` a PAY/SIF i validar-ne el *fail-closed* i els grants per expedient, per no tenir dos mapes de rols incompatibles.

