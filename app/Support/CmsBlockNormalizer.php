<?php

declare(strict_types=1);

namespace App\Support;

final class CmsBlockNormalizer
{
    private const ALLOWED_ALIGN = ['left', 'center', 'right'];

    /**
     * @param  mixed  $blocks
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeBlocks(mixed $blocks): array
    {
        if (! is_array($blocks)) {
            return [];
        }

        $normalized = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];

            if ($type === 'rich_text' && isset($data['content'])) {
                $data['content'] = CmsSanitizer::sanitizeHtml((string) $data['content']);
            }

            if ($type === 'table') {
                $table = self::normalizeTableData($data);
                $data['columns'] = $table['columns'];
                $data['rows'] = $table['rows'];
            }

            $block['data'] = $data;
            $normalized[] = $block;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{columns: array<int, array{label: string, align: string}>, rows: array<int, array{cells: array<int, array{size: string, color: string, content: string}>}>}
     */
    public static function normalizeTableData(array $data): array
    {
        $sizeOptions = (array) config('cms.text_sizes', []);
        $colorOptions = (array) config('cms.text_colors', []);
        $defaultSize = array_key_exists('base', $sizeOptions) ? 'base' : (array_key_first($sizeOptions) ?? 'sm');
        $defaultColor = array_key_exists('white', $colorOptions) ? 'white' : (array_key_first($colorOptions) ?? 'gray');

        $rawCols = is_array($data['columns'] ?? null) ? array_values($data['columns']) : [];
        if ($rawCols === []) {
            $rawCols = [['label' => 'Стовпчик 1', 'align' => 'left']];
        }

        $columns = [];
        foreach ($rawCols as $index => $col) {
            $colArr = is_array($col) ? $col : [];
            $align = (string) ($colArr['align'] ?? 'left');
            $columns[] = [
                'label' => mb_substr(trim((string) ($colArr['label'] ?? ('Стовпчик ' . ($index + 1)))), 0, 200),
                'align' => in_array($align, self::ALLOWED_ALIGN, true) ? $align : 'left',
            ];
        }

        $colCount = count($columns);
        $rawRows = is_array($data['rows'] ?? null) ? array_values($data['rows']) : [];
        $rows = [];

        foreach ($rawRows as $row) {
            $rowArr = is_array($row) ? $row : [];
            $rawCells = is_array($rowArr['cells'] ?? null) ? array_values($rowArr['cells']) : [];
            $cells = [];

            for ($i = 0; $i < $colCount; $i++) {
                $cell = is_array($rawCells[$i] ?? null) ? $rawCells[$i] : [];
                $size = (string) ($cell['size'] ?? $defaultSize);
                $color = (string) ($cell['color'] ?? $defaultColor);
                $rawHtml = (string) ($cell['content'] ?? $cell['html'] ?? $cell['value'] ?? '');

                $cells[] = [
                    'size' => ($sizeOptions === [] || array_key_exists($size, $sizeOptions)) ? $size : $defaultSize,
                    'color' => ($colorOptions === [] || array_key_exists($color, $colorOptions)) ? $color : $defaultColor,
                    'content' => CmsSanitizer::sanitizeHtml($rawHtml),
                ];
            }

            $rows[] = ['cells' => $cells];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
        ];
    }
}
