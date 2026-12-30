/* SPDX-License-Identifier: GPL-3.0-or-later */
(() => {
    'use strict';
    const root = document.querySelector('.slamanager');
    if (!root) return;
    const settings = root.querySelector('[data-sla-settings]');
    if (settings) {
        const groupError = settings.querySelector('[data-sla-group-error]');
        function validateLevels() {
            const levelsByGroup = new Map();
            for (const select of settings.querySelectorAll('select[data-sla-group-level]')) {
                for (const option of select.selectedOptions) {
                    if (levelsByGroup.has(option.value)) {
                        groupError.textContent = `${option.text} est sélectionné en N${levelsByGroup.get(option.value)} et en N${select.dataset.slaGroupLevel}. Choisissez un seul niveau.`;
                        groupError.hidden = false;
                        return false;
                    }
                    levelsByGroup.set(option.value, select.dataset.slaGroupLevel);
                }
            }
            groupError.hidden = true;
            return true;
        }
        window.jQuery?.(settings).on('change', 'select[data-sla-group-level]', () => {
            validateLevels();
        });
        settings.addEventListener('submit', event => {
            if (!validateLevels()) {
                event.preventDefault();
                groupError.focus();
            }
        });
    }
    const valid = color => /^#[0-9a-f]{6}$/i.test(color);
    const canvas = root.querySelector('[data-sla-chart]');
    function render() {
        if (!canvas) return;
        const items = Array.from(root.querySelectorAll('[data-sla-series]'), item => {
            const dot = item.querySelector('.sm-dot');
            dot.style.backgroundColor = valid(item.dataset.color) ? item.dataset.color : '';
            return { value: Number(item.dataset.count), color: getComputedStyle(dot).backgroundColor };
        });
        root.querySelectorAll('[data-sla-bar]').forEach(bar => {
            const dot = root.querySelector('[data-sla-series="' + bar.dataset.slaBar + '"] .sm-dot');
            bar.style.backgroundColor = getComputedStyle(dot).backgroundColor;
            bar.style.flexGrow = String(Number(bar.dataset.count) || 0);
        });
        const ctx = canvas.getContext('2d');
        if (!ctx) return;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const total = items.reduce((sum, item) => sum + item.value, 0);
        const segments = total ? items : [{ value: 1, color: getComputedStyle(root).getPropertyValue('--tblr-border-color').trim() }];
        let start = -Math.PI / 2;
        segments.forEach(item => {
            if (!item.value) return;
            const end = start + 2 * Math.PI * item.value / (total || 1);
            ctx.beginPath();
            ctx.arc(81, 81, 62, start, end);
            ctx.strokeStyle = item.color;
            ctx.lineWidth = 28;
            ctx.stroke();
            start = end;
        });
        ctx.fillStyle = getComputedStyle(root).color;
        ctx.font = 'bold 26px ' + getComputedStyle(root).fontFamily;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(String(total), 81, 81);
    }
    function syncPickers() {
        root.querySelectorAll('[data-sla-picker]').forEach(picker => {
            const field = root.querySelector('[data-sla-value="' + picker.dataset.slaPicker + '"]');
            const css = {ok: '--tblr-success', late: '--tblr-danger', unknown: '--tblr-secondary'};
            const colors = getComputedStyle(root);
            const rgb = colors.getPropertyValue(css[picker.dataset.slaPicker] + '-rgb').trim();
            const inherited = colors.getPropertyValue(css[picker.dataset.slaPicker]).trim();
            const fallback = rgb.split(',').length === 3 ? '#' + rgb.split(',').map(v => Number(v.trim()).toString(16).padStart(2, '0')).join('') : inherited;
            if (valid(field.value)) picker.value = field.value;
            else if (valid(inherited) || valid(fallback)) picker.value = valid(inherited) ? inherited : fallback;
        });
    }
    root.addEventListener('input', event => {
        if (event.target.dataset.slaPicker) {
            root.querySelector('[data-sla-value="' + event.target.dataset.slaPicker + '"]').value = event.target.value;
        } else if (event.target.dataset.slaValue) syncPickers();
    });
    function update() { render(); syncPickers(); }
    update();
    const observer = new MutationObserver(update);
    [document.documentElement, document.body].forEach(el => observer.observe(el, { attributes: true, attributeFilter: ['class','data-bs-theme','data-theme','style'] }));
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', update);
})();
