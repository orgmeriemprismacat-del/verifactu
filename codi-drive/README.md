# Còpies de codi PrisMa per contrastar la integració SIF

## Avís de vigència — 14/10/2026

**Document de contrast, amb inventaris i conclusions històrics; no és una certificació de l'estat actual ni del desplegament.** El recompte de fitxers i PHP de l'apartat «Tall d'inventari» és exclusivament la fotografia del **15/09/2026**. La comparació inicial dels 25 fitxers i les qualificacions de les carpetes descriuen aquell tall: no s'han de reutilitzar com si fossin una auditoria del `main` actual.

En particular, la denominació d'`intranet-actual` com a «sense canvis VERI*FACTU» a la taula següent **ha quedat superada com a descripció vigent**: en revisions posteriors s'hi han observat clients SIF. Això no acredita que tots els circuits estiguin connectats, provats de cap a cap o desplegats. Per a les implementacions desenvolupades, contrastar `intranet/`, `web/` i `sif/`, el commit revisat, els dossiers UC i les proves; per a la versió real en producció, exigir evidència independent de l'entorn.

Les dades i afirmacions datades de més avall **es conserven deliberadament** per traçabilitat; no s'ha recalculat l'inventari. La documentació històrica pendent de revalidació és a [`documentacio-pendent-validacio/`](../documentacio-pendent-validacio/README.md); la documentació revisada s'organitza a [`documentacio/`](../documentacio/README.md).

Aquest directori conserva còpies locals de diferents aplicacions PrisMa. No és el nou nucli SIF i no s'ha de desplegar directament des d'aquí. Serveix per identificar els punts de pagament i facturació que s'han d'adaptar al SIF centralitzat a `pay.prisma.cat`.

## Rol dins del projecte

**EVIDÈNCIA LEGACY / REFERÈNCIA — NO CODI DESPLEGABLE DEL SIF.**

Aquest directori serveix per respondre quatre preguntes: què fa avui cada sistema, on hi ha mutacions fiscals/econòmiques, quina dada és necessària per al SIF i quan es pot retirar o bloquejar el comportament antic.

La migració correcta no consisteix a copiar tot el legacy al SIF. Cal identificar la responsabilitat, implementar-la a la frontera correcta, provar-la i retirar la mutació antiga quan hi hagi evidència suficient.

## Carpetes i significat

| Carpeta | Significat declarat | Ús en l'anàlisi |
| --- | --- | --- |
| `intranet-nova-canvis-verifactu` | Proposta d'intranet amb canvis VERI*FACTU | Candidata que s'ha de comparar amb `intranet-actual`; no es considera integrada només pel nom. |
| `pay-prisma-cat-canvis-verifactu` | Proposta de `pay.prisma.cat` amb canvis VERI*FACTU | Candidata de pagament; s'ha de connectar amb el nucli `sif/`. |
| `intranet-actual` | Intranet actual sense canvis VERI*FACTU | Font del flux intern de pagaments, factures, devolucions, baixes, entitats, descomptes i reclamacions. |
| `web-actual` | Web/ecommerce actual sense canvis VERI*FACTU | Font d'inscripcions, productes, pàgines de pagament, Redsys i callbacks llegats. |
| `intranet-alumne-actual` | Intranet d'alumnes actual sense canvis VERI*FACTU | Canal de consulta i generació d'enllaços de pagament. |
| `old-intranet` | Intranet vella sense canvis VERI*FACTU | Històric procedimental i referència de migració. |
| `intranet-collaboradors` | Intranet de tutors/col·laboradors sense canvis VERI*FACTU | Circuit adjacent de cobraments i factures de proveïdors/tutors; no s'equipara a vendes SIF. |

## Tall d'inventari del 2026-09-15

| Carpeta | Fitxers totals | PHP |
| --- | ---: | ---: |
| `intranet-nova-canvis-verifactu` | 2 | 2 |
| `pay-prisma-cat-canvis-verifactu` | 23 | 23 |
| `intranet-actual` | 1.638 | 342 |
| `web-actual` | 792 | 443 |
| `intranet-alumne-actual` | 101 | 60 |
| `old-intranet` | 769 | 579 |
| `intranet-collaboradors` | 3.523 | 471 |
| **Total** | **6.848** | **1.920** |

Els 1.920 PHP inclouen còpies datades, proves, biblioteques incorporades i els 25 fitxers candidats. El recompte no equival a 1.920 components de domini ni a 1.920 fitxers que s'hagin de migrar.

## Resultat de la comparació inicial

S'han comparat els 25 PHP de les dues carpetes candidates amb l'homòleg de `intranet-actual` o `web-actual` quan existeix:

- 14 fitxers són idèntics;
- 8 fitxers són diferents;
- 3 fitxers no tenen homòleg directe amb el mateix camí funcional;
- no s'ha detectat cap crida a `POST /api/factures/issue`, `POST /api/payments/register` ni `POST /api/redsys/callback`.

Per tant, les carpetes candidates expressen una intenció de canvi, però encara no demostren la substitució completa de les escriptures llegades per adaptadors cap al SIF. El detall és a `documentacio-pendent-validacio/04-estat-final/37-auditoria-comparativa-codi-drive.md` (document històric pendent de revalidar).

## Frontera arquitectònica acordada

La intranet i la web continuen sent canals de negoci. L'apartat de pagament que avui executen s'ha de programar al SIF de `pay.prisma.cat`:

```text
intranet / web / intranet alumne
              |
              v
adaptador autenticat de servidor
              |
              v
SIF a pay.prisma.cat -> factura, cobrament, Redsys, documents i traça fiscal
```

Les bases de dades llegades aporten la instantània necessària o reben una sincronització posterior al commit SIF. No són la font de veritat d'una factura SIF emesa.

## Seguretat i ús del directori

Les còpies actuals poden contenir configuració o literals sensibles. Els patrons de fitxers `parametres-connexio*.php` estan ignorats, però això no garanteix que la resta del codi estigui sanejat. Abans d'afegir qualsevol còpia a Git cal fer una revisió de secrets, eliminar credencials del codi i carregar-les des d'un magatzem o entorn protegit.

No s'ha de fer commit, push ni desplegament d'aquestes carpetes sense una decisió explícita i una revisió prèvia.


## Revisió global de codi — 25/09/2026

[Informe, fonts i rutes del tall actual](../00-control/revisio-codi-drive-2026-09-25/informe.md). Inventari complet i escaneig estàtic de les set aplicacions, amb lectura semàntica dirigida i pendents de cobertura explícits. Abans de preguntar dades d’un UC, consultar aquest índex, llegir el codi específic i contrastar les decisions ja documentades. No implica validació funcional de tots els casos.


## Criteri de retirada del legacy

Una mutació antiga només s'ha de retirar o bloquejar quan el flux substitut:

1. està implementat al SIF o adaptador corresponent;
2. conserva les dades necessàries;
3. té idempotència i auditoria adequades;
4. passa proves del cas;
5. disposa d'evidència de l'entorn necessari;
6. té estratègia de rollback/reconciliació.

Fins aleshores, el codi legacy és evidència de comportament i risc, no especificació del disseny objectiu.
