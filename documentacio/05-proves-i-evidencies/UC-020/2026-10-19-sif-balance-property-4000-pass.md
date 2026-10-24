# UC-020 · Evidència 4.000 propietats aritmètiques del saldo SIF

**Data:** 2026-10-19. **Baseline:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Lloc:** PHP 8.4.24 local, només dades sintètiques.

**Blobs exactes executats:**
- `sif/src/Service/RedsysCourseSifBalanceGuard.php@9e3084b629a39028b0c1eb5104bd69f19a894cc9`
- `sif/src/Exception/SifException.php@666b776e462322f5112b52908a178e9a026cc979`
- `sif/tests/run-uc020-balance-conservation-property-offline.php@032dbe74d49e14353404886dc475ed1c89767cd3`

Cada font s'ha comprovat amb `git hash-object`, igual al blob GitHub corresponent. El guard s'executa com a PHP de producció sense copiar-ne la lògica econòmica dins del runner.

```sh
php -l sif/src/Service/RedsysCourseSifBalanceGuard.php
php -l sif/tests/run-uc020-balance-conservation-property-offline.php
php sif/tests/run-uc020-balance-conservation-property-offline.php
```

**Resultat:** `UC-020 SIF course balance conservation: 4000 PASS / 0 FAIL (no DB)` · **exit 0** · **2/2 lint PASS**.

**Distribució:** 800 SIF-only, 800 sumes SIF + obertura històrica autoritzada, 800 replays amb primera intenció congelada, 800 negatives/positives sobre obertura no migrada, i 800 negatives quan resta una quota que podria ser falsejada en un cèntim. La llavor fixa `20261019` permet repetir els casos.

**Límit:** aquest fixture no simula ni prova l'atomicitat de l'escriptura d'un rebut/factura, ni compara amb dues sessions MySQL reals. No valida la política de traspassos entre pagadors/IDPAG; només conserva aritmèticament els imports SIF/legacy verificats. La validació conjunta dels fronts #1060/#1143/#976 i tots els entorns continua PENDENT. CI GitHub només es considerarà verificat quan disposi de passos executats; no transferir-li el resultat local.

**Estat:** TEST nou en PR #1162 DRAFT. Sense merge, DDL, migració, flags, Redsys, SMTP ni desplegament. [Dossier](../../04-casos-us/UC-020/2026-10-19-balance-conservation-property.md).
