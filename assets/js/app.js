'use strict';

// ----- Live date and time (based on the server clock, shown in Philippine time) -----
(function () {
    const el = document.getElementById('liveDate');
    if (!el) return;
    const offset = Number(el.dataset.now) - Date.now();
    const options = { timeZone: el.dataset.zone };
    const dateFormat = new Intl.DateTimeFormat('en-US', { ...options, weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
    const timeFormat = new Intl.DateTimeFormat('en-US', { ...options, hour: 'numeric', minute: '2-digit', second: '2-digit' });
    const tick = () => {
        const now = new Date(Date.now() + offset);
        el.textContent = dateFormat.format(now) + ' - ' + timeFormat.format(now);
    };
    tick();
    setInterval(tick, 1000);
})();

// ----- Inquiry and success pop-ups -----
const inquiryModal = document.getElementById('inquiryModal');
document.querySelectorAll('[data-inquire]').forEach(button => button.addEventListener('click', () => {
    if (!inquiryModal) return;
    if (button.dataset.inquire) inquiryModal.querySelector('[name="model_id"]').value = button.dataset.inquire;
    inquiryModal.classList.add('open');
    inquiryModal.querySelector('[name="full_name"]').focus();
}));
document.querySelectorAll('[data-close]').forEach(button =>
    button.addEventListener('click', () => button.closest('.modal').classList.remove('open')));
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') document.querySelectorAll('.modal.open').forEach(m => m.classList.remove('open'));
});

// Prevent double submission of the inquiry
const inquiryForm = document.getElementById('inquiryForm');
if (inquiryForm) {
    const submit = inquiryForm.querySelector('[type="submit"]');
    inquiryForm.addEventListener('submit', () => { submit.disabled = true; submit.textContent = 'Submitting...'; });
    window.addEventListener('pageshow', () => { submit.disabled = false; submit.textContent = 'Submit'; });
}

// ----- Super Admin: Change Photo / Edit / Save -----
document.querySelectorAll('.model-form').forEach(form => {
    const card = form.closest('.card');
    const image = card.querySelector('.card-photo img');
    const originalSrc = image.src;
    const fileInput = form.querySelector('[name="photo"]');
    const fields = form.querySelector('.edit-fields');
    const note = form.querySelector('.file-note');
    const flag = form.querySelector('[name="edit_details"]');
    const save = form.querySelector('[data-save]');
    const cancel = form.querySelector('[data-cancel]');
    const editButton = form.querySelector('[data-edit]');
    let previewUrl = null;

    const showSave = () => { save.hidden = false; cancel.hidden = false; };
    const clearPhoto = () => {
        fileInput.value = '';
        image.src = originalSrc;
        note.hidden = true;
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    };

    form.querySelector('[data-change-photo]').addEventListener('click', () => fileInput.click());

    fileInput.addEventListener('change', () => {
        const file = fileInput.files[0];
        if (!file) {
            clearPhoto();
            if (flag.value !== '1') { save.hidden = true; cancel.hidden = true; }
            return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > Number(form.dataset.max)) {
            alert('Please choose a JPG, PNG or WEBP image that is 5 MB or smaller.');
            clearPhoto();
            if (flag.value !== '1') { save.hidden = true; cancel.hidden = true; }
            return;
        }
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(file);
        image.src = previewUrl;
        note.textContent = 'New photo selected: ' + file.name + ' (click Save to keep it)';
        note.hidden = false;
        showSave();
    });

    editButton.addEventListener('click', () => {
        flag.value = '1';
        fields.hidden = false;
        fields.disabled = false;
        card.querySelector('.view').hidden = true;
        editButton.hidden = true;
        showSave();
        fields.querySelector('input').focus();
    });

    cancel.addEventListener('click', () => {
        form.reset();
        flag.value = '0';
        clearPhoto();
        fields.hidden = true;
        fields.disabled = true;
        card.querySelector('.view').hidden = false;
        editButton.hidden = false;
        save.hidden = true;
        cancel.hidden = true;
    });
});

// ----- Print pages -----
document.querySelectorAll('[data-print]').forEach(b => b.addEventListener('click', () => window.print()));
document.querySelectorAll('[data-close-window]').forEach(b => b.addEventListener('click', () => window.close()));

// ----- Payment form: show the chosen option and preview the amounts -----
(function () {
    const form = document.getElementById('paymentForm');
    if (!form) return;
    const field = name => form.querySelector('[name="' + name + '"]');
    const number = name => parseFloat(field(name).value) || 0;
    const money = value => '₱' + value.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const show = (id, text) => { document.getElementById(id).textContent = text; };

    function update() {
        const type = form.querySelector('[name="payment_type"]:checked').value;
        form.querySelectorAll('.pay-group').forEach(group => {
            const active = group.dataset.group === type;
            group.hidden = !active;
            group.disabled = !active;
        });
        const price = number('contract_price');
        const cash = number('cash_amount');
        show('changeOut', price && cash >= price ? money(cash - price) : '-');

        const loan = price - number('down_payment');
        const months = number('term_months');
        const ready = number('down_payment') > 0 && loan >= 1000 && field('eir_annual').value !== '';
        show('loanOut', number('down_payment') > 0 && loan > 0 ? money(loan) : '-');
        if (!ready) {
            show('monthlyOut', '-');
            show('interestOut', '-');
            return;
        }
        // Same formula as the server, which makes the official computation.
        const rate = Math.pow(1 + number('eir_annual') / 100, 1 / 12) - 1;
        const monthly = rate > 0 ? loan * rate / (1 - Math.pow(1 + rate, -months)) : loan / months;
        show('monthlyOut', money(monthly));
        show('interestOut', money(Math.max(0, monthly * months - loan)));
    }

    field('model_id').addEventListener('change', event => {
        const price = event.target.selectedOptions[0].dataset.price;
        if (price) field('contract_price').value = price;
        update();
    });
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', event => {
        if (!confirm('Save this payment record? Please check the amounts first.')) event.preventDefault();
    });
    update();
})();

document.querySelectorAll('form[data-confirm]').forEach(form =>
    form.addEventListener('submit', event => { if (!confirm(form.dataset.confirm)) event.preventDefault(); }));
