# UC015/UC088 — Integració vigent i conciliació de la PR #1346

**Data:** 27/10/2026, Europe/Madrid. **Encàrrec:** la responsable pregunta
«llavors podem fer la integracio amb el main?», després del lliurament PACK de
la #1346. S'executa com a petició d'integració, respectant les decisions i els
fronts ja incorporats a main.

## Estat comprovat

La [PR #1349](https://github.com/orgmeriemprismacat-del/verifactu/pull/1349)
consta **MERGED** el 27/10/2026; commit de fusió
`0250a89b0a23af2a9180bfdfd51030052afe4d4a`, head reconciliat
`60f40ba50008cc0d04c0ca687d52ff8b61efdf36`. Els dos arbres Git coincideixen:
`f31d18f36bbfab7f9a215011fa6e8b2accfd98e0`.

El circuit PACK/GRUP de pagaments per receptor ja és a main. La #1346,
head `936e04eda30deed5a16a28d6ac0920536f82d4d3`, desenvolupava una alternativa
PACK sobre main `159745089`. La seva evidència de 15 escenaris és d'aquella
variant; no s'atribueix al codi diferent integrat per #1349.

## Conciliació

Es manté com a canònica la implementació ja integrada, sota
[DEC-UC088-IMPLEMENTACIO-2026-10-27-01](../../../00-control/01-governanca/DEC-UC088-IMPLEMENTACIO-2026-10-27-01.md)
i [DEC-UC088-FUSIO-2026-10-27-02](../../../00-control/01-governanca/DEC-UC088-FUSIO-2026-10-27-02.md).
La #1346 es retira com a alternativa superada, conservant els seus commits i
proves a GitHub. No es porta un segon circuit amb un altre flag a main.

| Necessitat del lliurament PACK | Implementació canònica de #1349 |
| --- | --- |
| Dades d'alumne inicials, edició del receptor i avís | Formulari compartit `pagina_confirmar_facturacio_receptor.php` i confirmació amb sessió/CSRF/nonce |
| Selecció i import autoritatius | `RecipientScopedCheckout`, API HMAC i `SharedRecipientScopeRepository` |
| Receptor independent de l'alumne/pagador | `SharedRecipientPartyBindingService`, binding separat; preserva `PARTICIPANT_PARTY_KEY` |
| DS_ORDER i UUID_PAYMENT separats | `SharedRecipientPaymentIntentService` i petició durable idempotent |
| Factures prèvies, part nova, descompte i fons | `RecipientScopedReceiptSettlementService` i motor fiscal/econòmic existent |
| Replay, estat, outbox i recuperació | Resultat SETTLED, status per intent, notificació per receptor i projecció postcommit |

Es conserva el criteri funcional expressat a la conversa anterior: «qualsevol
que posin en la pantalla de dades de facturació», amb dades d'alumne per defecte,
edició i avís. No hi ha una aprovació manual addicional de Secretaria. Cada
pagament conserva un únic receptor fiscal sota els gates UC087 vigents.

## Verificació d'aquesta conciliació

Sobre main `0250a89b0`, sense modificacions productives:

- **23 runners PHP PASS:** 22 polítiques UC088 i checkout WEB/PAY de 69 controls.
- **16 runners JavaScript PASS**, inclòs el retorn amb DOM/transport sintètics.
- Arbre de main idèntic al head reconciliat de #1349; diff documental únicament.

[Logs i resum reproduïble](../../05-proves-i-evidencies/UC-088/2026-10-27-pr1346-reconciliation.json).
La validació MySQL de #1349 —41 mètodes, inclosos concurrència i HTTP local—
es conserva a [l'evidència d'integració](../../05-proves-i-evidencies/UC-088/2026-10-27-main-integration.json);
**no s'ha repetit en aquesta conciliació documental**. Tampoc no s'ha repetit
la bateria global ni es declara verda la CI remota.

**IMPLEMENTAT I INTEGRAT A MAIN:** circuit actiu PACK/GRUP per receptor.
**ACCEPTACIÓ AL HOSTING / DESPLEGAMENT:** pendents. Flags OFF, sense DDL de
hosting, banc, SMTP o AEAT reals. UC023/047/058/087 i els controls UC130/UC020b
es conserven. Aquesta conciliació no altera regles fiscals ni publica una release.


**Composició final:** main ha avançat a `7628fd5ef` per #1351 (UC029a).
S'ha preservat íntegrament; l'únic conflicte és l'addenda del registre, resolta
conservant els dos encàrrecs. La diferència final d'aquesta PR respecte d'aquest
main continua limitada a documentació i evidència.
