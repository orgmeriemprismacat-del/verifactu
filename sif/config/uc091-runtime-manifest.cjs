'use strict';

// Explicit, reviewed UC091 dependencies. This adds to (never replaces) the
// shared PAY inventory, preserving concurrent WEB/other-UC manifest changes.
// The existing package builder and UC091 native gate consume this SAME list.
const sifFiles = Object.freeze([
  'config/uc091-runtime-manifest.cjs',
  'src/Repository/Uc091FrozenGroupQuoteReader.php',
  'src/Service/Uc091FrozenGroupQuoteContract.php',
  'src/Service/Uc091FrozenGroupSnapshotEnricher.php',
  'src/Service/Uc091GroupCommercialPreflight.php',
  'src/Service/Uc091GroupInvoicePayloadVerifier.php',
  'src/Service/Uc091GroupLockedPreIntentBoundary.php',
  'src/Service/SharedPaymentFractionIngressBoundary.php',
  'src/Service/GroupIntentSnapshotValidator.php',
  'src/Service/RedsysGroupPaymentIntentService.php',
  'src/Service/LegacyGroupInvoicePayloadBuilder.php',
  'src/Repository/LegacyGroupSnapshotRepository.php',
  'src/Service/GroupInvoiceCommercialStager.php',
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
