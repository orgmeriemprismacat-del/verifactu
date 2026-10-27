# Evidència executor UC005, 26/10/2026

Fonts, recorregut i límits al dossier executor del front #1322. Logs locals, SQL en memòria o HTTP loopback/Chromium amb fixtures segons cada runner; no acrediten BD, concurrència, durabilitat, hosting ni AEAT/SMTP/banc. El rollback provat és la invocació del servei i restitució de la fixture, no un rollback MySQL.

Contraproves fallides preservades amb el codi publicat anterior; les proves posteriors són verdes. La regressió de navegació en buidar els fets es va reproduir i corregir; la fixture Playwright es va adaptar perquè esperés el nou UUID, passant-lo al context de navegador. Els PASS finals no oculten aquella troballa.
