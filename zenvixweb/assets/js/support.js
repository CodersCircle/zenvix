// Copy buttons in the Support section (UPI ID).
document.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('[data-copy]');
    if (!btn) return;
    const source = document.querySelector(btn.dataset.copy);
    if (!source) return;
    const text = source.textContent.trim();
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const range = document.createRange();
        range.selectNodeContents(source);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
        document.execCommand('copy');
    }
    const label = btn.querySelector('span');
    btn.classList.add('copied');
    if (label) label.textContent = 'Copied';
    setTimeout(() => { btn.classList.remove('copied'); if (label) label.textContent = 'Copy'; }, 1800);
});

// Draw the UPI QR when no image was uploaded (qrcodejs from cdnjs, loaded only in that case).
window.addEventListener('load', () => {
    const box = document.getElementById('upi-qr');
    if (!box || typeof QRCode === 'undefined') return;
    new QRCode(box, { text: box.dataset.upi, width: 200, height: 200, colorDark: '#0b1020', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
    box.removeAttribute('title');
});


