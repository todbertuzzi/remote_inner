/* Only controls field visibility; all validation also happens on the server. */
function initializeFicBilling() {
    document.querySelectorAll('[data-fic-billing]').forEach(function (form) {
        const type = form.querySelector('[name="fic_billing[customer_type]"]');
        const taxCode = form.querySelector('[name="fic_billing[tax_code]"]');
        const country = form.querySelector('[name="fic_billing[country]"]');
        const details = form.querySelector('[data-fic-details]');
        const assisted = form.querySelector('[data-fic-assisted]');
        const euCountries = 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE LV LT LU MT NL PL PT RO SK SI ES SE'.split(' ');
        function update() {
            const business = type.value === 'business';
            const foreign = !!assisted && country.value !== 'IT';
            const eu = foreign && business && form.dataset.ficEu === '1' && euCountries.includes(country.value);
            const manual = foreign && !eu;
            const deliveryHelp = form.querySelector('.fic-billing-help');
            if (deliveryHelp) deliveryHelp.hidden = eu;
            if (details) {
                details.hidden = manual;
                details.querySelectorAll('input').forEach(function (input) { input.disabled = manual; });
            }
            if (assisted) assisted.hidden = !manual;
            ['private', 'business'].forEach(function (kind) {
                const visible = (kind === 'business') === business;
                form.querySelectorAll('[data-fic-' + kind + ']').forEach(function (section) {
                    section.hidden = !visible;
                    section.querySelectorAll('input').forEach(function (input) { input.disabled = manual || !visible; });
                });
            });
            taxCode.required = !business;
            form.querySelector('label[for="' + taxCode.id + '"]').textContent = business ? form.dataset.ficTaxOptional : form.dataset.ficTaxLabel;
            ['tax_code', 'recipient_code', 'pec'].forEach(function (key) {
                const input = form.querySelector('[name="fic_billing[' + key + ']"]');
                if (!input) return;
                input.closest('.fic-billing-field').hidden = eu;
                if (eu) input.disabled = true;
            });
            ['zip', 'province'].forEach(function (key) {
                const input = form.querySelector('[name="fic_billing[' + key + ']"]');
                if (input) input.required = !eu;
            });
            const declaration = form.querySelector('[data-fic-eu-declaration]');
            if (declaration) {
                declaration.hidden = !eu;
                declaration.querySelector('input').disabled = !eu;
                declaration.querySelector('input').required = eu;
            }
        }
        function invalidateQuote() {
            const token = form.querySelector('[name="fic_eu_quote"]');
            if (token) token.value = '';
            const quote = form.querySelector('[data-fic-eu-quote]');
            if (quote) {
                quote.hidden = true;
                document.querySelectorAll('.fic-tax-summary').forEach(function (summary) { summary.hidden = true; });
            }
        }
        form.addEventListener('input', invalidateQuote);
        form.addEventListener('change', invalidateQuote);
        type.addEventListener('change', update);
        if (country) country.addEventListener('change', update);
        update();
    });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeFicBilling);
else initializeFicBilling();
