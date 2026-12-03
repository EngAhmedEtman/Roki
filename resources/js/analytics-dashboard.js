import { buildCampaignUrl } from './analytics-client';

const form = document.querySelector('#campaign-link-builder');
if (form) {
    const output = form.querySelector('#campaign-link-output');
    const button = form.querySelector('#copy-campaign-link');
    const status = form.querySelector('#campaign-copy-status');
    function update() {
        const fields = Object.fromEntries(new FormData(form));
        const valid = fields.source.trim() && fields.campaign.trim() && form.checkValidity();
        output.value = valid ? buildCampaignUrl(form.dataset.baseUrl, fields) : '';
        button.disabled = !valid;
        status.textContent = '';
    }
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', event => event.preventDefault());
    button.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(output.value); status.textContent = 'تم نسخ رابط الإعلان.'; }
        catch { output.focus(); output.select(); status.textContent = 'الرابط متحدد؛ انسخه من هنا.'; }
    });
    update();
}
