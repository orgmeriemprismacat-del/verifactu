# UC-090 — Contrast del preu complet del contracte abans de rectificar

**27/10/2026 · Addenda al dossier 26 · PR #1295, DESENVOLUPAMENT PENDENT global.** Base: `0b724d5364b8bd16174640d99e1c59f8ab1503ed`. No es fusiona a main, no s'aplica SQL ni s'activen flags.

## Problema resolt

Una F1 original d'una sola línia pot correspondre només a una fracció. El fet que sigui l'única factura emesa fins al moment no demostra que el seu total sigui el preu complet del curs. Un cobrament de 50,00 € amb F1 de 50,00 € sobre un contracte de 100,00 € no es pot convertir en un contracte de 50,00 € per calcular una rebaixa posterior.

`LateDiscountRecordedFiscalSource` ara exigeix la materialització canònica de la línia fiscal en `operation_line_invoice_link` (`MATERIALISED_AS`), `commercial_operation_line` i `commercial_operation`, llegida sota lock. Reutilitza **sense modificar-lo** `CourseCommercialReceiptScope`, que distingeix el contracte CURS de l'esdeveniment CURS_PAYMENT i contrasta el snapshot congelat `contract_total`, `paid_before`, `requested_amount`, ID_INSC i IDPAG. No utilitza el catàleg de preus actual ni inventa un contracte a partir de la factura.

El preu complet resolt ha de coincidir exactament en cèntims amb `before_net_cents` de la concessió. L'operació comercial absent, ambigua, d'una altra matrícula, amb float o amb total diferent no pot continuar cap a l'emissor. També es comprova durant la consulta històrica del resultat; una prova comercial que no es pot recuperar requereix revisió, no una afirmació d'èxit.

## Casos diferenciats

- **F1 completa de 100,00 €, 50,00 € pagats, descompte concedit de 20,00 €:** el tram fiscal pot previsualitzar una reducció de 20,00 €. No declara cap devolució; el deute i la liquidació es resolen separadament.
- **F1 d'una fracció de 50,00 €, contracte congelat de 100,00 €:** es rebutja el subflux de preu complet. Cal un pla comercial/fiscal específic de fraccions, no reinterpretar els 50,00 € com a preu total.
- **PACK/GRUP o més d'una materialització comercial:** aquest subflux CURS no pressuposa una assignació. Continua pendent el recorregut N:M corresponent.

La pantalla explica aquest abast explícitament. Aquest increment **és una protecció del recorregut fiscal simple, no una implementació del recorregut multifracció**.

## Proves reproduïdes

S'han reexecutat els mateixos set runners de la fase fiscal sobre el codi final: **319 PASS / 0 FAIL, sense stderr**. El runner de font/orquestració/recuperació passa de 95 a **108** comprovacions; executa les tres classes reals UC-090 i ara també el `CourseCommercialReceiptScope` canònic real, amb PDO i altres dependències simulades.

Les 13 comprovacions addicionals cobreixen contracte absent/ambigu, matrícula diferent, import float, preu total discrepant, F1 parcial que no és contracte i F1 completa amb cobrament parcial. La xifra 319 **substitueix**, no se suma, a les 306 comprovacions del dossier 26. Els tres PHP modificats i la dependència canònica intacta superen lint.

Blobs finals provats:

| Fitxer | SHA blob Git |
|---|---|
| `sif/src/Service/LateDiscountRecordedFiscalSource.php` | `55efd0bfe6f56197248293902db66f6d73e88e58` |
| `sif/tests/Unit/LateDiscountFiscalWorkflowContractTest.php` | `c4e29cf5d975fb3b9add7c1cb1c75777c566380a` |
| `intranet/uc090-correccio-fiscal.php` | `cedc74c281788dc5e3419221262dcd08845eefb1` |
| Dependència intacta `CourseCommercialReceiptScope.php` | `a7d75f5001d0108b091014277f59bd4cb5cfb3d6` |

GitHub ha retornat el mateix arbre `84693387f44574b61f22317e358e446fb057e8ea` en reconstruir els tres paths amb els SHA dels fitxers locals provats. La resta de fonts/config/tests són els blobs del dossier 26. [Evidència reproduïble d'aquest lot](../../05-proves-i-evidencies/UC-090/2026-10-27-full-contract-fiscal-guard.json).

**Límits:** PHP 8.4.24; el runner del guard de fingerprints compartit continua utilitzant el substitut local de mb_strlen descrit al dossier 26 (no versionat, fixtures ASCII); no es certifica mbstring natiu. HTTP local només cobreix rutes desactivades. Sense MySQL real, SQL executat, concurrència real, emissió fiscal real, HMAC amb DB al hosting, SMTP, banca o AEAT. La composició completa del runtime nadiu no s'ha executat.

## Estat global

El recorregut fiscal simple està connectat en codi, però UC-090 continua amb mancances de codi: consolidació dels productors prepagament, concessió/conciliació/fiscalitat N:M, dret liquidable després de rectificar, resposta autenticada del pagador/representant, execució canònica de saldo/devolució i dispatcher de notificacions. No són només proves d'entorn pendents. No es modifica l'estat global a DESENVOLUPAMENT COMPLET.
