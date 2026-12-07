# Eines de migració del shell INTRANET-DEV (OFFLINE / NO-GO)

Font: l'instantània parcial `public.zip` del servidor. No inclou les carpetes completes AJAX/JS de la intranet ni cap secret.

1. A l'ordinador de desenvolupament, amb Python 3 i PHP 8.4 CLI disponibles, executeu des de l'arrel del repositori:
   `python3 intranet/tools/dev-shell-migration/prepare_intranet_dev_shell.py public.zip intranet/tools/dev-shell-migration/staged`
2. Proveu el resultat:
   `python3 intranet/tools/dev-shell-migration/test_intranet_dev_shell.py`
3. Només quan la revisió dels 48 SHA-256 i els originals vigents del servidor estiguin aprovats, prepareu el **manifest privat** V2 fora de Git. No es pot inferir o aprovar automàticament.
4. El paquet `staged/` és **NO DESPLEGAR**: només demostra la partició física del shell, no el runtime PHP complet ni el DocumentRoot Apache.

El generador rebutja ZIPs amb paths insegurs, symlinks, fitxers obligatoris absents o transformacions inesperades. No copia fitxers .ini, secrets ni còpies datades a l'arbre públic. Les 15 imatges de perfil es mantenen fora del webroot, i no s'han de commitar.

Les comprovacions locals a Linux (04/11/2026) van donar 49/49 PASS: lint de PHP, pins V2 i casos de fallada segura. No hi ha proves reals d'Apache/FTP/MySQL ni aprovació de desplegament.
