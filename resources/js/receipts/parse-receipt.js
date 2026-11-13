/** OCR suggestions only. Never treats text or an image as proof of received money. */
export function parseReceipt(text) {
    const lines = String(text || '').split(/\r?\n/).map(line=>line.trim()).filter(Boolean);
    let reference = null, amount = null;
    const label = /\b(?:reference(?:\s*(?:number|no\.?|#))?|ref\.?\s*(?:no\.?|number|#)?|transaction\s*(?:id|no\.?|number)|trace\s*(?:id|no\.?|number)|approval\s*code)\s*[:#.-]?\s*/i;
    for (let i=0;i<lines.length && !reference;i++) {
        const match = label.exec(lines[i]);
        if (!match) continue;
        const tail = lines[i].slice(match.index + match[0].length);
        for (const value of [tail,lines[i+1] || '']) {
            const candidate = value.match(/^[A-Z0-9][A-Z0-9 \t._\/-]{4,70}/i)?.[0] || '';
            const cleaned = candidate.replace(/\s+/g,'').toUpperCase();
            if (!/\b(?:amount|php|receipt|paid|successful|balance|reference|transaction)\b/i.test(candidate) && /^[A-Z0-9][A-Z0-9._\/-]{5,39}$/.test(cleaned) && /\d/.test(cleaned)) {reference=cleaned;break;}
        }
    }
    const parseAmount = value => {
        const match = String(value).match(/^\s*(?:(?:PHP|₱|P)\s*)?(\d[\d,]*(?:\.\d{1,2})?)(?![\d.])/i);
        if (!match) return null;
        const number = Number(match[1].replace(/,/g,''));
        return Number.isFinite(number) && number>0 && number<=99999999.99 ? number.toFixed(2) : null;
    };
    const amountLabel=/\b(?:total\s+amount|amount\s+(?:paid|sent|received|transferred)|paid\s+amount|amount)\s*[:.-]?\s*/i;
    for (let i=0;i<lines.length && !amount;i++) {
        const match=amountLabel.exec(lines[i]);
        if (match) amount=parseAmount(lines[i].slice(match.index+match[0].length)) || parseAmount(lines[i+1] || '');
    }
    if (!amount) {
        const amounts=[...String(text).matchAll(/(?:PHP|₱)\s*([\d,]+(?:\.\d{1,2})?)/gi)].map(m=>parseAmount(m[1])).filter(Boolean);
        if(new Set(amounts).size===1) amount=amounts[0];
    }
    return {reference,amount};
}
