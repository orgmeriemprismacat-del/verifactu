# Tall de coordinació de les sis PR — 18/12/2026

Metadades GitHub consultades directament. Totes obertes, draft, no merged. Els resums de PR són declaracions dels autors, no verificació independent del codi.

| PR | Branca | HEAD | Commits | Propietat |
|---|---|---|---:|---|
| #2112 | feat/intra-consulta-alumne-2007-transitori | a48bd7d286afec704a85f9134f18ba2f788193f7 | 105 | Canvi curs, acadèmic, PAY, Moodle, avisos |
| #2113 | feat/2008-consulta-baixa-transitoria-20261128 | c82cf361c13a97fcc96ecb3782dc1d41d8a74c52 | 19 | Baixa, handoff econòmic, acadèmic |
| #2179 | feat/2006-transitori-edicio-pagament-notes | 3b7607ed5f596623732d73eced5282676cc1b584 | 118 | Titularitat, deute, enllaços |
| #2180 | feat/uc028-transitional-refund-boundary-20261211 | a1a0c50726ba1a8b3d21201ea3da0e1f53903ce4 | 30 | UC028, evidència retorn extern |
| #2181 | feat/2178-transitori-devolucions-pendents | dfaa1ecf0c18bbc6853e72dec247bb8227928a84 | 110 | FAC044, expedients, reserves, conciliació |
| #2182 | feat/1986-transitori-fons-compartits | 3f22e6aeb6beb38e798e2d98fa8ecb1bd93e35f0 | 134 | Writer, disponibilitat, fence, projector |

## Dependències i discrepàncies a verificar
- #2112 i #2113 apilades sobre #1956; no editar la branca pare des dels consumidors. #2112 informa NOT_AUTHORIZED i proves WASM/SQLite simulades; #2113 conserva confirmació bloquejada.
- #2179 informa font independent, banc/històrics i OTP real pendents. Els resums #2179/#2182 encara mencionen consentiment per destí. Contrastar la decisió posterior de no exigir consentiment en canvi de curs; no extrapolar a altres disposicions ni eliminar acreditació de titularitat.
- #2180/#2181: contracte UC028 adoptat segons resum, conciliació i PREPARE en mateixa transacció SIF reportats; verificar manifest, recover fins ACK i baseline autoritzat. No repetir REFUND.
- #2182: contracte usesTransitionalProjectionConnection(PDO): bool, mateix PDO; baseline pre-REFUND i reserva pròpia sota FLOW. Fence transversal de tots els escriptors, sessions no persistents i permisos WEB pendents segons resum històric; verificar HEAD actual.
- #2181: gates OFF, migració candidata, validació HTTP/MySQL concurrent pendent segons descripció.
- #2179 menciona #2198 com a emissor dependent. Verificar abans d'integrar.
- No confondre SHA citat al cos de PR amb HEAD actual; les descripcions contenen increments històrics.

## Matriu de treball paral·lel proposada
| Tasca | Branca suggerida independent | Límit |
|---|---|---|
| PHP 8.5 | audit/php85 | Inventari i compatibilitat; no canviar motors actius |
| Workers | test/workers | Tests i fixtures; incidències a propietari |
| Seguretat | audit/web-intra-security | Informe i fixes aïllats, no relaxar ACL/gates |
| Modals | audit/intra-modals | Contractes UI; coordinar #2112/#2113/#2179 |
| Moodle | audit/moodle | Acadèmic; no duplicar executor |
| PAGAMENT | audit/pagament-writers | Inventari de mutadors i fence; no writer alternatiu |
| SQL | audit/sql-indexes | EXPLAIN i propostes; no DDL executat |
| Sis PR | audit/transitional-prs | Revisió independent per SHA, no modificar branques alienes |

Assignació ChatGPT/Claude encara a confirmar. Cada agent ha d'indicar SHA base, propietari, fitxers, proves, bloquejos i handoff. No merge ni desplegament.
