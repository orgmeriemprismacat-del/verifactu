# DEC-MIG-PACK-FINAL-2027-01-01-01 — Pas final independent de normalització PACK

**ACORDADA quant al pas final** per Meriem el 01/01/2027: «perfecte, deixeho preparat com a pas final de la migracio», després de recuperar la decisió comercial de 10/12/2026. **No és una ordre d'execució ni de modificació de dades actual.** No interrompre/reiniciar la migració ni editar el migrador, els seus manifests, fitxers d'estat o empremtes. Alternativa descartada: recalcular tots els packs en bloc amb la tarifa d'avui o afegir un job al pla fiscal actiu.

## Regla recuperada

- PACK amb preu fix original; repartiment comercial d'A_PAGAR entre els cursos segons la proporció del preu individual original vigent en matricular-se. Exactitud en cèntims: quocient enter i cèntims sobrants segons resta major, empat ID numèric (criteri tècnic explícit del previsualitzador). Exemple 90 + 70, pack 120: 67,50 + 52,50.
- No confondre amb l'ordre de repartiment del **cobrament**: es manté l'ordre numèric d'inscripció de DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01 i DEC-MANUAL-SHARED-ORDER-2026-10-12-01. En el pla, PAGAMENT és una proposta de projecció, no una escriptura de fons SIF, ni una acreditació bancària. El total pagat, pendent i excés a l'ID original no varien. Despeses de gestió acreditades fora de la proporció i al mateix ID.
- Estats 0/1 vigents; D/d ignorats; C substituïts i X baixes intactes. Si la família conserva C/X i una part vigent, revisió de composició abans de qualsevol normalització. Duplicats, proves, membres mixtos, imports amb ambigüitat, preus absents, discrepàncies de catàleg o històrics sense prova no s'aproven automàticament.
- Fotografia 10/12 (no cens actual): 324 famílies, 253 candidates, 53 històriques, 18 duplicats/proves. La previsualització de 509 inscripcions va conservar totals; 233/253 coincidien amb DEV; 20 ajornades. No publicar IDs reals ni convertir aquesta fotografia en manifest executiu.
- Només WEB inscripcions en un futur delta comercial separat. GESTIO queda com a font original; no modificar factura, línia, PDF, registre AEAT, hash, número, CHARGE, REFUND, moviment, assignació o procedència. Respectar DEC-MIG-DEV-PERIMETRE-2026-12-31-13 (inscripcions/factures; el catàleg es consulta només com a evidència, no es migra).

## Seqüència i límits

1. Finalitzar els plans de producció i aturar els crons del migrador. Completar la conciliació fiscal independent de sis plans i custodiar-ne el report.
2. Nou lector privat independent, amb les connexions pinades existents i transaccions READ ONLY, dos recorreguts per IDPAG de GESTIO i WEB, proves del preu històric i observació d'evidències SIF. Els reports no contenen noms, correus, documents identificatius o observacions lliures. Conserva empremtes i import abans/després per membre i diferencia candidats comercials, casos amb pagament/factura/fons/intent, snapshots immutables i revisió.
3. **Bloqueig de paritat a resoldre abans d'aplicar:** el blob de main `0f03cffc5c9f12b969073a84ad841fbc7b1e3b32` de `web/app/inc/PackEnrollmentMoneyAllocator.php` distribueix per ordre greedy (primer curs fins a base completa), no proporcional. El checkout l'invoca a `web/public/ajax/enviarInscripcioPack.php`. Cal corregir i verificar alta nova, mirall privat PAY i consumidors dels snapshots en un canvi propi; no es toca runtime en aquest pas de migració.
4. La conciliació final SIF i el journal immutable `prisma_web_origin` comparen el valor/font original. Qualsevol aplicació futura exigeix un lot comercial segregat amb aprovació sobre el hash d'un pla concret, precondicions i relectura, diari reversible de delta (no reescriure claim original), i reconciliació posterior amb el delta explícit. En casos pagats o facturats, decidir el tractament de l'obligació comercial i les projeccions sense alterar els moviments ni documents originals. Ni l'absència d'evidència SIF a les consultes acotades ni el resultat estable habiliten cap UPDATE.
5. Sense adjudicar execució abans de veure el cens real, sense SQL d'escriptura, sense activació, sense cap flag. Qualsevol aplicació requereix aprovació posterior del manifest i implementació del propietari que garanteixi idempotència/traça i conciliació de les projeccions. No GO de finalització fiscal.

## Traçabilitat i lliurament

- [Runbook del pas final](../../documentacio/07-operacio-i-desplegaments/PROD-PACK-FINAL-NORMALIZATION-2027-01-01.md).
- Codi nou a `sif/private/pack-final-normalization/`, fora del migrador actiu. No s'edita cap path de `sif/private/migration/`.
- DOCUMENTAT i IMPLEMENTAT: lector/planificador de previsualització (no executor d'aplicació). PROVAT: contractes purs PHP 8.3 WASM, parseig local; no és prova MySQL/FTP. VERIFICAT/ DESPLEGAT: NO. No canvi d'ACL, flags ni dades, cap efecte funcional de runtime d'INTRANET; l'inventari funcional no canvia. Pendent paritat nova WEB i validació amb report real.

> **SUPERADA PARCIALMENT PER [DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01](DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01.md)** quant al moment i perímetre d'execució del repartiment històric en bloc: diferit al canvi de curs. No es cancel·len originals, reconstrucció econòmica ni conciliacions ja executades. Es conserva la decisió tècnica anterior com a traçabilitat.
