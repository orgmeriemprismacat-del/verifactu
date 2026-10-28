'use strict';

// Reviewed UC053 runtime additions. The existing PAY builder consumes this
// list after UC091; shared PAY/WEB entries and other UC metadata stay intact.
const sifFiles = Object.freeze([
  'config/uc053-runtime-manifest.cjs',
  'src/Service/LegacyVersionedSummaryEvidence.php',
  'src/Service/LegacyReconciliationSummaryReader.php',
  'src/Service/LegacyReconciliationEvidence.php',
  'src/Service/LegacyReconciliationDetailReader.php',
  'src/Service/LegacyReconciliationInvestigationService.php',
  'src/Repository/LegacyReconciliationCaseRepository.php',
  'src/Http/LegacyDivergencePanel.php',
  'public/sif/divergencies/index.php',
  'public/sif/divergencies/actions.php',
  'public/sif/divergencies/app.js',
  'scripts/review-legacy-divergence.php',
  'scripts/sync-web-invoice-relations.php',
]);

function extend(base) {
  if (!base || typeof base !== 'object' || Array.isArray(base)
      || !Array.isArray(base.sifFiles)
      || base.sifFiles.some(file => typeof file !== 'string' || !file
        || file.includes('..') || file.startsWith('/') || file.includes('\\'))
      || new Set(base.sifFiles).size !== base.sifFiles.length) {
    throw new Error('Invalid or duplicated base PAY manifest');
  }
  const combined = [...base.sifFiles];
  const seen = new Set(combined);
  for (const file of sifFiles) {
    if (!seen.has(file)) { combined.push(file); seen.add(file); }
  }
  return {...base, sifFiles:combined};
}

module.exports = Object.freeze({sifFiles, extend});
