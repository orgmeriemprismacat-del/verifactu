# UC020b · Binder/outbox i composició real

Codi `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`, baseline `f991ed90ea298e9c47cd227d9ccea80f637181c7`. [Dossier 63](../../../04-casos-us/UC-020b/63-binder-i-outbox-connectats-2026-10-26.md).

- `provenance-and-results.json`: 18 fitxers, blobs anterior/final, proves i estat; fonts de la manca de connexió anterior i límits actuals.
- `documentary-43.log`: 43 runners PASS, incloent 59 comprovacions amb la fàbrica, binder, preflight, journal, reconfirmació, writer, verifier, finalizer i repositori d'outbox reals. Dobles només de BD/autoritats privades, no de serveis.
- `node-27.json`: 27 runners PASS; UI comercial 46 comprovacions.
- `lint-15.log`, `runner-selftest.log`: 15 lints i 7 controls del runner PASS.
- `preservation.json`: 49 paths protegits i manifest de main conservats.
- `source-clarification.json`: resposta de la responsable i contrast read-only de vuit fonts originals/actuals amb blobs exactes; cap nova aprovació ni canvi executable.
- `attempts/`: assajos inicials de la fixture; clone PDO invàlid i tres expectatives de codi 409 corregides. No són FAIL del candidat final ni prova d'un defecte productiu preexistent.

PHP 8.4.27 sense xarxa; Node 24.19.0; sense BD, credentials de negoci, DDL, flags operatives, SMTP, FTP, deploy o merge a main. Provider/emissor/plantilla de prova només en memòria; no instal·lats. HTTP/HMAC/TLS/MySQL/E2E real no executats. L'outbox ara està connectat condicionalment; les aprovacions privades continuen pendents.
