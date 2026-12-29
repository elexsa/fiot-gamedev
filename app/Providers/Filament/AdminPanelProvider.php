<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                static fn(): HtmlString => new HtmlString(
                    <<<'HTML'
<script>
(() => {
    if (window.__cmsTableCleanGridHeadRegistered) return;
    window.__cmsTableCleanGridHeadRegistered = true;

    const SIZE_CSS = { xs: '12px', sm: '14px', base: '16px', lg: '18px', xl: '20px', '2xl': '24px', '3xl': '30px', '4xl': '36px' };
    const COLOR_CSS = { white: '#ffffff', gray: '#94a3b8', accent: '#34d399', violet: '#a78bfa', sky: '#38bdf8', amber: '#fbbf24', rose: '#fb7185' };
    const ALLOWED_TAGS = new Set(['P', 'BR', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'BLOCKQUOTE', 'UL', 'OL', 'LI', 'H2', 'H3', 'H4', 'CODE', 'PRE', 'A', 'SPAN']);
    const uid = () => (crypto.randomUUID ? crypto.randomUUID() : `k_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`);
    const toList = (v) => Array.isArray(v) ? v : (v && typeof v === 'object' ? Object.values(v) : []);

    window.cmsTableCleanGrid = (config = {}) => {
        const {
            blockDataPath = '',
            statePath = '',
            sizeOptions = {},
            colorOptions = {},
            allowedSchemes = ['http', 'https'],
        } = config || {};

        const schemes = new Set((allowedSchemes || ['http', 'https']).map((s) => String(s).toLowerCase()));
        const safeSize = sizeOptions && typeof sizeOptions === 'object' ? sizeOptions : {};
        const safeColor = colorOptions && typeof colorOptions === 'object' ? colorOptions : {};
        const defaultSize = Object.keys(safeSize)[0] ?? 'base';
        const defaultColor = Object.keys(safeColor)[0] ?? 'white';

        const sanitizeUrl = (raw) => {
            const trimmed = String(raw ?? '').trim();
            if (!trimmed || trimmed.startsWith('//')) return '#';
            if (trimmed.startsWith('/')) return trimmed;
            try {
                const parsed = new URL(trimmed);
                return schemes.has(parsed.protocol.replace(':', '').toLowerCase()) ? trimmed : '#';
            } catch { return '#'; }
        };

        const sanitizeHtml = (rawHtml) => {
            const input = String(rawHtml ?? '');
            if (!input.trim()) return '';
            const tpl = document.createElement('template');
            tpl.innerHTML = input;
            const walk = (parent) => {
                Array.from(parent.childNodes).forEach((node) => {
                    if (node.nodeType === Node.COMMENT_NODE) return node.remove();
                    if (node.nodeType !== Node.ELEMENT_NODE) return;
                    const tag = node.tagName.toUpperCase();
                    if (!ALLOWED_TAGS.has(tag)) {
                        const frag = document.createDocumentFragment();
                        while (node.firstChild) frag.appendChild(node.firstChild);
                        node.replaceWith(frag);
                        walk(parent);
                        return;
                    }
                    Array.from(node.attributes).forEach((attr) => {
                        const name = attr.name.toLowerCase();
                        if (tag === 'A' && name === 'href') {
                            const safeHref = sanitizeUrl(attr.value);
                            if (safeHref === '#') node.removeAttribute('href');
                            else { node.setAttribute('href', safeHref); node.setAttribute('rel', 'noopener noreferrer nofollow'); }
                            return;
                        }
                        if (tag === 'A' && name === 'target') {
                            const href = node.getAttribute('href') || '';
                            if (attr.value === '_blank' && /^https?:\/\//i.test(href)) node.setAttribute('target', '_blank');
                            else node.removeAttribute('target');
                            return;
                        }
                        node.removeAttribute(attr.name);
                    });
                    walk(node);
                });
            };
            walk(tpl.content);
            return tpl.innerHTML.trim();
        };

        return {
            blockDataPath,
            statePath,
            sizeOptions: safeSize,
            colorOptions: safeColor,
            columns: [{ _key: uid(), label: 'Стовпчик 1', align: 'left' }],
            rows: [],
            lastHash: '',
            formEl: null,
            submitHandler: null,
            formModal: { open: false, rowIdx: 0, colIdx: 0, size: defaultSize, color: defaultColor },
            deleteModal: { open: false, type: null, index: null, title: '', description: '' },

            findWire() {
                if (this.$wire && typeof this.$wire.$set === 'function') return this.$wire;
                const host = this.$el?.closest('[wire\\:id]');
                return (host && window.Livewire?.find) ? window.Livewire.find(host.getAttribute('wire:id')) : null;
            },

            resolveBlockData(wire) {
                if (!wire || typeof wire.$get !== 'function') return {};
                const candidates = [
                    this.blockDataPath,
                    this.blockDataPath ? `data.${this.blockDataPath.replace(/^data\./, '')}` : '',
                    this.statePath ? this.statePath.replace(/\.[^.]+$/, '') : '',
                ].filter((p, i, arr) => p && arr.indexOf(p) === i);
                for (const path of candidates) {
                    try {
                        const val = wire.$get(path);
                        if (val && typeof val === 'object') { this.blockDataPath = path; return val; }
                    } catch {}
                }
                return {};
            },

            init() {
                try {
                    const wire = this.findWire();
                    const data = this.resolveBlockData(wire);
                    const rawCols = toList(data.columns);
                    const cols = rawCols.length ? rawCols : [{ label: 'Стовпчик 1', align: 'left' }];
                    this.columns = cols.map((col, i) => ({
                        _key: uid(),
                        label: String(col?.label ?? `Стовпчик ${i + 1}`),
                        align: ['left', 'center', 'right'].includes(col?.align) ? col.align : 'left',
                    }));
                    const rawRows = toList(data.rows);
                    this.rows = rawRows.map((row) => ({
                        _key: uid(),
                        cells: this.columns.map((_, cIdx) => this.normalizeCell(toList(row?.cells)[cIdx])),
                    }));
                    const formEl = this.$el?.closest('form');
                    if (formEl && this.formEl !== formEl) {
                        this.detachFormListener();
                        this.formEl = formEl;
                        this.submitHandler = () => this.syncPayload();
                        formEl.addEventListener('submit', this.submitHandler, true);
                    }
                    this.syncPayload();
                } catch (e) { console.error('cmsTableCleanGrid init error:', e); }
            },

            detachFormListener() {
                if (this.formEl && this.submitHandler) this.formEl.removeEventListener('submit', this.submitHandler, true);
                this.formEl = null;
                this.submitHandler = null;
            },
            destroy() { this.detachFormListener(); },
            cellInlineStyle(cell) { return { fontSize: SIZE_CSS[cell?.size] ?? '14px', color: COLOR_CSS[cell?.color] ?? '#e2e8f0' }; },
            normalizeCell(cell) {
                return {
                    size: Object.prototype.hasOwnProperty.call(this.sizeOptions, cell?.size) ? cell.size : defaultSize,
                    color: Object.prototype.hasOwnProperty.call(this.colorOptions, cell?.color) ? cell.color : defaultColor,
                    content: sanitizeHtml(cell?.content ?? cell?.html ?? cell?.value ?? ''),
                };
            },
            getCell(r, c) {
                if (!this.rows[r]) return this.normalizeCell({});
                if (!Array.isArray(this.rows[r].cells)) this.rows[r].cells = [];
                if (!this.rows[r].cells[c]) this.rows[r].cells[c] = this.normalizeCell({});
                return this.rows[r].cells[c];
            },
            getSafeCellHtml(rowIdx, colIdx) {
                const safe = sanitizeHtml(this.getCell(rowIdx, colIdx).content);
                return safe || '<span class="cms-table-clean__empty">Порожньо</span>';
            },
            openCellForm(rowIdx, colIdx) {
                const cell = this.getCell(rowIdx, colIdx);
                this.formModal = { open: true, rowIdx, colIdx, size: cell.size, color: cell.color };
                this.$nextTick(() => {
                    if (this.$refs?.editor) { this.$refs.editor.innerHTML = sanitizeHtml(cell.content); this.$refs.editor.focus(); }
                });
            },
            closeCellForm() { this.formModal.open = false; },
            clearCellForm() { if (this.$refs?.editor) { this.$refs.editor.innerHTML = ''; this.$refs.editor.focus(); } },
            onEditorPaste(event) {
                const html = event.clipboardData?.getData('text/html');
                if (!html) return;
                event.preventDefault();
                document.execCommand('insertHTML', false, sanitizeHtml(html));
            },
            flatCellIndex(rowIdx, colIdx) { return rowIdx * this.columns.length + colIdx; },
            canStep(delta) {
                const total = this.rows.length * this.columns.length;
                if (!total) return false;
                const next = this.flatCellIndex(this.formModal.rowIdx, this.formModal.colIdx) + delta;
                return next >= 0 && next < total;
            },
            stepCell(delta) {
                if (!this.canStep(delta)) return;
                this.saveCellForm(false);
                const next = this.flatCellIndex(this.formModal.rowIdx, this.formModal.colIdx) + delta;
                this.openCellForm(Math.floor(next / this.columns.length), next % this.columns.length);
            },
            cmd(command) { if (this.$refs?.editor) { this.$refs.editor.focus(); document.execCommand(command, false, null); } },
            insertLink() {
                if (!this.$refs?.editor) return;
                this.$refs.editor.focus();
                const url = window.prompt('Введіть URL (https://... або /шлях):', 'https://');
                if (!url) return;
                const safeUrl = sanitizeUrl(url);
                if (safeUrl === '#') return;
                document.execCommand('createLink', false, safeUrl);
                this.$refs.editor.innerHTML = sanitizeHtml(this.$refs.editor.innerHTML);
            },
            saveCellForm(closeAfter = true) {
                const { rowIdx, colIdx, size, color } = this.formModal;
                if (!this.rows[rowIdx]) return;
                const content = this.$refs?.editor ? sanitizeHtml(this.$refs.editor.innerHTML) : '';
                this.rows = this.rows.map((r, rIdx) => {
                    if (rIdx !== rowIdx) return r;
                    const nextCells = [...(r.cells || [])];
                    nextCells[colIdx] = this.normalizeCell({ content, size, color });
                    return { ...r, cells: nextCells };
                });
                if (closeAfter) this.formModal.open = false;
                this.syncPayload();
            },
            confirmDelete(type, index = null) {
                if (type === 'col' && this.columns.length > 1) this.deleteModal = { open: true, type, index, title: `Видалити стовпчик #${index + 1}?`, description: 'Усі комірки цього стовпчика буде видалено.' };
                else if (type === 'row') this.deleteModal = { open: true, type, index, title: `Видалити рядок #${index + 1}?`, description: 'Усі комірки цього рядка буде видалено.' };
                else if (type === 'all_rows') this.deleteModal = { open: true, type: 'all_rows', index: null, title: 'Очистити всі рядки?', description: 'Таблиця залишиться без рядків.' };
            },
            executeDelete() {
                const { type, index } = this.deleteModal;
                if (type === 'col' && index !== null) {
                    this.columns = this.columns.filter((_, i) => i !== index);
                    this.rows = this.rows.map((r) => ({ ...r, cells: (r.cells || []).filter((_, i) => i !== index) }));
                } else if (type === 'row' && index !== null) this.rows = this.rows.filter((_, i) => i !== index);
                else if (type === 'all_rows') this.rows = [];
                this.deleteModal.open = false;
                this.syncPayload();
            },
            addColumn() {
                this.columns = [...this.columns, { _key: uid(), label: `Стовпчик ${this.columns.length + 1}`, align: 'left' }];
                this.rows = this.rows.map((r) => ({ ...r, cells: [...(r.cells || []), this.normalizeCell({})] }));
                this.syncPayload();
            },
            moveColumn(i, d) {
                const t = i + d;
                if (t < 0 || t >= this.columns.length) return;
                const cols = [...this.columns]; const [col] = cols.splice(i, 1); cols.splice(t, 0, col);
                this.columns = cols;
                this.rows = this.rows.map((r) => {
                    const cells = [...(r.cells || [])]; const [cell] = cells.splice(i, 1); cells.splice(t, 0, this.normalizeCell(cell));
                    return { ...r, cells };
                });
                this.syncPayload();
            },
            addRow() {
                const baseCols = this.columns.length ? this.columns : [{ _key: uid(), label: 'Стовпчик 1', align: 'left' }];
                if (!this.columns.length) this.columns = baseCols;
                this.rows = [...this.rows, { _key: uid(), cells: baseCols.map(() => this.normalizeCell({})) }];
                this.syncPayload();
            },
            moveRow(i, d) {
                const t = i + d;
                if (t < 0 || t >= this.rows.length) return;
                const nextRows = [...this.rows]; const [row] = nextRows.splice(i, 1); nextRows.splice(t, 0, row);
                this.rows = nextRows;
                this.syncPayload();
            },
            syncPayload() {
                const cols = this.columns.length ? this.columns : [{ label: 'Стовпчик 1', align: 'left' }];
                const payloadColumns = cols.map((c) => ({ label: String(c.label ?? ''), align: ['left', 'center', 'right'].includes(c.align) ? c.align : 'left' }));
                const payloadRows = this.rows.map((r) => ({ cells: cols.map((_, i) => this.normalizeCell(r.cells?.[i])) }));
                const serialized = JSON.stringify({ columns: payloadColumns, rows: payloadRows });
                const hiddenInput = this.$refs?.payloadInput;
                if (hiddenInput && hiddenInput.value !== serialized) {
                    hiddenInput.value = serialized;
                    hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (serialized === this.lastHash) return;
                this.lastHash = serialized;
                const wire = this.findWire();
                if (wire && this.blockDataPath) {
                    try {
                        wire.$set(`${this.blockDataPath}.columns`, payloadColumns, false);
                        wire.$set(`${this.blockDataPath}.rows`, payloadRows, false);
                    } catch {}
                }
            },
        };
    };

    const register = () => {
        if (window.Alpine?.data) {
            window.Alpine.data('cmsTableCleanGrid', window.cmsTableCleanGrid);
        }
    };

    document.addEventListener('alpine:init', register);
    document.addEventListener('livewire:init', register);
    register();
})();
</script>
HTML
                ),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
