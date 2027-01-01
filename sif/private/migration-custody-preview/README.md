# Custòdia històrica: comprovació privada de l'original, itinerari B

Procediment opcional després de les prioritats operatives. Cap execució
automàtica. Només PREVIEW PROD, un document original per run. No és generació,
importació de PDFs/XML, emissió de factures ni custòdia real. No canvia
factura_documents, arxiu, events ni hash. El propietari natiu de custòdia
continua refusant PROD: no s'elimina aquesta protecció.

Copiar cron.php/preview.php i plantilla com custody.local.php (0600).
Informar l'ID original GESTIO, PDF/XML, SHA-256 exacte dels bytes originals,
run nou i les CA del lector existent si escau. Crear per FTP el directori
privat `migration-custody-preview-data/<run>/originals/` (tots els directoris
0700) i pujar l'original amb nom `<sha256>.pdf` o `<sha256>.xml` (0600).
No posar informació sensible al repositori ni al panell.
Des del mateix panell B: custody-preview, run i PREPARAR custody-preview <run>.
Cap cron nou: només el mestre.

El lector comprova claim HISTORICAL/NO_VERIFACTU, referència, import,
E_FACT i pont original; firma de fitxer i hash immutable via el lector
privat natiu; metadades i bytes físics existents de factura_documents.
Si manca custòdia, només emet ORIGINAL_BYTES_MATCH_CUSTODY_AUTHORITY_REQUIRED.
Una coincidència de hash no acredita per si sola autoria o autenticitat
fiscal; cal prova i autorització del propietari. Mai regenera PDFs ni usa
els de DEV com a prova PROD. No modifica la ruta nativa, té un màxim de
20 MiB per original i no segueix aliàs simbòlics.
