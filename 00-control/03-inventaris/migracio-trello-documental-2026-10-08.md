# Migració de la documentació Trello — 2026-10-08

**Base:** 59109c4a11b0230ccdd2650808f31c86211d82b5

Es traslladen 13 documents Markdown de `00-control/trello/` a `00-control/07-integracions/trello/`. El contingut de cada nou fitxer conserva el SHA de blob original i es deixa un pont a cada ruta antiga. `trello-import/` amb el seu PHP no es mou ni es modifica.

| Origen | Destí | SHA conservat |
|---|---|---|
| `00-control/trello/01-control-projecte.md` | `00-control/07-integracions/trello/01-control-projecte.md` | `7ec34e8c5bddfac9360905b8fed2c79773948974` |
| `00-control/trello/02a-casos-us.md` | `00-control/07-integracions/trello/02a-casos-us.md` | `e4b7a92312a1e799e700d904ac0928cdcdb8f338` |
| `00-control/trello/02b-fitxes-funcionals.md` | `00-control/07-integracions/trello/02b-fitxes-funcionals.md` | `40541c8660fa23e53d786ed6863fa5e6d3384774` |
| `00-control/trello/03-desenvolupament-sif-bd-api.md` | `00-control/07-integracions/trello/03-desenvolupament-sif-bd-api.md` | `a22df0b6789b95504c21d94e5ed48134f7184f71` |
| `00-control/trello/04-intranet-interficie-notificacions.md` | `00-control/07-integracions/trello/04-intranet-interficie-notificacions.md` | `e1b687f84c6126f37fa1895e1d58bde2c519ec41` |
| `00-control/trello/05-proves-entorns-produccio.md` | `00-control/07-integracions/trello/05-proves-entorns-produccio.md` | `25c56d99bd866838ebce195ab40d8116533aa308` |
| `00-control/trello/06-sif-pay-prisma.md` | `00-control/07-integracions/trello/06-sif-pay-prisma.md` | `ac59715f609558e0d49427d7bd9787a37033104a` |
| `00-control/trello/07-pagaments-redsys-conciliacio.md` | `00-control/07-integracions/trello/07-pagaments-redsys-conciliacio.md` | `9b7f5296708aa3b1eccfb3c05b717c6f22ae4d5a` |
| `00-control/trello/08-documentacio-manuals-auditoria.md` | `00-control/07-integracions/trello/08-documentacio-manuals-auditoria.md` | `5a1058b24ec923ebaffe31c0a53f3ddfaddd6a24` |
| `00-control/trello/09-web-ecommerce-checkout.md` | `00-control/07-integracions/trello/09-web-ecommerce-checkout.md` | `056a72e5cc71b7a13209cb9e1471f09bb7ee037b` |
| `00-control/trello/10-migracio-historic-legacy.md` | `00-control/07-integracions/trello/10-migracio-historic-legacy.md` | `08cbe0b2d266aa475aad20e23c7bad25b5fbf3be` |
| `00-control/trello/11-aeat-registre-fiscal.md` | `00-control/07-integracions/trello/11-aeat-registre-fiscal.md` | `3f28da737ac5fae646a5fa7bf9c5f13d208a8d56` |
| `00-control/trello/README.md` | `00-control/07-integracions/trello/README.md` | `b3cf35b2b767766c21f62f6507f1e72b2edc5d5e` |

**Validació requerida:** 13 SHA iguals, 13 ponts presents, cap modificació a `sif/`, `original/` o `.github/` ni a `00-control/trello-import/`. No confondre aquest inventari estàtic amb les targetes vives de Trello.
