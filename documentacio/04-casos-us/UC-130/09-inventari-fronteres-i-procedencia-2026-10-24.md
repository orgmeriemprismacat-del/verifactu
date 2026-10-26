# UC-130 — Mapa d'integració i procedència (24/10/2026)

**Tall:** main 175bb506144a2b13223f310a83e5a79e8eb4536f; PR #1301 documental, #1310 helper, #1287 WEB i #1099/#976 PAY/SIF, totes OPEN/DRAFT. Aquest document **no** afirma revisió de BD física ni hosting.

## Fonts consultades i classificació

| Font | Estat i acció |
|---|---|
| intranet/Intranet.php, blob main 0d6b91ef0951d6eb0a6877965343b5a526ac960f | Ja canònic i adaptat; inclou creació empresa/pagament legacy, NO editor UC-130; no copiar-lo en bloc |
| codi-drive/intranet-actual/Intranet.php, blob 1c264f683a9030c3e9954e0dd69dd6b42aeeef17 | Referència per comparar; no font executable ni destí |
| original/intranet/Intranet.php, blob 2aa4eeb9ced56f196c6119463623752e74c73356 | Històric immutable; no restaurar escriptures fiscals |
| web/database/migrations/2026_10_14_group_enrollment_idempotency.sql | Defineix group_enrollment_attempts per alta WEB (REQUEST_KEY, IDPAG, SMTP); **NO** és el journal del grup comercial UC-130 |
| web/database/migrations/2026_10_14_idpag_sequence.sql | Reserva global d'IDPAG entre escriptors WEB/INTRANET; **NO** és el futur identificador de grup comercial |
| intranet/Uc130GroupProposalPreview.php en PR #1310 | Helper pur amb inputs candidats, no motor tarifari, ruta, ACL, confirmació ni persistència. Promoció selectiva, no duplicar |
| UC-118 PR #1287 i UC-016 #1099/#976 | Propietaris de WEB/checkout/PAY/SIF; reconciliar, no fer implementacions competidores |

## Recorregut i propietaris

| Pas | UC-130 | Dependència autoritativa | Prohibició |
|---|---|---|---|
| Cercar i consultar | UI Intranet P0/P2/P6 | Lectors WEB/INTRA/SIF, rol real | No inferir grup comercial de IDPAG |
| Crear/afegir/retirar | Esborrany comercial | UC-107 per matrícula, empresa i places | No mutar ID_INSC/IDPAG originals |
| Tarificar | Preview automàtic i manual | UC-091 per curs/edició + pacte personal | No calcular tram transversal ni usar float |
| Confirmar | Una versió de membres+preus | Model comercial, locks, CSRF, idempotència, SIF | No afirmar atomicitat distribuïda |
| Pagar | Mostrar estat, enllaços i accions | UC-112/016/021/023/088 | No escriure CHARGE/factura |
| Primer cobrament | Bloquejar editor comercial | SIF per tots els membres | No bloquejar fraccions futures legítimes |
| Correccions | Derivar fora d'editor | UC-006/016a/016b i política fiscal | No reobrir silenciosament grup pagat |

## Dades i configuració que Codex ha d'inventariar

- Entitat/empresa, inscripcions, respGrups, grup acadèmic, dades comercials; fonts per curs/edició; pactes i vigència reals.
- Taules comercials inexistents/no acreditades versus taules WEB existents; planificar model additiu i històric d'adscripció exclusiva. **No aplicar migració**.
- Les relacions ID_INSC / IDPAG / fact_rels i payment_transaction/payment_allocation de SIF, receptor per pagament i cobertura de tots els participants.
- Motor InnoDB, ACL/rols i configuració per entorn, sempre sense secrets. Amb resultats incerts, REVIEW i cap canvi comercial.

**Conclusió:** no hi ha prova de pantalla UC-130 funcional a main; el helper #1310 és un component pur, no una integració. Proves HTTP, MySQL, E2E i SIF continuen NO EXECUTADES en aquest front documental.
