<?php
declare(strict_types=1);

/** Field form dengan label, error, dan petunjuk yang terhubung untuk pembaca layar. */
function form_field(string $name, string $label, string $type = 'text', string $value = '', ?string $error = null, array $attr = [], string $hint = ''): string
{
    $id = 'f_' . $name;
    $describedBy = [];
    if ($hint !== '') {
        $describedBy[] = "$id-hint";
    }
    if ($error) {
        $describedBy[] = "$id-error";
    }
    $attrs = '';
    foreach ($attr as $k => $v) {
        $attrs .= $v === true ? ' ' . $k : ' ' . $k . '="' . e((string) $v) . '"';
    }
    if ($describedBy) {
        $attrs .= ' aria-describedby="' . implode(' ', $describedBy) . '"';
    }
    if ($error) {
        $attrs .= ' aria-invalid="true"';
    }
    $input = '<input id="' . $id . '" name="' . e($name) . '" type="' . e($type) . '"'
        . ($type === 'password' ? '' : ' value="' . e($value) . '"') . $attrs . '>';
    if ($type === 'password') {
        $input = '<div class="pw">' . $input
            . '<button type="button" class="pw-toggle" data-toggle-password aria-label="Tampilkan password" aria-pressed="false">'
            . icon('eye') . '</button></div>';
    }
    return '<div class="field">'
        . '<label for="' . $id . '">' . e($label) . '</label>'
        . $input
        . ($hint !== '' ? '<p class="hint" id="' . $id . '-hint">' . $hint . '</p>' : '')
        . ($error ? '<p class="error" id="' . $id . '-error">' . e($error) . '</p>' : '')
        . '</div>';
}

/** Pesan flash yang tersimpan di sesi. */
function flash_messages(): string
{
    $html = '';
    foreach (['success' => 'check', 'info' => 'clock', 'error' => 'alert'] as $type => $ic) {
        if ($msg = flash($type)) {
            $html .= '<div class="notice ' . $type . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . icon($ic) . '<span>' . e($msg) . '</span></div>';
        }
    }
    return $html;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}
