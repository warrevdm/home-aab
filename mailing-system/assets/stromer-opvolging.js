'use strict';

const leadPanel = document.getElementById('lead-fields');
const pasteBox = document.getElementById('lead-paste');
const importStatus = document.getElementById('import-status');
const copyButton = document.getElementById('copy-draft');
const draftStatus = document.getElementById('draft-status');

// Volg de labels van het leadformulier. Telefoonnummers en formuliermetadata zijn geen mailvelden.
function readLead(text) {
    const labels = [
        ['first_name', /^(?:full name|volledige naam|naam|voornaam)$/i],
        ['email', /^(?:e-?mail(?:adres| address)?)$/i],
        ['model', /^(?:welk model interesseert je|modelvoorkeur)$/i],
        ['purchase', /^(?:denk je aan kopen of leasen|kopen of leasen)$/i],
        ['size', /^(?:framemaat|welke framemaat zoek je)$/i],
        ['skip', /^(?:phone number|telefoon(?:nummer)?|leadformulier[- ]id|verzonden op.*|formulierantwoorden)$/i],
    ];
    const values = {};
    let pending = '';
    for (const raw of text.split(/\r?\n/)) {
        const line = raw.trim().replace(/^\*\*(.*?)\*\*$/, '$1');
        if (!line) continue;
        const separator = line.search(/[:\t]/);
        const label = (separator < 0 ? line : line.slice(0, separator)).trim().replace(/\?$/, '');
        const field = labels.find(([, pattern]) => pattern.test(label));
        if (field) {
            pending = field[0] === 'skip' ? '' : field[0];
            const inline = separator < 0 ? '' : line.slice(separator + 1).trim();
            if (pending && inline) {
                values[pending] = inline;
                pending = '';
            }
        } else if (pending) {
            values[pending] = line;
            pending = '';
        }
    }

    if (values.first_name) values.first_name = values.first_name.split(/\s+/)[0];
    if (values.model) {
        const st2 = /\bst\s*2\b/i.test(values.model);
        const st3 = /\bst\s*3\b|\bst\s*2\s*[-–/&,]\s*3\b/i.test(values.model);
        if ((st2 && st3) || /\b(beide|beiden|allebei)\b/i.test(values.model)) values.model = 'both';
        else if (st2) values.model = 'st2';
        else if (st3) values.model = 'st3';
        else values.model = /voorkeur|weet|beslist|twijfel/i.test(values.model) ? 'open' : '';
    }
    if (values.purchase) {
        const purchase = values.purchase.toLowerCase();
        const buy = /koop|kopen/.test(purchase);
        const lease = /leas/.test(purchase);
        if (buy && !lease) values.purchase = 'buy';
        else if (lease && !buy) values.purchase = 'lease';
        else values.purchase = (buy && lease) || /weet|beslist|twijfel|voorkeur/.test(purchase) ? 'open' : '';
    }
    return values;
}

function markDraftStale() {
    if (!copyButton) return;
    copyButton.disabled = true;
    document.getElementById('download-draft').disabled = true;
    draftStatus.textContent = 'De aanvraag is gewijzigd. Maak een nieuw concept.';
}

document.getElementById('import-panel').hidden = false;
document.getElementById('import-lead').addEventListener('click', () => {
    const fields = readLead(pasteBox.value);
    if (!Object.values(fields).some(Boolean)) {
        importStatus.textContent = 'Geen velden herkend. Plak de veldnamen samen met hun antwoorden.';
        return;
    }
    // Wis ook ontbrekende gegevens, zodat twee opeenvolgende aanvragen gescheiden blijven.
    for (const key of ['first_name', 'email', 'model', 'purchase', 'size', 'stock']) {
        document.getElementById(key).value = fields[key] || '';
    }
    pasteBox.value = '';
    importStatus.textContent = 'Antwoorden overgenomen. Controleer de velden en vul aan waar nodig.';
    markDraftStale();
    document.getElementById('first_name').focus();
});

leadPanel.addEventListener('input', event => {
    if (event.target.name) markDraftStale();
});

if (copyButton) {
    copyButton.hidden = false;
    copyButton.addEventListener('click', async () => {
        const body = document.getElementById('body');
        try {
            await navigator.clipboard.writeText(body.value);
            draftStatus.textContent = 'Mailtekst gekopieerd.';
        } catch {
            body.focus();
            body.select();
            draftStatus.textContent = 'Tekst geselecteerd. Kopieer deze met je toetsenbord of het kopieermenu.';
        }
    });
    if (window.matchMedia('(max-width: 850px)').matches) {
        document.getElementById('concept-titel').scrollIntoView({block: 'start'});
    }
}
