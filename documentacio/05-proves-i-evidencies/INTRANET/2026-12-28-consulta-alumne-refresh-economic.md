# Consulta alumne V12 · refresc coherent del pendent de pagament (28/12/2026)

Abast AL-001, AL-008, AL-025 i consumidor FAC-044. Base `d7937984d82921312dc608a51dafbeeae3b0e46c`; #2540 i #2549 integrades. Aplica DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01 i DEC-INTRA-FAC044-PROCEDENCIA-HISTORICA-LECTURA-2026-12-28-01. Correcció d'implementació, no nova normativa fiscal ni decisió d'accés.

- Pagament i Gestió de diners comparteixen el pendent contextual. Cada actualització genera una identitat de lectura nova, elimina la prova de la consulta anterior i compara WEB i SIF dins el cicle vigent. Una resposta antiga o d'una altra matrícula no es pot aplicar. Una discrepància real dins el mateix cicle continua bloquejada, amb text explícit també a la fila (no zero ni import fiscal).
- Després d'un efecte confirmat (inclosa la projecció WEB pendent) refresquem els lectors de fila, cartera i històric sense crear una segona operació ni perdre la referència de recuperació. El lector de cartera té timeout de 25 segons també dins el modal; motius REVIEW validats es mostren sense confondre'ls amb saldo zero.
- Les ACL, gates, imports originals, titularitat i signatures de propietari no es modifiquen. Sense flag, SQL, PAY, correu ni escriptura de negoci nova. S'actualitza la versió de l'asset JS a la pàgina canònica.

## Evidència
- `node --check intranet/public/js/alumnes-mostrar-alumne.js`: PASS.
- `node intranet/tests/consulta-alumne-v12-row-wallet.test.cjs`: PASS, inclou conflicte i reconsulta explícita, zero acreditat, respostes tardanes, canvi de matrícula, gate absent, refresc coordinat i restriccions històriques existents.
- `node intranet/tests/consulta-alumne-v12-html.test.cjs`: PASS.
- Proves locals de contracte JS amb fixtures, no operacions funcionals simulades al hosting. PHP CLI no disponible en aquest entorn; canvi PHP exclusiu del valor de versió de l'asset. HTTP, MySQL, validació visual i desplegament NV.

## Següent pas
Publicar únicament els dos fitxers runtime INTRA i comprovar la fitxa DEV autoritzada amb una reconsulta del pendent, una discrepància real si n'hi ha i disponibilitat individual (positiva, zero o REVIEW); no cal activar escriptors per validar-ho. Els casos històrics sense prova original o conciliació continuen en REVIEW. No es declara paritat global ni GO físic.
