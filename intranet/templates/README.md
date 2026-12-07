# Inventari de plantilles privades d’INTRANET · 04/11/2026

Origen seleccionat: `codi-drive/intranet-actual/templates/`, amb fallback
selectiu a `original/intranet/templates/` per a fitxers que hi falten.
Per a `dadesNecesariesInscripcio.php`, es reutilitza el contingut revisat
a `web/app/templates/dades/`. Els fitxers de procedència són només una
referència d'importació: la còpia canònica és `intranet/templates/`.

Codi canònic: `app/Template.php`, `app/IntranetPrivateTemplatePath.php`;
no es copien plantilles ni codi PHP a `public/`. Els 21 `include`
literalment referenciats per Template s'han convertit a resolució absoluta
amb control contra traversal i symlinks. S'han trobat 18 templates
amb font versionada i **3 absents**:

- `templates/inscripcions/dades/dadesNecesariesVerificacioDescompte.php`
- `templates/inscripcions/enviaments/inscripcio.php`
- `templates/inscripcions/enviaments/novell_usoc.php`

**BLOQUEIG OPERATIU:** falta recuperar del servidor la font efectiva d'aquestes
3 plantilles. El resolutor no inventa ni envia plantilles
incompletes: falla amb `INTRANET_TEMPLATE_NOT_AVAILABLE` (503).
No aprovar `main` ni un desplegament fins a recuperar, auditar i provar
aquestes fonts; l'actual `public.zip` no les conté.

Sense activació de correus, pagaments ni mètodes d'emissió fiscal.
