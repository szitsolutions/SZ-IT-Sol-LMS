import { esc, pct } from './core.js';

/** Horizontal bar list. items: [{label, value, max?, suffix?}] */
export function barList(items, { suffix = '', empty = 'No data yet.' } = {}) {
    if (!items.length) return `<p class="py-6 text-center text-sm text-chocolate/60">${esc(empty)}</p>`;
    const max = Math.max(...items.map((i) => i.max ?? i.value), 1);
    return `<ul class="space-y-3">${items.map((i) => `<li><div class="mb-1 flex justify-between gap-3 text-sm"><span class="truncate">${esc(i.label)}</span><span class="shrink-0 font-semibold tabular-nums">${esc(i.text ?? `${i.value}${suffix}`)}</span></div><div class="h-2.5 overflow-hidden rounded-full bg-chocolate/10"><div class="h-full rounded-full bg-gradient-to-r from-chocolate to-gold" style="width:${Math.max(2, (i.value / max) * 100)}%"></div></div></li>`).join('')}</ul>`;
}

/** Vertical columns. items: [{label, value}] */
export function columnChart(items, { empty = 'No data yet.' } = {}) {
    if (!items.length) return `<p class="py-6 text-center text-sm text-chocolate/60">${esc(empty)}</p>`;
    const max = Math.max(...items.map((i) => i.value), 1);
    return `<div class="flex h-44 items-end gap-2" role="img" aria-label="Column chart">${items.map((i) => `<div class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1"><span class="text-[11px] font-semibold tabular-nums">${esc(i.value)}</span><div class="w-full rounded-t bg-gradient-to-t from-chocolate to-gold" style="height:${Math.max(3, (i.value / max) * 100)}%"></div><span class="w-full truncate text-center text-[10px] text-chocolate/60">${esc(i.label)}</span></div>`).join('')}</div>`;
}

export const donut = (value, label) => {
    const v = Math.max(0, Math.min(100, Number(value) || 0));
    const r = 42; const c = 2 * Math.PI * r;
    return `<div class="flex items-center gap-4"><svg viewBox="0 0 100 100" class="h-24 w-24 -rotate-90" role="img" aria-label="${esc(label)} ${pct(v)}"><circle cx="50" cy="50" r="${r}" fill="none" stroke="#38231B1a" stroke-width="10"/><circle cx="50" cy="50" r="${r}" fill="none" stroke="#C6A66B" stroke-width="10" stroke-linecap="round" stroke-dasharray="${(v / 100) * c} ${c}"/></svg><div><p class="text-2xl font-semibold">${pct(v)}</p><p class="text-xs text-chocolate/60">${esc(label)}</p></div></div>`;
};
