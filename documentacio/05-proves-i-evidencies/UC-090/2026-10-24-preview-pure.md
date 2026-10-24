# UC-090 — Evidència local acotada del preview (24/10/2026)

- Base main: 62755589d449ea8ba2ce49a43f37bf2987e4bd74.
- Codi candidat: sif/src/Service/LateDiscountLineDeltaPreview.php, blob Git 12a798f87844277bba31bf39495b0bf177b8e8e8; SHA-256 de bytes locals 259f4d15668c97a0d7f5eb11c051f65d26a5eac242e16214fe2ffc611115722f.
- Prova candidata: sif/tests/Unit/LateDiscountLineDeltaPreviewPureTest.php, blob Git 2ae8cea7e6b2150d2514878e3ef2c9531e47c5d3; SHA-256 local 11fc409985a224aac5536e055bf145953a9bba68df505b063427251a5dfa60f1.
- Entorn: PHP 8.4.24 CLI al contenidor d'aquesta auditoria, sense DB ni serveis externs.
- Comandament: php -l sif/src/Service/LateDiscountLineDeltaPreview.php -> No syntax errors detected.
- Comandament: php -l sif/tests/Unit/LateDiscountLineDeltaPreviewPureTest.php -> No syntax errors detected.
- Comandament: php sif/tests/Unit/LateDiscountLineDeltaPreviewPureTest.php -> UC090 pure candidate delta: 21 PASS / 0 FAIL.
- Revisió: aritmètica entera de cèntims; identitat de línia/ID_INSC; negatius/float/precisió, límits, rebaixa superior al preu, línia duplicada; sortida UNCLASSIFIED / NOT_AUTHORIZED.
- No executat: cap test del circuit UC-090 complet, elegibilitat, DDL, WEB/PAY, MySQL, HTTP, AEAT, PDF, SMTP o hosting; cap GIthub Actions superat afirmat. Aquesta evidència és exclusivament local sobre aquests bytes i **no** certifica la UC.
