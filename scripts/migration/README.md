# Eines de migració de dades

- `copy_web_production_to_development.php`: còpia de l'origen a WEB_DEV/GESTIO_DEV, amb el manifest existent. No importa SIF.
- `historical_replay.py`: paquet verificable d'un snapshot SIF ja preparat i replay exclusivament en una BD de prova nova. No transforma l'origen legacy ni activa PROD.

[Inventari de cobertura, instruccions i passos pendents](../../documentacio/07-operacio-i-desplegaments/MIGRACIO-HISTORICA-REPRODUIBLE-2026-10-16.md).

Proves sense servidor: `python -m unittest discover -s scripts/migration/tests -p 'test_historical_replay.py' -v`.
Les proves MySQL/PRE són independents i continuen pendents.

Els paquets amb dades reals, contrasenyes i evidències es guarden fora de Git i del webroot.
