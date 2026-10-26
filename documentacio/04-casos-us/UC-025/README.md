# UC-025 / UC-025a — conciliació TPV i inspecció IDPAG

Font de desenvolupament: PR [#916](https://github.com/orgmeriemprismacat-del/verifactu/pull/916), encara no integrada a main.

- [Evidència signada IDPAG per DS_ORDER literal (21/10)](21-evidencia-signada-ordre-literal-2026-10-21.md): elimina associacions per col·lació de caixa i conserva les fonts WEB/SIF separades.
- [Identitat literal DS_ORDER a MySQL (21/10)](20-ds-order-exact-mysql-2026-10-21.md): les tres lectures TPV apliquen BINARY com la font Redsys canònica; prova no-DB i adaptació SQLite dels fixtures.

- [Contracte de resposta JSON tancat (22/10)](24-resposta-idpag-sense-metadades-internes-2026-10-22.md): bloqueja metadades i camps addicionals a l'arrel de la resposta.
- [Perfil TPV EUR amb imports coherents (22/10)](23-perfil-tpv-eur-import-original-2026-10-22.md): rebutja moneda no EUR i divergència Importe/Euros, parser V3 i regressions.
- [Llista tancada de camps consultables a IDPAG (22/10)](22-limit-camps-lectura-idpag-2026-10-22.md): impedeix que camps privats o fonts inesperades travessin el canal.
- [Validació de resposta completa UC-025a (21/10)](19-contracte-resposta-idpag-2026-10-21.md): evita fals èxit i camps sensibles inesperats al consumidor INTRANET.

- [Frontera de composició amb main, UC-086 i release #976 (21/10)](18-frontera-composicio-release-2026-10-21.md): fitxers propis, dependències excloses i comprovacions pendents abans de GO.

- [Origen Redsys del cobrament abans de MATCHED (21/10)](17-origen-redsys-cobrament-matched-2026-10-21.md): comprova mètode i canal, sense identificar transferències com a TPV.
- [Cursor i JSON d'IDPAG sense arrodoniment JS (21/10)](16-idpag-json-js-safe-2026-10-21.md): preserva els identificadors per damunt de 2^53-1 als resultats, la pàgina següent i els snapshots.
- [Seqüència de registres TPV (20/10)](15-sequencia-registres-signats-2026-10-20.md): número de registre no repetit, creixent i dins del màxim CSV abans de persistir.
- [Identitat d'IDPAG en MATCHED (20/10)](14-coherencia-idpag-pagament-notificacio-2026-10-20.md): no considerar conciliat un cobrament d'una altra matrícula.
- [IDPAG BIGINT i cursor exacte (20/10)](13-idpag-bigint-cursor-2026-10-20.md): consulta i paginació sense perdre precisió després del rang INT32.

- [Aïllament d'actor del replay TPV (20/10)](12-aillament-actor-replay-2026-10-20.md): un diagnòstic d'un altre operador no es pot recuperar coneixent-ne la clau.

- [Custòdia privada i permisos](11-custodia-tpv-permisos-2026-10-18.md): control de mode del fitxer i directori a cada reutilització.
- [Validació de files al servei SIF](10-validacio-files-tpv-sif-2026-10-18.md): validació independent d'ordre, moviment i data a l'API signada.
- [Intents i cua Redsys a UC-025a](09-intents-i-cua-redsys-idpag-2026-10-18.md): intents no liquidats, estats dels jobs i evidència signada vinculada al mateix IDPAG.
- [Validació de resposta COMPLETED](08-rebut-diagnostic-complet-2026-10-18.md): forma del UUID_RUN, identitat de files i totals de la resposta SIF.
- [Recuperació de revisió TPV en sessió](07-recuperacio-review-id-sessio-2026-10-18.md): mateix review_id després de recàrrega o timeout, separat per actor.
- [Compatibilitat UC-086 i transacció única](06-compatibilitat-uc086-transaccio-unica-2026-10-18.md): petició nova davant errors transitoris, prova causal i commit incert.
- [Continuació 18/10 — regressions i versions](05-continuacio-i-regressions-2026-10-18.md): format CSV V2, paginació IDPAG i evidència de proves.
- [Implementació del circuit diagnòstic](03-implementacio-circuit-diagnostic-2026-10-16.md): rutes, parser, custòdia, servei, inspecció, proves i dependència d'auditoria #927.
- [Configuració i acceptació posterior](04-configuracio-i-acceptacio-2026-10-16.md): cap configuració ni activació executada.
- [Reauditoria anterior i regressions](02-reauditoria-main-i-regressions-2026-10-16.md): fotografia preservada; els pendents de codi implementats després es detallen a 03.

UC-025 analitza un export TPV i persisteix diagnòstics; UC-025a consulta identitats i evidències. Cap de les dues crea cobraments, factures o devolucions des del fitxer, modifica IDPAG ni elimina inscripcions. Un IDPAG compartit i un MATCHED intern no proven, respectivament, doble cobrament o liquidació bancària.

**Estat:** codi del circuit diagnòstic desenvolupat en branca; integració coordinada, verificació amb MySQL, sessió/ACL reals, export bancari real i hosting pendents. No declarar la UC completa o desplegada.
