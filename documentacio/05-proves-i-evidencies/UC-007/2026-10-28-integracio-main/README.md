# UC-007 · evidència d'integració a main · 28/10/2026

**Tipus de verificació:** revisió estàtica de codi i metadades Git/GitHub. **Cap runner, lint o prova d'entorn executat en aquesta integració.**

La PR #1395 està fusionada a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`, arbre `78f83eec8d2440f425e95cf14d1cb2ea16024484`, igual al HEAD reconciliat `d527b1eae5c989a73ba259620a096620024ae342`. Main immediatament anterior: `3fc0d618dd8d553dda7252dadea29c2206c19373`.

| Fitxer | Comprovació |
|---|---|
| [main-integration-verified.json](main-integration-verified.json) | Estat MERGED, SHA real de main, pares/arbre i els 69 paths exactes del lot |
| [runtime-review.json](runtime-review.json) | Contrast independent de 19 blobs, 119 entrades i dependències auxiliars al merge |
| [preservation-review.json](preservation-review.json) | Preservació de main fora del lot i registre anterior íntegre retirant només els blocs UC007 |

Les consultes de GitHub han llegit la PR, la ref de main, commits, arbres no truncats i comparacions entre SHA fixats. Comprovar hashes, coherència del manifest i contingut del registre no és una execució funcional de l'aplicació.

Els [resultats de la compleció](../2026-10-28-complecio/results.json), 208 PASS/0 FAIL i sintaxi acotada, i els [del primer lot](../2026-10-28/results.json), 81 casos, conserven les seves fonts i entorns. No s'han reexecutat aquí. #444/#1376/#696, regressions documentals/lint ajornats, MySQL i acceptació d'entorn continuen NO EXECUTAT.

[Certificació, recorregut, SHA, abast i límits](../../../04-casos-us/UC-007/2026-10-28-integracio-main.md). Sense desplegament, FTP, DDL, migracions, canvis de dades, flags ni serveis reals. Les actualitzacions documentals de tancament no alteren els blobs del codi certificat.
