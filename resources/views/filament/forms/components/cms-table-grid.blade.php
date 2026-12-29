@php
    $statePath = isset($getStatePath) ? (string) $getStatePath() : '';
    $blockDataPath = $statePath !== ''
        ? (preg_replace('/\.[^.]+$/', '', $statePath) ?: $statePath)
        : '';
    $sizeOptions = (array) config('cms.text_sizes', [
        'xs' => '12px',
        'sm' => '14px',
        'base' => '16px',
        'lg' => '18px',
        'xl' => '20px',
        '2xl' => '24px',
        '3xl' => '30px',
        '4xl' => '36px',
    ]);
    $colorOptions = (array) config('cms.text_colors', [
        'white' => 'Білий',
        'gray' => 'Сірий',
        'accent' => 'Неоновий зелений',
        'violet' => 'Фіолетовий',
        'sky' => 'Блакитний',
        'amber' => 'Бурштиновий',
        'rose' => 'Червоний',
    ]);
    $allowedSchemes = array_values(array_map('strtolower', (array) config('cms.allowed_link_schemes', ['http', 'https'])));
    $uidDom = 'cms-grid-' . substr(hash('sha256', $statePath !== '' ? $statePath : uniqid('cms_grid_', true)), 0, 12);
@endphp

@once
    <style>
        [x-cloak] { display: none !important; }
        .cms-table-clean { width: 100%; max-width: 100%; min-width: 0; box-sizing: border-box; border: 1px solid rgba(148, 163, 184, 0.35); border-radius: 12px; padding: 14px; background: rgba(15, 23, 42, 0.03); }
        .dark .cms-table-clean { background: rgba(255, 255, 255, 0.02); border-color: rgba(255, 255, 255, 0.14); }
        .cms-table-clean__toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
        .cms-table-clean__toolbar-group { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .cms-table-clean__badge { display: inline-flex; align-items: center; padding: 5px 10px; border-radius: 8px; font-size: 12px; font-weight: 600; background: rgba(148, 163, 184, 0.18); }
        .cms-table-clean__btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: 600; line-height: 1.2; cursor: pointer; border: 1px solid rgba(148, 163, 184, 0.4); background: #ffffff; color: #0f172a; }
        .dark .cms-table-clean__btn { background: #111520; color: #f8fafc; border-color: rgba(255, 255, 255, 0.18); }
        .cms-table-clean__btn--primary { border-color: rgba(59, 130, 246, 0.55); background: rgba(59, 130, 246, 0.14); color: #1d4ed8; }
        .dark .cms-table-clean__btn--primary { color: #93c5fd; }
        .cms-table-clean__btn--danger { border-color: rgba(239, 68, 68, 0.5); background: rgba(239, 68, 68, 0.12); color: #dc2626; }
        .dark .cms-table-clean__btn--danger { color: #fca5a5; }
        .cms-table-clean__btn--solid-primary { border-color: #2563eb; background: #2563eb; color: #fff; }
        .cms-table-clean__btn--solid-danger { border-color: #dc2626; background: #dc2626; color: #fff; }
        .cms-table-clean__btn:disabled { opacity: 0.35; cursor: not-allowed; }
        .cms-table-clean__scroll { width: 100%; max-width: 100%; max-height: 68vh; overflow: auto; border-radius: 10px; border: 1px solid rgba(100, 116, 139, 0.55); background: #ffffff; }
        .dark .cms-table-clean__scroll { background: #090c12; border-color: rgba(255, 255, 255, 0.22); }
        .cms-table-clean__table { width: max-content; min-width: 100%; border-collapse: separate; border-spacing: 0; }
        .cms-table-clean__table th, .cms-table-clean__table td { border-right: 1px solid rgba(100, 116, 139, 0.45); border-bottom: 1px solid rgba(100, 116, 139, 0.45); box-sizing: border-box; vertical-align: top; }
        .dark .cms-table-clean__table th, .dark .cms-table-clean__table td { border-right-color: rgba(255, 255, 255, 0.16); border-bottom-color: rgba(255, 255, 255, 0.16); }
        .cms-table-clean__table thead th { position: sticky; top: 0; z-index: 20; background: #f1f5f9; padding: 8px; width: 260px; min-width: 260px; }
        .dark .cms-table-clean__table thead th { background: #121622; }
        .cms-table-clean__sticky-l, .cms-table-clean__sticky-r { position: sticky; z-index: 15; background: #f8fafc; text-align: center; padding: 8px 6px; }
        .dark .cms-table-clean__sticky-l, .dark .cms-table-clean__sticky-r { background: #0e131d; }
        .cms-table-clean__sticky-l { left: 0; width: 48px; min-width: 48px; }
        .cms-table-clean__sticky-r { right: 0; border-left: 1px solid rgba(100, 116, 139, 0.45); width: 64px; min-width: 64px; }
        .cms-table-clean__col-head { display: flex; align-items: center; gap: 4px; margin-bottom: 6px; }
        .cms-table-clean__input, .cms-table-clean__select { width: 100%; min-width: 0; border-radius: 7px; border: 1px solid rgba(148, 163, 184, 0.45); background: #ffffff; color: #0f172a; padding: 6px 8px; font-size: 12px; }
        .dark .cms-table-clean__input, .dark .cms-table-clean__select { background: #090c12; color: #f8fafc; border-color: rgba(255, 255, 255, 0.18); }
        .cms-table-clean__mini-btn { padding: 4px 6px; border-radius: 6px; border: 1px solid rgba(148, 163, 184, 0.4); background: transparent; color: inherit; font-size: 11px; line-height: 1; cursor: pointer; flex-shrink: 0; }
        .cms-table-clean__mini-btn:disabled { opacity: 0.3; cursor: not-allowed; }
        .cms-table-clean__cell { width: 260px; min-width: 260px; padding: 10px 12px; cursor: pointer; }
        .cms-table-clean__cell:hover { background: rgba(59, 130, 246, 0.08); }
        .cms-table-clean__content ul { list-style: disc; padding-left: 18px; margin: 4px 0; }
        .cms-table-clean__content ol { list-style: decimal; padding-left: 18px; margin: 4px 0; }
        .cms-table-clean__content a { text-decoration: underline; color: #38bdf8; }
        .cms-table-clean__empty { opacity: 0.45; font-style: italic; font-size: 12px; }
        .cms-table-clean__row-actions { display: flex; flex-direction: column; align-items: center; gap: 4px; }
        .cms-modal-backdrop { position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(2, 6, 23, 0.75); backdrop-filter: blur(3px); }
        .cms-modal-card { width: 100%; max-width: 780px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; border-radius: 14px; border: 1px solid rgba(148, 163, 184, 0.35); background: #ffffff; color: #0f172a; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.55); }
        .dark .cms-modal-card { background: #111520; color: #f8fafc; border-color: rgba(255, 255, 255, 0.16); }
        .cms-modal-card--sm { max-width: 440px; }
        .cms-modal-header, .cms-modal-footer { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; background: rgba(148, 163, 184, 0.08); }
        .cms-modal-header { border-bottom: 1px solid rgba(148, 163, 184, 0.25); }
        .cms-modal-footer { border-top: 1px solid rgba(148, 163, 184, 0.25); }
        .cms-modal-body { padding: 18px; overflow: auto; display: flex; flex-direction: column; gap: 14px; }
        .cms-modal-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        @media (max-width: 640px) { .cms-modal-grid { grid-template-columns: 1fr; } }
        .cms-modal-label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 6px; }
        .cms-editor-box { border-radius: 10px; border: 1px solid rgba(148, 163, 184, 0.45); overflow: hidden; }
        .cms-editor-toolbar { display: flex; flex-wrap: wrap; gap: 4px; padding: 8px; border-bottom: 1px solid rgba(148, 163, 184, 0.3); background: rgba(148, 163, 184, 0.1); }
        .cms-editor-surface { min-height: 210px; max-height: 42vh; overflow: auto; padding: 12px 14px; outline: none; background: #ffffff; color: #0f172a; }
        .dark .cms-editor-surface { background: #090c12; color: #f8fafc; }
    </style>
@endonce

<div
    id="{{ $uidDom }}"
    wire:ignore
    class="cms-table-clean"
    x-data="cmsTableCleanGrid({
        blockDataPath: @js($blockDataPath),
        statePath: @js($statePath),
        sizeOptions: @js($sizeOptions),
        colorOptions: @js($colorOptions),
        allowedSchemes: @js($allowedSchemes),
    })"
>
    <input type="hidden" x-ref="payloadInput" name="{{ $blockDataPath ? $blockDataPath . '[grid_payload]' : 'grid_payload' }}">

    <div class="cms-table-clean__toolbar">
        <div class="cms-table-clean__toolbar-group">
            <button type="button" @click="addColumn()" class="cms-table-clean__btn cms-table-clean__btn--primary">+ Стовпчик</button>
            <button type="button" @click="addRow()" class="cms-table-clean__btn cms-table-clean__btn--primary">+ Рядок</button>
            <span class="cms-table-clean__badge" x-text="`${columns.length} × ${rows.length}`">1 × 0</span>
        </div>

        <button type="button" @click="confirmDelete('all_rows')" x-show="rows.length > 0" class="cms-table-clean__btn cms-table-clean__btn--danger">
            Очистити рядки
        </button>
    </div>

    <div class="cms-table-clean__scroll">
        <table class="cms-table-clean__table">
            <thead>
                <tr>
                    <th class="cms-table-clean__sticky-l">#</th>
                    <template x-for="(col, colIdx) in columns" :key="col._key">
                        <th>
                            <div class="cms-table-clean__col-head">
                                <input type="text" x-model="col.label" @input.debounce.200ms="syncPayload()" placeholder="Назва стовпчика" class="cms-table-clean__input" />
                                <button type="button" @click="moveColumn(colIdx, -1)" :disabled="colIdx === 0" class="cms-table-clean__mini-btn" title="Вліво">←</button>
                                <button type="button" @click="moveColumn(colIdx, 1)" :disabled="colIdx === columns.length - 1" class="cms-table-clean__mini-btn" title="Вправо">→</button>
                                <button type="button" @click="confirmDelete('col', colIdx)" :disabled="columns.length <= 1" class="cms-table-clean__mini-btn cms-table-clean__btn--danger" title="Видалити стовпчик">✕</button>
                            </div>
                            <select x-model="col.align" @change="syncPayload()" class="cms-table-clean__select">
                                <option value="left">Ліворуч</option>
                                <option value="center">По центру</option>
                                <option value="right">Праворуч</option>
                            </select>
                        </th>
                    </template>
                    <th class="cms-table-clean__sticky-r">Дії</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, rowIdx) in rows" :key="row._key">
                    <tr>
                        <td class="cms-table-clean__sticky-l" x-text="rowIdx + 1"></td>
                        <template x-for="(col, colIdx) in columns" :key="col._key + '-' + row._key">
                            <td class="cms-table-clean__cell" :style="{ textAlign: col.align || 'left' }" @click="openCellForm(rowIdx, colIdx)" title="Натисніть, щоб редагувати текстовий блок">
                                <div class="cms-table-clean__content" :style="cellInlineStyle(getCell(rowIdx, colIdx))" x-html="getSafeCellHtml(rowIdx, colIdx)"></div>
                            </td>
                        </template>
                        <td class="cms-table-clean__sticky-r">
                            <div class="cms-table-clean__row-actions">
                                <button type="button" @click="moveRow(rowIdx, -1)" :disabled="rowIdx === 0" class="cms-table-clean__mini-btn" title="Вгору">↑</button>
                                <button type="button" @click="moveRow(rowIdx, 1)" :disabled="rowIdx === rows.length - 1" class="cms-table-clean__mini-btn" title="Вниз">↓</button>
                                <button type="button" @click="confirmDelete('row', rowIdx)" class="cms-table-clean__mini-btn cms-table-clean__btn--danger" title="Видалити рядок">✕</button>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div x-show="formModal.open" x-cloak @keydown.escape.window="closeCellForm()" @click.self="closeCellForm()" class="cms-modal-backdrop">
        <div class="cms-modal-card">
            <div class="cms-modal-header">
                <strong style="font-size:14px;" x-text="`Текст (рядок ${formModal.rowIdx + 1}, стовпчик ${formModal.colIdx + 1})`"></strong>
                <div class="cms-table-clean__toolbar-group">
                    <button type="button" @click="stepCell(-1)" :disabled="!canStep(-1)" class="cms-table-clean__mini-btn" title="Попередня комірка">←</button>
                    <button type="button" @click="stepCell(1)" :disabled="!canStep(1)" class="cms-table-clean__mini-btn" title="Наступна комірка">→</button>
                    <button type="button" @click="closeCellForm()" class="cms-table-clean__mini-btn">✕</button>
                </div>
            </div>
            <div class="cms-modal-body">
                <div class="cms-modal-grid">
                    <div>
                        <label class="cms-modal-label">Розмір</label>
                        <select x-model="formModal.size" class="cms-table-clean__select">
                            <template x-for="(label, key) in sizeOptions" :key="key">
                                <option :value="key" x-text="label"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="cms-modal-label">Колір</label>
                        <select x-model="formModal.color" class="cms-table-clean__select">
                            <template x-for="(label, key) in colorOptions" :key="key">
                                <option :value="key" x-text="label"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="cms-modal-label">Вміст</label>
                    <div class="cms-editor-box">
                        <div class="cms-editor-toolbar">
                            <button type="button" @mousedown.prevent="cmd('bold')" class="cms-table-clean__mini-btn" style="font-weight:700;">B</button>
                            <button type="button" @mousedown.prevent="cmd('italic')" class="cms-table-clean__mini-btn" style="font-style:italic;">I</button>
                            <button type="button" @mousedown.prevent="cmd('underline')" class="cms-table-clean__mini-btn" style="text-decoration:underline;">U</button>
                            <button type="button" @mousedown.prevent="cmd('strikeThrough')" class="cms-table-clean__mini-btn" style="text-decoration:line-through;">S</button>
                            <button type="button" @mousedown.prevent="cmd('insertUnorderedList')" class="cms-table-clean__mini-btn">• Список</button>
                            <button type="button" @mousedown.prevent="cmd('insertOrderedList')" class="cms-table-clean__mini-btn">1. Список</button>
                            <button type="button" @mousedown.prevent="insertLink()" class="cms-table-clean__mini-btn">🔗 Посилання</button>
                            <button type="button" @mousedown.prevent="cmd('removeFormat')" class="cms-table-clean__mini-btn">Tx</button>
                        </div>
                        <div x-ref="editor" contenteditable="true" @paste="onEditorPaste($event)" class="cms-editor-surface cms-table-clean__content" :style="cellInlineStyle(formModal)"></div>
                    </div>
                </div>
            </div>
            <div class="cms-modal-footer">
                <button type="button" @click="clearCellForm()" class="cms-table-clean__btn cms-table-clean__btn--danger">Очистити вміст</button>
                <div class="cms-table-clean__toolbar-group">
                    <button type="button" @click="closeCellForm()" class="cms-table-clean__btn">Скасувати</button>
                    <button type="button" @click="saveCellForm()" class="cms-table-clean__btn cms-table-clean__btn--solid-primary">Зберегти</button>
                </div>
            </div>
        </div>
    </div>

    <div x-show="deleteModal.open" x-cloak @keydown.escape.window="deleteModal.open = false" @click.self="deleteModal.open = false" class="cms-modal-backdrop">
        <div class="cms-modal-card cms-modal-card--sm">
            <div class="cms-modal-header">
                <strong style="font-size:14px;" x-text="deleteModal.title"></strong>
                <button type="button" @click="deleteModal.open = false" class="cms-table-clean__mini-btn">✕</button>
            </div>
            <div class="cms-modal-body">
                <p style="font-size:13px;opacity:0.85;margin:0;" x-text="deleteModal.description"></p>
            </div>
            <div class="cms-modal-footer">
                <button type="button" @click="deleteModal.open = false" class="cms-table-clean__btn">Скасувати</button>
                <button type="button" @click="executeDelete()" class="cms-table-clean__btn cms-table-clean__btn--solid-danger">Видалити</button>
            </div>
        </div>
    </div>
</div>
