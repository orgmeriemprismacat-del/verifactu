> **Reconciliació de main (20/10/2026):** mentre es preparava la implementació, `main` ha passat de `2e896a69...` a `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, amb 7 commits / 21 paths UC087/UC116 i **cap dels paths UC049 afectat**. El nostre HEAD es recompondrà sobre aquest main sense importar dependències fiscals ni sobreescriure fitxers dels altres fronts. L'evidència nativa del lot és [64 PHP + 17 Node PASS](../../05-proves-i-evidencies/UC-049/2026-10-20-preflight-offline.json); l'antic registre de 15 controls estructurals és [aquí](../../05-proves-i-evidencies/UC-049/2026-10-20-main-static.json). Ni el nou main ni els tests habiliten SMTP o resolen permisos de receptor.\n\n# UC-049 · Enviar factura, document o avís per correu

**Estat al tall `main@2e896a69ed75921cf65d157b1264f8590341eec5` (20/10/2026): IMPLEMENTACIÓ PARCIAL; NO-GO funcional complet / NO VERIFICAT EN ENTORN / NO DESPLEGAT.**

Aquesta carpeta és la **revalidació del codi i dels límits observables** del UC-049, no una promoció de l'esborrany històric ni una autorització per enviar correus. Separa el **contingut, tipus i destinatari de la comunicació** (UC-049), el **motor d'outbox, claim, SMTP i intents** (UC-058), els **documents fiscals PDF/QR i la seva custòdia** (UC-055/078), l'**autorització de lectura** (UC-080) i la resta de casos productors (CURS, PACK, GRUP, REGAL, USOC, etc.).

> **Continuació executable (20/10/2026, PR #1188, EN BRANCA):** implementat preflight de factura PDF de només lectura amb actor FULL, `factura` + `factura_documents` + `fact_rels` + bytes de custòdia SHA-256; CLI DEV/TEST OFF per defecte i regressions PHP 64 PASS / Node 17 PASS offline. **No és un emissor SMTP ni encola cap missatge:** `send_allowed=false` sempre, `REVIEW_REQUIRED`. Dependències de polítiques de destinatari i PR #1017 intactes. [Dossier nou](03-prevalidacio-documental-executable-2026-10-20.md). El text històric inferior «5 fitxers / només doc» és **SUPERAT PARCIALMENT** per aquest lot; no per integració a main. Cap merge/deploy/flags/DDL.\n\n## Entrades vigents d'aquest dossier

- [01 · Auditoria, fitxa, recorregut, matriu de fitxers i dependències](01-auditoria-i-fitxa-vigent-2026-10-20.md).
- [02 · UML de casos, seqüència, classes, estats i activitats per superfície](02-uml-actual-final-2026-10-20.md).\n- [03 · Implementació read-only, proves i dependències de release](03-prevalidacio-documental-executable-2026-10-20.md).
- [Regressió estàtica executable (sense DB ni xarxa)](../../../sif/tests/Contract/uc049-mail-boundary-no-db.cjs): el mode normal verifica límits observables; `--strict` també exigeix el guard de GRUP propietat de #1017. Un resultat PASS **no** acredita l'ACL real ni l'entrega SMTP.
- [Evidència estructural i SHAs del tall](../../05-proves-i-evidencies/UC-049/2026-10-20-main-static.json).

## Històric no promogut automàticament

- [Fitxa funcional UC-049 v1.1](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-049.md), `7a5ecb06ab0c9143d5d642ad171ac8ba8dbf79ee`.
- [UML UC-049 històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-049-enviar-factura-document-avis-correu.md), `aef2d34e2e2012fbbb0d3688d6524a37d983f7d9`.

**SUPERADA PARCIALMENT** la qualificació històrica «només disseny / cap worker o custòdia implementats»: les peces concretes detallades al dossier **ja existeixen a `main`**. No queda superat el dèficit de selecció/autorització d'un **enviament manual general** ni les proves reals de destinatari, document, SMTP i entorn. Conservar íntegrament la font històrica.

**Regles de governança:** `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md` i la decisió acordada `DEC-UC078-FORMATS-2026-10-16-01` (PDF amb QR per destinatari; XML només AEAT). La política de variants genèriques d'UC-049 no es declara aprovada pel fet d'existir aquest dossier.

No s'ha fet merge, desplegament, FTP, migració de BD, activació de flags ni enviament SMTP.
