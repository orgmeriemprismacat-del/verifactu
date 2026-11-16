<?php
declare(strict_types=1);
/**
 * UC-014/UC-088 shared PrisMa billing UI CSS. Include only inside a PAY
 * <style> element: presentation-only, no fiscal or payment data.
 */
echo <<<'PRISMA_BILLING_CSS'
    .billing-skip-link{position:absolute;left:-9999px;top:0;background:#fff;padding:12px 18px;z-index:500}
    .billing-skip-link:focus{left:12px}
    .billing-fallback-header{background:var(--text-blue-link,#496baa);padding:13px 0}
    .billing-fallback-header .container{display:flex;justify-content:space-between;align-items:center;gap:20px}
    .billing-fallback-header img{width:139px;height:auto;max-width:100%}
    .billing-fallback-header a{color:#fff;text-decoration:none}
    .billing-fallback-header .billing-fallback-title{font-weight:600;font-size:.95rem;color:#fff}
    .billing-page{max-width:1010px;margin:0 auto;padding:35px 15px 64px;color:var(--text-dark-gray,#505050)}
    .billing-progress{display:flex;justify-content:center;gap:12px;margin:0 0 24px;padding:0;list-style:none;flex-wrap:wrap;font-size:.88rem}
    .billing-progress li{display:flex;align-items:center;gap:8px;color:#676767}
    .billing-progress li+li::before{content:"›";margin-right:4px;color:#a5b0c1;font-size:1.3rem}
    .billing-progress .is-current{color:var(--text-blue-link,#496baa);font-weight:700}
    .billing-progress .is-complete{color:#44634e}
    .billing-back-link{font:inherit;color:var(--text-blue-link,#496baa);background:none;border:0;text-decoration:underline;cursor:pointer;padding:4px 0}
    .billing-back-link:hover{color:var(--text-blue-active,#315489)}
    .billing-document-details{margin-top:20px;border-top:1px solid var(--border-input,#ced4da);padding-top:16px}
    .billing-document-details summary{cursor:pointer;color:var(--text-blue-link,#496baa);font-weight:600;line-height:1.5;margin-bottom:12px}
    .billing-document-details fieldset{margin-top:10px}
    .billing-card{background:#fff;border:1px solid #e1e6ed;border-radius:9px;box-shadow:0 7px 26px rgba(45,61,88,.07);overflow:hidden}
    .billing-card-heading{padding:32px 35px 31px;border-bottom:1px solid #ebeff5}
    .billing-card h1{color:var(--text-dark-gray,#2e2e2e);font-size:1.75rem;line-height:1.3;font-weight:700;margin:0 0 27px}
    .billing-card h2{font-size:1.22rem;line-height:1.4;color:var(--text-dark-gray,#2e2e2e);font-weight:700;margin:0 0 14px}
    .billing-card p{line-height:1.65}
    .billing-intro{margin:15px 0 0;color:var(--text-dark-gray,#505050);line-height:1.65}
    .billing-summary{background:#f2f5fa;padding:19px 35px;display:flex;justify-content:space-between;gap:18px;align-items:center;border-bottom:1px solid #e1e7f0}
    .billing-summary-label{display:block;font-size:.78rem;text-transform:uppercase;font-weight:700;letter-spacing:.06em;color:#69758b;margin-bottom:5px}
    .billing-course{font-weight:600;max-width:650px;margin:0;line-height:1.5}
    .billing-price{white-space:nowrap;font-size:1.6rem;font-weight:700;color:#3d5a92}
    .billing-content{padding:30px 35px 36px}
    .billing-notice{border-left:4px solid #496baa;background:#f3f6fb;padding:15px 18px;border-radius:4px;margin:0 0 24px}
    .billing-notice p:last-child{margin-bottom:0}
    .billing-warning{border-left-color:#c94551;background:#fff5f5}
    /* Informació fiscal prèvia al consentiment: no modifica les validacions SIF. */
    .billing-fiscal-advisory{display:flex;align-items:flex-start;gap:16px;margin:28px 0 0;padding:21px 23px;background:#f2f4f7;border:1px solid #dce2ea;border-radius:6px;color:#485366}
    .billing-fiscal-advisory-icon{display:flex;align-items:center;justify-content:center;flex:0 0 27px;width:27px;height:27px;border:2px solid #496baa;border-radius:50%;font:700 16px/1 Arial,sans-serif;color:#496baa}
    .billing-fiscal-advisory-copy{flex:1;min-width:0}
    .billing-fiscal-advisory h2{margin:0 0 12px;font-size:1.05rem;line-height:1.45;color:var(--text-dark-gray,#333);font-weight:700}
    .billing-fiscal-advisory p{font-size:.94rem;line-height:1.65;margin:0 0 12px}
    .billing-fiscal-advisory p:last-child{margin-bottom:0}
    .billing-review{margin-top:8px}
    .billing-review h2{font-size:1.3rem;color:var(--text-dark-gray,#333);margin:0 0 12px}
    .billing-review-section{margin:22px 0 0;padding:21px 23px;border:1px solid #e0e5ed;border-radius:6px;background:#fafbfd}
    .billing-review-section h3{margin:0 0 16px;color:var(--text-dark-gray,#333);font-size:1.06rem;font-weight:700}
    .billing-review-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:17px 22px;margin:0}
    .billing-review-grid > div{min-width:0}
    .billing-review-grid dt{font-size:.86rem;font-weight:600;color:#657386;margin:0 0 4px}
    .billing-review-grid dd{margin:0;overflow-wrap:anywhere;line-height:1.55}
    .billing-review-wide{grid-column:1/-1}
    .billing-secondary{display:inline-flex;align-items:center;justify-content:center;gap:9px;min-height:46px;padding:10px 16px;background:#fff;border:2px solid var(--text-blue-link,#496baa);border-radius:2px;color:var(--text-blue-link,#496baa);font:inherit;font-weight:700;letter-spacing:.01em;text-transform:uppercase;cursor:pointer;transition:background .2s,color .2s}
    .billing-secondary:hover,.billing-secondary:focus-visible{background:#eef3fa;color:#233e68}
    .billing-checkout [hidden]{display:none!important}
    .billing-initial-summary{margin:0;padding:0;border:0;background:transparent;border-radius:0}
    .billing-initial-summary-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px 16px;margin:0 0 16px}
    .billing-initial-summary-header h2{color:var(--text-dark-gray,#333);font-size:1.2rem;margin:0}
    /* Keep the shared PrisMa .boto-blau hover, with self-contained PAY-TEST styling. */
    .billing-initial-summary .billing-edit-primary{display:inline-flex;align-items:center;justify-content:center;gap:7px;flex:0 0 auto;min-height:40px;max-width:100%;width:auto;margin:0;padding:8px 12px;border:0;border-radius:2px;background:var(--text-blue-link,#496baa);color:#fff;font:inherit;font-size:.86rem;font-weight:600;line-height:1.35;text-transform:uppercase;cursor:pointer}
    .billing-initial-summary .billing-edit-primary:hover,.billing-initial-summary .billing-edit-primary:focus-visible{color:#fff}
    .billing-initial-summary .billing-edit-primary svg{width:16px;height:16px}
    .billing-initial-summary .billing-edit-primary:focus-visible{outline:3px solid #b0c5eb;outline-offset:3px}
    .billing-initial-summary dd{color:var(--text-dark-gray,#333)}
    .billing-fiscal-recipient-note{font-size:.92rem;line-height:1.6;color:#505d6c;margin:0 0 18px}
    .billing-edit-message{margin:14px 0 18px}
    .billing-fiscal-explanation{margin:0 0 15px}
    .billing-prefill-warning{margin:16px 0 0}
    .billing-prefill-warning ul{margin:10px 0 0;padding-left:20px}
    .billing-province-hint{font-size:.83rem;color:#657386;margin:6px 0 0;line-height:1.45}
    .billing-icon-button{display:inline-flex!important;align-items:center;justify-content:center;gap:9px}
    .billing-icon-button svg{width:18px;height:18px;flex-shrink:0;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
    .billing-actions.billing-actions--split{justify-content:space-between}
    .billing-readonly #billing-editable-fields{pointer-events:none}
    .billing-continue-button{min-width:280px}
    #billing-client-error{margin:15px 0 0}
    #prisma-checkout-header .navbar-brand{margin-left:0!important}
    .billing-form button[hidden]{display:none}
    .billing-form{margin-top:8px}
    .billing-form .billing-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:19px 22px}
    .billing-field{min-width:0}
    .billing-field--wide{grid-column:1 / -1}
    .billing-form label{display:block;position:static;margin:0 0 8px;padding:0;pointer-events:auto;transform:none;color:var(--color-label-input,#66758b);font-family:'Roboto',sans-serif;font-weight:500;font-size:.98rem;line-height:1.45}
    .billing-form input:not([type="hidden"]):not([type="checkbox"]),.billing-form select{box-sizing:border-box;width:100%;max-width:100%;min-height:47px;padding:10px 13px;color:var(--text-dark-gray,#505050);background:var(--bg-white,#fff);border:1px solid var(--border-input,#ced4da);border-radius:2px;font:inherit;line-height:1.5;box-shadow:none;transition:border-color .2s ease,box-shadow .2s ease}
    .billing-form input:not([type="hidden"]):not([type="checkbox"]):focus,.billing-form select:focus{outline:0;border-color:var(--color-label-input-hover,#80bdff);box-shadow:0 0 0 3px rgba(73,107,170,.18)}
    .billing-form [aria-invalid="true"]{border-color:var(--bg-danger,#c94551)!important;box-shadow:0 0 0 2px rgba(201,69,81,.12)}
    .billing-form fieldset{border:1px solid #dce4f0;border-radius:6px;margin:24px 0 0;padding:20px}
    .billing-form legend{color:#3d5a92;font-size:1rem;font-weight:700;width:auto;padding:0 9px;margin:0}
    .billing-form fieldset p{color:#616d7e;font-size:.9rem;margin-bottom:16px}
    .billing-form fieldset label:not(:first-of-type){margin-top:15px}
    .billing-consent{display:flex!important;align-items:flex-start;gap:10px;margin:16px 0 23px!important;cursor:pointer}
    .billing-consent input{margin:4px 0 0!important;width:19px;height:19px;flex-shrink:0;accent-color:#496baa}
    .billing-actions{margin:28px 0 0;padding-top:23px;border-top:1px solid #e7ecf3;display:flex;justify-content:flex-end;gap:14px;align-items:center}
    /* PrisMa supplies the original .boto-blau overlay/hover in estructura.min.css. */
    .billing-actions .boto-blau{background:var(--text-blue-link,#496baa);color:#fff;border:0;border-radius:2px;width:auto;min-width:250px;max-width:100%;white-space:nowrap;padding:12px 24px;margin:0;font:inherit;font-weight:600;text-transform:uppercase;cursor:pointer;min-height:46px}
    .billing-actions .boto-blau:focus-visible{outline:3px solid #b0c5eb;outline-offset:3px}
    .billing-actions #billing-final-submit{white-space:normal;min-width:260px}
    .billing-actions .billing-secondary{min-height:46px}
    .billing-help{font-size:.88rem;color:#606a77;margin:17px 0 0}
    .billing-confirmed{border-left:4px solid #64a482;background:#f3faf5;padding:18px 20px;border-radius:4px;margin-bottom:20px}
    .billing-confirmed p:last-child{margin-bottom:0}
    .billing-fallback-footer{padding:24px 15px;text-align:center;font-size:.88rem;color:#555}
    .billing-fallback-footer a{color:#496baa}
    .prisma-footer .form-footer{display:none!important}
    .prisma-footer [hidden]{display:none!important}
    .prisma-footer .accordion-footer{border:0}
    @media(max-width:768px){
      .billing-page{padding:23px 13px 48px}
      .billing-card-heading,.billing-content{padding:24px 21px}
      .billing-summary{padding:18px 21px}
      .billing-card h1{font-size:1.48rem}
      .billing-fallback-header .billing-fallback-title{font-size:.84rem}
    }
    @media(max-width:575px){
      .billing-summary{display:block}
      .billing-price{margin-top:10px}
      .billing-form .billing-fields{grid-template-columns:1fr;gap:16px}
      .billing-field--wide{grid-column:auto}
      .billing-actions{display:block}
      .billing-actions button{width:100%;margin:7px 0}
      .billing-actions .boto-blau{width:100%;min-width:0;white-space:normal}
      .billing-initial-summary-header{align-items:stretch}
      .billing-initial-summary-header h2{flex-basis:100%}
      .billing-initial-summary .billing-edit-primary{width:100%;min-height:44px;flex:1 1 100%;white-space:normal}
      .billing-review-grid{grid-template-columns:1fr}
      .billing-review-wide{grid-column:auto}
      .billing-review-section{padding:17px}
      .billing-progress{gap:5px;font-size:.76rem}
      .billing-progress li{gap:4px}
    }
PRISMA_BILLING_CSS;
